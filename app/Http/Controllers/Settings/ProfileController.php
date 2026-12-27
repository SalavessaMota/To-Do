<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ProfileController extends Controller
{
    /** Mudanças de email permitidas por utilizador em cada janela de tempo. */
    public const EMAIL_CHANGES_ALLOWED = 3;

    /** Duração da janela, em segundos (uma hora). */
    public const EMAIL_CHANGE_WINDOW = 3600;

    /**
     * Página de definições do perfil.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Atualiza os dados do perfil. Mudar o email obriga a verificar o novo endereço.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();

        $user->fill($request->validated());

        $emailChanged = $user->isDirty('email');

        if ($emailChanged) {
            // Cada mudança envia um email para o novo endereço. Sem um limite, uma conta podia ser
            // usada para encher a caixa de correio de outra pessoa com emails de verificação.
            $limiterKey = 'email-change:'.$user->id;

            if (RateLimiter::hit($limiterKey, self::EMAIL_CHANGE_WINDOW) > self::EMAIL_CHANGES_ALLOWED) {
                $minutes = (int) ceil(RateLimiter::availableIn($limiterKey) / 60);

                throw ValidationException::withMessages([
                    'email' => "Alterou o email demasiadas vezes. Tente novamente dentro de {$minutes} minutos.",
                ]);
            }

            $user->email_verified_at = null;
        }

        $user->save();

        if (! $emailChanged) {
            return to_route('profile.edit');
        }

        // O novo endereço tem de ser verificado: envia-se já o email, em vez de esperar que o peçam.
        // Se o envio falhar, o email já ficou guardado: regista-se o erro, e o reenvio continua disponível.
        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);

            return to_route('profile.edit');
        }

        return to_route('profile.edit')->with('status', 'verification-link-sent');
    }

    /**
     * Apaga a conta do utilizador, depois de confirmada a palavra-passe.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        // Tudo ou nada: se falhar a meio, a conta e as tarefas ficam como estavam
        DB::transaction(fn () => $user->delete());

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
