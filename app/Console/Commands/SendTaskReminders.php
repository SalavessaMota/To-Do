<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Notifications\TaskReminder;
use App\Notifications\TaskReminderPush;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Envia os lembretes (email e, para quem as ativou, notificação push) das tarefas cuja hora de lembrete
 * já chegou. Corre todos os minutos (ver routes/console.php).
 */
class SendTaskReminders extends Command
{
    /**
     * Máximo de lembretes por utilizador em 24 horas: uma conta com milhares de tarefas
     * à mesma hora não gasta o envio de emails de todos.
     */
    public const DAILY_LIMIT = 50;

    protected $signature = 'tasks:send-reminders';

    protected $description = 'Envia os lembretes (email e push) das tarefas cuja hora já chegou';

    /**
     * Tarefas cujo email saiu nesta execução e que ainda vão receber a notificação push.
     *
     * @var array<int, Task>
     */
    private array $pending = [];

    public function handle(): int
    {
        $now = CarbonImmutable::now('UTC');
        $sent = 0;
        $this->pending = [];

        // A hora do lembrete depende do fuso horário de cada utilizador, por isso é calculada em PHP.
        // A consulta só exclui o que ainda não pode estar na hora: tarefas de daqui a mais de três dias
        // (o lembrete mais antecipado é de um dia, mais a diferença máxima entre fusos).
        Task::query()
            ->whereNotNull('remind_minutes_before')
            ->whereNull('reminded_at')
            ->where('completed', false)
            ->whereNotNull('due_date')
            ->where('due_date', '<=', $now->addDays(3)->toDateString())
            ->with('user')
            ->chunkById(200, function ($tasks) use ($now, &$sent): void {
                foreach ($tasks as $task) {
                    try {
                        if ($this->remind($task, $now)) {
                            $sent++;
                        }
                    } catch (Throwable $exception) {
                        // Uma tarefa com problemas (ou um email que falha) não impede as restantes
                        report($exception);
                    }
                }
            });

        // As notificações push só saem depois de todos os emails: um serviço de push lento não os atrasa
        foreach ($this->pending as $task) {
            $this->push($task);
        }

        $this->info("Lembretes enviados: {$sent}");

        return self::SUCCESS;
    }

    /**
     * Notificação push para os browsers onde o utilizador as ativou. É um extra do email:
     * se falhar, regista-se o erro e o lembrete conta como enviado (o email já saiu).
     */
    private function push(Task $task): void
    {
        if (! config('webpush.vapid.public_key') || ! config('webpush.vapid.private_key')) {
            return;
        }

        try {
            if ($task->user->pushSubscriptions()->exists()) {
                $task->user->notifyNow(new TaskReminderPush($task));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Trata o lembrete de uma tarefa e diz se o email foi enviado.
     */
    private function remind(Task $task, CarbonImmutable $now): bool
    {
        $remindAt = $task->remindAt();

        if ($remindAt === null || $remindAt->gt($now)) {
            return false;
        }

        // Fica-se com o lembrete antes de enviar, e só se a tarefa ainda estiver como foi lida:
        // outra execução do comando não envia o mesmo, e uma tarefa concluída, eliminada ou
        // mudada de hora entretanto não recebe um lembrete que já não lhe pertence
        if (! $task->claimReminder($now)) {
            return false;
        }

        // Um lembrete muito atrasado (o agendador esteve parado) não é enviado,
        // e quem ainda não verificou o email não recebe lembretes
        if ($remindAt->lt($now->subHours(Task::REMINDER_GRACE_HOURS)) || ! $task->user?->hasVerifiedEmail()) {
            return false;
        }

        // Acima do limite diário o lembrete fica dado como tratado, sem email
        if (! RateLimiter::attempt('task-reminders:'.$task->user_id, self::DAILY_LIMIT, fn () => true, 86400)) {
            return false;
        }

        try {
            $task->user->notifyNow(new TaskReminder($task));
        } catch (Throwable $exception) {
            // O envio falhou (servidor de email em baixo): o lembrete volta a ficar por enviar e é tentado
            // de novo no minuto seguinte, até passar a tolerância. Um email repetido é melhor do que nenhum.
            $task->releaseReminder();

            throw $exception;
        }

        $this->pending[] = $task;

        return true;
    }
}
