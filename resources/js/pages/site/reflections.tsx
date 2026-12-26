import { Head, Link } from '@inertiajs/react';
import { PenLine } from 'lucide-react';
import { EmptyState, Page, PageHeader } from '@/components/page';
import { show } from '@/routes/reflections';

type Item = {
    slug: string;
    title: string;
    bible_reference: string | null;
    excerpt: string;
    cover_url: string | null;
    published_on: string;
};

/** Lista pública das reflexões, da mais nova para a mais antiga. */
export default function Reflections({ reflections }: { reflections: Item[] }) {
    return (
        <>
            <Head title="Reflexões" />
            <Page className="pb-16">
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
                                    className="group block rounded-lg py-6 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    {item.cover_url && (
                                        <img
                                            src={item.cover_url}
                                            alt=""
                                            width={1200}
                                            height={630}
                                            loading="lazy"
                                            className="mb-4 h-auto w-full rounded-2xl ring-1 ring-border"
                                        />
                                    )}
                                    <p className="text-sm text-muted-foreground">
                                        {item.published_on}
                                        {item.bible_reference &&
                                            ` · ${item.bible_reference}`}
                                    </p>
                                    <h2 className="mt-1 font-serif text-2xl font-semibold tracking-tight text-balance group-hover:text-primary">
                                        {item.title}
                                    </h2>
                                    <p className="mt-2 text-pretty text-muted-foreground">
                                        {item.excerpt}
                                    </p>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </Page>
        </>
    );
}
