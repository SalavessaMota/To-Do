<?php

use App\Models\Subtask;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-06-17 12:00:00');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function subtaskTaskData(array $overrides = []): array
{
    return [
        'title' => 'Preparar a viagem',
        'notes' => '',
        'due_date' => '2026-06-18',
        'start_time' => '',
        'end_time' => '',
        'priority' => 'medium',
        ...$overrides,
    ];
}

it('cria uma tarefa com subtarefas, pela ordem enviada', function () {
    $this->post(route('tasks.store'), subtaskTaskData(['subtasks' => [
        ['title' => 'Comprar bilhetes', 'completed' => '0'],
        ['title' => 'Fazer a mala', 'completed' => '1'],
    ]]))->assertSessionHasNoErrors();

    $subtasks = $this->user->tasks()->sole()->subtasks;

    expect($subtasks->pluck('title')->all())->toBe(['Comprar bilhetes', 'Fazer a mala'])
        ->and($subtasks->pluck('completed')->all())->toBe([false, true])
        ->and($subtasks->pluck('position')->all())->toBe([0, 1]);
});

it('guarda o título das subtarefas cifrado', function () {
    $task = Task::factory()->for($this->user)->create();
    $task->subtasks()->create(['title' => 'Segredo', 'position' => 0]);

    expect(DB::table('subtasks')->value('title'))->not->toContain('Segredo');
});

it('ao editar atualiza, cria, reordena e apaga subtarefas', function () {
    $task = Task::factory()->for($this->user)->create();
    $keep = $task->subtasks()->create(['title' => 'Fica', 'position' => 0]);
    $drop = $task->subtasks()->create(['title' => 'Sai', 'position' => 1]);

    $this->put(route('tasks.update', $task), subtaskTaskData(['subtasks' => [
        ['title' => 'Nova'],
        ['id' => $keep->id, 'title' => 'Fica (editada)', 'completed' => '1'],
    ]]))->assertSessionHasNoErrors();

    $subtasks = $task->subtasks()->get();

    expect($subtasks->pluck('title')->all())->toBe(['Nova', 'Fica (editada)'])
        ->and($subtasks[1]->id)->toBe($keep->id)
        ->and($subtasks[1]->completed)->toBeTrue()
        ->and(Subtask::find($drop->id))->toBeNull();
});

it('ao editar sem subtarefas, a tarefa fica sem nenhuma', function () {
    $task = Task::factory()->for($this->user)->create();
    $task->subtasks()->create(['title' => 'Sai', 'position' => 0]);

    $this->put(route('tasks.update', $task), subtaskTaskData())->assertSessionHasNoErrors();

    expect($task->subtasks()->count())->toBe(0);
});

it('um id de subtarefa de outra tarefa não lhe toca: cria uma nova', function () {
    $foreign = Subtask::factory()->create(['title' => 'Alheia']);
    $task = Task::factory()->for($this->user)->create();

    $this->put(route('tasks.update', $task), subtaskTaskData(['subtasks' => [
        ['id' => $foreign->id, 'title' => 'Tentativa', 'completed' => '1'],
    ]]))->assertSessionHasNoErrors();

    expect($foreign->fresh()->title)->toBe('Alheia')
        ->and($foreign->fresh()->completed)->toBeFalse()
        ->and($task->subtasks()->sole()->id)->not->toBe($foreign->id);
});

it('valida as subtarefas', function (Closure $subtasks, string $field) {
    $this->post(route('tasks.store'), subtaskTaskData(['subtasks' => $subtasks()]))->assertSessionHasErrors($field);

    expect($this->user->tasks()->count())->toBe(0);
})->with([
    'sem título' => [fn () => [['title' => '']], 'subtasks.0.title'],
    'sem o campo do título' => [fn () => [['completed' => '1']], 'subtasks.0.title'],
    'título comprido' => [fn () => [['title' => str_repeat('a', 256)]], 'subtasks.0.title'],
    'a mais' => [fn () => array_fill(0, Subtask::MAX_PER_TASK + 1, ['title' => 'x']), 'subtasks'],
    'não é lista' => [fn () => 'abc', 'subtasks'],
    'item não é lista' => [fn () => ['abc'], 'subtasks.0'],
    'estado inválido' => [fn () => [['title' => 'x', 'completed' => 'talvez']], 'subtasks.0.completed'],
]);

it('mudar só as subtarefas atualiza a data de alteração da tarefa', function () {
    $task = Task::factory()->for($this->user)->create(['title' => 'Preparar a viagem', 'notes' => null, 'priority' => 'medium']);
    $subtask = $task->subtasks()->create(['title' => 'Passo', 'position' => 0]);
    $data = subtaskTaskData(['due_date' => $task->due_date, 'start_time' => $task->start_time, 'end_time' => $task->end_time]);
    $same = [['id' => $subtask->id, 'title' => 'Passo', 'completed' => '0']];

    $original = $task->fresh()->updated_at;

    $this->travel(5)->minutes();
    $this->put(route('tasks.update', $task), [...$data, 'subtasks' => $same])->assertSessionHasNoErrors();
    $unchanged = $task->fresh()->updated_at;

    // Guardar sem mudar nada não mexe na data
    expect($unchanged->eq($original))->toBeTrue();

    $this->travel(5)->minutes();
    $this->put(route('tasks.update', $task), [...$data, 'subtasks' => [['id' => $subtask->id, 'title' => 'Passo', 'completed' => '1']]]);
    $afterEdit = $task->fresh()->updated_at;

    $this->travel(5)->minutes();
    $this->put(route('tasks.update', $task), $data);

    expect($afterEdit->gt($unchanged))->toBeTrue()
        ->and($task->fresh()->updated_at->gt($afterEdit))->toBeTrue();
});

it('alterna o estado de uma subtarefa, em JSON e com redirecionamento', function () {
    $task = Task::factory()->for($this->user)->create();
    $subtask = $task->subtasks()->create(['title' => 'Passo', 'position' => 0]);

    $this->patchJson(route('tasks.subtasks.toggle', [$task, $subtask]))->assertOk()->assertExactJson(['success' => true]);
    expect($subtask->fresh()->completed)->toBeTrue();

    $this->from(route('dashboard'))->patch(route('tasks.subtasks.toggle', [$task, $subtask]))->assertRedirect(route('dashboard'));
    expect($subtask->fresh()->completed)->toBeFalse()
        // Concluir subtarefas não conclui a tarefa
        ->and($task->fresh()->completed)->toBeFalse();
});

it('um id repetido no pedido não faz perder subtarefas', function () {
    $task = Task::factory()->for($this->user)->create();
    $subtask = $task->subtasks()->create(['title' => 'Original', 'position' => 0]);

    $this->put(route('tasks.update', $task), subtaskTaskData(['subtasks' => [
        ['id' => $subtask->id, 'title' => 'A'],
        ['id' => $subtask->id, 'title' => 'B'],
    ]]))->assertSessionHasNoErrors();

    expect($task->subtasks()->get()->pluck('title')->all())->toBe(['A', 'B']);
});

it('alternar uma subtarefa atualiza a data de alteração da tarefa e não chega a tarefas na reciclagem', function () {
    $task = Task::factory()->for($this->user)->create();
    $subtask = $task->subtasks()->create(['title' => 'Passo', 'position' => 0]);
    $before = $task->fresh()->updated_at;

    $this->travel(5)->minutes();
    $this->patchJson(route('tasks.subtasks.toggle', [$task, $subtask]))->assertOk();

    expect($task->fresh()->updated_at->gt($before))->toBeTrue();

    $task->delete();
    $this->patchJson(route('tasks.subtasks.toggle', [$task, $subtask]))->assertNotFound();

    expect($subtask->fresh()->completed)->toBeTrue();
});

it('não deixa a tarefa criada a meio se as subtarefas falharem', function () {
    App\Models\Subtask::creating(fn () => throw new RuntimeException('falha simulada'));

    $this->withoutExceptionHandling();

    expect(fn () => $this->post(route('tasks.store'), subtaskTaskData(['subtasks' => [['title' => 'Passo']]])))
        ->toThrow(RuntimeException::class);

    expect($this->user->tasks()->count())->toBe(0);
});

it('não deixa alternar subtarefas de outra pessoa, nem pela tarefa errada', function () {
    $foreign = Subtask::factory()->create();
    $own = Task::factory()->for($this->user)->create();

    $this->patchJson(route('tasks.subtasks.toggle', [$foreign->task_id, $foreign]))->assertForbidden();
    // Tarefa do próprio com subtarefa de outra: a rota não a encontra
    $this->patchJson(route('tasks.subtasks.toggle', [$own, $foreign]))->assertNotFound();

    expect($foreign->fresh()->completed)->toBeFalse();
});

it('exige sessão iniciada para alternar subtarefas', function () {
    $subtask = Subtask::factory()->create();

    auth()->logout();

    $this->patchJson(route('tasks.subtasks.toggle', [$subtask->task_id, $subtask]))->assertUnauthorized();
});

it('envia as subtarefas nas listas e nas páginas da tarefa, sem campos internos', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-17')->create();
    $task->subtasks()->create(['title' => 'Segundo', 'position' => 1, 'completed' => true]);
    $task->subtasks()->create(['title' => 'Primeiro', 'position' => 0]);

    $expect = fn (Assert $page, string $path) => $page
        ->has("$path.subtasks", 2)
        ->where("$path.subtasks.0.title", 'Primeiro')
        ->where("$path.subtasks.1.completed", true)
        ->missing("$path.subtasks.0.task_id")
        ->missing("$path.subtasks.0.created_at");

    $this->get(route('tasks.index'))->assertInertia(fn (Assert $page) => $expect($page, 'tasks.0'));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $expect($page, 'todayTasks.0'));
    $this->get(route('tasks.show', $task))->assertInertia(fn (Assert $page) => $expect($page, 'task'));
    $this->get(route('tasks.edit', $task))->assertInertia(fn (Assert $page) => $expect($page, 'task'));
});

it('a reciclagem mantém as subtarefas e a eliminação definitiva apaga-as', function () {
    $task = Task::factory()->for($this->user)->create();
    $task->subtasks()->create(['title' => 'Passo', 'position' => 0]);

    $task->delete();
    $this->assertDatabaseCount('subtasks', 1);

    $task->restore();
    expect($task->subtasks()->count())->toBe(1);

    $task->forceDelete();
    $this->assertDatabaseCount('subtasks', 0);
});
