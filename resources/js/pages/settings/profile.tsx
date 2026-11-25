import { RequiredMark } from '@/components/form/form-fields';
import { Form, Head, usePage } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useAuthenticatedUser } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';

export default function Profile() {
    const { t } = useTranslation();
    const user = useAuthenticatedUser();
    const impersonating = Boolean(usePage().props.impersonation);

    return (
        <>
            <Head title={t('settings.profile.page_title')} />

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('settings.profile.title')}
                    description={t('settings.profile.description')}
                />

                <Form
                    {...ProfileController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">
                                    {t('fields.name')}
                                    <RequiredMark />
                                </Label>

                                <Input
                                    id="name"
                                    defaultValue={user.name}
                                    name="name"
                                    required
                                    autoComplete="name"
                                    placeholder={t('fields.name_placeholder')}
                                    aria-invalid={
                                        errors.name ? true : undefined
                                    }
                                />

                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    {t('fields.email')}
                                    <RequiredMark />
                                </Label>

                                <Input
                                    id="email"
                                    type="email"
                                    dir="ltr"
                                    defaultValue={user.email}
                                    name="email"
                                    required
                                    readOnly={impersonating}
                                    aria-describedby={
                                        impersonating
                                            ? 'email-locked'
                                            : undefined
                                    }
                                    className={
                                        impersonating
                                            ? 'bg-muted text-muted-foreground'
                                            : undefined
                                    }
                                    autoComplete="username"
                                    placeholder={t('fields.email_placeholder')}
                                    aria-invalid={
                                        errors.email ? true : undefined
                                    }
                                />

                                {impersonating && (
                                    <p
                                        id="email-locked"
                                        className="text-sm text-muted-foreground"
                                    >
                                        {t('impersonation.errors.email')}
                                    </p>
                                )}

                                <InputError message={errors.email} />
                            </div>

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing}
                                    data-test="update-profile-button"
                                >
                                    {processing && <Spinner />}
                                    {t('common.save')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
