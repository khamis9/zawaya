import { Check, Copy, Eye, EyeOff, WandSparkles } from 'lucide-react';
import { useId, useState } from 'react';
import type { Control, FieldPath, FieldValues } from 'react-hook-form';
import { Controller } from 'react-hook-form';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTranslation } from '@/hooks/use-translation';
import {
    describePasswordRules,
    GENERATED_LENGTH,
    generatePassword,
} from '@/lib/passwords';
import type { PasswordRules } from '@/types';

type PasswordFieldProps<TValues extends FieldValues> = {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    control: Control<TValues, any, any>;
    name: FieldPath<TValues>;
    label: string;
    rules: PasswordRules;
    description?: string;
};

/**
 * A password the administrator sets for someone else: type one or generate a
 * strong one, show it, and copy it to hand over. It is only visible here, now:
 * once saved it is stored hashed and nobody can read it again.
 */
export function PasswordField<TValues extends FieldValues>({
    control,
    name,
    label,
    rules,
    description,
}: PasswordFieldProps<TValues>) {
    const { t, locale } = useTranslation();
    const id = useId();
    const [visible, setVisible] = useState(false);
    const [copied, copy] = useClipboard();

    return (
        <Controller
            control={control}
            name={name}
            render={({ field, fieldState }) => (
                <Field data-invalid={fieldState.invalid}>
                    <FieldLabel htmlFor={id}>
                        {label}
                        <span aria-hidden="true" className="text-caramel-ink">
                            *
                        </span>
                    </FieldLabel>
                    <div className="flex gap-2">
                        {/* Left to right like its input, so the eye
                            stays clear of the text in Arabic. */}
                        <div className="relative flex-1" dir="ltr">
                            <Input
                                {...field}
                                id={id}
                                value={field.value ?? ''}
                                type={visible ? 'text' : 'password'}
                                dir="ltr"
                                autoComplete="new-password"
                                spellCheck={false}
                                aria-required
                                aria-invalid={fieldState.invalid}
                                aria-describedby={`${id}-description`}
                                className="pe-11 font-mono text-[0.8125rem] tracking-wide"
                            />
                            <button
                                type="button"
                                onClick={() => setVisible((value) => !value)}
                                aria-label={
                                    visible
                                        ? t('fields.hide_password')
                                        : t('fields.show_password')
                                }
                                aria-pressed={visible}
                                className="absolute inset-y-0 end-0 flex w-11 items-center justify-center rounded-e-lg text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/45 focus-visible:outline-none"
                            >
                                {visible ? (
                                    <EyeOff
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                ) : (
                                    <Eye
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                )}
                            </button>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            onClick={() => {
                                field.onChange(
                                    generatePassword(
                                        Math.max(GENERATED_LENGTH, rules.min),
                                    ),
                                );
                                setVisible(true);
                            }}
                            aria-label={t('users.generate_password')}
                            title={t('users.generate_password')}
                            data-test="generate-password"
                        >
                            <WandSparkles aria-hidden="true" />
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            disabled={!field.value}
                            onClick={async () => {
                                if (await copy(String(field.value))) {
                                    toast.success(t('users.password_copied'));
                                }
                            }}
                            aria-label={t('users.copy_password')}
                            title={t('users.copy_password')}
                        >
                            {copied && copied === field.value ? (
                                <Check
                                    aria-hidden="true"
                                    className="text-success"
                                />
                            ) : (
                                <Copy aria-hidden="true" />
                            )}
                        </Button>
                    </div>
                    <FieldDescription id={`${id}-description`}>
                        {description && <>{description} </>}
                        {t('users.password_requirements', {
                            list: describePasswordRules(rules, t, locale),
                        })}{' '}
                        {t('users.password_once')}
                    </FieldDescription>
                    <FieldError errors={[fieldState.error]} />
                </Field>
            )}
        />
    );
}
