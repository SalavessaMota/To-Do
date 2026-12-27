<?php

namespace App\Notifications;

use App\Models\Task;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Lembrete de uma tarefa como notificação push, para os browsers onde o utilizador as ativou.
 * Acompanha o email (TaskReminder) mas é enviado à parte: se o push falhar, o email não se repete.
 */
class TaskReminderPush extends Notification
{
    public function __construct(public Task $task) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title('Lembrete: '.$this->task->title)
            ->body(TaskReminder::when($this->task))
            ->icon('/images/icons/icon-192x192.png')
            ->badge('/images/icons/icon-72x72.png')
            ->lang('pt-PT')
            // Um lembrete por tarefa: se sair outro, substitui o anterior em vez de se acumular
            ->tag('task-'.$this->task->id)
            // ...mas volta a avisar: é um lembrete novo (a tarefa mudou de hora), não uma atualização silenciosa
            ->renotify()
            ->data(['url' => route('tasks.show', $this->task, false)])
            // O serviço de push guarda a notificação até um dia se o dispositivo estiver desligado
            // e entrega-a logo, mesmo com o dispositivo a poupar bateria
            ->options(['TTL' => 86400, 'urgency' => 'high']);
    }
}
