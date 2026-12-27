<?php

namespace App\Http\Controllers;

use App\Enums\ContentAudience;
use App\Http\Resources\ClassMeetingResource;
use App\Http\Resources\ClassroomResource;
use App\Http\Resources\LessonResource;
use App\Models\Church;
use App\Models\Classroom;
use App\Models\Reflection;
use App\Models\User;
use App\Queries\CurrentLessonQuery;
use App\Queries\LessonSeriesQuery;
use App\Queries\StudyWeekQuery;
use App\Queries\VacationLessonQuery;
use App\Support\ChurchCalendar;
use App\Support\ClassroomSelector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Home: responde "o que eu preciso estudar para o próximo domingo?".
 *
 * Para quem é da classe, também é a semana de estudo: a leitura de hoje (que
 * dá para marcar ali mesmo), o progresso da semana, a sequência e o conteúdo
 * do dia. A lista completa das leituras fica em "Leituras da semana".
 * Nas férias, a lição das férias toma o lugar da atual, que espera a volta.
 * Visitante (sem login) vê o site público (SiteController::home).
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, CurrentLessonQuery $lessons, ClassroomSelector $selector, StudyWeekQuery $week, LessonSeriesQuery $series, VacationLessonQuery $vacations, SiteController $site): Response|RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        // Quem não entrou vê o site de apresentação; aberto pelo app instalado
        // (start_url do manifest), vai direto para o login.
        if ($user === null) {
            return $request->query('origem') === 'app' ? redirect()->route('login') : $site->home();
        }

        // Quem acabou de criar a igreja (ainda sem nenhuma turma) começa pela
        // gestão, no passo a passo. Igreja que já tem turmas: tudo como antes.
        if ($user->memberClassroomIds() === [] && $user->administersAnyChurch()
            && $user->administeredClassroomIds() === []) {
            return redirect('/admin');
        }

        $classrooms = $selector->available($user);
        $classroom = $selector->selected($classrooms, $request->query('classe'));

        $current = $classroom ? $lessons->for($classroom, $user) : null;
        $vacation = $classroom ? $vacations->for($classroom, $user) : null;
        $shown = $vacation['current'] ?? $current;
        $lesson = $shown?->lesson;
        $isMember = $classroom && $user->isMemberOf($classroom);

        $lesson?->load([
            'readings',
            'materials' => fn ($q) => $q->where('audience', ContentAudience::Student),
        ]);

        // Com lição atual, o que já passou fica na série dela; sem lição, as últimas estudadas.
        $recent = $classroom && $lesson === null ? $lessons->recent($classroom, $user) : collect();

        return Inertia::render('home', [
            'greeting' => ChurchCalendar::greeting(),
            'today' => [
                'date' => ChurchCalendar::today()->toDateString(),
                'weekday' => ChurchCalendar::today()->dayOfWeekIso,
                'label' => ChurchCalendar::formatLong(ChurchCalendar::today()),
            ],
            'classrooms' => ClassroomResource::collection($classrooms),
            'classroom' => $classroom ? ClassroomResource::make($classroom) : null,
            'isMember' => $isMember,
            'isStudent' => $isMember && ! $user->isTeacherOf($classroom),
            'nextLesson' => $lesson ? LessonResource::make($lesson) : null,
            'week' => $isMember && $lesson ? $week->for($user, $classroom, $request, $shown) : null,
            'meeting' => $current?->meeting ? ClassMeetingResource::make($current->meeting) : null,
            'meetingIndex' => $current->meetingIndex ?? 0,
            'meetingTotal' => $current->meetingTotal ?? 0,
            'preparing' => $current->preparing ?? false,
            'cancelledBefore' => ClassMeetingResource::collection($current->cancelledBefore ?? collect()),
            'series' => $lesson && $vacation === null ? $series->for($lesson, $user) : null,
            'vacation' => $vacation === null ? null : [
                'week' => $vacation['week'],
                'weeks' => $vacation['weeks'],
                // A lição atual, que espera a volta.
                'next' => $current?->lesson === null ? null : [
                    'title' => $current->lesson->displayTitle(),
                    'url' => route('lessons.show', $current->lesson->slug),
                ],
            ],
            'reflections' => $classroom ? self::reflections($classroom) : [],
            'recentLessons' => LessonResource::collection($recent),
        ]);
    }

    /**
     * Nas férias, as últimas reflexões do dono do site. Só na igreja dele: as
     * outras não recebem no Início um texto que não é delas.
     *
     * @return list<array{slug: string, title: string, excerpt: string, cover_url: string|null}>
     */
    private static function reflections(Classroom $classroom): array
    {
        if (! $classroom->program?->isOnVacation(ChurchCalendar::today())
            || $classroom->church_id !== Church::primary()?->id) {
            return [];
        }

        return array_values(Reflection::query()
            ->whereNotNull('published_at')
            ->orderByDesc('published_at')
            ->limit(3)
            ->get()
            ->map(fn (Reflection $item) => [
                'slug' => $item->slug,
                'title' => $item->title,
                'excerpt' => $item->excerpt(),
                'cover_url' => $item->coverUrl(),
            ])->all());
    }
}
