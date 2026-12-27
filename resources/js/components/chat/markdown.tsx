import ReactMarkdown from 'react-markdown';
import type { Components } from 'react-markdown';
import { CodeBlock } from '@/components/chat/code-block';

const components: Components = {
    h1: ({ children }) => <h1 className="text-lg font-semibold">{children}</h1>,
    h2: ({ children }) => (
        <h2 className="text-base font-semibold">{children}</h2>
    ),
    h3: ({ children }) => <h3 className="font-semibold">{children}</h3>,
    ul: ({ children }) => <ul className="list-disc pl-5">{children}</ul>,
    ol: ({ children, start }) => (
        <ol start={start} className="list-decimal pl-5">
            {children}
        </ol>
    ),
    blockquote: ({ children }) => (
        <blockquote className="border-l-2 pl-3 text-muted-foreground">
            {children}
        </blockquote>
    ),
    a: ({ children, href }) => (
        <a
            href={href}
            target="_blank"
            rel="noopener noreferrer"
            className="underline underline-offset-4"
        >
            {children}
        </a>
    ),
    pre: ({ children }) => <CodeBlock>{children}</CodeBlock>,
    code: ({ children, className }) => (
        <code
            className={`rounded bg-muted px-1 py-0.5 font-mono ${className ?? ''}`}
        >
            {children}
        </code>
    ),
};

/**
 * Raw HTML is not rendered. Images are left out so that a reply cannot make
 * the browser request an outside address.
 */
export function Markdown({ text }: { text: string }) {
    return (
        <div className="space-y-3 text-sm leading-relaxed">
            <ReactMarkdown components={components} disallowedElements={['img']}>
                {text}
            </ReactMarkdown>
        </div>
    );
}
