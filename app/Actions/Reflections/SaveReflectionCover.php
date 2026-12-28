<?php

namespace App\Actions\Reflections;

use App\Actions\Lessons\SaveLessonCover;
use App\Models\Reflection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Capa da reflexão: um JPEG deitado de 1200 × 630, o formato da prévia de
 * link do WhatsApp e das redes. A capa anterior é apagada.
 */
class SaveReflectionCover
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    /** @param  string  $bytes  conteúdo do arquivo (JPEG, PNG ou WebP) */
    public function handle(Reflection $reflection, string $bytes): void
    {
        $jpeg = SaveLessonCover::jpeg(SaveLessonCover::read($bytes, 'cover'), self::WIDTH, self::HEIGHT);
        $path = "reflection-covers/{$reflection->id}/".Str::random(32).'.jpg';

        if (! Storage::disk((string) config('ebd.materials.disk'))->put($path, $jpeg, ['visibility' => 'private', 'ContentType' => 'image/jpeg'])) {
            throw ValidationException::withMessages(['cover' => 'Não foi possível salvar a capa. Tente de novo.']);
        }

        $this->replace($reflection, $path);
    }

    public function remove(Reflection $reflection): void
    {
        $this->replace($reflection, null);
    }

    private function replace(Reflection $reflection, ?string $path): void
    {
        $previous = $reflection->cover_path;
        $reflection->forceFill(['cover_path' => $path])->save();

        if ($previous !== null) {
            Storage::disk((string) config('ebd.materials.disk'))->delete($previous);
        }
    }
}
