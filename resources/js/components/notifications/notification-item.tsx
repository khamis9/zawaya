import { router } from '@inertiajs/react';
import { useTranslation } from '@/hooks/use-translation';
import { formatDateTime, formatRelativeTime } from '@/lib/format';
import type { AppNotification } from '@/lib/notifications';
import { notificationIcon } from '@/lib/notifications';
import { cn } from '@/lib/utils';

type NotificationItemProps = {
    notification: AppNotification;
    onRead: (id: string) => Promise<void> | void;
    /** Called before following the link (closes the bell's popover). */
    onNavigate?: () => void;
    className?: string;
};

/**
 * One notification: icon, text, how long ago, and a dot while unread. A click
 * marks it read and opens the record it is about.
 */
export function NotificationItem({
    notification,
    onRead,
    onNavigate,
    className,
}: NotificationItemProps) {
    const { t, locale } = useTranslation();
    const Icon = notificationIcon(notification.type);
    const unread = notification.read_at === null;

    const open = () => {
        if (unread) {
            void onRead(notification.id);
        }

        onNavigate?.();

        if (notification.url) {
            router.visit(notification.url);
        }
    };

    return (
        <button
            type="button"
            onClick={open}
            className={cn(
                'flex w-full items-start gap-3 rounded-lg px-3 py-2.5 text-start transition-colors duration-150 hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/45 focus-visible:outline-none',
                className,
            )}
        >
            <span
                className={cn(
                    'mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full',
                    unread
                        ? 'bg-caramel-soft text-caramel-ink'
                        : 'bg-muted text-muted-foreground',
                )}
            >
                <Icon aria-hidden="true" className="size-4" />
            </span>
            <span className="min-w-0 flex-1">
                <span
                    className={cn(
                        'block text-sm leading-snug',
                        unread
                            ? 'font-medium text-foreground'
                            : 'text-muted-foreground',
                    )}
                    dir="auto"
                >
                    {notification.text}
                </span>
                <time
                    dateTime={notification.created_at}
                    title={formatDateTime(notification.created_at)}
                    className="mt-0.5 block text-xs text-muted-foreground tabular"
                >
                    {formatRelativeTime(notification.created_at, locale)}
                </time>
            </span>
            {unread && (
                <span className="mt-2 size-2 shrink-0 rounded-full bg-primary">
                    <span className="sr-only">{t('notifications.unread')}</span>
                </span>
            )}
        </button>
    );
}
