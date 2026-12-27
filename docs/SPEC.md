# Claude API Chat Application: Specification (version 1)

Portfolio project 1 of the Claude AI Developer - Foundations series.
Stack: Laravel 13, Inertia + React 19, MySQL, official Anthropic PHP SDK.

## 1. Scope

In: sign-up and login, list / open / delete chats, a system prompt per chat,
streamed replies with a Stop button, Markdown and code blocks, token usage per
reply, clear error messages, message length and daily limits.

Out: file uploads, retrieval, tools, agents, changing model in the UI.

## 2. Configuration

`.env` (add the names to `.env.example`, without values for the key):

    ANTHROPIC_API_KEY=
    ANTHROPIC_MODEL=claude-opus-5-6
    ANTHROPIC_EFFORT=medium
    ANTHROPIC_MAX_TOKENS=16000
    CHAT_DAILY_MESSAGE_LIMIT=50
    CHAT_MAX_MESSAGE_CHARS=8000
    CHAT_MAX_MESSAGES_PER_CONVERSATION=100

`config/claude.php` reads these. Application code uses `config()`, never `env()`.
`claude-haiku-5-5` is the cheaper model option.

## 3. Database

`conversations`: id, user_id (cascade delete), title, system_prompt (nullable,
text), model, timestamps. Index (user_id, updated_at).

`messages`: id, conversation_id (cascade delete), role (`user`|`assistant`),
content (longText, JSON array of content blocks), status (`complete`|`stopped`|
`failed`|`refused`), stop_reason (nullable), model (nullable), input_tokens,
output_tokens, cache_read_tokens, cache_write_tokens (nullable), timestamps.

## 4. History rules

- Send history as it was saved. Replies keep every content block, including
  thinking and fallback blocks, unchanged and in order.
- Only `complete` assistant messages are sent back. `stopped`, `failed` and
  `refused` ones stay visible in the UI but are never sent.
- For a `refused` reply, also leave out the question that caused it.
- Never edit, trim or delete single messages inside a chat.
- `model` and `system_prompt` are fixed when the chat is created.
- At the message limit, the user starts a new chat.

## 5. Routes (all behind `auth`, chats scoped to their owner)

| Method | URI | Action |
|---|---|---|
| GET | /chat | New chat screen |
| POST | /chat | Create a conversation |
| GET | /chat/{conversation} | Open a conversation |
| DELETE | /chat/{conversation} | Delete it |
| POST | /chat/{conversation}/messages | Send a message, stream the reply |

A `ConversationPolicy` blocks access to other users' chats.

## 6. Files

    app/Models/Conversation.php, Message.php
    app/Policies/ConversationPolicy.php
    app/Http/Controllers/ConversationController.php
    app/Http/Controllers/MessageController.php
    app/Http/Requests/StoreConversationRequest.php, StoreMessageRequest.php
    app/Services/Claude/ChatClient.php          interface
    app/Services/Claude/AnthropicChatClient.php only class that uses the SDK
    app/Services/Claude/ReplyResult.php         blocks, stop reason, usage, status
    resources/js/pages/chat/index.tsx, show.tsx
    resources/js/components/chat/message-list.tsx, message.tsx, composer.tsx
    resources/js/hooks/use-chat-stream.ts

`ChatClient::stream(Conversation $c, array $history, callable $onText): ReplyResult`

## 7. Claude request

- Streaming, with `maxTokens`, `system`, effort in `outputConfig`, and
  `cacheControl: ['type' => 'ephemeral']`.
- Build the final message with `MessageAccumulator`. A stream that is not
  complete is saved as `failed`.
- Server-side refusal fallback on models that support it: beta messages call,
  `fallbacks: 'default'`, beta `server-side-fallback-2026-07-01`. Not for Haiku.
  Confirm the parameter shape against the installed SDK.
- Check `stopReason` before saving: `refusal` -> `refused`; `max_tokens` ->
  `complete`, and the UI says the reply was cut off.

## 8. Streaming to the browser

- The controller saves the user message, then returns `response()->stream()` as
  Server-Sent Events: `delta` {text}, `done` {message}, `error` {message}.
- Headers: `Cache-Control: no-cache`, `X-Accel-Buffering: no`.
- React reads it with `fetch` and a stream reader, sending the CSRF token.
- Stop: the browser aborts the request. PHP uses `ignore_user_abort(true)`,
  checks `connection_aborted()`, ends the Claude stream and saves what arrived
  as `stopped`. Test this on the real host.
- Allow one reply at a time per chat.

## 9. Errors and limits

| Case | User sees |
|---|---|
| Rate limit or overloaded | Busy, try again shortly |
| Bad or missing API key | Chat is not configured (details only in the log) |
| Network error or timeout | Connection problem, try again |
| Refusal | Claude declined this request |
| Daily limit reached | Limit reached, resets tomorrow |

Catch specific SDK exception classes before general ones. The SDK already
retries, so add no retry loop. Never show raw exception text or log the key.

## 10. Security

- The API key stays on the server.
- Render replies as Markdown with raw HTML disabled.
- Throttle the send route.

## 11. Tests (Pest)

Bind a fake `ChatClient`; tests make no API calls. Cover: ownership, create and
delete, validation, daily limit, history rules (section 4), saving each status.
`phpunit.xml` uses in-memory SQLite. Do not run tests with a cached config.
