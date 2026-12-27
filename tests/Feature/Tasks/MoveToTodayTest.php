<?php

use App\Models\Task;
use App\Models\User;

beforeEach(function () {
    // Quarta-feira ao meio-dia: "hoje" é o mesmo dia em UTC e em Lisboa
    $this->travelTo('2026-06-17 12:00:00');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('passa para hoje uma tarefa atrasada e mantém as horas', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-10')->create(['start_time' => '09:00', 'end_time' => '10:00']);

    $this->patchJson(route('tasks.move-to-today', $task))->assertOk()->assertExactJson(['success' => true, 'moved' => 1]);

    $task->refresh();

    expect($task->due_date)->toStartWith('2026-06-17')
        ->and($task->start_time)->toBe('09:00:00')
        ->and($task->end_time)->toBe('10:00:00');
});

it('redireciona para a página anterior quando não é pedido JSON', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-10')->create();

    $this->from(route('dashboard'))->patch(route('tasks.move-to-today', $task))->assertRedirect(route('dashboard'));
    $this->from(route('dashboard'))->patch(route('tasks.overdue.move-to-today'))->assertRedirect(route('dashboard'));
});

it('usa o hoje do fuso horário do utilizador', function () {
    // 23:30 UTC de dia 17 já é dia 18 em Tóquio
    $this->travelTo('2026-06-17 23:30:00');
    $user = User::factory()->create(['timezone' => 'Asia/Tokyo']);
    $task = Task::factory()->for($user)->dueOn('2026-06-10')->create();

    $this->actingAs($user)->patchJson(route('tasks.move-to-today', $task))->assertOk();

    expect($task->fresh()->due_date)->toStartWith('2026-06-18');
});

it('recusa passar para hoje o que não está atrasado', function (Closure $make) {
    $task = $make($this->user);
    $before = $task->due_date;

    $this->patchJson(route('tasks.move-to-today', $task))->assertUnprocessable();

    expect($task->fresh()->due_date)->toBe($before);
})->with([
    'de hoje' => [fn (User $user) => Task::factory()->for($user)->dueOn('2026-06-17')->create()],
    'futura' => [fn (User $user) => Task::factory()->for($user)->dueOn('2026-06-20')->create()],
    'concluída' => [fn (User $user) => Task::factory()->for($user)->dueOn('2026-06-10')->completed()->create()],
    'sem data' => [fn (User $user) => Task::factory()->for($user)->withoutDate()->create()],
]);

it('passa para hoje todas as atrasadas por concluir, e só essas', function () {
    $overdue = Task::factory()->for($this->user)->count(3)->dueOn('2026-06-10')->create();
    $done = Task::factory()->for($this->user)->dueOn('2026-06-10')->completed()->create();
    $future = Task::factory()->for($this->user)->dueOn('2026-06-20')->create();
    $trashed = Task::factory()->for($this->user)->dueOn('2026-06-10')->create();
    $trashed->delete();
    $foreign = Task::factory()->dueOn('2026-06-10')->create();

    $this->patchJson(route('tasks.overdue.move-to-today'))->assertOk()->assertExactJson(['success' => true, 'moved' => 3]);

    expect($overdue->map->fresh()->every(fn (Task $task) => str_starts_with($task->due_date, '2026-06-17')))->toBeTrue()
        ->and($done->fresh()->due_date)->toStartWith('2026-06-10')
        ->and($future->fresh()->due_date)->toStartWith('2026-06-20')
        ->and(Task::withTrashed()->find($trashed->id)->due_date)->toStartWith('2026-06-10')
        ->and($foreign->fresh()->due_date)->toStartWith('2026-06-10');
});

it('sem tarefas atrasadas, não move nada', function () {
    Task::factory()->for($this->user)->dueOn('2026-06-17')->create();

    $this->patchJson(route('tasks.overdue.move-to-today'))->assertOk()->assertExactJson(['success' => true, 'moved' => 0]);
});

it('não deixa passar para hoje tarefas de outra pessoa nem da reciclagem', function () {
    $foreign = Task::factory()->dueOn('2026-06-10')->create();
    $trashed = Task::factory()->for($this->user)->dueOn('2026-06-10')->create();
    $trashed->delete();

    $this->patchJson(route('tasks.move-to-today', $foreign))->assertForbidden();
    $this->patchJson(route('tasks.move-to-today', $trashed))->assertNotFound();

    expect($foreign->fresh()->due_date)->toStartWith('2026-06-10');
});

it('exige sessão iniciada e email verificado', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-10')->create();

    auth()->logout();
    $this->patchJson(route('tasks.move-to-today', $task))->assertUnauthorized();
    $this->patchJson(route('tasks.overdue.move-to-today'))->assertUnauthorized();

    $this->actingAs(User::factory()->unverified()->create());
    $this->patchJson(route('tasks.overdue.move-to-today'))->assertForbidden();
});

it('numa tarefa que se repete, passar para hoje adia só essa ocorrência: a série mantém-se', function (string $route) {
    // Renda no dia 1, todos os meses, com fim já passado
    $task = Task::factory()->for($this->user)->dueOn('2026-06-01')->create([
        'recurrence' => 'monthly',
        'recurrence_until' => '2026-06-05',
    ]);

    $this->patchJson($route === 'one' ? route('tasks.move-to-today', $task) : route('tasks.overdue.move-to-today'))->assertOk();

    $task->refresh();

    expect($task->due_date)->toStartWith('2026-06-17')
        // O fim estende-se até esta ocorrência; a data de partida da série não muda
        ->and($task->recurrence_until)->toStartWith('2026-06-17')
        ->and($task->recurrence_anchor)->toStartWith('2026-06-01');
})->with(['uma' => ['one'], 'todas' => ['all']]);

it('depois de passada para hoje, a ocorrência seguinte volta ao dia da série', function (string $recurrence, string $dueDate, string $expected) {
    $task = Task::factory()->for($this->user)->dueOn($dueDate)->create(['recurrence' => $recurrence]);

    $this->patchJson(route('tasks.move-to-today', $task))->assertOk();
    $this->patchJson(route('tasks.toggle', $task))->assertOk();

    expect($this->user->tasks()->where('completed', false)->sole()->due_date)->toStartWith($expected);
})->with([
    // 1 de junho, mensal, passada para 17 de junho: a seguinte é 1 de julho
    'mensal' => ['monthly', '2026-06-01', '2026-07-01'],
    // Segunda-feira 8 de junho, semanal, passada para quarta 17: a seguinte é segunda 22
    'semanal' => ['weekly', '2026-06-08', '2026-06-22'],
    'diária' => ['daily', '2026-06-10', '2026-06-18'],
]);

it('a fronteira do dia é a do fuso horário do utilizador, também para todas as atrasadas', function () {
    // 23:30 UTC de dia 17 já é dia 18 em Tóquio: uma tarefa de dia 17 está atrasada lá, mas não em UTC
    $this->travelTo('2026-06-17 23:30:00');
    $user = User::factory()->create(['timezone' => 'Asia/Tokyo']);
    $task = Task::factory()->for($user)->dueOn('2026-06-17')->create();

    $this->actingAs($user)->patchJson(route('tasks.overdue.move-to-today'))->assertOk()->assertJsonPath('moved', 1);

    expect($task->fresh()->due_date)->toStartWith('2026-06-18');
});
