<?php

namespace App\Mcp\Tools;

use App\Actions\Reflections\SaveReflection;
use App\Models\Reflection;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * Reflexão do dono do site. Diferente das lições, pode publicar: é o jeito
 * que ele escolheu de postar, e publicar não avisa ninguém.
 */
class SaveReflectionTool extends EbdTool
{
    protected string $name = 'save_reflection';

    protected string $title = 'Salvar reflexão';

    protected string $description = 'Cria uma reflexão no blog público do dono do site, ou edita uma existente (reflection_id; campos omitidos ficam como estão). Nasce como rascunho; só mande published=true quando a pessoa pedir para publicar. Devolve cover_upload_url, um link válido por 30 minutos para enviar a capa: curl -H "Accept: application/json" -F "cover=@capa.png" "<cover_upload_url>" (JPEG, PNG ou WebP deitado, de preferência 1200 × 630 ou maior; o que passar dessa proporção é cortado no centro).';

    public function shouldRegister(Request $request): bool
    {
        $user = $request->user();

        return $user instanceof User && $user->can('own-platform');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'reflection_id' => $schema->integer()->description('Id da reflexão a editar (veja list_reflections). Omita para criar.'),
            'title' => $schema->string()->description('Título, sem marcação. Obrigatório ao criar.'),
            'bible_reference' => $schema->string()->description('Texto-base, ex.: Jeremias 23.1-4,16-22. Não repita no corpo.'),
            'summary' => $schema->string()->description('Resumo de 1 ou 2 frases, até 200 caracteres (ideal até 150), sem marcação: é a descrição na prévia do link, no Google e na lista. Diga a pergunta ou a ideia central do texto, sem inventar nada. Sem ele, vale o começo do texto.'),
            'body' => $schema->string()->description('Texto em Markdown, sem o título. Obrigatório ao criar. Converta a marcação do WhatsApp (*negrito* vira **negrito**), ponha o versículo de abertura em citação (>), use ## só em textos longos e escreva as referências como "Jeremias 23.1" ou "Salmo 105.15": elas viram links que abrem o texto bíblico. Mantenha as palavras da pessoa.'),
            'comments_open' => $schema->boolean()->description('Aceita comentários (padrão: true).'),
            'published' => $schema->boolean()->description('true publica; false volta a rascunho.'),
        ];
    }

    public function handle(Request $request, SaveReflection $save): Response
    {
        $user = $this->actor($request);
        $this->authorize($request, 'own-platform');

        $id = $request->get('reflection_id');
        $reflection = $id === null ? null : (Reflection::query()->find((int) $id)
            ?? throw ValidationException::withMessages(['reflection_id' => 'Reflexão não encontrada. Veja os ids com list_reflections.']));

        $this->keepCurrentValues($request, $reflection === null
            ? ['comments_open' => true, 'published' => false]
            : [
                ...$reflection->only(['title', 'bible_reference', 'summary', 'body', 'comments_open']),
                'published' => $reflection->published_at !== null,
            ]);

        $data = $request->validate(SaveReflection::RULES, [], SaveReflection::ATTRIBUTES);

        $saved = $this->auditedSave($request, $reflection, null, fn () => $save->handle(
            $reflection ?? (new Reflection)->forceFill(['user_id' => $user->id]),
            $data,
        ));

        return $this->json([
            'saved' => $reflection === null ? 'created' : 'updated',
            'reflection' => ListReflections::describe($saved),
            'cover_upload_url' => URL::temporarySignedRoute('reflections.cover.upload', now()->addMinutes(30), ['reflection' => $saved->id]),
        ]);
    }
}
