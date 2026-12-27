<?php

namespace App\Http\Controllers;

use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\OverloadedException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Http\Requests\StoreMessageRequest;
use App\Models\Conversation;
use App\Services\Claude\ChatClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MessageController extends Controller
{
    /**
     * Send a message and stream Claude's reply as Server-Sent Events.
     */
    public function store(StoreMessageRequest $request, Conversation $conversation, ChatClient $claude): StreamedResponse
    {
        // One reply at a time per chat, so the history stays in order.
        $lock = Cache::lock("conversation:{$conversation->id}:reply", 660);

        abort_unless($lock->get(), 409, __('Claude is still replying in this chat.'));

        if ($refusal = $this->limitReached($request, $conversation)) {
            $lock->release();
            abort(...$refusal);
        }

        // A chat left without a title takes its name from the first question.
        if ($conversation->title === __('New chat') && $conversation->messages()->doesntExist()) {
            $conversation->update(['title' => Str::limit(Str::squish($request->validated('message')), 60)]);
        }

        $conversation->messages()->create([
            'role' => MessageRole::User,
            'content' => [['type' => 'text', 'text' => $request->validated('message')]],
            'status' => MessageStatus::Complete,
        ]);

        return response()->stream(function () use ($conversation, $claude, $lock): void {
            // Keep running after the browser leaves, so the partial reply is saved.
            ignore_user_abort(true);

            $text = '';

            try {
                $reply = $claude->stream($conversation, $conversation->history(), function (string $delta) use (&$text): bool {
                    $text .= $delta;

                    // PHP only notices a closed connection after writing to it.
                    $delta === '' ? $this->write(": ping\n\n") : $this->send('delta', ['text' => $delta]);

                    return ! connection_aborted();
                });

                $message = $conversation->messages()->create([
                    'role' => MessageRole::Assistant,
                    'content' => $reply->blocks,
                    'status' => $reply->status,
                    'stop_reason' => $reply->stopReason,
                    'model' => $reply->model,
                    'input_tokens' => $reply->inputTokens,
                    'output_tokens' => $reply->outputTokens,
                    'cache_read_tokens' => $reply->cacheReadTokens,
                    'cache_write_tokens' => $reply->cacheWriteTokens,
                ]);

                $this->send('done', ['message' => $message->toChat()]);
            } catch (Throwable $exception) {
                report($exception);

                $conversation->messages()->create([
                    'role' => MessageRole::Assistant,
                    'content' => $text === '' ? [] : [['type' => 'text', 'text' => $text]],
                    'status' => MessageStatus::Failed,
                ]);

                $this->send('error', ['message' => $this->userMessage($exception)]);
            } finally {
                $lock->release();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * The status and message to reject with, if a limit stops this message.
     * A message that passes is counted towards the daily limit.
     *
     * @return array{int, string}|null
     */
    private function limitReached(Request $request, Conversation $conversation): ?array
    {
        if ($conversation->messages()->count() >= config('claude.max_messages_per_conversation')) {
            return [422, __('This chat is full. Start a new chat.')];
        }

        // Counted apart from the messages table, so deleting a chat does not reset it.
        $key = "chat-daily:{$request->user()->id}:".now()->toDateString();
        $sentToday = RateLimiter::increment($key, (int) ceil(now()->diffInSeconds(now()->endOfDay())));

        return $sentToday > config('claude.daily_message_limit')
            ? [429, __('Daily limit reached. It resets tomorrow.')]
            : null;
    }

    /**
     * What to tell the user. The exception itself only goes to the log.
     */
    private function userMessage(Throwable $exception): string
    {
        // An error that arrives mid-stream has no error status, only a type.
        $type = $exception instanceof APIStatusException ? $exception->getType() : null;

        return match (true) {
            $exception instanceof RateLimitException,
            $exception instanceof OverloadedException,
            in_array($type, ['rate_limit_error', 'overloaded_error'], true) => __('Claude is busy. Try again shortly.'),
            $exception instanceof AuthenticationException,
            $exception instanceof PermissionDeniedException,
            in_array($type, ['authentication_error', 'permission_error', 'billing_error'], true) => __('Chat is not configured. Contact the site owner.'),
            $exception instanceof APIConnectionException => __('Connection problem. Please try again.'),
            default => __('Claude could not reply. Please try again.'),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function send(string $event, array $data): void
    {
        $this->write("event: {$event}\ndata: ".json_encode($data, JSON_THROW_ON_ERROR)."\n\n");
    }

    private function write(string $chunk): void
    {
        echo $chunk;

        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }
}
