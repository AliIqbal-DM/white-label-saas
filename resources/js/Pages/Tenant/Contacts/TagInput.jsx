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
                            className="text-gray-500 hover:text-gray-800"
                            aria-label={`Remove ${name}`}
                        >
                            ×
                        </button>
                    </span>
                ))}
            </div>

            <div className="mt-2 flex flex-col gap-2 sm:flex-row">
                <select
                    value={picked}
                    onChange={(event) => {
                        const name = event.target.value;
                        setPicked(name);

                        if (name !== '') {
                            add(name);
                        }
                    }}
                    aria-label="Existing tags"
                    disabled={full}
                    className="w-full rounded-md border-gray-300 shadow-sm focus:border-brand focus:ring-brand disabled:opacity-50"
                >
                    <option value="">Add an existing tag</option>
                    {remaining.map((tag) => (
                        <option key={tag.id} value={tag.name}>
                            {tag.name}
                        </option>
                    ))}
                </select>

                <TextInput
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
                    className="w-full"
                    maxLength={30}
                />

                <button
                    type="button"
                    onClick={() => add(draft)}
                    disabled={full}
                    className="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2 disabled:opacity-25"
                >
                    Add
                </button>
            </div>

            <InputError message={error} className="mt-2" />
        </div>
    );
}
