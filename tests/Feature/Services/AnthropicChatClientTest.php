<?php

use Anthropic\Client;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Services\Claude\ChatClient;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Point the SDK at an in-memory transport so no request leaves the machine.
 */
function fakeClaude(?string $stopReason): object
{
    $transport = new class($stopReason) implements ClientInterface
    {
        public ?RequestInterface $request = null;

        public function __construct(private ?string $stopReason) {}

        public function sendRequest(RequestInterface $request): ResponseInterface
        {
            $this->request = $request;

            $events = [
                ['type' => 'message_start', 'message' => [
                    'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6',
                    'content' => [], 'stop_reason' => null, 'stop_sequence' => null,
                    'usage' => ['input_tokens' => 12, 'output_tokens' => 1],
                ]],
                ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'thinking', 'thinking' => '', 'signature' => '']],
                ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'signature_delta', 'signature' => 'sig']],
                ['type' => 'content_block_stop', 'index' => 0],
                ['type' => 'content_block_start', 'index' => 1, 'content_block' => ['type' => 'text', 'text' => '']],
                ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'text_delta', 'text' => 'Hel']],
                ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'text_delta', 'text' => 'lo']],
                ['type' => 'content_block_stop', 'index' => 1],
                ['type' => 'message_delta', 'delta' => ['stop_reason' => $this->stopReason, 'stop_sequence' => null], 'usage' => ['output_tokens' => 3]],
                ['type' => 'message_stop'],
            ];

            // A null stop reason stands for a connection that drops before the end.
            if ($this->stopReason === null) {
                $events = array_slice($events, 0, -3);
            }

            return new Response(200, ['Content-Type' => 'text/event-stream'], implode('', array_map(
                fn (array $event): string => "event: {$event['type']}\ndata: ".json_encode($event)."\n\n",
                $events,
            )));
        }
    };

    app()->instance(Client::class, new Client(apiKey: 'test-key', requestOptions: ['transporter' => $transport, 'streamingTransporter' => $transport]));

    return $transport;
}

function askClaude(string $model, ?callable $onText = null)
{
    $conversation = new Conversation(['model' => $model, 'system_prompt' => 'Be brief.']);
    $history = [['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Hi']]]];

    return app(ChatClient::class)->stream($conversation, $history, $onText ?? fn () => true);
}

test('a reply keeps every content block and reports its text and usage', function () {
    fakeClaude('end_turn');
    $text = '';

    $reply = askClaude('claude-opus-5-6', function (string $delta) use (&$text) {
        $text .= $delta;

        return true;
    });

    expect($text)->toBe('Hello')
        ->and($reply->blocks)->toEqual([
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'],
            ['type' => 'text', 'text' => 'Hello'],
        ])
        ->and($reply->status)->toBe(MessageStatus::Complete)
        ->and($reply->inputTokens)->toBe(12)
        ->and($reply->outputTokens)->toBe(3)
        ->and($reply->cacheReadTokens)->toBe(0);
});

test('the stop reason decides the reply status', function (string $stopReason, MessageStatus $status) {
    fakeClaude($stopReason);

    expect(askClaude('claude-opus-5-6')->status)->toBe($status);
})->with([
    'refusal' => ['refusal', MessageStatus::Refused],
    'cut off' => ['max_tokens', MessageStatus::Complete],
]);

test('refusal fallbacks are requested for every model except Haiku', function (string $model, ?string $fallbacks) {
    $transport = fakeClaude('end_turn');

    askClaude($model);

    $body = json_decode((string) $transport->request->getBody(), true);

    expect($body['fallbacks'] ?? null)->toBe($fallbacks)
        ->and($body['system'])->toBe('Be brief.')
        ->and($body['output_config'])->toBe(['effort' => config('claude.effort')]);
})->with([
    'Opus' => ['claude-opus-5-6', 'default'],
    'Haiku' => ['claude-haiku-5-5', null],
]);

test('no system field is sent for a chat without a system prompt', function () {
    $transport = fakeClaude('end_turn');

    app(ChatClient::class)->stream(new Conversation(['model' => 'claude-opus-5-6']), [['role' => 'user', 'content' => 'Hi']], fn () => true);

    expect(json_decode((string) $transport->request->getBody(), true))->not->toHaveKey('system');
});

test('stopping keeps only the text received so far', function () {
    fakeClaude('end_turn');

    $reply = askClaude('claude-opus-5-6', fn (string $delta): bool => $delta === '');

    expect($reply->status)->toBe(MessageStatus::Stopped)
        ->and($reply->blocks)->toBe([['type' => 'text', 'text' => 'Hel']]);
});

test('a stream that ends early is a failed reply', function () {
    fakeClaude(null);

    $reply = askClaude('claude-opus-5-6');

    expect($reply->status)->toBe(MessageStatus::Failed)
        ->and($reply->blocks)->toBe([['type' => 'text', 'text' => 'Hello']]);
});

test('saved history reaches the API unchanged', function () {
    $transport = fakeClaude('end_turn');
    $history = [
        ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Hi']]],
        ['role' => 'assistant', 'content' => [
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'],
            ['type' => 'fallback', 'from' => ['model' => 'claude-opus-5-6'], 'to' => ['model' => 'claude-opus-4-8']],
            ['type' => 'text', 'text' => 'Hello', 'citations' => null],
        ]],
        ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Again']]],
    ];

    app(ChatClient::class)->stream(new Conversation(['model' => 'claude-opus-5-6']), $history, fn () => true);

    expect(json_decode((string) $transport->request->getBody(), true)['messages'])->toEqual($history);
});
