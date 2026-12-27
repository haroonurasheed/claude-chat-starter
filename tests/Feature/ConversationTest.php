<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function (string $method, string $route) {
    $conversation = Conversation::factory()->create();

    $this->{$method}(route($route, $route === 'chat.index' || $route === 'chat.store' ? [] : $conversation))
        ->assertRedirect(route('login'));

    $this->assertModelExists($conversation);
    $this->assertDatabaseCount('conversations', 1);
})->with([
    ['get', 'chat.index'],
    ['post', 'chat.store'],
    ['get', 'chat.show'],
    ['delete', 'chat.destroy'],
]);

test('a user can create a chat with a system prompt', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('chat.store'), [
        'title' => 'Recipes',
        'system_prompt' => 'Be brief.',
    ]);

    $conversation = $user->conversations()->sole();

    $response->assertRedirect(route('chat.show', $conversation));
    expect($conversation->only('title', 'system_prompt', 'model'))->toBe([
        'title' => 'Recipes',
        'system_prompt' => 'Be brief.',
        'model' => config('claude.model'),
    ]);
});

test('a chat without a title gets a default one', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('chat.store'), ['title' => '']);

    expect($user->conversations()->sole()->title)->toBe('New chat');
});

test('input that is too long is rejected', function (string $field, int $length) {
    $this->actingAs(User::factory()->create())
        ->post(route('chat.store'), [$field => str_repeat('a', $length)])
        ->assertSessionHasErrors($field);

    $this->assertDatabaseCount('conversations', 0);
})->with([
    'title' => ['title', 256],
    'system prompt' => ['system_prompt', 8001],
]);

test('a chat page shows message text without thinking blocks', function () {
    $conversation = Conversation::factory()->create();
    Message::factory()->for($conversation)->create([
        'content' => [
            ['type' => 'thinking', 'thinking' => 'hidden', 'signature' => 'sig'],
            ['type' => 'text', 'text' => 'Hello'],
        ],
    ]);

    $this->actingAs($conversation->user)
        ->get(route('chat.show', $conversation))
        ->assertInertia(fn (Assert $page) => $page
            ->component('chat/show')
            ->where('messages.0.text', 'Hello')
            ->missing('messages.0.content'));
});

test('the chat list holds only your own chats, most recent first', function () {
    $user = User::factory()->create();
    $older = Conversation::factory()->for($user)->create(['updated_at' => now()->subDay()]);
    $newer = Conversation::factory()->for($user)->create();
    Conversation::factory()->create();

    $this->actingAs($user)
        ->get(route('chat.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('chat/index')
            ->has('chats', 2)
            ->where('chats.0.id', $newer->id)
            ->where('chats.1.id', $older->id));
});

test('a user can delete a chat and its messages', function () {
    $message = Message::factory()->create();
    $conversation = $message->conversation;

    $this->actingAs($conversation->user)
        ->delete(route('chat.destroy', $conversation))
        ->assertRedirect(route('chat.index'));

    $this->assertModelMissing($conversation);
    $this->assertModelMissing($message);
});

test('a user cannot open or delete another user\'s chat', function (string $method, string $route) {
    $conversation = Conversation::factory()->create();

    $this->actingAs(User::factory()->create())
        ->{$method}(route($route, $conversation))
        ->assertForbidden();

    $this->assertModelExists($conversation);
})->with([
    ['get', 'chat.show'],
    ['delete', 'chat.destroy'],
]);
