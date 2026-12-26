<?php

namespace App\Http\Controllers\Owner;

use App\Actions\Reflections\SaveReflection;
use App\Actions\Reflections\SaveReflectionCover;
use App\Http\Controllers\Controller;
use App\Models\Reflection;
use App\Models\ReflectionComment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** O dono escreve e publica as reflexões e aprova os comentários. */
class ReflectionController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('owner/reflections/index', [
            'reflections' => Reflection::query()
                ->withCount(['likes', 'comments' => fn ($query) => $query->whereNotNull('approved_at')])
                // Rascunhos primeiro, depois as mais novas.
                ->orderByRaw('published_at desc nulls first')
                ->orderByDesc('id')
                ->get()
                ->map(fn (Reflection $item) => [
                    'id' => $item->id,
                    'slug' => $item->slug,
                    'title' => $item->title,
                    'published' => $item->published_at !== null,
                    'likes' => $item->likes_count,
                    'comments' => $item->comments_count,
                ]),
            'pending' => ReflectionComment::query()
                ->whereNull('approved_at')
                ->with('reflection')
                ->orderBy('id')
                ->get()
                ->map(fn (ReflectionComment $comment) => [
                    'id' => $comment->id,
                    'name' => $comment->name,
                    'body' => $comment->body,
                    'reflection' => $comment->reflection->title,
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('owner/reflections/form', ['reflection' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $reflection = new Reflection;
        $reflection->user_id = $user->id;

        return $this->save($request, $reflection);
    }

    public function edit(Reflection $reflection): Response
    {
        return Inertia::render('owner/reflections/form', [
            'reflection' => [
                ...$reflection->only(['id', 'slug', 'title', 'bible_reference', 'summary', 'body', 'comments_open']),
                'published' => $reflection->published_at !== null,
                'cover_url' => $reflection->coverUrl(),
            ],
        ]);
    }

    public function update(Request $request, Reflection $reflection): RedirectResponse
    {
        return $this->save($request, $reflection);
    }

    public function destroy(Reflection $reflection, SaveReflectionCover $cover): RedirectResponse
    {
        $cover->remove($reflection);
        $reflection->delete();

        $this->toast('Reflexão apagada.');

        return to_route('owner.reflections.index');
    }

    public function approve(ReflectionComment $comment): RedirectResponse
    {
        $comment->approved_at ??= now();
        $comment->save();

        $this->toast('Comentário publicado.');

        return back();
    }

    public function destroyComment(ReflectionComment $comment): RedirectResponse
    {
        $comment->delete();

        $this->toast('Comentário apagado.');

        return back();
    }

    private function save(Request $request, Reflection $reflection): RedirectResponse
    {
        $data = $request->validate(SaveReflection::RULES, [], SaveReflection::ATTRIBUTES);
        app(SaveReflection::class)->handle($reflection, $data);

        $this->toast($data['published'] ? 'Reflexão publicada.' : 'Rascunho salvo.');

        return to_route('owner.reflections.edit', $reflection->id);
    }
}
