import type { ComponentProps, ReactNode } from 'react';
import { useId } from 'react';
import type {
    Control,
    ControllerFieldState,
    FieldPath,
    FieldValues,
} from 'react-hook-form';
import { Controller } from 'react-hook-form';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';

type BaseFieldProps<TValues extends FieldValues> = {
    // `any` mirrors react-hook-form's own Control defaults for transformed schemas.
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    control: Control<TValues, any, any>;
    name: FieldPath<TValues>;
    label: string;
    description?: ReactNode;
    required?: boolean;
    disabled?: boolean;
    className?: string;
};

function RequiredMark() {
    return (
        <span aria-hidden="true" className="text-caramel-ink">
            *
        </span>
    );
}

function FieldFooter({
    descriptionId,
    description,
    fieldState,
}: {
    descriptionId: string;
    description?: ReactNode;
    fieldState: ControllerFieldState;
}) {
    return (
        <>
            {description && (
                <FieldDescription id={descriptionId}>
                    {description}
                </FieldDescription>
            )}
            <FieldError errors={[fieldState.error]} />
        </>
    );
}

export function TextField<TValues extends FieldValues>({
    control,
    name,
    label,
    description,
    required,
    disabled,
    className,
    ...inputProps
}: BaseFieldProps<TValues> &
    Omit<
        ComponentProps<typeof Input>,
        'name' | 'value' | 'onChange' | 'onBlur' | 'defaultValue'
    >) {
    const id = useId();
    const descriptionId = `${id}-description`;

    return (
        <Controller
            control={control}
            name={name}
            disabled={disabled}
            render={({ field, fieldState }) => (
                <Field data-invalid={fieldState.invalid} className={className}>
                    <FieldLabel htmlFor={id}>
                        {label}
                        {required && <RequiredMark />}
                    </FieldLabel>
                    <Input
                        {...inputProps}
                        {...field}
                        id={id}
                        value={field.value ?? ''}
                        aria-required={required}
                        aria-invalid={fieldState.invalid}
                        aria-describedby={
                            description ? descriptionId : undefined
                        }
                    />
                    <FieldFooter
                        descriptionId={descriptionId}
                        description={description}
                        fieldState={fieldState}
                    />
                </Field>
            )}
        />
    );
}

export function MoneyField<TValues extends FieldValues>({
    control,
    name,
    label,
    description,
    required,
    disabled,
    className,
    placeholder = '0.00',
}: BaseFieldProps<TValues> & { placeholder?: string }) {
    const id = useId();
    const descriptionId = `${id}-description`;

    return (
        <Controller
            control={control}
            name={name}
            disabled={disabled}
            render={({ field, fieldState }) => (
                <Field data-invalid={fieldState.invalid} className={className}>
                    <FieldLabel htmlFor={id}>
                        {label}
                        {required && <RequiredMark />}
                    </FieldLabel>
                    <div dir="ltr" className="relative">
                        <span
                            aria-hidden="true"
                            className="pointer-events-none absolute inset-y-0 start-0 flex w-9 items-center justify-center text-sm text-muted-foreground"
                        >
                            $
                        </span>
                        <Input
                            {...field}
                            id={id}
                            value={field.value ?? ''}
                            inputMode="decimal"
                            autoComplete="off"
                            placeholder={placeholder}
                            className="ps-8 text-end tabular"
                            aria-required={required}
                            aria-invalid={fieldState.invalid}
                            aria-describedby={
                                description ? descriptionId : undefined
                            }
                        />
                    </div>
                    <FieldFooter
                        descriptionId={descriptionId}
                        description={description}
                        fieldState={fieldState}
                    />
                </Field>
            )}
        />
    );
}

export function TextareaField<TValues extends FieldValues>({
    control,
    name,
    label,
    description,
    required,
    disabled,
    className,
    ...textareaProps
}: BaseFieldProps<TValues> &
    Omit<
        ComponentProps<typeof Textarea>,
        'name' | 'value' | 'onChange' | 'onBlur' | 'defaultValue'
    >) {
    const id = useId();
    const descriptionId = `${id}-description`;

    return (
        <Controller
            control={control}
            name={name}
            disabled={disabled}
            render={({ field, fieldState }) => (
                <Field data-invalid={fieldState.invalid} className={className}>
                    <FieldLabel htmlFor={id}>
                        {label}
                        {required && <RequiredMark />}
                    </FieldLabel>
                    <Textarea
                        {...textareaProps}
                        {...field}
                        id={id}
                        value={field.value ?? ''}
                        aria-required={required}
                        aria-invalid={fieldState.invalid}
                        aria-describedby={
                            description ? descriptionId : undefined
                        }
                    />
                    <FieldFooter
                        descriptionId={descriptionId}
                        description={description}
                        fieldState={fieldState}
                    />
                </Field>
            )}
        />
    );
}

export type SelectOption = {
    value: string;
    label: string;
};

export function SelectField<TValues extends FieldValues>({
    control,
    name,
    label,
    description,
    required,
    disabled,
    className,
    options,
    placeholder,
}: BaseFieldProps<TValues> & {
    options: SelectOption[];
    placeholder?: string;
}) {
    const id = useId();
    const descriptionId = `${id}-description`;

    return (
        <Controller
            control={control}
            name={name}
            disabled={disabled}
            render={({ field, fieldState }) => (
                <Field data-invalid={fieldState.invalid} className={className}>
                    <FieldLabel htmlFor={id}>
                        {label}
                        {required && <RequiredMark />}
                    </FieldLabel>
                    <Select
                        name={field.name}
                        value={field.value ?? ''}
                        onValueChange={field.onChange}
                        disabled={field.disabled}
                    >
                        <SelectTrigger
                            id={id}
                            ref={field.ref}
                            onBlur={field.onBlur}
                            className="w-full"
                            aria-required={required}
                            aria-invalid={fieldState.invalid}
                            aria-describedby={
                                description ? descriptionId : undefined
                            }
                        >
                            <SelectValue placeholder={placeholder} />
                        </SelectTrigger>
                        <SelectContent>
                            {options.map((option) => (
                                <SelectItem
                                    key={option.value}
                                    value={option.value}
                                >
                                    {option.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <FieldFooter
                        descriptionId={descriptionId}
                        description={description}
                        fieldState={fieldState}
                    />
                </Field>
            )}
        />
    );
}

export function CheckboxField<TValues extends FieldValues>({
    control,
    name,
    label,
    description,
    disabled,
    className,
}: BaseFieldProps<TValues>) {
    const id = useId();
    const descriptionId = `${id}-description`;

    return (
        <Controller
            control={control}
            name={name}
            disabled={disabled}
            render={({ field, fieldState }) => (
                <Field
                    orientation="horizontal"
                    data-invalid={fieldState.invalid}
                    className={cn('items-start', className)}
                >
                    <Checkbox
                        id={id}
                        name={field.name}
                        ref={field.ref}
                        checked={field.value === true}
                        onCheckedChange={(checked) =>
                            field.onChange(checked === true)
                        }
                        onBlur={field.onBlur}
                        disabled={field.disabled}
                        aria-invalid={fieldState.invalid}
                        aria-describedby={
                            description ? descriptionId : undefined
                        }
                        className="mt-0.5"
                    />
                    <FieldContent>
                        <FieldLabel htmlFor={id} className="font-normal">
                            {label}
                        </FieldLabel>
                        <FieldFooter
                            descriptionId={descriptionId}
                            description={description}
                            fieldState={fieldState}
                        />
                    </FieldContent>
                </Field>
            )}
        />
    );
}
