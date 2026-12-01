export default function InputError({ message, className = '', ...props }) {
    return message ? (
        <p {...props} role="alert" className={'text-sm text-danger-foreground ' + className}>
            {message}
        </p>
    ) : null;
}
