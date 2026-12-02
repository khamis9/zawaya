import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { ChevronRight } from 'lucide-react';
import { useId } from 'react';
import type { ReactNode } from 'react';

type DashboardSectionProps = {
    title: string;
    icon: LucideIcon;
    /** The section's full page, with its filter; the title links to it. */
    href?: string | null;
    children: ReactNode;
};

/**
 * A titled group of stat cards. The cards wrap and grow to fill each row, so a
 * group of any size has no empty cell.
 */
export function DashboardSection({
    title,
    icon: Icon,
    href = null,
    children,
}: DashboardSectionProps) {
    const id = useId();

    return (
        <section aria-labelledby={id} className="space-y-4">
            <div className="flex items-center gap-3">
                <span className="flex size-8 items-center justify-center rounded-lg bg-caramel-soft text-caramel-ink">
                    <Icon aria-hidden="true" className="size-4" />
                </span>
                <h2 id={id} className="text-base font-semibold">
                    {href ? (
                        <Link
                            href={href}
                            prefetch
                            className="group touch-hitbox inline-flex items-center gap-1 rounded-md outline-none hover:text-caramel-ink focus-visible:ring-[3px] focus-visible:ring-ring/45"
                        >
                            {title}
                            <ChevronRight
                                aria-hidden="true"
                                className="size-4 text-muted-foreground transition-transform duration-150 group-hover:translate-x-0.5 rtl:-scale-x-100 rtl:group-hover:-translate-x-0.5"
                            />
                        </Link>
                    ) : (
                        title
                    )}
                </h2>
            </div>
            <ul className="flex flex-wrap gap-4">{children}</ul>
        </section>
    );
}
