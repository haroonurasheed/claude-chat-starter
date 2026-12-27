import { Message } from '@/components/chat/message';
import type { ChatMessage } from '@/types';

export function MessageList({ messages }: { messages: ChatMessage[] }) {
    if (messages.length === 0) {
        return (
            <p className="py-16 text-center text-sm text-muted-foreground">
                Send a message to start this chat.
            </p>
        );
    }

    return (
        <ul className="space-y-6">
            {messages.map((message) => (
                <Message key={message.id} message={message} />
            ))}
        </ul>
    );
}
