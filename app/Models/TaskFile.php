<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Anexo de uma tarefa. O ficheiro está no disco privado; apagar o registo apaga-o do disco.
 */
class TaskFile extends Model
{
    /**
     * Disco privado: os anexos só saem pela rota de download, depois de verificada a policy.
     */
    public const DISK = 'local';

    protected $fillable = [
        'task_id',
        'filename',
        'path',
    ];

    /**
     * O caminho interno não interessa ao front-end.
     *
     * @var list<string>
     */
    protected $hidden = [
        'path',
    ];

    protected static function booted(): void
    {
        // Apagar o registo apaga também o ficheiro do disco
        static::deleted(function (TaskFile $file): void {
            self::deleteFromDisk([$file->path]);
        });
    }

    /**
     * Apaga ficheiros do disco. Dentro de uma transação só o faz depois do commit,
     * para um rollback não deixar registos a apontar para ficheiros que já não existem.
     *
     * @param  array<int, string>  $paths
     */
    public static function deleteFromDisk(array $paths): void
    {
        if ($paths === []) {
            return;
        }

        DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($paths));
    }

    /**
     * Nome seguro para guardar e para o cabeçalho de download: sem separadores de caminho
     * nem "%", e nunca vazio depois de convertido para ASCII (o Symfony rejeitaria o cabeçalho).
     */
    public static function safeName(string $name, ?string $extension = null): string
    {
        $name = trim(str_replace(['/', '\\', '%'], '-', $name));
        // Limite de 200 caracteres, abaixo dos 255 da coluna
        $name = mb_substr($name, 0, 200);

        if (trim(Str::ascii($name), " .-\t\n\r") === '') {
            return $extension ? "anexo.{$extension}" : 'anexo';
        }

        return $name;
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
