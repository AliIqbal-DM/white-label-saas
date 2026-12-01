import DangerButton from '@/Components/DangerButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { useEffect, useId, useRef, useState } from 'react';

/**
 * Asks before a destructive or sensitive action.
 * Focus starts on Cancel. Escape closes the dialog.
 * The confirm button stays disabled while processing,
 * and until the typed text matches requireText.
 */
export default function ConfirmDialog({
    open,
    title,
    message,
    confirmLabel = 'Confirm',
    tone = 'default',
    processing = false,
    onConfirm,
    onClose,
    requireText,
    error,
    brand = false,
}) {
    const cancelRef = useRef(null);
    const inputId = useId();
    const [typed, setTyped] = useState('');
    const matches = requireText == null || typed === requireText;
    const ConfirmButton = tone === 'danger' ? DangerButton : PrimaryButton;

    useEffect(() => {
        if (!open) {
            setTyped('');
        }
    }, [open]);

    const submit = (event) => {
        event.preventDefault();

        if (processing || !matches) {
            return;
        }

        onConfirm(typed);
    };

    return (
        <Modal show={open} maxWidth="md" onClose={onClose} initialFocus={cancelRef}>
            <form onSubmit={submit} className="p-6">
                <h2 className="text-lg font-semibold text-text">{title}</h2>
                <div className="mt-2 text-sm text-muted">{message}</div>

                {requireText != null && (
                    <div className="mt-4">
                        <InputLabel htmlFor={inputId} value="Type the name to confirm" />
                        <TextInput
                            id={inputId}
                            value={typed}
                            onChange={(event) => setTyped(event.target.value)}
                            className="mt-1 block w-full"
                            autoComplete="off"
                            brand={brand}
                        />
                        <InputError message={error} className="mt-2" />
                    </div>
                )}

                <div className="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <SecondaryButton ref={cancelRef} type="button" onClick={onClose}>
                        Cancel
                    </SecondaryButton>
                    <ConfirmButton
                        type="submit"
                        brand={brand}
                        processing={processing}
                        disabled={!matches}
                    >
                        {confirmLabel}
                    </ConfirmButton>
                </div>
            </form>
        </Modal>
    );
}
