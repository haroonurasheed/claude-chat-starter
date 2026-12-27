import { ArrowUp, Square } from 'lucide-react';
import type { FormEvent, KeyboardEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';

/**
 * Enter sends, Shift+Enter adds a new line.
 */
function sendOnEnter(event: KeyboardEvent<HTMLTextAreaElement>) {
    if (
        event.key === 'Enter' &&
        !event.shiftKey &&
        !event.nativeEvent.isComposing
    ) {
        event.preventDefault();
        event.currentTarget.form?.requestSubmit();
    }
}

export function Composer({
    value,
    onChange,
    onSubmit,
    onStop,
    isReplying = false,
    error,
    maxLength,
}: {
    value: string;
    onChange: (value: string) => void;
    onSubmit: () => void;
    onStop?: () => void;
    isReplying?: boolean;
    error?: string | null;
    maxLength: number;
}) {
    function submit(event: FormEvent) {
        event.preventDefault();

        if (!isReplying && value.trim() !== '') {
            onSubmit();
        }
    }

    return (
        <form onSubmit={submit} className="space-y-2">
            <div className="flex items-end gap-2 rounded-2xl border bg-card p-2 shadow-lg shadow-primary/5 transition-colors focus-within:border-ring">
                <textarea
                    aria-label="Message"
                    rows={1}
                    required
                    autoFocus
                    maxLength={maxLength}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    onKeyDown={sendOnEnter}
                    placeholder="Message Claude"
                    className="field-sizing-content max-h-48 min-h-10 flex-1 resize-none bg-transparent px-2 py-2 text-sm outline-none placeholder:text-muted-foreground"
                />

                {isReplying ? (
                    <Button
                        key="stop"
                        type="button"
                        size="icon"
                        variant="secondary"
                        className="rounded-xl"
                        aria-label="Stop"
                        title="Stop"
                        onClick={onStop}
                    >
                        <Square className="fill-current" />
                    </Button>
                ) : (
                    <Button
                        key="send"
                        size="icon"
                        className="rounded-xl"
                        aria-label="Send"
                        title="Send"
                        disabled={value.trim() === ''}
                    >
                        <ArrowUp />
                    </Button>
                )}
            </div>
            <InputError message={error ?? undefined} />
        </form>
    );
}
