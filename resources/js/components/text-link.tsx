import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

type Props = ComponentProps<typeof Link>;

export default function TextLink({
    className = '',
    children,
    ...props
}: Props) {
    return (
        <Link
            className={cn(
                'rounded-sm text-caramel-ink underline decoration-caramel/40 underline-offset-4 transition-colors duration-200 ease-out hover:decoration-current focus-visible:ring-[3px] focus-visible:ring-ring/45 focus-visible:outline-none',
                className,
            )}
            {...props}
        >
            {children}
        </Link>
    );
}
