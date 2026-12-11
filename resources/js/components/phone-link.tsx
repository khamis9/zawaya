import { MessageCircle, Phone } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import type { PhoneValue } from '@/types';

/**
 * A phone number in its readable form ("03 123 456"), always left to right.
 * `actions` turns it into a call link with call and WhatsApp buttons.
 */
export function PhoneLink({
    phone,
    actions = false,
    className,
}: {
    phone: PhoneValue | null | undefined;
    actions?: boolean;
    className?: string;
}) {
    const { t } = useTranslation();

    // A record rebuilt on the client (e.g. a saved customer known only by id
    // and name) may have no phone: show nothing rather than crash the page.
    if (!phone) {
        return null;
    }

    if (!actions) {
        return (
            <span dir="ltr" className={cn('tabular', className)}>
                {phone.display}
            </span>
        );
    }

    return (
        <span className={cn('inline-flex items-center gap-1', className)}>
            <a
                href={phone.tel}
                dir="ltr"
                className="touch-hitbox me-1 rounded-sm font-medium text-foreground tabular underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/45"
            >
                {phone.display}
            </a>
            <Button asChild variant="ghost" size="icon-sm">
                <a
                    href={phone.tel}
                    aria-label={t('phone.call', { number: phone.display })}
                >
                    <Phone aria-hidden="true" />
                </a>
            </Button>
            <Button asChild variant="ghost" size="icon-sm">
                <a
                    href={phone.whatsapp}
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label={t('phone.whatsapp', {
                        number: phone.display,
                    })}
                >
                    <MessageCircle aria-hidden="true" />
                </a>
            </Button>
        </span>
    );
}
