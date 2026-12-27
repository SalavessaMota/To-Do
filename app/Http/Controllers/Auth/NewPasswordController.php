<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class NewPasswordController extends Controller
{
    /**
     * Página para repor a palavra-passe.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
        ]);
    }

    /**
     * Repõe a palavra-passe com o token recebido por email.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        // Tenta repor a palavra-passe; em caso de sucesso, o callback grava-a no utilizador.
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                // Quem repõe a palavra-passe pode estar a recuperar a conta depois de outra pessoa lá ter entrado:
                // as sessões abertas deixam de valer (com sessões em base de dados, que é o caso por omissão).
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->getAuthIdentifier())->delete();
                }

                // Pela mesma razão, os browsers com notificações deixam de as receber: os lembretes mostram
                // os títulos das tarefas, e um deles pode ser de quem entrou na conta
                $user->pushSubscriptions()->delete();

                event(new PasswordReset($user));
            }
        );

        // Com sucesso, segue para o login com a mensagem; caso contrário, volta ao formulário com o erro.
        if ($status == Password::PasswordReset) {
            return to_route('login')->with('status', __($status));
        }

        // Um email desconhecido e um token errado recebem a mesma mensagem, para este formulário
        // não servir para descobrir que endereços têm conta.
        if ($status === Password::InvalidUser) {
            $status = Password::InvalidToken;
        }

        throw ValidationException::withMessages([
            'email' => [__($status)],
        ]);
    }
}
