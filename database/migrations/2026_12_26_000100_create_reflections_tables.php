<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Reflexões públicas do dono do site (não pertencem a nenhuma igreja).
        Schema::create('reflections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150);
            $table->string('slug', 180)->unique();
            $table->string('bible_reference', 150)->nullable();
            $table->text('body');
            $table->string('cover_path')->nullable();
            $table->boolean('comments_open')->default(true);
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();
        });

        // Curtida sem conta: `visitor` é um código aleatório guardado num cookie.
        Schema::create('reflection_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reflection_id')->constrained()->cascadeOnDelete();
            $table->uuid('visitor');
            $table->timestamp('created_at')->nullable();

            $table->unique(['reflection_id', 'visitor']);
        });

        // Só aparece no site depois de aprovado.
        Schema::create('reflection_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reflection_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->text('body');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['reflection_id', 'approved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reflection_comments');
        Schema::dropIfExists('reflection_likes');
        Schema::dropIfExists('reflections');
    }
};
