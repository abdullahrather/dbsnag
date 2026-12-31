import { Head, useForm } from '@inertiajs/react';
import { Logo } from '../parts/Layout';
import Swap from '../parts/Swap';
import { Button, Field } from '../parts/ui';

export default function SignIn({ isNew }: { isNew: boolean }) {
    const form = useForm({ name: '', password: '', password_confirmation: '' });

    return (
        <main className="grid min-h-dvh lg:grid-cols-[1fr_1.1fr]">
            <Head title={isNew ? 'Your account' : 'Sign in'} />
            <div className="flex flex-col px-5 py-6 sm:px-10">
                <Logo />
                <form
                    className="rise m-auto w-full max-w-sm space-y-5 py-12"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(isNew ? '/setup' : '/login', { onFinish: () => form.reset('password', 'password_confirmation') });
                    }}
                >
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">{isNew ? 'Make your account' : 'Sign in'}</h1>
                        {isNew && <p className="mt-2 text-soft">It is the only account here, and it can see the addresses of your databases. So choose a good password.</p>}
                    </div>
                    <Field id="name" label="Name" autoComplete="username" autoFocus required maxLength={60} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                    <Field
                        id="password"
                        label="Password"
                        type="password"
                        autoComplete={isNew ? 'new-password' : 'current-password'}
                        required
                        value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)}
                        error={form.errors.password}
                        hint={isNew ? 'At least 12 characters' : undefined}
                    />
                    {isNew && (
                        <Field
                            id="password_confirmation"
                            label="Password once more"
                            type="password"
                            autoComplete="new-password"
                            required
                            value={form.data.password_confirmation}
                            onChange={(e) => form.setData('password_confirmation', e.target.value)}
                        />
                    )}
                    <Button type="submit" disabled={form.processing} className="w-full">
                        {isNew ? 'Make the account' : 'Sign in'}
                    </Button>
                </form>
            </div>
            <div className="hidden flex-col items-center justify-center gap-8 border-l border-line bg-sunk p-10 lg:flex">
                <Swap />
                <p className="max-w-md text-center text-lg text-balance text-soft">Test copies of your databases, without the real people in them.</p>
            </div>
        </main>
    );
}
