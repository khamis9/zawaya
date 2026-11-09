import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/hooks/use-translation';
import type { TranslationKey } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** The lifecycle of a preform: active, pending (customer postponed), archived (delivered) or cancelled. */
export type DocumentStatus = 'active' | 'pending' | 'archived' | 'cancelled';

export type StatusVariant =
    | 'neutral'
    | 'brand'
    | 'success'
    | 'warning'
    | 'danger'
    | 'info';

const documentStatuses: Record<
    DocumentStatus,
    { variant: StatusVariant; label: TranslationKey }
> = {
    active: { variant: 'success', label: 'status.active' },
    pending: { variant: 'warning', label: 'status.pending' },
    archived: { variant: 'neutral', label: 'status.archived' },
    cancelled: { variant: 'danger', label: 'status.cancelled' },
};

const dotColors: Record<StatusVariant, string> = {
    neutral: 'bg-neutral-ink/60',
    brand: 'bg-caramel',
    success: 'bg-success',
    warning: 'bg-warning',
    danger: 'bg-danger',
    info: 'bg-info',
};

type StatusBadgeProps =
    | {
          status: DocumentStatus;
          variant?: never;
          children?: never;
          className?: string;
      }
    | {
          status?: never;
          variant: StatusVariant;
          children: ReactNode;
          className?: string;
      };

/**
 * A pill with a status dot. Pass `status` for preform states (translated
 * automatically) or `variant` + children for any other state.
 */
export function StatusBadge(props: StatusBadgeProps) {
    const { t } = useTranslation();

    const variant = props.status
        ? documentStatuses[props.status].variant
        : props.variant;
    const label = props.status
        ? t(documentStatuses[props.status].label)
        : props.children;

    return (
        <Badge
            variant={variant}
            className={cn('gap-1.5 ps-2', props.className)}
        >
            <span
                aria-hidden="true"
                className={cn('size-1.5 rounded-full', dotColors[variant])}
            />
            {label}
        </Badge>
    );
}
