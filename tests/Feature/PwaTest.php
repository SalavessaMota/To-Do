<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Versão que o service worker tem de declarar: muda sempre que a página offline
 * (a vista ou o ícone que ela embute) muda, para os browsers voltarem a guardá-la.
 */
function expectedWorkerVersion(): string
{
    $view = str_replace("\r\n", "\n", file_get_contents(resource_path('views/vendor/laravelpwa/offline.blade.php')));
    $icon = sha1_file(public_path('images/icons/icon-192x192.png'));

    return 'offline-'.substr(sha1($view.$icon), 0, 10);
}

it('a página offline abre sozinha, sem depender de mais nenhum ficheiro', function () {
    $response = $this->get('/offline');

    $response->assertOk()
        ->assertSee('Está sem ligação à internet')
        ->assertSee('Tentar novamente');

    $html = $response->getContent();

    // O service worker só responde a navegações: qualquer ficheiro à parte (imagem, folha de estilos,
    // script) não chegaria sem rede. Por isso tudo o que a página usa tem de estar embutido nela.
    preg_match_all('/\b(?:src|href)\s*=\s*["\']([^"\']*)["\']/i', $html, $matches);

    expect($matches[1])->not->toBeEmpty();

    foreach ($matches[1] as $url) {
        expect($url)->toStartWith('data:');
    }

    expect($html)->not->toContain('<link')->not->toContain('<script')->not->toContain('@import')->not->toContain('url(');
});

it('o manifest declara ícones que existem e têm o tamanho indicado', function () {
    // O nome não pode depender do APP_NAME, que numa instalação nova ainda diz "Laravel"
    config(['app.name' => 'Laravel']);

    $manifest = $this->get('/manifest.json')->assertOk()->json();

    expect($manifest['name'])->toBe('To Do');
    expect($manifest['short_name'])->toBe('To Do');
    expect($manifest['display'])->toBe('standalone');
    expect($manifest['start_url'])->toEndWith('/dashboard');
    expect($manifest['scope'])->toBe('/');
    expect($manifest['lang'])->toBe('pt-PT');

    // Os dois tamanhos que os browsers exigem para a aplicação poder ser instalada
    $anySizes = collect($manifest['icons'])->where('purpose', 'any')->pluck('sizes');

    expect($anySizes)->toContain('192x192')->toContain('512x512');
    expect(collect($manifest['icons'])->where('purpose', 'maskable'))->toHaveCount(1);

    foreach ($manifest['icons'] as $icon) {
        $file = public_path(ltrim($icon['src'], '/'));

        expect(is_file($file))->toBeTrue("Falta o ficheiro {$icon['src']}");

        [$width, $height] = getimagesize($file);

        expect("{$width}x{$height}")->toBe($icon['sizes']);
        expect($icon['type'])->toBe('image/png');
    }
});

it('os ícones usados nas etiquetas da página existem', function () {
    foreach (config('laravelpwa.manifest.icons') as $size => $icon) {
        $file = public_path(ltrim($icon['path'], '/'));

        expect(is_file($file))->toBeTrue("Falta o ficheiro {$icon['path']}");

        [$width, $height] = getimagesize($file);

        expect("{$width}x{$height}")->toBe($size);
    }
});

it('as imagens de arranque existem e têm o tamanho indicado', function () {
    foreach (config('laravelpwa.manifest.splash') as $size => $path) {
        $file = public_path(ltrim($path, '/'));

        expect(is_file($file))->toBeTrue("Falta o ficheiro {$path}");

        [$width, $height] = getimagesize($file);

        expect("{$width}x{$height}")->toBe($size);
    }
});

it('os atalhos do manifest abrem as páginas certas', function () {
    $shortcuts = $this->get('/manifest.json')->json('shortcuts');

    expect(array_column($shortcuts, 'name'))->toBe(['Nova tarefa', 'Calendário']);

    // O nome exato da rota: "/tasks/qualquer-coisa" também corresponderia a uma rota (tasks.show)
    $routes = array_map(
        fn (array $shortcut) => Route::getRoutes()->match(request()->create($shortcut['url']))->getName(),
        $shortcuts,
    );

    expect($routes)->toBe(['tasks.create', 'tasks.calendar']);

    $this->actingAs(User::factory()->create());

    foreach ($shortcuts as $shortcut) {
        $this->get($shortcut['url'])->assertOk();

        expect($shortcut['icons'][0]['sizes'])->toBe('96x96');
        expect(is_file(public_path(ltrim($shortcut['icons'][0]['src'], '/'))))->toBeTrue();
    }
});

it('o service worker só guarda a página offline e só trata de navegações', function () {
    $worker = file_get_contents(public_path('serviceworker.js'));

    // Uma entrada que não exista faz falhar a instalação inteira; era o que acontecia
    // com os caminhos antigos, de antes do Vite.
    expect($worker)->toContain("const OFFLINE_URL = '/offline';")->toContain('const PRECACHE = [OFFLINE_URL];');

    // Privacidade: nada da aplicação vai para a cache, e os pedidos que não são navegações não são tocados
    expect($worker)
        ->toContain("if (event.request.mode !== 'navigate') {")
        ->not->toContain('cache.put')
        ->not->toContain('/css/app.css')
        ->not->toContain('/js/app.js');
});

it('a versão do service worker acompanha a página offline', function () {
    $worker = file_get_contents(public_path('serviceworker.js'));
    $expected = expectedWorkerVersion();

    expect(str_contains($worker, "const VERSION = '{$expected}';"))->toBeTrue(
        "A página offline mudou: atualize a VERSION em public/serviceworker.js para '{$expected}'.",
    );
});

it('as páginas ligam o manifest e registam um só service worker, na raiz', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('rel="manifest"', false)
        ->assertSee('/manifest.json', false)
        ->assertSee("navigator.serviceWorker.register('/serviceworker.js'", false)
        ->assertSee("scope: '/'", false)
        ->assertDontSee("scope: '.'", false);
});
