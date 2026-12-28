<?php

namespace App\Mcp\Tools;

use App\Models\Reflection;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListReflections extends EbdTool
{
    protected string $name = 'list_reflections';

    protected string $title = 'Listar reflexões';

    protected string $description = 'Reflexões do blog público do dono do site, das mais novas para as mais antigas, com link, situação, capa e curtidas. Com reflection_id, devolve só ela, com o texto completo em Markdown.';

    public function shouldRegister(Request $request): bool
    {
        $user = $request->user();

        return $user instanceof User && $user->can('own-platform');
    }

    public function schema(JsonSchema $schema): array
    {
        return ['reflection_id' => $schema->integer()->description('Id de uma reflexão, para ler o texto completo.')];
    }

    public function handle(Request $request): Response
    {
        $this->authorize($request, 'own-platform');
        $id = $request->validate(['reflection_id' => ['nullable', 'integer']])['reflection_id'] ?? null;

        return $this->json([
            'reflections' => Reflection::query()
                ->withCount('likes')
                ->when($id !== null, fn ($query) => $query->whereKey($id))
                ->orderByDesc('id')
                ->get()
                ->map(fn (Reflection $item) => [
                    ...self::describe($item),
                    'likes' => $item->likes_count,
                    ...($id !== null ? ['body' => $item->body] : []),
                ])
                ->all(),
        ]);
    }

    /** @return array<string, mixed> */
    public static function describe(Reflection $reflection): array
    {
        return [
            'id' => $reflection->id,
            'title' => $reflection->title,
            'bible_reference' => $reflection->bible_reference,
            'summary' => $reflection->summary,
            'published' => $reflection->published_at !== null,
            'comments_open' => $reflection->comments_open,
            'url' => route('reflections.show', $reflection->slug),
            'cover_url' => $reflection->coverUrl(),
        ];
    }
}
