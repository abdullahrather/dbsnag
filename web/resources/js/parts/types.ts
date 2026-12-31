export type Place = { host: string; port: number; database: string; user: string; hasPassword: boolean };
export type Status = 'waiting' | 'running' | 'stopping' | 'stopped' | 'done' | 'left' | 'asked' | 'failed';
export type Run = { id: number; kind: 'scan' | 'copy'; status: Status; startedAt: string | null; finishedAt: string | null };
export type Finding = { table: string; column: string; path: string | null; kind: string; certainty: 'sure' | 'likely' | 'possible'; inside: boolean; reason: string };
export type Question = { table: string; column: string; path: string | null; reason: string };
export type Report = {
    result: string;
    findings: Finding[];
    questions: Question[];
    links: { from: string; to: string }[];
    tables: { table: string; rows: number; looked_at: number; copied: number | null }[];
    left: { place: string; number: number }[];
    allowed: { place: string; reason: string }[];
    replaced: { kind: string; number: number; unchanged: number }[];
    nothing_found_in: string[];
};

export const isActive = (run: Run) => ['waiting', 'running', 'stopping'].includes(run.status);
