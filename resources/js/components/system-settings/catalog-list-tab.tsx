import { router } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    ArrowDown,
    ArrowUp,
    MoreHorizontal,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useId, useState } from 'react';
import * as z from 'zod';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    ChoiceField,
    SwitchField,
    TextField,
} from '@/components/form/form-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import * as categoryRoutes from '@/routes/admin/settings/categories';
import * as sizeRoutes from '@/routes/admin/settings/sizes';
import type { CatalogLayout, ManagedCategory, ManagedSize } from '@/types';

type Kind = 'categories' | 'sizes';

type Entry = ManagedCategory | ManagedSize;

const routesOf = { categories: categoryRoutes, sizes: sizeRoutes } as const;

const LAYOUTS: CatalogLayout[] = ['living_room', 'bedroom', 'generic'];

const entrySchema = z.object({
    name_ar: z.string().trim().min(1).max(60),
    name_en: z.string().trim().max(60),
    layout: z.enum(['living_room', 'bedroom', 'generic']),
    has_side: z.boolean(),
});

type CatalogListTabProps = {
    kind: Kind;
    entries: Entry[];
    icon: LucideIcon;
};

/**
 * A managed list (product categories or living-room sizes): add, edit the
 * names, put in order, archive and restore, and delete what nothing uses.
 */
export function CatalogListTab({
    kind,
    entries,
    icon: Icon,
}: CatalogListTabProps) {
    const { t, locale } = useTranslation();
    const routes = routesOf[kind];
    const [dialog, setDialog] = useState<{ entry: Entry | null } | null>(null);
    const [deleting, setDeleting] = useState<Entry | null>(null);
    const [busy, setBusy] = useState(false);

    const visit = (
        method: 'put' | 'delete',
        url: string,
        data: { ids?: number[] } = {},
    ): Promise<void> =>
        new Promise((resolve) => {
            const options = {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => {
                    setBusy(false);
                    resolve();
                },
            };

            if (method === 'delete') {
                router.delete(url, options);
            } else {
                router.put(url, data, options);
            }
        });

    const move = (position: number, offset: -1 | 1): void => {
        const ids = entries.map((entry) => entry.id);
        const [moved] = ids.splice(position, 1);
        ids.splice(position + offset, 0, moved);

        void visit('put', routes.reorder.url(), { ids });
    };

    const otherName = (entry: Entry): string | null => {
        const other = locale === 'ar' ? entry.name_en : entry.name_ar;

        return other && other !== entry.name ? other : null;
    };

    return (
        <section className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <p className="max-w-2xl text-sm text-muted-foreground">
                    {t(`lists.${kind}.description`)}
                </p>
                <Button onClick={() => setDialog({ entry: null })}>
                    <Plus aria-hidden="true" />
                    {t(`lists.${kind}.new`)}
                </Button>
            </div>

            <ol className="divide-y rounded-xl border bg-card">
                {entries.map((entry, position) => (
                    <li
                        key={entry.id}
                        className="flex items-center gap-3 px-3 py-2.5"
                    >
                        <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-caramel-soft text-caramel-ink">
                            <Icon className="size-4" aria-hidden="true" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span
                                    className={
                                        entry.archived
                                            ? 'font-medium text-muted-foreground'
                                            : 'font-medium text-foreground'
                                    }
                                >
                                    <bdi>{entry.name}</bdi>
                                </span>
                                {'layout' in entry && (
                                    <Badge variant="outline">
                                        {t(
                                            `production_orders.types.${entry.layout}`,
                                        )}
                                    </Badge>
                                )}
                                {'has_side' in entry && entry.has_side && (
                                    <Badge variant="outline">
                                        {t('lists.has_side_badge')}
                                    </Badge>
                                )}
                                {entry.archived && (
                                    <Badge variant="neutral">
                                        {t('lists.archived')}
                                    </Badge>
                                )}
                                {!entry.archived && !entry.in_use && (
                                    <Badge variant="neutral">
                                        {t('lists.unused')}
                                    </Badge>
                                )}
                            </p>
                            {otherName(entry) && (
                                <p className="text-xs text-muted-foreground">
                                    <bdi>{otherName(entry)}</bdi>
                                </p>
                            )}
                        </div>
                        <div className="flex shrink-0 items-center gap-0.5">
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                disabled={busy || position === 0}
                                onClick={() => move(position, -1)}
                            >
                                <ArrowUp aria-hidden="true" />
                                <span className="sr-only">
                                    {t('common.move_up')}: {entry.name}
                                </span>
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                disabled={
                                    busy || position === entries.length - 1
                                }
                                onClick={() => move(position, 1)}
                            >
                                <ArrowDown aria-hidden="true" />
                                <span className="sr-only">
                                    {t('common.move_down')}: {entry.name}
                                </span>
                            </Button>
                            <DropdownMenu modal={false}>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="ghost" size="icon-sm">
                                        <MoreHorizontal aria-hidden="true" />
                                        <span className="sr-only">
                                            {t('common.actions_for', {
                                                name: entry.name,
                                            })}
                                        </span>
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    className="min-w-44"
                                >
                                    <DropdownMenuItem
                                        onSelect={() => setDialog({ entry })}
                                    >
                                        <Pencil aria-hidden="true" />
                                        {t('lists.edit')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            void visit(
                                                'put',
                                                entry.archived
                                                    ? routes.unarchive.url(
                                                          entry.id,
                                                      )
                                                    : routes.archive.url(
                                                          entry.id,
                                                      ),
                                            )
                                        }
                                    >
                                        {entry.archived ? (
                                            <ArchiveRestore aria-hidden="true" />
                                        ) : (
                                            <Archive aria-hidden="true" />
                                        )}
                                        {entry.archived
                                            ? t('lists.unarchive')
                                            : t('lists.archive')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        variant="destructive"
                                        disabled={entry.in_use}
                                        onSelect={() => setDeleting(entry)}
                                    >
                                        <Trash2 aria-hidden="true" />
                                        {t('common.delete')}
                                    </DropdownMenuItem>
                                    {entry.in_use && (
                                        <p className="max-w-56 px-2.5 pt-1 pb-1.5 text-xs text-muted-foreground">
                                            {t(`lists.${kind}.in_use_hint`)}
                                        </p>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </li>
                ))}
            </ol>

            <EntryDialog
                kind={kind}
                entry={dialog?.entry ?? null}
                open={dialog !== null}
                onOpenChange={(open) => !open && setDialog(null)}
            />
            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title={t(`lists.${kind}.delete_title`, {
                    name: deleting?.name ?? '',
                })}
                description={t(`lists.${kind}.delete_description`)}
                confirmLabel={t('common.delete')}
                variant="destructive"
                onConfirm={() =>
                    deleting
                        ? visit('delete', routes.destroy.url(deleting.id))
                        : Promise.resolve()
                }
            />
        </section>
    );
}

function EntryDialog({
    kind,
    entry,
    open,
    onOpenChange,
}: {
    kind: Kind;
    entry: Entry | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {entry
                            ? t(`lists.${kind}.edit_title`, {
                                  name: entry.name,
                              })
                            : t(`lists.${kind}.add_title`)}
                    </DialogTitle>
                    <DialogDescription className="sr-only">
                        {t(`lists.${kind}.description`)}
                    </DialogDescription>
                </DialogHeader>
                {open && (
                    <EntryForm
                        kind={kind}
                        entry={entry}
                        onDone={() => onOpenChange(false)}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function EntryForm({
    kind,
    entry,
    onDone,
}: {
    kind: Kind;
    entry: Entry | null;
    onDone: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const routes = routesOf[kind];

    const form = useZodForm({
        schema: entrySchema,
        defaultValues: {
            name_ar: entry?.name_ar ?? '',
            name_en: entry?.name_en ?? '',
            layout: entry && 'layout' in entry ? entry.layout : 'generic',
            has_side: entry && 'has_side' in entry ? entry.has_side : false,
        },
    });

    const submit = form.handleSubmit((values) => {
        const payload = {
            name_ar: values.name_ar,
            name_en: values.name_en || null,
            ...(kind === 'categories'
                ? { layout: values.layout }
                : { has_side: values.has_side }),
        };
        const options = {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: () => onDone(),
            onError: (errors: Record<string, string>) =>
                form.setServerErrors(errors),
        };

        if (entry) {
            router.put(routes.update.url(entry.id), payload, options);
        } else {
            router.post(routes.store.url(), payload, options);
        }
    });

    return (
        <>
            <form
                id={formId}
                onSubmit={submit}
                noValidate
                className="grid gap-4"
            >
                <TextField
                    control={form.control}
                    name="name_ar"
                    label={t('fields.name_ar')}
                    dir="rtl"
                    required
                    autoComplete="off"
                    autoFocus
                />
                <TextField
                    control={form.control}
                    name="name_en"
                    label={t('fields.name_en')}
                    description={t('lists.name_en_hint')}
                    dir="ltr"
                    autoComplete="off"
                />
                {kind === 'categories' ? (
                    <ChoiceField
                        control={form.control}
                        name="layout"
                        label={t('fields.layout')}
                        description={t('lists.categories.layout_hint')}
                        required
                        options={LAYOUTS.map((layout) => ({
                            value: layout,
                            label: t(`production_orders.types.${layout}`),
                        }))}
                    />
                ) : (
                    <SwitchField
                        control={form.control}
                        name="has_side"
                        label={t('fields.has_side')}
                        description={t('lists.sizes.has_side_hint')}
                    />
                )}
            </form>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    disabled={submitting}
                    onClick={onDone}
                >
                    {t('common.cancel')}
                </Button>
                <Button type="submit" form={formId} disabled={submitting}>
                    {submitting && <Spinner />}
                    {t('common.save')}
                </Button>
            </DialogFooter>
        </>
    );
}
