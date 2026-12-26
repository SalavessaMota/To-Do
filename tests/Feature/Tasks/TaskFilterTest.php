<?php

use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Meio-dia de uma quarta-feira, para "hoje" ser igual em UTC e em Lisboa
    $this->travelTo('2026-06-17 12:00:00');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('mostra só as tarefas de hoje quando não há filtros', function () {
    $today = Task::factory()->for($this->user)->dueOn('2026-06-17')->create();
    Task::factory()->for($this->user)->dueOn('2026-06-18')->create();

    $this->get(route('tasks.index'))->assertInertia(fn (Assert $page) => $page
        ->component('Tasks/Index')
        ->has('tasks', 1)
        ->where('tasks.0.id', $today->id)
        ->where('filters.due_date', '2026-06-17')
        ->where('filters.state', 'all')
        ->where('filters.priority', 'all'));
});

it('mostra todos os dias quando a data vem vazia', function () {
    Task::factory()->for($this->user)->dueOn('2026-06-17')->create();
    Task::factory()->for($this->user)->dueOn('2026-06-20')->create();
    Task::factory()->for($this->user)->withoutDate()->create();

    $this->get(route('tasks.index', ['state' => 'all', 'priority' => 'all', 'due_date' => '']))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 3)->where('filters.due_date', null));
});

it('filtra por estado', function () {
    $done = Task::factory()->for($this->user)->completed()->create();
    $pending = Task::factory()->for($this->user)->create();

    $this->get(route('tasks.index', ['state' => 'completed']))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 1)->where('tasks.0.id', $done->id));

    $this->get(route('tasks.index', ['state' => 'pending']))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 1)->where('tasks.0.id', $pending->id));
});

it('filtra por prioridade e por data', function () {
    $match = Task::factory()->for($this->user)->dueOn('2026-06-20')->create(['priority' => 'high']);
    Task::factory()->for($this->user)->dueOn('2026-06-20')->create(['priority' => 'low']);
    Task::factory()->for($this->user)->dueOn('2026-06-21')->create(['priority' => 'high']);

    $this->get(route('tasks.index', ['priority' => 'high', 'due_date' => '2026-06-20']))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 1)->where('tasks.0.id', $match->id));
});

it('nunca mostra tarefas de outro utilizador', function () {
    Task::factory()->dueOn('2026-06-17')->create();

    $this->get(route('tasks.index'))->assertInertia(fn (Assert $page) => $page->has('tasks', 0));
});

it('rejeita filtros inválidos', function () {
    $this->get(route('tasks.index', ['state' => 'qualquer']))->assertSessionHasErrors('state');
    $this->get(route('tasks.index', ['priority' => 'urgent']))->assertSessionHasErrors('priority');
    $this->get(route('tasks.index', ['due_date' => '17/06/2026']))->assertSessionHasErrors('due_date');
});
