<?php

namespace App\Models;

use Database\Factories\SubtaskFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Passo de uma tarefa (lista de verificação). Pertence sempre a uma tarefa e segue a sorte dela.
 */
class Subtask extends Model
{
    /** @use HasFactory<SubtaskFactory> */
    use HasFactory;

    public const MAX_PER_TASK = 30;

    protected $fillable = [
        'title',
        'completed',
        'position',
    ];

    protected $hidden = [
        'task_id',
        'created_at',
        'updated_at',
    ];

    /**
     * Mexer numa subtarefa conta como alteração da tarefa (um rascunho antigo do formulário deixa de servir).
     *
     * @var list<string>
     */
    protected $touches = ['task'];

    protected function casts(): array
    {
        return [
            'title' => 'encrypted',
            'completed' => 'boolean',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
