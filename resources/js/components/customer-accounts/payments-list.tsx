import { Ban, MoreHorizontal, Printer, Wallet } from 'lucide-react';
import { useState } from 'react';
import { DateDisplay } from '@/components/date-display';
import { EmptyState } from '@/components/empty-state';
import { Money } from '@/components/money';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAuth } from '@/hooks/use-auth';
import { useIsIos } from '@/hooks/use-is-ios';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { paymentReceipt } from '@/routes/print';
import type { Payment } from '@/types';
import { VoidPaymentDialog } from './payment-dialogs';

/** What a payment row is, in words: "Instalment · Cash", "Moved to #7"… */
export function usePaymentLabel(): (payment: Payment) => string {
    const { t } = useTranslation();

    return (payment) => {
        if (payment.kind === 'transfer_out') {
            return t('payments.moved_to', {
                number: `#${payment.related_preform_number ?? ''}`,
            });
        }

        if (payment.kind === 'transfer_in') {
            return t('payments.moved_from', {
                number: `#${payment.related_preform_number ?? ''}`,
            });
        }

        const kind = payment.account_payment_id
            ? t('payments.on_account')
            : t(`preforms.payment_kinds.${payment.kind}`);

        return payment.method
            ? `${kind} · ${t(`preforms.methods.${payment.method}`)}`
            : kind;
    };
}

/** Money out of the preform (a refund, the outgoing half of a transfer). */
export function isOutgoing(payment: Payment): boolean {
    return payment.kind === 'refund' || payment.kind === 'transfer_out';
}

/**
 * Payments of a preform or a customer, newest last or first as given. A
 * voided payment stays, struck through, with who voided it and why. Each row
 * has a menu: print its receipt, void it.
 */
export function PaymentsList({
    payments,
    showPreform = false,
    emptyTitle,
}: {
    payments: Payment[];
    /** Show which preform each payment is on (the customer's account). */
    showPreform?: boolean;
    emptyTitle?: string;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const isIos = useIsIos();
    const label = usePaymentLabel();
    const [voiding, setVoiding] = useState<Payment | null>(null);

    if (payments.length === 0) {
        return (
            <EmptyState
                variant="plain"
                icon={Wallet}
                title={emptyTitle ?? t('preforms.no_payments')}
                className="py-8"
            />
        );
    }

    return (
        <>
            <ul className="divide-y">
                {payments.map((payment) => {
                    const voided = payment.voided_at !== null;
                    const canPrint =
                        payment.has_receipt && can('customer_accounts.view');
                    const canVoid = !voided && can('customer_accounts.update');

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
                                    <span>{label(payment)}</span>
                                    {showPreform && payment.preform_number && (
                                        <span className="font-normal text-muted-foreground tabular">
                                            {t('preforms.singular')} #
                                            {payment.preform_number}
                                        </span>
                                    )}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    <DateDisplay value={payment.paid_on} />
                                    {payment.received_by && (
                                        <>
                                            {' · '}
                                            {t('preforms.received_by', {
                                                name: payment.received_by.name,
                                            })}
                                        </>
                                    )}
                                    {typeof payment.receipt_number ===
                                        'number' && (
                                        <>
                                            {' · '}
                                            <span className="tabular">
                                                {t('payments.receipt_number', {
                                                    number: payment.receipt_number,
                                                })}
                                            </span>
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
                                            {t('payments.voided')}
                                        </StatusBadge>
                                        <span>
                                            {payment.voided_at && (
                                                <DateDisplay
                                                    value={payment.voided_at}
                                                />
                                            )}
                                            {payment.voided_by && (
                                                <>
                                                    {' · '}
                                                    <bdi>
                                                        {payment.voided_by.name}
                                                    </bdi>
                                                </>
                                            )}
                                        </span>
                                        {/* The reason on its own line, so mixed-script text wraps cleanly. */}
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
                                {/* One LTR run, so the minus stays before the amount in Arabic. */}
                                <bdi dir="ltr" className="whitespace-nowrap">
                                    {isOutgoing(payment) && '−'}
                                    <Money amount={payment.amount} />
                                </bdi>
                            </p>
                            {(canPrint || canVoid) && (
                                <DropdownMenu modal={false}>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="icon-sm"
                                            className="shrink-0"
                                        >
                                            <MoreHorizontal aria-hidden="true" />
                                            <span className="sr-only">
                                                {t('payments.actions_for', {
                                                    label: label(payment),
                                                })}
                                            </span>
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        className="min-w-52"
                                    >
                                        {canPrint && (
                                            <DropdownMenuItem asChild>
                                                <a
                                                    href={paymentReceipt.url(
                                                        payment.id,
                                                        {
                                                            query: isIos
                                                                ? {
                                                                      format: 'pdf',
                                                                  }
                                                                : {},
                                                        },
                                                    )}
                                                    target="_blank"
                                                    rel="noopener"
                                                >
                                                    <Printer aria-hidden="true" />
                                                    {t(
                                                        'payments.print_receipt',
                                                    )}
                                                </a>
                                            </DropdownMenuItem>
                                        )}
                                        {canVoid && (
                                            <DropdownMenuItem
                                                variant="destructive"
                                                onSelect={() =>
                                                    setVoiding(payment)
                                                }
                                            >
                                                <Ban aria-hidden="true" />
                                                {t('payments.void')}
                                            </DropdownMenuItem>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                        </li>
                    );
                })}
            </ul>

            <VoidPaymentDialog
                payment={voiding}
                onClose={() => setVoiding(null)}
            />
        </>
    );
}
