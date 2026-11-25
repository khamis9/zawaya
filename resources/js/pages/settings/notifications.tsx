import { Head, router, usePage } from '@inertiajs/react';
import {
    BellOff,
    BellRing,
    Info,
    Send,
    Share,
    Smartphone,
    SquarePlus,
} from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { usePushSubscription } from '@/hooks/use-push-subscription';
import { useTranslation } from '@/hooks/use-translation';
import type { NotificationType } from '@/lib/notifications';
import {
    notificationIcon,
    notificationTypeHint,
    notificationTypeLabel,
} from '@/lib/notifications';
import { test, update } from '@/routes/notification-settings';

type Props = {
    /** The types this user can receive, with whether each reaches their devices. */
    types: { type: NotificationType; push: boolean }[];
    /** How many devices this user turned notifications on for. */
    devices: number;
};

export default function NotificationSettings({ types, devices }: Props) {
    const { t } = useTranslation();
    // This device, and which pushes arrive, belong to each person alone.
    const impersonating = Boolean(usePage().props.impersonation);

    return (
        <>
            <Head title={t('settings.notifications.page_title')} />

            {impersonating ? (
                <Alert>
                    <Info aria-hidden="true" />
                    <AlertDescription>
                        {t('impersonation.notifications_locked')}
                    </AlertDescription>
                </Alert>
            ) : (
                <div className="space-y-12">
                    <DeviceSection devices={devices} />
                    {types.length > 0 && <TypesSection types={types} />}
                </div>
            )}
        </>
    );
}

function DeviceSection({ devices }: { devices: number }) {
    const { t } = useTranslation();
    const { state, busy, enable, disable } = usePushSubscription();
    const [testing, setTesting] = useState(false);

    const sendTest = () =>
        router.post(
            test.url(),
            {},
            {
                preserveScroll: true,
                onStart: () => setTesting(true),
                onFinish: () => setTesting(false),
            },
        );

    const afterChange = () => router.reload({ only: ['devices'] });

    return (
        <section className="space-y-6">
            <Heading
                variant="small"
                title={t('settings.notifications.device_title')}
                description={t('settings.notifications.device_description')}
            />

            <div className="rounded-xl border border-border bg-card p-4 sm:p-5">
                <div className="flex flex-wrap items-start gap-4">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-caramel-soft text-caramel-ink">
                        <Smartphone aria-hidden="true" className="size-5" />
                    </span>
                    <div className="min-w-0 flex-1 space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <p className="text-sm font-medium">
                                {t('settings.notifications.this_device')}
                            </p>
                            {state === 'on' && (
                                <Badge variant="success">
                                    {t('settings.notifications.state_on')}
                                </Badge>
                            )}
                            {state === 'off' && (
                                <Badge variant="neutral">
                                    {t('settings.notifications.state_off')}
                                </Badge>
                            )}
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {t('settings.notifications.devices_count', {
                                count: devices,
                            })}
                        </p>
                    </div>
                </div>

                <div className="mt-4 flex flex-wrap gap-2">
                    {(state === 'off' || state === 'checking') && (
                        <Button
                            type="button"
                            disabled={busy || state === 'checking'}
                            onClick={() =>
                                void enable().then(
                                    (done) => done && afterChange(),
                                )
                            }
                            data-test="enable-push"
                        >
                            {busy ? (
                                <Spinner />
                            ) : (
                                <BellRing aria-hidden="true" />
                            )}
                            {t('settings.notifications.enable')}
                        </Button>
                    )}
                    {state === 'on' && (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            onClick={() => void disable().then(afterChange)}
                        >
                            {busy ? (
                                <Spinner />
                            ) : (
                                <BellOff aria-hidden="true" />
                            )}
                            {t('settings.notifications.disable')}
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="outline"
                        disabled={testing}
                        onClick={sendTest}
                        data-test="send-test-notification"
                    >
                        {testing ? (
                            <Spinner />
                        ) : (
                            <Send
                                aria-hidden="true"
                                className="rtl:-scale-x-100"
                            />
                        )}
                        {t('settings.notifications.send_test')}
                    </Button>
                </div>
            </div>

            {state === 'needs-home-screen' && <IosSteps />}

            {state === 'denied' && (
                <Alert variant="destructive">
                    <BellOff aria-hidden="true" />
                    <AlertTitle>
                        {t('settings.notifications.denied_title')}
                    </AlertTitle>
                    <AlertDescription>
                        {t('settings.notifications.denied_description')}
                    </AlertDescription>
                </Alert>
            )}

            {state === 'unsupported' && (
                <Alert>
                    <Info aria-hidden="true" />
                    <AlertTitle>
                        {t('settings.notifications.unsupported_title')}
                    </AlertTitle>
                    <AlertDescription>
                        {t('settings.notifications.unsupported_description')}
                    </AlertDescription>
                </Alert>
            )}
        </section>
    );
}

/**
 * iPhone and iPad only deliver web notifications to an app added to the Home
 * Screen (iOS 16.4 or later), so the steps come first.
 */
function IosSteps() {
    const { t } = useTranslation();
    const steps = [
        { icon: Share, text: t('settings.notifications.ios_step_share') },
        { icon: SquarePlus, text: t('settings.notifications.ios_step_add') },
        { icon: Smartphone, text: t('settings.notifications.ios_step_open') },
        { icon: BellRing, text: t('settings.notifications.ios_step_enable') },
    ];

    return (
        <div className="corner-frame rounded-xl border border-border bg-card p-4 sm:p-5">
            <h3 className="text-sm font-semibold">
                {t('settings.notifications.ios_title')}
            </h3>
            <p className="mt-1 text-sm text-muted-foreground">
                {t('settings.notifications.ios_description')}
            </p>
            <ol className="mt-4 space-y-3">
                {steps.map(({ icon: Icon, text }, index) => (
                    <li key={text} className="flex items-start gap-3 text-sm">
                        <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-caramel-soft text-xs font-semibold text-caramel-ink tabular">
                            {index + 1}
                        </span>
                        <Icon
                            aria-hidden="true"
                            className="mt-1 size-4 shrink-0 text-muted-foreground"
                        />
                        <span className="pt-0.5">{text}</span>
                    </li>
                ))}
            </ol>
        </div>
    );
}

function TypesSection({ types }: Pick<Props, 'types'>) {
    const { t } = useTranslation();
    const [values, setValues] = useState<Record<string, boolean>>(() =>
        Object.fromEntries(types.map(({ type, push }) => [type, push])),
    );
    const [saving, setSaving] = useState(false);
    const changed = types.some(({ type, push }) => values[type] !== push);

    const save = () =>
        router.put(
            update.url(),
            { push: values },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );

    return (
        <section className="space-y-6">
            <Heading
                variant="small"
                title={t('settings.notifications.types_title')}
                description={t('settings.notifications.types_description')}
            />

            <ul className="divide-y divide-border rounded-xl border border-border bg-card">
                {types.map(({ type }) => {
                    const Icon = notificationIcon(type);
                    const id = `push-${type}`;

                    return (
                        <li key={type} className="flex items-center gap-4 p-4">
                            <Icon
                                aria-hidden="true"
                                className="size-5 shrink-0 text-muted-foreground"
                            />
                            <div className="min-w-0 flex-1">
                                <Label htmlFor={id} className="font-medium">
                                    {t(notificationTypeLabel(type))}
                                </Label>
                                <p className="mt-0.5 text-sm text-muted-foreground">
                                    {t(notificationTypeHint(type))}
                                </p>
                            </div>
                            <Switch
                                id={id}
                                checked={values[type] ?? true}
                                onCheckedChange={(checked) =>
                                    setValues((current) => ({
                                        ...current,
                                        [type]: checked,
                                    }))
                                }
                            />
                        </li>
                    );
                })}
            </ul>

            <Button type="button" disabled={!changed || saving} onClick={save}>
                {saving && <Spinner />}
                {t('common.save')}
            </Button>
        </section>
    );
}
