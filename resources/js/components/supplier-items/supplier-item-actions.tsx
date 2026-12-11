import { router } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    MoreHorizontal,
    Pencil,
    Store,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { SupplierItemSheet } from '@/components/supplier-items/supplier-item-sheet';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import {
    addToShowroom,
    archive,
    forceDelete,
    restore,
} from '@/routes/supplier-items';
import type { SupplierItem } from '@/types';

/** Edit, archive, restore, (admins, archived items) delete an item, and put it on the showroom floor. */
export function SupplierItemActions({ item }: { item: SupplierItem }) {
    const { t } = useTranslation();
    const { can, hasRole } = useAuth();
    const [editing, setEditing] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const archived = item.archived_at !== null;
    const canEdit = can('supplier_items.update');
    const canArchive = can('supplier_items.delete');
    const canPurge = archived && hasRole('admin');
    const canShowroom = !archived && can('showroom_display.create');

    if (!canEdit && !canArchive && !canPurge && !canShowroom) {
        return null;
    }

    const options = { preserveScroll: true };

    return (
        <>
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label={t('common.actions')}
                    >
                        <MoreHorizontal aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    {canShowroom && (
                        <DropdownMenuItem
                            onSelect={() =>
                                router.post(
                                    addToShowroom.url(item.id),
                                    {},
                                    options,
                                )
                            }
                        >
                            <Store aria-hidden="true" />
                            {t('supplier_items.add_to_showroom')}
                        </DropdownMenuItem>
                    )}
                    {canEdit && (
                        <DropdownMenuItem onSelect={() => setEditing(true)}>
                            <Pencil aria-hidden="true" />
                            {t('common.edit')}
                        </DropdownMenuItem>
                    )}
                    {canArchive && !archived && (
                        <DropdownMenuItem
                            onSelect={() =>
                                router.delete(archive.url(item.id), options)
                            }
                        >
                            <Archive aria-hidden="true" />
                            {t('common.archive')}
                        </DropdownMenuItem>
                    )}
                    {canArchive && archived && (
                        <DropdownMenuItem
                            onSelect={() =>
                                router.put(restore.url(item.id), {}, options)
                            }
                        >
                            <ArchiveRestore aria-hidden="true" />
                            {t('common.restore')}
                        </DropdownMenuItem>
                    )}
                    {canPurge && (
                        <DropdownMenuItem
                            variant="destructive"
                            onSelect={() => setDeleting(true)}
                        >
                            <Trash2 aria-hidden="true" />
                            {t('common.delete_permanently')}
                        </DropdownMenuItem>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            {canEdit && (
                <SupplierItemSheet
                    open={editing}
                    onOpenChange={setEditing}
                    item={item}
                />
            )}
            {canPurge && (
                <ConfirmDialog
                    open={deleting}
                    onOpenChange={setDeleting}
                    title={t('common.delete_title', { name: item.name })}
                    description={t('supplier_items.delete_description')}
                    confirmLabel={t('common.delete_permanently')}
                    variant="destructive"
                    onConfirm={() =>
                        router.delete(forceDelete.url(item.id), options)
                    }
                />
            )}
        </>
    );
}
