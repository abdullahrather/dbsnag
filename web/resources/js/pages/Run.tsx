import { Link, router, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import Layout from '../parts/Layout';
import Result from '../parts/Result';
import { runName, RunState, Took, When } from '../parts/RunState';
import { isActive, type Report, type Run as RunType } from '../parts/types';
import { Button, Card, look, Notice } from '../parts/ui';

type Props = { run: RunType & { log: string; report: Report | null }; project: { id: number; name: string } };

export default function Run({ run, project }: Props) {
    const { start, stop } = usePoll(1000, { only: ['run'] }, { autoStart: false });
    const isRunning = isActive(run);
    useEffect(() => {
        if (isRunning) start();
        else stop();
        return stop;
    }, [isRunning]);

    return (
        <Layout title={`${runName(run)} of ${project.name}`}>
            <Link href={`/projects/${project.id}`} className="text-sm font-medium text-teal hover:underline">
                ← {project.name}
            </Link>
            <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-3">
                <h1 className="text-2xl font-semibold tracking-tight">{runName(run)}</h1>
                <span role="status">
                    <RunState run={run} />
                </span>
                <span className="text-sm text-soft">
                    {run.startedAt && <When at={run.startedAt} />} · <Took run={run} />
                </span>
                <span className="ml-auto">
                    {isRunning ? (
                        <Button kind="bad" disabled={run.status === 'stopping'} onClick={() => router.post(`/runs/${run.id}/stop`)}>
                            Stop
                        </Button>
                    ) : (
                        <Link href={`/projects/${project.id}`} className={look()}>
                            {run.kind === 'scan' && run.status === 'done' ? 'Look at the result' : `Back to ${project.name}`}
                        </Link>
                    )}
                </span>
            </div>
            {run.status === 'asked' && (
                <div className="mt-6">
                    <Notice tone="ask">Nothing was copied. There are new questions, because the database or the rows have changed: answer them on the page of {project.name}.</Notice>
                </div>
            )}
            {run.kind === 'copy' && run.report && (run.status === 'done' || run.status === 'left') && (
                <div className="mt-6">
                    <Result report={run.report} project={project.id} />
                </div>
            )}
            {run.status === 'failed' && (
                <div className="mt-6">
                    <Notice tone="bad">It broke off. The last lines below say why.</Notice>
                </div>
            )}
            {!isRunning && run.kind === 'copy' && <h2 className="mt-8 text-lg font-semibold">What dbsnag said</h2>}
            <Card aria-label="What dbsnag says" className="mt-3 overflow-x-auto">
                <pre className="min-h-40 p-5 font-mono text-[0.8125rem] leading-relaxed" tabIndex={0}>
                    {run.log || (run.status === 'waiting' ? 'Waiting for its turn…' : isRunning ? 'Looking through the tables…' : 'It said nothing.')}
                </pre>
            </Card>
        </Layout>
    );
}
