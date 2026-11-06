import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/hooks/use-translation';
import type { RoleName } from '@/lib/permissions';
import type { ManagedUser } from '@/types';

/** Administrators stand out in caramel; other roles stay quiet. */
export function RoleBadge({ role }: { role: RoleName | null }) {
    const { t } = useTranslation();

    if (role === null) {
        return null;
    }

    return (
        <Badge variant={role === 'admin' ? 'brand' : 'outline'}>
            {t(`roles.${role}`)}
        </Badge>
    );
}

export function UserStatusBadge({
    user,
}: {
    user: Pick<ManagedUser, 'is_active' | 'deleted_at'>;
}) {
    const { t } = useTranslation();

    if (user.deleted_at) {
        return (
            <StatusBadge variant="neutral">{t('status.archived')}</StatusBadge>
        );
    }

    return (
        <StatusBadge variant={user.is_active ? 'success' : 'neutral'}>
            {t(user.is_active ? 'status.active' : 'status.inactive')}
        </StatusBadge>
    );
}
