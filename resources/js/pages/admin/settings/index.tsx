import { Head, router } from '@inertiajs/react';
import {
    Building2,
    Hash,
    MapPin,
    Merge,
    MoreHorizontal,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    AreaNameDialog,
    MergeAreaDialog,
} from '@/components/areas/area-dialogs';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { EmptyState } from '@/components/empty-state';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useTranslation } from '@/hooks/use-translation';
import { formatNumber } from '@/lib/format';
import { destroy } from '@/routes/areas';
import type { Area } from '@/types';

type SettingsIndexProps = {
    areas: Area[];
};

type AreaAction = { type: 'rename' | 'merge' | 'delete'; area: Area } | null;

const column = createDataTableColumnHelper<Area>();

function usageOf(area: Area): number {
    return (area.customers_count ?? 0) + (area.suppliers_count ?? 0);
}

export default function SettingsIndex({ areas }: SettingsIndexProps) {
    const { t } = useTranslation();
    const [adding, setAdding] = useState(false);
    const [action, setAction] = useState<AreaAction>(null);

    const columns = useMemo(
        () =>
            column.columns([
                column.accessor('name', {
                    header: t('fields.area_name'),
                    cell: ({ row }) => (
                        <span className="flex items-center gap-2">
                            <span className="font-medium text-foreground">
                                {row.original.name}
                            </span>
                            {usageOf(row.original) === 0 && (
                                <Badge variant="neutral">
                                    {t('areas.unused')}
                                </Badge>
                            )}
                        </span>
                    ),
                }),
                column.accessor((area) => area.customers_count ?? 0, {
                    id: 'customers',
                    header: t('areas.usage_customers'),
                    cell: ({ getValue }) => formatNumber(getValue()),
                    meta: { align: 'end' },
                }),
                column.accessor((area) => area.suppliers_count ?? 0, {
                    id: 'suppliers',
                    header: t('areas.usage_suppliers'),
                    cell: ({ getValue }) => formatNumber(getValue()),
                    meta: { align: 'end', hideBelow: 'sm' },
                }),
                column.display({
                    id: 'actions',
                    header: () => (
                        <span className="sr-only">{t('common.actions')}</span>
                    ),
                    cell: ({ row }) => {
                        const area = row.original;
                        const inUse = usageOf(area) > 0;

                        return (
                            <DropdownMenu modal={false}>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="ghost" size="icon-sm">
                                        <MoreHorizontal aria-hidden="true" />
                                        <span className="sr-only">
                                            {t('common.actions_for', {
                                                name: area.name,
                                            })}
                                        </span>
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    className="min-w-44"
                                >
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            setAction({ type: 'rename', area })
                                        }
                                    >
                                        <Pencil aria-hidden="true" />
                                        {t('areas.rename')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        disabled={areas.length < 2}
                                        onSelect={() =>
                                            setAction({ type: 'merge', area })
                                        }
                                    >
                                        <Merge aria-hidden="true" />
                                        {t('areas.merge')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        variant="destructive"
                                        disabled={inUse}
                                        onSelect={() =>
                                            setAction({ type: 'delete', area })
                                        }
                                    >
                                        <Trash2 aria-hidden="true" />
                                        {t('common.delete')}
                                    </DropdownMenuItem>
                                    {inUse && (
                                        <p className="max-w-56 px-2.5 pt-1 pb-1.5 text-xs text-muted-foreground">
                                            {t('areas.in_use_hint')}
                                        </p>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        );
                    },
                    meta: { align: 'end', className: 'w-14' },
                }),
            ]),
        [areas.length, t],
    );

    return (
        <>
            <Head title={t('modules.settings.title')} />

            <PageContainer>
                <PageHeader
                    title={t('modules.settings.title')}
                    description={t('modules.settings.description')}
                />

                <Tabs defaultValue="areas" className="gap-6">
                    <div className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
                        <TabsList>
                            <TabsTrigger
                                value="areas"
                                className="flex-none px-3.5"
                            >
                                <MapPin aria-hidden="true" />
                                {t('modules.areas.title')}
                            </TabsTrigger>
                            <TabsTrigger
                                value="business"
                                className="flex-none px-3.5"
                            >
                                <Building2 aria-hidden="true" />
                                {t('system_settings.business')}
                            </TabsTrigger>
                            <TabsTrigger
                                value="numbering"
                                className="flex-none px-3.5"
                            >
                                <Hash aria-hidden="true" />
                                {t('system_settings.numbering')}
                            </TabsTrigger>
                        </TabsList>
                    </div>

                    <TabsContent value="areas" className="space-y-4">
                        <p className="max-w-2xl text-sm text-muted-foreground">
                            {t('areas.description')}
                        </p>
                        <DataTable
                            columns={columns}
                            data={areas}
                            label={t('modules.areas.title')}
                            searchPlaceholder={t('areas.search_placeholder')}
                            pageSize={25}
                            getRowId={(area) => String(area.id)}
                            emptyIcon={MapPin}
                            toolbar={
                                <Button onClick={() => setAdding(true)}>
                                    <Plus aria-hidden="true" />
                                    {t('areas.new')}
                                </Button>
                            }
                        />
                    </TabsContent>

                    {(['business', 'numbering'] as const).map((section) => (
                        <TabsContent key={section} value={section}>
                            <EmptyState
                                icon={section === 'business' ? Building2 : Hash}
                                title={t('modules.coming_soon')}
                                description={t(
                                    'system_settings.section_coming_soon',
                                )}
                                className="py-12"
                            />
                        </TabsContent>
                    ))}
                </Tabs>
            </PageContainer>

            <AreaNameDialog open={adding} onOpenChange={setAdding} />
            <AreaNameDialog
                area={action?.type === 'rename' ? action.area : null}
                open={action?.type === 'rename'}
                onOpenChange={(open) => !open && setAction(null)}
            />
            {action?.type === 'merge' && (
                <MergeAreaDialog
                    area={action.area}
                    areas={areas}
                    open
                    onOpenChange={(open) => !open && setAction(null)}
                />
            )}
            <ConfirmDialog
                open={action?.type === 'delete'}
                onOpenChange={(open) => !open && setAction(null)}
                title={t('areas.delete_title', {
                    name: action?.area.name ?? '',
                })}
                description={t('areas.delete_description')}
                confirmLabel={t('common.delete')}
                variant="destructive"
                onConfirm={() =>
                    new Promise<void>((resolve) => {
                        if (!action) {
                            resolve();

                            return;
                        }

                        router.delete(destroy.url(action.area.id), {
                            preserveScroll: true,
                            preserveState: true,
                            onFinish: () => resolve(),
                        });
                    })
                }
            />
        </>
    );
}
