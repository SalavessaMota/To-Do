<?php

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

it('permite criar uma tarefa válida', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = $this->post(route('tasks.store'), [
        'title' => 'Tarefa válida',
        'due_date' => $user->today(),
        'priority' => 'medium',
    ]);

    $response->assertRedirect();

    $task = Task::first();

    expect($task->user_id)->toBe($user->id);
    expect($task->title)->toBe('Tarefa válida');
    expect($task->due_date)->toBe($user->today());
    expect($task->priority)->toBe('medium');
});

it('não permite criar uma tarefa sem título', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = $this->post(route('tasks.store'), [
        'due_date' => $user->today(),
        'priority' => 'low',
    ]);

    $response->assertSessionHasErrors('title');
    $this->assertDatabaseCount('tasks', 0);
});

it('não permite criar tarefa com prioridade inválida', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = $this->post(route('tasks.store'), [
        'title' => 'Tarefa com prioridade inválida',
        'priority' => 'urgent',
    ]);

    $response->assertSessionHasErrors('priority');
    $this->assertDatabaseCount('tasks', 0);
});

it('não permite criar tarefa com horário inválido', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = $this->post(route('tasks.store'), [
        'title' => 'Tarefa com horário inválido',
        'priority' => 'high',
        'start_time' => '14:00',
        'end_time' => '13:00',
    ]);

    $response->assertSessionHasErrors('end_time');
    $this->assertDatabaseCount('tasks', 0);
});

it('permite atualizar uma tarefa', function () {
    $user = User::factory()->create();
    $task = Task::factory()->create([
        'user_id' => $user->id,
        'title' => 'Antiga tarefa',
        'priority' => 'low',
    ]);

    $this->actingAs($user);

    $response = $this->put(route('tasks.update', $task), [
        'title' => 'Tarefa atualizada',
        'priority' => 'high',
    ]);

    $response->assertRedirect();

    $task = Task::first();
    expect($task->title)->toBe('Tarefa atualizada');
    expect($task->user_id)->toBe($user->id);
});

it('permite marcar tarefa como concluída', function () {
    $user = User::factory()->create();
    $task = Task::factory()->create([
        'user_id' => $user->id,
        'completed' => false,
    ]);

    $this->actingAs($user);

    $response = $this->put(route('tasks.update', $task), [
        'completed' => true,
        'title' => $task->title,
        'priority' => $task->priority ?? 'low',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('tasks', [
        'id' => $task->id,
        'completed' => true,
    ]);
});

it('permite apagar uma tarefa', function () {
    $user = User::factory()->create();
    $task = Task::factory()->create([
        'user_id' => $user->id,
    ]);

    $this->actingAs($user);

    $this->delete(route('tasks.destroy', $task))->assertRedirect();

    // A tarefa vai para a reciclagem; só é apagada de vez mais tarde
    $this->assertSoftDeleted('tasks', [
        'id' => $task->id,
    ]);
});

it('não permite a um utilizador apagar tarefa de outro', function () {
    $user = User::factory()->create();
    $outroUser = User::factory()->create();

    $tarefaDoOutro = Task::factory()->create([
        'user_id' => $outroUser->id,
    ]);

    $this->actingAs($user);

    $response = $this->delete(route('tasks.destroy', $tarefaDoOutro));

    $response->assertForbidden();
    $this->assertDatabaseHas('tasks', [
        'id' => $tarefaDoOutro->id,
    ]);
});

it('permite que o dono da tarefa atualize data e hora', function () {
    $user = User::factory()->create();
    $task = Task::factory()->create([
        'user_id' => $user->id,
    ]);

    $this->actingAs($user);

    $response = putJson("/tasks/{$task->id}/reschedule", [
        'due_date' => now()->addDay()->toDateString(),
        'start_time' => '10:00:00',
        'end_time' => '11:00:00',
    ]);

    $response->assertOk();
    $response->assertJson(['success' => true]);

    expect($task->fresh()->start_time)->toBe('10:00:00');
});

it('impede que outro utilizador altere a tarefa', function () {
    $owner = User::factory()->create();
    $intruso = User::factory()->create();

    $task = Task::factory()->create([
        'user_id' => $owner->id,
    ]);

    $this->actingAs($intruso);

    $response = putJson("/tasks/{$task->id}/reschedule", [
        'due_date' => now()->addDay()->toDateString(),
        'start_time' => '10:00:00',
        'end_time' => '11:00:00',
    ]);

    $response->assertForbidden();
});
