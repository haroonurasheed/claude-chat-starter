<?php

namespace App\Services\Claude;

use App\Models\Conversation;

interface ChatClient
{
    /**
     * Ask Claude for the next reply in a conversation.
     *
     * @param  list<array{role: string, content: list<array<string, mixed>>}>  $history
     * @param  callable(string): bool  $onText  Receives each new piece of text, or '' for
     *                                          other progress. Return false to stop the reply.
     */
    public function stream(Conversation $conversation, array $history, callable $onText): ReplyResult;
}
