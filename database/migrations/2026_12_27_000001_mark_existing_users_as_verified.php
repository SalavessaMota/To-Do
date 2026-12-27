<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A verificação de email passou a ser obrigatória para usar a aplicação. As contas que já existiam
 * nunca receberam um link de verificação, por isso ficam marcadas como verificadas: de outra forma
 * perderiam o acesso às suas tarefas de um momento para o outro.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        // Não há como saber que contas foram marcadas por esta migration
    }
};
