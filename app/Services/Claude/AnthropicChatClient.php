<?php

namespace App\Services\Claude;

use Anthropic\Beta\Messages\BetaAssistantMessageParam;
use Anthropic\Beta\Messages\BetaRawContentBlockDeltaEvent;
use Anthropic\Beta\Messages\BetaTextDelta;
use Anthropic\Beta\Messages\BetaUserMessageParam;
use Anthropic\Client;
use Anthropic\Lib\Streaming\MessageAccumulator;
use App\Enums\MessageStatus;
use App\Models\Conversation;

class AnthropicChatClient implements ChatClient
{
    public function __construct(private Client $client) {}

    public function stream(Conversation $conversation, array $history, callable $onText): ReplyResult
    {
        // Haiku does not support server-side refusal fallbacks.
        $hasFallback = ! str_starts_with($conversation->model, 'claude-haiku');

        $stream = $this->client->beta->messages->createStream(
            maxTokens: config('claude.max_tokens'),
            // Typed wrappers for the SDK. The content is sent exactly as saved.
            messages: array_map(fn (array $message) => $message['role'] === 'assistant'
                ? BetaAssistantMessageParam::fromArray($message)
                : BetaUserMessageParam::fromArray($message), $history),
            model: $conversation->model,
            cacheControl: ['type' => 'ephemeral'],
            fallbacks: $hasFallback ? 'default' : null,
            outputConfig: ['effort' => config('claude.effort')],
            system: $conversation->system_prompt,
            betas: $hasFallback ? ['server-side-fallback-2026-07-01'] : null,
        );

        $accumulator = MessageAccumulator::forBetaMessages();
        $text = '';
        $stopped = false;

        foreach ($stream as $event) {
            $accumulator->accumulate($event);

            $delta = $event instanceof BetaRawContentBlockDeltaEvent && $event->delta instanceof BetaTextDelta
                ? $event->delta->text
                : '';
            $text .= $delta;

            // Called for every event, so a Stop is noticed while Claude is still thinking.
            if (! $onText($delta) && ! $accumulator->isComplete()) {
                $stopped = true;
                $stream->close();

                break;
            }
        }

        $message = $accumulator->message();

        $status = match (true) {
            $stopped => MessageStatus::Stopped,
            ! $accumulator->isComplete() => MessageStatus::Failed,
            $message->stopReason === 'refusal' => MessageStatus::Refused,
            default => MessageStatus::Complete,
        };

        // A finished reply keeps every block for the history. An unfinished one is
        // never sent back, so only the text the user saw is kept.
        $blocks = $accumulator->isComplete()
            ? json_decode(json_encode($message->content, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR)
            : ($text === '' ? [] : [['type' => 'text', 'text' => $text]]);

        return new ReplyResult(
            blocks: $blocks,
            status: $status,
            stopReason: $message->stopReason,
            model: $message->model,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
            cacheReadTokens: $message->usage->cacheReadInputTokens ?? 0,
            cacheWriteTokens: $message->usage->cacheCreationInputTokens ?? 0,
        );
    }
}
