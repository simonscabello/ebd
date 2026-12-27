<?php

namespace App\Queries;

use App\Models\Classroom;
use App\Models\Lesson;
use App\Models\User;
use App\Queries\Data\CurrentLesson;
use App\Support\ChurchCalendar;
use Illuminate\Support\Facades\Gate;

/**
 * A lição das férias: enquanto não há aula, o Início e Minha semana mostram a
 * última que já começou (lessons.vacation_from) no lugar da lição atual, que
 * espera a volta. Sem nenhuma marcada, tudo segue como fora das férias.
 */
class VacationLessonQuery
{
    /**
     * @return array{current: CurrentLesson, week: int, weeks: int}|null
     */
    public function for(Classroom $classroom, ?User $user): ?array
    {
        $vacation = $classroom->program?->currentVacation();
        $today = ChurchCalendar::todayString();

        if ($vacation === null || $today < $vacation['starts_on']) {
            return null;
        }

        $plan = Lesson::query()
            ->whereBelongsTo($classroom)
            ->whereBetween('vacation_from', [$vacation['starts_on'], $vacation['ends_on']])
            ->with(['series', 'classroom'])
            ->orderBy('vacation_from')
            ->orderBy('id')
            ->get();

        $index = $plan->filter(fn (Lesson $lesson) => $lesson->vacation_from?->toDateString() <= $today
            && Gate::forUser($user)->allows('view', $lesson))->keys()->last();

        if ($index === null) {
            return null;
        }

        return [
            // Sem encontro: a semana de leitura fecha no dia em que teria aula.
            'current' => new CurrentLesson(null, $plan[$index], false, 0, 0, collect(), ChurchCalendar::nextMeetingDay($classroom->meeting_weekday)),
            'week' => $index + 1,
            'weeks' => $plan->count(),
        ];
    }
}
