<?php

use App\Models\Task;
use App\Models\User;

/*
 * As listas pedem as ações rápidas (concluir, eliminar, recuperar) em JSON e recarregam os dados a seguir.
 * Os mesmos endereços continuam a redirecionar para a página anterior nos restantes pedidos.
 */

beforeEach(function () {
    $this->travelTo('2026-06-17 12:00:00');

    $this->user = User::factory()->create();
    $this->task = Task::factory()->for($this->user)->dueOn('2026-06-17')->create();
});

it('responde em JSON ao concluir uma tarefa', function () {
    $this->actingAs($this->user)
        ->patchJson(route('tasks.toggle', $this->task))
        ->assertOk()
        ->assertExactJson(['success' => true]);

    expect($this->task->fresh()->completed)->toBeTrue();
});

it('responde em JSON ao eliminar e ao recuperar uma tarefa', function () {
    $this->actingAs($this->user);

    $this->deleteJson(route('tasks.destroy', $this->task))->assertOk()->assertExactJson(['success' => true]);
    $this->assertSoftDeleted('tasks', ['id' => $this->task->id]);

    $this->patchJson(route('tasks.restore', $this->task))->assertOk()->assertExactJson(['success' => true]);
    expect($this->task->fresh()->trashed())->toBeFalse();
});

it('continua a redirecionar para a página anterior quando não é pedido JSON', function () {
    $this->actingAs($this->user);

    $this->from(route('dashboard'))->patch(route('tasks.toggle', $this->task))->assertRedirect(route('dashboard'));
    $this->from(route('tasks.index'))->delete(route('tasks.destroy', $this->task))->assertRedirect(route('tasks.index'));
    $this->from(route('tasks.index'))->patch(route('tasks.restore', $this->task))->assertRedirect(route('tasks.index'));
});

it('recusa em JSON as ações sobre tarefas de outra pessoa', function () {
    $this->actingAs(User::factory()->create());

    $this->patchJson(route('tasks.toggle', $this->task))->assertForbidden();
    $this->deleteJson(route('tasks.destroy', $this->task))->assertForbidden();

    $this->task->delete();
    $this->patchJson(route('tasks.restore', $this->task))->assertForbidden();

    $task = $this->task->fresh();

    expect($task->completed)->toBeFalse()
        ->and($task->trashed())->toBeTrue();
});

it('recusa em JSON quem não tem sessão iniciada ou não verificou o email', function () {
    $this->patchJson(route('tasks.toggle', $this->task))->assertUnauthorized();
    $this->deleteJson(route('tasks.destroy', $this->task))->assertUnauthorized();

    $unverified = User::factory()->unverified()->create();
    $own = Task::factory()->for($unverified)->create();

    $this->actingAs($unverified)->patchJson(route('tasks.toggle', $own))->assertForbidden();

    expect($own->fresh()->completed)->toBeFalse()
        ->and($this->task->fresh()->trashed())->toBeFalse();
});

it('responde 404 em JSON ao repetir a eliminação de uma tarefa já eliminada', function () {
    $this->actingAs($this->user);

    $this->deleteJson(route('tasks.destroy', $this->task))->assertOk();
    $this->deleteJson(route('tasks.destroy', $this->task))->assertNotFound();
});
