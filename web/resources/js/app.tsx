import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';

const pages = import.meta.glob<{ default: ComponentType }>('./pages/*.tsx');

void createInertiaApp({
    title: (title) => (title ? `${title} · dbsnag` : 'dbsnag'),
    resolve: async (name) => {
        const load = pages[`./pages/${name}.tsx`];
        if (!load) throw new Error(`There is no page ${name}.`);
        return (await load()).default;
    },
    setup: ({ el, App, props }) => createRoot(el).render(<App {...props} />),
    progress: { color: '#0FA38F', delay: 150 },
});
