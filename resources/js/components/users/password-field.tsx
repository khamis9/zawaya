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

const LOWER = 'abcdefghijkmnpqrstuvwxyz';
const UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
const DIGITS = '23456789';
const SYMBOLS = '!@#$%*-_=+?';

function pick(characters: string, random: number): string {
    return characters[random % characters.length];
}

/**
 * A 16-character password with upper and lower case letters, digits and
 * symbols (meets the production password rules). Look-alike characters
 * (0/O, 1/l/I) are left out so it can be read aloud or copied by hand.
 */
export function generatePassword(length = 16): string {
    const all = LOWER + UPPER + DIGITS + SYMBOLS;
    const random = new Uint32Array(length + 4);
    crypto.getRandomValues(random);

    const characters = [
        pick(LOWER, random[0]),
        pick(UPPER, random[1]),
        pick(DIGITS, random[2]),
        pick(SYMBOLS, random[3]),
        ...Array.from({ length: length - 4 }, (_, index) =>
            pick(all, random[index + 4]),
        ),
    ];

    // Shuffle so the guaranteed characters are not always first.
    const order = new Uint32Array(characters.length);
    crypto.getRandomValues(order);

    for (let index = characters.length - 1; index > 0; index--) {
        const swap = order[index] % (index + 1);
        [characters[index], characters[swap]] = [
            characters[swap],
            characters[index],
        ];
    }

    return characters.join('');
}

type PasswordFieldProps<TValues extends FieldValues> = {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    control: Control<TValues, any, any>;
    name: FieldPath<TValues>;
    label: string;
    description?: string;
};

/**
 * A password the administrator sets for someone else: generate a strong one,
 * see it, and copy it to hand over.
 */
export function PasswordField<TValues extends FieldValues>({
    control,
    name,
    label,
    description,
}: PasswordFieldProps<TValues>) {
    const { t } = useTranslation();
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
                        <div className="relative flex-1">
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
                                aria-describedby={
                                    description
                                        ? `${id}-description`
                                        : undefined
                                }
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
                                field.onChange(generatePassword());
                                setVisible(true);
                            }}
                            aria-label={t('users.generate_password')}
                            title={t('users.generate_password')}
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
                    {description && (
                        <FieldDescription id={`${id}-description`}>
                            {description}
                        </FieldDescription>
                    )}
                    <FieldError errors={[fieldState.error]} />
                </Field>
            )}
        />
    );
}
