<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Lessons\CreateLesson;
use App\Actions\Lessons\UpdateLesson;
use App\Actions\Meetings\SyncUpcomingMeeting;
use App\Actions\Teaching\AdvanceLesson;
use App\Enums\ClassroomRole;
use App\Enums\ContentAudience;
use App\Enums\LessonBlockKind;
use App\Enums\LessonStatus;
use App\Enums\LessonVisibility;
use App\Enums\MaterialType;
use App\Enums\MeetingStatus;
use App\Enums\Weekday;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LessonRequest;
use App\Http\Resources\ClassMeetingResource;
use App\Http\Resources\ClassroomResource;
use App\Http\Resources\LessonAudioResource;
use App\Http\Resources\LessonBlockResource;
use App\Http\Resources\LessonMaterialResource;
use App\Http\Resources\LessonReadingResource;
use App\Http\Resources\LessonResource;
use App\Http\Resources\SeriesResource;
use App\Models\ClassMeeting;
use App\Models\Classroom;
use App\Models\Lesson;
use App\Models\Series;
use App\Models\User;
use App\Queries\LessonForecastQuery;
use App\Support\ChurchCalendar;
use App\Support\OfficialLibrary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LessonController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Lesson::class);

        $filters = $request->validate([
            'classe' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(LessonStatus::class)],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $manageable = $request->user()->listedClassroomIds();

        // Próximo e último domingo de cada série: a que está em curso vem antes dos rascunhos.
        $seriesDates = ClassMeeting::query()->active()
            ->join('lessons as dated', 'dated.id', '=', 'class_meetings.lesson_id')
            ->whereNotNull('dated.series_id')
            ->groupBy('dated.series_id')
            ->select('dated.series_id')
            ->selectRaw('MIN(CASE WHEN class_meetings.held_on >= ? THEN class_meetings.held_on END) AS next_on', [ChurchCalendar::todayString()])
            ->selectRaw('MAX(class_meetings.held_on) AS last_on');

        $lessons = Lesson::query()
            ->select('lessons.*')
            ->leftJoin('series', 'series.id', '=', 'lessons.series_id')
            ->leftJoinSub($seriesDates, 'series_dates', 'series_dates.series_id', '=', 'lessons.series_id')
            ->whereIn('lessons.classroom_id', $manageable)
            ->when($filters['classe'] ?? null, fn ($q, $id) => $q->where('lessons.classroom_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('lessons.status', $status))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->whereRaw('unaccent(lessons.title) ILIKE unaccent(?)', ['%'.addcslashes($term, '%_\\').'%']))
            ->with(['classroom', 'series'])
            ->withCount(['materials'])
            // Agrupadas por série, na ordem da revista: com domingo marcado (a mais
            // próxima primeiro), depois as já dadas, depois as sem domingo; sem série no fim.
            ->orderByRaw('lessons.series_id IS NULL')
            ->orderByRaw('series_dates.next_on IS NULL, series_dates.next_on')
            ->orderByRaw('series_dates.last_on DESC NULLS LAST')
            ->orderByRaw('series.starts_on DESC NULLS LAST')
            ->orderByDesc('lessons.series_id')
            ->orderByRaw('lessons.number IS NULL, lessons.number')
            ->orderBy('lessons.title')
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('admin/lessons/index', [
            'lessons' => LessonResource::collection($lessons),
            'filters' => [
                'classe' => $filters['classe'] ?? null,
                'status' => $filters['status'] ?? null,
                'q' => $filters['q'] ?? '',
            ],
            'classrooms' => $this->manageableClassrooms($request->user()),
            'statuses' => collect(LessonStatus::cases())->map(fn (LessonStatus $s) => ['value' => $s->value, 'label' => $s->label()]),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('viewAny', Lesson::class);

        $classrooms = $this->manageableClassrooms($request->user());
        $classroomIds = $classrooms->collection->pluck('id');
        // ?classe= só pré-seleciona uma turma que a pessoa gerencia.
        $classroomId = $classroomIds->contains($request->integer('classe')) ? $request->integer('classe') : $classroomIds->first();

        return Inertia::render('admin/lessons/create', [
            'classrooms' => $classrooms,
            'series' => SeriesResource::collection(
                Series::query()->whereIn('classroom_id', $classroomIds)->orderByDesc('starts_on')->orderBy('title')->get()
            ),
            'defaults' => [
                'classroom_id' => $classroomId,
                'series_id' => $request->integer('serie') ?: null,
            ],
            'isOpenStudy' => OfficialLibrary::isOfficialId($classroomId),
            'visibilities' => $this->visibilityOptions(),
        ]);
    }

    public function store(LessonRequest $request, CreateLesson $create): RedirectResponse
    {
        /** @var Classroom $classroom */
        $classroom = $request->classroom();

        $lesson = $create->handle($request->user(), $classroom, $request->validated());

        $this->toast('Lição criada como rascunho. Agora adicione leituras e materiais.');

        return to_route('admin.lessons.edit', $lesson);
    }

    public function edit(Request $request, Lesson $lesson, LessonForecastQuery $forecastQuery, SyncUpcomingMeeting $sync): Response
    {
        Gate::authorize('update', $lesson);

        $lesson->load(['classroom', 'series', 'authors', 'materials', 'readings', 'blocks', 'meetings']);
        // Como na página da classe: o encontro da lição atual precisa estar em dia para a previsão.
        $sync->handle($lesson->classroom);
        $forecast = $forecastQuery->for($lesson->classroom->refresh());

        return Inertia::render('admin/lessons/edit', [
            // Estudo aberto do autor: sem classe nem encontros na tela.
            'isOpenStudy' => OfficialLibrary::isOfficial($lesson->classroom),
            'lesson' => [
                'id' => $lesson->id,
                'classroom' => ClassroomResource::make($lesson->classroom),
                'series_id' => $lesson->series_id,
                'number' => $lesson->number,
                'title' => $lesson->title,
                'slug' => $lesson->slug,
                'url' => route('lessons.show', $lesson->slug),
                'summary' => $lesson->summary,
                'bible_reference' => $lesson->bible_reference,
                'key_verse' => $lesson->key_verse,
                'goal' => $lesson->goal,
                'content' => $lesson->content,
                'visibility' => $lesson->visibility->value,
                'vacation_from' => $lesson->vacation_from?->toDateString(),
                'status' => $lesson->status->value,
                'status_label' => $lesson->status->label(),
                'slug_locked' => $lesson->status !== LessonStatus::Draft,
                'transitions' => collect($lesson->status->allowedTransitions())->map(fn (LessonStatus $s) => $s->value),
                'author_ids' => $lesson->authors->pluck('id'),
                'cover_url' => $lesson->coverUrl(thumbnail: true),
                'materials' => LessonMaterialResource::collection($lesson->materials),
                'readings' => LessonReadingResource::collection($lesson->readings),
                'blocks' => LessonBlockResource::editable($lesson->blocks, $request),
                'meetings' => $lesson->meetings->map(fn (ClassMeeting $meeting) => [
                    ...ClassMeetingResource::make($meeting)->resolve($request),
                    'url' => route('admin.classrooms.meetings.show', [$lesson->classroom, $meeting]),
                ]),
                'meetings_url' => route('admin.classrooms.meetings.index', $lesson->classroom),
                // Só para a que ainda não tem encontro: a previsão, se ela vem a seguir na série.
                'forecast_label' => $lesson->meetings->isEmpty() && isset($forecast[$lesson->id])
                    ? ChurchCalendar::formatLong($forecast[$lesson->id])
                    : null,
            ],
            // Fora de "lesson" para a página recarregar só isto enquanto o áudio é gerado.
            'audio' => LessonAudioResource::manage($lesson),
            'series' => SeriesResource::collection($lesson->classroom->series()->orderByDesc('starts_on')->orderBy('title')->get()),
            'authors' => $lesson->classroom->members()
                ->wherePivot('role', ClassroomRole::Teacher->value)
                ->orderBy('name')
                ->get(['users.id', 'users.name'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name]),
            'visibilities' => $this->visibilityOptions(),
            'materialTypes' => collect(MaterialType::cases())->map(fn (MaterialType $type) => [
                'value' => $type->value,
                'label' => $type->label(),
                'accepts_upload' => $type->acceptsUpload(),
                'requires_upload' => $type->requiresUpload(),
                'requires_url' => $type->requiresUrl(),
                'accept' => collect($type->allowedExtensions())->map(fn ($ext) => ".{$ext}")->implode(','),
                'max_mb' => (int) floor($type->maxUploadKilobytes() / 1024),
            ]),
            'weekdays' => collect(Weekday::cases())->map(fn (Weekday $d) => ['value' => $d->value, 'label' => $d->label()]),
            'blockKinds' => collect(LessonBlockKind::cases())->map(fn (LessonBlockKind $k) => [
                'value' => $k->value,
                'label' => $k->label(),
                'default_audience' => $k->defaultAudience()->value,
            ]),
            'audiences' => collect(ContentAudience::cases())->map(fn (ContentAudience $a) => ['value' => $a->value, 'label' => $a->label()]),
        ]);
    }

    public function update(LessonRequest $request, Lesson $lesson, UpdateLesson $update): RedirectResponse
    {
        $update->handle($lesson, $request->validated());

        $this->toast('Lição salva.');

        return back();
    }

    public function destroy(Lesson $lesson, AdvanceLesson $advance, SyncUpcomingMeeting $sync): RedirectResponse
    {
        Gate::authorize('delete', $lesson);

        DB::transaction(function () use ($lesson) {
            // Domingos planejados ficam livres; encontros já realizados continuam
            // como histórico (a lição excluída pode ser restaurada).
            $lesson->meetings()->where('status', MeetingStatus::Planned)->update(['lesson_id' => null]);
            $lesson->delete();
        });

        // Exclusão é soft delete: a FK não limpa a lição atual sozinha.
        $classroom = $lesson->classroom;
        $classroom->current_lesson_id === $lesson->id
            ? $advance->handle($classroom, $lesson->id)
            : $sync->handle($classroom);

        $this->toast('Lição excluída.');

        return redirect(OfficialLibrary::lessonsUrl($classroom));
    }

    /**
     * @return AnonymousResourceCollection
     */
    private function manageableClassrooms(User $user)
    {
        return ClassroomResource::collection(
            Classroom::query()->whereIn('id', $user->manageableClassroomIds())->ordered()->get()
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function visibilityOptions(): array
    {
        return array_map(
            fn (LessonVisibility $v) => ['value' => $v->value, 'label' => $v->label()],
            LessonVisibility::cases(),
        );
    }
}
