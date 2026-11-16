import type { LucideIcon } from 'lucide-react';
import { useId } from 'react';
import type { ReactNode } from 'react';

type DashboardSectionProps = {
    title: string;
    icon: LucideIcon;
    children: ReactNode;
};

/**
 * A titled group of stat cards. The cards wrap and grow to fill each row, so a
 * group of any size has no empty cell.
 */
export function DashboardSection({
    title,
    icon: Icon,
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
                    {title}
                </h2>
            </div>
            <ul className="flex flex-wrap gap-4">{children}</ul>
        </section>
    );
}
