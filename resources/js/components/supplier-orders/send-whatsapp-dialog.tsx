import { router } from '@inertiajs/react';
import { FileDown, MessageCircle } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';
import { supplierOrder as printSupplierOrder } from '@/routes/print';
import { sent } from '@/routes/supplier-orders';

type SendWhatsAppDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    orderId: number;
    /** The wa.me link with the message already written. */
    url: string;
    /** Whether the viewer may record it as sent. */
    canConfirm: boolean;
};

/**
 * Sending is free and by hand: download the PDF, open WhatsApp with the message
 * written, attach the file there, then confirm that it was sent. Nothing is
 * recorded until it is confirmed.
 */
export function SendWhatsAppDialog({
    open,
    onOpenChange,
    orderId,
    url,
    canConfirm,
}: SendWhatsAppDialogProps) {
    const { t } = useTranslation();
    const [busy, setBusy] = useState(false);

    const confirm = (): void => {
        router.post(
            sent.url(orderId),
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => onOpenChange(false),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {t('supplier_orders.whatsapp.send')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('supplier_orders.whatsapp.steps')}
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-3">
                    <Button asChild variant="outline">
                        <a
                            href={printSupplierOrder.url(orderId, {
                                query: { format: 'pdf', download: 1 },
                            })}
                            download
                        >
                            <FileDown aria-hidden="true" />
                            {t('supplier_orders.whatsapp.download_pdf')}
                        </a>
                    </Button>
                    <Button asChild>
                        <a href={url} target="_blank" rel="noopener noreferrer">
                            <MessageCircle aria-hidden="true" />
                            {t('supplier_orders.whatsapp.open')}
                        </a>
                    </Button>
                </div>

                {canConfirm && (
                    <DialogFooter className="items-center gap-3 border-t pt-4">
                        <p className="me-auto text-sm font-medium">
                            {t('supplier_orders.whatsapp.did_you_send')}
                        </p>
                        <Button
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            {t('supplier_orders.whatsapp.not_yet')}
                        </Button>
                        <Button disabled={busy} onClick={confirm}>
                            {t('supplier_orders.whatsapp.yes_sent')}
                        </Button>
                    </DialogFooter>
                )}
            </DialogContent>
        </Dialog>
    );
}
