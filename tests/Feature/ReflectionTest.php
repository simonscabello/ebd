<?php

namespace Tests\Feature;

use App\Enums\BibleBook;
use App\Mcp\Servers\EbdServer;
use App\Mcp\Tools\ListReflections;
use App\Mcp\Tools\SaveReflectionTool;
use App\Models\Church;
use App\Models\PushSubscription;
use App\Models\Reflection;
use App\Models\User;
use App\Support\Push\PushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeBible;
use Tests\Support\FakePushSender;
use Tests\TestCase;

class ReflectionTest extends TestCase
{
    use RefreshDatabase;

    private const DATA = [
        'title' => 'Não toque no ungido do Senhor?',
        'bible_reference' => 'Jeremias 23.1-4',
        'body' => "**O rebanho** pertence ao Senhor.\n\nVeja 1 Samuel 24.9-15. <script>alert(1)</script>",
        'comments_open' => true,
        'published' => true,
    ];

    public function test_only_the_owner_manages_reflections(): void
    {
        $reflection = Reflection::factory()->create();
        $churchAdmin = User::factory()->create();
        Church::factory()->create()->admins()->attach($churchAdmin);

        $this->get('/dono/reflexoes')->assertRedirect(route('login'));
        $this->actingAs($churchAdmin)->get('/dono/reflexoes')->assertForbidden();
        $this->actingAs($churchAdmin)->post('/dono/reflexoes', self::DATA)->assertForbidden();
        $this->actingAs($churchAdmin)->delete("/dono/reflexoes/{$reflection->id}")->assertForbidden();
    }

    public function test_the_owner_publishes_and_visitors_read_without_an_account(): void
    {
        $this->actingAs(User::factory()->admin()->create(['name' => 'Autor']))
            ->post('/dono/reflexoes', self::DATA)
            ->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/reflexoes')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('site/reflections')
            ->where('reflections.0.slug', 'nao-toque-no-ungido-do-senhor'));

        $this->get('/reflexoes/nao-toque-no-ungido-do-senhor')
            ->assertOk()
            ->assertSee('<meta property="og:title" content="Não toque no ungido do Senhor?">', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('site/reflection')
                ->where('reflection.author', 'Autor')
                ->where('canManage', false)
                ->where('reflection.html', fn (string $html) => str_contains($html, '<strong>O rebanho</strong>')
                    && str_contains($html, 'data-bible="1Samuel 24.9-15"')
                    && ! str_contains($html, '<script>')));
    }

    public function test_drafts_are_hidden_and_the_link_is_kept_after_publishing(): void
    {
        $owner = User::factory()->admin()->create();
        $draft = Reflection::factory()->draft()->create(['title' => 'Um', 'slug' => 'um']);
        Reflection::factory()->create(['slug' => 'dois']);

        $this->get('/reflexoes/um')->assertNotFound();
        $this->post('/reflexoes/um/curtida')->assertNotFound();
        $this->post('/reflexoes/um/comentarios', ['name' => 'Ana', 'body' => 'Oi'])->assertNotFound();
        $this->get('/reflexoes')->assertInertia(fn (Assert $page) => $page->has('reflections', 1));

        $this->actingAs($owner)->get('/reflexoes/um')->assertOk();

        // Título repetido ganha número; depois de publicada, o endereço fica.
        $this->put("/dono/reflexoes/{$draft->id}", [...self::DATA, 'title' => 'Dois'])->assertSessionHasNoErrors();
        $this->assertSame('dois-2', $draft->refresh()->slug);
        $publishedAt = $draft->published_at;

        $this->travel(1)->days();
        $this->put("/dono/reflexoes/{$draft->id}", [...self::DATA, 'title' => 'Outro título']);
        $this->assertSame('dois-2', $draft->refresh()->slug);
        $this->assertEquals($publishedAt, $draft->published_at);
    }

    public function test_a_reflection_suggests_the_two_newest_others(): void
    {
        foreach (['a' => 4, 'b' => 3, 'c' => 2, 'd' => 1] as $slug => $days) {
            Reflection::factory()->create(['slug' => $slug, 'published_at' => now()->subDays($days)]);
        }
        Reflection::factory()->create(['slug' => 'rascunho', 'published_at' => null]);

        foreach (['d' => ['c', 'b'], 'a' => ['d', 'c']] as $slug => $others) {
            $this->get("/reflexoes/$slug")->assertInertia(fn (Assert $page) => $page
                ->has('others', 2)
                ->where('others.0.slug', $others[0])
                ->where('others.1.slug', $others[1]));
        }
    }

    public function test_a_browser_likes_once_and_can_undo(): void
    {
        $reflection = Reflection::factory()->create();
        $url = "/reflexoes/{$reflection->slug}";

        $this->post("{$url}/curtida")->assertRedirect()->assertCookie('reflexoes_visitante');
        $this->assertSame(1, $reflection->likes()->count());

        $visitor = (string) Str::uuid();
        $this->withCookie('reflexoes_visitante', $visitor)->post("{$url}/curtida");
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('likes', 2)->where('liked', true));

        $this->post("{$url}/curtida");
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('likes', 1)->where('liked', false));
    }

    public function test_a_comment_waits_for_approval_and_notifies_only_the_owner(): void
    {
        $this->app->instance(PushSender::class, $push = new FakePushSender);
        $owner = User::factory()->admin()->create();
        PushSubscription::factory()->for($owner)->create();
        PushSubscription::factory()->for(User::factory())->create();
        $reflection = Reflection::factory()->create();
        $url = "/reflexoes/{$reflection->slug}";

        $this->post("{$url}/comentarios", ['name' => '', 'body' => ''])->assertSessionHasErrors(['name', 'body']);
        $this->post("{$url}/comentarios", ['name' => 'Ana', 'body' => 'Muito bom', 'approved_at' => now()])->assertSessionHasNoErrors();

        $this->assertCount(1, $push->sent);
        $this->assertSame($owner->id, $push->sent[0]['user_id']);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->has('comments', 0));

        $comment = $reflection->comments()->sole();
        $this->post("/dono/comentarios/{$comment->id}/aprovar")->assertRedirect(route('login'));

        $this->actingAs($owner)->get('/dono/reflexoes')->assertInertia(fn (Assert $page) => $page->where('pending.0.name', 'Ana'));
        $this->post("/dono/comentarios/{$comment->id}/aprovar");
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('comments.0.body', 'Muito bom'));

        $this->delete("/dono/comentarios/{$comment->id}");
        $this->assertSame(0, $reflection->comments()->count());
    }

    public function test_the_owner_writes_and_publishes_through_the_mcp(): void
    {
        $owner = User::factory()->admin()->create();
        $churchAdmin = User::factory()->create();
        Church::factory()->create()->admins()->attach($churchAdmin);

        EbdServer::actingAs($churchAdmin)->tools()->assertNotRegistered([ListReflections::class, SaveReflectionTool::class]);

        $mcp = EbdServer::actingAs($owner);
        $mcp->tool(SaveReflectionTool::class, ['title' => 'Um', 'body' => 'Texto'])
            ->assertOk()->assertSee(['"published":false', 'capa-envio']);

        $reflection = Reflection::query()->sole();
        $this->assertSame($owner->id, $reflection->user_id);

        // Só o que foi mandado muda.
        $mcp->tool(SaveReflectionTool::class, ['reflection_id' => $reflection->id, 'published' => true])->assertOk();
        $this->assertNotNull($reflection->refresh()->published_at);
        $this->assertSame('Texto', $reflection->body);

        $mcp->tool(ListReflections::class, ['reflection_id' => $reflection->id])->assertOk()->assertSee('"body":"Texto"');
        $mcp->tool(SaveReflectionTool::class, ['reflection_id' => 999])->assertHasErrors();
    }

    public function test_the_cover_is_sent_by_a_signed_link_and_used_in_the_link_preview(): void
    {
        Storage::fake('local');
        config(['ebd.materials.disk' => 'local']);
        $reflection = Reflection::factory()->create();
        $send = fn (string $url, int $size = 1400) => $this->postJson($url, ['cover' => UploadedFile::fake()->image('capa.png', $size, $size)]);
        $signed = URL::temporarySignedRoute('reflections.cover.upload', now()->addMinutes(30), ['reflection' => $reflection->id]);

        $send("/reflexoes/{$reflection->id}/capa-envio")->assertForbidden();
        $send($signed, 300)->assertJsonValidationErrors('cover');
        $send($signed)->assertOk();

        $first = $reflection->refresh()->cover_path;
        $this->assertSame([1200, 630], array_slice((array) getimagesizefromstring((string) Storage::disk('local')->get($first)), 0, 2));
        $this->get((string) $reflection->coverUrl())->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("/reflexoes/{$reflection->slug}")
            ->assertSee('<meta property="og:image" content="'.$reflection->coverUrl().'">', false)
            ->assertSee('<meta property="og:image:height" content="630">', false);

        $send($signed)->assertOk();
        Storage::disk('local')->assertMissing($first);

        $this->travel(31)->minutes();
        $send($signed)->assertForbidden();

        $reflection->refresh()->forceFill(['published_at' => null])->save();
        $this->get((string) $reflection->coverUrl())->assertNotFound();

        $this->actingAs(User::factory()->admin()->create())->delete("/dono/reflexoes/{$reflection->id}");
        Storage::disk('local')->assertMissing($reflection->cover_path);
    }

    public function test_link_preview_and_search_engines_get_the_summary_and_the_article(): void
    {
        $reflection = Reflection::factory()->create([
            'title' => 'Fim </script> de "tudo"',
            'body' => "> Citação de abertura\n>\n> Jeremias 23.1\n\nComeço do **texto**.",
        ]);
        $draft = Reflection::factory()->draft()->create();
        $url = "/reflexoes/{$reflection->slug}";

        // Sem resumo, a descrição pula a citação de abertura.
        $html = (string) $this->get($url)
            ->assertSee('<meta property="og:description" content="Começo do texto.">', false)
            ->assertSee('<meta property="og:type" content="article">', false)
            ->getContent();

        $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $match));
        $this->assertSame('Fim </script> de "tudo"', json_decode($match[1], true)['headline']);

        $reflection->update(['summary' => 'O resumo escrito.']);
        $this->get($url)->assertSee('<meta property="og:description" content="O resumo escrito.">', false);

        $this->assertSame('Só citação', Reflection::factory()->make(['body' => '> Só citação'])->excerpt());

        $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(url($url), false)
            ->assertDontSee($draft->slug);
    }

    public function test_closed_comments_are_refused(): void
    {
        $reflection = Reflection::factory()->create(['comments_open' => false]);

        $this->post("/reflexoes/{$reflection->slug}/comentarios", ['name' => 'Ana', 'body' => 'Oi'])->assertForbidden();
    }

    public function test_the_bible_text_follows_the_license_and_the_references_of_the_reflection(): void
    {
        FakeBible::seed([BibleBook::Jeremiah->value => [23 => 40]]);
        $church = Church::primaryOrCreate();
        $church->update(['shows_bible_text' => true]);
        $reflection = Reflection::factory()->create(['bible_reference' => 'Jeremias 23.1-4']);
        $ask = fn (string $ref) => $this->getJson('/biblia?'.http_build_query(['ref' => $ref, 'reflexao' => $reflection->slug]));

        $ask('Jeremias 23.1-4')->assertJsonCount(4, 'passages.0.passage.verses');
        $ask('Jeremias 23.1-40')->assertJsonPath('passages.0.passage', null);

        $church->update(['shows_bible_text' => false]);
        $ask('Jeremias 23.1-4')->assertJsonPath('passages.0.passage', null);

        $church->update(['shows_bible_text' => true]);
        $reflection->forceFill(['published_at' => null])->save();
        $ask('Jeremias 23.1-4')->assertJsonPath('passages.0.passage', null);
    }
}
