<?php

use App\Http\Controllers\Api\SuggestionController;
use App\Http\Controllers\Api\TaskParseController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome');
})->name('home');

Route::get('/dashboard', [HomeController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

// As tarefas e as sugestões exigem o email verificado; o perfil, a palavra-passe e o aspeto (settings.php) não,
// para quem ainda não verificou poder corrigir o email ou apagar a conta.
Route::middleware(['auth', 'verified'])->group(function () {
    // Rotas com segmentos fixos antes do resource, para não serem lidas como {task}
    Route::get('/tasks/calendar', [TaskController::class, 'calendar'])->name('tasks.calendar');
    Route::get('/tasks/export.ics', [TaskController::class, 'exportIcs'])->name('tasks.export.ics');
    Route::get('/tasks/calendar/events', [TaskController::class, 'events'])->name('tasks.calendar.events');
    Route::get('/tasks/files/{file}', [TaskController::class, 'downloadFile'])->name('tasks.files.download');
    Route::delete('/tasks/files/{file}', [TaskController::class, 'deleteFile'])->name('tasks.deleteFile');

    Route::patch('/tasks/overdue/move-to-today', [TaskController::class, 'moveOverdueToToday'])->name('tasks.overdue.move-to-today');
    Route::patch('/tasks/{task}/move-to-today', [TaskController::class, 'moveToToday'])->name('tasks.move-to-today');
    Route::patch('/tasks/{task}/restore', [TaskController::class, 'restore'])->withTrashed()->name('tasks.restore');
    Route::patch('/tasks/{task}/subtasks/{subtask}/toggle', [TaskController::class, 'toggleSubtask'])
        ->scopeBindings()
        ->name('tasks.subtasks.toggle');
    Route::patch('/tasks/{task}/toggle', [TaskController::class, 'toggle'])->name('tasks.toggle');
    Route::put('/tasks/{task}/reschedule', [TaskController::class, 'reschedule'])->name('tasks.reschedule');

    Route::resource('tasks', TaskController::class);

    Route::post('/suggestions', [SuggestionController::class, 'getSuggestions'])->name('suggestions');
    Route::post('/tasks/parse', TaskParseController::class)->name('tasks.parse');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
