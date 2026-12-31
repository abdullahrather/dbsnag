import type { ComponentProps, ReactNode } from 'react';

const looks = {
    main: 'bg-teal text-on-teal hover:brightness-110',
    plain: 'border border-line bg-card hover:border-teal',
    bad: 'border border-line bg-card text-bad hover:border-bad',
};

export const look = (kind: keyof typeof looks = 'main', extra = '') =>
    `inline-flex min-h-10 items-center justify-center gap-2 rounded-lg px-4 text-[0.9375rem] font-medium whitespace-nowrap transition active:translate-y-px disabled:pointer-events-none disabled:opacity-55 ${looks[kind]} ${extra}`;

export function Button({ kind = 'main', className = '', ...rest }: ComponentProps<'button'> & { kind?: keyof typeof looks }) {
    return <button type="button" {...rest} className={look(kind, className)} />;
}

export function Field({ label, hint, error, id, className = '', ...rest }: ComponentProps<'input'> & { label: string; hint?: ReactNode; error?: string; id: string }) {
    return (
        <div>
            <label htmlFor={id} className="mb-1.5 block text-sm font-medium">
                {label}
            </label>
            <input
                id={id}
                name={id}
                aria-invalid={error !== undefined}
                aria-describedby={hint || error ? `${id}-more` : undefined}
                {...rest}
                className={`block min-h-11 w-full rounded-lg border border-line bg-card px-3 text-base transition placeholder:text-soft/70 hover:border-soft aria-invalid:border-bad ${className}`}
            />
            {(hint || error) && (
                <p id={`${id}-more`} className={`mt-1.5 text-sm ${error ? 'text-bad' : 'text-soft'}`}>
                    {error ?? hint}
                </p>
            )}
        </div>
    );
}

export function Card({ className = '', ...rest }: ComponentProps<'section'>) {
    return <section {...rest} className={`rounded-xl border border-line bg-card ${className}`} />;
}

export const input = 'min-h-10 rounded-lg border border-line bg-card px-3 text-[0.9375rem] transition hover:border-soft aria-invalid:border-bad';

const tones = { good: 'bg-mint text-teal', ask: 'bg-ask-back text-ask', bad: 'bg-bad-back text-bad', plain: 'bg-sunk text-soft' };

export function Badge({ tone = 'plain', children }: { tone?: keyof typeof tones; children: ReactNode }) {
    return <span className={`inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-sm font-medium whitespace-nowrap ${tones[tone]}`}>{children}</span>;
}

export function Notice({ tone = 'plain', children }: { tone?: keyof typeof tones; children: ReactNode }) {
    return <div className={`rounded-lg px-4 py-3 text-[0.9375rem] ${tones[tone]}`}>{children}</div>;
}
