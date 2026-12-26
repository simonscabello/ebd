import { Head, Link, router, useForm } from '@inertiajs/react';
import type { ClipboardEvent, FormEvent } from 'react';
import { CoverManager } from '@/components/admin/cover-manager';
import { MarkdownEditor } from '@/components/admin/markdown-editor';
import { UnsavedHint } from '@/components/admin/unsaved-hint';
import { useConfirm } from '@/components/confirm-dialog';
import { Field } from '@/components/form-field';
import { Page, PageHeader } from '@/components/page';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { whatsappToMarkdown } from '@/lib/whatsapp-markdown';
import { destroy, index, store, update } from '@/routes/owner/reflections';
import {
    destroy as removeCover,
    store as storeCover,
} from '@/routes/owner/reflections/cover';
import { show } from '@/routes/reflections';

type Reflection = {
    id: number;
    slug: string;
    title: string;
    bible_reference: string | null;
    summary: string | null;
    body: string;
    comments_open: boolean;
    published: boolean;
    cover_url: string | null;
};

/** Cola do WhatsApp com o negrito certo, mantendo o desfazer do navegador. */
function pasteFromWhatsapp(event: ClipboardEvent) {
    const text = event.clipboardData.getData('text/plain');
    const converted = whatsappToMarkdown(text);

    if (converted !== text) {
        event.preventDefault();
        document.execCommand('insertText', false, converted);
    }
}

export default function ReflectionForm({
    reflection,
}: {
    reflection: Reflection | null;
}) {
    const confirm = useConfirm();
    const form = useForm({
        title: reflection?.title ?? '',
        bible_reference: reflection?.bible_reference ?? '',
        summary: reflection?.summary ?? '',
        body: reflection?.body ?? '',
        comments_open: reflection?.comments_open ?? true,
    });
    const published = reflection?.published ?? false;

    const save = (publish: boolean) => {
        form.transform((data) => ({ ...data, published: publish }));

        const options = {
            preserveScroll: true,
            onSuccess: () => form.setDefaults(),
        };

        if (reflection) {
            form.put(update.url(reflection.id), options);
        } else {
            form.post(store.url(), options);
        }
    };

    // Enter num campo salva sem mudar o que já está no ar.
    const submit = (event: FormEvent) => {
        event.preventDefault();
        save(published);
    };

    const unpublish = async () => {
        if (
            await confirm({
                title: 'Tirar esta reflexão do ar?',
                description:
                    'Ela volta a ser rascunho e o link deixa de abrir para os outros.',
                confirmLabel: 'Tirar do ar',
            })
        ) {
            save(false);
        }
    };

    const remove = async () => {
        if (
            reflection &&
            (await confirm({
                title: 'Apagar esta reflexão?',
                description:
                    'As curtidas e os comentários dela também são apagados. Não dá para desfazer.',
                confirmLabel: 'Apagar',
                destructive: true,
            }))
        ) {
            router.delete(destroy.url(reflection.id));
        }
    };

    return (
        <>
            <Head title={reflection ? reflection.title : 'Nova reflexão'} />
            <Page width="wide">
                <PageHeader
                    title={reflection ? 'Editar reflexão' : 'Nova reflexão'}
                    breadcrumbs={[
                        { title: 'Reflexões', href: index.url() },
                        { title: reflection?.title ?? 'Nova' },
                    ]}
                    actions={
                        reflection && (
                            <Button asChild variant="outline">
                                <Link href={show(reflection.slug)}>
                                    Ver no site
                                </Link>
                            </Button>
                        )
                    }
                />

                {reflection && (
                    <div className="mb-6">
                        <CoverManager
                            storeUrl={storeCover.url(reflection.id)}
                            destroyUrl={removeCover.url(reflection.id)}
                            coverUrl={reflection.cover_url}
                            hint="Capa deitada, de preferência com 1200 × 630 px ou mais (JPEG, PNG ou WebP). Aparece no topo do texto, na lista e na prévia do link."
                            className="aspect-[40/21] w-full sm:w-72"
                        />
                    </div>
                )}

                <form onSubmit={submit} className="space-y-6">
                    <Field
                        label="Título"
                        htmlFor="title"
                        error={form.errors.title}
                    >
                        <Input
                            id="title"
                            value={form.data.title}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                            maxLength={150}
                            required
                        />
                    </Field>
                    <Field
                        label="Texto-base (opcional)"
                        htmlFor="bible_reference"
                        error={form.errors.bible_reference}
                        hint="Ex.: Jeremias 23.1-4,16-22"
                    >
                        <Input
                            id="bible_reference"
                            value={form.data.bible_reference}
                            onChange={(e) =>
                                form.setData('bible_reference', e.target.value)
                            }
                            maxLength={150}
                        />
                    </Field>
                    <Field
                        label="Resumo (opcional)"
                        htmlFor="summary"
                        error={form.errors.summary}
                        hint="Uma ou duas frases para a prévia do link, o Google e a lista. Vazio, usa o começo do texto."
                    >
                        <Input
                            id="summary"
                            value={form.data.summary}
                            onChange={(e) =>
                                form.setData('summary', e.target.value)
                            }
                            maxLength={200}
                        />
                    </Field>
                    <div onPaste={pasteFromWhatsapp}>
                        <Field
                            label="Texto"
                            htmlFor="body"
                            error={form.errors.body}
                            hint="Pode colar direto do WhatsApp: o negrito e o itálico são mantidos."
                        >
                            <MarkdownEditor
                                id="body"
                                value={form.data.body}
                                onChange={(value) =>
                                    form.setData('body', value)
                                }
                                rows={18}
                                maxLength={50000}
                            />
                        </Field>
                    </div>
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="comments_open"
                            checked={form.data.comments_open}
                            onCheckedChange={(checked) =>
                                form.setData('comments_open', checked === true)
                            }
                        />
                        <Label htmlFor="comments_open">
                            Aceitar comentários
                        </Label>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 border-t pt-6">
                        {form.isDirty && <UnsavedHint />}
                        {published ? (
                            <>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    Salvar
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={form.processing}
                                    onClick={unpublish}
                                >
                                    Tirar do ar
                                </Button>
                            </>
                        ) : (
                            <>
                                <Button
                                    type="button"
                                    disabled={form.processing}
                                    onClick={() => save(true)}
                                >
                                    Publicar
                                </Button>
                                <Button
                                    type="submit"
                                    variant="outline"
                                    disabled={form.processing}
                                >
                                    Salvar rascunho
                                </Button>
                            </>
                        )}
                        {reflection && (
                            <Button
                                type="button"
                                variant="ghost"
                                className="text-destructive"
                                disabled={form.processing}
                                onClick={remove}
                            >
                                Apagar
                            </Button>
                        )}
                    </div>
                </form>
            </Page>
        </>
    );
}
