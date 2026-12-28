import { router, useForm } from '@inertiajs/react';
import { Lock, Pencil, Plus, Star, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ReorderButtons } from '@/components/admin/reorder-buttons';
import { useConfirm } from '@/components/confirm-dialog';
import { UnsavedHint } from '@/components/admin/unsaved-hint';
import { Field } from '@/components/form-field';
import { MaterialIcon } from '@/components/lesson/material-card';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { FileInput } from '@/components/ui/file-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import { cn } from '@/lib/utils';
import { destroy, store, update } from '@/routes/admin/lessons/materials';
import type { LessonMaterial, MaterialTypeValue } from '@/types';

export type MaterialTypeOption = {
    value: MaterialTypeValue;
    label: string;
    accepts_upload: boolean;
    requires_upload: boolean;
    requires_url: boolean;
    accept: string;
    max_mb: number;
};

type Props = {
    lessonId: number;
    materials: LessonMaterial[];
    types: MaterialTypeOption[];
    /** Estudo aberto do autor: não há professor, só ele e quem lê. */
    isOpenStudy: boolean;
};

type MaterialForm = {
    type: MaterialTypeValue;
    title: string;
    description: string;
    url: string;
    is_primary: boolean;
    teacher_only: boolean;
    file: File | null;
};

export function MaterialsManager({
    lessonId,
    materials,
    types,
    isOpenStudy,
}: Props) {
    const confirm = useConfirm();
    const [editing, setEditing] = useState<number | null>(null);
    const ids = materials.map((m) => m.id);

    return (
        <div className="space-y-3">
            {materials.length > 0 && (
                <ul className="divide-y rounded-2xl border bg-card">
                    {materials.map((material, index) => (
                        <li
                            key={material.id}
                            className="flex items-start gap-2 p-3"
                        >
                            <ReorderButtons
                                lessonId={lessonId}
                                relation="materials"
                                ids={ids}
                                index={index}
                            />
                            {editing === material.id ? (
                                <MaterialEditor
                                    lessonId={lessonId}
                                    types={types}
                                    isOpenStudy={isOpenStudy}
                                    material={material}
                                    onDone={() => setEditing(null)}
                                />
                            ) : (
                                <>
                                    <span className="mt-1 hidden size-10 shrink-0 items-center justify-center rounded-xl bg-accent text-accent-foreground sm:flex">
                                        <MaterialIcon
                                            type={material.type}
                                            className="size-5"
                                        />
                                    </span>
                                    <div className="min-w-0 flex-1 py-0.5">
                                        <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                            {material.is_primary && (
                                                <Star className="size-3.5 fill-current text-warning" />
                                            )}
                                            {material.type_label}
                                            {material.audience ===
                                                'teacher' && (
                                                <span className="inline-flex items-center gap-1 rounded-full bg-warning-soft px-2 py-0.5 font-medium text-warning-foreground">
                                                    <Lock className="size-3" />{' '}
                                                    {isOpenStudy
                                                        ? 'Só você'
                                                        : 'Só professor'}
                                                </span>
                                            )}
                                            {material.file &&
                                                ` · ${material.file.name} · ${material.file.size}`}
                                        </p>
                                        <p className="font-medium">
                                            {material.title}
                                        </p>
                                        {material.url && (
                                            <p className="truncate text-sm text-muted-foreground">
                                                {material.url}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex shrink-0 flex-col gap-1.5 sm:flex-row">
                                        <Button
                                            variant="outline"
                                            size="icon"
                                            onClick={() =>
                                                setEditing(material.id)
                                            }
                                            aria-label="Editar material"
                                        >
                                            <Pencil />
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="icon"
                                            aria-label="Remover material"
                                            onClick={async () => {
                                                if (
                                                    await confirm({
                                                        title: `Remover "${material.title}"?`,
                                                        description:
                                                            'Arquivos enviados também serão apagados.',
                                                        confirmLabel: 'Remover',
                                                        destructive: true,
                                                    })
                                                ) {
                                                    router.delete(
                                                        destroy.url({
                                                            lesson: lessonId,
                                                            material:
                                                                material.id,
                                                        }),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    );
                                                }
                                            }}
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                </>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            <MaterialEditor
                key={`new-${materials.length}`}
                lessonId={lessonId}
                types={types}
                isOpenStudy={isOpenStudy}
            />
        </div>
    );
}

function MaterialEditor({
    lessonId,
    types,
    isOpenStudy,
    material,
    onDone,
}: {
    lessonId: number;
    types: MaterialTypeOption[];
    isOpenStudy: boolean;
    material?: LessonMaterial;
    onDone?: () => void;
}) {
    const form = useForm<MaterialForm>({
        type: material?.type ?? 'pdf',
        title: material?.title ?? '',
        description: material?.description ?? '',
        url: material?.url ?? '',
        is_primary: material?.is_primary ?? false,
        teacher_only: material?.audience === 'teacher',
        file: null,
    });
    const { data, setData, errors, processing, progress } = form;
    // No material novo, escolher só o tipo não conta como alteração.
    const unsaved =
        form.isDirty &&
        (material !== undefined ||
            Boolean(data.title || data.file || data.url || data.description));

    useUnsavedChangesGuard(unsaved && !processing);
    const type = types.find((t) => t.value === data.type) ?? types[0];
    const prefix = material ? `material-${material.id}` : 'material-new';
    const showUrl =
        !material?.file &&
        (type.requires_url ||
            type.value === 'audio' ||
            type.value === 'reference');

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        form.transform((values) => {
            const payload: Record<string, unknown> = {
                title: values.title,
                description: values.description,
                url: values.url,
                is_primary: values.is_primary ? 1 : 0,
                audience: values.teacher_only ? 'teacher' : 'student',
            };

            if (!material) payload.type = values.type;
            if (values.file) payload.file = values.file;

            return payload;
        });

        const target = material
            ? update({ lesson: lessonId, material: material.id })
            : store(lessonId);

        form.submit(target, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                if (!material) form.reset();
                onDone?.();
            },
        });
    };

    return (
        <form
            noValidate
            onSubmit={submit}
            className={
                material
                    ? 'flex-1 space-y-4'
                    : 'space-y-4 rounded-2xl border border-dashed p-4'
            }
        >
            {!material && (
                <fieldset>
                    <legend className="mb-2 text-sm font-medium">
                        Adicionar material
                    </legend>
                    <div className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                        {types.map((option) => (
                            <button
                                key={option.value}
                                type="button"
                                onClick={() =>
                                    setData((current) => ({
                                        ...current,
                                        type: option.value,
                                        file: null,
                                    }))
                                }
                                aria-pressed={data.type === option.value}
                                className={cn(
                                    'inline-flex items-center gap-1.5 rounded-full border bg-card px-3 py-1.5 text-left text-sm leading-tight',
                                    data.type === option.value &&
                                        'border-primary bg-primary text-primary-foreground',
                                )}
                            >
                                <MaterialIcon
                                    type={option.value}
                                    className="size-4"
                                />
                                {option.label}
                            </button>
                        ))}
                    </div>
                    {errors.type && (
                        <p className="mt-1 text-sm text-destructive">
                            {errors.type}
                        </p>
                    )}
                </fieldset>
            )}

            <Field
                label="Título"
                htmlFor={`${prefix}-title`}
                error={errors.title}
            >
                <Input
                    id={`${prefix}-title`}
                    value={data.title}
                    onChange={(event) => setData('title', event.target.value)}
                    required
                    maxLength={180}
                    placeholder={
                        type.value === 'reference'
                            ? 'Ex.: O Conhecimento do Santo — A. W. Tozer'
                            : 'Ex.: Lição 5 (revista)'
                    }
                />
            </Field>

            {type.accepts_upload && (
                <Field
                    label={material?.file ? 'Substituir arquivo' : 'Arquivo'}
                    htmlFor={`${prefix}-file`}
                    error={errors.file}
                    hint={`Formatos: ${type.accept.replaceAll('.', '').replaceAll(',', ', ')}. Até ${type.max_mb} MB.${type.value === 'audio' ? ' Ou informe um link abaixo.' : ''}`}
                >
                    <FileInput
                        id={`${prefix}-file`}
                        accept={type.accept}
                        file={data.file}
                        onFileChange={(file) => setData('file', file)}
                        aria-invalid={errors.file ? true : undefined}
                    />
                    {progress && (
                        <progress
                            value={progress.percentage}
                            max={100}
                            className="h-1.5 w-full overflow-hidden rounded-full accent-primary"
                        >
                            {progress.percentage}%
                        </progress>
                    )}
                </Field>
            )}

            {showUrl && (
                <Field
                    label={type.requires_url ? 'Link' : 'Link (opcional)'}
                    htmlFor={`${prefix}-url`}
                    error={errors.url}
                >
                    <Input
                        id={`${prefix}-url`}
                        type="url"
                        inputMode="url"
                        value={data.url}
                        onChange={(event) => setData('url', event.target.value)}
                        required={type.requires_url}
                        placeholder="https://"
                    />
                </Field>
            )}

            <Field
                label="Descrição (opcional)"
                htmlFor={`${prefix}-description`}
                error={errors.description}
            >
                <Textarea
                    id={`${prefix}-description`}
                    value={data.description}
                    onChange={(event) =>
                        setData('description', event.target.value)
                    }
                    rows={2}
                    className="min-h-16"
                />
            </Field>

            {type.value !== 'reference' && (
                <div className="flex items-center gap-2">
                    <Checkbox
                        id={`${prefix}-primary`}
                        checked={data.is_primary}
                        onCheckedChange={(value) =>
                            setData('is_primary', value === true)
                        }
                    />
                    <Label
                        htmlFor={`${prefix}-primary`}
                        className="font-normal"
                    >
                        Material principal da lição (ex.: a revista)
                    </Label>
                </div>
            )}

            <div className="flex items-center gap-2">
                <Checkbox
                    id={`${prefix}-teacher`}
                    checked={data.teacher_only}
                    onCheckedChange={(value) =>
                        setData('teacher_only', value === true)
                    }
                />
                <Label htmlFor={`${prefix}-teacher`} className="font-normal">
                    {isOpenStudy
                        ? 'Só para você (não aparece no site)'
                        : 'Só para professores (ex.: manual completo, roteiro em PDF)'}
                </Label>
            </div>

            <div className="flex items-center justify-end gap-2">
                {unsaved && <UnsavedHint />}
                {onDone && (
                    <Button type="button" variant="outline" onClick={onDone}>
                        Cancelar
                    </Button>
                )}
                <Button
                    type="submit"
                    variant={material ? 'default' : 'outline'}
                    disabled={processing}
                >
                    {!material && <Plus />}{' '}
                    {material ? 'Salvar' : 'Adicionar material'}
                </Button>
            </div>
        </form>
    );
}
