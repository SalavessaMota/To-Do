<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class RegisteredUserController extends Controller
{
    /**
     * Página de registo.
     */
    public function create(): Response
    {
        return Inertia::render('auth/Register');
    }

    /**
     * Cria a conta, envia o email de verificação e inicia a sessão.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            // Um fuso desconhecido nunca impede o registo: fica o fuso por omissão
            'timezone' => User::resolveTimezone($request->string('timezone')->toString() ?: null),
            'password' => Hash::make($request->password),
        ]);

        // O evento envia o email de verificação. Se o envio falhar, a conta já existe: regista-se o erro
        // e segue-se em frente, porque o email pode ser pedido outra vez na página de verificação.
        try {
            event(new Registered($user));
        } catch (Throwable $exception) {
            report($exception);
        }

        Auth::login($user);

        return to_route('dashboard');
    }
}
