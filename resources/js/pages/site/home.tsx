import { Head, Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { brand } from '@/lib/brand';
import { plural } from '@/lib/utils';
import { studies } from '@/routes';
import {
    index as reflectionsIndex,
    show as showReflection,
} from '@/routes/reflections';
import type { ReflectionCard, StudyVolume } from '@/types/site';

type Props = {
    volumes: StudyVolume[];
    reflections: ReflectionCard[];
};

/**
 * O Início de quem não é de uma classe ativa: os estudos e as reflexões do
 * autor, abertos a qualquer pessoa.
 */
export default function SiteHome({ volumes, reflections }: Props) {
    return (
        <>
            <Head title={`${brand.name} · Estudos bíblicos e reflexões`} />

            <div className="mx-auto max-w-5xl px-4 sm:px-6">
                <header className="max-w-2xl pt-10 pb-12 md:pt-16 md:pb-16">
                    <h1 className="font-serif text-4xl leading-tight font-semibold tracking-tight text-balance sm:text-5xl">
                        A Bíblia, lida no contexto
                    </h1>
                    <p className="mt-4 text-lg text-pretty text-muted-foreground">
                        Estudos e reflexões de {brand.author}, para ler no seu
                        ritmo. De graça e sem cadastro.
                    </p>
                    <div className="mt-7 flex flex-wrap gap-3">
                        <Button asChild size="lg">
                            <Link href={studies()}>
                                Ver os estudos <ArrowRight />
                            </Link>
                        </Button>
                        <Button asChild size="lg" variant="outline">
                            <Link href={reflectionsIndex()}>
                                Ler as reflexões
                            </Link>
                        </Button>
                    </div>
                </header>

                {volumes.length > 0 && (
                    <Shelf title="Estudos" href={studies.url()}>
                        <ul className="grid grid-cols-1 gap-4 md:grid-cols-3">
                            {volumes.map((volume) => (
                                <li key={volume.slug}>
                                    <Link
                                        href={`${studies.url()}#${volume.slug}`}
                                        className="group flex h-full flex-col overflow-hidden rounded-2xl bg-accent p-5 text-accent-foreground transition-colors hover:bg-accent/80 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:p-6"
                                    >
                                        <h3 className="font-serif text-xl leading-snug font-semibold text-balance">
                                            {volume.title}
                                        </h3>
                                        <ul className="mt-4 mb-5 space-y-2 text-sm">
                                            {volume.lessons
                                                .slice(0, 3)
                                                .map((lesson) => (
                                                    <li
                                                        key={lesson.slug}
                                                        className="text-pretty"
                                                    >
                                                        {lesson.title}
                                                    </li>
                                                ))}
                                        </ul>
                                        <span className="inline-flex items-center gap-1 text-sm font-semibold">
                                            {plural(
                                                volume.lessons.length,
                                                'lição',
                                                'lições',
                                            )}
                                            <ArrowRight
                                                className="size-4 transition-transform group-hover:translate-x-0.5"
                                                aria-hidden
                                            />
                                        </span>
                                        {volume.cover_cutout_url && (
                                            <span className="-mx-5 mt-auto -mb-5 pt-6 sm:-mx-6 sm:-mb-6">
                                                <img
                                                    src={
                                                        volume.cover_cutout_url
                                                    }
                                                    alt=""
                                                    loading="lazy"
                                                    decoding="async"
                                                    className="h-40 w-full object-contain object-bottom dark:brightness-[.85]"
                                                />
                                            </span>
                                        )}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Shelf>
                )}

                {reflections.length > 0 && (
                    <Shelf title="Reflexões" href={reflectionsIndex.url()}>
                        <ul className="grid grid-cols-1 gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
                            {reflections.map((item) => (
                                <li key={item.slug}>
                                    <Link
                                        href={showReflection(item.slug)}
                                        className="group block rounded-2xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        {item.cover_url && (
                                            <img
                                                src={item.cover_url}
                                                alt=""
                                                width={1200}
                                                height={630}
                                                loading="lazy"
                                                decoding="async"
                                                className="mb-4 h-auto w-full rounded-2xl ring-1 ring-border"
                                            />
                                        )}
                                        <h3 className="font-serif text-xl leading-snug font-semibold text-balance group-hover:text-primary">
                                            {item.title}
                                        </h3>
                                        <p className="mt-2 line-clamp-3 text-sm text-muted-foreground">
                                            {item.excerpt}
                                        </p>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Shelf>
                )}
            </div>
        </>
    );
}

function Shelf({
    title,
    href,
    children,
}: {
    title: string;
    href: string;
    children: ReactNode;
}) {
    return (
        <section className="pb-14 md:pb-20">
            <div className="mb-5 flex items-baseline justify-between gap-4">
                <h2 className="font-serif text-2xl font-semibold tracking-tight sm:text-3xl">
                    {title}
                </h2>
                <Link
                    href={href}
                    aria-label={`Ver todos: ${title}`}
                    className="shrink-0 rounded-md text-sm font-medium text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    Ver tudo
                </Link>
            </div>
            {children}
        </section>
    );
}
