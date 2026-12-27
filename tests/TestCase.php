<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Os testes não dependem dos ficheiros compilados pelo Vite (public/build), que só existem depois
        // de "npm run build": assim correm também onde não há Node.
        $this->withoutVite();

        // Nenhum teste pode chegar à API real da Anthropic, mesmo que a chave esteja no .env
        // ou numa variável de ambiente da consola (que se sobrepõe ao phpunit.xml).
        config(['services.anthropic.key' => null]);
    }
}
