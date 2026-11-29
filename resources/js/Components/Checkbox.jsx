export default function Checkbox({ className = '', brand = false, ...props }) {
    return (
        <input
            {...props}
            type="checkbox"
            className={
                'rounded border-gray-300 shadow-sm ' +
                (brand
                    ? 'text-brand focus:ring-brand '
                    : 'text-indigo-600 focus:ring-indigo-500 ') +
                className
            }
        />
    );
}
