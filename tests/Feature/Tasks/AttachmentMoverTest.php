<?php

use App\Models\Task;
use App\Support\AttachmentMover;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');

    $this->task = Task::factory()->create();
    $this->mover = app(AttachmentMover::class);
});

/**
 * Regista um anexo e, se for pedido, grava-o no disco indicado.
 */
function registerAttachment(Task $task, string $path, ?string $disk = 'public', string $content = 'conteúdo completo'): void
{
    $task->files()->create(['filename' => basename($path), 'path' => $path]);

    if ($disk !== null) {
        Storage::disk($disk)->put($path, $content);
    }
}

it('move os anexos registados para o disco privado', function () {
    registerAttachment($this->task, 'attachments/a.pdf');
    registerAttachment($this->task, 'attachments/b.pdf');

    $this->mover->move('public', 'local', deleteOrphans: true);

    Storage::disk('public')->assertMissing('attachments/a.pdf');
    Storage::disk('public')->assertMissing('attachments/b.pdf');
    expect(Storage::disk('local')->get('attachments/a.pdf'))->toBe('conteúdo completo');
    expect(Storage::disk('local')->get('attachments/b.pdf'))->toBe('conteúdo completo');
});

it('ignora anexos cujo ficheiro já não existe na origem', function () {
    registerAttachment($this->task, 'attachments/perdido.pdf', disk: null);
    registerAttachment($this->task, 'attachments/presente.pdf');

    $this->mover->move('public', 'local');

    Storage::disk('local')->assertMissing('attachments/perdido.pdf');
    Storage::disk('local')->assertExists('attachments/presente.pdf');
});

it('volta a copiar um ficheiro que ficou a meio numa execução anterior', function () {
    registerAttachment($this->task, 'attachments/a.pdf');
    Storage::disk('local')->put('attachments/a.pdf', 'cont');

    $this->mover->move('public', 'local');

    expect(Storage::disk('local')->get('attachments/a.pdf'))->toBe('conteúdo completo');
    Storage::disk('public')->assertMissing('attachments/a.pdf');
});

it('não apaga o original quando a escrita no destino falha', function () {
    registerAttachment($this->task, 'attachments/a.pdf');

    $broken = Mockery::mock(Filesystem::class);
    $broken->shouldReceive('writeStream')->once()->andReturn(false);
    Storage::set('local', $broken);

    expect(fn () => $this->mover->move('public', 'local', deleteOrphans: true))
        ->toThrow(RuntimeException::class, 'Não foi possível copiar');

    expect(Storage::disk('public')->get('attachments/a.pdf'))->toBe('conteúdo completo');
});

it('não apaga o original quando a cópia fica incompleta', function () {
    registerAttachment($this->task, 'attachments/a.pdf');

    $truncating = Mockery::mock(Filesystem::class);
    $truncating->shouldReceive('writeStream')->once()->andReturn(true);
    $truncating->shouldReceive('size')->once()->andReturn(3);
    Storage::set('local', $truncating);

    expect(fn () => $this->mover->move('public', 'local'))
        ->toThrow(RuntimeException::class, 'ficou incompleto');

    Storage::disk('public')->assertExists('attachments/a.pdf');
});

it('apaga do disco público os ficheiros órfãos, mas só quando é pedido', function () {
    registerAttachment($this->task, 'attachments/a.pdf');
    Storage::disk('public')->put('attachments/orfao.pdf', 'de uma tarefa eliminada');
    Storage::disk('public')->put('outros/logo.png', 'não é um anexo');

    $this->mover->move('public', 'local');
    Storage::disk('public')->assertExists('attachments/orfao.pdf');

    $this->mover->move('public', 'local', deleteOrphans: true);

    Storage::disk('public')->assertMissing('attachments/orfao.pdf');
    Storage::disk('local')->assertMissing('attachments/orfao.pdf');
    Storage::disk('public')->assertExists('outros/logo.png');
    Storage::disk('local')->assertExists('attachments/a.pdf');
});

it('consegue devolver os anexos ao disco público (rollback)', function () {
    registerAttachment($this->task, 'attachments/a.pdf', disk: 'local');

    $this->mover->move('local', 'public');

    Storage::disk('local')->assertMissing('attachments/a.pdf');
    expect(Storage::disk('public')->get('attachments/a.pdf'))->toBe('conteúdo completo');
});
