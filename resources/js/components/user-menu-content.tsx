import { Link, router } from '@inertiajs/react';
import type { MouseEvent } from 'react';
import { LogOut, Settings } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useAuth } from '@/hooks/use-auth';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { unsubscribeThisDevice } from '@/hooks/use-push-subscription';
import { useTranslation } from '@/hooks/use-translation';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import type { User } from '@/types';

type Props = {
    user: User;
};

export function UserMenuContent({ user }: Props) {
    const { t } = useTranslation();
    const { roles } = useAuth();
    const cleanup = useMobileNavigation();

    // A shared showroom tablet must stop getting this person's notifications:
    // drop the device's push subscription while the session still exists.
    const handleLogout = (event: MouseEvent) => {
        event.preventDefault();
        cleanup();

        void unsubscribeThisDevice().finally(() => {
            router.flushAll();
            router.post(logout().url);
        });
    };

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-3 px-1.5 py-2 text-start text-sm">
                    <UserInfo user={user} showEmail />
                </div>
                {roles.length > 0 && (
                    <div className="flex flex-wrap gap-1.5 px-1.5 pb-2">
                        {roles.map((role) => (
                            <Badge key={role} variant="brand">
                                {t(`roles.${role}`)}
                            </Badge>
                        ))}
                    </div>
                )}
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link
                        className="w-full cursor-pointer"
                        href={edit()}
                        prefetch
                        onClick={cleanup}
                    >
                        <Settings aria-hidden="true" />
                        {t('nav.account_settings')}
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link
                    className="w-full cursor-pointer"
                    href={logout()}
                    as="button"
                    onClick={handleLogout}
                    data-test="logout-button"
                >
                    <LogOut aria-hidden="true" />
                    {t('nav.log_out')}
                </Link>
            </DropdownMenuItem>
        </>
    );
}
