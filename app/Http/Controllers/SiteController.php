<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\Reflection;
use App\Models\Series;
use App\Support\Bible\ContextLine;
use App\Support\PixCode;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * O site público: em "/", os estudos e as reflexões do autor, para ler sem
 * conta; a lista completa dos estudos e a página "Apoie a Didaché" (Pix).
 * Quem é de uma classe ativa vê o app em "/" (HomeController).
 */
class SiteController extends Controller
{
    public function home(): Response
    {
        $volumes = self::volumes();

        return Inertia::render('site/home', [
            'volumes' => $volumes,
            'example' => self::example($volumes[0]['lessons'][0]['slug'] ?? null),
            'reflections' => ReflectionController::cards(3),
        ])->withViewData(['meta' => [
            'title' => config('brand.name').' · Estudos bíblicos e reflexões',
            'description' => 'Estudos bíblicos e reflexões de '.config('brand.author').', para ler no seu ritmo. Gratuito e sem cadastro.',
            'url' => route('home'),
        ]]);
    }

    /**
     * O versículo de exemplo do topo: o do primeiro estudo, dentro do trecho.
     *
     * @return array{slug: string, title: string, key_verse: string|null, line: array{verse: string, from: string, to: string, before: int, total: int}}|null
     */
    private static function example(?string $slug): ?array
    {
        $lesson = Lesson::query()->where('slug', $slug)->first();
        $line = ContextLine::make($lesson?->bible_reference, $lesson?->key_verse);

        return $lesson === null || $line === null ? null : [
            'slug' => $lesson->slug,
            'title' => $lesson->title,
            'key_verse' => $lesson->key_verse,
            'line' => $line,
        ];
    }

    public function studies(): Response
    {
        return Inertia::render('site/studies', [
            'volumes' => self::volumes(),
        ])->withViewData(['meta' => [
            'title' => 'Estudos · '.config('brand.name'),
            'description' => 'Estudos bíblicos de '.config('brand.author').' sobre versículos muito citados e pouco lidos no contexto. Gratuito e sem cadastro.',
            'url' => route('studies'),
        ]]);
    }

    /**
     * Os estudos do autor por série: as lições publicadas e públicas da
     * biblioteca oficial (o que o visitante enxerga, ver Church::idsVisibleTo).
     *
     * @return list<array{slug: string, title: string, description: string|null, cover_cutout_url: string|null, lessons: list<array{slug: string, number: int|null, title: string, bible_reference: string|null, summary: string|null, cover_url: string|null}>}>
     */
    private static function volumes(): array
    {
        return array_values(Series::query()
            ->whereHas('lessons', fn ($query) => $query->visibleTo(null))
            ->with(['lessons' => fn ($query) => $query->visibleTo(null)->inSequence()])
            ->get()
            ->sortBy('title', SORT_NATURAL)
            ->map(fn (Series $series) => [
                'slug' => $series->slug,
                'title' => $series->title,
                'description' => $series->description,
                // A cena do cartão no Início: a da primeira lição que tiver recorte.
                'cover_cutout_url' => $series->lessons->map(fn (Lesson $lesson) => $lesson->coverCutoutUrl())->filter()->first(),
                'lessons' => array_values($series->lessons->map(fn (Lesson $lesson) => [
                    'slug' => $lesson->slug,
                    'number' => $lesson->number,
                    'title' => $lesson->title,
                    'bible_reference' => $lesson->bible_reference,
                    'summary' => $lesson->summary,
                    'cover_url' => $lesson->coverUrl(thumbnail: true),
                ])->all()),
            ])->all());
    }

    /**
     * O estudo seguinte, na ordem da página Estudos (depois do último de um
     * volume vem o primeiro do próximo).
     *
     * @return array{slug: string, number: int|null, title: string, bible_reference: string|null, summary: string|null, cover_url: string|null}|null
     */
    public static function studyAfter(Lesson $lesson): ?array
    {
        $lessons = array_merge(...array_column(self::volumes(), 'lessons'));
        $index = array_search($lesson->slug, array_column($lessons, 'slug'), true);

        return $index === false ? null : ($lessons[$index + 1] ?? null);
    }

    /** Páginas públicas para os buscadores. */
    public function sitemap(): HttpResponse
    {
        $reflections = Reflection::query()->whereNotNull('published_at')->orderByDesc('published_at')->get();

        return response()->view('sitemap', ['pages' => [
            ['url' => route('home')],
            ['url' => route('studies')],
            ['url' => route('support')],
            ['url' => route('reflections.index')],
            ...$reflections->map(fn (Reflection $item) => [
                'url' => route('reflections.show', $item->slug),
                'updated' => $item->updated_at?->toIso8601String(),
            ])->all(),
            ...Lesson::query()->visibleTo(null)->orderBy('id')->get()->map(fn (Lesson $lesson) => [
                'url' => route('lessons.show', $lesson->slug),
                'updated' => $lesson->updated_at?->toIso8601String(),
            ])->all(),
        ]])->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function support(): Response
    {
        $payload = PixCode::fromConfig();

        return Inertia::render('site/support', [
            'pixKey' => (string) config('brand.pix.key'),
            'pixPayload' => $payload,
            'pixQr' => 'data:image/svg+xml;base64,'.base64_encode(PixCode::qrSvg($payload)),
        ])->withViewData(['meta' => [
            'title' => 'Apoie a '.config('brand.name'),
            'description' => 'A '.config('brand.name').' é gratuita e mantida por ofertas voluntárias via Pix. Qualquer valor ajuda.',
            'url' => route('support'),
        ]]);
    }
}
