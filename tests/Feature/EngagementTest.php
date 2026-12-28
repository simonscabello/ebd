<?php

namespace Tests\Feature;

use App\Actions\Teaching\SetCurrentLesson;
use App\Enums\Badge;
use App\Models\ClassMeeting;
use App\Models\Classroom;
use App\Models\Lesson;
use App\Models\LessonBlock;
use App\Models\LessonReading;
use App\Models\Series;
use App\Models\User;
use App\Support\StudyStreak;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Estudo do aluno durante a semana: leituras marcadas, Início e Leituras da semana,
 * anotações e selos.
 */
class EngagementTest extends TestCase
{
    use RefreshDatabase;

    private Classroom $classroom;

    private User $student;

    private Lesson $lesson;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ebd.timezone' => 'Europe/Madrid']);
        // Quarta-feira, 23/09/2026.
        $this->travelTo(now('Europe/Madrid')->setDate(2026, 9, 23)->setTime(10, 0));

        $this->classroom = Classroom::factory()->create(['slug' => 'adultos']);
        $this->student = User::factory()->studentOf($this->classroom)->create();
        $this->lesson = Lesson::factory()->for($this->classroom)->published()->number(11)->on('2026-09-27')->create([
            'slug' => 'e-necessario',
            'title' => 'É Necessário',
            'bible_reference' => 'Jo 9.1-41',
        ]);
    }

    /**
     * @return array<int, string> dia do plano => data em que marcou
     */
    private function checkins(): array
    {
        return DB::table('reading_checkins')->where('user_id', $this->student->id)->orderBy('weekday')->pluck('read_on', 'weekday')
            ->map(fn ($d) => substr((string) $d, 0, 10))->all();
    }

    private function checkIn(Lesson $lesson, int $weekday, string $readOn): void
    {
        DB::table('reading_checkins')->insert([
            'user_id' => $this->student->id,
            'lesson_id' => $lesson->id,
            'weekday' => $weekday,
            'read_on' => $readOn,
            'created_at' => now(),
        ]);
    }

    public function test_student_marks_any_day_of_the_plan_at_any_time_and_idempotently(): void
    {
        $friday = LessonReading::factory()->for($this->lesson)->create(['weekday' => 5, 'reference' => 'Rm 12.1-2']);

        // Quarta-feira: adianta a leitura de sexta e põe a de segunda em dia.
        $this->actingAs($this->student)->post('/licoes/e-necessario/leituras', ['weekday' => 5, 'reading_id' => $friday->id])->assertRedirect();
        $this->actingAs($this->student)->post('/licoes/e-necessario/leituras', ['weekday' => 5, 'reading_id' => $friday->id]);
        $this->actingAs($this->student)->post('/licoes/e-necessario/leituras', ['weekday' => 1]);

        // read_on é quando marcou; o dia do plano vem da leitura.
        $this->assertSame([1 => '2026-09-23', 5 => '2026-09-23'], $this->checkins());

        // A leitura manda no dia do plano, mesmo que o dia enviado seja outro.
        $this->actingAs($this->student)->post('/licoes/e-necessario/leituras', ['weekday' => 2, 'reading_id' => $friday->id]);
        $this->assertSame([1, 5], array_keys($this->checkins()));

        $this->actingAs($this->student)->delete('/licoes/e-necessario/leituras', ['weekday' => 1])->assertRedirect();
        $this->assertSame([5 => '2026-09-23'], $this->checkins());

        $this->actingAs($this->student)->post('/licoes/e-necessario/leituras', ['weekday' => 8])->assertSessionHasErrors('weekday');
    }

    public function test_only_members_can_check_in_and_guests_are_sent_to_login(): void
    {
        $this->post('/licoes/e-necessario/leituras', ['weekday' => 3])->assertRedirect(route('login'));

        $outsider = User::factory()->studentOf(Classroom::factory()->create())->create();
        $this->actingAs($outsider)->post('/licoes/e-necessario/leituras', ['weekday' => 3])->assertForbidden();

        $foreignReading = LessonReading::factory()->create();
        $this->actingAs($this->student)
            ->post('/licoes/e-necessario/leituras', ['weekday' => 3, 'reading_id' => $foreignReading->id])
            ->assertSessionHasErrors('reading_id');
    }

    public function test_week_readings_show_days_readings_and_drip_blocks(): void
    {
        LessonReading::factory()->for($this->lesson)->create(['weekday' => 1, 'reference' => 'Jo 1.1-14']);
        LessonReading::factory()->for($this->lesson)->create(['weekday' => 3, 'reference' => 'Rm 12.1-2']);
        LessonBlock::factory()->for($this->lesson)->drip(3)->create(['title' => 'Siloé significa Enviado']);
        LessonBlock::factory()->for($this->lesson)->drip(5)->create(['title' => 'Sexta']);
        LessonBlock::factory()->for($this->lesson)->teacherOnly()->create(['title' => 'Roteiro secreto']);
        $this->checkIn($this->lesson, 1, '2026-09-21');

        $this->actingAs($this->student)->get('/minha-semana')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('my-week')
                ->where('week.lesson.display_title', 'Lição 11 — É Necessário')
                ->where('week.meeting.days_until', 4)
                ->has('week.days', 7)
                ->where('week.days.0.done', true)
                ->where('week.days.0.readings.0.reference', 'Jo 1.1-14')
                ->where('week.days.2.is_today', true)
                ->where('week.days.2.done', false)
                ->has('week.todayBlocks', 1)
                ->where('week.todayBlocks.0.title', 'Siloé significa Enviado')
                // Cada dia traz o próprio conteúdo; o de sexta já vem (só avisa que chega lá).
                ->has('week.days.2.blocks', 1)
                ->where('week.days.4.is_future', true)
                ->where('week.days.4.blocks.0.title', 'Sexta')
                ->has('week.days.0.blocks', 0)
                ->where('week.progress.days_done', 1)
                ->where('week.progress.days_total', 2)
                ->missing('week.review')
                ->where('week.streak.current', 0));
    }

    public function test_blocks_without_day_are_spread_over_the_week(): void
    {
        foreach (['Seg', 'Ter', 'Qua'] as $title) {
            LessonBlock::factory()->for($this->lesson)->create(['title' => $title]);
        }

        $this->actingAs($this->student)->get('/minha-semana')
            ->assertInertia(fn (Assert $page) => $page
                ->where('week.todayBlocks.0.title', 'Qua'));
    }

    public function test_reading_of_the_day_only_counts_inside_the_lesson_week(): void
    {
        LessonReading::factory()->for($this->lesson)->create(['weekday' => 7, 'reference' => 'Jo 9.35-41']);
        $next = Lesson::factory()->for($this->classroom)->published()->on('2026-10-04')->create(['slug' => 'proxima']);
        LessonReading::factory()->for($next)->create(['weekday' => 1, 'reference' => 'Mt 12.38-42']);
        LessonReading::factory()->for($next)->create(['weekday' => 7, 'reference' => 'Mc 16.14-20']);

        // Domingo da aula: a leitura de hoje é a de domingo desta lição; a de
        // domingo da próxima lição só vale no domingo que vem.
        $this->travelTo(now('Europe/Madrid')->setDate(2026, 9, 27)->setTime(20, 0));

        $this->actingAs($this->student)->get('/licoes/e-necessario')
            ->assertInertia(fn (Assert $page) => $page->where('lesson.readings.0.is_today', true));
        $this->actingAs($this->student)->get('/licoes/proxima')
            ->assertInertia(fn (Assert $page) => $page
                ->where('lesson.readings.0.is_today', false)
                ->where('lesson.readings.1.is_today', false));

        // Segunda-feira, com a classe já na próxima lição: começa a semana de leitura dela.
        $this->travelTo(now('Europe/Madrid')->setDate(2026, 9, 28)->setTime(10, 0));
        app(SetCurrentLesson::class)->handle($this->classroom, $next);

        $this->actingAs($this->student)->get('/licoes/proxima')
            ->assertInertia(fn (Assert $page) => $page
                ->where('lesson.readings.0.reference', 'Mt 12.38-42')
                ->where('lesson.readings.0.is_today', true)
                ->where('lesson.readings.1.is_today', false));
        $this->actingAs($this->student)->get('/')
            ->assertInertia(fn (Assert $page) => $page
                ->where('week.lesson.slug', 'proxima')
                ->where('week.days.0.is_today', true)
                ->where('week.days.0.date', '2026-09-28')
                ->where('week.days.6.is_today', false));
    }

    public function test_home_brings_the_study_week_for_members(): void
    {
        LessonReading::factory()->for($this->lesson)->create(['weekday' => 3, 'reference' => 'Rm 12.1-2']);
        LessonBlock::factory()->for($this->lesson)->drip(3)->create(['title' => 'Siloé significa Enviado']);
        $this->checkIn($this->lesson, 3, '2026-09-23');

        // Quem é da classe vê no Início a leitura de hoje marcada, o progresso e o conteúdo do dia.
        $this->actingAs($this->student)->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('home')
                ->where('week.lesson.slug', 'e-necessario')
                ->where('week.days.2.is_today', true)
                ->where('week.days.2.done', true)
                ->where('week.progress.days_done', 1)
                ->where('week.todayBlocks.0.title', 'Siloé significa Enviado'));

        // Quem não é de classe nenhuma vê o site, sem semana de estudo.
        $this->actingAs(User::factory()->create())->get('/')->assertInertia(fn (Assert $page) => $page->component('site/home')->missing('week'));
    }

    public function test_student_in_two_classrooms_can_switch_week(): void
    {
        $jovens = Classroom::factory()->create(['slug' => 'jovens']);
        $this->student->classrooms()->attach($jovens, ['role' => 'student']);
        Lesson::factory()->for($jovens)->published()->on('2026-09-27')->create(['title' => 'Jovens']);

        $this->actingAs($this->student)->get('/minha-semana?classe=jovens')
            ->assertInertia(fn (Assert $page) => $page
                ->has('classrooms', 2)
                ->where('classroom.slug', 'jovens')
                ->where('week.lesson.title', 'Jovens'));
    }

    public function test_personal_note_is_private_to_the_student(): void
    {
        $this->actingAs($this->student)->put('/licoes/e-necessario/anotacao', ['body' => 'Uma coisa sei: eu era cego'])->assertRedirect();

        $this->actingAs($this->student)->get('/licoes/e-necessario')
            ->assertInertia(fn (Assert $page) => $page->where('study.note', 'Uma coisa sei: eu era cego'));

        $teacher = User::factory()->teacherOf($this->classroom)->create();
        $this->actingAs($teacher)->get('/licoes/e-necessario')
            ->assertInertia(fn (Assert $page) => $page->where('study.note', null));
        $this->actingAs($teacher)->get("/admin/classes/adultos/alunos/{$this->student->id}")
            ->assertOk()
            ->assertDontSee('Uma coisa sei');

        // Nota vazia apaga.
        $this->actingAs($this->student)->put('/licoes/e-necessario/anotacao', ['body' => '  ']);
        $this->assertDatabaseCount('lesson_notes', 0);
    }

    public function test_guests_get_no_personal_study_data(): void
    {
        $this->get('/licoes/e-necessario')->assertInertia(fn (Assert $page) => $page->where('study', null));
    }

    /** O Natal em Lucas saiu do app, mas o que já foi lido não some da sequência. */
    public function test_days_read_in_the_old_advent_plan_still_count_in_the_streak(): void
    {
        DB::table('advent_checkins')->insert(['user_id' => $this->student->id, 'year' => 2026, 'day' => 1, 'read_on' => '2026-09-22']);
        $this->checkIn($this->lesson, 3, '2026-09-23');

        $this->assertSame(2, app(StudyStreak::class)->for($this->student)['current']);
    }

    public function test_full_week_and_streak_badges_are_awarded_once(): void
    {
        // Semana passada: todas as leituras de uma lição, uma por dia.
        $previous = Lesson::factory()->for($this->classroom)->published()->on('2026-09-20')->create();
        foreach (range(1, 7) as $weekday) {
            $this->checkIn($previous, $weekday, '2026-09-'.(13 + $weekday));
        }
        $this->checkIn($this->lesson, 1, '2026-09-21');
        $this->checkIn($this->lesson, 2, '2026-09-22');

        $this->actingAs($this->student)->post('/licoes/e-necessario/leituras', ['weekday' => 3])->assertRedirect();
        $this->assertSame([Badge::Streak7->label(), Badge::FirstFullWeek->label(), Badge::FirstStep->label()], collect(session('inertia.flash_data.badges'))->pluck('label')->all());

        $this->actingAs($this->student)->post('/licoes/e-necessario/leituras', ['weekday' => 4]);
        $this->assertSame(3, DB::table('user_badges')->where('user_id', $this->student->id)->count());

        $this->actingAs($this->student)->get('/meu-progresso')
            ->assertInertia(fn (Assert $page) => $page
                ->component('my-progress')
                ->where('progress.streak.current', 10)
                ->has('progress.badges', 3));
    }

    public function test_first_reading_earns_first_step(): void
    {
        $this->actingAs($this->student)->post('/licoes/e-necessario/leituras', ['weekday' => 3]);

        $this->assertSame([Badge::FirstStep->label()], collect(session('inertia.flash_data.badges'))->pluck('label')->all());
    }

    public function test_coming_back_after_two_weeks_without_reading_earns_comeback(): void
    {
        // 14 dias inteiros sem ler (9 a 22) ainda não contam como volta.
        $this->checkIn($this->lesson, 1, '2026-09-08');
        $this->actingAs($this->student)->post('/licoes/e-necessario/leituras', ['weekday' => 3]);
        $this->assertDatabaseHas('user_badges', ['user_id' => $this->student->id, 'badge' => Badge::Comeback->value]);

        $other = User::factory()->studentOf($this->classroom)->create();
        DB::table('reading_checkins')->insert(['user_id' => $other->id, 'lesson_id' => $this->lesson->id, 'weekday' => 1, 'read_on' => '2026-09-09', 'created_at' => now()]);
        $this->actingAs($other)->post('/licoes/e-necessario/leituras', ['weekday' => 3]);
        $this->assertDatabaseMissing('user_badges', ['user_id' => $other->id, 'badge' => Badge::Comeback->value]);
    }

    public function test_reading_at_night_or_early_earns_surprise_badges_that_only_show_once_earned(): void
    {
        $at = fn (string $madrid) => CarbonImmutable::parse($madrid, 'Europe/Madrid')->utc()->toDateTimeString();
        $previous = Lesson::factory()->for($this->classroom)->published()->on('2026-09-20')->create();
        // Quatro noites; a 1h do dia 14 ainda é a noite do dia 13.
        foreach (['2026-09-10 23:00', '2026-09-11 22:30', '2026-09-12 23:59', '2026-09-13 23:10', '2026-09-14 01:00'] as $i => $time) {
            DB::table('reading_checkins')->insert(['user_id' => $this->student->id, 'lesson_id' => $previous->id, 'weekday' => $i + 1, 'read_on' => substr($time, 0, 10), 'created_at' => $at($time)]);
        }
        // Cinco manhãs cedo, em dias salteados (sem sequência de 7).
        $older = Lesson::factory()->for($this->classroom)->published()->on('2026-09-06')->create();
        foreach (['01', '03', '05', '07', '16'] as $i => $day) {
            DB::table('reading_checkins')->insert(['user_id' => $this->student->id, 'lesson_id' => $older->id, 'weekday' => $i + 1, 'read_on' => "2026-09-{$day}", 'created_at' => $at("2026-09-{$day} 06:30")]);
        }

        $this->actingAs($this->student)->get('/meu-progresso')
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.available_badges', fn ($badges) => collect($badges)->pluck('badge')->intersect(['night_owl', 'early_bird', 'comeback'])->isEmpty()));

        $this->travelTo(CarbonImmutable::parse('2026-09-23 22:15', 'Europe/Madrid'));
        $this->actingAs($this->student)->post('/licoes/e-necessario/leituras', ['weekday' => 3]);

        $this->assertSame([Badge::FirstStep->label(), Badge::NightOwl->label(), Badge::EarlyBird->label()], collect(session('inertia.flash_data.badges'))->pluck('label')->all());
        $this->actingAs($this->student)->get('/meu-progresso')
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.available_badges', fn ($badges) => collect($badges)->pluck('badge')->intersect(['night_owl', 'early_bird'])->count() === 2));
    }

    public function test_notes_in_five_lessons_earn_note_taker(): void
    {
        foreach (range(1, 4) as $i) {
            $lesson = Lesson::factory()->for($this->classroom)->published()->create();
            DB::table('lesson_notes')->insert(['user_id' => $this->student->id, 'lesson_id' => $lesson->id, 'body' => "Nota {$i}", 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAs($this->student)->get('/meu-progresso')
            ->assertInertia(fn (Assert $page) => $page->where('progress.available_badges.6.badge', Badge::NoteTaker->value)
                ->where('progress.available_badges.6.progress', ['current' => 4, 'target' => 5]));

        $this->actingAs($this->student)->put('/licoes/e-necessario/anotacao', ['body' => 'A quinta'])->assertRedirect();

        $this->assertSame([Badge::NoteTaker->label()], collect(session('inertia.flash_data.badges'))->pluck('label')->all());
    }

    public function test_reading_everything_on_the_weekend_still_completes_the_week(): void
    {
        $this->travelTo(now('Europe/Madrid')->setDate(2026, 9, 26)->setTime(10, 0));

        foreach (range(1, 6) as $weekday) {
            $this->actingAs($this->student)->post('/licoes/e-necessario/leituras', ['weekday' => $weekday]);
        }

        $this->assertDatabaseHas('user_badges', ['user_id' => $this->student->id, 'badge' => Badge::FirstFullWeek->value]);
        $this->assertDatabaseMissing('user_badges', ['user_id' => $this->student->id, 'badge' => Badge::Streak7->value]);
    }

    public function test_meu_progresso_lists_studied_lessons(): void
    {
        $past = Lesson::factory()->for($this->classroom)->published()->on('2026-09-20')->create(['title' => 'Passada']);
        LessonReading::factory()->for($past)->count(3)->sequence(['weekday' => 1], ['weekday' => 2], ['weekday' => 3])->create();
        $this->checkIn($past, 1, '2026-09-15');
        $meeting = ClassMeeting::query()->where('lesson_id', $past->id)->sole();
        $meeting->forceFill(['attendance_taken_at' => now()])->save();
        DB::table('attendances')->insert(['class_meeting_id' => $meeting->id, 'user_id' => $this->student->id, 'created_at' => now()]);

        $this->actingAs($this->student)->get('/meu-progresso')
            ->assertInertia(fn (Assert $page) => $page
                // A lição atual vem primeiro, mesmo antes do encontro.
                ->has('progress.lessons', 2)
                ->where('progress.lessons.0.id', $this->lesson->id)
                ->where('progress.lessons.0.current', true)
                ->where('progress.lessons.1.days_read', 1)
                ->where('progress.lessons.1.readings_total', 3)
                ->where('progress.lessons.1.present', 1)
                ->where('progress.lessons.1.meetings', 1));
    }

    public function test_teacher_is_never_absent_in_meu_progresso(): void
    {
        $teacher = User::factory()->teacherOf($this->classroom)->create();
        $past = Lesson::factory()->for($this->classroom)->published()->on('2026-09-20')->create(['title' => 'Passada']);
        ClassMeeting::query()->where('lesson_id', $past->id)->sole()->forceFill(['attendance_taken_at' => now()])->save();

        $this->actingAs($teacher)->get('/meu-progresso')
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.lessons.1.present', 1)
                ->where('progress.lessons.1.meetings', 1));
    }

    public function test_meu_progresso_tells_the_series_and_position_of_each_lesson(): void
    {
        $series = Series::factory()->for($this->classroom)->create(['title' => 'Milagres']);
        $first = Lesson::factory()->forSeries($series)->published()->on('2026-09-20')->create(['title' => 'Primeira']);
        $second = Lesson::factory()->forSeries($series)->published()->on('2026-10-04')->create(['title' => 'Segunda']);
        $this->classroom->forceFill(['current_lesson_id' => $second->id, 'current_series_id' => $series->id])->save();

        $this->actingAs($this->student)->get('/meu-progresso')
            ->assertInertia(fn (Assert $page) => $page
                ->has('progress.lessons', 2)
                ->where('progress.lessons.0.id', $second->id)
                ->where('progress.lessons.0.position', 2)
                ->where('progress.lessons.0.series.title', 'Milagres')
                ->where('progress.lessons.0.series.current', true)
                ->where('progress.lessons.1.id', $first->id)
                ->where('progress.lessons.1.position', 1)
                ->where('progress.lessons.1.current', false));
    }

    public function test_meu_progresso_shows_how_far_each_badge_is(): void
    {
        $past = Lesson::factory()->for($this->classroom)->published()->on('2026-09-20')->create(['title' => 'Passada']);
        $this->checkIn($past, 1, '2026-09-21');
        $this->checkIn($past, 2, '2026-09-22');
        $this->checkIn($past, 3, '2026-09-23');

        $this->actingAs($this->student)->get('/meu-progresso')
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.available_badges.0.badge', Badge::FirstFullWeek->value)
                ->where('progress.available_badges.0.progress', ['current' => 3, 'target' => 6])
                ->where('progress.available_badges.1.progress', ['current' => 3, 'target' => 7])
                ->where('progress.available_badges.2.progress', ['current' => 3, 'target' => 30])
                // Lição avulsa: sem série, os selos por série ficam sem número.
                ->where('progress.available_badges.3.progress', null));
    }

    public function test_lesson_without_reading_plan_has_zero_total(): void
    {
        Lesson::factory()->for($this->classroom)->published()->on('2026-09-20')->create(['title' => 'Sem plano']);

        $this->actingAs($this->student)->get('/meu-progresso')
            ->assertInertia(fn (Assert $page) => $page->where('progress.lessons.0.readings_total', 0));
    }
}
