import { Link, router, usePage } from '@inertiajs/react';
import { useRef } from 'react';
import Columns from '../parts/Columns';
import Layout from '../parts/Layout';
import { runName, RunState, Took, When } from '../parts/RunState';
import Rows from '../parts/Rows';
import { type Answered, isActive, type LinkQuestion, type Place, type Run } from '../parts/types';
import { Button, Card, look } from '../parts/ui';

type Props = {
    project: { id: number; name: string; source: Place; target: Place; scannedAt: string | null };
    places: Answered[] | null;
    links: LinkQuestion[];
    tables: { table: string; rows: number }[];
    rows: Record<string, number | string>;
    choices: { kinds: string[]; others: string[] };
    runs: Run[];
};

export default function Project({ project, places, links, tables, rows, choices, runs }: Props) {
    const { errors } = usePage().props;
    const file = useRef<HTMLInputElement>(null);
    const removal = useRef<HTMLDialogElement>(null);
    const active = runs.find(isActive);
    const open = (places ?? []).filter((place) => place.isOpen).length + (Object.keys(rows).length > 0 ? links.filter((link) => link.answer === null).length : 0);
    const start = (kind: Run['kind']) => router.post(`/projects/${project.id}/runs`, { kind });

    return (
        <Layout title={project.name}>
            <div className="flex flex-wrap items-start justify-between gap-5">
                <div className="min-w-0">
                    <h1 className="text-2xl font-semibold tracking-tight break-words">{project.name}</h1>
                    <p className="mt-2 font-mono text-[0.8125rem] break-all text-soft">
                        {project.source.database} on {project.source.host} → {project.target.database} on {project.target.host}
                    </p>
                </div>
                <div className="flex flex-wrap gap-3">
                    {active ? (
                        <Link href={`/runs/${active.id}`} className={look()}>
                            See what is running
                        </Link>
                    ) : (
                        <>
                            <Button kind={places ? 'plain' : 'main'} onClick={() => start('scan')}>
                                {places ? 'Search again' : 'Look for personal data'}
                            </Button>
                            {places && (
                                <Button disabled={open > 0} onClick={() => start('copy')}>
                                    {open > 0 ? `Answer ${open} ${open === 1 ? 'question' : 'questions'} first` : 'Make the copy'}
                                </Button>
                            )}
                        </>
                    )}
                </div>
            </div>

            <section className="mt-10">
                <h2 className="text-lg font-semibold">Personal data</h2>
                {places ? (
                    <>
                        <p className="mt-1 mb-4 text-[0.9375rem] text-soft">
                            {tables.length} tables, looked through on {project.scannedAt && <When at={project.scannedAt} />}
                        </p>
                        <Columns key={project.scannedAt} project={project.id} places={places} choices={choices} />
                    </>
                ) : (
                    <p className="mt-1 text-[0.9375rem] text-soft">Nobody has looked yet. dbsnag reads the real database, and shows names of columns but never a value.</p>
                )}
            </section>

            {places && (
                <section className="mt-10">
                    <h2 className="mb-4 text-lg font-semibold">Rows</h2>
                    <Rows key={JSON.stringify(rows)} project={project.id} tables={tables} rows={rows} links={links} />
                </section>
            )}

            {runs.length > 0 && (
                <section className="mt-10">
                    <h2 className="mb-4 text-lg font-semibold">History</h2>
                    <Card>
                        <ul>
                            {runs.map((run) => (
                                <li key={run.id} className="border-b border-line last:border-0">
                                    <Link href={`/runs/${run.id}`} className="flex flex-wrap items-center gap-x-5 gap-y-1 px-5 py-3 text-[0.9375rem] hover:bg-sunk">
                                        <span className="w-16 font-medium">{runName(run)}</span>
                                        <RunState run={run} />
                                        <span className="ml-auto text-sm text-soft">
                                            {run.startedAt && <When at={run.startedAt} />} · <Took run={run} />
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Card>
                </section>
            )}

            <div className="mt-10 flex flex-wrap gap-3 border-t border-line pt-6">
                <Link href={`/projects/${project.id}/edit`} className={look('plain')}>
                    Change the addresses
                </Link>
                {places && (
                    <>
                        <a href={`/projects/${project.id}/dbsnag.json`} className={look('plain')}>
                            Download dbsnag.json
                        </a>
                        <input
                            ref={file}
                            type="file"
                            accept=".json,application/json"
                            hidden
                            onChange={(event) => {
                                const chosen = event.target.files?.[0];
                                if (chosen) router.post(`/projects/${project.id}/settings`, { file: chosen }, { preserveScroll: 'errors' });
                                event.target.value = '';
                            }}
                        />
                        <Button kind="plain" onClick={() => file.current?.click()}>
                            Upload one
                        </Button>
                    </>
                )}
                <Button kind="bad" disabled={active !== undefined} onClick={() => removal.current?.showModal()}>
                    Remove
                </Button>
            </div>
            {errors.file && (
                <p role="alert" className="mt-3 text-sm text-bad">
                    {errors.file}
                </p>
            )}
            <dialog ref={removal} aria-labelledby="removal" className="m-auto w-[min(28rem,calc(100%-2.5rem))] rounded-xl border border-line bg-card p-6 text-ink backdrop:bg-black/50">
                <h2 id="removal" className="text-lg font-semibold">
                    Remove {project.name}?
                </h2>
                <p className="mt-2 text-soft">Your answers and the history go. Both databases stay as they are.</p>
                <div className="mt-6 flex justify-end gap-3">
                    <Button kind="plain" onClick={() => removal.current?.close()}>
                        Cancel
                    </Button>
                    <Button kind="bad" onClick={() => router.delete(`/projects/${project.id}`)}>
                        Remove it
                    </Button>
                </div>
            </dialog>
        </Layout>
    );
}
