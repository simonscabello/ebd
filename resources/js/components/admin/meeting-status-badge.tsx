import { cn } from '@/lib/utils';
import type { MeetingStatus } from '@/types';

const styles: Record<MeetingStatus, string> = {
    planned: 'bg-accent text-accent-foreground',
    held: 'bg-muted text-muted-foreground',
    cancelled: 'bg-danger-soft text-destructive-foreground',
};

/**
 * Situação do domingo: Planejado, Realizado ou Sem EBD.
 */
export function MeetingStatusBadge({
    status,
    label,
    className,
}: {
    status: MeetingStatus;
    label: string;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-medium',
                styles[status],
                className,
            )}
        >
            {label}
        </span>
    );
}
