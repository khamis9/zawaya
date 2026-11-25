import { Link } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import { useState } from 'react';
import { NotificationItem } from '@/components/notifications/notification-item';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Skeleton } from '@/components/ui/skeleton';
import { useNotifications } from '@/hooks/use-notifications';
import { useTranslation } from '@/hooks/use-translation';
import { index as notificationsIndex } from '@/routes/notifications';

/**
 * The top bar's bell: unread count, the latest notifications, mark all as
 * read and a link to the full list.
 */
export function NotificationBell() {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const { unread, items, loading, markRead, markAllRead, canMarkRead } =
        useNotifications(open);
    const badge = unread > 9 ? '9+' : String(unread);

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    className="relative text-muted-foreground hover:text-foreground"
                    data-test="notification-bell"
                >
                    <Bell aria-hidden="true" />
                    {unread > 0 && (
                        <span
                            aria-hidden="true"
                            data-test="notification-count"
                            className="absolute -end-0.5 -top-0.5 flex h-4.5 min-w-4.5 items-center justify-center rounded-full bg-primary px-1 text-[0.625rem] leading-none font-semibold text-primary-foreground tabular ring-2 ring-background"
                        >
                            {badge}
                        </span>
                    )}
                    <span className="sr-only">
                        {unread > 0
                            ? t('notifications.bell_unread', { count: unread })
                            : t('notifications.bell')}
                    </span>
                </Button>
            </PopoverTrigger>
            <PopoverContent
                align="end"
                className="flex w-[min(24rem,calc(100vw-2rem))] flex-col p-0"
            >
                <div className="flex items-center justify-between gap-3 border-b border-border/70 px-4 py-3">
                    <h2 className="text-sm font-semibold">
                        {t('notifications.title')}
                    </h2>
                    {unread > 0 && canMarkRead && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="-me-2 h-8 text-caramel-ink"
                            onClick={() => void markAllRead()}
                        >
                            <CheckCheck aria-hidden="true" />
                            {t('notifications.mark_all_read')}
                        </Button>
                    )}
                </div>

                <div className="max-h-[min(28rem,70vh)] overflow-y-auto p-1.5">
                    {items === null && loading ? (
                        <div className="space-y-2 p-2" aria-busy="true">
                            {[0, 1, 2].map((row) => (
                                <div key={row} className="flex gap-3">
                                    <Skeleton className="size-8 rounded-full" />
                                    <div className="flex-1 space-y-1.5">
                                        <Skeleton className="h-4 w-full" />
                                        <Skeleton className="h-3 w-24" />
                                    </div>
                                </div>
                            ))}
                        </div>
                    ) : items && items.length > 0 ? (
                        <ul>
                            {items.map((notification) => (
                                <li key={notification.id}>
                                    <NotificationItem
                                        notification={notification}
                                        onRead={markRead}
                                        onNavigate={() => setOpen(false)}
                                    />
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <div className="flex flex-col items-center gap-2 px-6 py-10 text-center">
                            <span className="flex size-10 items-center justify-center rounded-full bg-caramel-soft text-caramel-ink">
                                <Bell aria-hidden="true" className="size-5" />
                            </span>
                            <p className="text-sm text-muted-foreground">
                                {t('notifications.empty')}
                            </p>
                        </div>
                    )}
                </div>

                <div className="border-t border-border/70 p-1.5">
                    <Button
                        asChild
                        variant="ghost"
                        className="w-full text-caramel-ink"
                    >
                        <Link
                            href={notificationsIndex()}
                            onClick={() => setOpen(false)}
                        >
                            {t('notifications.see_all')}
                        </Link>
                    </Button>
                </div>
            </PopoverContent>
        </Popover>
    );
}
