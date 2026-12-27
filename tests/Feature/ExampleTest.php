<?php

it('abre a página inicial sem sessão', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
