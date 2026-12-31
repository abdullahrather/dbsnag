import { Link, router } from '@inertiajs/react';
import { useRef } from 'react';
import { Findings } from '../parts/Findings';
import Layout from '../parts/Layout';
import { runName, RunState, Took, When } from '../parts/RunState';
import { isActive, type Place, type Report, type Run } from '../parts/types';
import { Button, Card, look, Notice } from '../parts/ui';

type Props = { project: { id: number; name: string; source: Place; target: Place; scannedAt: string | null }; scan: Report | null; runs: Run[] };

export default function Project({ project, scan, runs }: Props) {
    const removal = useRef<HTMLDialogElement>(null);
    const active = runs.find(isActive);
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
                        <Button kind={scan ? 'plain' : 'main'} onClick={() => start('scan')}>
                            {scan ? 'Search again' : 'Look for personal data'}
                        </Button>
                    )}
                </div>
            </div>

            <section className="mt-10">
                <h2 className="text-lg font-semibold">Personal data</h2>
                {scan ? (
                    <>
                        <p className="mt-1 mb-4 text-[0.9375rem] text-soft">
                            {scan.tables.length} tables, looked through on {project.scannedAt && <When at={project.scannedAt} />}
                        </p>
                        {scan.findings.length + scan.questions.length > 0 ? <Findings findings={scan.findings} questions={scan.questions} /> : <Notice tone="good">Nothing personal was found, and nothing is unclear.</Notice>}
                    </>
                ) : (
                    <p className="mt-1 text-[0.9375rem] text-soft">Nobody has looked yet. dbsnag reads the real database, and shows names of columns but never a value.</p>
                )}
            </section>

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
                <Button kind="bad" disabled={active !== undefined} onClick={() => removal.current?.showModal()}>
                    Remove
                </Button>
            </div>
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
