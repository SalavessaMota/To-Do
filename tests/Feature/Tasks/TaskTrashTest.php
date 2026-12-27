<?php

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');

    $this->travelTo('2026-06-17 12:00:00');

    $this->owner = User::factory()->create();
    $this->task = Task::factory()->for($this->owner)->dueOn('2026-06-17')->create();

    Storage::disk('local')->put('attachments/nota.txt', 'conteúdo');
    $this->file = $this->task->files()->create(['filename' => 'nota.txt', 'path' => 'attachments/nota.txt']);
});

it('eliminar manda a tarefa para a reciclagem e mantém os anexos', function () {
    $this->actingAs($this->owner)->delete(route('tasks.destroy', $this->task))->assertRedirect();

    $this->assertSoftDeleted('tasks', ['id' => $this->task->id]);
    $this->assertDatabaseHas('task_files', ['id' => $this->file->id]);
    Storage::disk('local')->assertExists('attachments/nota.txt');
});

it('uma tarefa na reciclagem deixa de aparecer e de estar acessível', function () {
    $this->task->delete();

    $this->actingAs($this->owner);

    $this->get(route('tasks.index'))->assertInertia(fn (Assert $page) => $page->has('tasks', 0));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('todayTasks', 0));
    $this->get(route('tasks.show', $this->task))->assertNotFound();
    $this->patch(route('tasks.toggle', $this->task))->assertNotFound();
});

it('o dono pode recuperar a tarefa, com os anexos intactos', function () {
    $this->task->delete();

    $this->actingAs($this->owner)->patch(route('tasks.restore', $this->task))->assertRedirect();

    expect($this->task->fresh()->trashed())->toBeFalse();
    expect($this->task->files()->count())->toBe(1);
    Storage::disk('local')->assertExists('attachments/nota.txt');
});

it('outro utilizador não pode recuperar a tarefa', function () {
    $this->task->delete();

    $this->actingAs(User::factory()->create())->patch(route('tasks.restore', $this->task))->assertForbidden();

    expect($this->task->fresh()->trashed())->toBeTrue();
});

it('a eliminação definitiva apaga os anexos do disco', function () {
    $this->task->forceDelete();

    $this->assertDatabaseMissing('tasks', ['id' => $this->task->id]);
    $this->assertDatabaseMissing('task_files', ['id' => $this->file->id]);
    Storage::disk('local')->assertMissing('attachments/nota.txt');
});

it('a limpeza agendada só apaga de vez o que está na reciclagem há mais de 30 dias', function () {
    $recent = Task::factory()->for($this->owner)->create();
    $active = Task::factory()->for($this->owner)->create();

    $this->task->delete();

    $this->travel(20)->days();
    $recent->delete();

    $this->travel(11)->days();
    $this->artisan('model:prune', ['--model' => [Task::class]])->assertSuccessful();

    $this->assertDatabaseMissing('tasks', ['id' => $this->task->id]);
    Storage::disk('local')->assertMissing('attachments/nota.txt');

    $this->assertSoftDeleted('tasks', ['id' => $recent->id]);
    $this->assertNotSoftDeleted('tasks', ['id' => $active->id]);
});

it('tem a limpeza da reciclagem agendada', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('model:prune')
        ->assertSuccessful();
});

it('não apaga os anexos se a conta não chegar a ser apagada', function () {
    // Uma falha a meio desfaz a eliminação da conta; os ficheiros só saem do disco depois do commit, por isso ficam intactos
    User::deleted(fn () => throw new RuntimeException('falha simulada'));

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($this->owner)->delete(route('profile.destroy'), ['password' => 'password']))
        ->toThrow(RuntimeException::class, 'falha simulada');

    $this->assertDatabaseHas('users', ['id' => $this->owner->id]);
    $this->assertDatabaseHas('tasks', ['id' => $this->task->id]);
    $this->assertDatabaseHas('task_files', ['id' => $this->file->id]);
    Storage::disk('local')->assertExists('attachments/nota.txt');
});

it('apagar a conta apaga todas as tarefas, a reciclagem e os anexos', function () {
    $trashed = Task::factory()->for($this->owner)->create();
    Storage::disk('local')->put('attachments/antigo.txt', 'conteúdo');
    $trashed->files()->create(['filename' => 'antigo.txt', 'path' => 'attachments/antigo.txt']);
    $trashed->delete();

    $other = Task::factory()->create();
    Storage::disk('local')->put('attachments/alheio.txt', 'conteúdo');
    $other->files()->create(['filename' => 'alheio.txt', 'path' => 'attachments/alheio.txt']);

    $this->actingAs($this->owner)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect('/');

    expect(Task::withTrashed()->where('user_id', $this->owner->id)->count())->toBe(0);
    Storage::disk('local')->assertMissing('attachments/nota.txt');
    Storage::disk('local')->assertMissing('attachments/antigo.txt');

    // As tarefas e os ficheiros de outros utilizadores não são tocados
    $this->assertDatabaseHas('tasks', ['id' => $other->id]);
    Storage::disk('local')->assertExists('attachments/alheio.txt');
});
