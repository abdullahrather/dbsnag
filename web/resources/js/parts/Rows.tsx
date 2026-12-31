import { router, useForm } from '@inertiajs/react';
import type { LinkQuestion } from './types';
import { Badge, Button, Card, input } from './ui';

type Props = { project: number; tables: { table: string; rows: number }[]; rows: Record<string, number | string>; links: LinkQuestion[] };

/** Which rows go into the copy, and which tables belong together */
export default function Rows({ project, tables, rows, links }: Props) {
    const start = Object.entries(rows).map(([table, which]) => ({ table, which: String(which) }));
    const form = useForm({ rows: start });
    const errors = form.errors as Record<string, string | undefined>;
    const isChanged = JSON.stringify(form.data.rows) !== JSON.stringify(start);
    const change = (at: number, to: Partial<(typeof start)[number]>) =>
        form.setData(
            'rows',
            form.data.rows.map((row, i) => (i === at ? { ...row, ...to } : row)),
        );
    const free = tables.filter(({ table }) => !form.data.rows.some((row) => row.table === table));

    return (
        <Card className="p-5 sm:p-6">
            <form
                className="space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(`/projects/${project}/rows`, { preserveScroll: true });
                }}
            >
                <p className="max-w-3xl text-[0.9375rem] text-soft">
                    {form.data.rows.length === 0 ? 'The copy gets all rows.' : 'The copy starts with these rows, and takes everything that belongs to them and everything they need.'}
                </p>
                {form.data.rows.map((row, i) => (
                    <div key={i} className="flex flex-wrap items-center gap-3">
                        <select aria-label="Table to start with" value={row.table} onChange={(event) => change(i, { table: event.target.value })} className={`${input} max-w-full font-mono text-sm`}>
                            {[...tables.filter(({ table }) => table === row.table), ...free].map(({ table, rows: all }) => (
                                <option key={table} value={table}>
                                    {table} ({all.toLocaleString()} rows)
                                </option>
                            ))}
                        </select>
                        <input
                            aria-label={`How many rows of ${row.table}, or which ones`}
                            aria-invalid={errors[`rows.${i}.which`] !== undefined}
                            required
                            placeholder="100, or created_at > '2026-01-01'"
                            value={row.which}
                            onChange={(event) => change(i, { which: event.target.value })}
                            className={`${input} min-w-0 flex-1 basis-60 font-mono text-sm`}
                        />
                        <Button
                            kind="plain"
                            aria-label={`Remove ${row.table}`}
                            onClick={() =>
                                form.setData(
                                    'rows',
                                    form.data.rows.filter((_, at) => at !== i),
                                )
                            }
                        >
                            ✕
                        </Button>
                    </div>
                ))}
                {(errors.rows ?? Object.values(errors)[0]) && <p className="text-sm text-bad">{errors.rows ?? Object.values(errors)[0]}</p>}
                <div className="flex flex-wrap gap-3">
                    {free[0] && (
                        <Button kind="plain" onClick={() => form.setData('rows', [...form.data.rows, { table: [...free].sort((a, b) => b.rows - a.rows)[0]!.table, which: '100' }])}>
                            {form.data.rows.length === 0 ? 'Make it smaller' : 'Add a table'}
                        </Button>
                    )}
                    {isChanged && (
                        <Button type="submit" disabled={form.processing}>
                            Save
                        </Button>
                    )}
                </div>
            </form>
            {links.length > 0 && start.length > 0 && (
                <div className="mt-6 border-t border-line pt-5">
                    <h3 className="font-medium">Do these belong together?</h3>
                    <p className="mt-1 text-[0.9375rem] text-soft">No foreign key says so, but names and values look like it.</p>
                    <ul className="mt-3 divide-y divide-line">
                        {links.map(({ from, to, answer }) => (
                            <li key={from} className="flex flex-wrap items-center gap-x-4 gap-y-2 py-2.5">
                                <span className="mr-auto font-mono text-sm break-all">
                                    {from} → {to}
                                </span>
                                {answer === null && <Badge tone="ask">Your answer needed</Badge>}
                                {[to, 'no'].map((one) => (
                                    <Button key={one} kind={answer === one ? 'main' : 'plain'} aria-pressed={answer === one} onClick={() => router.put(`/projects/${project}/links`, { from, to: one }, { preserveScroll: true })}>
                                        {one === 'no' ? 'No' : 'Yes'}
                                    </Button>
                                ))}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </Card>
    );
}
