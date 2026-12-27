<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Férias do programa: do primeiro ao último dia sem aula, os dois inclusive.
        Schema::table('programs', function (Blueprint $table) {
            $table->date('vacation_starts_on')->nullable();
            $table->date('vacation_ends_on')->nullable();
        });

        DB::statement('ALTER TABLE programs ADD CONSTRAINT programs_vacation_check CHECK ((vacation_starts_on IS NULL) = (vacation_ends_on IS NULL) AND vacation_ends_on >= vacation_starts_on)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE programs DROP CONSTRAINT programs_vacation_check');

        Schema::table('programs', function (Blueprint $table) {
            $table->dropColumn(['vacation_starts_on', 'vacation_ends_on']);
        });
    }
};
