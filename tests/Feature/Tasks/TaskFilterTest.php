<?php

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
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

it('mostra 50 tarefas de cada vez e diz se há mais', function () {
    Task::factory()->for($this->user)->dueOn('2026-06-17')->count(51)->create();

    $this->get(route('tasks.index'))->assertInertia(fn (Assert $page) => $page
        ->has('tasks', 50)
        ->where('limit', 50)
        ->where('pageSize', 50)
        ->where('hasMore', true));

    // "Carregar mais" pede a mesma lista com um limite maior
    $this->get(route('tasks.index', ['due_date' => '2026-06-17', 'limit' => 100]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('tasks', 51)
            ->where('limit', 100)
            ->where('hasMore', false));
});

it('não oferece mais tarefas quando o limite coincide com o total', function () {
    Task::factory()->for($this->user)->dueOn('2026-06-17')->count(50)->create();

    $this->get(route('tasks.index'))->assertInertia(fn (Assert $page) => $page
        ->has('tasks', 50)
        ->where('hasMore', false));
});

it('deixa de oferecer mais tarefas no limite máximo', function () {
    // 1001 tarefas inseridas em bloco (o título cifrado é igual em todas, para ser rápido)
    $row = [
        'user_id' => $this->user->id,
        'title' => Crypt::encryptString('Tarefa'),
        'due_date' => '2026-06-17',
        'priority' => 'low',
        'completed' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ];

    foreach (array_chunk(array_fill(0, 1001, $row), 250) as $chunk) {
        Task::insert($chunk);
    }

    $this->get(route('tasks.index', ['due_date' => '2026-06-17', 'limit' => 999]))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 999)->where('hasMore', true));

    // Há mais uma tarefa, mas pedir um limite acima de 1000 seria recusado
    $this->get(route('tasks.index', ['due_date' => '2026-06-17', 'limit' => 1000]))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 1000)->where('hasMore', false));
});

it('ordena por data e hora, com as tarefas sem data no fim', function () {
    $undated = Task::factory()->for($this->user)->withoutDate()->create();
    $late = Task::factory()->for($this->user)->dueOn('2026-06-20')->create(['start_time' => '15:00', 'end_time' => '16:00']);
    $early = Task::factory()->for($this->user)->dueOn('2026-06-20')->create(['start_time' => '09:00', 'end_time' => '10:00']);
    $first = Task::factory()->for($this->user)->dueOn('2026-06-18')->create();

    $this->get(route('tasks.index', ['state' => 'all']))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.0.id', $first->id)
        ->where('tasks.1.id', $early->id)
        ->where('tasks.2.id', $late->id)
        ->where('tasks.3.id', $undated->id));
});

it('rejeita filtros inválidos', function () {
    $this->get(route('tasks.index', ['limit' => 0]))->assertSessionHasErrors('limit');
    $this->get(route('tasks.index', ['limit' => 5000]))->assertSessionHasErrors('limit');
    $this->get(route('tasks.index', ['state' => 'qualquer']))->assertSessionHasErrors('state');
    $this->get(route('tasks.index', ['priority' => 'urgent']))->assertSessionHasErrors('priority');
    $this->get(route('tasks.index', ['due_date' => '17/06/2026']))->assertSessionHasErrors('due_date');
});
