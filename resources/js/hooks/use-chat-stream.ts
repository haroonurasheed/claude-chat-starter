import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import MessageController from '@/actions/App/Http/Controllers/MessageController';
import type { ChatMessage } from '@/types';

/** The exchange in progress, shown until the saved messages are reloaded. */
type Pending = {
    afterId: number;
    question: string;
    reply: string;
    status: ChatMessage['status'];
};

function csrfToken(): string {
    const cookie = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return cookie ? decodeURIComponent(cookie[1]) : '';
}

async function readEvents(
    body: ReadableStream<Uint8Array>,
    onEvent: (event: string, data: string) => void,
) {
    const reader = body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';

    for (;;) {
        const { done, value } = await reader.read();

        if (done) {
            return;
        }

        const blocks = (buffer + decoder.decode(value, { stream: true })).split(
            '\n\n',
        );
        buffer = blocks.pop() ?? '';

        for (const block of blocks) {
            const match = block.match(/^event: (\w+)\ndata: (.*)$/);

            if (match) {
                onEvent(match[1], match[2]);
            }
        }
    }
}

function reloadMessages(): Promise<ChatMessage[]> {
    return new Promise((resolve) => {
        let messages: ChatMessage[] = [];

        router.reload({
            only: ['messages', 'chats', 'conversation'],
            onSuccess: (page) => {
                messages = page.props.messages as ChatMessage[];
            },
            onFinish: () => resolve(messages),
        });
    });
}

export function useChatStream(conversationId: number, saved: ChatMessage[]) {
    const [pending, setPending] = useState<Pending | null>(null);
    const [error, setError] = useState<string | null>(null);
    const abort = useRef<AbortController | null>(null);
    const mounted = useRef(true);

    useEffect(() => {
        mounted.current = true;

        return () => {
            mounted.current = false;
            abort.current?.abort();
        };
    }, []);

    async function send(question: string, onAccepted: () => void) {
        const controller = new AbortController();
        const afterId = saved.at(-1)?.id ?? 0;
        let accepted = false;
        abort.current = controller;

        setError(null);
        setPending({ afterId, question, reply: '', status: 'complete' });

        try {
            const response = await fetch(
                MessageController.store.url(conversationId),
                {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify({ message: question }),
                    signal: controller.signal,
                },
            );

            if (!response.ok || !response.body) {
                const body = await response.json().catch(() => null);

                setError(
                    response.status === 419
                        ? 'Your session expired. Refresh the page.'
                        : (body?.message ?? 'The message could not be sent.'),
                );
                setPending(null);

                return;
            }

            accepted = true;
            onAccepted();

            await readEvents(response.body, (event, data) => {
                const payload = JSON.parse(data);

                if (event === 'delta') {
                    setPending(
                        (current) =>
                            current && {
                                ...current,
                                reply: current.reply + payload.text,
                            },
                    );
                } else if (event === 'error') {
                    setError(payload.message);
                }
            });
        } catch {
            if (!controller.signal.aborted) {
                toast.error('The connection was lost.');
            }
        }

        if (!mounted.current) {
            return;
        }

        const stopped = controller.signal.aborted;

        if (stopped) {
            setPending(
                (current) => current && { ...current, status: 'stopped' },
            );
        }

        // After a Stop the server needs a moment to save the partial reply.
        for (let attempt = 0; attempt < 10; attempt++) {
            const messages = await reloadMessages();
            const isSaved = messages.some(
                (message) =>
                    message.id > afterId && message.role === 'assistant',
            );

            if (isSaved || !accepted || !stopped) {
                break;
            }

            await new Promise((resolve) => setTimeout(resolve, 500));
        }

        setPending(null);
    }

    const messages: ChatMessage[] = pending
        ? [
              ...saved.filter((message) => message.id <= pending.afterId),
              {
                  id: -2,
                  role: 'user',
                  status: 'complete',
                  text: pending.question,
                  cutOff: false,
                  usage: null,
              },
              {
                  id: -1,
                  role: 'assistant',
                  status: pending.status,
                  text: pending.reply || 'Thinking…',
                  cutOff: false,
                  usage: null,
              },
          ]
        : saved;

    return {
        messages,
        error,
        isReplying: pending !== null,
        send,
        stop: () => abort.current?.abort(),
    };
}
