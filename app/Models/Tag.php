<?php

namespace App\Models;

use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Etiqueta de um utilizador, para agrupar tarefas (ex.: "Trabalho", "Casa").
 * O nome não é cifrado, ao contrário do título das tarefas: é preciso compará-lo e filtrar por ele.
 */
class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory;

    /**
     * Cores disponíveis. O front-end traduz cada chave para as classes de cor (ver resources/js/lib/tags.ts).
     */
    public const COLORS = ['gray', 'red', 'orange', 'amber', 'green', 'teal', 'blue', 'indigo', 'purple', 'pink'];

    public const MAX_PER_USER = 50;

    public const MAX_PER_TASK = 10;

    protected $fillable = [
        'name',
        'color',
    ];

    protected $hidden = [
        'user_id',
        'pivot',
        'created_at',
        'updated_at',
    ];

    protected static function booted(): void
    {
        // Não depende do "cascade" da base de dados para limpar as ligações às tarefas
        static::deleting(function (Tag $tag): void {
            $tag->tasks()->detach();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class);
    }
}
