import { TreePalm } from 'lucide-react';
import { dayMonth, daysBetween, longDate } from '@/lib/dates';
import type { Classroom } from '@/types';

/**
 * Aviso de férias, com o dia da volta: desde uma semana antes de começarem
 * até o último dia.
 */
export function VacationNotice({
    classroom,
    nextOn,
    today,
}: {
    classroom: Pick<Classroom, 'vacation' | 'program_short_name'> | null;
    nextOn: string | null;
    today: string;
}) {
    const vacation = classroom?.vacation;

    if (!vacation || daysBetween(today, vacation.starts_on) > 7) {
        return null;
    }

    const program = classroom.program_short_name ?? 'EBD';

    return (
        <p className="mb-6 flex items-center gap-3 rounded-2xl bg-accent/60 px-4 py-3 text-sm">
            <TreePalm aria-hidden className="size-5 shrink-0 text-primary" />
            <span>
                <strong className="font-semibold">
                    {vacation.starts_on > today
                        ? `${program} de férias: ${dayMonth(vacation.starts_on)} a ${dayMonth(vacation.ends_on)}`
                        : `${program} de férias até ${longDate(vacation.ends_on)}.`}
                </strong>{' '}
                {nextOn && nextOn > vacation.ends_on && (
                    <>A próxima aula é {longDate(nextOn)}.</>
                )}
            </span>
        </p>
    );
}
