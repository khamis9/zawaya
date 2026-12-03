import { Check } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { useId } from 'react';
import type {
    Control,
    ControllerFieldState,
    FieldPath,
    FieldValues,
} from 'react-hook-form';
import { Controller } from 'react-hook-form';
import { AreaCombobox } from '@/components/area-combobox';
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
import { Switch } from '@/components/ui/switch';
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

/** The caramel asterisk after a required field's label. */
export function RequiredMark() {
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
    onValueChange,
}: BaseFieldProps<TValues> & {
    options: SelectOption[];
    placeholder?: string;
    /** Also told of a choice, to fill other fields from it. */
    onValueChange?: (value: string) => void;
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
                        onValueChange={(value) => {
                            field.onChange(value);
                            onValueChange?.(value);
                        }}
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

/**
 * An area picker bound to a `{ id, name } | null` form value.
 */
export function AreaField<TValues extends FieldValues>({
    control,
    name,
    label,
    description,
    required,
    disabled,
    className,
    clearable,
}: BaseFieldProps<TValues> & { clearable?: boolean }) {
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
                    <AreaCombobox
                        id={id}
                        value={field.value ?? null}
                        onChange={field.onChange}
                        onBlur={field.onBlur}
                        disabled={field.disabled}
                        required={required}
                        clearable={clearable}
                        invalid={fieldState.invalid}
                        describedBy={description ? descriptionId : undefined}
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

/**
 * An on/off setting with its label and explanation beside the switch.
 */
export function SwitchField<TValues extends FieldValues>({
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
                    className={cn(
                        'items-start justify-between gap-4 rounded-lg border bg-card px-4 py-3',
                        className,
                    )}
                >
                    <FieldContent>
                        <FieldLabel htmlFor={id}>{label}</FieldLabel>
                        <FieldFooter
                            descriptionId={descriptionId}
                            description={description}
                            fieldState={fieldState}
                        />
                    </FieldContent>
                    <Switch
                        id={id}
                        name={field.name}
                        ref={field.ref}
                        checked={field.value === true}
                        onCheckedChange={field.onChange}
                        onBlur={field.onBlur}
                        disabled={field.disabled}
                        aria-invalid={fieldState.invalid}
                        aria-describedby={
                            description ? descriptionId : undefined
                        }
                        className="mt-0.5"
                    />
                </Field>
            )}
        />
    );
}

/**
 * A small set of exclusive choices shown side by side (e.g. retail / wholesale).
 */
export function ChoiceField<TValues extends FieldValues>({
    control,
    name,
    label,
    description,
    required,
    disabled,
    className,
    options,
}: BaseFieldProps<TValues> & { options: SelectOption[] }) {
    const id = useId();
    const descriptionId = `${id}-description`;

    return (
        <Controller
            control={control}
            name={name}
            disabled={disabled}
            render={({ field, fieldState }) => (
                <Field data-invalid={fieldState.invalid} className={className}>
                    <FieldLabel id={`${id}-label`}>
                        {label}
                        {required && <RequiredMark />}
                    </FieldLabel>
                    <div
                        role="radiogroup"
                        aria-labelledby={`${id}-label`}
                        aria-describedby={
                            description ? descriptionId : undefined
                        }
                        className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap"
                    >
                        {options.map((option) => {
                            const checked = field.value === option.value;

                            return (
                                <button
                                    key={option.value}
                                    type="button"
                                    role="radio"
                                    aria-checked={checked}
                                    disabled={field.disabled}
                                    onClick={() => field.onChange(option.value)}
                                    onBlur={field.onBlur}
                                    className={cn(
                                        'inline-flex h-10 min-w-28 items-center justify-center gap-2 rounded-lg border px-4 text-sm font-medium transition-[color,background-color,border-color,box-shadow] duration-150 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45 disabled:opacity-50 pointer-coarse:h-11',
                                        checked
                                            ? 'border-primary bg-caramel-soft text-foreground'
                                            : 'border-input bg-card text-muted-foreground hover:bg-accent hover:text-foreground',
                                    )}
                                >
                                    <span
                                        aria-hidden="true"
                                        className={cn(
                                            'size-2 rounded-full transition-colors',
                                            checked
                                                ? 'bg-primary'
                                                : 'bg-border',
                                        )}
                                    />
                                    {option.label}
                                </button>
                            );
                        })}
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

/**
 * Several choices that can be combined, shown as toggleable chips. The value
 * keeps the order of `options`.
 */
export function MultiChoiceField<TValues extends FieldValues>({
    control,
    name,
    label,
    description,
    required,
    disabled,
    className,
    options,
}: BaseFieldProps<TValues> & { options: SelectOption[] }) {
    const id = useId();
    const descriptionId = `${id}-description`;

    return (
        <Controller
            control={control}
            name={name}
            disabled={disabled}
            render={({ field, fieldState }) => {
                const selected: string[] = field.value ?? [];

                const toggle = (value: string): void =>
                    field.onChange(
                        options
                            .map((option) => option.value)
                            .filter((item) =>
                                item === value
                                    ? !selected.includes(item)
                                    : selected.includes(item),
                            ),
                    );

                return (
                    <Field
                        data-invalid={fieldState.invalid}
                        className={className}
                    >
                        <FieldLabel id={`${id}-label`}>
                            {label}
                            {required && <RequiredMark />}
                        </FieldLabel>
                        <div
                            role="group"
                            aria-labelledby={`${id}-label`}
                            aria-describedby={
                                description ? descriptionId : undefined
                            }
                            className="flex flex-wrap gap-2"
                        >
                            {options.map((option) => {
                                const checked = selected.includes(option.value);

                                return (
                                    <button
                                        key={option.value}
                                        type="button"
                                        role="checkbox"
                                        aria-checked={checked}
                                        disabled={field.disabled}
                                        onClick={() => toggle(option.value)}
                                        onBlur={field.onBlur}
                                        className={cn(
                                            'inline-flex h-9 items-center gap-1.5 rounded-full border px-3.5 text-sm transition-[color,background-color,border-color,box-shadow] duration-150 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45 disabled:opacity-50 pointer-coarse:h-11',
                                            checked
                                                ? 'border-primary bg-caramel-soft font-medium text-foreground'
                                                : 'border-input bg-card text-muted-foreground hover:bg-accent hover:text-foreground',
                                        )}
                                    >
                                        {checked && (
                                            <Check
                                                aria-hidden="true"
                                                className="-ms-0.5 size-3.5 text-caramel-ink"
                                            />
                                        )}
                                        {option.label}
                                    </button>
                                );
                            })}
                        </div>
                        <FieldFooter
                            descriptionId={descriptionId}
                            description={description}
                            fieldState={fieldState}
                        />
                    </Field>
                );
            }}
        />
    );
}
