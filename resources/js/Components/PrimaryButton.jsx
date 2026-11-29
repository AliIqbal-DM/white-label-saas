export default function PrimaryButton({
    className = '',
    disabled,
    children,
    brand = false,
    ...props
}) {
    const color = brand
        ? 'bg-brand text-brand-contrast hover:opacity-90 focus:bg-brand focus:ring-brand active:bg-brand'
        : 'bg-gray-800 text-white hover:bg-gray-700 focus:bg-gray-700 focus:ring-indigo-500 active:bg-gray-900';

    return (
        <button
            {...props}
            className={
                `inline-flex items-center rounded-md border border-transparent px-4 py-2 text-xs font-semibold uppercase tracking-widest transition duration-150 ease-in-out focus:outline-none focus:ring-2 focus:ring-offset-2 ${color} ${
                    disabled && 'opacity-25'
                } ` + className
            }
            disabled={disabled}
        >
            {children}
        </button>
    );
}
