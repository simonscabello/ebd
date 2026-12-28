import { Head, Link } from '@inertiajs/react';
import { BookOpen } from 'lucide-react';
import { EmptyState, Page, PageHeader } from '@/components/page';
import { show } from '@/routes/lessons';
import type { StudyVolume } from '@/types/site';

/** Todos os estudos do autor, por volume. */
export default function Studies({ volumes }: { volumes: StudyVolume[] }) {
    return (
        <>
            <Head title="Estudos" />
            <Page className="pb-8">
                <PageHeader
                    title="Estudos"
                    description="Versículos muito citados, lidos no contexto em que foram escritos."
                />

                {volumes.length === 0 && (
                    <EmptyState
                        icon={<BookOpen />}
                        title="Os primeiros estudos vêm aí"
                    />
                )}

                {volumes.map((volume) => (
                    <section
                        key={volume.slug}
                        id={volume.slug}
                        className="mt-10 scroll-mt-20"
                    >
                        <h2 className="font-serif text-2xl font-semibold tracking-tight">
                            {volume.title}
                        </h2>
                        {volume.description && (
                            <p className="mt-1 text-pretty text-muted-foreground">
                                {volume.description}
                            </p>
                        )}
                        <ol className="mt-4 divide-y border-y">
                            {volume.lessons.map((lesson) => (
                                <li key={lesson.slug}>
                                    <Link
                                        href={show(lesson.slug)}
                                        className="group flex gap-4 rounded-lg py-5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        <span className="w-6 shrink-0 font-mono text-sm leading-7 text-muted-foreground">
                                            {lesson.number}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-serif text-xl leading-snug font-semibold text-balance group-hover:text-primary">
                                                {lesson.title}
                                            </span>
                                            {lesson.bible_reference && (
                                                <span className="mt-1 block text-sm font-medium text-primary">
                                                    {lesson.bible_reference}
                                                </span>
                                            )}
                                            {lesson.summary && (
                                                <span className="mt-1.5 line-clamp-2 text-sm text-muted-foreground">
                                                    {lesson.summary}
                                                </span>
                                            )}
                                        </span>
                                        {lesson.cover_url && (
                                            <img
                                                src={lesson.cover_url}
                                                alt=""
                                                width={128}
                                                height={128}
                                                loading="lazy"
                                                decoding="async"
                                                // A cena fica na metade de baixo da capa; em cima é só papel.
                                                className="aspect-3/2 w-24 shrink-0 self-start rounded-xl object-cover object-bottom ring-1 ring-border sm:w-32"
                                            />
                                        )}
                                    </Link>
                                </li>
                            ))}
                        </ol>
                    </section>
                ))}
            </Page>
        </>
    );
}
