import { Link } from '@inertiajs/react';
import { ShieldCheck, Users } from 'lucide-react';
import { useAuth } from '@/hooks/use-auth';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { index as rolesIndex } from '@/routes/admin/roles';
import { index as usersIndex } from '@/routes/admin/users';

/**
 * Switches between the two halves of Users & roles.
 */
export function UsersNav() {
    const { t } = useTranslation();
    const { can } = useAuth();
    const { isCurrentOrParentUrl } = useCurrentUrl();

    if (!can('users.view')) {
        return null;
    }

    const links = [
        { href: usersIndex(), label: t('users.tabs.users'), icon: Users },
        { href: rolesIndex(), label: t('users.tabs.roles'), icon: ShieldCheck },
    ];

    return (
        <nav
            aria-label={t('modules.users.title')}
            className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0"
        >
            <ul className="inline-flex w-fit items-center gap-1 rounded-xl bg-muted p-1 text-muted-foreground">
                {links.map((link) => {
                    const active = isCurrentOrParentUrl(link.href);

                    return (
                        <li key={link.label}>
                            <Link
                                href={link.href}
                                prefetch
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'inline-flex h-8 items-center gap-1.5 rounded-lg px-3.5 text-sm font-medium whitespace-nowrap transition-[color,background-color,box-shadow] duration-150 outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/45 pointer-coarse:h-11',
                                    active &&
                                        'bg-card text-foreground shadow-soft',
                                )}
                            >
                                <link.icon
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                {link.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
