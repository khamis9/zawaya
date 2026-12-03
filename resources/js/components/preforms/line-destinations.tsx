import { Link } from '@inertiajs/react';
import { Factory, Truck } from 'lucide-react';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import { show as showProductionOrder } from '@/routes/production-orders';
import { show as showSupplierOrder } from '@/routes/supplier-orders';
import type { LineDestination } from '@/types';

/**
 * Where a preform line went: the factory and/or suppliers, and how far each
 * has got. `compact` is one muted line of text (the showroom orders log).
 */
export function LineDestinations({
    destinations,
    compact = false,
    className,
}: {
    destinations: LineDestination[];
    compact?: boolean;
    className?: string;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();

    if (destinations.length === 0) {
        return null;
    }

    return (
        <ul
            className={cn(
                'flex flex-wrap items-center gap-x-3 gap-y-1',
                compact ? 'text-xs text-muted-foreground' : 'text-sm',
                className,
            )}
        >
            {destinations.map((destination, position) => {
                const Icon = destination.kind === 'factory' ? Factory : Truck;
                const who =
                    destination.supplier ??
                    t(`destinations.${destination.kind}`);
                const state =
                    destination.state === 'sent' && destination.sent_on
                        ? t('destinations.sent_on', {
                              date: formatDate(destination.sent_on),
                          })
                        : t(`destinations.state.${destination.state}`);
                const href =
                    destination.order_id === null
                        ? null
                        : destination.kind === 'factory'
                          ? can('production_orders.view')
                              ? showProductionOrder(destination.order_id)
                              : null
                          : can('supplier_orders.view')
                            ? showSupplierOrder(destination.order_id)
                            : null;

                return (
                    <li
                        key={position}
                        className="inline-flex items-center gap-1"
                    >
                        <Icon
                            aria-hidden="true"
                            className={cn(
                                'size-3.5 shrink-0 text-muted-foreground',
                                destination.kind === 'supplier' &&
                                    'rtl:-scale-x-100',
                            )}
                        />
                        {href && !compact ? (
                            <Link
                                href={href}
                                className="touch-hitbox underline-offset-4 hover:underline"
                            >
                                <bdi>{who}</bdi>
                            </Link>
                        ) : (
                            <bdi>{who}</bdi>
                        )}
                        <span className="text-muted-foreground">{state}</span>
                    </li>
                );
            })}
        </ul>
    );
}
