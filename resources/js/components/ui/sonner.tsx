import { Toaster as Sonner, type ToasterProps } from 'sonner';
import { useAppearance } from '@/hooks/use-appearance';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { useTranslation } from '@/hooks/use-translation';

function Toaster({ ...props }: ToasterProps) {
    const { resolvedAppearance } = useAppearance();
    const { direction, isRtl, t } = useTranslation();

    useFlashToast();

    return (
        <Sonner
            theme={resolvedAppearance}
            dir={direction}
            position={isRtl ? 'bottom-left' : 'bottom-right'}
            containerAriaLabel={t('common.notifications')}
            className="toaster group"
            toastOptions={{
                classNames: {
                    toast: 'rounded-xl! border-border! shadow-raised! font-sans!',
                    description: 'text-muted-foreground!',
                    success: '[&_[data-icon]]:text-success!',
                    error: '[&_[data-icon]]:text-danger!',
                    warning: '[&_[data-icon]]:text-warning!',
                    info: '[&_[data-icon]]:text-info!',
                },
            }}
            style={
                {
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'var(--border)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
