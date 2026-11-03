import type { ReactNode } from 'react';
import { useState } from 'react';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/hooks/use-translation';

type ConfirmDialogProps = {
    /** The element that opens the dialog (rendered via `asChild`). */
    trigger?: ReactNode;
    open?: boolean;
    onOpenChange?: (open: boolean) => void;
    title: string;
    description?: ReactNode;
    confirmLabel?: string;
    cancelLabel?: string;
    /** `destructive` styles the confirm button for irreversible actions. */
    variant?: 'default' | 'destructive';
    /** May return a promise; the dialog shows a spinner and closes once it settles. */
    onConfirm: () => void | Promise<void>;
};

/**
 * Asks for confirmation before a consequential action, such as archiving a
 * preform or deleting a record.
 */
export function ConfirmDialog({
    trigger,
    open,
    onOpenChange,
    title,
    description,
    confirmLabel,
    cancelLabel,
    variant = 'default',
    onConfirm,
}: ConfirmDialogProps) {
    const { t } = useTranslation();
    const [internalOpen, setInternalOpen] = useState(false);
    const [isConfirming, setIsConfirming] = useState(false);

    const isOpen = open ?? internalOpen;

    const setOpen = (value: boolean): void => {
        setInternalOpen(value);
        onOpenChange?.(value);
    };

    const handleConfirm = async (): Promise<void> => {
        setIsConfirming(true);

        try {
            await onConfirm();
            setOpen(false);
        } finally {
            setIsConfirming(false);
        }
    };

    return (
        <AlertDialog
            open={isOpen}
            onOpenChange={(value) => !isConfirming && setOpen(value)}
        >
            {trigger && (
                <AlertDialogTrigger asChild>{trigger}</AlertDialogTrigger>
            )}
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{title}</AlertDialogTitle>
                    {description && (
                        <AlertDialogDescription>
                            {description}
                        </AlertDialogDescription>
                    )}
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel disabled={isConfirming}>
                        {cancelLabel ?? t('common.cancel')}
                    </AlertDialogCancel>
                    <Button
                        type="button"
                        variant={variant}
                        disabled={isConfirming}
                        onClick={() => void handleConfirm()}
                    >
                        {isConfirming && <Spinner />}
                        {confirmLabel ?? t('common.confirm')}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
