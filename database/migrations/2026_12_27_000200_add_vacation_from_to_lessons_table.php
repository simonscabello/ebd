<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lição das férias: o dia em que ela vira o destaque do Início.
        Schema::table('lessons', function (Blueprint $table) {
            $table->date('vacation_from')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn('vacation_from');
        });
    }
};
