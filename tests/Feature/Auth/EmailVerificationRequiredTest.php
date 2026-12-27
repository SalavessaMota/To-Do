<?php

use App\Contracts\TaskAssistant;
use App\Models\Task;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Fakes\FakeTaskAssistant;

it('quem se regista fica por verificar e recebe o email de verificação', function () {
    Notification::fake();

    $this->post(route('register'), [
        'name' => 'Ana',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('dashboard'));

    $user = User::firstWhere('email', 'ana@example.com');

    expect($user->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class);

    // A seguir ao registo é encaminhado para o aviso de verificação, não para o início
    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
});

it('sem o email verificado não se chega às tarefas nem às sugestões', function () {
    $assistant = new FakeTaskAssistant(['Visitar a Torre de Belém.']);
    $this->app->instance(TaskAssistant::class, $assistant);

    $user = User::factory()->unverified()->create();
    $task = Task::factory()->for($user)->create();

    $this->actingAs($user);

    foreach ([route('dashboard'), route('tasks.index'), route('tasks.create'), route('tasks.calendar'), route('tasks.show', $task)] as $url) {
        $this->get($url)->assertRedirect(route('verification.notice'));
    }

    $this->post(route('tasks.store'), ['title' => 'Nova', 'priority' => 'low', 'due_date' => $user->today()])
        ->assertRedirect(route('verification.notice'));
    $this->patch(route('tasks.toggle', $task))->assertRedirect(route('verification.notice'));
    $this->delete(route('tasks.destroy', $task))->assertRedirect(route('verification.notice'));

    // Os pedidos JSON recebem 403 em vez de um redirecionamento
    $this->getJson(route('tasks.calendar.events', ['start' => '2026-06-15', 'end' => '2026-06-22']))->assertForbidden();
    $this->putJson(route('tasks.reschedule', $task), ['due_date' => '2026-06-20'])->assertForbidden();
    $this->postJson(route('suggestions'), ['city' => 'Lisboa', 'interests' => 'arte'])->assertForbidden();

    expect(Task::count())->toBe(1);
    expect($task->fresh()->completed)->toBeFalse();
    expect($assistant->calls)->toBe([]);
});

it('sem o email verificado não se chega aos anexos nem à edição das tarefas', function () {
    Storage::fake('local');
    Storage::disk('local')->put('attachments/nota.txt', 'conteúdo');

    $user = User::factory()->unverified()->create();
    $task = Task::factory()->for($user)->create(['title' => 'Original']);
    $file = $task->files()->create(['filename' => 'nota.txt', 'path' => 'attachments/nota.txt']);

    $trashed = Task::factory()->for($user)->create();
    $trashed->delete();

    $this->actingAs($user);

    $notice = route('verification.notice');

    $this->get(route('tasks.files.download', $file))->assertRedirect($notice);
    $this->delete(route('tasks.deleteFile', $file))->assertRedirect($notice);
    $this->get(route('tasks.edit', $task))->assertRedirect($notice);
    $this->put(route('tasks.update', $task), ['title' => 'Alterada', 'priority' => 'low'])->assertRedirect($notice);
    $this->patch(route('tasks.restore', $trashed))->assertRedirect($notice);

    expect($task->fresh()->title)->toBe('Original');
    expect($trashed->fresh()->trashed())->toBeTrue();
    $this->assertDatabaseHas('task_files', ['id' => $file->id]);
    Storage::disk('local')->assertExists('attachments/nota.txt');
});

it('o link de verificação do endereço antigo deixa de servir depois de mudar o email', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create(['email' => 'antigo@example.com']);

    $oldLink = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => sha1('antigo@example.com'),
    ]);

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'novo@example.com',
    ])->assertSessionHasNoErrors();

    $this->get($oldLink)->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('o registo não falha quando o envio do email de verificação falha', function () {
    Event::listen(Registered::class, fn () => throw new RuntimeException('Servidor de email em baixo.'));

    $this->post(route('register'), [
        'name' => 'Ana',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('dashboard'));

    // A conta existe e a sessão foi iniciada; o email pode ser pedido outra vez na página de verificação
    $this->assertAuthenticated();
    expect(User::firstWhere('email', 'ana@example.com'))->not->toBeNull();
});

it('mudar o email não falha quando o envio do email de verificação falha', function () {
    $this->mock(Dispatcher::class, fn ($mock) => $mock->shouldReceive('send')->andThrow(new RuntimeException('Servidor de email em baixo.')));

    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'novo@example.com',
    ])->assertRedirect(route('profile.edit'))->assertSessionMissing('status');

    expect($user->fresh()->email)->toBe('novo@example.com');
});

it('mudar o email avisa que foi enviado um email de verificação', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'novo@example.com',
    ])->assertRedirect(route('profile.edit'))->assertSessionHas('status', 'verification-link-sent');
});

it('sem o email verificado continua a poder gerir a conta', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user);

    $this->get(route('profile.edit'))->assertOk();
    $this->get(route('password.edit'))->assertOk();
    $this->get(route('verification.notice'))->assertOk();
});

it('depois de verificar o email passa a ter acesso', function () {
    $user = User::factory()->unverified()->create();

    $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $this->actingAs($user)->get($link)->assertRedirect();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->get(route('tasks.index'))->assertOk();
});

it('mudar o email no perfil obriga a verificar o novo endereço e envia logo o email', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'novo@example.com',
    ])->assertSessionHasNoErrors();

    $user->refresh();

    expect($user->email)->toBe('novo@example.com');
    expect($user->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class);

    $this->get(route('tasks.index'))->assertRedirect(route('verification.notice'));
});

it('guardar o perfil sem mudar o email não envia nada nem retira a verificação', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Outro Nome',
        'email' => $user->email,
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Notification::assertNothingSent();
});
