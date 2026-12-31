import { Link } from '@inertiajs/react';
import Layout from '../parts/Layout';
import { RunState, When } from '../parts/RunState';
import type { Place, Run } from '../parts/types';
import { Badge, look } from '../parts/ui';

type Item = { id: number; name: string; source: Place; target: Place; lastRun: Run | null; open: number };

export default function Home({ projects }: { projects: Item[] }) {
    if (projects.length === 0) {
        return (
            <Layout title="Databases">
                <div className="rise mx-auto max-w-lg py-12 text-center sm:py-20">
                    <h1 className="text-2xl font-semibold tracking-tight">Your first test copy</h1>
                    <p className="mt-3 text-soft">Say which database you want a copy of and where it should go. dbsnag then looks for personal data, asks you about what it can't judge, and makes the copy with made-up people.</p>
                    <Link href="/projects/create" className={look('main', 'mt-7')}>
                        Add a database
                    </Link>
                </div>
            </Layout>
        );
    }

    return (
        <Layout title="Databases">
            <div className="flex flex-wrap items-center justify-between gap-4">
                <h1 className="text-2xl font-semibold tracking-tight">Databases</h1>
                <Link href="/projects/create" className={look()}>
                    Add a database
                </Link>
            </div>
            <ul className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {projects.map(({ id, name, source, target, lastRun, open }, i) => (
                    <li key={id} className="rise" style={{ animationDelay: `${i * 40}ms` }}>
                        <Link href={`/projects/${id}`} className="flex h-full flex-col gap-4 rounded-xl border border-line bg-card p-5 transition hover:-translate-y-0.5 hover:border-teal hover:shadow-lg hover:shadow-teal/5">
                            <span className="text-lg font-semibold break-words">{name}</span>
                            <span className="space-y-1 font-mono text-[0.8125rem] text-soft">
                                <span className="block truncate">
                                    {source.database} on {source.host}
                                </span>
                                <span className="block truncate">
                                    → {target.database} on {target.host}
                                </span>
                            </span>
                            <span className="mt-auto flex flex-wrap items-center gap-2 text-sm text-soft">
                                {open > 0 && lastRun?.status === 'done' ? <Badge tone="ask">{open === 1 ? '1 question' : `${open} questions`}</Badge> : lastRun ? <RunState run={lastRun} /> : <Badge>New</Badge>}
                                {lastRun?.finishedAt && <When at={lastRun.finishedAt} />}
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </Layout>
    );
}
