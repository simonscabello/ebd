<?php

namespace App\Models;

use App\Support\ChurchCalendar;
use Database\Factories\ProgramFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Programa de ensino de uma igreja (Escola Bíblica Dominical, discipulado,
 * pequenos grupos): agrupa turmas e pode ter coordenadores.
 *
 * @property int $id
 * @property int $church_id
 * @property string $name
 * @property string $short_name
 * @property string $slug
 * @property int $position
 * @property Carbon|null $vacation_starts_on primeiro dia sem aula
 * @property Carbon|null $vacation_ends_on último dia sem aula
 */
#[Fillable(['name', 'short_name', 'slug', 'position', 'vacation_starts_on', 'vacation_ends_on'])]
class Program extends Model
{
    /** @use HasFactory<ProgramFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'vacation_starts_on' => 'date',
            'vacation_ends_on' => 'date',
        ];
    }

    public function isOnVacation(\DateTimeInterface $date): bool
    {
        $day = $date->format('Y-m-d');

        return $this->vacation_starts_on !== null && $this->vacation_ends_on !== null
            && $day >= $this->vacation_starts_on->toDateString()
            && $day <= $this->vacation_ends_on->toDateString();
    }

    /**
     * Férias marcadas que ainda não terminaram (Y-m-d).
     *
     * @return array{starts_on: string, ends_on: string}|null
     */
    public function currentVacation(): ?array
    {
        if ($this->vacation_starts_on === null || $this->vacation_ends_on === null
            || $this->vacation_ends_on->toDateString() < ChurchCalendar::todayString()) {
            return null;
        }

        return [
            'starts_on' => $this->vacation_starts_on->toDateString(),
            'ends_on' => $this->vacation_ends_on->toDateString(),
        ];
    }

    /**
     * Dias de férias depois de $after até $until: não contam como dias sem leitura.
     *
     * shortcut: só o último período fica guardado; marcar o seguinte logo na volta
     * reconta os dias do anterior. Se incomodar, virar tabela de férias.
     */
    public function vacationDaysBetween(string $after, string $until): int
    {
        if ($this->vacation_starts_on === null || $this->vacation_ends_on === null) {
            return 0;
        }

        $beforeFirst = max($after, $this->vacation_starts_on->copy()->subDay()->toDateString());
        $last = min($until, $this->vacation_ends_on->toDateString());

        return max(0, ChurchCalendar::daysBetween($beforeFirst, $last));
    }

    /**
     * @return BelongsTo<Church, $this>
     */
    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /**
     * @return HasMany<Classroom, $this>
     */
    public function classrooms(): HasMany
    {
        return $this->hasMany(Classroom::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function coordinators(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }
}
