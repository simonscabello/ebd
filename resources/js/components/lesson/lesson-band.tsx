import type { ReactNode } from 'react';
import { LessonCover } from '@/components/lesson/lesson-cover';
import { cn } from '@/lib/utils';
import type { Lesson } from '@/types';

/**
 * Topo da lição, na linguagem do destaque do Início: cartão claro com a cena
 * esmaecendo ao lado do título (embaixo dele no celular). Capa sem recorte se
 * funde ao cartão pelo "multiply"; no escuro, onde isso não funciona, ela
 * aparece emoldurada.
 */
export function LessonBand({
    lesson,
    children,
}: {
    lesson: Pick<Lesson, 'cover_url' | 'cover_large_url' | 'cover_cutout_url'>;
    children: ReactNode;
}) {
    const cover = lesson.cover_large_url ?? lesson.cover_url ?? null;
    const cutout = cover && (lesson.cover_cutout_url ?? null);

    return (
        <header className="relative overflow-hidden rounded-3xl bg-accent p-5 sm:p-8 lg:px-10 lg:py-12">
            <div
                className={cn(
                    'relative z-10 min-w-0',
                    cover && 'sm:max-w-[50%] lg:max-w-[54%]',
                    cover && !cutout && 'dark:sm:max-w-none',
                )}
            >
                {lesson.cover_url && !cutout && (
                    <LessonCover
                        src={lesson.cover_url}
                        className="float-right mb-3 ml-4 hidden w-24 sm:w-40 dark:block"
                    />
                )}
                {children}
            </div>
            {cover && (
                <img
                    src={cutout || cover}
                    alt=""
                    className={cn(
                        'pointer-events-none relative -mx-5 -mb-5 w-[calc(100%+2.5rem)] max-w-none object-bottom sm:absolute sm:right-0 sm:bottom-0 sm:m-0 sm:h-full sm:[mask-image:linear-gradient(to_right,transparent,black_40%)]',
                        cutout
                            ? 'mt-4 max-h-56 object-contain sm:max-h-none sm:w-auto sm:max-w-[50%] lg:max-w-[55%] dark:brightness-[.85]'
                            : '-mt-4 aspect-[10/7] [mask-image:linear-gradient(to_bottom,transparent,black_22%)] object-cover mix-blend-multiply sm:aspect-auto sm:w-[55%] dark:hidden',
                    )}
                />
            )}
        </header>
    );
}
