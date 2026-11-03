import { zodResolver } from '@hookform/resolvers/zod';
import { useCallback, useMemo } from 'react';
import type {
    FieldValues,
    Path,
    UseFormProps,
    UseFormReturn,
} from 'react-hook-form';
import { useForm } from 'react-hook-form';
import type * as z from 'zod';
import { useTranslation } from '@/hooks/use-translation';
import { makeZodErrorMap } from '@/lib/zod';

type ZodObjectSchema = z.ZodType<FieldValues, FieldValues>;

export type UseZodFormReturn<TSchema extends ZodObjectSchema> = UseFormReturn<
    z.input<TSchema>,
    unknown,
    z.output<TSchema>
> & {
    /**
     * Show Laravel validation errors (from an Inertia `onError`) on the
     * matching fields. Server messages are already translated by Laravel.
     */
    setServerErrors: (errors: Record<string, string>) => void;
};

/**
 * react-hook-form + zod, with validation messages in the current language.
 *
 * @example
 * const form = useZodForm({ schema, defaultValues: { name: '' } });
 * const submit = form.handleSubmit((data) =>
 *     router.post(store.url(), data, { onError: form.setServerErrors }),
 * );
 */
export function useZodForm<TSchema extends ZodObjectSchema>({
    schema,
    ...options
}: Omit<
    UseFormProps<z.input<TSchema>, unknown, z.output<TSchema>>,
    'resolver'
> & {
    schema: TSchema;
}): UseZodFormReturn<TSchema> {
    const { t } = useTranslation();

    const resolver = useMemo(
        () => zodResolver(schema, { error: makeZodErrorMap(t) }),
        [schema, t],
    );

    const form = useForm<z.input<TSchema>, unknown, z.output<TSchema>>({
        mode: 'onTouched',
        ...options,
        resolver,
    });

    const { setError } = form;

    const setServerErrors = useCallback(
        (errors: Record<string, string>): void => {
            for (const [field, message] of Object.entries(errors)) {
                setError(field as Path<z.input<TSchema>>, {
                    type: 'server',
                    message,
                });
            }
        },
        [setError],
    );

    return { ...form, setServerErrors };
}
