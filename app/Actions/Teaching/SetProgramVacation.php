<?php

namespace App\Actions\Teaching;

use App\Actions\Meetings\SyncUpcomingMeeting;
use App\Models\Program;
use App\Support\ChurchCalendar;
use Illuminate\Support\Facades\DB;

/**
 * Férias do programa: nenhuma classe dele tem aula no período, e a lição atual
 * de cada uma vai para o primeiro dia de encontro da volta. Mudar ou tirar as
 * férias traz esse encontro de volta para o primeiro dia livre.
 */
class SetProgramVacation
{
    public function __construct(private readonly SyncUpcomingMeeting $syncMeeting) {}

    public function handle(Program $program, ?string $startsOn, ?string $endsOn): void
    {
        ChurchCalendar::using($program->church, fn () => DB::transaction(function () use ($program, $startsOn, $endsOn) {
            // Relido com trava: outra aba pode ter mudado as férias agora.
            $program = Program::query()->lockForUpdate()->findOrFail($program->id);
            $previousEnd = $program->currentVacation()['ends_on'] ?? null;

            $program->update(['vacation_starts_on' => $startsOn, 'vacation_ends_on' => $endsOn]);

            foreach ($program->classrooms()->orderBy('id')->get() as $classroom) {
                $this->syncMeeting->handle($classroom, $previousEnd);
            }
        }));
    }
}
