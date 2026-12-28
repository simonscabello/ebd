<?php

namespace App\Http\Controllers;

use App\Actions\Reflections\SaveReflectionCover;
use App\Models\PushSubscription;
use App\Models\Reflection;
use App\Models\ReflectionComment;
use App\Support\ChurchCalendar;
use App\Support\Markdown;
use App\Support\Push\PushMessage;
use App\Support\Push\PushSender;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reflexões: o blog público do dono do site. Ler, curtir e comentar não
 * exigem conta; o comentário só aparece depois de aprovado (Owner\ReflectionController).
 */
class ReflectionController extends Controller
{
    private const VISITOR_COOKIE = 'reflexoes_visitante';

    /**
     * As reflexões publicadas, da mais nova para a mais antiga (lista e Início).
     *
     * @return list<array{slug: string, title: string, bible_reference: string|null, excerpt: string, cover_url: string|null, published_on: string|null}>
     */
    public static function cards(?int $limit = null): array
    {
        return array_values(Reflection::query()
            ->whereNotNull('published_at')
            ->orderByDesc('published_at')
            ->when($limit !== null, fn ($query) => $query->limit((int) $limit))
            ->get()
            ->map(fn (Reflection $item) => [
                'slug' => $item->slug,
                'title' => $item->title,
                'bible_reference' => $item->bible_reference,
                'excerpt' => $item->excerpt(),
                'cover_url' => $item->coverUrl(),
                'published_on' => self::date($item->published_at),
            ])->all());
    }

    public function index(): Response
    {
        // shortcut: lista sem páginas, dividir quando passar de umas 100 reflexões.
        return Inertia::render('site/reflections', [
            'reflections' => self::cards(),
        ])->withViewData(['meta' => [
            'title' => 'Reflexões · '.config('brand.name'),
            'description' => 'Reflexões curtas sobre a Bíblia e a vida cristã.',
            'url' => route('reflections.index'),
        ]]);
    }

    public function show(Request $request, Reflection $reflection): Response
    {
        $isOwner = $request->user()?->can('own-platform') ?? false;

        // O dono abre o rascunho para conferir; para os outros, ele não existe.
        abort_unless($reflection->published_at !== null || $isOwner, 404);

        $visitor = $request->cookie(self::VISITOR_COOKIE);
        $url = route('reflections.show', $reflection->slug);

        return Inertia::render('site/reflection', [
            'reflection' => [
                'id' => $reflection->id,
                'slug' => $reflection->slug,
                'title' => $reflection->title,
                'bible_reference_html' => Markdown::toHtml($reflection->bible_reference),
                'html' => Markdown::toHtml($reflection->body),
                'author' => $reflection->author?->name,
                'cover_url' => $reflection->coverUrl(),
                'published_on' => self::date($reflection->published_at),
                'comments_open' => $reflection->comments_open,
                'url' => $url,
            ],
            'likes' => $reflection->likes()->count(),
            'liked' => is_string($visitor) && $reflection->likes()->where('visitor', $visitor)->exists(),
            'comments' => array_values($reflection->comments()->whereNotNull('approved_at')->orderBy('id')->get()
                ->map(fn (ReflectionComment $comment) => [
                    'id' => $comment->id,
                    'name' => $comment->name,
                    'body' => $comment->body,
                    'created_on' => self::date($comment->created_at),
                ])->all()),
            // "Leia também": as duas mais novas, fora esta.
            'others' => array_slice(array_values(array_filter(
                self::cards(3),
                fn (array $card) => $card['slug'] !== $reflection->slug,
            )), 0, 2),
            'canManage' => $isOwner,
        ])->withViewData([
            'meta' => [
                'title' => $reflection->title.' · '.config('brand.name'),
                'description' => $reflection->excerpt(),
                'url' => $url,
                'article' => [
                    '@context' => 'https://schema.org',
                    '@type' => 'BlogPosting',
                    'headline' => $reflection->title,
                    'description' => $reflection->excerpt(),
                    'image' => $reflection->coverUrl(),
                    'datePublished' => $reflection->published_at?->toIso8601String(),
                    'dateModified' => $reflection->updated_at?->toIso8601String(),
                    'author' => ['@type' => 'Person', 'name' => $reflection->author->name ?? config('brand.name')],
                    'inLanguage' => 'pt-BR',
                    'mainEntityOfPage' => $url,
                ],
            ],
            'ogImage' => $reflection->published_at !== null ? $reflection->coverUrl() : null,
            'ogImageSize' => [SaveReflectionCover::WIDTH, SaveReflectionCover::HEIGHT],
        ]);
    }

    /** Curte ou descurte: um voto por navegador. */
    public function like(Request $request, Reflection $reflection): RedirectResponse
    {
        abort_if($reflection->published_at === null, 404);

        $visitor = $request->cookie(self::VISITOR_COOKIE);

        if (! is_string($visitor) || ! Str::isUuid($visitor)) {
            $visitor = (string) Str::uuid();
            Cookie::queue(Cookie::forever(self::VISITOR_COOKIE, $visitor));
        }

        if ($reflection->likes()->where('visitor', $visitor)->delete() === 0) {
            // insertOrIgnore: dois toques ao mesmo tempo não viram erro.
            $reflection->likes()->insertOrIgnore([
                'reflection_id' => $reflection->id,
                'visitor' => $visitor,
                'created_at' => now(),
            ]);
        }

        return back();
    }

    public function comment(Request $request, Reflection $reflection, PushSender $push): RedirectResponse
    {
        abort_if($reflection->published_at === null, 404);
        abort_unless($reflection->comments_open, 403);

        $comment = $reflection->comments()->create($request->validate([
            'name' => ['required', 'string', 'max:60'],
            'body' => ['required', 'string', 'max:2000'],
        ], [], ['name' => 'nome', 'body' => 'comentário']));

        $push->send(
            PushSubscription::query()->whereRelation('user', 'is_admin', true)->get(),
            new PushMessage(
                title: 'Comentário para aprovar',
                body: "{$comment->name} em “{$reflection->title}”:\n".PushMessage::excerpt($comment->body, 120),
                url: route('owner.reflections.index'),
                tag: 'reflection-comments',
            ),
        );

        $this->toast('Comentário enviado. Ele aparece aqui depois de aprovado.');

        return back();
    }

    private static function date(?\DateTimeInterface $date): ?string
    {
        return $date === null
            ? null
            : ChurchCalendar::formatShort(CarbonImmutable::instance($date)->timezone(ChurchCalendar::timezone()));
    }
}
