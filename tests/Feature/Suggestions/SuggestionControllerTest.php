<?php

use App\Contracts\TaskAssistant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fakes\FakeTaskAssistant;

beforeEach(function () {
    $this->assistant = new FakeTaskAssistant(['Visitar a Torre de Belém.', 'Passear no Jardim da Estrela.']);
    $this->app->instance(TaskAssistant::class, $this->assistant);

    $this->user = User::factory()->create();
    $this->payload = ['city' => 'Lisboa', 'interests' => 'arte, natureza'];
});

it('exige sessão iniciada', function () {
    $this->postJson(route('suggestions'), $this->payload)->assertUnauthorized();

    expect($this->assistant->calls)->toBe([]);
});

it('devolve as sugestões do assistente', function () {
    $this->actingAs($this->user)->postJson(route('suggestions'), $this->payload)
        ->assertOk()
        ->assertExactJson(['suggestions' => ['Visitar a Torre de Belém.', 'Passear no Jardim da Estrela.']]);

    expect($this->assistant->calls)->toBe([['city' => 'Lisboa', 'interests' => 'arte, natureza']]);
});

it('valida a cidade e os interesses, com mensagens em português', function () {
    $this->actingAs($this->user)->postJson(route('suggestions'), ['city' => '', 'interests' => str_repeat('a', 256)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['city', 'interests'])
        ->assertJsonPath('errors.city.0', 'É obrigatória a indicação de um valor para o campo cidade.');

    expect($this->assistant->calls)->toBe([]);
});

it('obriga a esperar entre pedidos e não volta a chamar o assistente', function () {
    $this->actingAs($this->user);

    $this->postJson(route('suggestions'), $this->payload)->assertOk();

    $response = $this->postJson(route('suggestions'), $this->payload)->assertTooManyRequests();

    expect($response->json('retry_after'))->toBeGreaterThan(0)->toBeLessThanOrEqual(60);
    expect($response->json('message'))->toContain('Aguarde');
    expect($this->assistant->calls)->toHaveCount(1);

    // Passado o período de espera volta a ser possível
    $this->travel(61)->seconds();

    $this->postJson(route('suggestions'), $this->payload)->assertOk();
    expect($this->assistant->calls)->toHaveCount(2);
});

it('o período de espera é por utilizador', function () {
    $this->actingAs($this->user)->postJson(route('suggestions'), $this->payload)->assertOk();

    $this->actingAs(User::factory()->create())->postJson(route('suggestions'), $this->payload)->assertOk();
});

it('explica quando não há sugestões para os dados indicados', function () {
    $this->assistant->suggestions = [];

    $this->actingAs($this->user)->postJson(route('suggestions'), ['city' => 'Xyzzy', 'interests' => 'qwerty'])
        ->assertOk()
        ->assertJsonPath('suggestions', [])
        ->assertJsonPath('message', 'Não foi possível encontrar sugestões para a cidade e os interesses indicados.');
});

it('mantém a espera normal quando a falha não é de rede nem da API', function () {
    // Uma recusa ou uma resposta cortada já foi cobrada: não pode servir para pedir mais depressa
    $this->assistant->unavailable = true;
    $this->assistant->transient = false;

    $this->actingAs($this->user);

    $this->postJson(route('suggestions'), $this->payload)->assertServiceUnavailable();

    $this->travel(11)->seconds();
    $this->postJson(route('suggestions'), $this->payload)->assertTooManyRequests();

    $this->travel(50)->seconds();
    $this->assistant->unavailable = false;
    $this->postJson(route('suggestions'), $this->payload)->assertOk();
});

it('tem um teto diário por utilizador', function () {
    config(['services.anthropic.daily_limit_per_user' => 2]);

    $this->actingAs($this->user);

    foreach (range(1, 2) as $ignored) {
        $this->postJson(route('suggestions'), $this->payload)->assertOk();
        $this->travel(61)->seconds();
    }

    $response = $this->postJson(route('suggestions'), $this->payload)->assertTooManyRequests();

    expect($response->json('message'))->toBe('Foi atingido o limite diário de sugestões. Tente novamente amanhã.');
    expect($response->json('retry_after'))->toBeGreaterThan(3600);
    expect($this->assistant->calls)->toHaveCount(2);

    // Outro utilizador não é afetado, e no dia seguinte volta a ser possível
    $this->actingAs(User::factory()->create())->postJson(route('suggestions'), $this->payload)->assertOk();

    $this->travel(1)->days();
    $this->actingAs($this->user)->postJson(route('suggestions'), $this->payload)->assertOk();
});

it('tem um teto diário para todos os utilizadores juntos', function () {
    config(['services.anthropic.daily_limit' => 2]);

    $this->actingAs(User::factory()->create())->postJson(route('suggestions'), $this->payload)->assertOk();
    $this->actingAs(User::factory()->create())->postJson(route('suggestions'), $this->payload)->assertOk();

    $this->actingAs(User::factory()->create())->postJson(route('suggestions'), $this->payload)
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Foi atingido o limite diário de sugestões. Tente novamente amanhã.');

    expect($this->assistant->calls)->toHaveCount(2);
});

it('não expõe a cidade e os interesses nos dados partilhados do utilizador', function () {
    $this->actingAs($this->user)->postJson(route('suggestions'), $this->payload)->assertOk();

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->missing('auth.user.suggestion_city')
        ->missing('auth.user.suggestion_interests'));
});

it('responde 503 quando o assistente falha e deixa tentar de novo ao fim de pouco tempo', function () {
    $this->assistant->unavailable = true;

    $this->actingAs($this->user);

    $this->postJson(route('suggestions'), $this->payload)
        ->assertServiceUnavailable()
        ->assertExactJson(['message' => 'Não foi possível obter sugestões. Tente novamente mais tarde.']);

    // Logo a seguir ainda é preciso esperar um pouco...
    $this->postJson(route('suggestions'), $this->payload)->assertTooManyRequests();

    // ...mas só 10 segundos, não o minuto inteiro
    $this->travel(11)->seconds();
    $this->assistant->unavailable = false;

    $this->postJson(route('suggestions'), $this->payload)->assertOk();
});

it('guarda a cidade e os interesses e mostra-os no formulário do início', function () {
    $this->actingAs($this->user);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('suggestionDefaults', ['city' => '', 'interests' => '']));

    $this->postJson(route('suggestions'), $this->payload)->assertOk();

    // Lido da base de dados, não do objeto em memória que o pedido alterou
    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'suggestion_city' => 'Lisboa',
        'suggestion_interests' => 'arte, natureza',
    ]);

    $this->actingAs($this->user->fresh())->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('suggestionDefaults', ['city' => 'Lisboa', 'interests' => 'arte, natureza']));
});
