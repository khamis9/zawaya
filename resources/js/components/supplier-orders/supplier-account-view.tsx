import {
    BookOpen,
    MoreHorizontal,
    Plus,
    Ban,
    Printer,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import { Figure, Section } from '@/components/customer-accounts/account-view';
import { DateDisplay } from '@/components/date-display';
import { EmptyState } from '@/components/empty-state';
import { Money } from '@/components/money';
import { PrintMenu } from '@/components/print-menu';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { formatMoney } from '@/lib/format';
import { toCents } from '@/lib/preforms';
import { cn } from '@/lib/utils';
import { cashVoucher, supplierStatement } from '@/routes/print';
import type {
    SupplierAccount,
    SupplierLedgerEntry,
    SupplierPayment,
} from '@/types';
import {
    RecordSupplierPaymentDialog,
    VoidSupplierPaymentDialog,
} from './supplier-payment-dialogs';

/** A ledger entry in words, with the same keys as the printed statement. */
export function useSupplierLedgerDescription(): (
    entry: SupplierLedgerEntry,
) => string {
    const { t } = useTranslation();

    return (entry) => {
        switch (entry.type) {
            case 'order_placed':
                return (
                    t('supplier_orders.ledger.order_placed', {
                        number: entry.order_number ?? '',
                    }) +
                    (entry.voucher_number
                        ? ` · ${t('fields.voucher_number')} ${entry.voucher_number}`
                        : '')
                );
            case 'order_cancelled':
                return t('supplier_orders.ledger.order_cancelled', {
                    number: entry.order_number ?? '',
                });
            default:
                return (
                    t(
                        entry.is_advance
                            ? 'supplier_orders.ledger.advance'
                            : 'supplier_orders.ledger.payment',
                    ) +
                    (entry.method
                        ? ` · ${t(`supplier_orders.methods.${entry.method}`)}`
                        : '') +
                    (entry.method_note ? ` (${entry.method_note})` : '')
                );
        }
    };
}

/**
 * A supplier's account: what we ordered, paid and still owe; the ledger in
 * date order with its running balance; and the payments, with recording and
 * voiding. Only reached by people who may see supplier orders.
 */
export function SupplierAccountView({
    supplierId,
    account,
}: {
    supplierId: number;
    account: SupplierAccount;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const describe = useSupplierLedgerDescription();
    const [recording, setRecording] = useState(false);
    const [voiding, setVoiding] = useState<SupplierPayment | null>(null);
    const { summary } = account;

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-center gap-2">
                {can('supplier_orders.update') && (
                    <Button onClick={() => setRecording(true)}>
                        <Plus aria-hidden="true" />
                        {t('supplier_orders.record_payment')}
                    </Button>
                )}
                <PrintMenu
                    actions={[
                        {
                            label: t('supplier_orders.print_statement'),
                            url: (query) =>
                                supplierStatement.url(supplierId, { query }),
                        },
                    ]}
                />
            </div>

            <dl className="grid grid-cols-2 gap-px overflow-hidden rounded-xl border bg-border shadow-soft lg:grid-cols-3">
                <Figure
                    label={t('supplier_orders.ordered')}
                    amount={summary.ordered}
                />
                <Figure label={t('fields.paid')} amount={summary.paid} />
                <Figure
                    label={t('supplier_orders.we_owe')}
                    amount={summary.balance}
                    emphasis
                    className="col-span-2 lg:col-span-1"
                    hint={
                        toCents(summary.balance) < 0 &&
                        t('supplier_orders.credit_hint')
                    }
                />
            </dl>

            <Section title={t('supplier_orders.ledger.title')}>
                <div className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
                    <table className="w-full min-w-[34rem] text-sm">
                        <thead>
                            <tr className="border-b text-xs text-muted-foreground">
                                <th className="py-2 pe-3 text-start font-medium">
                                    {t('fields.date')}
                                </th>
                                <th className="py-2 pe-3 text-start font-medium">
                                    {t('supplier_orders.ledger.description')}
                                </th>
                                <th className="py-2 pe-3 text-end font-medium">
                                    {t('supplier_orders.ledger.charge')}
                                </th>
                                <th className="py-2 pe-3 text-end font-medium">
                                    {t('supplier_orders.ledger.payment_column')}
                                </th>
                                <th className="py-2 text-end font-medium">
                                    {t('supplier_orders.ledger.balance')}
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {account.entries.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="py-6 text-center text-muted-foreground"
                                    >
                                        <BookOpen
                                            aria-hidden="true"
                                            className="mx-auto mb-2 size-5"
                                        />
                                        {t('supplier_orders.ledger.empty')}
                                    </td>
                                </tr>
                            )}
                            {account.entries.map((entry, index) => (
                                <tr
                                    key={`${entry.type}-${entry.payment_id ?? entry.order_id}-${index}`}
                                    className={cn(
                                        'align-top',
                                        entry.voided && 'text-muted-foreground',
                                    )}
                                >
                                    <td className="py-2.5 pe-3 whitespace-nowrap">
                                        <DateDisplay value={entry.date} />
                                    </td>
                                    <td className="py-2.5 pe-3">
                                        <span
                                            className={cn(
                                                entry.voided && 'line-through',
                                            )}
                                        >
                                            {describe(entry)}
                                        </span>
                                        {entry.voided ? (
                                            <span className="block text-xs text-danger">
                                                {t('supplier_orders.voided')}
                                                {entry.void_reason && (
                                                    <>
                                                        {': '}
                                                        <bdi>
                                                            {entry.void_reason}
                                                        </bdi>
                                                    </>
                                                )}
                                            </span>
                                        ) : (
                                            entry.note && (
                                                <span className="block text-xs text-muted-foreground">
                                                    <bdi>{entry.note}</bdi>
                                                </span>
                                            )
                                        )}
                                    </td>
                                    <td className="py-2.5 pe-3 text-end whitespace-nowrap">
                                        {entry.charge !== null && (
                                            <Money amount={entry.charge} />
                                        )}
                                    </td>
                                    <td
                                        className={cn(
                                            'py-2.5 pe-3 text-end whitespace-nowrap',
                                            entry.voided && 'line-through',
                                        )}
                                    >
                                        {entry.payment !== null && (
                                            <Money amount={entry.payment} />
                                        )}
                                    </td>
                                    <td className="py-2.5 text-end font-medium whitespace-nowrap">
                                        <Money amount={entry.balance} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Section>

            <Section title={t('supplier_orders.payments')}>
                {account.payments.length === 0 ? (
                    <EmptyState
                        variant="plain"
                        icon={Wallet}
                        title={t('supplier_orders.no_payments')}
                        className="py-8"
                    />
                ) : (
                    <ul className="divide-y">
                        {account.payments.map((payment) => {
                            const voided = payment.voided_at !== null;

                            return (
                                <li
                                    key={payment.id}
                                    className="flex items-start gap-3 py-3 first:pt-0 last:pb-0"
                                >
                                    <div className="min-w-0 flex-1 space-y-0.5">
                                        <p
                                            className={cn(
                                                'flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-medium',
                                                voided &&
                                                    'text-muted-foreground line-through',
                                            )}
                                        >
                                            <span>
                                                {t(
                                                    `supplier_orders.methods.${payment.method}`,
                                                )}
                                                {payment.method_note && (
                                                    <>
                                                        {' · '}
                                                        <bdi>
                                                            {
                                                                payment.method_note
                                                            }
                                                        </bdi>
                                                    </>
                                                )}
                                            </span>
                                            {payment.is_advance && (
                                                <StatusBadge variant="info">
                                                    {t(
                                                        'supplier_orders.advance',
                                                    )}
                                                </StatusBadge>
                                            )}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            <DateDisplay
                                                value={payment.paid_on}
                                            />
                                            {payment.paid_by && (
                                                <>
                                                    {' · '}
                                                    {t(
                                                        'supplier_orders.paid_by',
                                                        {
                                                            name: payment
                                                                .paid_by.name,
                                                        },
                                                    )}
                                                </>
                                            )}
                                        </p>
                                        {payment.note && (
                                            <p className="text-sm">
                                                <bdi>{payment.note}</bdi>
                                            </p>
                                        )}
                                        {voided && (
                                            <p className="flex flex-wrap items-center gap-2 pt-1 text-xs text-danger">
                                                <StatusBadge variant="danger">
                                                    {t(
                                                        'supplier_orders.voided',
                                                    )}
                                                </StatusBadge>
                                                <span>
                                                    {payment.voided_at && (
                                                        <DateDisplay
                                                            value={
                                                                payment.voided_at
                                                            }
                                                        />
                                                    )}
                                                    {payment.voided_by && (
                                                        <>
                                                            {' · '}
                                                            <bdi>
                                                                {
                                                                    payment
                                                                        .voided_by
                                                                        .name
                                                                }
                                                            </bdi>
                                                        </>
                                                    )}
                                                </span>
                                                {payment.void_reason && (
                                                    <bdi className="basis-full">
                                                        {payment.void_reason}
                                                    </bdi>
                                                )}
                                            </p>
                                        )}
                                    </div>
                                    <p
                                        className={cn(
                                            'shrink-0 pt-0.5 font-semibold',
                                            voided &&
                                                'text-muted-foreground line-through',
                                        )}
                                    >
                                        <Money amount={payment.amount} />
                                    </p>
                                    {can('cash_box.view') && (
                                        <Button
                                            variant="ghost"
                                            size="icon-sm"
                                            className="shrink-0"
                                            asChild
                                        >
                                            <a
                                                href={cashVoucher.url({
                                                    kind: 'supplier-payment',
                                                    record: payment.id,
                                                })}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <Printer aria-hidden="true" />
                                                <span className="sr-only">
                                                    {t(
                                                        'cash_box.print_voucher',
                                                    )}
                                                </span>
                                            </a>
                                        </Button>
                                    )}
                                    {!voided &&
                                        can('supplier_orders.update') && (
                                            <DropdownMenu modal={false}>
                                                <DropdownMenuTrigger asChild>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon-sm"
                                                        className="shrink-0"
                                                    >
                                                        <MoreHorizontal aria-hidden="true" />
                                                        <span className="sr-only">
                                                            {t(
                                                                'supplier_orders.payment_actions',
                                                                {
                                                                    amount: formatMoney(
                                                                        payment.amount,
                                                                    ),
                                                                },
                                                            )}
                                                        </span>
                                                    </Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent
                                                    align="end"
                                                    className="min-w-44"
                                                >
                                                    <DropdownMenuItem
                                                        variant="destructive"
                                                        onSelect={() =>
                                                            setVoiding(payment)
                                                        }
                                                    >
                                                        <Ban aria-hidden="true" />
                                                        {t(
                                                            'supplier_orders.void',
                                                        )}
                                                    </DropdownMenuItem>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        )}
                                </li>
                            );
                        })}
                    </ul>
                )}
            </Section>

            <RecordSupplierPaymentDialog
                supplierId={supplierId}
                balance={summary.balance}
                open={recording}
                onClose={() => setRecording(false)}
            />
            <VoidSupplierPaymentDialog
                payment={voiding}
                onClose={() => setVoiding(null)}
            />
        </div>
    );
}
