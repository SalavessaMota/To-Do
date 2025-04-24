<?php

//use Illuminate\Foundation\Inspiring;
use App\Utils\PortugueseInspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(PortugueseInspiring::quote());
})->purpose('Display an inspiring quote');
