import { router } from '@inertiajs/react';
import { ArrowUpRight, Truck, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { CatalogImage } from '@/components/images/catalog-image';
import { DateDisplay } from '@/components/date-display';
import { Money } from '@/components/money';
import { MaintenanceStatusBadge } from '@/components/maintenance/maintenance-status-badge';
import { ProductionOrderStatusBadge } from '@/components/production-orders/production-order-status-badge';
import { StatusBadge } from '@/components/status-badge';
import type { DocumentStatus } from '@/components/status-badge';
import {
    Command,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useCatalog } from '@/hooks/use-catalog';
import { useGlobalSearch } from '@/hooks/use-global-search';
import { useTranslation } from '@/hooks/use-translation';
import { modules } from '@/lib/navigation';
import type {
    MaintenanceStatus,
    ProductionOrderStatus,
    SearchGroup,
    SearchItem,
} from '@/types';

type SearchPaletteProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

/**
 * The pieces of a row's second line, joined by a dot. Only the first piece
 * (a name or phone) may be cut; dates and amounts keep their width and the
 * line wraps when a phone is too narrow for all of them.
 */
function Line({ children }: { children: ReactNode[] }) {
    const parts = children.filter(Boolean);

    return (
        <span className="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-muted-foreground">
            {parts.map((part, index) => (
                <span
                    key={index}
                    className="flex shrink-0 items-center gap-1.5 whitespace-nowrap first:max-w-full first:min-w-0 first:shrink first:truncate"
                >
                    {index > 0 && <span aria-hidden="true">·</span>}
                    {part}
                </span>
            ))}
        </span>
    );
}

/** What is said about a match besides its title: who, where, when. */
function describe(
    group: SearchGroup['key'],
    item: SearchItem,
    t: ReturnType<typeof useTranslation>['t'],
    categoryName: (key: string) => string,
) {
    const phone = item.phone ? (
        <span dir="ltr" className="tabular">
            {item.phone}
        </span>
    ) : null;
    const subtitle = item.subtitle ? (
        <bdi className="truncate">{item.subtitle}</bdi>
    ) : null;

    switch (group) {
        case 'preforms':
            return (
                <Line>
                    {[
                        subtitle,
                        item.date ? (
                            <span className="flex items-center gap-1">
                                <Truck aria-hidden="true" className="size-3" />
                                <DateDisplay value={item.date} />
                            </span>
                        ) : null,
                        item.total !== undefined ? (
                            <span>
                                {t('fields.total')}{' '}
                                <Money amount={item.total} />
                            </span>
                        ) : null,
                        item.remaining !== undefined ? (
                            <span>
                                {t('fields.remaining')}{' '}
                                <Money amount={item.remaining} />
                            </span>
                        ) : null,
                    ]}
                </Line>
            );
        case 'production_orders':
            return (
                <Line>
                    {[
                        <span key="n" dir="ltr" className="tabular">
                            #{item.number}
                        </span>,
                        subtitle,
                    ]}
                </Line>
            );
        case 'models':
            return (
                <Line>
                    {[
                        item.category ? categoryName(item.category) : null,
                        item.price ? <Money amount={item.price} /> : null,
                    ]}
                </Line>
            );
        case 'maintenance':
            return (
                <Line>
                    {[
                        subtitle,
                        item.date ? <DateDisplay value={item.date} /> : null,
                    ]}
                </Line>
            );
        default:
            return (
                <Line>
                    {[
                        subtitle,
                        phone,
                        item.balance !== undefined ? (
                            <span>
                                {t('search.balance')}{' '}
                                <Money amount={item.balance} />
                            </span>
                        ) : null,
                    ]}
                </Line>
            );
    }
}

function StatusOf({
    group,
    item,
}: {
    group: SearchGroup['key'];
    item: SearchItem;
}) {
    if (!item.status) {
        return null;
    }

    if (group === 'preforms') {
        return <StatusBadge status={item.status as DocumentStatus} />;
    }

    if (group === 'production_orders') {
        return (
            <ProductionOrderStatusBadge
                status={item.status as ProductionOrderStatus}
            />
        );
    }

    return group === 'maintenance' ? (
        <MaintenanceStatusBadge status={item.status as MaintenanceStatus} />
    ) : null;
}

function ResultRow({
    group,
    item,
}: {
    group: SearchGroup['key'];
    item: SearchItem;
}) {
    const { t } = useTranslation();
    const { categoryName } = useCatalog();
    const Icon = modules[group].icon;

    return (
        <>
            {group === 'models' ? (
                <CatalogImage
                    image={
                        item.photo
                            ? {
                                  id: item.id,
                                  name: item.title,
                                  thumb: item.photo,
                                  medium: item.photo,
                                  original: item.photo,
                              }
                            : null
                    }
                    alt=""
                    className="size-9 shrink-0 rounded-lg"
                />
            ) : (
                <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-caramel-soft text-caramel-ink">
                    <Icon aria-hidden="true" className="size-4" />
                </span>
            )}
            <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span className="truncate text-sm font-medium">
                    {group === 'preforms' ? (
                        <span dir="ltr" className="tabular">
                            {item.title}
                        </span>
                    ) : (
                        <bdi>{item.title}</bdi>
                    )}
                </span>
                {describe(group, item, t, categoryName)}
            </span>
            <span className="shrink-0">
                <StatusOf group={group} item={item} />
            </span>
        </>
    );
}

/**
 * The command palette behind the top bar's search: a dialog with a field, the
 * matches of each module the user can view (a few each), and "See all" into
 * the module's list. Arrows move, Enter opens, Esc closes (cmdk and Radix).
 */
export function SearchPalette({ open, onOpenChange }: SearchPaletteProps) {
    const { t } = useTranslation();
    const [query, setQuery] = useState('');
    const { ready, loading, failed, groups, settled } = useGlobalSearch(query);

    useEffect(() => {
        if (!open) {
            setQuery('');
        }
    }, [open]);

    const go = (url: string): void => {
        onOpenChange(false);
        router.visit(url);
    };

    const status = !ready
        ? t('search.hint')
        : failed
          ? t('search.error')
          : settled && groups.length === 0
            ? t('search.empty', { query: query.trim() })
            : null;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                aria-describedby={undefined}
                showCloseButton={false}
                className="top-[max(1rem,8svh)] translate-y-0 gap-0 overflow-hidden p-0 sm:max-w-xl"
            >
                <DialogTitle className="sr-only">
                    {t('search.label')}
                </DialogTitle>
                <DialogDescription className="sr-only">
                    {t('search.placeholder')}
                </DialogDescription>

                <Command shouldFilter={false} loop className="rounded-2xl">
                    <CommandInput
                        value={query}
                        onValueChange={setQuery}
                        placeholder={t('search.placeholder')}
                        aria-label={t('search.label')}
                        autoFocus
                        trailing={
                            <DialogClose
                                // Compact to look at; the ::after widens the hit area to 44px on touch.
                                className="relative -me-1 inline-flex size-7 shrink-0 items-center justify-center rounded-md text-muted-foreground outline-hidden transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/45 pointer-coarse:after:absolute pointer-coarse:after:-inset-2 pointer-coarse:after:content-['']"
                            >
                                <X aria-hidden="true" className="size-4" />
                                <span className="sr-only">
                                    {t('common.close')}
                                </span>
                            </DialogClose>
                        }
                    />

                    <CommandList className="max-h-[min(26rem,calc(100svh-12rem))]">
                        {status !== null && (
                            <p
                                role="status"
                                className="px-4 py-8 text-center text-sm text-muted-foreground"
                            >
                                {status}
                            </p>
                        )}
                        {ready && loading && groups.length === 0 && (
                            <p
                                role="status"
                                className="flex items-center justify-center gap-2 px-4 py-8 text-sm text-muted-foreground"
                            >
                                <Spinner />
                                {t('common.loading')}
                            </p>
                        )}

                        {groups.map((group) => (
                            <CommandGroup
                                key={group.key}
                                heading={t(modules[group.key].title)}
                                // The answer to the previous term fades while the next is on its way.
                                className={loading ? 'opacity-60' : undefined}
                            >
                                {group.items.map((item) => (
                                    <CommandItem
                                        key={item.id}
                                        value={`${group.key}:${item.id}`}
                                        onSelect={() => go(item.url)}
                                        className="gap-3 py-2"
                                    >
                                        <ResultRow
                                            group={group.key}
                                            item={item}
                                        />
                                    </CommandItem>
                                ))}
                                <CommandItem
                                    value={`${group.key}:see-all`}
                                    onSelect={() => go(group.see_all_url)}
                                    className="text-caramel-ink [&_svg:not([class*='text-'])]:text-caramel-ink"
                                >
                                    <ArrowUpRight
                                        aria-hidden="true"
                                        className="rtl:-scale-x-100"
                                    />
                                    {t('search.see_all', {
                                        module: t(modules[group.key].title),
                                    })}
                                </CommandItem>
                            </CommandGroup>
                        ))}
                    </CommandList>
                </Command>
            </DialogContent>
        </Dialog>
    );
}
