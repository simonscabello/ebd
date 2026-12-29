import { Head, Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { ContextLine } from '@/components/lesson/context-line';
import { Button } from '@/components/ui/button';
import { brand } from '@/lib/brand';
import { plural, typeset } from '@/lib/utils';
import { studies } from '@/routes';
import { show as showLesson } from '@/routes/lessons';
import {
    index as reflectionsIndex,
    show as showReflection,
} from '@/routes/reflections';
import type { ReflectionCard, StudyExample, StudyVolume } from '@/types/site';

type Props = {
    volumes: StudyVolume[];
    example: StudyExample | null;
    reflections: ReflectionCard[];
};

/**
 * O Início de quem não é de uma classe ativa: os estudos e as reflexões do
 * autor, abertos a qualquer pessoa.
 */
export default function SiteHome({ volumes, example, reflections }: Props) {
    // Volumes de uma série só ("Série - Volume 1"): o nome dela aparece uma vez.
    const names = volumes.map((volume) => volume.title.split(' - '));
    const series = names.every(
        (name) => name.length === 2 && name[0] === names[0][0],
    )
        ? names[0]?.[0]
        : undefined;

    return (
        <>
            <Head title={`${brand.name} · Estudos bíblicos e reflexões`} />

            <div className="mx-auto max-w-5xl px-4 sm:px-6">
                <header className="pt-10 pb-12 md:pt-16 md:pb-16 lg:grid lg:grid-cols-[minmax(0,1fr)_21rem] lg:items-center lg:gap-16">
                    <div className="max-w-2xl">
                        <h1 className="font-serif text-4xl leading-tight font-medium tracking-tight text-balance sm:text-5xl">
                            A Bíblia, lida no contexto
                        </h1>
                        <p className="mt-4 text-lg text-pretty text-muted-foreground">
                            Oi, eu sou o {brand.author}. Aqui eu publico os
                            estudos bíblicos que preparei e as reflexões que vou
                            escrevendo.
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
                    </div>
                    {example && <ExampleVerse example={example} />}
                </header>

                {volumes.length > 0 && (
                    <Shelf title="Estudos" detail={series} href={studies.url()}>
                        <ul className="grid grid-cols-1 gap-4 md:grid-cols-3">
                            {volumes.map((volume, index) => (
                                <li key={volume.slug}>
                                    <Link
                                        href={`${studies.url()}#${volume.slug}`}
                                        className="group flex h-full flex-col overflow-hidden rounded-2xl bg-accent p-5 text-accent-foreground transition-colors hover:bg-accent/80 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:p-6"
                                    >
                                        <div className="flex items-baseline justify-between gap-3">
                                            <h3 className="font-serif text-xl leading-snug font-semibold text-balance">
                                                {series
                                                    ? names[index][1]
                                                    : typeset(volume.title)}
                                            </h3>
                                            <span className="shrink-0 text-sm">
                                                {plural(
                                                    volume.lessons.length,
                                                    'lição',
                                                    'lições',
                                                )}
                                            </span>
                                        </div>
                                        <ul className="mt-4 space-y-2 text-sm">
                                            {volume.lessons
                                                .slice(0, 3)
                                                .map((lesson) => (
                                                    <li
                                                        key={lesson.slug}
                                                        className="text-pretty"
                                                    >
                                                        {typeset(lesson.title)}
                                                    </li>
                                                ))}
                                        </ul>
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
                                            {typeset(item.title)}
                                        </h3>
                                        <p className="mt-2 line-clamp-3 text-sm text-muted-foreground">
                                            {typeset(item.excerpt)}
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

/**
 * O que o título promete, num exemplo: um versículo famoso e o trecho em volta.
 * Só na tela larga, no espaço ao lado do título.
 */
function ExampleVerse({ example }: { example: StudyExample }) {
    return (
        <Link
            href={showLesson(example.slug)}
            className="group hidden rounded-lg focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:block"
        >
            <ContextLine line={example.line} />
            <p className="mt-6 font-serif text-2xl leading-snug text-balance">
                {example.key_verse} é um versículo. O trecho tem{' '}
                {example.line.total}.
            </p>
            <p className="mt-3 inline-flex items-center gap-1 text-sm font-medium text-primary group-hover:underline">
                {typeset(example.title)}
                <ArrowRight className="size-4" aria-hidden />
            </p>
        </Link>
    );
}

function Shelf({
    title,
    detail,
    href,
    children,
}: {
    title: string;
    detail?: string;
    href: string;
    children: ReactNode;
}) {
    return (
        <section className="pb-14 md:pb-20">
            <div className="mb-5 flex items-baseline justify-between gap-4">
                <h2 className="font-serif text-2xl font-medium tracking-tight sm:text-3xl">
                    {title}
                    {detail && (
                        <span className="ml-3 font-sans text-base font-normal tracking-normal text-muted-foreground">
                            {detail}
                        </span>
                    )}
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
