export default function Heading({
    title,
    description,
    variant = 'default',
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
}) {
    return (
        <header
            className={variant === 'small' ? 'space-y-1' : 'mb-8 space-y-1.5'}
        >
            <h2
                className={
                    variant === 'small'
                        ? 'text-base font-semibold'
                        : 'font-heading text-[1.75rem] leading-tight font-semibold sm:text-[2rem]'
                }
            >
                {title}
            </h2>
            {description && (
                <p className="text-sm text-muted-foreground">{description}</p>
            )}
        </header>
    );
}
