<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Nenhum teste pode chegar à API real da Anthropic, mesmo que a chave esteja no .env
        // ou numa variável de ambiente da consola (que se sobrepõe ao phpunit.xml).
        config(['services.anthropic.key' => null]);
    }
}
