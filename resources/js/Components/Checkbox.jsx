export default function Checkbox({ className = '', brand = false, ...props }) {
    return (
        <input
            {...props}
            type="checkbox"
            className={
                'rounded border-border shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-0 ' +
                (brand
                    ? 'text-brand focus:ring-brand '
                    : 'text-primary focus:ring-focus ') +
                className
            }
        />
    );
}
