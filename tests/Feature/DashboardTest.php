<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('os visitantes são encaminhados para o login', function () {
    $response = $this->get('/dashboard');
    $response->assertRedirect('/login');
});

test('quem tem sessão iniciada pode abrir a página inicial', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get('/dashboard');
    $response->assertStatus(200);
});
