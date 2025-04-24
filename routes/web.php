<?php

use App\Http\Controllers\Api\SuggestionController;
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

Route::middleware(['auth'])->group(function () {
    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('/tasks/create', [TaskController::class, 'create'])->name('tasks.create');
    Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::get('/tasks/calendar', [TaskController::class, 'calendar'])->name('tasks.calendar');
    Route::get('/tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');
    Route::get('/tasks/{task}/edit', [TaskController::class, 'edit'])->name('tasks.edit');
    Route::put('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::post('/tasks/toggle/{id}', [TaskController::class, 'toggle'])->name('tasks.toggle');

    Route::put('/tasks/{task}/reschedule', [TaskController::class, 'reschedule']);

    Route::post('/suggestions', [SuggestionController::class, 'getSuggestions'])->name('suggestions');

    Route::delete('/tasks/files/{id}', [TaskController::class, 'deleteFile'])->name('tasks.deleteFile');

});


require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
