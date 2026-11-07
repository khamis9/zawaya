import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

/**
 * The create/edit panel used by every module. It slides in from the inline
 * end. Its content unmounts when closed, so a form inside starts fresh each
 * time it opens.
 */
export function ResourceSheet({
    open,
    onOpenChange,
    size = 'default',
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** `wide` for forms with repeating rows (a model's pieces). */
    size?: 'default' | 'wide';
    children: ReactNode;
}) {
    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side="end"
                className={cn(
                    'w-full gap-0',
                    size === 'wide' ? 'sm:max-w-2xl' : 'sm:max-w-lg',
                )}
            >
                {children}
            </SheetContent>
        </Sheet>
    );
}

type ResourceSheetFormProps = {
    title: string;
    description?: ReactNode;
    /** The `id` of the `<form>` inside, so the footer button submits it. */
    formId: string;
    submitting?: boolean;
    submitLabel?: string;
    /** Shown above the buttons (e.g. a duplicate warning). */
    footerNotice?: ReactNode;
    onCancel: () => void;
    children: ReactNode;
};

/**
 * Header, scrolling fields and a footer whose Cancel and Save stay in view.
 */
export function ResourceSheetForm({
    title,
    description,
    formId,
    submitting = false,
    submitLabel,
    footerNotice,
    onCancel,
    children,
}: ResourceSheetFormProps) {
    const { t } = useTranslation();

    return (
        <>
            <SheetHeader className="border-b px-5 pe-14 pt-5 pb-4 sm:px-6">
                <SheetTitle className="font-heading text-xl">
                    {title}
                </SheetTitle>
                {description && (
                    <SheetDescription>{description}</SheetDescription>
                )}
            </SheetHeader>

            <div className="flex-1 overflow-y-auto overscroll-contain px-5 py-5 sm:px-6">
                {children}
            </div>

            <div className="space-y-3 border-t bg-background px-5 py-4 sm:px-6">
                {footerNotice}
                <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={submitting}
                        onClick={onCancel}
                    >
                        {t('common.cancel')}
                    </Button>
                    <Button type="submit" form={formId} disabled={submitting}>
                        {submitting && <Spinner />}
                        {submitLabel ?? t('common.save')}
                    </Button>
                </div>
            </div>
        </>
    );
}
