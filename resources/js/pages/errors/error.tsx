import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import type { TranslationKey } from '@/lib/i18n';
import { dashboard, login } from '@/routes';

export type ErrorStatus = 403 | 404 | 419 | 429 | 500 | 503;

const messages: Record<
    ErrorStatus,
    { title: TranslationKey; description: TranslationKey }
> = {
    403: { title: 'errors.403.title', description: 'errors.403.description' },
    404: { title: 'errors.404.title', description: 'errors.404.description' },
    419: { title: 'errors.419.title', description: 'errors.419.description' },
    429: { title: 'errors.429.title', description: 'errors.429.description' },
    500: { title: 'errors.500.title', description: 'errors.500.description' },
    503: { title: 'errors.503.title', description: 'errors.503.description' },
};

export default function ErrorPage({ status }: { status: ErrorStatus }) {
    const { t } = useTranslation();
    const { user } = useAuth();
    const message = messages[status] ?? messages[500];

    // The page renders its own heading inside the shared auth card.
    setLayoutProps({ title: '', description: '' });

    return (
        <>
            <Head title={t(message.title)} />

            <div className="flex flex-col items-center text-center">
                <p className="font-heading text-6xl leading-none font-semibold text-caramel-ink tabular">
                    {status}
                </p>
                <h1 className="mt-5 font-heading text-2xl leading-snug font-semibold">
                    {t(message.title)}
                </h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    {t(message.description)}
                </p>

                <Button asChild size="lg" className="mt-8 w-full">
                    <Link href={user ? dashboard() : login()}>
                        <ArrowLeft
                            aria-hidden="true"
                            className="rtl:-scale-x-100"
                        />
                        {user
                            ? t('errors.back_to_dashboard')
                            : t('errors.back_to_login')}
                    </Link>
                </Button>
            </div>
        </>
    );
}
