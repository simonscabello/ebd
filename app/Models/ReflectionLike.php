<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Curtida de um navegador (`visitor` vem de um cookie), sem conta.
 *
 * @property int $id
 * @property int $reflection_id
 * @property string $visitor
 */
#[Fillable(['visitor'])]
class ReflectionLike extends Model
{
    public const UPDATED_AT = null;
}
