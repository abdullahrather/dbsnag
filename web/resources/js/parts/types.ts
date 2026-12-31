export type Kind = 'mysql' | 'postgres';
export type Place = { kind: Kind; host: string; port: number; database: string; user: string; hasPassword: boolean };
export type Status = 'waiting' | 'running' | 'stopping' | 'stopped' | 'done' | 'left' | 'asked' | 'failed';
export type Run = { id: number; kind: 'scan' | 'copy'; status: Status; startedAt: string | null; finishedAt: string | null };
export type Report = {
    result: string;
    questions: PlaceName[];
    links: { from: string; to: string }[];
    tables: { table: string; rows: number; looked_at: number; copied: number | null }[];
    left: { place: string; number: number }[];
    allowed: { place: string; reason: string }[];
    replaced: { kind: string; number: number; unchanged: number }[];
    nothing_found_in: string[];
};

export const isActive = (run: Run) => ['waiting', 'running', 'stopping'].includes(run.status);

export type PlaceName = { table: string; column: string; path: string | null };
export type Answered = PlaceName & { found: string[]; reason: string; isOpen: boolean; answer: string | null };
export type LinkQuestion = { from: string; to: string; answer: string | null };
