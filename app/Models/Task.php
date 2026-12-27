<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Task extends Model
{
    use HasFactory, Prunable, SoftDeletes;

    public const PRIORITIES = ['high', 'medium', 'low'];

    /**
     * Dias que uma tarefa eliminada fica recuperável antes de ser apagada de vez.
     */
    public const TRASH_DAYS = 30;

    /**
     * Caminhos dos anexos, recolhidos antes da eliminação definitiva e apagados do disco depois dela.
     *
     * @var array<int, string>
     */
    protected array $filePathsToDelete = [];

    protected static function booted(): void
    {
        // Só na eliminação definitiva é que os anexos saem do disco, e só depois de a tarefa
        // ter sido mesmo apagada: se a eliminação falhar, a tarefa fica com os ficheiros intactos.
        static::forceDeleting(function (Task $task): void {
            $task->filePathsToDelete = $task->files()->pluck('path')->all();
        });

        static::forceDeleted(function (Task $task): void {
            // Não depende do "cascade" da base de dados para limpar os registos
            $task->files()->toBase()->delete();
            $task->tags()->detach();
            $task->subtasks()->toBase()->delete();

            TaskFile::deleteFromDisk($task->filePathsToDelete);
            $task->filePathsToDelete = [];
        });
    }

    /**
     * Tarefas na reciclagem há mais de TRASH_DAYS dias (usado por "artisan model:prune").
     */
    public function prunable(): Builder
    {
        return static::onlyTrashed()->where('deleted_at', '<=', now()->subDays(self::TRASH_DAYS));
    }

    protected $fillable = [
        'user_id',
        'title',
        'notes',
        'due_date',
        'start_time',
        'end_time',
        'priority',
        'completed',
    ];

    protected function casts(): array
    {
        return [
            'title' => 'encrypted',
            'notes' => 'encrypted',
            'completed' => 'boolean',
        ];
    }

    /**
     * A data fica guardada como texto Y-m-d em todas as bases de dados.
     * Um cast "date" gravaria "Y-m-d 00:00:00" em SQLite e partia os filtros por data.
     */
    protected function dueDate(): Attribute
    {
        return Attribute::make(
            set: fn ($value) => $value ? Carbon::parse($value)->toDateString() : null,
        );
    }

    protected function startTime(): Attribute
    {
        return Attribute::make(set: fn ($value) => self::normalizeTime($value));
    }

    protected function endTime(): Attribute
    {
        return Attribute::make(set: fn ($value) => self::normalizeTime($value));
    }

    /**
     * Normaliza horas para H:i:s, o formato que o MySQL devolve numa coluna TIME.
     */
    public static function normalizeTime(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return strlen($value) === 5 ? $value.':00' : $value;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(TaskFile::class);
    }

    /**
     * Subtarefas, pela ordem definida no formulário.
     */
    public function subtasks(): HasMany
    {
        return $this->hasMany(Subtask::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Deixa as subtarefas iguais à lista recebida, pela ordem em que vem: atualiza as que trazem o id
     * de uma subtarefa desta tarefa, cria as restantes e apaga as que não vêm.
     *
     * @param  array<int, array{id?: int|string|null, title: string, completed?: mixed}>  $items
     */
    public function syncSubtasks(array $items): void
    {
        // Os dados validados não vêm garantidamente pela ordem dos índices do formulário
        ksort($items);

        $existing = $this->subtasks()->get()->keyBy('id');
        $changed = false;

        // A tarefa é tocada uma só vez no fim, e não a cada subtarefa gravada
        static::withoutTouching(function () use ($items, $existing, &$changed): void {
            foreach (array_values($items) as $position => $item) {
                $attributes = [
                    'title' => $item['title'],
                    'completed' => filter_var($item['completed'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'position' => $position,
                ];

                // Um id que não é desta tarefa, que já não existe ou que vem repetido é tratado como subtarefa nova
                $subtask = $existing->pull((int) ($item['id'] ?? 0));

                if (! $subtask) {
                    $this->subtasks()->create($attributes);
                    $changed = true;

                    continue;
                }

                $subtask->fill($attributes);

                if ($subtask->isDirty()) {
                    $subtask->save();
                    $changed = true;
                }
            }
        });

        // O que sobrou não veio na lista: é para apagar
        if ($existing->isNotEmpty()) {
            $this->subtasks()->whereKey($existing->keys()->all())->toBase()->delete();
            $changed = true;
        }

        // Mudar só as subtarefas também conta como alteração da tarefa: um rascunho antigo deixa de servir
        if ($changed) {
            $this->touch();
        }
    }

    /**
     * Etiquetas da tarefa, por ordem alfabética.
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('name');
    }

    public function scopeDueOn(Builder $query, string $date): void
    {
        $query->where('due_date', $date);
    }

    public function scopeDueBetween(Builder $query, string $from, string $to): void
    {
        $query->whereBetween('due_date', [$from, $to]);
    }

    /**
     * Tarefas de dias anteriores que ficaram por concluir.
     */
    public function scopeOverdue(Builder $query, string $today): void
    {
        $query->where('due_date', '<', $today)->where('completed', false);
    }

    public function scopeUpcoming(Builder $query, string $today): void
    {
        $query->where('due_date', '>', $today);
    }
}
