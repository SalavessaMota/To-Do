<?php

use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('separa as tarefas em atrasadas, de hoje e futuras', function () {
    $this->travelTo('2026-06-17 12:00:00');

    $user = User::factory()->create();

    $today = Task::factory()->for($user)->dueOn('2026-06-17')->create();
    $overdue = Task::factory()->for($user)->dueOn('2026-06-10')->create();
    Task::factory()->for($user)->dueOn('2026-06-10')->completed()->create();
    $future = Task::factory()->for($user)->dueOn('2026-06-30')->create();
    Task::factory()->dueOn('2026-06-17')->create();

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->has('todayTasks', 1)
        ->where('todayTasks.0.id', $today->id)
        ->has('uncompletedPastTasks', 1)
        ->where('uncompletedPastTasks.0.id', $overdue->id)
        ->has('futureTasks', 1)
        ->where('futureTasks.0.id', $future->id));
});

it('conta no gráfico a semana de segunda a domingo, incluindo a segunda-feira', function () {
    // Quarta-feira; a semana vai de 2026-06-15 (segunda) a 2026-06-21 (domingo)
    $this->travelTo('2026-06-17 12:00:00');

    $user = User::factory()->create();

    Task::factory()->for($user)->dueOn('2026-06-15')->count(2)->create(['priority' => 'high']);
    Task::factory()->for($user)->dueOn('2026-06-15')->create(['priority' => 'low']);
    Task::factory()->for($user)->dueOn('2026-06-21')->create(['priority' => 'medium']);
    Task::factory()->for($user)->dueOn('2026-06-14')->create(['priority' => 'high']);
    Task::factory()->for($user)->dueOn('2026-06-22')->create(['priority' => 'high']);
    Task::factory()->dueOn('2026-06-15')->create(['priority' => 'high']);

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('chartData', 7)
        ->where('chartData.0', ['date' => '2026-06-15', 'high' => 2, 'medium' => 0, 'low' => 1])
        ->where('chartData.2', ['date' => '2026-06-17', 'high' => 0, 'medium' => 0, 'low' => 0])
        ->where('chartData.6', ['date' => '2026-06-21', 'high' => 0, 'medium' => 1, 'low' => 0]));
});

it('usa o fuso horário do utilizador para decidir que dia é hoje', function () {
    // 23:30 em UTC do dia 15 já é 00:30 do dia 16 em Lisboa (hora de verão)
    $this->travelTo('2026-06-15 23:30:00');

    $lisbon = User::factory()->create(['timezone' => 'Europe/Lisbon']);
    $utc = User::factory()->create(['timezone' => 'UTC']);

    expect($lisbon->today())->toBe('2026-06-16');
    expect($utc->today())->toBe('2026-06-15');

    $task = Task::factory()->for($lisbon)->dueOn('2026-06-16')->create();

    $this->actingAs($lisbon)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('todayTasks', 1)
        ->where('todayTasks.0.id', $task->id)
        ->has('futureTasks', 0));

    // Para quem está em Lisboa o dia 15 já passou; em UTC ainda é hoje
    $payload = ['title' => 'Dia 15', 'priority' => 'low', 'due_date' => '2026-06-15'];

    $this->actingAs($lisbon)->post(route('tasks.store'), $payload)->assertSessionHasErrors('due_date');
    $this->actingAs($utc)->post(route('tasks.store'), $payload)->assertSessionHasNoErrors();
});
