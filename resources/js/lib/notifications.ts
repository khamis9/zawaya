import type { LucideIcon } from 'lucide-react';
import {
    AlarmClock,
    Ban,
    Bell,
    CalendarRange,
    CircleX,
    Factory,
    PackageCheck,
    PencilLine,
    Truck,
    Wrench,
} from 'lucide-react';
import type { TranslationKey } from '@/lib/i18n';

/**
 * Every kind of notification. Mirrors App\Enums\NotificationType.
 */
export const NOTIFICATION_TYPES = [
    'production_order_sent',
    'production_order_updated',
    'production_order_cancelled',
    'deliveries_tomorrow',
    'deliveries_overdue',
    'supplier_goods_arrived',
    'maintenance_requested',
    'preform_cancelled',
    'weekly_plan_ready',
    'test',
] as const;

export type NotificationType = (typeof NOTIFICATION_TYPES)[number];

/** One bell entry; its text is already in the viewer's language. */
export type AppNotification = {
    id: string;
    type: NotificationType;
    text: string;
    url: string | null;
    read_at: string | null;
    created_at: string;
};

const icons: Record<NotificationType, LucideIcon> = {
    production_order_sent: Factory,
    production_order_updated: PencilLine,
    production_order_cancelled: CircleX,
    deliveries_tomorrow: Truck,
    deliveries_overdue: AlarmClock,
    supplier_goods_arrived: PackageCheck,
    maintenance_requested: Wrench,
    preform_cancelled: Ban,
    weekly_plan_ready: CalendarRange,
    test: Bell,
};

export function notificationIcon(type: string): LucideIcon {
    return icons[type as NotificationType] ?? Bell;
}

/** The name of a type in Settings › Notifications. */
export function notificationTypeLabel(type: NotificationType): TranslationKey {
    return `notifications.types.${type}`;
}

/** What a type is about, under its switch. */
export function notificationTypeHint(type: NotificationType): TranslationKey {
    return `notifications.type_hints.${type}`;
}
