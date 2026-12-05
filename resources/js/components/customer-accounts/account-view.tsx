import { Link } from '@inertiajs/react';
import {
    ArrowRightLeft,
    BookOpen,
    HandCoins,
    Pencil,
    Plus,
    Wallet,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { DateDisplay } from '@/components/date-display';
import { Money } from '@/components/money';
import { NotSet } from '@/components/not-set';
import { PrintMenu } from '@/components/print-menu';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { UndoIcon } from '@/components/undo-icon';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { formatMoney, todayIsoDate } from '@/lib/format';
import { toCents } from '@/lib/preforms';
import { cn } from '@/lib/utils';
import { show as preformShow } from '@/routes/preforms';
import { customerStatement } from '@/routes/print';
import type { AccountPreform, CustomerAccount, LedgerEntry } from '@/types';
import { AccountPaymentDialog } from './account-payment-dialog';
import {
    NextPaymentDialog,
    RecordPaymentDialog,
    RefundDialog,
    TransferDialog,
} from './payment-dialogs';
import { PaymentsList } from './payments-list';

/** A ledger entry in words, with the same keys as the printed statement. */
export function useLedgerDescription(): (entry: LedgerEntry) => string {
    const { t } = useTranslation();

    return (entry) => {
        const number = `#${entry.preform_number}`;

        switch (entry.type) {
            case 'preform_created':
                return t('customer_accounts.ledger.preform_created', {
                    number,
                });
            case 'preform_cancelled':
                return t('customer_accounts.ledger.preform_cancelled', {
                    number,
                });
            case 'refund':
                return t('customer_accounts.ledger.refund', { number });
            case 'transfer':
                return t('customer_accounts.ledger.transfer', {
                    amount: formatMoney(entry.amount),
                    from: number,
                    to: `#${entry.other_number ?? ''}`,
                });
            default: {
                const text = t(
                    entry.kind === 'first_payment'
                        ? 'customer_accounts.ledger.first_payment'
                        : 'customer_accounts.ledger.installment',
                    { number },
                );

                return entry.method
                    ? `${text} · ${t(`preforms.methods.${entry.method}`)}`
                    : text;
            }
        }
    };
}

export function Figure({
    label,
    amount,
    emphasis = false,
    hint,
    className,
}: {
    label: string;
    amount: string;
    emphasis?: boolean;
    hint?: ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn('flex flex-col gap-1 bg-card p-4 sm:p-5', className)}
        >
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd>
                <Money
                    amount={amount}
                    className={cn(
                        'block font-heading text-2xl leading-tight font-semibold',
                        emphasis && 'text-caramel-ink',
                    )}
                />
                {hint && (
                    <span className="mt-1 block text-xs text-muted-foreground">
                        {hint}
                    </span>
                )}
            </dd>
        </div>
    );
}

export function Section({
    title,
    action,
    children,
}: {
    title: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="space-y-4 rounded-xl border bg-card p-4 shadow-soft sm:p-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-sm font-semibold">{title}</h2>
                {action}
            </div>
            {children}
        </section>
    );
}

/**
 * A customer's account: what they ordered, paid and still owe; each preform;
 * the ledger in date order with its running balance (like the paper form);
 * and the payments, with recording, voiding, refunds and moves.
 */
export function AccountView({
    customerId,
    account,
}: {
    customerId: number;
    account: CustomerAccount;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const describe = useLedgerDescription();
    const [recording, setRecording] = useState(false);
    const [payingOnAccount, setPayingOnAccount] = useState(false);
    const [refunding, setRefunding] = useState<AccountPreform | null>(null);
    const [moving, setMoving] = useState<AccountPreform | null>(null);
    const [schedulingNext, setSchedulingNext] = useState<AccountPreform | null>(
        null,
    );

    const { summary } = account;
    const payable = account.preforms.filter(
        (preform) => preform.accepts_payments && toCents(preform.remaining) > 0,
    );
    const hasHeld = toCents(summary.held) > 0;
    const canManage = can('customer_accounts.update');

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-center gap-2">
                {can('customer_accounts.create') && payable.length > 0 && (
                    <>
                        <Button onClick={() => setRecording(true)}>
                            <Plus aria-hidden="true" />
                            {t('payments.record')}
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setPayingOnAccount(true)}
                        >
                            <Wallet aria-hidden="true" />
                            {t('payments.on_account_action')}
                        </Button>
                    </>
                )}
                <PrintMenu
                    actions={[
                        {
                            label: t('customer_accounts.print_statement'),
                            url: (query) =>
                                customerStatement.url(customerId, { query }),
                        },
                    ]}
                />
            </div>

            <dl
                className={cn(
                    'grid grid-cols-2 gap-px overflow-hidden rounded-xl border bg-border shadow-soft',
                    hasHeld ? 'lg:grid-cols-4' : 'lg:grid-cols-3',
                )}
            >
                <Figure
                    label={t('customer_accounts.ordered')}
                    amount={summary.ordered}
                />
                <Figure label={t('fields.paid')} amount={summary.paid} />
                <Figure
                    label={t('fields.remaining')}
                    amount={summary.remaining}
                    emphasis
                    // Three figures on two columns: the remaining takes the whole row.
                    className={cn(!hasHeld && 'col-span-2 lg:col-span-1')}
                    hint={
                        toCents(summary.remaining) < 0 &&
                        t('customer_accounts.credit_hint')
                    }
                />
                {hasHeld && (
                    <Figure
                        label={t('customer_accounts.held')}
                        amount={summary.held}
                        hint={t('customer_accounts.held_hint')}
                    />
                )}
            </dl>

            <Section title={t('customer_accounts.preforms')}>
                <ul className="divide-y">
                    {account.preforms.map((preform) => (
                        <li
                            key={preform.id}
                            className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3 first:pt-0 last:pb-0"
                        >
                            <div className="min-w-36 flex-1">
                                <Link
                                    href={preformShow(preform.id)}
                                    className="touch-hitbox font-medium text-caramel-ink tabular underline-offset-4 hover:underline"
                                >
                                    {t('preforms.singular')} #{preform.number}
                                </Link>
                                <p className="text-xs text-muted-foreground">
                                    <DateDisplay value={preform.order_date} />
                                </p>
                            </div>
                            <StatusBadge status={preform.status} />
                            <dl className="grid grid-cols-3 gap-x-4 text-end text-sm sm:min-w-80">
                                <div>
                                    <dt className="text-xs text-muted-foreground">
                                        {t('fields.total')}
                                    </dt>
                                    <dd>
                                        <Money
                                            amount={
                                                preform.status === 'cancelled'
                                                    ? '0'
                                                    : preform.total
                                            }
                                        />
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs text-muted-foreground">
                                        {t('fields.paid')}
                                    </dt>
                                    <dd>
                                        <Money amount={preform.paid} />
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs text-muted-foreground">
                                        {t('fields.remaining')}
                                    </dt>
                                    <dd>
                                        <Money
                                            amount={preform.remaining}
                                            className="font-semibold"
                                        />
                                    </dd>
                                </div>
                            </dl>
                            {preform.accepts_payments &&
                                (toCents(preform.remaining) > 0 ||
                                    preform.next_payment_on) && (
                                    <p className="flex w-full flex-wrap items-center gap-x-2 text-sm text-muted-foreground">
                                        <span>
                                            {t('fields.next_payment_date')}:
                                        </span>
                                        {preform.next_payment_on ? (
                                            <DateDisplay
                                                value={preform.next_payment_on}
                                                className={cn(
                                                    'font-medium',
                                                    preform.next_payment_on <
                                                        todayIsoDate() &&
                                                        toCents(
                                                            preform.remaining,
                                                        ) > 0
                                                        ? 'text-danger'
                                                        : 'text-foreground',
                                                )}
                                            />
                                        ) : (
                                            <NotSet />
                                        )}
                                        {canManage && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    setSchedulingNext(preform)
                                                }
                                            >
                                                <Pencil aria-hidden="true" />
                                                {t('common.edit')}
                                            </Button>
                                        )}
                                    </p>
                                )}
                            {toCents(preform.held) > 0 && (
                                <div className="flex w-full flex-wrap items-center gap-2 rounded-lg border border-warning/25 bg-warning-soft px-3 py-2 text-sm text-warning">
                                    <HandCoins
                                        aria-hidden="true"
                                        className="size-4 shrink-0"
                                    />
                                    <span className="min-w-0 flex-1 basis-48 font-medium">
                                        {t(
                                            'customer_accounts.paid_on_cancelled',
                                            {
                                                amount: formatMoney(
                                                    preform.held,
                                                ),
                                            },
                                        )}
                                    </span>
                                    {canManage && (
                                        <span className="flex flex-wrap gap-2">
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setRefunding(preform)
                                                }
                                            >
                                                <UndoIcon aria-hidden="true" />
                                                {t('payments.refund')}
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setMoving(preform)
                                                }
                                            >
                                                <ArrowRightLeft aria-hidden="true" />
                                                {t('payments.move')}
                                            </Button>
                                        </span>
                                    )}
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            </Section>

            <Section title={t('customer_accounts.ledger.title')}>
                <div className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
                    <table className="w-full min-w-[34rem] text-sm">
                        <thead>
                            <tr className="border-b text-xs text-muted-foreground">
                                <th className="py-2 pe-3 text-start font-medium">
                                    {t('fields.date')}
                                </th>
                                <th className="py-2 pe-3 text-start font-medium">
                                    {t('customer_accounts.ledger.description')}
                                </th>
                                <th className="py-2 pe-3 text-end font-medium">
                                    {t('customer_accounts.ledger.charge')}
                                </th>
                                <th className="py-2 pe-3 text-end font-medium">
                                    {t('customer_accounts.ledger.payment')}
                                </th>
                                <th className="py-2 text-end font-medium">
                                    {t('customer_accounts.ledger.balance')}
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
                                        {t('customer_accounts.ledger.empty')}
                                    </td>
                                </tr>
                            )}
                            {account.entries.map((entry, index) => (
                                <tr
                                    key={`${entry.type}-${entry.payment_id ?? entry.preform_id}-${index}`}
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
                                                {t('payments.voided')}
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

            <Section title={t('preforms.payments')}>
                <PaymentsList
                    payments={account.payments}
                    showPreform
                    emptyTitle={t('customer_accounts.no_payments')}
                />
            </Section>

            <RecordPaymentDialog
                open={recording}
                onClose={() => setRecording(false)}
                preforms={payable}
            />
            <AccountPaymentDialog
                open={payingOnAccount}
                onClose={() => setPayingOnAccount(false)}
                customerId={customerId}
                preforms={payable}
            />
            <NextPaymentDialog
                preform={schedulingNext}
                onClose={() => setSchedulingNext(null)}
            />
            <RefundDialog
                preform={refunding}
                onClose={() => setRefunding(null)}
            />
            <TransferDialog
                preform={moving}
                targets={account.preforms.filter(
                    (preform) =>
                        preform.accepts_payments && preform.id !== moving?.id,
                )}
                onClose={() => setMoving(null)}
            />
        </div>
    );
}
