<?php

use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Claude\ChatClient;
use App\Services\Claude\ReplyResult;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A ChatClient that records each history it is given and never calls the API.
 */
function fakeChat(MessageStatus $status = MessageStatus::Complete, ?Throwable $failure = null): object
{
    $fake = new class($status, $failure) implements ChatClient
    {
        public array $histories = [];

        public function __construct(private MessageStatus $status, private ?Throwable $failure) {}

        public function stream(Conversation $conversation, array $history, callable $onText): ReplyResult
        {
            $this->histories[] = $history;

            if ($this->failure) {
                throw $this->failure;
            }

            $onText('Par');
            $onText('');
            $onText('is');

            return new ReplyResult(
                blocks: [['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'], ['type' => 'text', 'text' => 'Paris']],
                status: $this->status,
                stopReason: 'end_turn',
                model: $conversation->model,
                inputTokens: 10,
                outputTokens: 2,
                cacheReadTokens: 0,
                cacheWriteTokens: 0,
            );
        }
    };

    app()->instance(ChatClient::class, $fake);

    return $fake;
}

function send(Conversation $conversation, string $message)
{
    $response = test()->actingAs($conversation->user)
        ->postJson(route('chat.messages.store', $conversation), ['message' => $message]);

    // The reply is only produced when the stream is read.
    if ($response->baseResponse instanceof StreamedResponse) {
        $response->events = $response->streamedContent();
    }

    return $response;
}

test('sending a message saves the question and the reply', function () {
    fakeChat();
    $conversation = Conversation::factory()->create(['updated_at' => now()->subDay()]);

    $events = send($conversation, 'Capital of France?')->assertOk()->events;

    expect($events)->toContain("event: delta\ndata: {\"text\":\"Par\"}", 'event: done');

    [$question, $reply] = $conversation->messages()->oldest('id')->get();

    expect($question->role)->toBe(MessageRole::User)
        ->and($reply->role)->toBe(MessageRole::Assistant)
        ->and($reply->content)->toHaveCount(2)
        ->and($reply->output_tokens)->toBe(2)
        ->and($conversation->fresh()->updated_at->isToday())->toBeTrue();
});

test('the next question is sent with the earlier messages unchanged', function () {
    $fake = fakeChat();
    $conversation = Conversation::factory()->create();

    send($conversation, 'First');
    send($conversation, 'Second');

    expect($fake->histories[1])->toEqual([
        ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'First']]],
        ['role' => 'assistant', 'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'], ['type' => 'text', 'text' => 'Paris']]],
        ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Second']]],
    ]);
});

test('unfinished replies are not sent back', function (MessageStatus $status, array $sent) {
    $fake = fakeChat();
    $conversation = Conversation::factory()->create();
    $block = fn (string $text): array => [['type' => 'text', 'text' => $text]];
    Message::factory()->for($conversation)->create(['content' => $block('Earlier')]);
    Message::factory()->for($conversation)->create(['role' => MessageRole::Assistant, 'status' => $status, 'content' => $block('Partial')]);

    send($conversation, 'Next');

    expect(array_column(array_column(array_column($fake->histories[0], 'content'), 0), 'text'))->toBe($sent);
})->with([
    'stopped' => [MessageStatus::Stopped, ['Earlier', 'Next']],
    'failed' => [MessageStatus::Failed, ['Earlier', 'Next']],
    'refused also drops its question' => [MessageStatus::Refused, ['Next']],
]);

test('an API failure keeps the question and marks the reply as failed', function () {
    fakeChat(failure: new AnthropicException('invalid x-api-key'));
    $conversation = Conversation::factory()->create();

    expect(send($conversation, 'Hello')->events)
        ->toContain('event: error')
        ->not->toContain('x-api-key');

    expect($conversation->messages()->oldest('id')->pluck('status')->all())
        ->toBe([MessageStatus::Complete, MessageStatus::Failed]);
});

test('an empty or too long message is rejected', function (string $message) {
    $fake = fakeChat();

    send(Conversation::factory()->create(), $message)->assertJsonValidationErrors('message');

    expect($fake->histories)->toBeEmpty();
    $this->assertDatabaseCount('messages', 0);
})->with(['empty' => '', 'too long' => str_repeat('a', 8001)]);

test('a second message is rejected while a reply is in progress', function () {
    fakeChat();
    $conversation = Conversation::factory()->create();
    Cache::lock("conversation:{$conversation->id}:reply", 60)->get();

    send($conversation, 'Hello')->assertConflict();

    $this->assertDatabaseCount('messages', 0);
});

test('a user cannot send to another user\'s chat', function () {
    $fake = fakeChat();
    $conversation = Conversation::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('chat.messages.store', $conversation), ['message' => 'Hello'])
        ->assertForbidden();

    expect($fake->histories)->toBeEmpty();
    $this->assertDatabaseCount('messages', 0);
});

test('each reply status is saved and the chat is free again', function (MessageStatus $status) {
    fakeChat($status);
    $conversation = Conversation::factory()->create();

    send($conversation, 'Hello');

    expect($conversation->messages()->latest('id')->first()->status)->toBe($status)
        ->and(Cache::lock("conversation:{$conversation->id}:reply", 1)->get())->toBeTrue();
})->with(MessageStatus::cases());

test('a guest cannot send a message', function () {
    $fake = fakeChat();
    $conversation = Conversation::factory()->create();

    $this->postJson(route('chat.messages.store', $conversation), ['message' => 'Hello'])
        ->assertUnauthorized();

    expect($fake->histories)->toBeEmpty();
    $this->assertDatabaseCount('messages', 0);
});

function apiError(int $status, string $type): APIStatusException
{
    return APIStatusException::from(
        new Request('POST', 'https://api.anthropic.com/v1/messages'),
        new Response($status),
        body: ['type' => 'error', 'error' => ['type' => $type, 'message' => 'raw detail']],
    );
}

test('an API error is explained without its raw text', function (Throwable $failure, string $message) {
    fakeChat(failure: $failure);

    expect(send(Conversation::factory()->create(), 'Hello')->events)
        ->toContain($message)
        ->not->toContain('raw detail');
})->with([
    'rate limit' => fn () => [apiError(429, 'rate_limit_error'), 'Claude is busy.'],
    'overloaded mid-stream' => fn () => [apiError(200, 'overloaded_error'), 'Claude is busy.'],
    'bad key' => fn () => [apiError(401, 'authentication_error'), 'Chat is not configured.'],
    'network' => fn () => [new APIConnectionException(new Request('POST', 'https://api.anthropic.com'), message: 'raw detail'), 'Connection problem.'],
    'anything else' => fn () => [new RuntimeException('raw detail'), 'Claude could not reply.'],
]);

test('the daily limit counts messages across chats, including deleted ones', function () {
    config(['claude.daily_message_limit' => 1]);
    $fake = fakeChat();
    $first = Conversation::factory()->create();
    send($first, 'One')->assertOk();
    $first->delete();
    $second = Conversation::factory()->for($first->user)->create();

    send($second, 'Two')->assertTooManyRequests();

    expect($fake->histories)->toHaveCount(1)
        ->and($second->messages()->count())->toBe(0);

    $this->travel(1)->days();
    send($second, 'Three')->assertOk();
});

test('a full chat takes no more messages', function () {
    config(['claude.max_messages_per_conversation' => 2]);
    $fake = fakeChat();
    $conversation = Conversation::factory()->create();
    send($conversation, 'One');

    send($conversation, 'Two')->assertUnprocessable();

    expect($fake->histories)->toHaveCount(1)
        ->and($conversation->messages()->count())->toBe(2);
});

test('sending too fast is rejected', function () {
    fakeChat();
    $conversation = Conversation::factory()->create();

    foreach (range(1, 10) as $attempt) {
        send($conversation, 'Hello')->assertOk();
    }

    send($conversation, 'Hello')->assertTooManyRequests();
});

test('only finished replies report token usage', function (MessageStatus $status, ?array $usage) {
    $message = Message::factory()->create([
        'role' => MessageRole::Assistant,
        'status' => $status,
        'input_tokens' => 10,
        'cache_read_tokens' => 100,
        'cache_write_tokens' => 5,
        'output_tokens' => 7,
    ]);

    expect($message->toChat()['usage'])->toBe($usage);
})->with([
    'complete' => [MessageStatus::Complete, ['input' => 115, 'cached' => 100, 'output' => 7]],
    'stopped' => [MessageStatus::Stopped, null],
]);

test('an untitled chat is named after its first question only', function () {
    fakeChat();
    $conversation = Conversation::factory()->create(['title' => 'New chat']);

    send($conversation, "What is  your\nreturn policy?");
    send($conversation->fresh(), 'And for sale items?');

    expect($conversation->fresh()->title)->toBe('What is your return policy?');
});
