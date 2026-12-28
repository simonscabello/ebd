import { cn } from '@/lib/utils';
import type { LessonStatus } from '@/types';

const styles: Record<LessonStatus, string> = {
    draft: 'bg-warning-soft text-warning-foreground',
    published: 'bg-success-soft text-success-foreground',
};

export function StatusBadge({
    status,
    label,
    className,
}: {
    status: LessonStatus;
    label: string;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium',
                styles[status],
                className,
            )}
        >
            {label}
        </span>
    );
}
