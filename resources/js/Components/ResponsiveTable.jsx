/**
 * One column definition. A table from the md breakpoint up, stacked cards on a phone.
 */
export default function ResponsiveTable({ columns, rows, rowKey, caption }) {
    return (
        <>
            <div className="hidden md:block">
                <table className="min-w-full divide-y divide-border text-sm">
                    {caption && <caption className="sr-only">{caption}</caption>}
                    <thead className="bg-surface-muted text-left text-xs font-medium uppercase tracking-wide text-muted">
                        <tr>
                            {columns.map((column) => (
                                <th key={column.key} scope="col" className="px-4 py-3">
                                    {column.header}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border bg-surface">
                        {rows.map((row) => (
                            <tr key={rowKey(row)}>
                                {columns.map((column) => (
                                    <td key={column.key} className="px-4 py-3 align-top text-text">
                                        {column.cell(row)}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <ul className="space-y-3 p-3 md:hidden">
                {rows.map((row) => (
                    <li key={rowKey(row)} className="rounded-lg border border-border bg-surface p-4 shadow-sm">
                        <dl className="space-y-3">
                            {columns.map((column) => (
                                <div key={column.key} className="min-w-0">
                                    <dt className="text-xs font-medium uppercase tracking-wide text-muted">
                                        {column.header}
                                    </dt>
                                    <dd className="mt-1 break-words text-sm text-text">{column.cell(row)}</dd>
                                </div>
                            ))}
                        </dl>
                    </li>
                ))}
            </ul>
        </>
    );
}
