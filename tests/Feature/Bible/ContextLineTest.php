<?php

namespace Tests\Feature\Bible;

use App\Enums\BibleBook;
use App\Models\BibleVerse;
use App\Support\Bible\ContextLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContextLineTest extends TestCase
{
    use RefreshDatabase;

    public function test_places_the_key_verse_inside_the_passage(): void
    {
        $this->assertSame(
            ['verse' => '3.20', 'from' => '3.14', 'to' => '3.22', 'before' => 6, 'total' => 9],
            ContextLine::make('Ap 3.14-22', 'Ap 3.20'),
        );
        // Dois trechos: vale o que contém o versículo.
        $this->assertSame(1, ContextLine::make('At 5.1-11; Tg 1.13-15', 'Tg 1.14')['before'] ?? null);
    }

    public function test_crossing_chapters_needs_the_size_of_the_chapter(): void
    {
        $this->assertNull(ContextLine::make('Jo 9.35-10.21', 'Jo 10.10'));

        foreach ([[BibleBook::fromName('Jo'), 9, 41], [BibleBook::fromName('Sl'), 23, 6]] as [$book, $chapter, $verse]) {
            BibleVerse::query()->insert(['book' => $book?->value, 'chapter' => $chapter, 'verse' => $verse, 'text' => 'Texto.']);
        }

        $this->assertSame(
            ['verse' => '10.10', 'from' => '9.35', 'to' => '10.21', 'before' => 16, 'total' => 28],
            ContextLine::make('Jo 9.35-10.21', 'Jo 10.10'),
        );
        $this->assertSame(
            ['verse' => '23.1', 'from' => '23.1', 'to' => '23.6', 'before' => 0, 'total' => 6],
            ContextLine::make('Sl 23', 'Sl 23.1'),
        );
    }

    public function test_is_absent_when_the_verse_cannot_be_placed(): void
    {
        $this->assertNull(ContextLine::make('Ap 3.14-22', 'Ap 3.1'));
        $this->assertNull(ContextLine::make('Ap 3.14-22', 'Jo 3.16'));
        $this->assertNull(ContextLine::make('Ap 3.20', 'Ap 3.20'));
        $this->assertNull(ContextLine::make('Sl 119.1-176', 'Sl 119.105'));
        $this->assertNull(ContextLine::make('Ap 3.14-22', 'texto livre'));
        $this->assertNull(ContextLine::make(null, null));
    }
}
