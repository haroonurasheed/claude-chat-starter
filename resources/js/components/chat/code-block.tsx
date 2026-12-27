import { useRef } from 'react';
import type { ReactNode } from 'react';
import { CopyButton } from '@/components/chat/copy-button';

export function CodeBlock({ children }: { children: ReactNode }) {
    const code = useRef<HTMLPreElement>(null);

    return (
        <div className="overflow-hidden rounded-xl border bg-muted">
            <div className="flex justify-end border-b px-2 py-1">
                <CopyButton getText={() => code.current?.textContent ?? ''} />
            </div>
            <pre
                ref={code}
                className="overflow-x-auto p-3 text-xs [&>code]:bg-transparent [&>code]:p-0"
            >
                {children}
            </pre>
        </div>
    );
}
