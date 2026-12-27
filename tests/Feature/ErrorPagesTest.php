<?php

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

/*
 * Páginas de erro com o aspeto da aplicação (resources/views/errors).
 */

it('mostra a página 404 da aplicação, com a ligação para o início', function () {
    $this->get('/pagina-que-nao-existe')
        ->assertNotFound()
        ->assertSee('Erro 404')
        ->assertSee('Página não encontrada')
        ->assertSee('Voltar ao início')
        ->assertSee('href="'.url('/').'"', false);
});

it('mostra a página 403 a quem tenta ver a tarefa de outra pessoa', function () {
    $task = Task::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('tasks.show', $task))
        ->assertForbidden()
        ->assertSee('Erro 403')
        ->assertSee('Sem acesso');
});

it('num pedido do Inertia a página de erro não traz a ligação, que lá não funcionaria', function () {
    $this->get('/pagina-que-nao-existe', ['X-Inertia' => 'true'])
        ->assertNotFound()
        ->assertSee('Página não encontrada')
        ->assertDontSee('Voltar ao início');
});

it('todas as páginas de erro da aplicação se desenham sem falhar', function (int $status, string $title) {
    Route::get('/_teste-erro/{status}', fn (int $status) => abort($status));

    expect(View::exists("errors.$status"))->toBeTrue();

    $this->get("/_teste-erro/$status")
        ->assertStatus($status)
        ->assertSee("Erro $status")
        ->assertSee($title);
})->with([
    [403, 'Sem acesso'],
    [404, 'Página não encontrada'],
    [419, 'A sessão expirou'],
    [429, 'Demasiados pedidos'],
    [500, 'Algo correu mal'],
    [503, 'Em manutenção'],
]);
