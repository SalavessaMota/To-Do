<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Task extends Model
{
    use HasFactory;

    public const PRIORITIES = ['high', 'medium', 'low'];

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
