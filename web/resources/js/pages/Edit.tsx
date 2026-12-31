import { Link, useForm } from '@inertiajs/react';
import Layout from '../parts/Layout';
import type { Kind, Place } from '../parts/types';
import { Button, Card, Field, look } from '../parts/ui';

type Given = { host: string; port: string; database: string; user: string; password: string };
type Values = { name: string; kind: Kind; source: Given; target: Given };

const kinds: Record<Kind, { label: string; port: string }> = { mysql: { label: 'MySQL or MariaDB', port: '3306' }, postgres: { label: 'PostgreSQL', port: '5432' } };

const given = (place?: Place): Given => ({ host: place?.host ?? '', port: String(place?.port ?? 3306), database: place?.database ?? '', user: place?.user ?? '', password: '' });

export default function Edit({ project }: { project: { id: number; name: string; source: Place; target: Place } | null }) {
    const form = useForm<Values>({ name: project?.name ?? '', kind: project?.source.kind ?? 'mysql', source: given(project?.source), target: given(project?.target) });
    const errors = form.errors as Record<string, string | undefined>;

    const choose = (kind: Kind) => {
        // A port that was typed in stays.
        const moved = (place: Given): Given => (place.port === kinds[form.data.kind].port ? { ...place, port: kinds[kind].port } : place);
        form.setData({ ...form.data, kind, source: moved(form.data.source), target: moved(form.data.target) });
    };

    const place = (which: 'source' | 'target', title: string, about: string) => {
        const input = (field: keyof Given, label: string, more: Partial<React.ComponentProps<typeof Field>> = {}) => (
            <Field
                id={`${which}.${field}`}
                label={label}
                required={field !== 'password'}
                autoComplete="off"
                spellCheck={false}
                autoCapitalize="none"
                value={form.data[which][field]}
                onChange={(event) => form.setData(which, { ...form.data[which], [field]: event.target.value })}
                error={errors[`${which}.${field}`]}
                {...more}
            />
        );

        return (
            <Card aria-labelledby={which} className="p-5 sm:p-6">
                <h2 id={which} className="text-lg font-semibold">
                    {title}
                </h2>
                <p className="mt-1 mb-5 text-[0.9375rem] text-soft">{about}</p>
                <div className="grid gap-4 sm:grid-cols-[1fr_7rem]">
                    {input('host', 'Server', { placeholder: 'db.example.org' })}
                    {input('port', 'Port', { inputMode: 'numeric' })}
                    <div className="sm:col-span-2">{input('database', 'Database')}</div>
                    <div className="grid gap-4 sm:col-span-2 sm:grid-cols-2">
                        {input('user', 'User')}
                        {input('password', 'Password', { type: 'password', autoComplete: 'new-password', hint: project?.[which].hasPassword ? 'Leave it empty to keep the one you gave' : undefined })}
                    </div>
                </div>
            </Card>
        );
    };

    return (
        <Layout title={project ? `Change ${project.name}` : 'Add a database'}>
            <form
                className="mx-auto max-w-5xl space-y-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (project) form.put(`/projects/${project.id}`, { preserveScroll: 'errors' });
                    else form.post('/projects', { preserveScroll: 'errors' });
                }}
            >
                <h1 className="text-2xl font-semibold tracking-tight">{project ? `Change ${project.name}` : 'Add a database'}</h1>
                <div className="max-w-md">
                    <Field id="name" label="Name" hint="Only for you, such as Webshop" required maxLength={100} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={errors.name} />
                </div>
                <fieldset>
                    <legend className="mb-1.5 text-sm font-medium">Kind of both databases</legend>
                    <div className="flex flex-wrap gap-2">
                        {(Object.keys(kinds) as Kind[]).map((kind) => (
                            <label
                                key={kind}
                                className="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border border-line bg-card px-4 text-[0.9375rem] transition hover:border-soft has-checked:border-teal has-checked:bg-mint has-checked:text-teal has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-teal"
                            >
                                <input type="radio" name="kind" value={kind} checked={form.data.kind === kind} onChange={() => choose(kind)} className="accent-teal" />
                                {kinds[kind].label}
                            </label>
                        ))}
                    </div>
                </fieldset>
                <div className="grid gap-6 lg:grid-cols-2">
                    {place('source', 'The real database', 'It is only read. A user who may only read it is enough.')}
                    {place('target', 'The test copy', 'A database that is still empty. Later copies replace the earlier one.')}
                </div>
                <div className="flex flex-wrap gap-3">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? 'Connecting to both…' : 'Save'}
                    </Button>
                    <Link href={project ? `/projects/${project.id}` : '/'} className={look('plain')}>
                        Cancel
                    </Link>
                </div>
            </form>
        </Layout>
    );
}
