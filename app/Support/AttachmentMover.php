<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Move os anexos das tarefas de um disco para outro.
 *
 * Os discos estão configurados com "throw => false", por isso cada operação é verificada
 * aqui: o original só é apagado depois de a cópia estar completa no destino. Pode ser
 * executado outra vez depois de uma falha, porque volta a copiar o que ficou a meio.
 */
class AttachmentMover
{
    public const DIRECTORY = 'attachments';

    /**
     * @param  bool  $deleteOrphans  Apaga da origem os ficheiros sem registo em task_files
     *                               (anexos de tarefas ou contas já eliminadas).
     */
    public function move(string $from, string $to, bool $deleteOrphans = false): void
    {
        $source = Storage::disk($from);
        $target = Storage::disk($to);

        DB::table('task_files')->orderBy('id')->each(function (object $file) use ($source, $target): void {
            if (! $source->exists($file->path)) {
                return;
            }

            $stream = $source->readStream($file->path);

            try {
                $copied = $stream !== null && $target->writeStream($file->path, $stream) !== false;
            } finally {
                // Fechar sempre: em Windows um ficheiro aberto não pode ser apagado a seguir
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if (! $copied) {
                throw new RuntimeException("Não foi possível copiar o anexo [{$file->path}].");
            }

            if ($target->size($file->path) !== $source->size($file->path)) {
                throw new RuntimeException("O anexo [{$file->path}] ficou incompleto no destino.");
            }

            if ($source->delete($file->path) === false) {
                throw new RuntimeException("Não foi possível apagar o anexo original [{$file->path}].");
            }
        });

        if (! $deleteOrphans) {
            return;
        }

        foreach ($source->allFiles(self::DIRECTORY) as $orphan) {
            if ($source->delete($orphan) === false) {
                throw new RuntimeException("Não foi possível apagar o anexo órfão [{$orphan}].");
            }
        }
    }
}
