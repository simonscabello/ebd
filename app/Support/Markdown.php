<?php

namespace App\Support;

use App\Support\Bible\BibleLinks;
use Illuminate\Support\Str;
use League\CommonMark\Extension\SmartPunct\SmartPunctExtension;

/**
 * Conteúdo das lições é escrito em Markdown e convertido no servidor.
 * HTML bruto é removido e links inseguros (javascript:, data:) são bloqueados,
 * então o resultado pode ser exibido com segurança no front-end. Referências
 * bíblicas no texto viram botões que abrem o trecho (ver BibleLinks), e as
 * aspas retas digitadas saem curvas.
 */
class Markdown
{
    public static function toHtml(?string $markdown): ?string
    {
        if (blank($markdown)) {
            return null;
        }

        return trim(BibleLinks::link(Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ], [new SmartPunctExtension])));
    }

    /**
     * Títulos de seção (##): as partes do estudo. Os ### são subtítulos dentro delas.
     *
     * @return list<string>
     */
    public static function headings(?string $markdown): array
    {
        if (blank($markdown)) {
            return [];
        }

        preg_match_all('/^##\s+(.+?)\s*#*\s*$/m', $markdown, $matches);

        return array_map(
            fn (string $heading) => trim(html_entity_decode(strip_tags(Str::inlineMarkdown($heading, ['html_input' => 'strip'], [new SmartPunctExtension])), ENT_QUOTES | ENT_HTML5)),
            $matches[1],
        );
    }
}
