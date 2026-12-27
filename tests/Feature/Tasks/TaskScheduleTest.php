<?php

use App\Models\Task;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    // 12:00 em UTC, 13:00 em Lisboa (hora de verão)
    $this->travelTo('2026-06-17 12:00:00');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('não permite criar uma tarefa com data no passado', function () {
    $this->post(route('tasks.store'), [
        'title' => 'Ontem',
        'priority' => 'low',
        'due_date' => '2026-06-16',
    ])->assertSessionHasErrors('due_date');

    $this->assertDatabaseCount('tasks', 0);
});

it('exige uma data ao criar, mas deixa limpá-la ao editar', function () {
    $this->post(route('tasks.store'), ['title' => 'Sem data', 'priority' => 'low'])
        ->assertSessionHasErrors(['due_date' => 'Selecione uma data.']);

    $this->post(route('tasks.store'), ['title' => 'Sem data', 'priority' => 'low', 'due_date' => ''])
        ->assertSessionHasErrors('due_date');

    $this->assertDatabaseCount('tasks', 0);

    $task = Task::factory()->for($this->user)->dueOn('2026-06-18')->allDay()->create();

    $this->put(route('tasks.update', $task), ['title' => 'Sem data', 'priority' => 'low', 'due_date' => ''])
        ->assertSessionHasNoErrors();

    expect($task->fresh()->due_date)->toBeNull();
});

it('exige hora de início quando há hora de término', function () {
    $this->post(route('tasks.store'), [
        'title' => 'Só com fim',
        'priority' => 'low',
        'due_date' => '2026-06-18',
        'end_time' => '15:00',
    ])->assertSessionHasErrors('start_time');

    $this->assertDatabaseCount('tasks', 0);
});

it('permite marcar como concluída na edição uma tarefa futura', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-25')->create();

    $this->put(route('tasks.update', $task), [
        'title' => $task->title,
        'priority' => 'low',
        'due_date' => '2026-06-25',
        'completed' => '1',
    ])->assertSessionHasNoErrors();

    expect($task->fresh()->completed)->toBeTrue();
});

it('rejeita um estado vazio em vez de dar um erro interno', function () {
    $task = Task::factory()->for($this->user)->create();

    $this->put(route('tasks.update', $task), [
        'title' => $task->title,
        'priority' => 'low',
        'completed' => null,
    ])->assertSessionHasErrors('completed');

    expect($task->fresh()->completed)->toBeFalse();
});

it('não permite criar para hoje com hora de início já passada', function () {
    $this->post(route('tasks.store'), [
        'title' => 'Tarde demais',
        'priority' => 'low',
        'due_date' => '2026-06-17',
        'start_time' => '12:30',
    ])->assertSessionHasErrors('start_time');

    $this->post(route('tasks.store'), [
        'title' => 'Ainda a tempo',
        'priority' => 'low',
        'due_date' => '2026-06-17',
        'start_time' => '13:30',
        'end_time' => '14:00',
    ])->assertSessionHasNoErrors();

    $this->assertDatabaseCount('tasks', 1);
});

it('guarda as horas sempre no formato H:i:s', function () {
    $this->post(route('tasks.store'), [
        'title' => 'Reunião',
        'priority' => 'medium',
        'due_date' => '2026-06-18',
        'start_time' => '09:00',
        'end_time' => '10:30',
    ])->assertSessionHasNoErrors();

    $task = Task::first();

    expect($task->due_date)->toBe('2026-06-18');
    expect($task->start_time)->toBe('09:00:00');
    expect($task->end_time)->toBe('10:30:00');
});

it('aceita na edição as horas com segundos que vêm da base de dados', function () {
    $task = Task::factory()->for($this->user)->create(['start_time' => '09:00', 'end_time' => '10:00']);

    $this->put(route('tasks.update', $task), [
        'title' => 'Com segundos',
        'priority' => 'low',
        'start_time' => '09:00:00',
        'end_time' => '11:00:00',
    ])->assertSessionHasNoErrors();

    expect($task->fresh()->end_time)->toBe('11:00:00');
});

it('permite editar uma tarefa mantendo uma data passada', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-10')->create();

    $this->put(route('tasks.update', $task), [
        'title' => 'Atrasada mas editável',
        'priority' => 'high',
        'due_date' => '2026-06-10',
    ])->assertSessionHasNoErrors();

    expect($task->fresh()->title)->toBe('Atrasada mas editável');
});

it('alterna o estado de conclusão, também em tarefas futuras', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-25')->create();

    $this->patch(route('tasks.toggle', $task))->assertRedirect();
    expect($task->fresh()->completed)->toBeTrue();

    $this->patch(route('tasks.toggle', $task))->assertRedirect();
    expect($task->fresh()->completed)->toBeFalse();
});

it('valida os dados ao reagendar', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-17')->create();

    $this->putJson(route('tasks.reschedule', $task), [])->assertJsonValidationErrors('due_date');

    $this->putJson(route('tasks.reschedule', $task), ['due_date' => 'amanhã'])
        ->assertJsonValidationErrors('due_date');

    $this->putJson(route('tasks.reschedule', $task), [
        'due_date' => '2026-06-18',
        'start_time' => '15:00',
        'end_time' => '14:00',
    ])->assertJsonValidationErrors('end_time');

    expect($task->fresh()->due_date)->toBe('2026-06-17');
});

it('reagenda para dia inteiro quando não vêm horas', function () {
    $task = Task::factory()->for($this->user)->dueOn('2026-06-17')->create();

    $this->putJson(route('tasks.reschedule', $task), ['due_date' => '2026-06-19'])->assertOk();

    $task->refresh();

    expect($task->due_date)->toBe('2026-06-19');
    expect($task->start_time)->toBeNull();
    expect($task->end_time)->toBeNull();
});

it('valida os anexos ao criar e ao editar', function () {
    Storage::fake('local');

    $tooBig = UploadedFile::fake()->create('grande.pdf', 10241);

    $this->post(route('tasks.store'), [
        'title' => 'Com anexo grande',
        'priority' => 'low',
        'due_date' => '2026-06-18',
        'attachments' => [$tooBig],
    ])->assertSessionHasErrors('attachments.0');

    $this->assertDatabaseCount('tasks', 0);

    $task = Task::factory()->for($this->user)->create();

    $this->put(route('tasks.update', $task), [
        'title' => $task->title,
        'priority' => 'low',
        'attachments' => [$tooBig],
    ])->assertSessionHasErrors('attachments.0');

    $tooMany = array_map(fn ($i) => UploadedFile::fake()->create("f{$i}.txt", 1), range(1, 11));

    $this->put(route('tasks.update', $task), [
        'title' => $task->title,
        'priority' => 'low',
        'attachments' => $tooMany,
    ])->assertSessionHasErrors('attachments');

    $this->assertDatabaseCount('task_files', 0);
});

it('rejeita anexos de tipos que o browser executaria', function (string $name, string $mime) {
    Storage::fake('local');

    $task = Task::factory()->for($this->user)->create();
    $file = UploadedFile::fake()->create($name, 5, $mime);

    $this->post(route('tasks.store'), [
        'title' => 'Com anexo perigoso',
        'priority' => 'low',
        'due_date' => '2026-06-18',
        'attachments' => [$file],
    ])->assertSessionHasErrors('attachments.0');

    $this->put(route('tasks.update', $task), [
        'title' => $task->title,
        'priority' => 'low',
        'attachments' => [$file],
    ])->assertSessionHasErrors('attachments.0');

    $this->assertDatabaseCount('task_files', 0);
})->with([
    'html' => ['pagina.html', 'text/html'],
    'svg' => ['imagem.svg', 'image/svg+xml'],
    'php' => ['script.php', 'application/x-php'],
    'js' => ['script.js', 'text/javascript'],
]);

it('guarda os anexos ao criar e ao editar', function () {
    Storage::fake('local');

    $this->post(route('tasks.store'), [
        'title' => 'Com anexo',
        'priority' => 'low',
        'due_date' => '2026-06-18',
        'attachments' => [UploadedFile::fake()->create('recibo.pdf', 20)],
    ])->assertSessionHasNoErrors();

    $task = Task::first();

    $this->put(route('tasks.update', $task), [
        'title' => 'Com dois anexos',
        'priority' => 'low',
        'attachments' => [UploadedFile::fake()->create('fatura.pdf', 20)],
    ])->assertSessionHasNoErrors();

    $files = $task->files()->get();

    expect($files->pluck('filename')->all())->toBe(['recibo.pdf', 'fatura.pdf']);
    $files->each(fn ($file) => Storage::disk('local')->assertExists($file->path));
});
