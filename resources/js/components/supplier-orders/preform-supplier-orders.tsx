import { Link } from '@inertiajs/react';
import { Deferred } from '@inertiajs/react';
import { PackageSearch } from 'lucide-react';
import { Fragment } from 'react';
import { DateDisplay } from '@/components/date-display';
import { EmptyState } from '@/components/empty-state';
import { Skeleton } from '@/components/ui/skeleton';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { listSeparator } from '@/lib/format';
import { show } from '@/routes/supplier-orders';
import type { PreformSupplierOrder } from '@/types';
import { WarehouseStateBadge } from '@/components/warehouse/warehouse-badges';
import { SupplierOrderStatusBadge } from './supplier-order-status-badge';

/**
 * Goods ordered from outside suppliers for a preform: what, from whom, the
 * status and the dates, so sales knows when it arrives. Never shows prices.
 * Each order links to its page only for people who may open supplier orders.
 */
export function PreformSupplierOrders({
    orders,
}: {
    orders: PreformSupplierOrder[] | undefined;
}) {
    const { t, locale } = useTranslation();
    const { can } = useAuth();

    return (
        <section className="space-y-4 rounded-xl border bg-card p-4 shadow-soft sm:p-6">
            <Deferred
                data="supplier_orders"
                fallback={<Skeleton className="h-16 w-full" />}
            >
                {orders && orders.length > 0 ? (
                    <ul className="divide-y">
                        {orders.map((order) => (
                            <li
                                key={order.id}
                                className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3 first:pt-0 last:pb-0"
                            >
                                <div className="min-w-48 flex-1">
                                    <p className="font-medium">
                                        {can('supplier_orders.view') ? (
                                            <Link
                                                href={show(order.id)}
                                                className="touch-hitbox underline-offset-4 hover:underline"
                                            >
                                                <bdi>{order.supplier}</bdi>
                                            </Link>
                                        ) : (
                                            <bdi>{order.supplier}</bdi>
                                        )}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {order.items.map((item, position) => (
                                            <Fragment key={position}>
                                                {position > 0 &&
                                                    listSeparator(locale)}
                                                <bdi>{item}</bdi>
                                            </Fragment>
                                        ))}
                                    </p>
                                </div>
                                <dl className="flex flex-wrap gap-x-6 gap-y-1 text-sm">
                                    <div>
                                        <dt className="text-xs text-muted-foreground">
                                            {t('fields.order_date')}
                                        </dt>
                                        <dd>
                                            <DateDisplay
                                                value={order.ordered_on}
                                            />
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs text-muted-foreground">
                                            {order.received_on
                                                ? t('fields.received_on')
                                                : t(
                                                      'fields.expected_receipt_date',
                                                  )}
                                        </dt>
                                        <dd>
                                            <DateDisplay
                                                value={
                                                    order.received_on ??
                                                    order.expected_on
                                                }
                                            />
                                        </dd>
                                    </div>
                                </dl>
                                <div className="flex flex-wrap items-center gap-1">
                                    <SupplierOrderStatusBadge
                                        status={order.status}
                                    />
                                    {order.status !== 'cancelled' && (
                                        <WarehouseStateBadge
                                            state={order.warehouse_state}
                                        />
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <EmptyState
                        variant="plain"
                        icon={PackageSearch}
                        title={t('supplier_orders.empty_for_preform')}
                        className="py-8"
                    />
                )}
            </Deferred>
        </section>
    );
}
