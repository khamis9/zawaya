import { DateDisplay } from '@/components/date-display';
import { useTranslation } from '@/hooks/use-translation';
import type { ManagedUser } from '@/types';

/** When a password was last set and by whom, or "Not recorded". */
export function PasswordChanged({
    user,
    withTime = false,
}: {
    user: ManagedUser;
    withTime?: boolean;
}) {
    const { t } = useTranslation();

    if (user.password_changed_at === null) {
        return (
            <span className="text-muted-foreground">
                {t('users.password_never_recorded')}
            </span>
        );
    }

    return (
        <span className="inline-flex flex-wrap items-baseline gap-x-1.5">
            <DateDisplay value={user.password_changed_at} withTime={withTime} />
            {user.password_changed_by && (
                <span>
                    {t('users.password_changed_by', {
                        name: user.password_changed_by.name,
                    })}
                </span>
            )}
        </span>
    );
}
