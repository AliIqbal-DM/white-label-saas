import { forwardRef, useEffect, useImperativeHandle, useRef } from 'react';

export default forwardRef(function TextInput(
    { type = 'text', className = '', isFocused = false, brand = false, ...props },
    ref,
) {
    const localRef = useRef(null);

    useImperativeHandle(ref, () => ({
        focus: () => localRef.current?.focus(),
    }));

    useEffect(() => {
        if (isFocused) {
            localRef.current?.focus();
        }
    }, [isFocused]);

    return (
        <input
            {...props}
            type={type}
            className={
                'min-h-11 rounded-md border-border bg-surface text-text shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-0 ' +
                (brand
                    ? 'focus:border-brand focus-visible:ring-brand '
                    : 'focus:border-focus focus-visible:ring-focus ') +
                className
            }
            ref={localRef}
        />
    );
});
