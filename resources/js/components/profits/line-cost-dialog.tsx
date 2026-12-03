import { router } from '@inertiajs/react';
import { useState } from 'react';
import * as z from 'zod';
import { MoneyField } from '@/components/form/form-fields';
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
import { moneyString } from '@/lib/zod';
import { cost as costRoute } from '@/routes/profits/lines';
import type { ProfitLine } from '@/types';

/** Type a line's own (factory) cost, or take it back to the catalog's. */
export function LineCostDialog({
    preformId,
    line,
    onClose,
}: {
    preformId: number;
    /** The line being edited; null keeps the dialog closed. */
    line: ProfitLine | null;
    onClose: () => void;
}) {
    return (
        <Dialog
            open={line !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto">
                {line && (
                    <LineCostForm
                        preformId={preformId}
                        line={line}
                        onClose={onClose}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function LineCostForm({
    preformId,
    line,
    onClose,
}: {
    preformId: number;
    line: ProfitLine;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: z.object({
            cost: moneyString(t('zod.money'), { required: true }),
        }),
        defaultValues: { cost: line.own_cost ?? '' },
    });

    const send = (data: { cost: string } | { reset: true }) => {
        router.put(costRoute.url({ preform: preformId, line: line.id }), data, {
            preserveScroll: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: onClose,
            onError: form.setServerErrors,
        });
    };

    // The catalog has a cost only for catalog items the factory makes alone.
    const canReset = !line.is_custom && line.source === 'factory';

    return (
        <form
            onSubmit={form.handleSubmit((data) => send(data))}
            noValidate
            className="grid gap-4"
        >
            <DialogHeader>
                <DialogTitle>{t('profits.edit_cost')}</DialogTitle>
                <DialogDescription>
                    <bdi className="font-medium text-foreground">
                        {line.summary.name}
                    </bdi>
                    <span className="block">
                        {line.source === 'mixed'
                            ? t('profits.cost_hint_mixed')
                            : t('profits.cost_hint')}
                    </span>
                </DialogDescription>
            </DialogHeader>
            <MoneyField
                control={form.control}
                name="cost"
                label={t('profits.own_cost')}
                required
            />
            <DialogFooter>
                {canReset && (
                    <Button
                        type="button"
                        variant="ghost"
                        className="sm:me-auto"
                        disabled={submitting}
                        onClick={() => send({ reset: true })}
                    >
                        {t('profits.reset_cost')}
                    </Button>
                )}
                <Button
                    type="button"
                    variant="outline"
                    disabled={submitting}
                    onClick={onClose}
                >
                    {t('common.cancel')}
                </Button>
                <Button type="submit" disabled={submitting}>
                    {submitting && <Spinner />}
                    {t('common.save')}
                </Button>
            </DialogFooter>
        </form>
    );
}
