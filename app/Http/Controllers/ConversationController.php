<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreConversationRequest;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ConversationController extends Controller
{
    /**
     * Show the new chat screen.
     */
    public function index(): Response
    {
        return Inertia::render('chat/index', [
            'maxMessageChars' => config('claude.max_message_chars'),
        ]);
    }

    /**
     * Create a conversation.
     */
    public function store(StoreConversationRequest $request): RedirectResponse
    {
        $conversation = $request->user()->conversations()->create([
            'title' => $request->validated('title') ?? __('New chat'),
            'system_prompt' => $request->validated('system_prompt'),
            'model' => config('claude.model'),
        ]);

        return to_route('chat.show', $conversation);
    }

    /**
     * Open a conversation.
     */
    public function show(Conversation $conversation): Response
    {
        Gate::authorize('view', $conversation);

        return Inertia::render('chat/show', [
            'conversation' => $conversation->only('id', 'title', 'system_prompt', 'model'),
            'maxMessageChars' => config('claude.max_message_chars'),
            'messages' => $conversation->messages()->oldest('id')->get()->map(fn (Message $message): array => $message->toChat()),
        ]);
    }

    /**
     * Delete a conversation and its messages.
     */
    public function destroy(Conversation $conversation): RedirectResponse
    {
        Gate::authorize('delete', $conversation);

        $conversation->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Chat deleted.')]);

        return to_route('chat.index');
    }
}
