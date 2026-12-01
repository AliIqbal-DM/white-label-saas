import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import { useState } from 'react';

const limit = 10;

export default function TagInput({ options, value, onChange, error }) {
    const [draft, setDraft] = useState('');
    const [picked, setPicked] = useState('');
    const selected = value ?? [];
    const full = selected.length >= limit;

    const taken = (name) =>
        selected.some(
            (existing) => existing.toLowerCase() === name.trim().toLowerCase(),
        );

    const add = (name) => {
        const trimmed = name.trim();

        if (trimmed === '' || taken(trimmed) || full) {
            return;
        }

        onChange([...selected, trimmed]);
        setDraft('');
        setPicked('');
    };

    const remaining = (options ?? []).filter((tag) => !taken(tag.name));

    return (
        <div>
            <InputLabel value="Tags" />

            <div className="mt-2 flex flex-wrap gap-2">
                {selected.map((name) => (
                    <span
                        key={name}
                        className="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700"
                    >
                        {name}
                        <button
                            type="button"
                            onClick={() =>
                                onChange(
                                    selected.filter((item) => item !== name),
                                )
                            }
                        className="inline-flex h-11 w-11 cursor-pointer items-center justify-center rounded-full text-muted hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                            aria-label={`Remove ${name}`}
                        >
                            ×
                        </button>
                    </span>
                ))}
            </div>

            <div className="mt-2 flex flex-col gap-2 sm:flex-row sm:items-end">
                <div className="min-w-0 flex-1">
                    <InputLabel htmlFor="existing-tag" value="Existing tag" />
                <select
                    id="existing-tag"
                    value={picked}
                    onChange={(event) => {
                        const name = event.target.value;
                        setPicked(name);

                        if (name !== '') {
                            add(name);
                        }
                    }}
                    disabled={full}
                    className="mt-1 min-h-11 w-full rounded-md border-border bg-surface text-sm text-text shadow-sm focus:border-brand focus:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:opacity-50"
                >
                    <option value="">Add an existing tag</option>
                    {remaining.map((tag) => (
                        <option key={tag.id} value={tag.name}>
                            {tag.name}
                        </option>
                    ))}
                </select>
                </div>
                <div className="min-w-0 flex-1">
                    <InputLabel htmlFor="new-tag" value="New tag" />
                <TextInput
                    id="new-tag"
                    value={draft}
                    onChange={(event) => setDraft(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            add(draft);
                        }
                    }}
                    placeholder="New tag"
                    aria-label="New tag"
                    brand
                    disabled={full}
                    maxLength={30}
                    className="mt-1 w-full"
                />
                </div>

                <button
                    type="button"
                    onClick={() => add(draft)}
                    disabled={full}
                    className="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md border border-border bg-surface px-4 text-sm font-semibold text-text shadow-sm transition-colors duration-200 hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:opacity-50"
                >
                    Add
                </button>
            </div>

            <InputError message={error} className="mt-2" />
        </div>
    );
}
