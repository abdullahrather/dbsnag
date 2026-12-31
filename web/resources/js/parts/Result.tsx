import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { Report } from './types';
import { Button, Card, input } from './ui';

/** What the finished copy looks like, and whether it can be passed on */
export default function Result({ report, project }: { report: Report; project: number }) {
    const isClean = report.result === 'clean';
    const replaced = report.replaced.reduce((sum, { number }) => sum + number, 0);
    const copied = report.tables.reduce((sum, { copied }) => sum + (copied ?? 0), 0);

    return (
        <div className="space-y-6">
            <div className={`rise rounded-xl p-6 sm:p-8 ${isClean ? 'bg-mint' : 'bg-bad-back'}`}>
                <h2 className={`text-xl font-semibold text-balance sm:text-2xl ${isClean ? 'text-teal' : 'text-bad'}`}>{isClean ? 'No replaced value is left in the copy' : "This copy still holds real values. Don't pass it on."}</h2>
                <dl className="mt-5 flex flex-wrap gap-x-10 gap-y-4">
                    {[
                        ['Tables', report.tables.length],
                        ['Rows copied', copied],
                        ['Values replaced', replaced],
                    ].map(([label, number]) => (
                        <div key={label} className="flex flex-col-reverse">
                            <dt className="text-sm text-ink/75">{label}</dt>
                            <dd className="text-2xl font-semibold tabular-nums">{number?.toLocaleString()}</dd>
                        </div>
                    ))}
                </dl>
            </div>
            {report.left.length > 0 && (
                <Section title="Where they are" about="These columns are copied as they are. Say on the page before what is in them, or why a real value may stay there.">
                    {report.left.map(({ place, number }) => (
                        <Left key={place} project={project} place={place} number={number} />
                    ))}
                </Section>
            )}
            {report.nothing_found_in.length > 0 && (
                <Section title="Searched as texts, but nothing was found" about="If people are mentioned in them, let every word be replaced instead.">
                    {report.nothing_found_in.map((place) => (
                        <li key={place} className="px-5 py-3 font-mono text-sm break-all">
                            {place}
                        </li>
                    ))}
                </Section>
            )}
            {report.allowed.length > 0 && (
                <Section title="Real values that may stay">
                    {report.allowed.map(({ place, reason }) => (
                        <li key={place} className="flex flex-wrap gap-x-6 gap-y-1 px-5 py-3 text-sm">
                            <span className="font-mono break-all">{place}</span>
                            <span className="text-soft">{reason}</span>
                        </li>
                    ))}
                </Section>
            )}
            <div className="grid items-start gap-6 md:grid-cols-2">
                {report.replaced.length > 0 && (
                    <Section title="What was replaced">
                        {report.replaced.map(({ kind, number, unchanged }) => (
                            <Count key={kind} name={!isClean && unchanged > 3 ? `${kind}: ${unchanged.toLocaleString()} came out as they were` : kind} number={number} of={replaced} />
                        ))}
                    </Section>
                )}
                <Section title="What was copied">
                    {report.tables.map(({ table, rows, copied }) => (
                        <Count key={table} name={table} number={copied ?? 0} of={rows} isTable />
                    ))}
                </Section>
            </div>
        </div>
    );
}

function Section({ title, about, children }: { title: string; about?: string; children: ReactNode }) {
    return (
        <section>
            <h2 className="text-lg font-semibold">{title}</h2>
            {about && <p className="mt-1 text-[0.9375rem] text-soft">{about}</p>}
            <Card className="mt-3 overflow-hidden">
                <ul className="divide-y divide-line">{children}</ul>
            </Card>
        </section>
    );
}

function Count({ name, number, of, isTable = false }: { name: string; number: number; of: number; isTable?: boolean }) {
    return (
        <li className="relative flex justify-between gap-4 px-5 py-2.5 text-[0.9375rem]">
            <span aria-hidden className="absolute inset-y-0 left-0 bg-mint/60" style={{ width: `${of === 0 ? 0 : (100 * number) / of}%` }} />
            <span className={`relative break-all ${isTable ? 'font-mono text-sm' : 'first-letter:uppercase'}`}>{name}</span>
            <span className="relative tabular-nums">
                {number.toLocaleString()}
                {isTable && number !== of && <span className="text-soft"> of {of.toLocaleString()}</span>}
            </span>
        </li>
    );
}

function Left({ project, place, number }: { project: number; place: string; number: number }) {
    const form = useForm({ place, reason: '' });

    return (
        <li className="px-5 py-3">
            <form
                className="flex flex-wrap items-center gap-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(`/projects/${project}/allowed`, { preserveScroll: true });
                }}
            >
                <span className="mr-auto text-[0.9375rem]">
                    <span className="font-mono text-sm break-all">{place}</span>
                    <span className="ml-3 text-bad tabular-nums">
                        {number.toLocaleString()} {number === 1 ? 'value' : 'values'}
                    </span>
                </span>
                <input aria-label={`Why real values may stay in ${place}`} placeholder="May stay, because…" required maxLength={300} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} className={`${input} min-w-0 flex-1 basis-56`} />
                <Button type="submit" kind="plain" disabled={form.processing}>
                    Allow
                </Button>
            </form>
        </li>
    );
}
