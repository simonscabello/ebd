import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Heart, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import { Field } from '@/components/form-field';
import { RichText } from '@/components/lesson/rich-text';
import { ShareButton } from '@/components/lesson/share-button';
import { Breadcrumbs, Page } from '@/components/page';
import { ReadNext, ReadNextCard } from '@/components/read-next';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { cn, typeset } from '@/lib/utils';
import { destroy as destroyComment } from '@/routes/owner/reflection-comments';
import { edit } from '@/routes/owner/reflections';
import { index, like, show } from '@/routes/reflections';
import { store as storeComment } from '@/routes/reflections/comments';
import type { ReflectionCard } from '@/types/site';

type Reflection = {
    id: number;
    slug: string;
    title: string;
    bible_reference_html: string | null;
    html: string;
    author: string | null;
    cover_url: string | null;
    /** Nulo = rascunho (só o dono abre). */
    published_on: string | null;
    comments_open: boolean;
    url: string;
};

type Comment = { id: number; name: string; body: string; created_on: string };

type Props = {
    reflection: Reflection;
    likes: number;
    liked: boolean;
    comments: Comment[];
    /** "Leia também". */
    others: ReflectionCard[];
    canManage: boolean;
};

export default function ReflectionPage({
    reflection,
    likes,
    liked,
    comments,
    others,
    canManage,
}: Props) {
    const [liking, setLiking] = useState(false);
    const published = reflection.published_on !== null;

    return (
        <>
            <Head title={reflection.title} />
            <Page className="pb-16 md:max-w-5xl">
                <Breadcrumbs
                    items={[
                        { title: 'Reflexões', href: index.url() },
                        { title: typeset(reflection.title) },
                    ]}
                />
                <article>
                    {/* Na tela larga, a capa fica ao lado do título. */}
                    <div
                        className={cn(
                            'mb-8 lg:mb-12',
                            reflection.cover_url &&
                                'lg:grid lg:grid-cols-2 lg:items-center lg:gap-12',
                        )}
                    >
                        {reflection.cover_url && (
                            <img
                                src={reflection.cover_url}
                                alt=""
                                width={1200}
                                height={630}
                                className="mb-6 h-auto w-full rounded-2xl ring-1 ring-border lg:order-last lg:mb-0"
                            />
                        )}
                        <header>
                            <h1 className="font-serif text-3xl font-medium tracking-tight text-balance md:text-4xl">
                                {typeset(reflection.title)}
                            </h1>
                            {reflection.bible_reference_html && (
                                <RichText
                                    className="mt-3 text-primary"
                                    html={reflection.bible_reference_html}
                                />
                            )}
                            <div className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-muted-foreground">
                                <span>
                                    {[
                                        reflection.author,
                                        reflection.published_on,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>
                                {!published && (
                                    <Badge variant="secondary">Rascunho</Badge>
                                )}
                                {canManage && (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={edit(reflection.id)}>
                                            <Pencil /> Editar
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </header>
                    </div>

                    <RichText
                        className="reading max-w-2xl"
                        html={reflection.html}
                    />
                </article>

                {published && (
                    <div className="max-w-2xl">
                        <div className="mt-10 flex flex-wrap gap-2 border-t pt-6">
                            <Button
                                type="button"
                                variant="outline"
                                aria-pressed={liked}
                                disabled={liking}
                                onClick={() =>
                                    router.post(
                                        like.url(reflection.slug),
                                        {},
                                        {
                                            preserveScroll: true,
                                            onStart: () => setLiking(true),
                                            onFinish: () => setLiking(false),
                                        },
                                    )
                                }
                            >
                                <Heart
                                    className={cn(
                                        liked && 'fill-current text-primary',
                                    )}
                                />
                                {liked ? 'Curtido' : 'Curtir'}
                                {likes > 0 && (
                                    <span className="tabular-nums">
                                        {likes}
                                    </span>
                                )}
                            </Button>
                            <ShareButton
                                title={reflection.title}
                                text={`${reflection.title}\n${reflection.url}`}
                            />
                        </div>

                        {others.length > 0 && (
                            <ReadNext title="Leia também">
                                {others.map((item) => (
                                    <ReadNextCard
                                        key={item.slug}
                                        href={show.url(item.slug)}
                                        title={item.title}
                                        detail={item.bible_reference}
                                        cover={item.cover_url}
                                    />
                                ))}
                            </ReadNext>
                        )}

                        {(comments.length > 0 || reflection.comments_open) && (
                            <section className="mt-12">
                                <h2 className="font-serif text-xl font-semibold tracking-tight">
                                    Comentários
                                </h2>
                                {comments.length > 0 && (
                                    <ul className="mt-4 divide-y">
                                        {comments.map((comment) => (
                                            <CommentItem
                                                key={comment.id}
                                                comment={comment}
                                                canManage={canManage}
                                            />
                                        ))}
                                    </ul>
                                )}
                                {reflection.comments_open ? (
                                    <CommentForm slug={reflection.slug} />
                                ) : (
                                    <p className="mt-4 text-sm text-muted-foreground">
                                        Os comentários estão fechados.
                                    </p>
                                )}
                            </section>
                        )}
                    </div>
                )}
            </Page>
        </>
    );
}

function CommentItem({
    comment,
    canManage,
}: {
    comment: Comment;
    canManage: boolean;
}) {
    const confirm = useConfirm();

    const remove = async () => {
        if (
            await confirm({
                title: `Apagar o comentário de ${comment.name}?`,
                description: 'Não dá para desfazer.',
                confirmLabel: 'Apagar',
                destructive: true,
            })
        ) {
            router.delete(destroyComment.url(comment.id), {
                preserveScroll: true,
            });
        }
    };

    return (
        <li className="flex items-start justify-between gap-3 py-4">
            <div className="min-w-0">
                <p className="text-sm">
                    <span className="font-medium">{comment.name}</span>{' '}
                    <span className="text-muted-foreground">
                        · {comment.created_on}
                    </span>
                </p>
                <p className="mt-1 break-words whitespace-pre-line">
                    {comment.body}
                </p>
            </div>
            {canManage && (
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Apagar o comentário de ${comment.name}`}
                    onClick={remove}
                >
                    <Trash2 />
                </Button>
            )}
        </li>
    );
}

function CommentForm({ slug }: { slug: string }) {
    const { auth } = usePage().props;
    const form = useForm({ name: auth.user?.name ?? '', body: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(storeComment.url(slug), {
            preserveScroll: true,
            onSuccess: () => form.reset('body'),
        });
    };

    return (
        <form onSubmit={submit} className="mt-6 space-y-4">
            <Field label="Seu nome" htmlFor="name" error={form.errors.name}>
                <Input
                    id="name"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    maxLength={60}
                    autoComplete="name"
                    required
                />
            </Field>
            <Field
                label="Comentário"
                htmlFor="body"
                error={form.errors.body}
                hint="Aparece aqui, com o seu nome, depois de aprovado."
            >
                <Textarea
                    id="body"
                    value={form.data.body}
                    onChange={(e) => form.setData('body', e.target.value)}
                    rows={4}
                    maxLength={2000}
                    required
                />
            </Field>
            <Button type="submit" disabled={form.processing}>
                Enviar comentário
            </Button>
        </form>
    );
}
