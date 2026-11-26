import { Head, Link, router, usePage } from '@inertiajs/react';
import { Bell, CheckCheck, ChevronLeft, ChevronRight } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { NotificationItem } from '@/components/notifications/notification-item';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { postJson } from '@/lib/http';
import type { AppNotification } from '@/lib/notifications';
import { cn } from '@/lib/utils';
import { index, read, readAll } from '@/routes/notifications';
import type { Paginated } from '@/types';

type Props = {
    notifications: Paginated<AppNotification>;
    filter: 'all' | 'unread';
    unread: number;
};

export default function NotificationsIndex({
    notifications,
    filter,
    unread,
}: Props) {
    const { t } = useTranslation();
    // Read-only while impersonating: unread stays unread for its owner.
    const canMarkRead = !usePage().props.impersonation;
    const reload = () => router.reload({ only: ['notifications', 'unread'] });

    const markRead = async (id: string) => {
        if (!canMarkRead) {
            return;
        }

        await postJson(read.url(id), {}).catch(() => null);
        reload();
    };

    const tabs = [
        { value: 'all', label: t('notifications.filter_all') },
        {
            value: 'unread',
            label: t('notifications.filter_unread', { count: unread }),
        },
    ] as const;

    return (
        <>
            <Head title={t('notifications.title')} />

            <PageContainer className="max-w-3xl">
                <PageHeader
                    title={t('notifications.title')}
                    description={t('notifications.description')}
                    actions={
                        unread > 0 && canMarkRead ? (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        readAll.url(),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <CheckCheck aria-hidden="true" />
                                {t('notifications.mark_all_read')}
                            </Button>
                        ) : undefined
                    }
                />

                <nav
                    aria-label={t('notifications.title')}
                    className="flex gap-1 rounded-lg bg-muted p-1 sm:w-fit"
                >
                    {tabs.map((tab) => (
                        <Link
                            key={tab.value}
                            href={index({
                                query:
                                    tab.value === 'unread'
                                        ? { filter: 'unread' }
                                        : {},
                            })}
                            preserveScroll
                            aria-current={
                                filter === tab.value ? 'page' : undefined
                            }
                            className={cn(
                                'flex flex-1 items-center justify-center rounded-md px-3 py-1.5 text-center text-sm font-medium transition-colors duration-150 sm:flex-none pointer-coarse:min-h-11 pointer-coarse:py-2.5',
                                filter === tab.value
                                    ? 'bg-card text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {tab.label}
                        </Link>
                    ))}
                </nav>

                {notifications.data.length === 0 ? (
                    <EmptyState
                        icon={Bell}
                        title={
                            filter === 'unread'
                                ? t('notifications.empty_unread')
                                : t('notifications.empty')
                        }
                        description={t('notifications.empty_description')}
                    />
                ) : (
                    <ul className="divide-y divide-border/70 rounded-xl border border-border bg-card p-1.5">
                        {notifications.data.map((notification) => (
                            <li key={notification.id} className="py-0.5">
                                <NotificationItem
                                    notification={notification}
                                    onRead={markRead}
                                />
                            </li>
                        ))}
                    </ul>
                )}

                {notifications.meta.last_page > 1 && (
                    <div className="flex items-center justify-between gap-3">
                        <Button
                            asChild={notifications.links.prev !== null}
                            variant="outline"
                            disabled={notifications.links.prev === null}
                        >
                            {notifications.links.prev !== null ? (
                                <Link
                                    href={notifications.links.prev}
                                    preserveScroll
                                >
                                    <ChevronLeft
                                        aria-hidden="true"
                                        className="rtl:-scale-x-100"
                                    />
                                    {t('notifications.newer')}
                                </Link>
                            ) : (
                                <span>
                                    <ChevronLeft
                                        aria-hidden="true"
                                        className="rtl:-scale-x-100"
                                    />
                                    {t('notifications.newer')}
                                </span>
                            )}
                        </Button>
                        <span className="text-sm text-muted-foreground tabular">
                            {t('notifications.page_of', {
                                page: notifications.meta.current_page,
                                pages: notifications.meta.last_page,
                            })}
                        </span>
                        <Button
                            asChild={notifications.links.next !== null}
                            variant="outline"
                            disabled={notifications.links.next === null}
                        >
                            {notifications.links.next !== null ? (
                                <Link
                                    href={notifications.links.next}
                                    preserveScroll
                                >
                                    {t('notifications.older')}
                                    <ChevronRight
                                        aria-hidden="true"
                                        className="rtl:-scale-x-100"
                                    />
                                </Link>
                            ) : (
                                <span>
                                    {t('notifications.older')}
                                    <ChevronRight
                                        aria-hidden="true"
                                        className="rtl:-scale-x-100"
                                    />
                                </span>
                            )}
                        </Button>
                    </div>
                )}
            </PageContainer>
        </>
    );
}
