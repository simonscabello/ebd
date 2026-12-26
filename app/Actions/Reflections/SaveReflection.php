<?php

namespace App\Actions\Reflections;

use App\Models\Reflection;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Cria ou atualiza uma reflexão (tela do dono e servidor MCP). */
class SaveReflection
{
    public const RULES = [
        'title' => ['required', 'string', 'max:150'],
        'bible_reference' => ['nullable', 'string', 'max:150'],
        'summary' => ['nullable', 'string', 'max:200'],
        'body' => ['required', 'string', 'max:50000'],
        'comments_open' => ['required', 'boolean'],
        'published' => ['required', 'boolean'],
    ];

    public const ATTRIBUTES = ['title' => 'título', 'bible_reference' => 'texto-base', 'summary' => 'resumo', 'body' => 'texto'];

    /** @param  array<string, mixed>  $data  validado com RULES */
    public function handle(Reflection $reflection, array $data): Reflection
    {
        // Depois de publicada, o endereço não muda: o link já foi compartilhado.
        if ($reflection->published_at === null) {
            $reflection->slug = $this->slug($data['title'], $reflection->id);
        }

        $reflection->fill(Arr::except($data, 'published'));
        $reflection->published_at = $data['published'] ? ($reflection->published_at ?? now()) : null;
        $reflection->save();

        return $reflection;
    }

    private function slug(string $title, ?int $ignoreId): string
    {
        $base = Str::slug($title) ?: 'reflexao';
        $slug = $base;

        for ($n = 2; Reflection::query()->where('slug', $slug)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
