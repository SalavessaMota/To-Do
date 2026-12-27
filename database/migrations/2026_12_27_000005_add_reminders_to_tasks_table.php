<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // Minutos antes da hora da tarefa em que o lembrete é enviado (0 = na hora); nulo = sem lembrete
            $table->unsignedInteger('remind_minutes_before')->nullable();
            // Quando o lembrete foi enviado (ou dado como perdido); nulo = por enviar
            $table->timestamp('reminded_at')->nullable();

            // O comando dos lembretes corre todos os minutos e só quer as tarefas com lembrete por enviar
            $table->index(['reminded_at', 'remind_minutes_before']);
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['reminded_at', 'remind_minutes_before']);
            $table->dropColumn(['remind_minutes_before', 'reminded_at']);
        });
    }
};
