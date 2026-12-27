<?php

use App\Contracts\TaskAssistant;
use App\Http\Controllers\Api\TaskParseController;
use App\Models\User;
use Tests\Fakes\FakeTaskAssistant;

beforeEach(function () {
    // Quarta-feira, 12:00 UTC
    $this->travelTo('2026-06-17 12:00:00');

    $this->assistant = new FakeTaskAssistant;
    $this->assistant->parsed = [
        'title' => 'Dentista',
        'notes' => 'Levar o cartão',
        'due_date' => '2026-06-18',
        'start_time' => '15:00',
        'end_time' => '',
        'priority' => 'medium',
        'recurrence' => 'none',
    ];
    $this->app->instance(TaskAssistant::class, $this->assistant);

    $this->user = User::factory()->create(['timezone' => 'Asia/Tokyo']);
    $this->actingAs($this->user);
});

it('devolve os campos da tarefa interpretada, sem a guardar', function () {
    $this->postJson(route('tasks.parse'), ['text' => 'Dentista amanhã às 15h, levar o cartão'])
        ->assertOk()
        ->assertExactJson(['task' => $this->assistant->parsed]);

    expect($this->user->tasks()->count())->toBe(0)
        ->and($this->assistant->parseCalls)->toHaveCount(1)
        ->and($this->assistant->parseCalls[0]['text'])->toBe('Dentista amanhã às 15h, levar o cartão')
        // O assistente recebe o momento atual no fuso horário do utilizador (21:00 em Tóquio)
        ->and($this->assistant->parseCalls[0]['now'])->toBe('2026-06-17 21:00 Asia/Tokyo');
});

it('quando a frase não descreve uma tarefa, responde sem tarefa e com uma mensagem', function () {
    $this->assistant->parsed = null;

    $this->postJson(route('tasks.parse'), ['text' => 'asdf qwer'])
        ->assertOk()
        ->assertExactJson([
            'task' => null,
            'message' => 'Não foi possível perceber a tarefa. Tente descrevê-la de outra forma.',
        ]);
});

it('valida a frase', function (array $data) {
    $this->postJson(route('tasks.parse'), $data)->assertUnprocessable()->assertJsonValidationErrors('text');

    expect($this->assistant->parseCalls)->toBe([]);
})->with([
    'vazia' => [['text' => '']],
    'em falta' => [[]],
    'comprida' => [['text' => str_repeat('a', 501)]],
    'não é texto' => [['text' => ['a']]],
]);

it('impõe um intervalo entre pedidos do mesmo utilizador', function () {
    $this->postJson(route('tasks.parse'), ['text' => 'Uma'])->assertOk();

    $this->postJson(route('tasks.parse'), ['text' => 'Outra'])
        ->assertTooManyRequests()
        ->assertJsonPath('retry_after', TaskParseController::COOLDOWN);

    // Outro utilizador não é afetado
    $this->actingAs(User::factory()->create())->postJson(route('tasks.parse'), ['text' => 'Outra'])->assertOk();

    $this->travel(TaskParseController::COOLDOWN + 1)->seconds();
    $this->actingAs($this->user)->postJson(route('tasks.parse'), ['text' => 'Outra'])->assertOk();

    expect($this->assistant->parseCalls)->toHaveCount(3);
});

it('respeita o limite diário por utilizador', function () {
    config(['services.anthropic.daily_limit_per_user' => 2]);

    foreach (range(1, 2) as $ignored) {
        $this->postJson(route('tasks.parse'), ['text' => 'Tarefa'])->assertOk();
        $this->travel(TaskParseController::COOLDOWN + 1)->seconds();
    }

    $this->postJson(route('tasks.parse'), ['text' => 'Tarefa'])
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Foi atingido o limite diário de pedidos ao assistente. Tente novamente amanhã.');

    expect($this->assistant->parseCalls)->toHaveCount(2);
});

it('quem passou o seu limite diário não gasta o limite total dos outros', function () {
    config(['services.anthropic.daily_limit_per_user' => 1, 'services.anthropic.daily_limit' => 2]);

    $this->postJson(route('tasks.parse'), ['text' => 'Tarefa'])->assertOk();

    // Muitos pedidos recusados do mesmo utilizador...
    foreach (range(1, 5) as $ignored) {
        $this->travel(TaskParseController::COOLDOWN + 1)->seconds();
        $this->postJson(route('tasks.parse'), ['text' => 'Tarefa'])->assertTooManyRequests();
    }

    // ...não impedem outro utilizador de usar o que resta do limite total
    $this->actingAs(User::factory()->create())->postJson(route('tasks.parse'), ['text' => 'Tarefa'])->assertOk();
});

it('respeita o limite diário total', function () {
    config(['services.anthropic.daily_limit' => 1]);

    $this->postJson(route('tasks.parse'), ['text' => 'Tarefa'])->assertOk();
    $this->actingAs(User::factory()->create())->postJson(route('tasks.parse'), ['text' => 'Tarefa'])->assertTooManyRequests();
});

it('o limite diário das tarefas é contado à parte do das sugestões', function () {
    config(['services.anthropic.daily_limit_per_user' => 1]);
    $this->assistant->suggestions = ['Passear na praia.'];

    $this->postJson(route('suggestions'), ['city' => 'Lisboa', 'interests' => 'praia'])->assertOk();
    $this->postJson(route('tasks.parse'), ['text' => 'Tarefa'])->assertOk();
});

it('responde 503 quando o assistente não está disponível', function () {
    $this->assistant->unavailable = true;

    $this->postJson(route('tasks.parse'), ['text' => 'Dentista amanhã'])
        ->assertStatus(503)
        ->assertExactJson(['message' => 'O assistente não está disponível neste momento. Pode criar a tarefa à mão.']);
});

it('exige sessão iniciada e email verificado', function () {
    auth()->logout();
    $this->postJson(route('tasks.parse'), ['text' => 'Tarefa'])->assertUnauthorized();

    $this->actingAs(User::factory()->unverified()->create());
    $this->postJson(route('tasks.parse'), ['text' => 'Tarefa'])->assertForbidden();

    expect($this->assistant->parseCalls)->toBe([]);
});
