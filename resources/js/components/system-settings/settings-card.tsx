import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/hooks/use-translation';

/**
 * One form of Administration › Settings: a card with its heading, its fields
 * and a Save button.
 */
export function SettingsCard({
    title,
    description,
    onSubmit,
    submitting,
    submitLabel,
    children,
}: {
    title: string;
    description: ReactNode;
    onSubmit: () => void;
    submitting: boolean;
    submitLabel?: string;
    children: ReactNode;
}) {
    const { t } = useTranslation();

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                onSubmit();
            }}
            noValidate
            className="max-w-3xl space-y-5 rounded-xl border bg-card p-5 shadow-soft sm:p-6"
        >
            <div className="space-y-1">
                <h2 className="text-base font-semibold">{title}</h2>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>
            {children}
            <div className="flex justify-end">
                <Button type="submit" disabled={submitting}>
                    {submitting && <Spinner />}
                    {submitLabel ?? t('common.save')}
                </Button>
            </div>
        </form>
    );
}
