import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { Answered } from './types';
import { Badge, Card, input, Notice } from './ui';

const words: Record<string, string> = {
    keep: 'Nothing personal: stays as it is',
    text: 'A text: replace what is recognised',
    filler: 'A text: replace every word',
    empty: 'Leave it empty',
};

type Props = { project: number; places: Answered[]; choices: { kinds: string[]; others: string[] } };

/** What is in each column, and what happens to it */
export default function Columns({ project, places, choices }: Props) {
    const open = places.filter((place) => place.isOpen);
    const [wantsAll, setWantsAll] = useState(open.length === 0);
    // An answered question stays where it is until the page is opened again, so it can still be changed.
    const [asked] = useState(() => new Set(open.map(nameOf)));
    const shown = places.filter((place) => wantsAll || place.isOpen || asked.has(nameOf(place)));
    const tables = [...new Set(shown.map((place) => place.table))];

    const say = (which: Answered[], answer: string | null) =>
        router.put(`/projects/${project}/columns`, { places: which.map(({ table, column, path }) => ({ table, column, path })), answer }, { preserveScroll: true, preserveState: true });

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center gap-3">
                <div role="group" aria-label="Which columns to show" className="flex rounded-lg border border-line bg-sunk p-1 text-sm font-medium">
                    {[false, true].map((all) => (
                        <button key={String(all)} type="button" aria-pressed={wantsAll === all} onClick={() => setWantsAll(all)} className="min-h-8 rounded-md px-3 text-soft transition aria-pressed:bg-card aria-pressed:text-ink aria-pressed:shadow-sm">
                            {all ? `Everything (${places.length})` : `Questions (${asked.size})`}
                        </button>
                    ))}
                </div>
                <span role="status" className="text-sm text-soft">
                    {open.length > 0 ? `${open.length} still to answer` : 'All answered'}
                </span>
            </div>
            {!wantsAll && open.length > 0 && <p className="max-w-3xl text-[0.9375rem] text-soft">dbsnag found no name, address or number in these columns, or isn't sure. You know what is in them. The pattern shows what a value is made of: x is a letter, 9 a digit.</p>}
            {shown.length === 0 && <Notice tone="good">{places.length === 0 ? 'Nothing personal was found, and nothing is unclear.' : 'There are no questions.'}</Notice>}
            {tables.map((table) => {
                const rows = shown.filter((place) => place.table === table);
                const left = rows.filter((place) => place.isOpen);

                return (
                    <Card key={table} aria-label={table} className="overflow-hidden">
                        <div className="flex min-h-12 flex-wrap items-center justify-between gap-x-4 border-b border-line bg-sunk px-5 py-1.5">
                            <h3 className="font-mono text-sm font-medium break-all">{table}</h3>
                            {left.length > 1 && (
                                <button type="button" onClick={() => say(left, 'keep')} className="min-h-8 text-sm font-medium text-teal hover:underline">
                                    Nothing personal in the other {left.length}
                                </button>
                            )}
                        </div>
                        <ul>
                            {rows.map((place) => (
                                <li key={nameOf(place)} className={`grid gap-x-6 gap-y-2 border-b border-l-3 border-b-line px-5 py-3 transition-colors last:border-b-0 md:grid-cols-[minmax(0,1fr)_19rem_minmax(0,1.3fr)] md:items-center ${place.isOpen ? 'border-l-ask' : 'border-l-transparent'}`}>
                                    <span className="font-mono text-sm break-all">
                                        {place.column}
                                        {place.path !== null && <span className="text-soft"> › {place.path}</span>}
                                    </span>
                                    <select
                                        aria-label={`What is in ${nameOf(place)}`}
                                        value={place.answer ?? ''}
                                        onChange={(event) => say([place], event.target.value || null)}
                                        className={`${input} w-full ${place.answer ? 'font-medium' : ''} ${place.isOpen ? 'border-ask' : ''}`}
                                    >
                                        <option value="">{place.isOpen ? 'What is in it?' : place.answer ? 'Take the answer back' : place.found.length > 0 ? `Found: ${place.found.join(', ')}` : 'Replace what is recognised'}</option>
                                        <optgroup label="Personal: gets made up anew">
                                            {choices.kinds.map((kind) => (
                                                <option key={kind} value={kind}>
                                                    {kind.charAt(0).toUpperCase() + kind.slice(1)}
                                                </option>
                                            ))}
                                        </optgroup>
                                        <optgroup label="Or">
                                            {choices.others.map((other) => (
                                                <option key={other} value={other}>
                                                    {words[other] ?? other}
                                                </option>
                                            ))}
                                        </optgroup>
                                    </select>
                                    <span className="text-sm break-words text-soft">{place.answer ? <Badge>You said so</Badge> : place.reason}</span>
                                </li>
                            ))}
                        </ul>
                    </Card>
                );
            })}
        </div>
    );
}

const nameOf = (at: Answered) => `${at.table}.${at.column}${at.path === null ? '' : ` › ${at.path}`}`;
