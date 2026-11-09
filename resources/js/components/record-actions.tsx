import { router } from '@inertiajs/react';
import { Archive, ArchiveRestore, MoreHorizontal, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTranslation } from '@/hooks/use-translation';
import type { RouteDefinition } from '@/wayfinder';

type RecordActionsProps = {
    name: string;
    archived: boolean;
    /** Archive (soft delete); omit when the user may not. */
    archive?: RouteDefinition<'delete'>;
    archiveDescription: string;
    /** The archive action's wording, where "archive" already means something else. */
    archiveLabel?: string;
    archiveTitle?: string;
    restore?: RouteDefinition<'put'>;
    /** Permanent delete of an archived record (admins only). */
    purge?: RouteDefinition<'delete'>;
    purgeDescription?: string;
    /** Extra items at the top of the menu (e.g. "Reset password"). */
    children?: ReactNode;
};

/**
 * The "more" menu on a detail page: archive, restore and delete permanently,
 * each behind a confirmation. Deleting is two-step: archive first, then purge.
 */
export function RecordActions({
    name,
    archived,
    archive,
    archiveDescription,
    archiveLabel,
    archiveTitle,
    restore,
    purge,
    purgeDescription,
    children,
}: RecordActionsProps) {
    const { t } = useTranslation();
    const [confirm, setConfirm] = useState<'archive' | 'purge' | null>(null);

    const send = (route: RouteDefinition<'delete' | 'put'>): Promise<void> =>
        new Promise((resolve) =>
            router.visit(route.url, {
                method: route.method,
                preserveScroll: true,
                onFinish: () => resolve(),
            }),
        );

    const items = [
        !archived && archive && (
            <DropdownMenuItem
                key="archive"
                variant="destructive"
                onSelect={() => setConfirm('archive')}
            >
                <Archive aria-hidden="true" />
                {archiveLabel ?? t('common.archive')}
            </DropdownMenuItem>
        ),
        archived && restore && (
            <DropdownMenuItem key="restore" onSelect={() => void send(restore)}>
                <ArchiveRestore aria-hidden="true" />
                {t('common.restore')}
            </DropdownMenuItem>
        ),
        archived && purge && (
            <DropdownMenuItem
                key="purge"
                variant="destructive"
                onSelect={() => setConfirm('purge')}
            >
                <Trash2 aria-hidden="true" />
                {t('common.delete_permanently')}
            </DropdownMenuItem>
        ),
    ].filter(Boolean);

    if (items.length === 0 && !children) {
        return null;
    }

    return (
        <>
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="icon">
                        <MoreHorizontal aria-hidden="true" />
                        <span className="sr-only">
                            {t('common.actions_for', { name })}
                        </span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="min-w-48">
                    {children}
                    {children && items.length > 0 && <DropdownMenuSeparator />}
                    {items}
                </DropdownMenuContent>
            </DropdownMenu>

            {archive && (
                <ConfirmDialog
                    open={confirm === 'archive'}
                    onOpenChange={(open) => !open && setConfirm(null)}
                    title={archiveTitle ?? t('common.archive_title', { name })}
                    description={archiveDescription}
                    confirmLabel={archiveLabel ?? t('common.archive')}
                    variant="destructive"
                    onConfirm={() => send(archive)}
                />
            )}
            {purge && (
                <ConfirmDialog
                    open={confirm === 'purge'}
                    onOpenChange={(open) => !open && setConfirm(null)}
                    title={t('common.delete_title', { name })}
                    description={purgeDescription}
                    confirmLabel={t('common.delete_permanently')}
                    variant="destructive"
                    onConfirm={() => send(purge)}
                />
            )}
        </>
    );
}
