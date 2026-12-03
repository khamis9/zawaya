import { Link } from '@inertiajs/react';
import { PackageSearch, Plus } from 'lucide-react';
import { useState } from 'react';
import { DateDisplay } from '@/components/date-display';
import { EmptyState } from '@/components/empty-state';
import { Money } from '@/components/money';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { show } from '@/routes/supplier-orders';
import type { Supplier, SupplierOrder } from '@/types';
import { SupplierOrderSheet } from './supplier-order-sheet';
import { SentBadge } from './sent-badge';
import { SupplierOrderStatusBadge } from './supplier-order-status-badge';

/**
 * The orders placed with one supplier, newest first, with a shortcut to place
 * another one (the supplier is already chosen).
 */
export function SupplierOrdersTab({
    supplier,
    orders,
}: {
    supplier: Supplier;
    orders: SupplierOrder[];
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [adding, setAdding] = useState(false);
    const canCreate =
        can('supplier_orders.create') &&
        supplier.deleted_at === null &&
        supplier.is_active;

    return (
        <section className="space-y-4 rounded-xl border bg-card p-4 shadow-soft sm:p-6">
            {canCreate && (
                <div>
                    <Button variant="outline" onClick={() => setAdding(true)}>
                        <Plus aria-hidden="true" />
                        {t('supplier_orders.new')}
                    </Button>
                </div>
            )}

            {orders.length === 0 ? (
                <EmptyState
                    variant="plain"
                    icon={PackageSearch}
                    title={t('supplier_orders.empty_for_supplier')}
                    className="py-8"
                />
            ) : (
                <ul className="divide-y">
                    {orders.map((order) => (
                        <li
                            key={order.id}
                            className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3 first:pt-0 last:pb-0"
                        >
                            <div className="min-w-48 flex-1">
                                <Link
                                    href={show(order.id)}
                                    className="touch-hitbox font-medium text-foreground tabular underline-offset-4 hover:underline"
                                >
                                    {order.number}
                                </Link>
                                <p className="text-xs text-muted-foreground">
                                    <DateDisplay value={order.ordered_on} />
                                    {order.customer && (
                                        <>
                                            {' · '}
                                            <bdi>{order.customer.name}</bdi>
                                        </>
                                    )}
                                </p>
                                {order.details && (
                                    <p className="line-clamp-2 text-sm text-muted-foreground">
                                        <bdi>{order.details}</bdi>
                                    </p>
                                )}
                            </div>
                            <SupplierOrderStatusBadge status={order.status} />
                            {order.status !== 'cancelled' && (
                                <SentBadge sentOn={order.sent_at} />
                            )}
                            <Money
                                amount={order.total}
                                className="font-semibold"
                            />
                        </li>
                    ))}
                </ul>
            )}

            {canCreate && (
                <SupplierOrderSheet
                    open={adding}
                    onOpenChange={setAdding}
                    supplier={{ id: supplier.id, name: supplier.name }}
                />
            )}
        </section>
    );
}
