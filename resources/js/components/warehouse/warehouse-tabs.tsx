import { Link } from '@inertiajs/react';
import { Boxes, PackageCheck } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { index as warehouseIndex } from '@/routes/warehouse';
import { index as stockIndex } from '@/routes/warehouse/stock';

/**
 * The warehouse's two tabs: customer orders waiting for delivery, and ready
 * stock. Each tab is its own page (its own list, filters and URL), so they are
 * real links styled like tabs rather than a client-side switch.
 */
export function WarehouseTabs({ current }: { current: 'orders' | 'stock' }) {
    const { t } = useTranslation();

    const tabs = [
        {
            key: 'orders',
            label: t('warehouse.tabs.orders'),
            icon: PackageCheck,
            href: warehouseIndex.url(),
        },
        {
            key: 'stock',
            label: t('warehouse.tabs.stock'),
            icon: Boxes,
            href: stockIndex.url(),
        },
    ] as const;

    return (
        <nav
            aria-label={t('modules.warehouse.title')}
            className="inline-flex w-fit items-center gap-1 rounded-xl bg-muted p-1 text-muted-foreground"
        >
            {tabs.map((tab) => (
                <Link
                    key={tab.key}
                    href={tab.href}
                    prefetch
                    aria-current={current === tab.key ? 'page' : undefined}
                    className={cn(
                        'inline-flex h-8 items-center justify-center gap-1.5 rounded-lg px-3.5 text-sm font-medium whitespace-nowrap transition-[color,background-color,box-shadow] duration-150 outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/45 pointer-coarse:h-11',
                        current === tab.key &&
                            'bg-card text-foreground shadow-soft',
                    )}
                >
                    <tab.icon aria-hidden="true" className="size-4" />
                    {tab.label}
                </Link>
            ))}
        </nav>
    );
}
