export type ChatSummary = {
    id: number;
    title: string;
};

export type Conversation = ChatSummary & {
    system_prompt: string | null;
    model: string;
};

export type ChatMessage = {
    id: number;
    role: 'user' | 'assistant';
    status: 'complete' | 'stopped' | 'failed' | 'refused';
    text: string;
    cutOff: boolean;
    usage: { input: number; cached: number; output: number } | null;
};
