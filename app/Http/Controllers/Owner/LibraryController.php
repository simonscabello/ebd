<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\Series;
use App\Support\OfficialLibrary;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Estudos do dono, abertos para qualquer pessoa. Por dentro são a turma
 * "Estudos oficiais", mas aqui aparecem como área própria; editar as lições
 * continua pelas telas de sempre.
 */
class LibraryController extends Controller
{
    public function index(): Response
    {
        $classroom = OfficialLibrary::classroom();

        $series = Series::query()
            ->where('classroom_id', $classroom->id)
            ->with(['lessons' => fn ($query) => $query->orderByRaw('number is null, number')->orderBy('id')])
            ->orderBy('title')
            ->get();

        $loose = Lesson::query()
            ->where('classroom_id', $classroom->id)
            ->whereNull('series_id')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('owner/library', [
            'classroom_id' => $classroom->id,
            'series' => array_values($series->map(fn (Series $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'description' => $item->description,
                'lessons' => array_values($item->lessons->map(fn (Lesson $lesson) => self::lesson($lesson))->all()),
            ])->all()),
            'loose' => array_values($loose->map(fn (Lesson $lesson) => self::lesson($lesson))->all()),
        ]);
    }

    /**
     * @return array{id: int, title: string, status: string}
     */
    private static function lesson(Lesson $lesson): array
    {
        return [
            'id' => $lesson->id,
            'title' => $lesson->displayTitle(),
            'status' => $lesson->status->value,
        ];
    }
}
