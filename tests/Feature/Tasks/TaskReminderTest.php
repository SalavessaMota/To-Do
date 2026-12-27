<?php

use App\Console\Commands\SendTaskReminders;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskReminder;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    // Quarta-feira, 12:00 UTC = 13:00 em Lisboa (hora de verão)
    $this->travelTo('2026-06-17 12:00:00');

    Notification::fake();

    $this->user = User::factory()->create(['timezone' => 'Europe/Lisbon']);
});

function reminding(User $user, string $date, ?string $start, ?int $minutes, array $attributes = []): Task
{
    return Task::factory()->for($user)->dueOn($date)->create([
        'start_time' => $start,
        'end_time' => null,
        'remind_minutes_before' => $minutes,
        ...$attributes,
    ]);
}

it('calcula a hora do lembrete no fuso horário do utilizador', function (?string $start, ?int $minutes, ?string $expected) {
    $task = reminding($this->user, '2026-06-18', $start, $minutes);

    expect($task->remindAt()?->format('Y-m-d H:i'))->toBe($expected);
})->with([
    // 09:30 em Lisboa são 08:30 UTC
    'na hora' => ['09:30', 0, '2026-06-18 08:30'],
    '30 minutos antes' => ['09:30', 30, '2026-06-18 08:00'],
    'um dia antes' => ['09:30', 1440, '2026-06-17 08:30'],
    // Sem hora, conta como 09:00 locais
    'sem hora' => [null, 0, '2026-06-18 08:00'],
    'sem lembrete' => ['09:30', null, null],
]);

it('envia o lembrete quando a hora chega, uma única vez', function () {
    // Lembrete às 13:00 de Lisboa = agora
    $task = reminding($this->user, '2026-06-17', '13:30', 30);

    $this->artisan('tasks:send-reminders')->assertSuccessful();
    $this->artisan('tasks:send-reminders')->assertSuccessful();

    Notification::assertSentToTimes($this->user, TaskReminder::class, 1);
    Notification::assertSentTo($this->user, fn (TaskReminder $reminder) => $reminder->task->is($task));

    expect($task->fresh()->reminded_at)->not->toBeNull();
});

it('não envia antes da hora, e envia no minuto em que ela chega', function () {
    // Lembrete às 13:01 de Lisboa
    $task = reminding($this->user, '2026-06-17', '13:31', 30);

    $this->artisan('tasks:send-reminders');
    Notification::assertNothingSent();
    expect($task->fresh()->reminded_at)->toBeNull();

    $this->travel(1)->minutes();
    $this->artisan('tasks:send-reminders');

    Notification::assertSentToTimes($this->user, TaskReminder::class, 1);
});

it('não envia lembretes de tarefas concluídas, na reciclagem, sem lembrete ou sem data', function () {
    reminding($this->user, '2026-06-17', '13:00', 0, ['completed' => true]);
    reminding($this->user, '2026-06-17', '13:00', 0)->delete();
    reminding($this->user, '2026-06-17', '13:00', null);
    Task::factory()->for($this->user)->withoutDate()->create(['remind_minutes_before' => 0]);

    $this->artisan('tasks:send-reminders');

    Notification::assertNothingSent();
});

it('um lembrete muito atrasado (agendador parado muitas horas) é dado como perdido e não é enviado', function () {
    // Criada anteontem com lembrete para ontem às 09:00; o comando só corre hoje
    $this->travelTo('2026-06-15 12:00:00');
    $task = reminding($this->user, '2026-06-16', '09:00', 0);
    expect($task->fresh()->reminded_at)->toBeNull();
    $this->travelTo('2026-06-17 12:00:00');

    $this->artisan('tasks:send-reminders');

    Notification::assertNothingSent();
    expect($task->fresh()->reminded_at)->not->toBeNull();
});

it('um lembrete com poucas horas de atraso (agendador parado) ainda é enviado', function () {
    // Criada às 09:00 de Lisboa com lembrete para as 10:00; o comando só corre às 13:00
    $this->travelTo('2026-06-17 08:00:00');
    reminding($this->user, '2026-06-17', '10:00', 0);
    $this->travelTo('2026-06-17 12:00:00');

    $this->artisan('tasks:send-reminders');

    Notification::assertSentToTimes($this->user, TaskReminder::class, 1);
});

it('quem não verificou o email não recebe lembretes', function () {
    $unverified = User::factory()->unverified()->create();
    reminding($unverified, '2026-06-17', '13:00', 0);

    $this->artisan('tasks:send-reminders');

    Notification::assertNothingSent();
});

it('mudar a data, a hora ou a antecedência para um lembrete ainda por chegar volta a armá-lo', function (array $change) {
    // Tarefa às 14:00 de Lisboa com lembrete uma hora antes: sai agora, às 13:00
    $task = reminding($this->user, '2026-06-17', '14:00', 60);
    $this->artisan('tasks:send-reminders');
    expect($task->fresh()->reminded_at)->not->toBeNull();

    $task->fresh()->update($change);

    expect($task->fresh()->reminded_at)->toBeNull();
})->with([
    'data' => [['due_date' => '2026-06-18']],
    'hora' => [['start_time' => '16:00']],
    'antecedência' => [['remind_minutes_before' => 10]],
]);

it('um lembrete cuja hora já passou fica logo dado como tratado e não é enviado', function (Closure $make) {
    $task = $make($this->user);

    expect($task->fresh()->reminded_at)->not->toBeNull();

    $this->artisan('tasks:send-reminders');

    Notification::assertNothingSent();
})->with([
    // Agora são 13:00 em Lisboa
    'tarefa de hoje com um dia antes' => [fn (User $user) => reminding($user, '2026-06-17', '18:00', 1440)],
    'tarefa de hoje sem hora (09:00)' => [fn (User $user) => reminding($user, '2026-06-17', null, 0)],
    'antecedência mudada para o passado' => [function (User $user) {
        $task = reminding($user, '2026-06-17', '13:30', 10);
        $task->update(['remind_minutes_before' => 60]);

        return $task;
    }],
]);

it('passar uma tarefa atrasada para hoje não dispara um lembrete fora de horas', function (string $route) {
    $task = reminding($this->user, '2026-06-10', '09:00', 0);

    $this->actingAs($this->user)
        ->patchJson($route === 'one' ? route('tasks.move-to-today', $task) : route('tasks.overdue.move-to-today'))
        ->assertOk();

    $this->artisan('tasks:send-reminders');

    Notification::assertNothingSent();
    expect($task->fresh()->due_date)->toStartWith('2026-06-17');
})->with(['uma' => ['one'], 'todas' => ['all']]);

it('arrastar a tarefa no calendário para mais tarde volta a armar o lembrete', function () {
    $task = reminding($this->user, '2026-06-17', '14:00', 60);
    $this->artisan('tasks:send-reminders');

    $this->actingAs($this->user)
        ->putJson(route('tasks.reschedule', $task), ['due_date' => '2026-06-19', 'start_time' => '14:00'])
        ->assertOk();

    expect($task->fresh()->reminded_at)->toBeNull();
});

it('uma tarefa concluída, mudada de hora ou já tratada por outro processo depois de lida já não recebe o lembrete', function (Closure $change) {
    $task = reminding($this->user, '2026-06-17', '13:00', 0);
    $stale = Task::with('user')->find($task->id);

    $change($task);

    expect($stale->claimReminder(CarbonImmutable::now('UTC')))->toBeFalse();
})->with([
    'concluída' => [fn (Task $task) => $task->update(['completed' => true])],
    'mudada de hora' => [fn (Task $task) => $task->update(['start_time' => '18:00'])],
    'já tratada por outro processo' => [fn (Task $task) => $task->claimReminder(CarbonImmutable::now('UTC'))],
]);

it('gravar a tarefa com outra data depois de o comando a ter marcado deixa o lembrete armado', function () {
    $task = reminding($this->user, '2026-06-17', '13:00', 0);
    // O pedido leu a tarefa antes de o comando correr
    $loaded = Task::find($task->id);

    $this->artisan('tasks:send-reminders');
    $loaded->update(['due_date' => '2026-06-20']);

    expect($task->fresh()->reminded_at)->toBeNull();
});

it('"um dia antes" é à mesma hora da véspera, mesmo com mudança da hora pelo meio', function () {
    // Em Lisboa a hora de verão começa a 28 de março de 2027
    $task = reminding($this->user, '2027-03-29', '09:00', 1440);

    // 09:00 de dia 28 em Lisboa (já em hora de verão) = 08:00 UTC
    expect($task->remindAt()->format('Y-m-d H:i'))->toBe('2027-03-28 08:00');
});

it('acima do limite diário por utilizador os lembretes ficam tratados sem email', function () {
    foreach (range(1, SendTaskReminders::DAILY_LIMIT + 2) as $ignored) {
        reminding($this->user, '2026-06-17', '13:00', 0);
    }
    $other = User::factory()->create(['timezone' => 'Europe/Lisbon']);
    reminding($other, '2026-06-17', '13:00', 0);

    $this->artisan('tasks:send-reminders');

    Notification::assertSentToTimes($this->user, TaskReminder::class, SendTaskReminders::DAILY_LIMIT);
    Notification::assertSentToTimes($other, TaskReminder::class, 1);
    expect($this->user->tasks()->whereNull('reminded_at')->count())->toBe(0);
});

it('mudar outra coisa não volta a enviar o lembrete', function () {
    $task = reminding($this->user, '2026-06-17', '13:00', 0);
    $this->artisan('tasks:send-reminders');

    $task->fresh()->update(['title' => 'Outro título']);
    $this->artisan('tasks:send-reminders');

    Notification::assertSentToTimes($this->user, TaskReminder::class, 1);
});

it('marcar o lembrete como enviado não mexe na data de alteração da tarefa', function () {
    $task = reminding($this->user, '2026-06-17', '13:00', 0);
    $before = $task->fresh()->updated_at;

    $this->travel(1)->minutes();
    $this->artisan('tasks:send-reminders');

    expect($task->fresh()->updated_at->eq($before))->toBeTrue();
});

it('a ocorrência seguinte de uma tarefa que se repete fica com o lembrete por enviar', function () {
    $task = reminding($this->user, '2026-06-17', '13:00', 0, ['recurrence' => 'daily']);
    $this->artisan('tasks:send-reminders');

    $this->actingAs($this->user)->patchJson(route('tasks.toggle', $task))->assertOk();

    $next = $this->user->tasks()->whereKeyNot($task->id)->sole();

    expect($next->remind_minutes_before)->toBe(0)
        ->and($next->reminded_at)->toBeNull();
});

it('o email do lembrete tem o título, a data por extenso e a ligação para a tarefa', function () {
    $task = reminding($this->user, '2026-06-20', '09:30', 30, ['title' => 'Dentista', 'notes' => 'Levar o cartão']);

    $mail = (new TaskReminder($task))->toMail($this->user);
    $text = implode("\n", [...$mail->introLines, ...$mail->outroLines]);

    expect($mail->subject)->toBe('Lembrete: Dentista')
        ->and($text)->toContain('**Dentista**', 'Sábado, 20 de junho de 2026, às 09:30', 'Levar o cartão')
        ->and($mail->actionUrl)->toBe(route('tasks.show', $task))
        ->and((new TaskReminder($task))->via($this->user))->toBe(['mail']);
});

it('o email do lembrete sai com as cores e o nome da aplicação', function () {
    $task = reminding($this->user, '2026-06-20', '09:30', 30, ['title' => 'Dentista']);

    $html = (string) (new TaskReminder($task))->toMail($this->user)->render();

    // O botão vem na cor de marca (índigo) e o cabeçalho com o nome da aplicação, não com o logótipo do Laravel
    expect(config('mail.markdown.theme'))->toBe('todo')
        ->and($html)->toContain('#4f46e5', config('app.name'), 'Ver a tarefa')
        ->not->toContain('laravel.com/img');
});

it('um email que falha não impede os lembretes seguintes', function () {
    // Com o canal verdadeiro (e o correio falso), para a falha acontecer durante o envio
    Notification::swap(new ChannelManager(app()));
    Mail::fake();

    $first = reminding($this->user, '2026-06-17', '13:00', 0);
    $second = reminding(User::factory()->create(['timezone' => 'Europe/Lisbon']), '2026-06-17', '13:00', 0);

    $calls = 0;
    Event::listen(NotificationSending::class, function () use (&$calls) {
        if (++$calls === 1) {
            throw new RuntimeException('falha simulada');
        }
    });

    $this->artisan('tasks:send-reminders')->assertSuccessful();

    // O que falhou fica por enviar, para ser tentado de novo; o seguinte saiu
    expect($first->fresh()->reminded_at)->toBeNull()
        ->and($second->fresh()->reminded_at)->not->toBeNull()
        ->and($calls)->toBe(2);

    // No minuto seguinte o primeiro é tentado outra vez e sai
    $this->artisan('tasks:send-reminders')->assertSuccessful();

    expect($first->fresh()->reminded_at)->not->toBeNull()
        ->and($calls)->toBe(3);
});

it('o que o utilizador escreveu aparece no email tal como foi escrito, sem virar ligações nem formatação', function () {
    $task = reminding($this->user, '2026-06-20', '09:30', 30, [
        'title' => 'Ver [isto](http://evil.example) *já*',
        'notes' => "Pão\nLeite <b>gordo</b>\n![x](http://evil.example/p.png)",
    ]);

    $mail = (new TaskReminder($task))->toMail($this->user);
    $html = (string) $mail->render();

    expect($html)->toContain('Ver [isto](http://evil.example) *já*')
        ->not->toContain('href="http://evil.example')
        ->not->toContain('<img src="http://evil.example')
        ->not->toContain('<b>gordo</b>')
        // Cada linha das notas no seu parágrafo
        ->and(count(array_filter($mail->introLines, fn ($line) => in_array($line, ['Pão', TaskReminder::plain('Leite <b>gordo</b>')], true))))->toBe(2);
});

it('recusa no formulário um lembrete cuja hora já passou, mas deixa editar o resto de uma tarefa com lembrete já enviado', function () {
    $this->actingAs($this->user);
    $data = ['title' => 'Consulta', 'due_date' => '2026-06-17', 'start_time' => '18:00', 'priority' => 'medium'];

    // 18:00 de hoje com um dia antes: já passou
    $this->post(route('tasks.store'), [...$data, 'remind_minutes_before' => '1440'])
        ->assertSessionHasErrors(['remind_minutes_before' => 'A hora deste lembrete já passou. Escolha outra antecedência ou tire o lembrete.']);
    expect($this->user->tasks()->count())->toBe(0);

    // Uma hora antes (17:00) ainda está por vir
    $this->post(route('tasks.store'), [...$data, 'remind_minutes_before' => '60'])->assertSessionHasNoErrors();
    $task = $this->user->tasks()->sole();

    // Passa a hora do lembrete; mudar só o título continua a ser possível
    $this->travelTo('2026-06-17 16:45:00');
    $this->put(route('tasks.update', $task), [...$data, 'title' => 'Consulta no dentista', 'remind_minutes_before' => '60'])
        ->assertSessionHasNoErrors();
    expect($task->fresh()->title)->toBe('Consulta no dentista');

    // Mas mudar a antecedência para outra que também já passou não
    $this->put(route('tasks.update', $task), [...$data, 'remind_minutes_before' => '30'])
        ->assertSessionHasErrors('remind_minutes_before');
});

it('guarda e valida o lembrete no formulário', function () {
    $this->actingAs($this->user);
    $data = ['title' => 'Ginásio', 'due_date' => '2026-06-18', 'priority' => 'medium'];

    $this->post(route('tasks.store'), [...$data, 'remind_minutes_before' => '0'])->assertSessionHasNoErrors();
    $task = $this->user->tasks()->sole();
    expect($task->remind_minutes_before)->toBe(0);

    $this->post(route('tasks.store'), [...$data, 'remind_minutes_before' => '7'])->assertSessionHasErrors('remind_minutes_before');
    $this->post(route('tasks.store'), [...$data, 'remind_minutes_before' => 'abc'])->assertSessionHasErrors('remind_minutes_before');

    // Na edição a data pode ficar vazia, mas não com lembrete (nem com o lembrete "na hora", que é 0)
    $this->put(route('tasks.update', $task), ['title' => 'Ginásio', 'due_date' => '', 'priority' => 'medium', 'remind_minutes_before' => '0'])
        ->assertSessionHasErrors(['remind_minutes_before' => 'Para receber um lembrete, escolha uma data.']);

    // Vazio = sem lembrete
    $this->put(route('tasks.update', $task), [...$data, 'remind_minutes_before' => ''])->assertSessionHasNoErrors();
    expect($task->fresh()->remind_minutes_before)->toBeNull();
});

it('o comando dos lembretes está agendado para todos os minutos', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'tasks:send-reminders'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        // O bloqueio contra execuções em simultâneo expira em 10 minutos, não num dia
        ->and($event->expiresAt)->toBe(10);
});

it('não expõe o momento em que o lembrete foi enviado', function () {
    $task = reminding($this->user, '2026-06-17', '13:00', 0);
    $this->artisan('tasks:send-reminders');

    $this->actingAs($this->user)->get(route('tasks.show', $task))->assertInertia(fn ($page) => $page
        ->where('task.remind_minutes_before', 0)
        ->missing('task.reminded_at'));
});
