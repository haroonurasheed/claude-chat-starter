import type { Auth } from '@/types/auth';
import type { ChatSummary } from '@/types/chat';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            chats: ChatSummary[];
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
