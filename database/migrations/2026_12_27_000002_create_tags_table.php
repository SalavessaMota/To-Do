<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $name = $table->string('name', 30);

            // No MySQL a collation por omissão trata "Família" e "Familia" (e todos os emojis) como iguais,
            // e o índice único recusaria nomes que a validação aceita. Com a binária só colide o que é mesmo igual.
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $name->collation('utf8mb4_bin');
            }
            $table->string('color', 20)->default('gray');
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });

        Schema::create('tag_task', function (Blueprint $table) {
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();

            $table->primary(['tag_id', 'task_id']);
            $table->index('task_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_task');
        Schema::dropIfExists('tags');
    }
};
