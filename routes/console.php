<?php

use App\Models\Task;
use App\Utils\PortugueseInspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(PortugueseInspiring::quote());
})->purpose('Mostra um provérbio português');

// Apaga de vez as tarefas que estão na reciclagem há mais de Task::TRASH_DAYS dias
Schedule::command('model:prune', ['--model' => [Task::class]])->daily();

// Lembretes (email e push) das tarefas cuja hora chegou.
// O bloqueio expira ao fim de 10 minutos: se uma execução for interrompida (reinício do servidor),
// os lembretes não ficam parados um dia inteiro.
Schedule::command('tasks:send-reminders')->everyMinute()->withoutOverlapping(10);
