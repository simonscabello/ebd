<?php

namespace App\Actions\Lessons;

use App\Enums\LessonStatus;
use App\Models\Church;
use App\Models\Lesson;
use App\Support\ChurchCalendar;
use Illuminate\Validation\ValidationException;

/**
 * Publica a lição das férias que começa hoje, às 8h da igreja, com o aviso de
 * sempre. Só no próprio dia: a que o professor despublicar depois não volta.
 *
 * shortcut: uma tentativa só, às 8h, para não pôr no ar um texto pela metade; se o
 * agendador falhar nessa hora, ou o dia for marcado depois dela, publica-se à mão.
 */
class PublishVacationLessons
{
    private const HOUR = 8;

    public function __construct(private readonly ChangeLessonStatus $changeStatus) {}

    public function handle(): void
    {
        foreach (Church::atLocalHour(self::HOUR) as $church) {
            ChurchCalendar::using($church, function () use ($church) {
                $today = ChurchCalendar::today();

                $lessons = Lesson::query()
                    ->where('status', LessonStatus::Draft)
                    ->whereDate('vacation_from', $today->toDateString())
                    ->whereHas('classroom', fn ($query) => $query->active()->whereBelongsTo($church))
                    ->with('classroom.program')
                    ->get();

                foreach ($lessons as $lesson) {
                    // Férias tiradas ou encurtadas: a lição continua rascunho.
                    if (! $lesson->classroom->program?->isOnVacation($today)) {
                        continue;
                    }

                    try {
                        $this->changeStatus->handle($lesson, LessonStatus::Published);
                    } catch (ValidationException $e) {
                        // Lição ainda vazia: fica em rascunho e não segura as outras.
                        report($e);
                    }
                }
            });
        }
    }
}
