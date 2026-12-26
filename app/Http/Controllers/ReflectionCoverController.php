<?php

namespace App\Http\Controllers;

use App\Actions\Reflections\SaveReflectionCover;
use App\Models\Reflection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Capa da reflexão: entrega pública e envio (pela tela do dono ou pelo link temporário do MCP). */
class ReflectionCoverController extends Controller
{
    public function show(Reflection $reflection): Response
    {
        $disk = Storage::disk((string) config('ebd.materials.disk'));
        $published = $reflection->published_at !== null;

        abort_unless($published || Gate::allows('own-platform'), 404);
        abort_if($reflection->cover_path === null || ! $disk->exists($reflection->cover_path), 404);

        $response = $disk->response($reflection->cover_path, null, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        // O endereço muda a cada troca (?v=), então pode ficar em cache.
        $published ? $response->setPublic() : $response->setPrivate();

        return $response->setMaxAge(86400);
    }

    public function store(Request $request, Reflection $reflection, SaveReflectionCover $save): RedirectResponse
    {
        $this->save($request, $reflection, $save);
        $this->toast('Capa atualizada.');

        return back();
    }

    public function destroy(Reflection $reflection, SaveReflectionCover $save): RedirectResponse
    {
        $save->remove($reflection);
        $this->toast('Capa removida.');

        return back();
    }

    /** Envio pelo link assinado que o MCP devolve: a assinatura é a autorização. */
    public function upload(Request $request, Reflection $reflection, SaveReflectionCover $save): JsonResponse
    {
        $this->save($request, $reflection, $save);

        return response()->json(['saved' => true, 'cover_url' => $reflection->coverUrl()]);
    }

    private function save(Request $request, Reflection $reflection, SaveReflectionCover $save): void
    {
        $request->validate([
            'cover' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.config('ebd.covers.max_upload_kb')],
        ], [], ['cover' => 'capa']);

        $save->handle($reflection, (string) $request->file('cover')?->get());
    }
}
