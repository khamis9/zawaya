import { router } from '@inertiajs/react';
import { useId, useState } from 'react';
import { toast } from 'sonner';
import * as z from 'zod';
import { SelectField, TextField } from '@/components/form/form-fields';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { HttpError, postJson } from '@/lib/http';
import { merge, store, update } from '@/routes/areas';
import type { Area, Reference } from '@/types';

const nameSchema = z.object({ name: z.string().trim().min(2).max(120) });

type DialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

function DialogButtons({
    formId,
    submitting,
    label,
    onCancel,
}: {
    formId: string;
    submitting: boolean;
    label: string;
    onCancel: () => void;
}) {
    const { t } = useTranslation();

    return (
        <DialogFooter>
            <Button
                type="button"
                variant="outline"
                disabled={submitting}
                onClick={onCancel}
            >
                {t('common.cancel')}
            </Button>
            <Button type="submit" form={formId} disabled={submitting}>
                {submitting && <Spinner />}
                {label}
            </Button>
        </DialogFooter>
    );
}

/**
 * Add a new area, or rename an existing one.
 */
export function AreaNameDialog({
    area,
    open,
    onOpenChange,
}: DialogProps & { area?: Area | null }) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {area
                            ? t('areas.rename_title', { name: area.name })
                            : t('areas.new')}
                    </DialogTitle>
                    <DialogDescription>
                        {area
                            ? t('areas.rename_description')
                            : t('areas.create_description')}
                    </DialogDescription>
                </DialogHeader>
                {open && (
                    <AreaNameForm
                        area={area}
                        onDone={() => onOpenChange(false)}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function AreaNameForm({
    area,
    onDone,
}: {
    area?: Area | null;
    onDone: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: nameSchema,
        defaultValues: { name: area?.name ?? '' },
    });

    const submit = form.handleSubmit(async ({ name }) => {
        if (area) {
            router.put(
                update.url(area.id),
                { name },
                {
                    preserveScroll: true,
                    preserveState: true,
                    onStart: () => setSubmitting(true),
                    onFinish: () => setSubmitting(false),
                    onSuccess: () => onDone(),
                    onError: (errors) => form.setServerErrors(errors),
                },
            );

            return;
        }

        setSubmitting(true);

        try {
            const created = await postJson<Reference>(store.url(), { name });
            toast.success(t('areas.toasts.added', { name: created.name }));
            router.reload({ only: ['areas'] });
            onDone();
        } catch (error) {
            form.setError('name', {
                type: 'server',
                message:
                    (error instanceof HttpError && error.validationMessage) ||
                    t('common.something_went_wrong'),
            });
        } finally {
            setSubmitting(false);
        }
    });

    return (
        <>
            <form id={formId} onSubmit={submit} noValidate>
                <TextField
                    control={form.control}
                    name="name"
                    label={t('fields.area_name')}
                    description={t('areas.name_hint')}
                    required
                    autoComplete="off"
                    autoFocus
                />
            </form>
            <DialogButtons
                formId={formId}
                submitting={submitting}
                label={area ? t('areas.rename') : t('common.add')}
                onCancel={onDone}
            />
        </>
    );
}

/**
 * Move everything in one area to another, then delete the first.
 */
export function MergeAreaDialog({
    area,
    areas,
    open,
    onOpenChange,
}: DialogProps & { area: Area; areas: Area[] }) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {t('areas.merge_title', { name: area.name })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('areas.merge_description', { name: area.name })}
                    </DialogDescription>
                </DialogHeader>
                {open && (
                    <MergeAreaForm
                        area={area}
                        areas={areas}
                        onDone={() => onOpenChange(false)}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

const mergeSchema = z.object({ target_id: z.string().min(1) });

function MergeAreaForm({
    area,
    areas,
    onDone,
}: {
    area: Area;
    areas: Area[];
    onDone: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: mergeSchema,
        defaultValues: { target_id: '' },
    });

    const submit = form.handleSubmit(({ target_id }) =>
        router.post(
            merge.url(area.id),
            { target_id: Number(target_id) },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onSuccess: () => onDone(),
                onError: (errors) => form.setServerErrors(errors),
            },
        ),
    );

    return (
        <>
            <form id={formId} onSubmit={submit} noValidate>
                <SelectField
                    control={form.control}
                    name="target_id"
                    label={t('areas.merge_into')}
                    placeholder={t('areas.placeholder')}
                    required
                    options={areas
                        .filter((candidate) => candidate.id !== area.id)
                        .map((candidate) => ({
                            value: String(candidate.id),
                            label: candidate.name,
                        }))}
                />
            </form>
            <DialogButtons
                formId={formId}
                submitting={submitting}
                label={t('areas.merge')}
                onCancel={onDone}
            />
        </>
    );
}
