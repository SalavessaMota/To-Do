<?php

use App\Models\User;

it('guarda o fuso horário escolhido no perfil', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => $user->email,
        'timezone' => 'America/Sao_Paulo',
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->timezone)->toBe('America/Sao_Paulo');
});

it('rejeita um fuso horário que não existe, com a mensagem em português', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => $user->email,
        'timezone' => 'Marte/Olympus',
    ])->assertSessionHasErrors(['timezone' => 'O campo fuso horário deverá ter um fuso horário válido.']);

    expect($user->fresh()->timezone)->toBe('Europe/Lisbon');
});

it('regista o utilizador com o fuso horário do browser', function () {
    $this->post(route('register'), [
        'name' => 'Ana',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'timezone' => 'Atlantic/Azores',
    ]);

    expect(User::firstWhere('email', 'ana@example.com')->timezone)->toBe('Atlantic/Azores');
});

it('nunca falha o registo por causa do fuso horário', function (?string $sent, string $stored) {
    $this->post(route('register'), array_filter([
        'name' => 'Rui',
        'email' => 'rui@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'timezone' => $sent,
    ]))->assertSessionHasNoErrors();

    expect(User::firstWhere('email', 'rui@example.com')->timezone)->toBe($stored);
})->with([
    'sem fuso' => [null, 'Europe/Lisbon'],
    'fuso inventado' => ['Marte/Olympus', 'Europe/Lisbon'],
    'nome antigo que os browsers ainda devolvem fica com o nome atual' => ['Asia/Calcutta', 'Asia/Kolkata'],
]);

it('aceita no perfil os nomes antigos de fuso horário e guarda o nome atual', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => $user->email,
        'timezone' => 'Europe/Kiev',
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->timezone)->toBe('Europe/Kyiv');
    expect($user->fresh()->today())->toMatch('/^\d{4}-\d{2}-\d{2}$/');
});

it('todos os nomes atuais da tabela de nomes antigos existem neste servidor', function () {
    // Sem depender dos nomes antigos, que em alguns servidores Linux não estão instalados
    expect(array_diff(User::TIMEZONE_ALIASES, timezone_identifiers_list()))->toBe([]);
});
