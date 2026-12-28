<?php

namespace Tests\Unit;

use App\Support\Markdown;
use Tests\TestCase;

class MarkdownTest extends TestCase
{
    public function test_straight_quotes_come_out_curly_without_breaking_references(): void
    {
        $this->assertSame(
            '<p>Ele disse: “Eu sou a porta” <span class="bible-ref-group">(<button type="button" class="bible-ref" data-bible="João 10.7" aria-haspopup="dialog">Jo 10.7</button>,</span> NAA).</p>',
            Markdown::toHtml('Ele disse: "Eu sou a porta" (Jo 10.7, NAA).'),
        );
    }
}
