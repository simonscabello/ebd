<?php

namespace App\Queries;

use App\Enums\MeetingStatus;
use App\Models\ClassMeeting;
use App\Models\Classroom;
use App\Models\Lesson;
use App\Models\User;
use App\Queries\Data\AttendanceBook;
use App\Queries\Data\CurrentLesson;
use App\Queries\Data\Period;
use App\Support\ChurchCalendar;
use App\Support\ProgramNames;
use App\Support\WeeklyMessage;

/**
 * Resumo da classe para o professor (tela Resumo e ferramenta
 * get_classroom_overview do MCP): este domingo, o último, pendências, quem
 * precisa de atenção, aniversariantes do mês e estudo em casa da lição atual.
 * Datas saem em Y-m-d; a tela formata.
 */
class ClassroomOverviewQuery
{
    /** Pendências: domingos passados ainda "planejados" nas últimas semanas. */
    private const PENDING_WEEKS = 8;

    public function __construct(
        private readonly CurrentLessonQuery $current,
        private readonly AttendanceBookQuery $books,
        private readonly HomeStudyQuery $homeStudy,
        private readonly StudentsNeedingAttention $needingAttention,
        private readonly WeeklyMessage $weeklyMessage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Classroom $classroom, User $user): array
    {
        $today = ChurchCalendar::today();
        $todayString = $today->toDateString();
        $week = $this->week($classroom, $user);

        $book = $this->books->for($classroom);

        // Sem domingo pela frente, a "lição da semana" é a do último domingo:
        // no Resumo ela aparece como último domingo, não como o próximo.
        $meeting = $week->meeting;
        $lesson = $meeting !== null ? $week->lesson : null;

        $study = $this->currentStudy($week, $book);

        $before = $meeting?->held_on->toDateString() ?? $todayString;
        $lastSunday = $book->meetings->reverse()->first(
            fn (ClassMeeting $m) => $meeting === null ? $m->held_on->toDateString() <= $todayString : $m->held_on->toDateString() < $before,
        );

        $period = Period::current($lesson?->series);

        return [
            'today' => $todayString,
            'week' => $meeting === null ? null : [
                'meeting' => [
                    'id' => $meeting->id,
                    'held_on' => $meeting->held_on->toDateString(),
                    'status' => $meeting->status->value,
                    'status_label' => app(ProgramNames::class)->statusLabel($meeting->status, $meeting->classroom_id),
                    'title' => $meeting->title,
                    'has_attendance' => $meeting->hasAttendance(),
                    'is_today' => $meeting->held_on->toDateString() === $todayString,
                    'notes' => $meeting->notes,
                    'is_finished' => $meeting->finished_at !== null,
                ],
                'lesson' => $lesson === null ? null : [
                    'id' => $lesson->id,
                    'slug' => $lesson->slug,
                    'display_title' => $lesson->displayTitle(),
                    'status' => $lesson->status->value,
                ],
                'meeting_index' => $week->meetingIndex,
                'meeting_total' => $week->meetingTotal,
                'cancelled_before' => $week->cancelledBefore->map(fn (ClassMeeting $m) => [
                    'held_on' => $m->held_on->toDateString(),
                    'title' => $m->title,
                ])->values()->all(),
                'can_take_attendance' => $meeting->held_on->toDateString() <= $todayString,
                'summary' => $meeting->hasAttendance() ? $book->sunday($meeting) : null,
                'weekly_message' => $lesson !== null ? $this->weeklyMessage->for($meeting) : null,
            ],
            'last_sunday' => $lastSunday === null ? null : [
                ...$this->sundayRow($lastSunday, $book),
                'notes' => $lastSunday->notes,
            ],
            'recent' => $book->meetings->reverse()->take(6)
                ->map(fn (ClassMeeting $m) => $this->sundayRow($m, $book))
                ->values()->all(),
            'pending' => ClassMeeting::query()
                ->whereBelongsTo($classroom)
                ->where('status', MeetingStatus::Planned)
                ->whereDate('held_on', '<', $todayString)
                ->whereDate('held_on', '>=', $today->subWeeks(self::PENDING_WEEKS)->toDateString())
                ->orderByDesc('held_on')
                ->with('lesson')
                ->get()
                ->map(fn (ClassMeeting $m) => [
                    'id' => $m->id,
                    'held_on' => $m->held_on->toDateString(),
                    'lesson' => $m->lesson?->displayTitle(),
                    'title' => $m->title,
                ])->all(),
            'attention' => $this->attention($classroom, $book, $study),
            'home_study' => $study === null ? null : array_diff_key($study, ['days' => true]),
            'birthdays' => $this->birthdays($book, $today->month, $today->day),
            'stats' => [
                'students' => $book->students->count(),
                'frequency' => $book->totals($period),
                'period' => ['label' => $period->label, 'series_id' => $period->seriesId, 'from' => $period->from, 'to' => $period->to, 'previous' => $period->isPreviousTo($lesson?->series)],
            ],
            'thresholds' => [
                'missed_meetings' => (int) config('ebd.insights.missed_meetings'),
                'inactive_days' => (int) config('ebd.insights.inactive_days'),
                'new_student_days' => StudentsNeedingAttention::NEW_STUDENT_DAYS,
            ],
        ];
    }

    /**
     * Estudo em casa da lição da semana (null sem domingo pela frente).
     *
     * @return array{lesson_id: int, lesson_title: string, readings_total: int, readers: int, expected: int, rate: int|null, avg_days: float, days: array<int, int>}|null
     */
    public function currentStudy(CurrentLesson $week, AttendanceBook $book): ?array
    {
        $lesson = $week->lesson;

        if ($lesson === null) {
            return null;
        }

        $firstSunday = ClassMeeting::query()->where('lesson_id', $lesson->id)->active()->min('held_on');
        $sunday = substr((string) ($firstSunday ?? ChurchCalendar::todayString()), 0, 10);

        return $this->homeStudy->forLessons([$lesson->id => $sunday], $book)[$lesson->id];
    }

    /**
     * Quem precisa de atenção (também usado na lista de Alunos).
     *
     * @param  array{readings_total: int, days: array<int, int>}|null  $study  estudo da lição atual
     * @return list<array{id: int, name: string, phone: string|null, reasons: list<string>, missed_in_a_row: int, last_present_on: string|null, last_read_on: string|null}>
     */
    public function attention(Classroom $classroom, AttendanceBook $book, ?array $study): array
    {
        return $this->needingAttention->for(
            $book,
            $this->homeStudy->lastReadOn($classroom, array_keys($book->since)),
            $study,
            $classroom->program,
        );
    }

    /**
     * @return array{id: int, held_on: string, lesson: string|null, title: string|null, present: int, expected: int, visitors: int, rate: int|null}
     */
    private function sundayRow(ClassMeeting $meeting, AttendanceBook $book): array
    {
        return [
            'id' => $meeting->id,
            'held_on' => $meeting->held_on->toDateString(),
            'lesson' => $meeting->lesson?->displayTitle(),
            'title' => $meeting->title,
            ...$book->sunday($meeting),
        ];
    }

    /**
     * Lição do card principal. Com a aula de hoje encerrada ("Encerrar aula";
     * a chamada sozinha não conta), passa para o próximo domingo: dá para
     * mandar a lição seguinte no grupo no mesmo dia, e hoje vira o "último
     * domingo". Sem próximo domingo, continua mostrando o de hoje.
     */
    private function week(Classroom $classroom, User $user): CurrentLesson
    {
        $today = ChurchCalendar::today();
        $week = $this->current->for($classroom, $user, $today);
        $meeting = $week->meeting;

        if ($meeting === null || $meeting->finished_at === null || $meeting->held_on->toDateString() !== $today->toDateString()) {
            return $week;
        }

        $next = $this->current->for($classroom, $user, $today->addDay());

        return $next->meeting !== null ? $next : $week;
    }

    /**
     * Aniversariantes do mês, pelo dia.
     *
     * @return list<array{id: int, name: string, phone: string|null, day: int, is_today: bool, turning: int}>
     */
    private function birthdays(AttendanceBook $book, int $month, int $day): array
    {
        $year = ChurchCalendar::today()->year;

        return array_values($book->students
            ->filter(fn (object $s) => $s->birth_date !== null && (int) substr($s->birth_date, 5, 2) === $month)
            ->map(fn (object $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'phone' => $s->phone,
                'day' => (int) substr((string) $s->birth_date, 8, 2),
                'is_today' => (int) substr((string) $s->birth_date, 8, 2) === $day,
                'turning' => $year - (int) substr((string) $s->birth_date, 0, 4),
            ])
            ->sortBy('day')
            ->all());
    }
}
