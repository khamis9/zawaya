import { router } from '@inertiajs/react';
import { useId, useMemo, useState } from 'react';
import * as z from 'zod';
import { DateField } from '@/components/form/date-field';
import { MoneyField } from '@/components/form/form-fields';
import { QuantityStepperField } from '@/components/form/quantity-stepper-field';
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
import { todayIsoDate } from '@/lib/format';
import { moneyString, pastIsoDate } from '@/lib/zod';
import { putInShowroom } from '@/routes/warehouse/stock';
import type { StockItem } from '@/types';

/**
 * Put showroom stock on the showroom floor: a display item is made from it
 * (with the date, the price per unit and how many), the stock goes down by that
 * quantity, and the new display item opens.
 */
export function PutInShowroomDialog({
    item,
    open,
    onOpenChange,
}: {
    item: StockItem;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {t('warehouse.stock.put_in_showroom_title', {
                            name: item.name,
                        })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('warehouse.stock.put_in_showroom_description')}
                    </DialogDescription>
                </DialogHeader>
                <PutForm item={item} onDone={() => onOpenChange(false)} />
            </DialogContent>
        </Dialog>
    );
}

function PutForm({ item, onDone }: { item: StockItem; onDone: () => void }) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const schema = useMemo(
        () =>
            z.object({
                date: pastIsoDate(t('zod.date_future')),
                price: moneyString(t('zod.money'), { required: true }),
                quantity: z.number().int().min(1),
            }),
        [t],
    );
    const form = useZodForm({
        schema,
        defaultValues: {
            date: todayIsoDate(),
            price: item.sale_price ?? '',
            quantity: 1,
        },
    });

    const submit = form.handleSubmit((data) =>
        router.put(
            putInShowroom.url(item.id),
            {
                date: data.date,
                price: data.price,
                quantity: item.quantity > 1 ? data.quantity : null,
            },
            {
                preserveScroll: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onSuccess: () => onDone(),
                onError: (errors) => form.setServerErrors(errors),
            },
        ),
    );

    return (
        <>
            <form
                id={formId}
                onSubmit={submit}
                noValidate
                className="grid gap-4"
            >
                <DateField
                    control={form.control}
                    name="date"
                    label={t('fields.displayed_on')}
                    min={item.stocked_on}
                    max={todayIsoDate()}
                    required
                />
                <MoneyField
                    control={form.control}
                    name="price"
                    label={t('fields.display_price')}
                    required
                />
                {item.quantity > 1 && (
                    <QuantityStepperField
                        control={form.control}
                        name="quantity"
                        label={t('fields.quantity')}
                        description={t(
                            'warehouse.stock.quantity_to_move_hint',
                            {
                                count: item.quantity,
                            },
                        )}
                        max={item.quantity}
                    />
                )}
            </form>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    disabled={submitting}
                    onClick={onDone}
                >
                    {t('common.cancel')}
                </Button>
                <Button type="submit" form={formId} disabled={submitting}>
                    {submitting && <Spinner />}
                    {t('warehouse.stock.put_in_showroom')}
                </Button>
            </DialogFooter>
        </>
    );
}
