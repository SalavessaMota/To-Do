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
