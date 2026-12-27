<?php

use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-06-17 12:00:00');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->work = Tag::factory()->for($this->user)->create(['name' => 'Trabalho', 'color' => 'blue']);
    $this->home = Tag::factory()->for($this->user)->create(['name' => 'Casa', 'color' => 'green']);
});

function taskData(array $overrides = []): array
{
    return [
        'title' => 'Tarefa com etiquetas',
        'notes' => '',
        'due_date' => '2026-06-18',
        'start_time' => '',
        'end_time' => '',
        'priority' => 'medium',
        ...$overrides,
    ];
}

it('cria uma tarefa com etiquetas', function () {
    $this->post(route('tasks.store'), taskData(['tags' => [$this->work->id, $this->home->id]]))
        ->assertSessionHasNoErrors();

    $task = $this->user->tasks()->sole();

    expect($task->tags->pluck('id')->sort()->values()->all())
        ->toBe(collect([$this->work->id, $this->home->id])->sort()->values()->all());
});

it('cria uma tarefa sem etiquetas', function () {
    $this->post(route('tasks.store'), taskData())->assertSessionHasNoErrors();

    expect($this->user->tasks()->sole()->tags)->toHaveCount(0);
});

it('recusa etiquetas de outra pessoa ou inexistentes', function (Closure $tagId) {
    $this->post(route('tasks.store'), taskData(['tags' => [$this->work->id, $tagId()]]))
        ->assertSessionHasErrors('tags.1');

    expect($this->user->tasks()->count())->toBe(0);
})->with([
    'de outra pessoa' => [fn () => Tag::factory()->create()->id],
    'inexistente' => [fn () => 999999],
    'não numérica' => [fn () => 'abc'],
]);

it('recusa mais etiquetas do que o limite por tarefa', function () {
    $tags = Tag::factory()->for($this->user)->count(Tag::MAX_PER_TASK + 1)->create();

    $this->post(route('tasks.store'), taskData(['tags' => $tags->pluck('id')->all()]))
        ->assertSessionHasErrors('tags');
});

it('ao editar, as etiquetas enviadas substituem as anteriores', function () {
    $task = Task::factory()->for($this->user)->create();
    $task->tags()->attach($this->work);

    $this->put(route('tasks.update', $task), taskData(['tags' => [$this->home->id]]))->assertSessionHasNoErrors();

    expect($task->tags()->pluck('tags.id')->all())->toBe([$this->home->id]);
});

it('ao editar sem etiquetas, a tarefa fica sem nenhuma', function () {
    // Um formulário com ficheiros não consegue enviar uma lista vazia: a ausência do campo significa "nenhuma"
    $task = Task::factory()->for($this->user)->create();
    $task->tags()->attach([$this->work->id, $this->home->id]);

    $this->put(route('tasks.update', $task), taskData())->assertSessionHasNoErrors();

    expect($task->tags()->count())->toBe(0);
});

it('concluir ou reagendar uma tarefa não mexe nas etiquetas', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-18')->create();
    $task->tags()->attach($this->work);

    $this->patch(route('tasks.toggle', $task));
    $this->putJson(route('tasks.reschedule', $task), ['due_date' => '2026-06-20'])->assertOk();

    expect($task->tags()->count())->toBe(1);
});

it('envia as etiquetas de cada tarefa nas listas, só com id, nome e cor', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-17')->create();
    $task->tags()->attach($this->work);

    $expectTag = fn (Assert $tag) => $tag
        ->where('id', $this->work->id)
        ->where('name', 'Trabalho')
        ->where('color', 'blue');

    $this->get(route('tasks.index'))->assertInertia(fn (Assert $page) => $page
        ->has('tasks.0.tags', 1)
        ->has('tasks.0.tags.0', $expectTag));

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('todayTasks.0.tags', 1)
        ->has('todayTasks.0.tags.0', $expectTag));

    $this->get(route('tasks.show', $task))->assertInertia(fn (Assert $page) => $page
        ->has('task.tags.0', $expectTag));

    $this->get(route('tasks.index'))->assertInertia(fn (Assert $page) => $page
        ->missing('tasks.0.tags.0.pivot')
        ->missing('tasks.0.tags.0.user_id'));
});

it('os formulários de criar e editar recebem as etiquetas do utilizador, por nome', function () {
    Tag::factory()->create(['name' => 'De outra pessoa']);
    $task = Task::factory()->for($this->user)->create();
    $task->tags()->attach($this->work);

    $this->get(route('tasks.create'))->assertInertia(fn (Assert $page) => $page
        ->has('tags', 2)
        ->where('tags.0.name', 'Casa')
        ->where('tags.1.name', 'Trabalho'));

    $this->get(route('tasks.edit', $task))->assertInertia(fn (Assert $page) => $page
        ->has('tags', 2)
        ->has('task.tags', 1)
        ->where('task.tags.0.id', $this->work->id));
});

it('filtra a lista por etiqueta', function () {
    $tagged = Task::factory()->for($this->user)->dueOn('2026-06-20')->create();
    $tagged->tags()->attach($this->work);
    Task::factory()->for($this->user)->dueOn('2026-06-17')->create()->tags()->attach($this->home);
    Task::factory()->for($this->user)->dueOn('2026-06-17')->create();

    // Só com o filtro de etiqueta, mostram-se todos os dias
    $this->get(route('tasks.index', ['tag' => $this->work->id]))->assertInertia(fn (Assert $page) => $page
        ->has('tasks', 1)
        ->where('tasks.0.id', $tagged->id)
        ->where('filters.tag', $this->work->id)
        ->where('filters.due_date', null)
        ->has('tags', 2));
});

it('sem filtro de etiqueta, o filtro vem a nulo e a lista não muda', function () {
    Task::factory()->for($this->user)->dueOn('2026-06-17')->create();

    $this->get(route('tasks.index'))->assertInertia(fn (Assert $page) => $page
        ->has('tasks', 1)
        ->where('filters.tag', null));
});

it('uma etiqueta de outra pessoa ou já apagada conta como sem filtro', function (Closure $tagId) {
    $foreignTask = Task::factory()->dueOn('2026-06-17')->create();
    $own = Task::factory()->for($this->user)->dueOn('2026-06-17')->create();

    $this->get(route('tasks.index', ['tag' => $tagId($foreignTask)]))->assertInertia(fn (Assert $page) => $page
        ->has('tasks', 1)
        ->where('tasks.0.id', $own->id)
        ->where('filters.tag', null));
})->with([
    'de outra pessoa' => [function (Task $foreignTask) {
        $tag = Tag::factory()->for($foreignTask->user)->create();
        $foreignTask->tags()->attach($tag);

        return $tag->id;
    }],
    'apagada' => [fn () => 999999],
]);

it('combina o filtro de etiqueta com os outros filtros', function () {
    $match = Task::factory()->for($this->user)->dueOn('2026-06-17')->completed()->create();
    $pending = Task::factory()->for($this->user)->dueOn('2026-06-17')->create();
    $otherDay = Task::factory()->for($this->user)->dueOn('2026-06-18')->completed()->create();

    foreach ([$match, $pending, $otherDay] as $task) {
        $task->tags()->attach($this->work);
    }

    $this->get(route('tasks.index', ['tag' => $this->work->id, 'state' => 'completed', 'due_date' => '2026-06-17']))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 1)->where('tasks.0.id', $match->id));
});

it('recusa etiquetas repetidas, que não venham numa lista, ou de outra pessoa ao editar', function () {
    $task = Task::factory()->for($this->user)->create();
    $task->tags()->attach($this->work);

    $this->put(route('tasks.update', $task), taskData(['tags' => [$this->home->id, $this->home->id]]))
        ->assertSessionHasErrors('tags.0');
    $this->put(route('tasks.update', $task), taskData(['tags' => 'abc']))->assertSessionHasErrors('tags');
    $this->put(route('tasks.update', $task), taskData(['tags' => [Tag::factory()->create()->id]]))
        ->assertSessionHasErrors('tags.0');

    expect($task->tags()->pluck('tags.id')->all())->toBe([$this->work->id]);
});

it('mudar só as etiquetas atualiza a data de alteração da tarefa', function () {
    $task = Task::factory()->for($this->user)->create(['title' => 'Tarefa com etiquetas', 'notes' => null, 'priority' => 'medium']);
    $data = taskData(['due_date' => $task->due_date, 'start_time' => $task->start_time, 'end_time' => $task->end_time]);

    $this->travel(5)->minutes();
    $this->put(route('tasks.update', $task), $data)->assertSessionHasNoErrors();
    $unchanged = $task->fresh()->updated_at;

    $this->travel(5)->minutes();
    $this->put(route('tasks.update', $task), [...$data, 'tags' => [$this->work->id]])->assertSessionHasNoErrors();

    expect($task->fresh()->updated_at->gt($unchanged))->toBeTrue();
});

it('a eliminação definitiva de uma tarefa apaga as ligações às etiquetas, mas não as etiquetas', function () {
    $task = Task::factory()->for($this->user)->create();
    $task->tags()->attach([$this->work->id, $this->home->id]);

    $task->delete();
    $this->assertDatabaseCount('tag_task', 2);

    $task->forceDelete();

    $this->assertDatabaseCount('tag_task', 0);
    $this->assertDatabaseCount('tags', 2);
});
