<?php

namespace App\Support\Bible;

use App\Models\BibleVerse;

/**
 * Onde o versículo-chave fica dentro do texto base, para a "linha do
 * contexto" da lição e do Início: um traço por versículo do trecho e um ponto
 * no versículo-chave.
 */
final class ContextLine
{
    /** Acima disso os traços ficam finos demais na coluna lateral. */
    private const MAX_VERSES = 60;

    /**
     * Null quando não dá para situar o versículo no trecho: referência não
     * reconhecida, versículo fora do trecho, ou trecho que depende do tamanho
     * de um capítulo que não foi importado.
     *
     * @return array{verse: string, from: string, to: string, before: int, total: int}|null
     */
    public static function make(?string $passage, ?string $keyVerse): ?array
    {
        $key = Reference::parse($keyVerse)?->ranges[0] ?? null;

        if ($key === null || $key->fromVerse === null) {
            return null;
        }

        foreach (Reference::parse($passage)->ranges ?? [] as $range) {
            $line = $range->book === $key->book ? self::within($range, $key) : null;

            if ($line !== null) {
                return $line;
            }
        }

        return null;
    }

    /**
     * @return array{verse: string, from: string, to: string, before: int, total: int}|null
     */
    private static function within(Range $range, Range $key): ?array
    {
        $before = null;
        $total = 0;
        $last = 0;

        for ($chapter = $range->fromChapter; $chapter <= $range->toChapter && $total <= self::MAX_VERSES; $chapter++) {
            $first = $chapter === $range->fromChapter ? $range->fromVerse ?? 1 : 1;
            $last = $chapter === $range->toChapter && $range->toVerse !== null
                ? $range->toVerse
                : (int) BibleVerse::query()->where('book', $range->book->value)->where('chapter', $chapter)->max('verse');

            if ($last < $first) {
                return null;
            }

            if ($chapter === $key->fromChapter && $key->fromVerse >= $first && $key->fromVerse <= $last) {
                $before = $total + $key->fromVerse - $first;
            }

            $total += $last - $first + 1;
        }

        if ($before === null || $total < 2 || $total > self::MAX_VERSES) {
            return null;
        }

        return [
            'verse' => $key->label(),
            'from' => $range->fromChapter.'.'.($range->fromVerse ?? 1),
            'to' => "{$range->toChapter}.{$last}",
            'before' => $before,
            'total' => $total,
        ];
    }
}
