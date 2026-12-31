import { useEffect, useState } from 'react';

const rows = [
    ['first_name', 'Marlene', 'Zelodric'],
    ['email', 'marlene@falkenrath.example', 'coridra.thornenby@example.org'],
    ['phone', '+49 151 23456789', '+49 0380 57752996'],
    ['note', 'Please call Marlene Falkenrath', 'Please call Zelodric Kestenowald'],
] as const;

const signs = 'abcdefghijkmnopqrstuvwxyz0123456789';

/** One customer, whose personal values turn into made-up ones. */
export default function Swap() {
    const [step, setStep] = useState(0);
    const [isReal, setIsReal] = useState(true);
    const isStill = matchMedia('(prefers-reduced-motion: reduce)').matches;

    useEffect(() => {
        if (isStill) return;
        const timer = setInterval(() => {
            setStep((before) => {
                if (before < 70) return before + 1;
                setIsReal((was) => !was);
                return 0;
            });
        }, 60);
        return () => clearInterval(timer);
    }, [isStill]);

    const value = (real: string, made: string, i: number) => {
        if (isStill) return made;
        const [from, to] = isReal ? [real, made] : [made, real];
        const done = Math.max(0, step - 22 - i * 5) * 1.6;
        const length = done === 0 ? from.length : Math.max(to.length, Math.round(from.length));
        return Array.from({ length }, (_, at) => (done === 0 ? from[at] : at < done ? (to[at] ?? '') : at < done + 6 ? signs[(step * 7 + at * 13) % signs.length] : (from[at] ?? ''))).join('');
    };

    return (
        <div aria-hidden className="w-full max-w-md overflow-hidden rounded-xl border border-line bg-card font-mono text-[0.8125rem] shadow-xl shadow-teal/5">
            <div className="border-b border-line bg-sunk px-4 py-2.5 text-soft">customers</div>
            {rows.map(([column, real, made], i) => (
                <div key={column} className="grid grid-cols-[6.5rem_1fr] gap-3 border-b border-line px-4 py-3 last:border-0">
                    <span className="text-soft">{column}</span>
                    <span className="truncate text-teal">{value(real, made, i)}</span>
                </div>
            ))}
        </div>
    );
}
