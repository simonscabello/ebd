<?php

namespace App\Models;

use App\Support\Push\PushMessage;
use Carbon\CarbonInterface;
use Database\Factories\ReflectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Reflexão pública do dono do site. Não pertence a nenhuma igreja.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $title
 * @property string $slug
 * @property string|null $bible_reference
 * @property string|null $summary
 * @property string $body
 * @property string|null $cover_path
 * @property bool $comments_open
 * @property CarbonInterface|null $published_at
 * @property CarbonInterface|null $updated_at
 * @property-read User|null $author
 */
#[Fillable(['title', 'bible_reference', 'summary', 'body', 'comments_open'])]
class Reflection extends Model
{
    /** @use HasFactory<ReflectionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'comments_open' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<ReflectionLike, $this>
     */
    public function likes(): HasMany
    {
        return $this->hasMany(ReflectionLike::class);
    }

    /**
     * @return HasMany<ReflectionComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(ReflectionComment::class);
    }

    /** ?v= muda a cada troca, para o navegador não reaproveitar a antiga. */
    public function coverUrl(): ?string
    {
        return $this->cover_path === null
            ? null
            : route('reflections.cover', ['reflection' => $this->slug, 'v' => substr(md5($this->cover_path), 0, 8)]);
    }

    /** Resumo escrito, ou o começo do texto sem as citações: a lista e a prévia do link. */
    public function excerpt(): string
    {
        if (filled($this->summary)) {
            return $this->summary;
        }

        $html = Str::markdown($this->body, ['html_input' => 'strip']);
        $plain = fn (string $html): string => trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5));

        // A citação de abertura fica solta fora da página.
        return (string) PushMessage::excerpt($plain((string) preg_replace('~<blockquote>.*?</blockquote>~s', '', $html)) ?: $plain($html));
    }
}
