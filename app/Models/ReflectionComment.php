<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Comentário de visitante. Só aparece no site depois de aprovado.
 *
 * @property int $id
 * @property int $reflection_id
 * @property string $name
 * @property string $body
 * @property CarbonInterface|null $approved_at
 * @property CarbonInterface $created_at
 * @property-read Reflection $reflection
 */
#[Fillable(['name', 'body'])]
class ReflectionComment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Reflection, $this>
     */
    public function reflection(): BelongsTo
    {
        return $this->belongsTo(Reflection::class);
    }
}
