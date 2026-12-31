import type { Finding, Question } from './types';
import { Badge, Card } from './ui';

export const placeOf = (at: { table: string; column: string; path: string | null }) => `${at.table}.${at.column}${at.path === null ? '' : ` › ${at.path}`}`;

/** Everything that was found or is unclear, by table */
export function Findings({ findings, questions }: { findings: Finding[]; questions: Question[] }) {
    const asked = new Set(questions.map(placeOf));
    const rows = [
        ...questions.map((question) => ({ ...question, badge: <Badge tone="ask">Your answer needed</Badge> })),
        ...findings
            .filter((finding) => !asked.has(placeOf(finding)))
            .map((finding) => ({
                ...finding,
                badge: (
                    <Badge tone="good">
                        {finding.kind}
                        {finding.inside && ' in texts'}
                    </Badge>
                ),
            })),
    ];
    const tables = [...new Set(rows.map((row) => row.table))].sort();

    return (
        <div className="space-y-4">
            {tables.map((table) => (
                <Card key={table} aria-label={table} className="overflow-hidden">
                    <h3 className="border-b border-line bg-sunk px-5 py-3 font-mono text-sm font-medium break-all">{table}</h3>
                    <ul>
                        {rows
                            .filter((row) => row.table === table)
                            .map((row, i) => (
                                <li key={i} className="grid gap-x-6 gap-y-1.5 border-b border-line px-5 py-3 last:border-0 sm:grid-cols-[minmax(0,1fr)_11rem_minmax(0,1.6fr)] sm:items-center">
                                    <span className="font-mono text-sm break-all">
                                        {row.column}
                                        {row.path !== null && <span className="text-soft"> › {row.path}</span>}
                                    </span>
                                    <span>{row.badge}</span>
                                    <span className="text-sm break-words text-soft">{row.reason}</span>
                                </li>
                            ))}
                    </ul>
                </Card>
            ))}
        </div>
    );
}
