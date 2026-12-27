<?php

use App\Console\Commands\SendTaskReminders;
use App\Http\Controllers\Settings\PushSubscriptionController;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskReminder;
use App\Notifications\TaskReminderPush;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use NotificationChannels\WebPush\WebPushChannel;

beforeEach(function () {
    // Quarta-feira, 12:00 UTC = 13:00 em Lisboa
    $this->travelTo('2026-06-17 12:00:00');

    config(['webpush.vapid.public_key' => 'chave-publica', 'webpush.vapid.private_key' => 'chave-privada']);

    $this->user = User::factory()->create(['timezone' => 'Europe/Lisbon']);
    $this->actingAs($this->user);
});

/** Chave pública de browser com a forma certa: 65 octetos a começar por 0x04, em base64 para endereços. */
function browserKey(string $fill = 'k'): string
{
    return rtrim(strtr(base64_encode("\x04".str_repeat($fill, 64)), '+/', '-_'), '=');
}

/** Segredo de autenticação com a forma certa: 16 octetos. */
function browserAuth(string $fill = 'a'): string
{
    return rtrim(strtr(base64_encode(str_repeat($fill, 16)), '+/', '-_'), '=');
}

function subscription(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123', array $overrides = []): array
{
    return [
        'endpoint' => $endpoint,
        'keys' => ['p256dh' => browserKey(), 'auth' => browserAuth()],
        'contentEncoding' => 'aes128gcm',
        ...$overrides,
    ];
}

it('a página de notificações recebe a chave pública e as impressões digitais das subscrições da conta', function () {
    $this->postJson(route('push-subscriptions.store'), subscription())->assertOk();
    User::factory()->create()->updatePushSubscription('https://fcm.googleapis.com/fcm/send/alheia', 'k', 't');

    $this->get(route('notifications.index'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/Notifications')
        ->where('vapidPublicKey', 'chave-publica')
        // Só a da própria conta, e nunca o endereço em si
        ->where('endpoints', [hash('sha256', 'https://fcm.googleapis.com/fcm/send/abc123')]));
});

it('sem as duas chaves configuradas, a página recebe a chave a nulo', function (string $missing) {
    config([$missing => null]);

    $this->get(route('notifications.index'))->assertInertia(fn (Assert $page) => $page->where('vapidPublicKey', null));
})->with(['webpush.vapid.public_key', 'webpush.vapid.private_key']);

it('guarda a subscrição do browser e atualiza-a sem duplicar', function () {
    $this->postJson(route('push-subscriptions.store'), subscription())->assertOk()->assertExactJson(['success' => true]);
    $this->postJson(route('push-subscriptions.store'), subscription(overrides: ['keys' => ['p256dh' => browserKey('n'), 'auth' => browserAuth('n')]]))->assertOk();

    $saved = $this->user->pushSubscriptions()->sole();

    expect($saved->endpoint)->toBe('https://fcm.googleapis.com/fcm/send/abc123')
        ->and($saved->public_key)->toBe(browserKey('n'))
        ->and($saved->auth_token)->toBe(browserAuth('n'))
        ->and($saved->content_encoding->value)->toBe('aes128gcm');
});

it('aceita os serviços de push dos browsers conhecidos', function (string $endpoint) {
    $this->postJson(route('push-subscriptions.store'), subscription($endpoint))->assertOk();
})->with([
    'Chrome' => ['https://fcm.googleapis.com/fcm/send/abc'],
    'Firefox' => ['https://updates.push.services.mozilla.com/wpush/v2/abc'],
    'Edge' => ['https://wns2-db5p.notify.windows.com/w/?token=abc'],
    'Safari' => ['https://web.push.apple.com/abc'],
]);

it('recusa endereços que não são de um serviço de push', function (string $endpoint) {
    $this->postJson(route('push-subscriptions.store'), subscription($endpoint))->assertUnprocessable()->assertJsonValidationErrors('endpoint');

    expect($this->user->pushSubscriptions()->count())->toBe(0);
})->with([
    'servidor interno' => ['https://169.254.169.254/latest/meta-data'],
    'outro site' => ['https://evil.example/push'],
    'parecido' => ['https://fcm.googleapis.com.evil.example/push'],
    'sufixo colado' => ['https://evilfcm.googleapis.com/push'],
    'sem https' => ['http://fcm.googleapis.com/fcm/send/abc'],
    'não é endereço' => ['abc'],
    // Noutra porta, um endereço que nunca responde prenderia o envio dos lembretes
    'outra porta' => ['https://fcm.googleapis.com:81/fcm/send/abc'],
    'utilizador no endereço' => ['https://fcm.googleapis.com@evil.example/push'],
    'caracteres fora de ASCII' => ['https://fcm.googleapis.com/fcm/send/ábc'],
]);

it('aceita a porta 443 explícita', function () {
    $this->postJson(route('push-subscriptions.store'), subscription('https://fcm.googleapis.com:443/fcm/send/abc'))->assertOk();
});

it('um endereço que não é texto dá erro de validação, não um erro interno', function () {
    $this->postJson(route('push-subscriptions.store'), subscription(overrides: ['endpoint' => ['a']]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('endpoint');
});

it('recusa chaves do browser mal formadas e codificações desconhecidas', function (array $overrides, string $field) {
    $this->postJson(route('push-subscriptions.store'), subscription(overrides: $overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect($this->user->pushSubscriptions()->count())->toBe(0);
})->with([
    'chave curta' => [['keys' => ['p256dh' => 'abc', 'auth' => browserAuth()]], 'keys.p256dh'],
    'chave sem o prefixo 0x04' => [['keys' => ['p256dh' => rtrim(strtr(base64_encode(str_repeat('k', 65)), '+/', '-_'), '='), 'auth' => browserAuth()]], 'keys.p256dh'],
    'chave que não é base64' => [['keys' => ['p256dh' => '***', 'auth' => browserAuth()]], 'keys.p256dh'],
    'segredo com o tamanho errado' => [['keys' => ['p256dh' => browserKey(), 'auth' => 'abc']], 'keys.auth'],
    'codificação desconhecida' => [['contentEncoding' => 'rot13'], 'contentEncoding'],
]);

it('a subscrição de um browser partilhado passa para a conta que a ativa por último', function () {
    $other = User::factory()->create();
    $this->postJson(route('push-subscriptions.store'), subscription())->assertOk();

    $this->actingAs($other)->postJson(route('push-subscriptions.store'), subscription())->assertOk();

    expect($this->user->pushSubscriptions()->count())->toBe(0)
        ->and($other->pushSubscriptions()->count())->toBe(1);
});

it('mudar ou repor a palavra-passe apaga as subscrições de todos os dispositivos', function () {
    $this->postJson(route('push-subscriptions.store'), subscription())->assertOk();

    $this->put(route('password.update'), [
        'current_password' => 'password',
        'password' => 'nova-palavra-passe-123',
        'password_confirmation' => 'nova-palavra-passe-123',
    ])->assertSessionHasNoErrors();

    expect($this->user->pushSubscriptions()->count())->toBe(0);

    $this->postJson(route('push-subscriptions.store'), subscription())->assertOk();
    $token = Password::createToken($this->user);
    auth()->logout();

    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $this->user->email,
        'password' => 'outra-palavra-passe-456',
        'password_confirmation' => 'outra-palavra-passe-456',
    ])->assertSessionHasNoErrors();

    expect($this->user->pushSubscriptions()->count())->toBe(0);
});

it('uma notificação recusada pelo serviço de push fica registada, sem o endereço completo', function () {
    Log::spy();

    $report = new class
    {
        public function getReason(): string
        {
            return '403 Forbidden';
        }

        public function getEndpoint(): string
        {
            return 'https://fcm.googleapis.com/fcm/send/segredo-do-dispositivo';
        }
    };

    event(new NotificationFailed($this->user, new TaskReminderPush(Task::factory()->for($this->user)->create()), WebPushChannel::class, ['report' => $report]));

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => $message === 'Notificação não entregue'
        && $context['reason'] === '403 Forbidden'
        && $context['host'] === 'fcm.googleapis.com'
        && $context['user_id'] === $this->user->id
        && ! str_contains(json_encode($context), 'segredo-do-dispositivo'))->once();
});

it('exige as chaves do browser', function () {
    $this->postJson(route('push-subscriptions.store'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('keys');
});

it('guarda no máximo dez browsers por utilizador, saindo os mais antigos', function () {
    foreach (range(1, PushSubscriptionController::MAX_PER_USER + 2) as $number) {
        $this->travel(1)->minutes();
        $this->postJson(route('push-subscriptions.store'), subscription("https://fcm.googleapis.com/fcm/send/device-$number"))->assertOk();
    }

    $endpoints = $this->user->pushSubscriptions()->pluck('endpoint');

    expect($endpoints)->toHaveCount(PushSubscriptionController::MAX_PER_USER)
        ->and($endpoints)->not->toContain('https://fcm.googleapis.com/fcm/send/device-1')
        ->and($endpoints)->toContain('https://fcm.googleapis.com/fcm/send/device-12');
});

it('apaga a subscrição do browser, e só a do próprio utilizador', function () {
    $other = User::factory()->create();
    $other->updatePushSubscription('https://fcm.googleapis.com/fcm/send/alheia', 'k', 't');
    $this->postJson(route('push-subscriptions.store'), subscription())->assertOk();

    $this->deleteJson(route('push-subscriptions.destroy'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/alheia'])->assertOk();
    expect($other->pushSubscriptions()->count())->toBe(1);

    $this->deleteJson(route('push-subscriptions.destroy'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123'])->assertOk();
    expect($this->user->pushSubscriptions()->count())->toBe(0);
});

it('exige sessão iniciada e email verificado', function () {
    auth()->logout();
    $this->postJson(route('push-subscriptions.store'), subscription())->assertUnauthorized();
    $this->get(route('notifications.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->unverified()->create());
    $this->postJson(route('push-subscriptions.store'), subscription())->assertForbidden();
});

it('apagar a conta apaga as subscrições', function () {
    $this->postJson(route('push-subscriptions.store'), subscription())->assertOk();

    $this->user->delete();

    $this->assertDatabaseCount('push_subscriptions', 0);
});

it('o lembrete sai por email e também por push para quem tem um browser subscrito', function () {
    Notification::fake();
    $this->user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/abc', 'k', 't');
    $other = User::factory()->create(['timezone' => 'Europe/Lisbon']);

    $task = Task::factory()->for($this->user)->dueOn('2026-06-17')->create(['start_time' => '13:00', 'end_time' => null, 'remind_minutes_before' => 0]);
    Task::factory()->for($other)->dueOn('2026-06-17')->create(['start_time' => '13:00', 'end_time' => null, 'remind_minutes_before' => 0]);

    $this->artisan('tasks:send-reminders')->assertSuccessful();

    Notification::assertSentToTimes($this->user, TaskReminder::class, 1);
    Notification::assertSentTo($this->user, fn (TaskReminderPush $push) => $push->task->is($task));
    // Sem browser subscrito, só email
    Notification::assertSentToTimes($other, TaskReminder::class, 1);
    Notification::assertNotSentTo($other, TaskReminderPush::class);
});

it('se o push falhar, o email conta como enviado e não é repetido', function () {
    // Canal de push verdadeiro substituído por um que rebenta; o email usa o correio falso
    Notification::swap(new ChannelManager(app()));
    Mail::fake();
    app(ChannelManager::class);
    Notification::extend(WebPushChannel::class, fn () => new class
    {
        public function send(): void
        {
            throw new RuntimeException('serviço de push em baixo');
        }
    });

    $this->user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/abc', 'k', 't');
    $task = Task::factory()->for($this->user)->dueOn('2026-06-17')->create(['start_time' => '13:00', 'end_time' => null, 'remind_minutes_before' => 0]);

    $sent = 0;
    Event::listen(NotificationSent::class, function (NotificationSent $event) use (&$sent) {
        if ($event->notification instanceof TaskReminder) {
            $sent++;
        }
    });

    $this->artisan('tasks:send-reminders')->assertSuccessful();
    $this->artisan('tasks:send-reminders')->assertSuccessful();

    expect($sent)->toBe(1)
        ->and($task->fresh()->reminded_at)->not->toBeNull();
});

it('acima do limite diário não sai email nem push', function () {
    Notification::fake();
    $this->user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/abc', 'k', 't');

    foreach (range(1, SendTaskReminders::DAILY_LIMIT + 1) as $ignored) {
        Task::factory()->for($this->user)->dueOn('2026-06-17')->create(['start_time' => '13:00', 'end_time' => null, 'remind_minutes_before' => 0]);
    }

    $this->artisan('tasks:send-reminders');

    Notification::assertSentToTimes($this->user, TaskReminder::class, SendTaskReminders::DAILY_LIMIT);
    Notification::assertSentToTimes($this->user, TaskReminderPush::class, SendTaskReminders::DAILY_LIMIT);
});

it('sem chaves configuradas não tenta enviar push', function () {
    Notification::fake();
    config(['webpush.vapid.private_key' => null]);
    $this->user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/abc', 'k', 't');
    Task::factory()->for($this->user)->dueOn('2026-06-17')->create(['start_time' => '13:00', 'end_time' => null, 'remind_minutes_before' => 0]);

    $this->artisan('tasks:send-reminders');

    Notification::assertSentToTimes($this->user, TaskReminder::class, 1);
    Notification::assertNotSentTo($this->user, TaskReminderPush::class);
});

it('a notificação push tem o título, a data, o ícone e a ligação para a tarefa', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-20')->create(['title' => 'Dentista', 'start_time' => '09:30', 'end_time' => null]);

    $push = new TaskReminderPush($task);
    $message = $push->toWebPush($this->user, $push)->toArray();

    expect($push->via($this->user))->toBe([WebPushChannel::class])
        ->and($message['title'])->toBe('Lembrete: Dentista')
        ->and($message['body'])->toBe('Sábado, 20 de junho de 2026, às 09:30')
        ->and($message['icon'])->toBe('/images/icons/icon-192x192.png')
        ->and($message['tag'])->toBe('task-'.$task->id)
        ->and($message['renotify'])->toBeTrue()
        // Caminho relativo: o service worker abre-o no próprio site
        ->and($message['data']['url'])->toBe('/tasks/'.$task->id);
});

it('o service worker trata as notificações push e o clique nelas', function () {
    $worker = file_get_contents(public_path('serviceworker.js'));

    expect($worker)->toContain("addEventListener('push'", "addEventListener('notificationclick'", 'showNotification');
});
