<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\Lesson;
use App\Models\Reflection;
use App\Models\Series;
use App\Models\User;
use App\Support\OfficialLibrary;
use App\Support\PixCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Site público: os estudos do autor (biblioteca oficial) e as reflexões, sem
 * conta, e "Apoie" com o Pix.
 */
class SiteTest extends TestCase
{
    use RefreshDatabase;

    private const PIX_KEY = '3d43655c-6fd3-456d-aded-5e05d7bf15ac';

    public function test_guest_sees_the_open_studies_by_volume_and_the_reflections(): void
    {
        $official = OfficialLibrary::classroom();
        $second = Series::factory()->for($official)->create(['title' => 'Volume 2']);
        $first = Series::factory()->for($official)->create(['title' => 'Volume 1']);
        Lesson::factory()->forSeries($first)->published()->create(['number' => 2, 'title' => 'Segunda']);
        Lesson::factory()->forSeries($first)->published()->create(['number' => 1, 'title' => 'Primeira']);
        Lesson::factory()->forSeries($first)->create(['title' => 'Rascunho oficial']);
        Lesson::factory()->forSeries($first)->published()->membersOnly()->create(['title' => 'Oficial restrito']);
        Lesson::factory()->forSeries($second)->published()->create(['title' => 'Do volume 2']);
        Series::factory()->for($official)->create(['title' => 'Volume vazio']);
        Lesson::factory()->forSeries(Series::factory()->for(Classroom::factory()->create())->create())->published()->create(['title' => 'Da igreja']);
        Reflection::factory()->create(['title' => 'Publicada', 'published_at' => now()]);
        Reflection::factory()->create(['title' => 'Em rascunho', 'published_at' => null]);

        $volumes = fn (Assert $page) => $page
            ->has('volumes', 2)
            ->where('volumes.0.title', 'Volume 1')
            ->has('volumes.0.lessons', 2)
            ->where('volumes.0.lessons.0.title', 'Primeira')
            ->where('volumes.1.lessons.0.title', 'Do volume 2');

        // O app instalado (start_url do manifest) abre na mesma página, sem pedir conta.
        foreach (['/', '/?origem=app'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('<title>Didaché · Estudos bíblicos e reflexões</title>', false)
                ->assertSee('<meta property="og:url" content="'.url('/').'">', false)
                ->assertInertia(fn (Assert $page) => $volumes($page->component('site/home'))
                    ->has('reflections', 1)
                    ->where('reflections.0.title', 'Publicada'));
        }

        $this->get('/estudos')->assertOk()->assertInertia(fn (Assert $page) => $volumes($page->component('site/studies')));
    }

    public function test_without_an_active_classroom_the_home_is_the_site(): void
    {
        $classroom = Classroom::factory()->create();
        $student = User::factory()->studentOf($classroom)->create();

        $this->actingAs($student)->get('/')->assertInertia(fn (Assert $page) => $page
            ->component('home')
            ->where('auth.user.has_active_classroom', true));

        $classroom->update(['is_active' => false]);

        $this->actingAs($student->fresh())->get('/')->assertInertia(fn (Assert $page) => $page
            ->component('site/home')
            ->where('auth.user.has_active_classroom', false));
    }

    public function test_open_study_has_its_own_link_preview_and_enters_the_sitemap(): void
    {
        $open = Lesson::factory()->for(OfficialLibrary::classroom())->published()->create(['title' => 'Aberto', 'summary' => 'Resumo do estudo.']);
        $church = Lesson::factory()->for(Classroom::factory()->create())->published()->create();

        $this->get('/licoes/'.$open->slug)
            ->assertSee('<meta property="og:title" content="Aberto · Didaché">', false)
            ->assertSee('<meta property="og:description" content="Resumo do estudo.">', false)
            ->assertInertia(fn (Assert $page) => $page->where('isOpenStudy', true));
        $this->get('/licoes/'.$church->slug)->assertInertia(fn (Assert $page) => $page->where('isOpenStudy', false));

        $this->get('/sitemap.xml')
            ->assertSee(route('studies'))
            ->assertSee(route('lessons.show', $open->slug))
            ->assertDontSee(route('lessons.show', $church->slug));
    }

    public function test_open_study_points_to_the_next_one_across_volumes(): void
    {
        $official = OfficialLibrary::classroom();
        $second = Series::factory()->for($official)->create(['title' => 'Volume 2']);
        $first = Series::factory()->for($official)->create(['title' => 'Volume 1']);
        $last = Lesson::factory()->forSeries($second)->published()->create(['number' => 1]);
        $b = Lesson::factory()->forSeries($first)->published()->create(['number' => 3]);
        $a = Lesson::factory()->forSeries($first)->published()->create(['number' => 1]);
        Lesson::factory()->forSeries($first)->create(['number' => 2, 'title' => 'Rascunho']);
        $church = Lesson::factory()->forSeries(Series::factory()->for(Classroom::factory()->create())->create())->published()->create();
        $last->forceFill(['cover_path' => 'capa.png', 'cover_cutout' => true])->save();

        foreach ([[$a, $b->slug], [$b, $last->slug], [$last, null], [$church, null]] as [$lesson, $next]) {
            $this->get('/licoes/'.$lesson->slug)->assertInertia(fn (Assert $page) => $next === null
                ? $page->where('nextStudy', null)
                : $page->where('nextStudy.slug', $next));
        }

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('volumes.0.cover_cutout_url', null)
            ->where('volumes.1.cover_cutout_url', $last->coverCutoutUrl()));
    }

    public function test_home_shows_the_key_verse_of_the_first_study_inside_its_passage(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('example', null));

        $lesson = Lesson::factory()->forSeries(Series::factory()->for(OfficialLibrary::classroom())->create())->published()
            ->create(['bible_reference' => 'Ap 3.14-22', 'key_verse' => 'Ap 3.20']);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('example.slug', $lesson->slug)
            ->where('example.key_verse', 'Ap 3.20')
            ->where('example.line.before', 6));
        $this->get('/licoes/'.$lesson->slug)->assertInertia(fn (Assert $page) => $page->where('lesson.context_line.total', 9));
    }

    public function test_logged_in_user_still_gets_the_app(): void
    {
        $classroom = Classroom::factory()->create();
        $student = User::factory()->studentOf($classroom)->create();

        $this->actingAs($student)->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('home')->where('isMember', true));
    }

    public function test_support_page_shows_the_key_and_a_valid_static_br_code(): void
    {
        $response = $this->get('/apoie')
            ->assertOk()
            ->assertSee('<title>Apoie a Didaché</title>', false)
            ->assertSee('<meta property="og:title" content="Apoie a Didaché">', false);

        $props = $response->viewData('page')['props'];
        $this->assertSame('site/support', $response->viewData('page')['component']);
        $this->assertSame(self::PIX_KEY, $props['pixKey']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $props['pixQr']);
        $this->assertStringContainsString('<svg', base64_decode(substr($props['pixQr'], strlen('data:image/svg+xml;base64,'))));

        $payload = $props['pixPayload'];
        $fields = $this->parseTlv($payload);

        $this->assertSame('01', $fields['00']);
        $this->assertSame('11', $fields['01']); // estático
        $this->assertSame(['00' => 'br.gov.bcb.pix', '01' => self::PIX_KEY], $this->parseTlv($fields['26']));
        $this->assertSame('0000', $fields['52']);
        $this->assertSame('986', $fields['53']);
        $this->assertArrayNotHasKey('54', $fields); // sem valor fixo
        $this->assertSame('BR', $fields['58']);
        $this->assertSame('Didache', $fields['59']);
        $this->assertSame('SAO PAULO', $fields['60']);
        $this->assertSame(['05' => '***'], $this->parseTlv($fields['62']));

        // CRC16-CCITT-FALSE sobre tudo até "6304", calculado aqui de forma independente.
        $this->assertSame(substr($payload, -8, 4), '6304');
        $this->assertSame($this->crc(substr($payload, 0, -4)), substr($payload, -4));
        $this->assertSame(
            '00020101021126580014br.gov.bcb.pix0136'.self::PIX_KEY.'5204000053039865802BR5907Didache6009SAO PAULO62070503***63045C82',
            $payload,
        );
    }

    public function test_pix_crc_matches_the_standard_check_value(): void
    {
        $this->assertSame('29B1', PixCode::crc16('123456789'));
    }

    public function test_pix_name_and_city_are_cleaned_and_cut(): void
    {
        $fields = $this->parseTlv(PixCode::payload('chave', 'Didaché — Ensino bíblico em comunidade', 'São José dos Campos'));

        $this->assertSame('Didache  Ensino biblico e', $fields['59']);
        $this->assertSame('Sao Jose dos Ca', $fields['60']);
    }

    public function test_logged_in_user_can_open_the_support_page(): void
    {
        $this->actingAs(User::factory()->create())->get('/apoie')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('site/support'));
    }

    public function test_the_library_is_for_who_has_an_account(): void
    {
        Lesson::factory()->for(OfficialLibrary::classroom())->published()->create(['title' => 'Exemplo oficial']);
        $classroom = Classroom::factory()->create();
        Lesson::factory()->for($classroom)->published()->create(['title' => 'Da igreja']);

        $this->get('/biblioteca')->assertRedirect(route('studies'));

        $this->actingAs(User::factory()->studentOf($classroom)->create())->get('/biblioteca')
            ->assertInertia(fn (Assert $page) => $page
                ->has('results.data', 1)
                ->where('results.data.0.title', 'Da igreja'));
    }

    public function test_public_lesson_link_still_opens_for_guests(): void
    {
        $lesson = Lesson::factory()->for(Classroom::factory()->create())->published()->create(['title' => 'Link do WhatsApp']);

        $this->get('/licoes/'.$lesson->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('lessons/show')
                ->where('lesson.title', 'Link do WhatsApp'));
    }

    /**
     * @return array<string, string>
     */
    private function parseTlv(string $data): array
    {
        $fields = [];

        for ($i = 0; $i < strlen($data);) {
            $id = substr($data, $i, 2);
            $length = (int) substr($data, $i + 2, 2);
            $fields[$id] = substr($data, $i + 4, $length);
            $i += 4 + $length;
        }

        return $fields;
    }

    private function crc(string $data): string
    {
        $crc = 0xFFFF;

        for ($i = 0; $i < strlen($data); $i++) {
            $crc ^= ord($data[$i]) << 8;

            for ($bit = 0; $bit < 8; $bit++) {
                $crc = $crc & 0x8000 ? ($crc << 1) ^ 0x1021 : $crc << 1;
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
