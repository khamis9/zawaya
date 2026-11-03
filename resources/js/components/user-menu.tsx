import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserAvatar } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';

export function UserMenu() {
    const { t } = useTranslation();
    const { user } = useAuth();

    if (user === null) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    className="size-10 rounded-full p-0.5 pointer-coarse:size-11"
                    data-test="user-menu-button"
                >
                    <UserAvatar user={user} className="size-9" />
                    <span className="sr-only">{t('nav.user_menu')}</span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent className="w-64" align="end">
                <UserMenuContent user={user} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
