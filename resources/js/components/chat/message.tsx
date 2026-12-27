import AppLogoIcon from '@/components/app-logo-icon';
import { CopyButton } from '@/components/chat/copy-button';
import { Markdown } from '@/components/chat/markdown';
import { cn } from '@/lib/utils';
import type { ChatMessage } from '@/types';

/** A message the user sent, shown exactly as typed. */
function Question({ message }: { message: ChatMessage }) {
    return (
        <li className="flex justify-end">
            <p className="max-w-[85%] rounded-2xl rounded-br-md bg-primary px-4 py-2.5 text-sm break-words whitespace-pre-wrap text-primary-foreground">
                <span className="sr-only">You: </span>
                {message.text}
            </p>
        </li>
    );
}

/** Claude writes Markdown. */
function Reply({ message }: { message: ChatMessage }) {
    const isWaiting = message.id === -1 && message.text === 'Thinking…';

    return (
        <li className="flex gap-3">
            <div
                aria-hidden
                className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-accent text-primary"
            >
                <AppLogoIcon className="size-5 fill-current" />
            </div>

            <div className="min-w-0 flex-1 space-y-2 pt-1">
                <span className="sr-only">Claude:</span>

                {message.status === 'refused' ? (
                    <p className="text-sm text-destructive-foreground">
                        Claude declined this request.
                    </p>
                ) : (
                    <div
                        className={cn(
                            isWaiting && 'animate-pulse text-muted-foreground',
                        )}
                    >
                        <Markdown text={message.text} />
                    </div>
                )}

                {message.status === 'stopped' && (
                    <p className="text-xs text-muted-foreground">
                        You stopped this reply.
                    </p>
                )}

                {message.status === 'failed' && (
                    <p className="text-sm text-destructive-foreground">
                        The reply failed.
                    </p>
                )}

                {message.cutOff && (
                    <p className="text-xs text-muted-foreground">
                        The reply was cut off at the length limit.
                    </p>
                )}

                {message.id > 0 && message.text !== '' && (
                    <div className="flex flex-wrap items-center gap-x-3 text-xs text-muted-foreground">
                        <CopyButton
                            getText={() => message.text}
                            className="-ml-1.5"
                        />

                        {message.usage && (
                            <span>
                                {message.usage.input.toLocaleString()} input
                                tokens
                                {message.usage.cached > 0 &&
                                    ` (${message.usage.cached.toLocaleString()} cached)`}
                                {' · '}
                                {message.usage.output.toLocaleString()} output
                                tokens
                            </span>
                        )}
                    </div>
                )}
            </div>
        </li>
    );
}

export function Message({ message }: { message: ChatMessage }) {
    return message.role === 'user' ? (
        <Question message={message} />
    ) : (
        <Reply message={message} />
    );
}
