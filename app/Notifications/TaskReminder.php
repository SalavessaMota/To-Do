<?php

namespace App\Notifications;

use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Lembrete de uma tarefa, enviado pelo comando "tasks:send-reminders".
 * É enviado na hora (sem fila), para funcionar sem um worker a correr.
 */
class TaskReminder extends Notification
{
    public function __construct(public Task $task) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Lembrete: '.$this->task->title)
            ->greeting('Olá, '.self::plain($notifiable->name).'!')
            ->line('Este é o lembrete da sua tarefa:')
            ->line('**'.self::plain($this->task->title).'**')
            ->line(self::when($this->task));

        if ($this->task->notes) {
            // Uma linha de cada vez: num só bloco, as mudanças de linha das notas desapareciam
            $message->lines(array_map(self::plain(...), preg_split('/\R/u', $this->task->notes, -1, PREG_SPLIT_NO_EMPTY) ?: []));
        }

        return $message
            ->action('Ver a tarefa', route('tasks.show', $this->task))
            ->line('Pode desligar o lembrete ao editar a tarefa.');
    }

    /**
     * O texto das linhas do email é lido como Markdown. O que o utilizador escreveu (título, notas, nome)
     * leva uma barra antes dos caracteres que criam ligações, imagens, HTML ou negrito, para aparecer
     * tal como foi escrito. Só esses: a versão em texto simples do email mostra as barras.
     */
    public static function plain(string $text): string
    {
        return preg_replace('/([\\\\`*\[\]<>])/u', '\\\\$1', trim($text)) ?? $text;
    }

    /**
     * Data e hora da tarefa por extenso, por exemplo "Sábado, 20 de junho de 2026, às 09:30".
     */
    public static function when(Task $task): string
    {
        $date = CarbonImmutable::parse(substr((string) $task->due_date, 0, 10))
            ->locale('pt')
            ->isoFormat('dddd, D [de] MMMM [de] YYYY');

        $date = mb_strtoupper(mb_substr($date, 0, 1)).mb_substr($date, 1);

        return $task->start_time ? $date.', às '.substr($task->start_time, 0, 5) : $date;
    }
}
