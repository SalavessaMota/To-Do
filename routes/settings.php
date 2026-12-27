<?php

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\PushSubscriptionController;
use App\Http\Controllers\Settings\TagController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('settings/appearance', function () {
        return Inertia::render('settings/Appearance');
    })->name('appearance');
});

// As etiquetas pertencem às tarefas, por isso exigem o email verificado como elas
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('settings/tags', [TagController::class, 'index'])->name('tags.index');
    Route::post('settings/tags', [TagController::class, 'store'])->name('tags.store');
    Route::patch('settings/tags/{tag}', [TagController::class, 'update'])->name('tags.update');
    Route::delete('settings/tags/{tag}', [TagController::class, 'destroy'])->name('tags.destroy');
});

// Notificações push dos lembretes: página de definições e subscrição de cada browser
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('settings/notifications', [PushSubscriptionController::class, 'index'])->name('notifications.index');
    Route::post('settings/push-subscriptions', [PushSubscriptionController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('push-subscriptions.store');
    Route::delete('settings/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
});
