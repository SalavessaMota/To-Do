<?php

use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('devolve só as tarefas do utilizador dentro do intervalo', function () {
    $first = Task::factory()->for($this->user)->dueOn('2026-06-15')->create();
    $last = Task::factory()->for($this->user)->dueOn('2026-06-21')->create();
    Task::factory()->for($this->user)->dueOn('2026-06-14')->create();
    Task::factory()->for($this->user)->dueOn('2026-06-22')->create();
    Task::factory()->for($this->user)->withoutDate()->create();
    Task::factory()->dueOn('2026-06-17')->create();

    // Tal como o FullCalendar envia: início inclusivo, fim exclusivo, com o desvio do browser
    $response = $this->getJson(route('tasks.calendar.events', [
        'start' => '2026-06-15T00:00:00+01:00',
        'end' => '2026-06-22T00:00:00+01:00',
    ]));

    $response->assertOk()->assertJsonCount(2, 'tasks');

    expect($response->json('tasks.*.id'))->toBe([$first->id, $last->id]);
    expect($response->json('tasks.0'))->toHaveKey('files');
});

it('abre a página do calendário sem enviar as tarefas todas', function () {
    Task::factory()->for($this->user)->count(3)->create();

    $this->get(route('tasks.calendar'))->assertInertia(fn (Assert $page) => $page
        ->component('Tasks/Calendar')
        ->missing('tasks'));
});

it('exige um intervalo válido', function () {
    $this->getJson(route('tasks.calendar.events'))->assertJsonValidationErrors(['start', 'end']);

    $this->getJson(route('tasks.calendar.events', ['start' => '2026-06-21', 'end' => '2026-06-15']))
        ->assertJsonValidationErrors('end');

    $this->getJson(route('tasks.calendar.events', ['start' => 'ontem à tarde', 'end' => '2026-06-15']))
        ->assertJsonValidationErrors('start');
});
