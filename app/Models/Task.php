<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TaskFactory;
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
use Illuminate\Support\Facades\DB;

/**
 * Tarefa de um utilizador. O título e as notas são cifrados; a data é texto Y-m-d e as horas H:i:s.
 * Eliminar manda a tarefa para a reciclagem (TRASH_DAYS dias) e só a eliminação definitiva apaga os anexos.
 * Trata também da repetição (ocorrência seguinte criada ao concluir) e do lembrete (remindAt, reminded_at).
 */
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory, Prunable, SoftDeletes;

    public const PRIORITIES = ['high', 'medium', 'low'];

    public const RECURRENCES = ['daily', 'weekdays', 'weekly', 'monthly', 'yearly'];

    /**
     * Antecedências possíveis para o lembrete, em minutos (0 = na hora da tarefa).
     */
    public const REMINDER_OPTIONS = [0, 10, 30, 60, 1440];

    /**
     * Hora a que se considera que começa uma tarefa sem hora, para efeitos de lembrete.
     */
    public const REMINDER_DEFAULT_TIME = '09:00:00';

    /**
     * Horas de tolerância: um lembrete que devia ter saído há mais tempo do que isto já não é enviado.
     */
    public const REMINDER_GRACE_HOURS = 6;

    /**
     * Campos de que depende a hora do lembrete.
     */
    private const REMINDER_FIELDS = ['due_date', 'start_time', 'remind_minutes_before'];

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

    /**
     * Enquanto está a true, mudar a data não recomeça a série de uma tarefa que se repete.
     */
    protected bool $keepsSeries = false;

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

            // Quem apontava para esta tarefa como ocorrência seguinte deixa de apontar
            static::withTrashed()->where('next_occurrence_id', $task->id)->toBase()->update(['next_occurrence_id' => null]);
        });

        // Ao criar a tarefa e sempre que a data, a hora ou a antecedência mudam, o lembrete é armado de novo.
        // Se a hora do lembrete já passou (tarefa de hoje com "um dia antes", tarefa atrasada passada para
        // hoje), fica logo dado como tratado: não sai um email atrasado nem fora de horas.
        static::saving(function (Task $task): void {
            if (! $task->exists || $task->isDirty(self::REMINDER_FIELDS)) {
                $remindAt = $task->remindAt();

                $task->reminded_at = $remindAt !== null && $remindAt->isPast() ? CarbonImmutable::now('UTC') : null;
            }
        });

        // O comando dos lembretes pode ter marcado a tarefa depois de este pedido a ter lido: nesse caso o
        // valor em memória não mudou e não seria gravado. Grava-se sempre, por consulta direta.
        static::saved(function (Task $task): void {
            if (! $task->wasRecentlyCreated && $task->wasChanged(self::REMINDER_FIELDS)) {
                static::withTrashed()->whereKey($task->id)->toBase()->update(['reminded_at' => $task->reminded_at]);
            }
        });

        static::saving(function (Task $task): void {
            // Sem repetição não há data de fim nem data de partida
            if (! $task->recurrence) {
                $task->recurrence = null;
                $task->recurrence_until = null;
                $task->recurrence_anchor = null;

                return;
            }

            // A série (re)começa na data da tarefa quando a repetição é definida e sempre que o utilizador muda
            // a data ou o tipo de repetição. Uma ocorrência criada pela anterior já traz a data de partida.
            // Passar uma ocorrência atrasada para hoje não muda a série (ver postponeTo).
            $rebase = $task->exists && $task->isDirty(['due_date', 'recurrence']) && ! $task->keepsSeries;

            if ($task->recurrence_anchor === null || $rebase) {
                $task->recurrence_anchor = $task->due_date;
            }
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
        'recurrence',
        'recurrence_until',
        'remind_minutes_before',
    ];

    protected $hidden = [
        'next_occurrence_id',
        'recurrence_anchor',
        'reminded_at',
    ];

    protected function casts(): array
    {
        return [
            'title' => 'encrypted',
            'notes' => 'encrypted',
            'completed' => 'boolean',
            'remind_minutes_before' => 'integer',
            'reminded_at' => 'datetime',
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

    /**
     * Guardada como texto Y-m-d, como a data da tarefa (ver dueDate).
     */
    protected function recurrenceAnchor(): Attribute
    {
        return Attribute::make(
            set: fn ($value) => $value ? Carbon::parse($value)->toDateString() : null,
        );
    }

    /**
     * Guardada como texto Y-m-d, como a data da tarefa (ver dueDate).
     */
    protected function recurrenceUntil(): Attribute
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
     * Data (Y-m-d) da ocorrência seguinte, ou nulo se a repetição acabou.
     * É sempre depois da data desta tarefa e nunca antes de "hoje": uma tarefa concluída com atraso
     * salta as datas que já passaram.
     */
    public function nextOccurrenceDate(string $today): ?string
    {
        if (! in_array($this->recurrence, self::RECURRENCES, true) || ! $this->due_date) {
            return null;
        }

        $due = Carbon::parse(substr((string) $this->due_date, 0, 10));
        // Primeiro dia aceitável: o seguinte à data da tarefa, ou hoje se isso já passou
        $earliest = Carbon::parse(max($due->copy()->addDay()->toDateString(), $today));

        $date = match ($this->recurrence) {
            'daily' => $earliest,
            'weekdays' => $earliest->isWeekend() ? $earliest->copy()->nextWeekday() : $earliest,
            // Mesmo dia da semana da data de partida da série (ver nextWeekly)
            'weekly' => $this->nextWeekly($due, $earliest),
            'monthly', 'yearly' => $this->nextFromAnchor($due, $earliest),
        };

        if ($date === null) {
            return null;
        }

        $next = $date->toDateString();
        $until = $this->recurrence_until ? substr((string) $this->recurrence_until, 0, 10) : null;

        return $until !== null && $next > $until ? null : $next;
    }

    /**
     * Repetição semanal: o dia da semana é o da data de partida da série, mesmo que esta ocorrência
     * tenha sido passada para outro dia.
     */
    private function nextWeekly(Carbon $due, Carbon $earliest): Carbon
    {
        $anchor = $this->recurrence_anchor ? Carbon::parse(substr((string) $this->recurrence_anchor, 0, 10)) : $due;
        $days = (int) $anchor->diffInDays($earliest, false);

        // A data de partida pode estar depois do primeiro dia aceitável (não acontece nas séries criadas pela aplicação)
        return $days <= 0 ? $anchor->copy() : $anchor->copy()->addWeeks((int) ceil($days / 7));
    }

    /**
     * Repetição mensal e anual: conta-se sempre a partir da data de partida da série, para o dia não ir
     * encolhendo (31 de janeiro, 28 de fevereiro, 31 de março; 29 de fevereiro só nos anos bissextos).
     */
    private function nextFromAnchor(Carbon $due, Carbon $earliest): ?Carbon
    {
        $anchor = $this->recurrence_anchor ? Carbon::parse(substr((string) $this->recurrence_anchor, 0, 10)) : $due;

        // 2400 passos são 200 anos de meses; uma série que não chega a "hoje" nesse espaço não continua
        for ($step = 1; $step <= 2400; $step++) {
            $date = $this->recurrence === 'monthly'
                ? $anchor->copy()->addMonthsNoOverflow($step)
                : $anchor->copy()->addYearsNoOverflow($step);

            if ($date->gte($earliest)) {
                return $date;
            }
        }

        return null;
    }

    /**
     * Cria a ocorrência seguinte de uma tarefa que se repete: mesma tarefa, por concluir, na data seguinte,
     * com as mesmas etiquetas e as subtarefas por fazer. Os anexos não são copiados.
     * Só cria uma vez: reabrir e voltar a concluir a tarefa não cria outra, nem dois pedidos ao mesmo tempo.
     * Chama-se depois de a tarefa, as etiquetas e as subtarefas estarem gravadas (ver TaskController).
     */
    public function createNextOccurrence(): ?Task
    {
        return DB::transaction(function (): ?Task {
            // Lê-se de novo com bloqueio: outro pedido pode ter acabado de criar a ocorrência
            $current = static::query()->lockForUpdate()->find($this->id);

            if (! $current || ! $current->completed || $current->next_occurrence_id !== null) {
                return null;
            }

            $date = $current->nextOccurrenceDate($current->user?->today() ?? now()->toDateString());

            if ($date === null) {
                return null;
            }

            $next = $current->replicate(['completed', 'next_occurrence_id', 'deleted_at', 'reminded_at']);
            $next->due_date = $date;
            $next->completed = false;
            $next->save();

            $next->tags()->sync($current->tags()->pluck('tags.id')->all());

            // Sem tocar na tarefa nova a cada subtarefa: fica com a data de alteração igual à de criação
            static::withoutTouching(function () use ($current, $next): void {
                foreach ($current->subtasks()->get() as $subtask) {
                    $next->subtasks()->create(['title' => $subtask->title, 'position' => $subtask->position]);
                }
            });

            // Sem eventos: é só a ligação, não uma alteração da tarefa
            static::query()->whereKey($current->id)->toBase()->update(['next_occurrence_id' => $next->id]);
            $this->next_occurrence_id = $next->id;

            return $next;
        });
    }

    /**
     * Ao reabrir uma tarefa concluída por engano, a ocorrência seguinte é retirada se ainda estiver
     * como foi criada (por concluir e sem alterações). Se já foi mexida, fica.
     */
    public function removeUntouchedNextOccurrence(): void
    {
        if ($this->next_occurrence_id === null) {
            return;
        }

        $next = static::query()->find($this->next_occurrence_id);

        if ($next && ! $next->completed && $next->updated_at->eq($next->created_at) && $next->files()->doesntExist()) {
            // A eliminação definitiva limpa também a ligação (ver forceDeleted)
            $next->forceDelete();
            $this->next_occurrence_id = null;
        }
    }

    /**
     * Momento em que o lembrete deve ser enviado (em UTC), ou nulo se a tarefa não tem lembrete ou data.
     * A hora da tarefa é a do fuso horário do utilizador; sem hora, conta como REMINDER_DEFAULT_TIME.
     */
    public function remindAt(): ?CarbonImmutable
    {
        if ($this->remind_minutes_before === null || ! $this->due_date) {
            return null;
        }

        $timezone = $this->user?->timezone ?: User::DEFAULT_TIMEZONE;
        $moment = substr((string) $this->due_date, 0, 10).' '.($this->start_time ?: self::REMINDER_DEFAULT_TIME);

        $start = CarbonImmutable::parse($moment, $timezone);

        // Dias inteiros contam-se como dias de calendário: "um dia antes" é à mesma hora da véspera,
        // também quando muda a hora de verão pelo meio
        $remindAt = $this->remind_minutes_before % 1440 === 0
            ? $start->subDays(intdiv($this->remind_minutes_before, 1440))
            : $start->subMinutes($this->remind_minutes_before);

        return $remindAt->utc();
    }

    /**
     * Fica com o lembrete para o enviar: marca-o como tratado só se ainda estiver por enviar e a tarefa
     * continuar por concluir, fora da reciclagem e com a mesma data, hora e antecedência com que foi lida.
     * Devolve falso se outro processo ficou com ele ou se a tarefa entretanto mudou.
     */
    public function claimReminder(CarbonImmutable $at): bool
    {
        $claimed = static::query()
            ->whereKey($this->id)
            ->whereNull('reminded_at')
            ->where('completed', false)
            ->where('due_date', $this->getRawOriginal('due_date'))
            ->where('start_time', $this->getRawOriginal('start_time'))
            ->where('remind_minutes_before', $this->getRawOriginal('remind_minutes_before'))
            ->toBase()
            ->update(['reminded_at' => $at]);

        if ($claimed === 1) {
            $this->reminded_at = $at;
        }

        return $claimed === 1;
    }

    /**
     * Devolve o lembrete (o envio falhou), para ser tentado de novo.
     */
    public function releaseReminder(): void
    {
        static::query()->whereKey($this->id)->toBase()->update(['reminded_at' => null]);
        $this->reminded_at = null;
    }

    /**
     * Muda a tarefa de dia (arrastar no calendário, "passar para hoje"), com outros atributos se vierem.
     * Numa tarefa que se repete, ir para depois do fim da repetição faz a série acabar nesta ocorrência.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function moveTo(string $date, array $attributes = []): void
    {
        if ($this->recurrence_until && $date > substr((string) $this->recurrence_until, 0, 10)) {
            $this->recurrence_until = $date;
        }

        $this->update(['due_date' => $date, ...$attributes]);
    }

    /**
     * Adia só esta ocorrência (passar uma tarefa atrasada para hoje): a data muda, a série não.
     * A renda do dia 1 paga a 17 continua a repetir-se no dia 1.
     */
    public function postponeTo(string $date): void
    {
        $this->keepsSeries = true;

        try {
            $this->moveTo($date);
        } finally {
            $this->keepsSeries = false;
        }
    }

    /**
     * Acerta a série depois de o estado de conclusão mudar: concluir cria a ocorrência seguinte,
     * reabrir retira-a se ainda estiver intacta.
     */
    public function syncRecurrence(bool $wasCompleted): void
    {
        if (! $wasCompleted && $this->completed) {
            $this->createNextOccurrence();
        } elseif ($wasCompleted && ! $this->completed) {
            $this->removeUntouchedNextOccurrence();
        }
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

    /**
     * Tarefas com data no dia indicado (Y-m-d).
     */
    public function scopeDueOn(Builder $query, string $date): void
    {
        $query->where('due_date', $date);
    }

    /**
     * Tarefas com data entre os dois dias, ambos incluídos.
     */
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

    /**
     * Tarefas com data depois de hoje, concluídas ou não.
     */
    public function scopeUpcoming(Builder $query, string $today): void
    {
        $query->where('due_date', '>', $today);
    }
}
