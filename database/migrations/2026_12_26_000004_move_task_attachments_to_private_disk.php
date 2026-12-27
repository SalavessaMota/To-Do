<?php

use App\Support\AttachmentMover;
use Illuminate\Database\Migrations\Migration;

/**
 * Os anexos deixam de estar no disco público (acessíveis a quem tivesse o link)
 * e passam para o disco privado, servidos só por uma rota autenticada.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Os ficheiros que sobrarem no disco público pertenciam a tarefas ou contas já
        // eliminadas (antes desta versão a eliminação não apagava os ficheiros): são apagados.
        app(AttachmentMover::class)->move('public', 'local', deleteOrphans: true);
    }

    public function down(): void
    {
        app(AttachmentMover::class)->move('local', 'public');
    }
};
