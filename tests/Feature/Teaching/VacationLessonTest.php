<?php

namespace Tests\Feature\Teaching;

use App\Actions\Lessons\PublishVacationLessons;
use App\Actions\Teaching\SetCurrentLesson;
use App\Enums\LessonStatus;
use App\Enums\LessonVisibility;
use App\Models\Church;
use App\Models\Classroom;
use App\Models\Lesson;
use App\Models\LessonReading;
use App\Models\PushSubscription;
use App\Models\Reflection;
use App\Models\User;
use App\Support\Push\PushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakePushSender;
use Tests\TestCase;

/**
 * Lição das férias: toma o lugar da atual no Início enquanto não há aula.
 */
class VacationLessonTest extends TestCase
{
    use RefreshDatabase;

    private Classroom $classroom;

    private Lesson $current;

    private Lesson $first;

    private Lesson $second;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ebd.timezone' => 'America/Sao_Paulo']);
        // Terça-feira da primeira semana de férias (27/12 a 31/01).
        $this->goTo('2026-12-29');

        $this->classroom = Classroom::factory()->create(['slug' => 'jovens']);
        $this->classroom->program->update(['vacation_starts_on' => '2026-12-27', 'vacation_ends_on' => '2027-01-31']);
        $this->current = Lesson::factory()->for($this->classroom)->number(4)->published()->create();
        $this->first = Lesson::factory()->for($this->classroom)->published()->create(['vacation_from' => '2026-12-28']);
        $this->second = Lesson::factory()->for($this->classroom)->create(['vacation_from' => '2027-01-04']);
        app(SetCurrentLesson::class)->handle($this->classroom, $this->current);
        $this->student = User::factory()->studentOf($this->classroom)->create();
    }

    private function goTo(string $date, int $hour = 10): void
    {
        $this->travelTo(now('America/Sao_Paulo')->setDateFrom($date)->setTime($hour, 5));
    }

    private function assertHomeShows(Lesson $lesson, ?int $week): void
    {
        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('nextLesson.id', $lesson->id)
            ->where($week === null ? 'vacation' : 'vacation.week', $week));
    }

    public function test_home_shows_the_vacation_lesson_and_what_waits_for_the_return(): void
    {
        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('nextLesson.id', $this->first->id)
            ->where('vacation.week', 1)
            ->where('vacation.weeks', 2)
            ->where('vacation.next.title', $this->current->displayTitle())
            ->where('meeting.held_on', '2027-02-07')
            ->where('series', null));

        // A da 2ª semana ainda é rascunho: fica a anterior até ela ir ao ar.
        $this->goTo('2027-01-05');
        $this->assertHomeShows($this->first, 1);
        $this->second->forceFill(['status' => LessonStatus::Published])->save();
        $this->assertHomeShows($this->second, 2);

        $this->goTo('2027-02-01');
        $this->assertHomeShows($this->current, null);
    }

    public function test_without_a_vacation_lesson_the_current_one_stays(): void
    {
        $this->first->update(['vacation_from' => null]);

        $this->assertHomeShows($this->current, null);
    }

    public function test_the_readings_of_the_vacation_lesson_count_for_the_week_and_the_streak(): void
    {
        $reading = LessonReading::factory()->for($this->first)->create(['weekday' => 2, 'reference' => 'Sl 23']);

        $this->actingAs($this->student)
            ->post("/licoes/{$this->first->slug}/leituras", ['weekday' => 2, 'reading_id' => $reading->id])
            ->assertSessionHasNoErrors();

        foreach (['/', '/minha-semana'] as $page) {
            $this->get($page)->assertInertia(fn (Assert $page) => $page
                ->where('week.lesson.id', $this->first->id)
                ->where('week.meeting', null)
                ->where('week.days.0.date', '2026-12-28')
                ->where('week.days.1.is_today', true)
                ->where('week.days.1.done', true)
                ->where('week.streak.current', 1));
        }
    }

    public function test_the_draft_goes_live_at_eight_on_its_day_and_warns_the_class(): void
    {
        PushSubscription::factory()->for($this->student)->create();
        $this->app->instance(PushSender::class, $sender = new FakePushSender);
        $empty = Lesson::factory()->for($this->classroom)->create(['vacation_from' => '2027-01-04', 'content' => null]);
        $publish = fn () => app(PublishVacationLessons::class)->handle();

        $this->goTo('2027-01-04', 7);
        $publish();
        $this->assertSame(LessonStatus::Draft, $this->second->refresh()->status);

        $this->goTo('2027-01-04', 8);
        $publish();
        $publish();
        $this->assertSame(LessonStatus::Published, $this->second->refresh()->status);
        $this->assertSame(LessonStatus::Draft, $empty->refresh()->status);
        $this->assertSame(['Para ler nas férias'], $sender->sentTo($this->student)->pluck('title')->all());

        // Despublicada pelo professor: no dia seguinte continua fora do ar.
        $this->second->forceFill(['status' => LessonStatus::Draft])->save();
        $this->goTo('2027-01-05', 8);
        $publish();
        $this->assertSame(LessonStatus::Draft, $this->second->refresh()->status);
    }

    public function test_nothing_goes_live_when_the_vacation_is_cancelled(): void
    {
        $this->classroom->program->update(['vacation_starts_on' => null, 'vacation_ends_on' => null]);

        $this->goTo('2027-01-04', 8);
        app(PublishVacationLessons::class)->handle();

        $this->assertSame(LessonStatus::Draft, $this->second->refresh()->status);
    }

    public function test_reflections_show_only_during_the_vacation_and_only_in_the_owner_church(): void
    {
        $reflection = Reflection::factory()->create();
        Reflection::factory()->draft()->create();
        $slugs = fn (User $user) => $this->actingAs($user)->get('/')->viewData('page')['props']['reflections'];

        $this->assertSame([$reflection->slug], array_column($slugs($this->student), 'slug'));

        $other = Classroom::factory()->for(Church::factory())->create();
        $other->program->update(['vacation_starts_on' => '2026-12-27', 'vacation_ends_on' => '2027-01-31']);
        $this->assertSame([], $slugs(User::factory()->studentOf($other)->create()));

        $this->goTo('2027-02-01');
        $this->assertSame([], $slugs($this->student));
    }

    public function test_the_teacher_sets_the_day_in_the_lesson_form(): void
    {
        $teacher = User::factory()->teacherOf($this->classroom)->create();
        $data = ['title' => 'Salmo 23', 'visibility' => LessonVisibility::Public->value];

        $this->actingAs($teacher)->put("/admin/licoes/{$this->second->id}", [...$data, 'vacation_from' => '2027-01-11'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-11', $this->second->refresh()->vacation_from?->toDateString());

        $this->put("/admin/licoes/{$this->second->id}", [...$data, 'vacation_from' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->second->refresh()->vacation_from);
    }
}
