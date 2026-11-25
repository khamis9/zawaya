import { BrandLogo } from '@/components/brand-logo';
import { LanguageToggle } from '@/components/language-toggle';
import { useTranslation } from '@/hooks/use-translation';
import type { AuthLayoutProps } from '@/types';

export default function AuthLayout({
    children,
    title = '',
    description = '',
}: AuthLayoutProps) {
    const { t } = useTranslation();

    return (
        <div className="relative flex min-h-[calc(100svh-var(--impersonation-h))] flex-col overflow-hidden bg-background">
            <BrandLogo
                variant="mark"
                decorative
                className="pointer-events-none absolute -start-24 -bottom-28 h-[26rem] opacity-[0.05] select-none"
            />

            <header className="relative flex justify-end px-4 pt-4 sm:px-6 sm:pt-6">
                <LanguageToggle />
            </header>

            <main className="relative flex flex-1 flex-col items-center justify-center px-4 py-10 sm:px-6">
                <div className="flex w-full max-w-[26rem] flex-col items-center gap-8 motion-safe:animate-enter">
                    <BrandLogo variant="logo" className="h-24 sm:h-28" />

                    <div className="corner-frame w-full rounded-2xl border bg-card px-6 py-8 shadow-raised sm:px-8">
                        {(title || description) && (
                            <div className="mb-7 space-y-2 text-center">
                                {title && (
                                    <h1 className="font-heading text-2xl leading-snug font-semibold">
                                        {title}
                                    </h1>
                                )}
                                {description && (
                                    <p className="text-sm text-muted-foreground">
                                        {description}
                                    </p>
                                )}
                            </div>
                        )}
                        {children}
                    </div>
                </div>
            </main>

            <footer className="relative px-4 pb-6 text-center text-xs text-muted-foreground">
                {t('app.footer')}
            </footer>
        </div>
    );
}
