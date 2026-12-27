import { Check, Copy } from 'lucide-react';
import { useState } from 'react';
import { useClipboard } from '@/hooks/use-clipboard';
import { cn } from '@/lib/utils';

export function CopyButton({
    getText,
    className,
}: {
    getText: () => string;
    className?: string;
}) {
    const [, copy] = useClipboard();
    const [copied, setCopied] = useState(false);

    async function handleClick() {
        if (await copy(getText())) {
            setCopied(true);
            setTimeout(() => setCopied(false), 1500);
        }
    }

    return (
        <button
            type="button"
            onClick={handleClick}
            className={cn(
                'inline-flex items-center gap-1 rounded-md px-1.5 py-1 text-xs text-muted-foreground hover:bg-accent hover:text-accent-foreground',
                className,
            )}
        >
            {copied ? (
                <Check className="size-3.5" />
            ) : (
                <Copy className="size-3.5" />
            )}
            {copied ? 'Copied' : 'Copy'}
        </button>
    );
}
