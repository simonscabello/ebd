<?php

namespace App\Actions\Meetings;

use App\Actions\Lessons\SyncLessonSchedule;
use App\Enums\MeetingStatus;
use App\Models\ClassMeeting;
use App\Models\Classroom;
use App\Support\ChurchCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Os encontros seguem a lição atual da classe (classrooms.current_lesson_id).
 *
 * O próximo encontro em aberto (hoje ou depois, planejado, sem chamada, não
 * encerrado e sem título) recebe a lição atual; sem nenhum em aberto, um é
 * criado no primeiro dia de encontro livre a partir de hoje. Os em aberto
 * mais adiante perdem a lição: a sequência vem da série, não da agenda.
 * Nas férias do programa não há encontro: os em aberto que caírem nelas vão
 * para os primeiros dias livres da volta.
 * Encontro com chamada, encerrado, realizado, "sem EBD" ou com título (evento
 * ou aula especial que o professor nomeou) não muda.
 *
 * Fora de uma requisição, chame dentro do fuso da igreja (ChurchCalendar::using).
 */
class SyncUpcomingMeeting
{
    public function __construct(private readonly SyncLessonSchedule $syncSchedule) {}

    /**
     * @param  string|null  $previousVacationEnd  fim (Y-m-d) das férias que acabaram de
     *                                            mudar: o encontro que esperava por ele é remarcado
     */
    public function handle(Classroom $classroom, ?string $previousVacationEnd = null): void
    {
        if (! $classroom->holdsMeetings()) {
            return;
        }

        DB::transaction(function () use ($classroom, $previousVacationEnd) {
            $classroom = Classroom::query()->lockForUpdate()->findOrFail($classroom->id);
            $lessonId = $classroom->current_lesson_id;
            $today = ChurchCalendar::today();

            $open = ClassMeeting::query()
                ->whereBelongsTo($classroom)
                ->where('status', MeetingStatus::Planned)
                ->whereDate('held_on', '>=', $today->toDateString())
                ->whereNull('attendance_taken_at')
                ->whereNull('finished_at')
                ->whereNull('title')
                ->chronological()
                // A chamada trava o encontro: esperar por ela e reler o estado.
                ->lockForUpdate()
                ->get();

            // Só quem está na data da volta esperava pelas férias; outra data foi escolha do professor.
            if ($previousVacationEnd !== null && ($first = $open->first()) !== null) {
                $return = CarbonImmutable::parse($previousVacationEnd, ChurchCalendar::timezone())->addDay();

                if ($first->held_on->toDateString() === $this->freeDay($classroom, $return, $first)) {
                    $first->update(['held_on' => $this->freeDay($classroom, $today, $first)]);
                }
            }

            foreach ($open as $meeting) {
                if ($classroom->program->isOnVacation($meeting->held_on)) {
                    $from = CarbonImmutable::parse($meeting->held_on->toDateString(), ChurchCalendar::timezone());
                    $meeting->update(['held_on' => $this->freeDay($classroom, $from, $meeting)]);
                }
            }

            $open = $open->sortBy('held_on')->values();
            $next = $open->first();

            if ($next === null && $lessonId !== null) {
                ClassMeeting::query()->create([
                    'classroom_id' => $classroom->id,
                    'held_on' => $this->freeDay($classroom, $today),
                    'lesson_id' => $lessonId,
                ]);
            } elseif ($next !== null && $next->lesson_id !== $lessonId) {
                $next->update(['lesson_id' => $lessonId]);
            }

            ClassMeeting::query()
                ->whereKey($open->skip(1)->modelKeys())
                ->whereNotNull('lesson_id')
                ->update(['lesson_id' => null]);

            $this->syncSchedule->handle($classroom);
        });
    }

    /**
     * Primeiro dia de encontro, a partir de $from, numa semana sem encontro
     * (realizado, "sem EBD" ou evento ocupam a semana) e fora das férias.
     */
    private function freeDay(Classroom $classroom, CarbonImmutable $from, ?ClassMeeting $moving = null): string
    {
        $taken = ClassMeeting::query()
            ->whereBelongsTo($classroom)
            ->whereDate('held_on', '>=', $from->subDays(6)->toDateString())
            ->when($moving, fn ($query, ClassMeeting $meeting) => $query->whereKeyNot($meeting->id))
            ->pluck('held_on')
            ->map(fn ($date) => $date->toDateString())
            ->all();

        $day = ChurchCalendar::onOrAfter($from, $classroom->meeting_weekday);

        $weekTaken = fn (CarbonImmutable $day) => array_filter(
            $taken,
            fn (string $d) => $d >= $day->subDays(6)->toDateString() && $d <= $day->toDateString(),
        ) !== [];

        // Termina: as datas ocupadas e as férias são finitas.
        while ($weekTaken($day) || $classroom->program->isOnVacation($day)) {
            $day = $day->addWeek();
        }

        return $day->toDateString();
    }
}
