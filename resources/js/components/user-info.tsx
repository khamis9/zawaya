import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import type { User } from '@/types';

export function UserAvatar({
    user,
    className = 'size-9',
}: {
    user: User;
    className?: string;
}) {
    const getInitials = useInitials();

    return (
        <Avatar className={`${className} overflow-hidden rounded-full`}>
            <AvatarImage src={user.avatar} alt={user.name} />
            <AvatarFallback className="rounded-full bg-caramel-soft text-[0.8125rem] font-semibold text-brand-ink">
                {getInitials(user.name)}
            </AvatarFallback>
        </Avatar>
    );
}

export function UserInfo({
    user,
    showEmail = false,
}: {
    user: User;
    showEmail?: boolean;
}) {
    return (
        <>
            <UserAvatar user={user} />
            <div className="grid flex-1 text-start text-sm leading-tight">
                <span className="truncate font-medium">{user.name}</span>
                {showEmail && (
                    <span
                        className="truncate text-xs text-muted-foreground"
                        dir="ltr"
                    >
                        {user.email}
                    </span>
                )}
            </div>
        </>
    );
}
