import { useEffect, useState } from 'react';
import { isActive, type Run, type Status } from './types';
import { Badge } from './ui';

const states: Record<Status, [string, 'good' | 'ask' | 'bad' | 'plain']> = {
    waiting: ['Waiting', 'plain'],
    running: ['Running', 'good'],
    stopping: ['Stopping', 'plain'],
    stopped: ['Stopped', 'plain'],
    done: ['Done', 'good'],
    left: ['Real values left', 'bad'],
    asked: ['Open questions', 'ask'],
    failed: ['Failed', 'bad'],
};

export function RunState({ run }: { run: Run }) {
    const [text, tone] = states[run.status];

    return (
        <Badge tone={tone}>
            {isActive(run) && <span className="size-2 animate-pulse rounded-full bg-current" />}
            {run.kind === 'copy' && run.status === 'done' ? 'Clean' : text}
        </Badge>
    );
}

export const runName = (run: Run) => (run.kind === 'scan' ? 'Search' : 'Copy');

export function When({ at }: { at: string }) {
    const date = new Date(at);

    return <time dateTime={at}>{date.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })}</time>;
}

/** How long it took, or how long it has been running */
export function Took({ run }: { run: Run }) {
    const [now, setNow] = useState(() => Date.now());
    const isRunning = isActive(run);
    useEffect(() => {
        if (!isRunning) return;
        const timer = setInterval(() => setNow(Date.now()), 1000);
        return () => clearInterval(timer);
    }, [isRunning]);
    if (!run.startedAt) return null;
    const seconds = Math.max(0, Math.round(((run.finishedAt ? Date.parse(run.finishedAt) : now) - Date.parse(run.startedAt)) / 1000));
    const [h, m, s] = [Math.floor(seconds / 3600), Math.floor(seconds / 60) % 60, seconds % 60];

    return <span className="tabular-nums">{[h && `${h} h`, (h || m) && `${m} min`, !h && `${s} s`].filter(Boolean).join(' ')}</span>;
}
