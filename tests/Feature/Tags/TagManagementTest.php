<?php

use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('lista só as etiquetas do utilizador, por nome, com o número de tarefas', function () {
    $work = Tag::factory()->for($this->user)->create(['name' => 'Trabalho']);
    $home = Tag::factory()->for($this->user)->create(['name' => 'Casa']);
    Tag::factory()->create(['name' => 'De outra pessoa']);

    $live = Task::factory()->for($this->user)->create();
    $trashed = Task::factory()->for($this->user)->create();
    $live->tags()->attach($work);
    $trashed->tags()->attach($work);
    $trashed->delete();

    $this->get(route('tags.index'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/Tags')
        ->has('tags', 2)
        ->where('tags.0.id', $home->id)
        ->where('tags.0.tasks_count', 0)
        ->where('tags.1.id', $work->id)
        // A tarefa na reciclagem não conta
        ->where('tags.1.tasks_count', 1)
        ->where('colors', Tag::COLORS)
        ->missing('tags.0.user_id'));
});

it('cria uma etiqueta e limpa os espaços do nome', function () {
    $this->post(route('tags.store'), ['name' => '  Casa   de  campo ', 'color' => 'green'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $tag = $this->user->tags()->sole();

    expect($tag->name)->toBe('Casa de campo')
        ->and($tag->color)->toBe('green');
});

it('recusa um nome repetido, sem distinguir maiúsculas de minúsculas, também nas letras acentuadas', function () {
    Tag::factory()->for($this->user)->create(['name' => 'Família']);

    $this->post(route('tags.store'), ['name' => 'FAMÍLIA', 'color' => 'blue'])
        ->assertSessionHasErrors(['name' => 'Já tem uma etiqueta com esse nome.']);

    expect($this->user->tags()->count())->toBe(1);
});

it('aceita nomes que só diferem no acento ou no emoji', function () {
    foreach (['Família', 'Familia', '🏠 Casa', '💼 Casa'] as $name) {
        $this->post(route('tags.store'), ['name' => $name, 'color' => 'blue'])->assertSessionHasNoErrors();
    }

    expect($this->user->tags()->count())->toBe(4);
});

it('mostra o erro de nome repetido quando é o índice único a travar', function () {
    // Dois pedidos ao mesmo tempo passam ambos a validação; aqui simula-se o segundo a chegar à base de dados
    Tag::factory()->for($this->user)->create(['name' => 'Casa']);
    $tag = Tag::factory()->for($this->user)->create(['name' => 'Trabalho']);

    Tag::saving(function (Tag $saving) {
        if ($saving->isDirty('name') && $saving->name === 'Lazer') {
            $saving->name = 'Casa';
        }
    });

    $this->post(route('tags.store'), ['name' => 'Lazer', 'color' => 'blue'])
        ->assertSessionHasErrors(['name' => 'Já tem uma etiqueta com esse nome.']);
    $this->patch(route('tags.update', $tag), ['name' => 'Lazer', 'color' => 'blue'])
        ->assertSessionHasErrors(['name' => 'Já tem uma etiqueta com esse nome.']);

    expect($this->user->tags()->count())->toBe(2);
});

it('aceita um nome que outra pessoa já usa', function () {
    Tag::factory()->create(['name' => 'Casa']);

    $this->post(route('tags.store'), ['name' => 'Casa', 'color' => 'blue'])->assertSessionHasNoErrors();

    expect($this->user->tags()->count())->toBe(1);
});

it('valida o nome e a cor', function (array $data, string $field) {
    $this->post(route('tags.store'), $data)->assertSessionHasErrors($field);

    expect($this->user->tags()->count())->toBe(0);
})->with([
    'sem nome' => [['name' => '', 'color' => 'blue'], 'name'],
    'nome só com espaços' => [['name' => '   ', 'color' => 'blue'], 'name'],
    'nome comprido' => [['name' => str_repeat('a', 31), 'color' => 'blue'], 'name'],
    'sem cor' => [['name' => 'Casa'], 'color'],
    'cor desconhecida' => [['name' => 'Casa', 'color' => '#ff0000'], 'color'],
]);

it('não deixa passar o limite de etiquetas', function () {
    Tag::factory()->for($this->user)->count(Tag::MAX_PER_USER)->create();

    $this->post(route('tags.store'), ['name' => 'Mais uma', 'color' => 'blue'])
        ->assertSessionHasErrors(['name' => 'Atingiu o limite de '.Tag::MAX_PER_USER.' etiquetas.']);

    expect($this->user->tags()->count())->toBe(Tag::MAX_PER_USER);
});

it('altera uma etiqueta, mesmo no limite e mantendo o nome', function () {
    $tags = Tag::factory()->for($this->user)->count(Tag::MAX_PER_USER)->create();
    $tag = $tags->first();

    $this->patch(route('tags.update', $tag), ['name' => $tag->name, 'color' => 'pink'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($tag->refresh()->color)->toBe('pink');
});

it('recusa mudar o nome para o de outra etiqueta do utilizador', function () {
    Tag::factory()->for($this->user)->create(['name' => 'Casa']);
    $tag = Tag::factory()->for($this->user)->create(['name' => 'Trabalho']);

    $this->patch(route('tags.update', $tag), ['name' => 'casa', 'color' => 'blue'])
        ->assertSessionHasErrors('name');

    expect($tag->refresh()->name)->toBe('Trabalho');
});

it('apaga a etiqueta e mantém as tarefas que a tinham', function () {
    $tag = Tag::factory()->for($this->user)->create();
    $task = Task::factory()->for($this->user)->create();
    $task->tags()->attach($tag);

    $this->delete(route('tags.destroy', $tag))->assertRedirect();

    expect(Tag::find($tag->id))->toBeNull()
        ->and($task->refresh()->tags)->toHaveCount(0);

    $this->assertDatabaseCount('tag_task', 0);
});

it('não deixa alterar nem apagar etiquetas de outra pessoa', function () {
    $tag = Tag::factory()->create(['name' => 'Alheia', 'color' => 'gray']);

    $this->patch(route('tags.update', $tag), ['name' => 'Minha', 'color' => 'blue'])->assertForbidden();
    $this->delete(route('tags.destroy', $tag))->assertForbidden();

    expect($tag->refresh()->name)->toBe('Alheia');
});

it('exige sessão iniciada e email verificado', function () {
    auth()->logout();

    $this->get(route('tags.index'))->assertRedirect(route('login'));
    $this->post(route('tags.store'), ['name' => 'Casa', 'color' => 'blue'])->assertRedirect(route('login'));

    $this->actingAs(User::factory()->unverified()->create());

    $this->get(route('tags.index'))->assertRedirect(route('verification.notice'));
    $this->post(route('tags.store'), ['name' => 'Casa', 'color' => 'blue'])->assertRedirect(route('verification.notice'));

    expect(Tag::count())->toBe(0);
});

it('apaga as etiquetas quando a conta é apagada', function () {
    $tag = Tag::factory()->for($this->user)->create();
    $task = Task::factory()->for($this->user)->create();
    $task->tags()->attach($tag);

    $this->user->delete();

    $this->assertDatabaseCount('tags', 0);
    $this->assertDatabaseCount('tag_task', 0);
});
