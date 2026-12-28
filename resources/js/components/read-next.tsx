import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { typeset } from '@/lib/utils';

/** O que ler depois, no fim da lição ("Próxima lição") e da reflexão ("Leia também"). */
export function ReadNext({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <nav aria-label={title} className="mt-12 border-t pt-8 print:hidden">
            <p className="mb-4 text-sm font-medium text-primary">{title}</p>
            <div className="space-y-3">{children}</div>
        </nav>
    );
}

export function ReadNextCard({
    href,
    title,
    detail,
    cover,
}: {
    href: string;
    title: string;
    detail: string | null;
    cover: string | null;
}) {
    return (
        <Link
            href={href}
            className="group flex items-center gap-4 rounded-2xl border bg-card p-3 pr-4 transition-colors hover:bg-muted/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            {cover && (
                <img
                    src={cover}
                    alt=""
                    width={128}
                    height={85}
                    loading="lazy"
                    decoding="async"
                    // Na capa quadrada da lição a cena fica na metade de baixo.
                    className="aspect-3/2 w-28 shrink-0 rounded-xl object-cover object-bottom sm:w-32"
                />
            )}
            <span className="min-w-0 flex-1 py-1">
                <span className="block font-serif text-lg leading-snug font-semibold text-balance">
                    {typeset(title)}
                </span>
                {detail && (
                    <span className="mt-1 block text-sm text-muted-foreground">
                        {detail}
                    </span>
                )}
            </span>
            <ArrowRight
                className="size-5 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                aria-hidden
            />
        </Link>
    );
}
