import { Head, Link } from '@inertiajs/react';
import { PenLine } from 'lucide-react';
import { EmptyState, Page, PageHeader } from '@/components/page';
import { cn, typeset } from '@/lib/utils';
import { show } from '@/routes/reflections';
import type { ReflectionCard } from '@/types/site';

/** Lista pública das reflexões, da mais nova para a mais antiga. */
export default function Reflections({
    reflections,
}: {
    reflections: ReflectionCard[];
}) {
    return (
        <>
            <Head title="Reflexões" />
            <Page className="pb-16 md:max-w-5xl">
                <PageHeader
                    title="Reflexões"
                    description="Textos curtos sobre a Bíblia e a vida cristã."
                />

                {reflections.length === 0 ? (
                    <EmptyState
                        icon={<PenLine />}
                        title="A primeira reflexão vem aí"
                    />
                ) : (
                    <ul className="divide-y border-y">
                        {reflections.map((item) => (
                            <li key={item.slug}>
                                <Link
                                    href={show(item.slug)}
                                    className={cn(
                                        'group block rounded-lg py-6 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none md:py-8',
                                        item.cover_url &&
                                            'md:grid md:grid-cols-[22rem_minmax(0,1fr)] md:items-center md:gap-8',
                                    )}
                                >
                                    {item.cover_url && (
                                        <img
                                            src={item.cover_url}
                                            alt=""
                                            width={1200}
                                            height={630}
                                            loading="lazy"
                                            className="mb-4 h-auto w-full rounded-2xl ring-1 ring-border md:mb-0"
                                        />
                                    )}
                                    <div className="max-w-2xl">
                                        <p className="text-sm text-muted-foreground">
                                            {item.published_on}
                                            {item.bible_reference &&
                                                ` · ${item.bible_reference}`}
                                        </p>
                                        <h2 className="mt-1 font-serif text-2xl font-medium tracking-tight text-balance group-hover:text-primary">
                                            {typeset(item.title)}
                                        </h2>
                                        <p className="mt-2 text-pretty text-muted-foreground">
                                            {typeset(item.excerpt)}
                                        </p>
                                    </div>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </Page>
        </>
    );
}
