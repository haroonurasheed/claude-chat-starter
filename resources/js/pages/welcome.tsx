import { Head, Link, usePage } from '@inertiajs/react';
import { MessagesSquare, ShieldCheck, Zap } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { login, register } from '@/routes';
import { index as chat } from '@/routes/chat';

const features = [
    {
        icon: MessagesSquare,
        title: 'Your own instructions',
        text: 'Give each chat a role and rules, such as a support agent or a writing helper.',
    },
    {
        icon: Zap,
        title: 'Answers as they are written',
        text: 'Replies appear word by word, and you can stop one at any time.',
    },
    {
        icon: ShieldCheck,
        title: 'Private chats',
        text: 'Each account sees only its own conversations, and can delete them.',
    },
];

export default function Welcome({ canRegister }: { canRegister: boolean }) {
    const { auth, name } = usePage().props;

    return (
        <>
            <Head title="AI chat assistant" />

            <div className="min-h-svh bg-[radial-gradient(ellipse_at_top,var(--accent),transparent_60%)]">
                <div className="mx-auto flex min-h-svh max-w-5xl flex-col px-6">
                    <header className="flex items-center justify-between py-6">
                        <span className="flex items-center gap-2 font-semibold">
                            <AppLogoIcon className="size-7 fill-current text-primary" />
                            {name}
                        </span>

                        {!auth.user && (
                            <Button variant="ghost" asChild>
                                <Link href={login()}>Log in</Link>
                            </Button>
                        )}
                    </header>

                    <main className="flex flex-1 flex-col justify-center gap-12 py-12">
                        <div className="space-y-4 text-center">
                            <h1 className="text-4xl font-semibold tracking-tight text-balance md:text-6xl">
                                An AI assistant{' '}
                                <span className="bg-gradient-to-r from-primary to-fuchsia-500 bg-clip-text text-transparent">
                                    for your work
                                </span>
                            </h1>
                            <p className="mx-auto max-w-xl text-muted-foreground">
                                Ask questions, draft text and get help with
                                code. Powered by Claude.
                            </p>

                            <div className="flex justify-center gap-3 pt-2">
                                {auth.user ? (
                                    <Button asChild>
                                        <Link href={chat()}>Open chat</Link>
                                    </Button>
                                ) : (
                                    <Button asChild>
                                        <Link
                                            href={
                                                canRegister
                                                    ? register()
                                                    : login()
                                            }
                                        >
                                            {canRegister
                                                ? 'Get started'
                                                : 'Log in'}
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </div>

                        <ul className="grid gap-4 md:grid-cols-3">
                            {features.map((feature) => (
                                <li
                                    key={feature.title}
                                    className="rounded-2xl border bg-card p-6 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
                                >
                                    <feature.icon className="mb-4 size-6 text-primary" />
                                    <h2 className="font-medium">
                                        {feature.title}
                                    </h2>
                                    <p className="mt-2 text-sm text-muted-foreground">
                                        {feature.text}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </main>

                    <footer className="py-6 text-center text-xs text-muted-foreground">
                        AI replies can be wrong. Check important information.
                    </footer>
                </div>
            </div>
        </>
    );
}
