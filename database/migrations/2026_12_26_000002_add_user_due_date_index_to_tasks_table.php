<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // Quase todas as consultas são por utilizador e data (início, lista, calendário)
            $table->index(['user_id', 'due_date']);
        });
    }

    public function down(): void
    {
        // O MySQL pode ter largado o índice implícito da chave estrangeira quando este índice
        // composto passou a servi-la; sem um índice em user_id o dropIndex falharia (erro 1553).
        Schema::table('tasks', function (Blueprint $table) {
            $table->index('user_id');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'due_date']);
        });
    }
};
