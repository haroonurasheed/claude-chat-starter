import { Head, router, usePage } from '@inertiajs/react';
import { Code, Lightbulb, Mail, SlidersHorizontal } from 'lucide-react';
import { useState } from 'react';
import ConversationController from '@/actions/App/Http/Controllers/ConversationController';
import AppLogoIcon from '@/components/app-logo-icon';
import { Composer } from '@/components/chat/composer';
import InputError from '@/components/input-error';
import { holdFirstMessage } from '@/lib/first-message';
import { index } from '@/routes/chat';

const suggestions = [
    {
        icon: Mail,
        title: 'Write an email',
        prompt: 'Write a polite email to a customer whose order will be two days late.',
    },
    {
        icon: Lightbulb,
        title: 'Get ideas',
        prompt: 'Give me five ideas to get more customers for a small business.',
    },
    {
        icon: Code,
        title: 'Help with code',
        prompt: 'Show me how to validate a form request in Laravel, with a short example.',
    },
];

export default function ChatIndex({
    maxMessageChars,
}: {
    maxMessageChars: number;
}) {
    const { auth, errors } = usePage().props;
    const [message, setMessage] = useState('');
    const [instructions, setInstructions] = useState('');
    const [showInstructions, setShowInstructions] = useState(false);
    const [creating, setCreating] = useState(false);

    function start() {
        if (creating) {
            return;
        }

        holdFirstMessage(message);
        router.post(
            ConversationController.store.url(),
            { system_prompt: instructions },
            {
                onStart: () => setCreating(true),
                onError: () => holdFirstMessage(null),
                onFinish: () => setCreating(false),
            },
        );
    }

    return (
        <>
            <Head title="New chat" />

            <div className="mx-auto flex w-full max-w-2xl flex-1 flex-col justify-center gap-8 p-4">
                <div className="space-y-3 text-center">
                    <div className="mx-auto flex size-14 items-center justify-center rounded-2xl bg-primary text-primary-foreground shadow-lg shadow-primary/30">
                        <AppLogoIcon className="size-8 fill-current" />
                    </div>
                    <h1 className="text-3xl font-semibold tracking-tight">
                        Hello, {auth.user.name.split(' ')[0]}
                    </h1>
                    <p className="text-muted-foreground">
                        How can I help you today?
                    </p>
                </div>

                <div className="space-y-3">
                    <Composer
                        value={message}
                        onChange={setMessage}
                        onSubmit={start}
                        maxLength={maxMessageChars}
                    />

                    <button
                        type="button"
                        onClick={() => setShowInstructions(!showInstructions)}
                        aria-expanded={showInstructions}
                        className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <SlidersHorizontal className="size-4" />
                        Custom instructions
                    </button>

                    {showInstructions && (
                        <div className="space-y-1">
                            <textarea
                                aria-label="Custom instructions"
                                rows={4}
                                maxLength={maxMessageChars}
                                value={instructions}
                                onChange={(event) =>
                                    setInstructions(event.target.value)
                                }
                                placeholder="How should Claude behave in this chat? These cannot be changed later."
                                className="w-full rounded-xl border bg-card p-3 text-sm outline-none placeholder:text-muted-foreground focus-visible:border-ring"
                            />
                            <InputError message={errors.system_prompt} />
                        </div>
                    )}
                </div>

                <ul className="grid gap-3 sm:grid-cols-3">
                    {suggestions.map((suggestion) => (
                        <li key={suggestion.title}>
                            <button
                                type="button"
                                onClick={() => setMessage(suggestion.prompt)}
                                className="h-full w-full rounded-xl border bg-card p-4 text-left transition hover:-translate-y-0.5 hover:border-ring hover:shadow-md"
                            >
                                <suggestion.icon className="size-5 text-primary" />
                                <span className="mt-3 block text-sm font-medium">
                                    {suggestion.title}
                                </span>
                                <span className="mt-1 line-clamp-2 block text-xs text-muted-foreground">
                                    {suggestion.prompt}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}

ChatIndex.layout = {
    breadcrumbs: [{ title: 'New chat', href: index() }],
};
