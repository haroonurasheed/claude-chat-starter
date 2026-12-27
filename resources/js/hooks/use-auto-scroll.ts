import { useEffect, useRef } from 'react';

/**
 * Keeps the end of the chat in view as it grows, unless the reader has
 * scrolled up. A new message always scrolls down.
 */
export function useAutoScroll(messages: { text: string }[]) {
    const end = useRef<HTMLDivElement>(null);
    const count = useRef(0);

    useEffect(() => {
        const isNewMessage = messages.length !== count.current;
        const isNearEnd =
            (end.current?.getBoundingClientRect().top ?? 0) <
            window.innerHeight + 200;

        count.current = messages.length;

        if (isNewMessage || isNearEnd) {
            end.current?.scrollIntoView({ block: 'end' });
        }
    }, [messages]);

    return end;
}
