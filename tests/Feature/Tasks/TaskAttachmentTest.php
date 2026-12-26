<?php

use App\Models\Task;
use App\Models\TaskFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');

    $this->owner = User::factory()->create();
    $this->task = Task::factory()->for($this->owner)->create();
});

/**
 * Cria um anexo já guardado no disco privado.
 */
function attachTo(Task $task, string $filename = 'recibo.pdf'): TaskFile
{
    $path = 'attachments/'.fake()->uuid().'.pdf';

    Storage::disk('local')->put($path, 'conteúdo do ficheiro');

    return $task->files()->create(['filename' => $filename, 'path' => $path]);
}

it('guarda os anexos no disco privado e nunca no público', function () {
    $this->actingAs($this->owner)->put(route('tasks.update', $this->task), [
        'title' => $this->task->title,
        'priority' => 'low',
        'attachments' => [UploadedFile::fake()->create('recibo.pdf', 20)],
    ])->assertSessionHasNoErrors();

    $file = $this->task->files()->firstOrFail();

    Storage::disk('local')->assertExists($file->path);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('deixa o dono descarregar o anexo, sempre como download', function () {
    $file = attachTo($this->task, 'recibo de março.pdf');

    $response = $this->actingAs($this->owner)->get(route('tasks.files.download', $file));

    $response->assertOk();

    // O cabeçalho traz o nome em ASCII e, para os acentos, em UTF-8
    expect($response->headers->get('content-disposition'))
        ->toStartWith('attachment;')
        ->toContain('filename="recibo de marco.pdf"')
        ->toContain("filename*=utf-8''recibo%20de%20mar%C3%A7o.pdf");

    expect($response->streamedContent())->toBe('conteúdo do ficheiro');
});

it('guarda nomes de ficheiro que nunca partem o cabeçalho de download', function (string $original, string $stored) {
    $this->actingAs($this->owner)->put(route('tasks.update', $this->task), [
        'title' => $this->task->title,
        'priority' => 'low',
        'attachments' => [UploadedFile::fake()->create($original, 5, 'application/pdf')],
    ])->assertSessionHasNoErrors();

    $file = $this->task->files()->firstOrFail();

    expect($file->filename)->toBe($stored);

    $this->get(route('tasks.files.download', $file))->assertOk();
})->with([
    'nome normal' => ['fatura março.pdf', 'fatura março.pdf'],
    'com percentagem' => ['100% certo.pdf', '100- certo.pdf'],
    'só emoji' => ['😀', 'anexo.pdf'],
    'só percentagem' => ['%', 'anexo.pdf'],
]);

it('descarrega anexos antigos mesmo com nomes problemáticos', function () {
    $file = attachTo($this->task, '😀');

    $response = $this->actingAs($this->owner)->get(route('tasks.files.download', $file));

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('filename=anexo');
});

it('não deixa outro utilizador nem um visitante descarregar o anexo', function () {
    $file = attachTo($this->task);

    $this->get(route('tasks.files.download', $file))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->get(route('tasks.files.download', $file))
        ->assertForbidden();
});

it('responde 404 quando o ficheiro já não está no disco', function () {
    $file = attachTo($this->task);

    Storage::disk('local')->delete($file->path);

    $this->actingAs($this->owner)->get(route('tasks.files.download', $file))->assertNotFound();
});

it('não expõe o caminho interno dos anexos ao front-end', function () {
    attachTo($this->task);

    $this->actingAs($this->owner)->get(route('tasks.show', $this->task))
        ->assertInertia(fn (Assert $page) => $page
            ->has('task.files', 1)
            ->where('task.files.0.filename', 'recibo.pdf')
            ->missing('task.files.0.path'));
});

it('não deixa descarregar anexos de uma tarefa que está na reciclagem', function () {
    $file = attachTo($this->task);

    $this->task->delete();

    $this->actingAs($this->owner)->get(route('tasks.files.download', $file))->assertForbidden();
});
