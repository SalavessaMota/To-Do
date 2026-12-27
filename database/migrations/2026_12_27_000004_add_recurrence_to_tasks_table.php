<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // daily, weekdays, weekly, monthly, yearly (ver Task::RECURRENCES); nulo = não repete
            $table->string('recurrence', 20)->nullable();
            // Último dia em que a tarefa ainda se repete; nulo = sem fim
            $table->date('recurrence_until')->nullable();
            // Ocorrência seguinte já criada, para concluir a tarefa duas vezes não criar duas
            $table->unsignedBigInteger('next_occurrence_id')->nullable()->index();
            // Data de partida da série. As ocorrências mensais e anuais contam-se a partir dela, e não da ocorrência
            // anterior: de 31 de janeiro passa a 28 de fevereiro e volta a 31 em março.
            $table->date('recurrence_anchor')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['next_occurrence_id']);
            $table->dropColumn(['recurrence', 'recurrence_until', 'next_occurrence_id', 'recurrence_anchor']);
        });
    }
};
