<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

/*
 * O registo e os formulários de recuperar e repor a palavra-passe aceitam 5 pedidos por minuto
 * por endereço IP. O sexto volta ao formulário com uma mensagem, em vez de uma página de erro.
 * O ficheiro cobre também os limites do reenvio da verificação e das mudanças de email.
 */

function registration(int $number): array
{
    return [
        'name' => "Pessoa {$number}",
        'email' => "pessoa{$number}@example.com",
        'password' => 'password',
        'password_confirmation' => 'password',
    ];
}

it('limita os registos por endereço IP', function () {
    Notification::fake();

    foreach (range(1, 5) as $number) {
        $this->post(route('register'), registration($number))->assertRedirect(route('dashboard'));
        $this->post(route('logout'));
    }

    $this->from(route('register'))
        ->post(route('register'), registration(6))
        ->assertRedirect(route('register'))
        ->assertSessionHasErrors('email')
        // Nada do pedido fica guardado na sessão (o formulário mantém os seus próprios valores)
        ->assertSessionMissing('_old_input');

    expect(session('errors')->first('email'))->toStartWith('Demasiadas tentativas. Tente novamente dentro de');
    expect(User::count())->toBe(5);

    // Passado um minuto volta a ser possível
    $this->travel(61)->seconds();

    $this->post(route('register'), registration(6))->assertRedirect(route('dashboard'));
    expect(User::count())->toBe(6);
});

it('o limite conta por endereço IP', function () {
    Notification::fake();

    foreach (range(1, 5) as $number) {
        $this->post(route('register'), registration($number));
        $this->post(route('logout'));
    }

    // Um cabeçalho X-Forwarded-For inventado não muda o endereço que conta
    $this->withHeader('X-Forwarded-For', '198.51.100.9')
        ->from(route('register'))
        ->post(route('register'), registration(6))
        ->assertRedirect(route('register'))
        ->assertSessionHasErrors('email');

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->post(route('register'), registration(7))
        ->assertRedirect(route('dashboard'));
});

it('limita os pedidos de recuperação de palavra-passe', function () {
    Notification::fake();

    foreach (range(1, 5) as $number) {
        $this->post(route('password.email'), ['email' => "ninguem{$number}@example.com"])->assertSessionHasNoErrors();
    }

    $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => 'ninguem6@example.com'])
        ->assertRedirect(route('password.request'))
        ->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))->toContain('Demasiadas tentativas');
});

it('limita as tentativas de repor a palavra-passe', function () {
    $user = User::factory()->create();

    $attempt = fn () => $this->post(route('password.store'), [
        'token' => 'token-errado',
        'email' => $user->email,
        'password' => 'nova-password',
        'password_confirmation' => 'nova-password',
    ]);

    foreach (range(1, 5) as $ignored) {
        $attempt();
    }

    $attempt()->assertSessionHasErrors('email')
        // O token de reposição e as palavras-passe do pedido bloqueado não ficam na sessão
        ->assertSessionMissing('_old_input');

    expect(session('errors')->first('email'))->toContain('Demasiadas tentativas');

    // Mesmo com o token certo, o pedido bloqueado não altera a palavra-passe
    $token = Password::createToken($user);

    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'nova-password',
        'password_confirmation' => 'nova-password',
    ])->assertSessionHasErrors('email');

    expect(auth()->attempt(['email' => $user->email, 'password' => 'nova-password']))->toBeFalse();
});

it('ao repor a palavra-passe, um email desconhecido e um token errado recebem a mesma mensagem', function () {
    $user = User::factory()->create();

    $reset = fn (string $email) => $this->post(route('password.store'), [
        'token' => 'token-errado',
        'email' => $email,
        'password' => 'nova-password',
        'password_confirmation' => 'nova-password',
    ]);

    $reset($user->email)->assertSessionHasErrors('email');
    $knownEmail = session('errors')->first('email');

    $reset('ninguem@example.com')->assertSessionHasErrors('email');
    $unknownEmail = session('errors')->first('email');

    // De outra forma o formulário servia para descobrir que endereços têm conta
    expect($unknownEmail)->toBe($knownEmail);
});

it('repor a palavra-passe termina as sessões que estavam abertas', function () {
    config(['session.driver' => 'database']);

    $user = User::factory()->create();
    $other = User::factory()->create();

    foreach ([$user, $other] as $owner) {
        DB::table('sessions')->insert([
            'id' => "sessao-de-{$owner->id}",
            'user_id' => $owner->id,
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);
    }

    $this->post(route('password.store'), [
        'token' => Password::createToken($user),
        'email' => $user->email,
        'password' => 'nova-password',
        'password_confirmation' => 'nova-password',
    ])->assertRedirect(route('login'));

    $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
    $this->assertDatabaseHas('sessions', ['user_id' => $other->id]);
});

it('limita o reenvio do email de verificação sem bloquear a abertura do link', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create();

    $this->actingAs($user);

    foreach (range(1, 6) as $ignored) {
        $this->post(route('verification.send'))->assertSessionHasNoErrors();
    }

    // O sétimo pedido volta à página com a mensagem, em vez da página de erro 429
    $this->from(route('verification.notice'))
        ->post(route('verification.send'))
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHasErrors('email');

    // O link continua a poder ser aberto: tem a sua própria contagem
    $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $this->get($link)->assertRedirect();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('limita as mudanças de email, para a conta não servir para enviar emails a terceiros', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->actingAs($user);

    $change = fn (string $email) => $this->from(route('profile.edit'))->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => $email,
    ]);

    foreach (['a@example.com', 'b@example.com', 'c@example.com'] as $email) {
        $change($email)->assertSessionHasNoErrors();
    }

    $change('vitima@example.com')->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))->toStartWith('Alterou o email demasiadas vezes.');
    expect($user->fresh()->email)->toBe('c@example.com');
    Notification::assertSentTimes(VerifyEmail::class, 3);

    // Guardar o perfil sem mudar o email não conta para o limite
    $change('c@example.com')->assertSessionHasNoErrors();

    // Passada uma hora volta a ser possível
    $this->travel(61)->minutes();

    $change('d@example.com')->assertSessionHasNoErrors();
    expect($user->fresh()->email)->toBe('d@example.com');
});

it('cada formulário tem a sua própria contagem', function () {
    Notification::fake();

    foreach (range(1, 5) as $number) {
        $this->post(route('password.email'), ['email' => "ninguem{$number}@example.com"]);
    }

    // Esgotar a recuperação de palavra-passe não bloqueia o registo
    $this->post(route('register'), registration(1))->assertRedirect(route('dashboard'));
});

it('os pedidos JSON continuam a receber a resposta 429', function () {
    Notification::fake();

    foreach (range(1, 5) as $number) {
        $this->postJson(route('password.email'), ['email' => "ninguem{$number}@example.com"]);
    }

    $this->postJson(route('password.email'), ['email' => 'ninguem6@example.com'])->assertTooManyRequests();
});
