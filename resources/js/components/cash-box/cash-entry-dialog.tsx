import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useWatch } from 'react-hook-form';
import * as z from 'zod';
import { DateField } from '@/components/form/date-field';
import {
    ChoiceField,
    MoneyField,
    SelectField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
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
import { formatDate, formatMoney, todayIsoDate } from '@/lib/format';
import { toCents } from '@/lib/preforms';
import { moneyString, pastIsoDate } from '@/lib/zod';
import { store, voidMethod } from '@/routes/cash-box/entries';
import type { CashAdvance, CashBoxEntryType, CashBoxRow } from '@/types';

const METHODS = ['cash', 'whish'] as const;

/** The categories of an expense that need typing. */
const OTHER = 'other';

type Employee = { id: number; name: string };

type EntryDialogProps = {
    /** The kind of entry to add; null keeps the dialog closed. */
    type: CashBoxEntryType | null;
    onClose: () => void;
    categories: string[];
    employees: Employee[];
    openAdvances: CashAdvance[];
};

/**
 * One dialog for every manual entry: the fields that apply follow the type.
 * What depends on other rows (one opening balance, the open part of an
 * advance) is decided by the server under a lock; the form only answers fast.
 */
export function CashEntryDialog({ type, ...rest }: EntryDialogProps) {
    return (
        <Dialog
            open={type !== null}
            onOpenChange={(next) => !next && rest.onClose()}
        >
            <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto">
                {type && <EntryForm type={type} {...rest} />}
            </DialogContent>
        </Dialog>
    );
}

function Footer({
    submitting,
    onClose,
    label,
}: {
    submitting: boolean;
    onClose: () => void;
    label: string;
}) {
    const { t } = useTranslation();

    return (
        <DialogFooter>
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
                {label}
            </Button>
        </DialogFooter>
    );
}

function EntryForm({
    type,
    onClose,
    categories,
    employees,
    openAdvances,
}: EntryDialogProps & { type: CashBoxEntryType }) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);

    const form = useZodForm({
        schema: z
            .object({
                amount: moneyString(t('zod.money'), { required: true }).refine(
                    (value) => toCents(value) > 0,
                    { error: t('cash_box.errors.amount_required') },
                ),
                method: z.enum(METHODS),
                date: pastIsoDate(t('zod.date_future')),
                note: z.string().trim().max(2000),
                category: z.string().trim().max(120),
                category_other: z.string().trim().max(120),
                paid_to: z.string().trim().max(160),
                employee_id: z.string(),
                advance_id: z.string(),
                direction: z.enum(['in', 'out']),
            })
            .superRefine((data, context) => {
                const need = (path: keyof typeof data, message: string) =>
                    context.addIssue({ code: 'custom', path: [path], message });

                if (type === 'expense' && data.category === '') {
                    need('category', t('cash_box.errors.category_required'));
                }

                if (
                    (type === 'advance' || type === 'advance_return') &&
                    data.employee_id === ''
                ) {
                    need('employee_id', t('cash_box.errors.employee_required'));
                }

                if (type === 'adjustment' && data.note === '') {
                    need('note', t('cash_box.errors.note_required'));
                }

                if (type === 'advance_return') {
                    const advance = openAdvances.find(
                        (item) => String(item.id) === data.advance_id,
                    );

                    if (!advance) {
                        need(
                            'advance_id',
                            t('cash_box.errors.advance_invalid'),
                        );
                    } else if (toCents(data.amount) > toCents(advance.open)) {
                        need(
                            'amount',
                            t('cash_box.errors.more_than_open', {
                                amount: formatMoney(advance.open),
                            }),
                        );
                    }
                }
            }),
        defaultValues: {
            amount: '',
            method: 'cash',
            date: todayIsoDate(),
            note: '',
            category: '',
            category_other: '',
            paid_to: '',
            employee_id: '',
            advance_id: '',
            direction: 'in',
        },
    });

    const category = useWatch({ control: form.control, name: 'category' });
    const employeeId = useWatch({ control: form.control, name: 'employee_id' });
    const advances = openAdvances.filter(
        (advance) => String(advance.employee_id) === employeeId,
    );

    const submit = form.handleSubmit((data) => {
        router.post(
            store.url(),
            {
                type,
                method: data.method,
                amount: data.amount,
                date: data.date,
                direction: type === 'adjustment' ? data.direction : null,
                category:
                    type === 'expense'
                        ? data.category === OTHER && data.category_other
                            ? data.category_other
                            : data.category
                        : null,
                paid_to: type === 'expense' ? data.paid_to || null : null,
                employee_id:
                    type === 'advance' || type === 'advance_return'
                        ? Number(data.employee_id)
                        : null,
                advance_id:
                    type === 'advance_return' ? Number(data.advance_id) : null,
                note: data.note || null,
            },
            {
                preserveScroll: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onSuccess: onClose,
                onError: form.setServerErrors,
            },
        );
    });

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle>{t(`cash_box.types.${type}`)}</DialogTitle>
                <DialogDescription>
                    {t(`cash_box.hints.${type}`)}
                </DialogDescription>
            </DialogHeader>

            {(type === 'advance' || type === 'advance_return') && (
                <SelectField
                    control={form.control}
                    name="employee_id"
                    label={t('cash_box.fields.employee')}
                    required
                    options={employees.map((employee) => ({
                        value: String(employee.id),
                        label: employee.name,
                    }))}
                    onValueChange={() => form.setValue('advance_id', '')}
                />
            )}

            {type === 'advance_return' && (
                <SelectField
                    control={form.control}
                    name="advance_id"
                    label={t('cash_box.fields.advance')}
                    required
                    disabled={employeeId === ''}
                    options={advances.map((advance) => ({
                        value: String(advance.id),
                        label: t('cash_box.advance_option', {
                            date: formatDate(advance.date),
                            open: formatMoney(advance.open),
                            amount: formatMoney(advance.amount),
                        }),
                    }))}
                    onValueChange={(value) => {
                        const advance = advances.find(
                            (item) => String(item.id) === value,
                        );

                        if (advance && form.getValues('amount') === '') {
                            form.setValue('amount', advance.open);
                        }
                    }}
                />
            )}

            <MoneyField
                control={form.control}
                name="amount"
                label={t('fields.amount')}
                required
            />

            <ChoiceField
                control={form.control}
                name="method"
                label={t('fields.payment_method')}
                required
                options={METHODS.map((value) => ({
                    value,
                    label: t(`preforms.methods.${value}`),
                }))}
            />

            {type === 'adjustment' && (
                <ChoiceField
                    control={form.control}
                    name="direction"
                    label={t('cash_box.fields.direction')}
                    required
                    options={[
                        { value: 'in', label: t('cash_box.in') },
                        { value: 'out', label: t('cash_box.out') },
                    ]}
                />
            )}

            {type === 'expense' && (
                <>
                    <SelectField
                        control={form.control}
                        name="category"
                        label={t('cash_box.fields.category')}
                        required
                        options={categories.map((value) => ({
                            value,
                            label: t(
                                `cash_box.categories.${value}` as 'cash_box.categories.other',
                            ),
                        }))}
                    />
                    {category === OTHER && (
                        <TextField
                            control={form.control}
                            name="category_other"
                            label={`${t('cash_box.fields.category_other')} (${t('common.optional')})`}
                            dir="auto"
                            autoComplete="off"
                        />
                    )}
                    <TextField
                        control={form.control}
                        name="paid_to"
                        label={`${t('cash_box.fields.paid_to')} (${t('common.optional')})`}
                        dir="auto"
                        autoComplete="off"
                    />
                </>
            )}

            <DateField
                control={form.control}
                name="date"
                label={t('fields.date')}
                max={todayIsoDate()}
                required
            />

            <TextareaField
                control={form.control}
                name="note"
                label={
                    type === 'adjustment'
                        ? t('fields.notes')
                        : `${t('fields.notes')} (${t('common.optional')})`
                }
                required={type === 'adjustment'}
                dir="auto"
                rows={2}
            />

            <Footer
                submitting={submitting}
                onClose={onClose}
                label={t('common.save')}
            />
        </form>
    );
}

/**
 * Correct a mistake: the entry stays on record, struck through, and stops
 * counting in the balances.
 */
export function VoidEntryDialog({
    entry,
    onClose,
}: {
    entry: CashBoxRow | null;
    onClose: () => void;
}) {
    return (
        <Dialog
            open={entry !== null}
            onOpenChange={(next) => !next && onClose()}
        >
            <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto">
                {entry && <VoidForm entry={entry} onClose={onClose} />}
            </DialogContent>
        </Dialog>
    );
}

function VoidForm({
    entry,
    onClose,
}: {
    entry: CashBoxRow;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: z.object({ reason: z.string().trim().min(1).max(2000) }),
        defaultValues: { reason: '' },
    });

    const submit = form.handleSubmit((data) => {
        router.post(voidMethod.url(entry.id), data, {
            preserveScroll: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: onClose,
            onError: form.setServerErrors,
        });
    });

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle>
                    {t('cash_box.void_title', {
                        amount: formatMoney(entry.amount),
                    })}
                </DialogTitle>
                <DialogDescription>{t('cash_box.void_hint')}</DialogDescription>
            </DialogHeader>
            <TextareaField
                control={form.control}
                name="reason"
                label={t('payments.fields.void_reason')}
                required
                dir="auto"
                rows={3}
            />
            <Footer
                submitting={submitting}
                onClose={onClose}
                label={t('cash_box.void')}
            />
        </form>
    );
}
