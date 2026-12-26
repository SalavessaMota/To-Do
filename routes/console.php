<?php

//use Illuminate\Foundation\Inspiring;
use App\Models\Task;
use App\Utils\PortugueseInspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(PortugueseInspiring::quote());
})->purpose('Display an inspiring quote');

// Apaga de vez as tarefas que estão na reciclagem há mais de Task::TRASH_DAYS dias
Schedule::command('model:prune', ['--model' => [Task::class]])->daily();
