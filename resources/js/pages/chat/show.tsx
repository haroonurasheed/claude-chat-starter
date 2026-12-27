import { Form, Head, setLayoutProps } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import ConversationController from '@/actions/App/Http/Controllers/ConversationController';
import { Composer } from '@/components/chat/composer';
import { MessageList } from '@/components/chat/message-list';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useAutoScroll } from '@/hooks/use-auto-scroll';
import { useChatStream } from '@/hooks/use-chat-stream';
import { takeFirstMessage } from '@/lib/first-message';
import { show } from '@/routes/chat';
import type { ChatMessage, Conversation } from '@/types';

function Thread({
    conversationId,
    messages,
    maxMessageChars,
}: {
    conversationId: number;
    messages: ChatMessage[];
    maxMessageChars: number;
}) {
    const chat = useChatStream(conversationId, messages);
    const end = useAutoScroll(chat.messages);
    const [text, setText] = useState('');

    const send = (message: string) => chat.send(message, () => setText(''));

    // Send what was typed on the new chat screen. Deferred, so that React's
    // development double-mount cannot abort the request.
    useEffect(() => {
        const timer = setTimeout(() => {
            const first = takeFirstMessage();

            if (first) {
                setText(first);
                void send(first);
            }
        });

        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <>
            <div className="flex-1">
                <MessageList messages={chat.messages} />
            </div>

            <div className="sticky bottom-0 bg-gradient-to-t from-background from-80% pt-4 pb-3">
                <Composer
                    value={text}
                    onChange={setText}
                    onSubmit={() => void send(text)}
                    onStop={chat.stop}
                    isReplying={chat.isReplying}
                    error={chat.error}
                    maxLength={maxMessageChars}
                />
                <p className="pt-2 text-center text-xs text-muted-foreground">
                    AI replies can be wrong. Check important information.
                </p>
            </div>
            <div ref={end} />
        </>
    );
}

function DeleteChat({ conversationId }: { conversationId: number }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    className="text-muted-foreground"
                >
                    <Trash2 />
                    Delete chat
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Delete this chat?</DialogTitle>
                <DialogDescription>
                    The chat and all of its messages will be permanently
                    deleted.
                </DialogDescription>
                <Form {...ConversationController.destroy.form(conversationId)}>
                    {({ processing }) => (
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="secondary">
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button variant="destructive" disabled={processing}>
                                Delete chat
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function ChatShow({
    conversation,
    messages,
    maxMessageChars,
}: {
    conversation: Conversation;
    messages: ChatMessage[];
    maxMessageChars: number;
}) {
    setLayoutProps({
        breadcrumbs: [
            { title: conversation.title, href: show(conversation.id) },
        ],
    });

    return (
        <>
            <Head title={conversation.title} />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 px-4 pt-3">
                <div className="flex items-start justify-between gap-4">
                    {conversation.system_prompt ? (
                        <details className="min-w-0 text-sm text-muted-foreground">
                            <summary className="cursor-pointer py-1.5">
                                Instructions for this chat
                            </summary>
                            <p className="rounded-xl border bg-card p-3 whitespace-pre-wrap">
                                {conversation.system_prompt}
                            </p>
                        </details>
                    ) : (
                        <span />
                    )}
                    <DeleteChat conversationId={conversation.id} />
                </div>

                <Thread
                    key={conversation.id}
                    conversationId={conversation.id}
                    messages={messages}
                    maxMessageChars={maxMessageChars}
                />
            </div>
        </>
    );
}
