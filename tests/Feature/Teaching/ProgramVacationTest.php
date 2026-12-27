<?php

namespace Tests\Feature\Teaching;

use App\Actions\Meetings\SyncUpcomingMeeting;
use App\Actions\Notifications\SendLessonReminder;
use App\Actions\Teaching\SetCurrentLesson;
use App\Models\ClassMeeting;
use App\Models\Classroom;
use App\Models\Lesson;
use App\Models\Program;
use App\Models\PushSubscription;
use App\Models\Series;
use App\Models\User;
use App\Queries\LessonForecastQuery;
use App\Support\Push\PushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakePushSender;
use Tests\TestCase;

/**
 * Férias do programa: sem aula no período, e a lição atual espera a volta.
 */
class ProgramVacationTest extends TestCase
{
    use RefreshDatabase;

    private Classroom $classroom;

    private Lesson $current;

    private Lesson $following;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ebd.timezone' => 'America/Sao_Paulo']);
        // Quarta-feira. A classe se reúne no domingo: o próximo é 20/12.
        $this->goTo('2026-12-16');

        $this->classroom = Classroom::factory()->create(['slug' => 'jovens']);
        $series = Series::factory()->for($this->classroom)->create();
        $this->current = Lesson::factory()->forSeries($series)->number(1)->published()->create();
        $this->following = Lesson::factory()->forSeries($series)->number(2)->published()->create();
        $this->admin = User::factory()->admin()->create();

        app(SetCurrentLesson::class)->handle($this->classroom, $this->current);
        $this->assertSame(['2026-12-20'], $this->dates());
    }

    private function goTo(string $date): void
    {
        $this->travelTo(now('America/Sao_Paulo')->setDateFrom($date)->setTime(10, 0));
    }

    /**
     * @return list<string> datas dos encontros da lição atual
     */
    private function dates(): array
    {
        return ClassMeeting::query()->where('lesson_id', $this->current->id)->chronological()->pluck('held_on')->map->toDateString()->all();
    }

    private function setVacation(?string $from, ?string $to)
    {
        return $this->actingAs($this->admin)->put("/admin/programas/{$this->classroom->program_id}/ferias", ['starts_on' => $from, 'ends_on' => $to]);
    }

    public function test_the_current_lesson_waits_for_the_first_meeting_after_the_vacation(): void
    {
        $this->setVacation('2026-12-20', '2027-01-31')->assertSessionHasNoErrors();

        $this->assertSame(['2027-02-07'], $this->dates());
        $this->assertSame('2027-02-07', $this->current->refresh()->scheduled_for?->toDateString());
        $this->assertSame('2027-02-14', app(LessonForecastQuery::class)->for($this->classroom->refresh())[$this->following->id]->toDateString());

        // No meio das férias a projeção de hora em hora não cria encontro.
        $this->goTo('2027-01-10');
        app(SyncUpcomingMeeting::class)->handle($this->classroom);
        $this->assertSame(1, ClassMeeting::query()->count());
        $this->assertSame(['2027-02-07'], $this->dates());
    }

    public function test_a_later_vacation_keeps_the_next_meeting_and_skips_the_period_in_the_forecast(): void
    {
        $this->setVacation('2026-12-21', '2027-01-31')->assertSessionHasNoErrors();

        $this->assertSame(['2026-12-20'], $this->dates());
        $this->assertSame('2027-02-07', app(LessonForecastQuery::class)->for($this->classroom->refresh())[$this->following->id]->toDateString());

        // Passado o encontro, a mesma lição que continua cai na volta.
        $this->goTo('2026-12-21');
        app(SyncUpcomingMeeting::class)->handle($this->classroom);
        $this->assertSame(['2026-12-20', '2027-02-07'], $this->dates());
    }

    public function test_changing_or_removing_the_vacation_brings_the_meeting_back(): void
    {
        $this->setVacation('2026-12-20', '2027-01-31');
        $this->setVacation('2026-12-20', '2027-01-09')->assertSessionHasNoErrors();
        $this->assertSame(['2027-01-10'], $this->dates());

        $this->setVacation(null, null)->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-20'], $this->dates());
        $this->assertNull($this->classroom->program->refresh()->currentVacation());
    }

    public function test_extra_empty_meetings_also_leave_the_vacation(): void
    {
        $extra = ClassMeeting::factory()->for($this->classroom)->on('2027-01-10')->create(['lesson_id' => null]);

        $this->setVacation('2026-12-20', '2027-01-31')->assertSessionHasNoErrors();

        $this->assertSame(['2027-02-07'], $this->dates());
        $this->assertSame('2027-02-14', $extra->refresh()->held_on->toDateString());
    }

    public function test_a_date_chosen_by_the_teacher_is_kept(): void
    {
        $meeting = $this->current->meetings()->sole();

        // Escolhida depois da volta: salvar ou tirar as férias não mexe nela.
        $this->setVacation('2026-12-20', '2027-01-31');
        $meeting->refresh()->update(['held_on' => '2027-02-21']);
        $this->setVacation('2026-12-20', '2027-01-31');
        $this->setVacation(null, null);
        $this->assertSame(['2027-02-21'], $this->dates());

        // Dentro das férias: vai para a volta, nunca para antes da data escolhida.
        $meeting->refresh()->update(['held_on' => '2026-12-27']);
        $this->setVacation('2026-12-27', '2027-01-31');
        $this->assertSame(['2027-02-07'], $this->dates());
    }

    public function test_a_class_that_leaves_the_program_leaves_its_vacation(): void
    {
        $this->setVacation('2026-12-20', '2027-01-31');
        $other = Program::factory()->create(['church_id' => $this->classroom->church_id]);

        $this->actingAs($this->admin)
            ->put('/admin/classes/jovens', ['name' => 'Jovens', 'is_active' => true, 'program_id' => $other->id])
            ->assertSessionHasNoErrors();

        $this->assertSame(['2026-12-20'], $this->dates());
    }

    public function test_only_the_classes_of_the_program_stop(): void
    {
        $other = Classroom::factory()->create(['program_id' => Program::factory()->create(['church_id' => $this->classroom->church_id])->id]);
        $lesson = Lesson::factory()->for($other)->published()->create();
        app(SetCurrentLesson::class)->handle($other, $lesson);

        $this->setVacation('2026-12-20', '2027-01-31');

        $this->assertSame('2026-12-20', $lesson->meetings()->sole()->held_on->toDateString());
    }

    public function test_titled_events_stay_and_untitled_meetings_are_refused_in_the_vacation(): void
    {
        $event = ClassMeeting::factory()->for($this->classroom)->on('2026-12-27')->create(['title' => 'Confraternização']);
        $this->setVacation('2026-12-20', '2027-01-31');
        $this->assertSame('2026-12-27', $event->refresh()->held_on->toDateString());

        $meeting = $this->current->meetings()->sole();
        $this->actingAs($this->admin)->put("/admin/encontros/{$meeting->id}", ['held_on' => '2027-01-10', 'title' => null])
            ->assertSessionHasErrors('held_on');
        $this->assertSame(['2027-02-07'], $this->dates());
    }

    public function test_attendance_does_not_open_a_meeting_in_the_vacation(): void
    {
        $this->setVacation('2026-12-20', '2027-01-31');
        $this->goTo('2026-12-27');

        $this->actingAs($this->admin)->get('/admin/classes/jovens/chamada')->assertRedirect();

        $this->assertFalse(ClassMeeting::query()->whereDate('held_on', '2026-12-27')->exists());
    }

    public function test_no_reminder_and_no_inactivity_alert_during_the_vacation(): void
    {
        $student = User::factory()->studentOf($this->classroom)->create();
        PushSubscription::factory()->for($student)->create();
        $this->app->instance(PushSender::class, $sender = new FakePushSender);
        $this->setVacation('2026-12-20', '2027-01-31');

        $this->goTo('2027-01-09');
        $this->assertSame(0, app(SendLessonReminder::class)->handle());

        $attention = fn () => $this->actingAs($this->admin)->get('/admin/classes/jovens')->assertOk()
            ->viewData('page')['props']['overview']['attention'];
        $this->assertSame([], $attention());

        // De volta: 4 dias antes das férias + 7 depois passam dos 10 sem leitura.
        $this->goTo('2027-02-07');
        $this->assertCount(1, $attention());
    }

    public function test_home_shows_the_vacation_until_it_ends(): void
    {
        $student = User::factory()->studentOf($this->classroom)->create();
        $this->setVacation('2026-12-20', '2027-01-31');

        $this->actingAs($student)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('classroom.vacation', ['starts_on' => '2026-12-20', 'ends_on' => '2027-01-31'])
            ->where('meeting.held_on', '2027-02-07'));

        $this->goTo('2027-02-01');
        $this->actingAs($student)->get('/')->assertInertia(fn (Assert $page) => $page->where('classroom.vacation', null));
    }

    public function test_dates_are_validated_and_only_the_church_admin_sets_them(): void
    {
        $this->setVacation('2026-12-20', null)->assertSessionHasErrors('ends_on');
        $this->setVacation('2027-01-31', '2026-12-20')->assertSessionHasErrors('ends_on');
        $this->setVacation('2026-11-01', '2026-11-30')->assertSessionHasErrors('ends_on');

        $teacher = User::factory()->teacherOf($this->classroom)->create();
        $this->actingAs($teacher)
            ->put("/admin/programas/{$this->classroom->program_id}/ferias", ['starts_on' => '2026-12-20', 'ends_on' => '2027-01-31'])
            ->assertForbidden();
        $this->assertSame(['2026-12-20'], $this->dates());
    }
}
