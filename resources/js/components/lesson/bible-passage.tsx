import { BookOpen } from 'lucide-react';
import type { ReactNode } from 'react';
import { PassageText } from '@/components/lesson/passage-text';
import { cn } from '@/lib/utils';
import type { BiblePassage as Passage } from '@/types';

export function BiblePassage({
    reference,
    passage,
    size = 'default',
    children,
}: {
    reference: string;
    passage?: Passage | null;
    size?: 'default' | 'large';
    /** Entre a referência e o texto. */
    children?: ReactNode;
}) {
    return (
        <div>
            <p className="flex items-center gap-2 text-sm font-medium text-primary">
                <BookOpen className="size-4" /> Texto base
            </p>
            <p
                className={cn(
                    'mt-1 font-serif font-medium tracking-tight',
                    size === 'large' ? 'text-3xl md:text-4xl' : 'text-3xl',
                )}
            >
                {reference}
            </p>
            {children}
            <PassageText passage={passage} size={size} />
        </div>
    );
}
