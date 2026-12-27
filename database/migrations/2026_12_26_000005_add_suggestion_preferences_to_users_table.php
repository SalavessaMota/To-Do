<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Última cidade e últimos interesses usados no pedido de sugestões.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('suggestion_city', 100)->nullable()->after('timezone');
            $table->string('suggestion_interests')->nullable()->after('suggestion_city');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['suggestion_city', 'suggestion_interests']);
        });
    }
};
