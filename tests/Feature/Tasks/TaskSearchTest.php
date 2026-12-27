<?php

use App\Http\Requests\Tasks\TaskFilterRequest;
use App\Models\Task;
use App\Models\User;
use App\Support\TaskSearch;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-06-17 12:00:00');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function searchable(User $user, string $title, ?string $notes = null, string $date = '2026-06-17', array $attributes = []): Task
{
    return Task::factory()->for($user)->dueOn($date)->create(['title' => $title, 'notes' => $notes, ...$attributes]);
}

it('encontra tarefas pelo título ou pelas notas, em todos os dias', function () {
    $byTitle = searchable($this->user, 'Comprar pão', null, '2026-06-20');
    $byNotes = searchable($this->user, 'Ir ao mercado', 'Não esquecer o pão de centeio', '2026-06-10');
    searchable($this->user, 'Lavar o carro');

    $this->get(route('tasks.index', ['q' => 'pão']))->assertInertia(fn (Assert $page) => $page
        ->has('tasks', 2)
        ->where('tasks.0.id', $byNotes->id)
        ->where('tasks.1.id', $byTitle->id)
        ->where('filters.q', 'pão')
        // Só com a pesquisa, procura-se em todos os dias
        ->where('filters.due_date', null));
});

it('ignora maiúsculas e acentos, e exige todas as palavras', function (string $search, int $expected) {
    searchable($this->user, 'Reunião com a Câmara Municipal');
    searchable($this->user, 'Reunião de equipa');

    $this->get(route('tasks.index', ['q' => $search]))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', $expected));
})->with([
    'sem acentos' => ['reuniao', 2],
    'maiúsculas' => ['CÂMARA', 1],
    'duas palavras, qualquer ordem' => ['municipal reuniao', 1],
    'parte de palavra' => ['equi', 1],
    'uma das palavras não existe' => ['reunião fiscal', 0],
    'sem resultados' => ['dentista', 0],
]);

it('combina a pesquisa com os outros filtros', function () {
    $match = searchable($this->user, 'Pagar a renda', null, '2026-06-17', ['completed' => true, 'priority' => 'high']);
    searchable($this->user, 'Pagar a água', null, '2026-06-17', ['priority' => 'high']);
    searchable($this->user, 'Pagar a luz', null, '2026-06-18', ['completed' => true, 'priority' => 'high']);

    $this->get(route('tasks.index', ['q' => 'pagar', 'state' => 'completed', 'due_date' => '2026-06-17']))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 1)->where('tasks.0.id', $match->id));
});

it('uma pesquisa vazia ou só com espaços não filtra', function () {
    searchable($this->user, 'Uma');
    searchable($this->user, 'Outra');

    $this->get(route('tasks.index', ['q' => '   ', 'due_date' => '']))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 2)->where('filters.q', ''));
});

it('não encontra tarefas de outra pessoa nem da reciclagem', function () {
    searchable(User::factory()->create(), 'Segredo alheio');
    searchable($this->user, 'Segredo apagado')->delete();
    $own = searchable($this->user, 'Segredo meu');

    $this->get(route('tasks.index', ['q' => 'segredo']))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 1)->where('tasks.0.id', $own->id));
});

it('pagina os resultados da pesquisa', function () {
    foreach (range(1, TaskFilterRequest::PAGE_SIZE + 2) as $number) {
        searchable($this->user, "Relatório $number");
    }
    searchable($this->user, 'Outra coisa');

    $this->get(route('tasks.index', ['q' => 'relatorio']))->assertInertia(fn (Assert $page) => $page
        ->has('tasks', TaskFilterRequest::PAGE_SIZE)
        ->where('hasMore', true));

    $this->get(route('tasks.index', ['q' => 'relatorio', 'limit' => TaskFilterRequest::PAGE_SIZE * 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('tasks', TaskFilterRequest::PAGE_SIZE + 2)
            ->where('hasMore', false));
});

it('recusa pesquisas demasiado compridas', function () {
    $this->get(route('tasks.index', ['q' => str_repeat('a', 101)]))->assertSessionHasErrors('q');
});

it('uma tarefa que não se consegue decifrar não parte a pesquisa', function () {
    $ok = searchable($this->user, 'Tarefa legível');
    $broken = searchable($this->user, 'Tarefa estragada');
    DB::table('tasks')->where('id', $broken->id)->update(['title' => 'isto-não-está-cifrado']);

    expect(TaskSearch::matchingIds($this->user->tasks(), ['tarefa'], 10))->toBe([$ok->id]);
});

it('separa a pesquisa em palavras únicas, sem acentos', function () {
    expect(TaskSearch::terms('  Pão   pao  CENTEIO '))->toBe(['pao', 'centeio'])
        ->and(TaskSearch::terms(null))->toBe([])
        ->and(TaskSearch::terms('   '))->toBe([]);
});

it('encontra tarefas por emojis e por outros alfabetos, e não devolve tudo com uma pesquisa só desses caracteres', function () {
    $emoji = searchable($this->user, 'Festa 🎉 da Ana');
    $cjk = searchable($this->user, '会议 com o fornecedor');
    searchable($this->user, 'Outra tarefa');

    $this->get(route('tasks.index', ['q' => '🎉']))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 1)->where('tasks.0.id', $emoji->id));

    $this->get(route('tasks.index', ['q' => '会议 fornecedor']))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 1)->where('tasks.0.id', $cjk->id));

    $this->get(route('tasks.index', ['q' => '🚀']))->assertInertia(fn (Assert $page) => $page->has('tasks', 0));
});

it('com os parâmetros que o formulário envia e a data vazia, procura em todos os dias', function () {
    $next = searchable($this->user, 'Pagar a renda', null, '2026-06-24');

    $this->get(route('tasks.index', ['q' => 'renda', 'state' => 'all', 'priority' => 'all', 'due_date' => '', 'tag' => '']))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 1)->where('tasks.0.id', $next->id));

    // Com a data de hoje, a mesma pesquisa não a encontra
    $this->get(route('tasks.index', ['q' => 'renda', 'due_date' => '2026-06-17']))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 0));
});

it('combina a pesquisa com o filtro de etiqueta', function () {
    $tag = $this->user->tags()->create(['name' => 'Casa', 'color' => 'green']);
    $tagged = searchable($this->user, 'Pintar a sala');
    $tagged->tags()->attach($tag);
    searchable($this->user, 'Pintar o portão');

    $this->get(route('tasks.index', ['q' => 'pintar', 'tag' => $tag->id]))
        ->assertInertia(fn (Assert $page) => $page->has('tasks', 1)->where('tasks.0.id', $tagged->id));
});

it('com exatamente uma página de resultados não oferece mais', function () {
    foreach (range(1, TaskFilterRequest::PAGE_SIZE) as $number) {
        searchable($this->user, "Fatura $number");
    }

    $this->get(route('tasks.index', ['q' => 'fatura']))->assertInertia(fn (Assert $page) => $page
        ->has('tasks', TaskFilterRequest::PAGE_SIZE)
        ->where('hasMore', false));
});
