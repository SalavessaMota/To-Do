<?php

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->intruder = User::factory()->create();
    $this->task = Task::factory()->for($this->owner)->create(['title' => 'Tarefa do dono']);
});

it('redireciona visitantes para o login', function () {
    $this->get(route('tasks.index'))->assertRedirect(route('login'));
    $this->get(route('tasks.show', $this->task))->assertRedirect(route('login'));
    $this->patch(route('tasks.toggle', $this->task))->assertRedirect(route('login'));
});

it('deixa o dono ver e editar a sua tarefa', function () {
    $this->actingAs($this->owner);

    $this->get(route('tasks.show', $this->task))->assertOk();
    $this->get(route('tasks.edit', $this->task))->assertOk();
});

it('não deixa outro utilizador ver nem abrir a edição da tarefa', function () {
    $this->actingAs($this->intruder);

    $this->get(route('tasks.show', $this->task))->assertForbidden();
    $this->get(route('tasks.edit', $this->task))->assertForbidden();
});

it('não deixa outro utilizador alterar a tarefa', function () {
    $this->actingAs($this->intruder);

    $this->put(route('tasks.update', $this->task), ['title' => 'Alterada', 'priority' => 'low'])->assertForbidden();
    $this->patch(route('tasks.toggle', $this->task))->assertForbidden();

    $task = $this->task->fresh();

    expect($task->title)->toBe('Tarefa do dono');
    expect($task->completed)->toBeFalse();
});

it('não deixa outro utilizador eliminar um anexo', function () {
    Storage::fake('public');
    Storage::disk('public')->put('attachments/nota.txt', 'conteúdo');

    $file = $this->task->files()->create(['filename' => 'nota.txt', 'path' => 'attachments/nota.txt']);

    $this->actingAs($this->intruder)->delete(route('tasks.deleteFile', $file))->assertForbidden();

    $this->assertDatabaseHas('task_files', ['id' => $file->id]);
    Storage::disk('public')->assertExists('attachments/nota.txt');
});

it('deixa o dono eliminar um anexo e apaga o ficheiro do disco', function () {
    Storage::fake('public');
    Storage::disk('public')->put('attachments/nota.txt', 'conteúdo');

    $file = $this->task->files()->create(['filename' => 'nota.txt', 'path' => 'attachments/nota.txt']);

    $this->actingAs($this->owner)
        ->delete(route('tasks.deleteFile', $file))
        ->assertRedirect(route('tasks.edit', $this->task));

    $this->assertDatabaseMissing('task_files', ['id' => $file->id]);
    Storage::disk('public')->assertMissing('attachments/nota.txt');
});
