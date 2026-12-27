# Claude Chat Starter

A chat application built on the Claude API. Project 1 of the [Claude AI Developer – Foundations](https://www.codewithharoon.com/guides/claude-developer-foundations) series.

**Stack:** Laravel 13, Inertia, React 19, MySQL, the official Anthropic PHP SDK.

## Features

- Sign-up and login with email verification
- Chats with an optional system prompt, private to their owner
- Replies streamed as they are written, with a Stop button that keeps the partial answer
- Multi-turn history
- Markdown and code blocks
- Token usage under each reply
- Clear error messages, a daily message limit and a per-chat limit

The full behaviour is described in [docs/SPEC.md](docs/SPEC.md).

## Requirements

- PHP 8.4 or newer
- Composer
- Node.js 22 or newer
- MySQL
- An Anthropic API key with credit, from <https://console.anthropic.com>

## Setup

```bash
git clone https://github.com/haroonurasheed/claude-chat-starter.git
cd claude-chat-starter
cp .env.example .env
```

Create an empty MySQL database, then set these in `.env`:

```env
DB_DATABASE=claude_chat
DB_USERNAME=
DB_PASSWORD=
ANTHROPIC_API_KEY=
```

Install, migrate, build and start:

```bash
composer setup
composer run dev
```

Open <http://localhost:8000> and register. With `MAIL_MAILER=log`, the verification link is written to `storage/logs/laravel.log`.

## Configuration

| Variable                             | Default           | Purpose                                                                  |
| ------------------------------------ | ----------------- | ------------------------------------------------------------------------ |
| `ANTHROPIC_API_KEY`                  | none              | Your API key. It stays on the server.                                    |
| `ANTHROPIC_MODEL`                    | `claude-opus-5-6` | Model for new chats. `claude-haiku-5-5` is cheaper.                      |
| `ANTHROPIC_EFFORT`                   | `medium`          | How much work Claude puts into a reply.                                  |
| `ANTHROPIC_MAX_TOKENS`               | `16000`           | Longest reply, in tokens.                                                |
| `CHAT_DAILY_MESSAGE_LIMIT`           | `50`              | Messages per user per day. Resets at midnight in the app timezone (UTC). |
| `CHAT_MAX_MESSAGE_CHARS`             | `8000`            | Longest message or system prompt.                                        |
| `CHAT_MAX_MESSAGES_PER_CONVERSATION` | `100`             | Questions and replies in one chat.                                       |
| `REGISTRATION_ENABLED`               | `true`            | Set to `false` to stop new sign-ups.                                     |

Each chat keeps the model it was created with.

## How it works

- Only [AnthropicChatClient](app/Services/Claude/AnthropicChatClient.php) talks to the SDK. The rest of the app uses the `ChatClient` interface.
- The send route returns Server-Sent Events: `delta`, `done` and `error`.
- Replies are stored with every content block and sent back unchanged. Stopped, failed and refused replies stay on screen but are not sent back. A refused question is left out too.
- If a request is refused, the API can retry it on a fallback model. This is not used with Haiku.

## Tests

```bash
php artisan test       # tests only; no API calls, in-memory SQLite
composer ci:check      # formatting, lint, type checks and tests
```

Do not run the tests while the configuration is cached.

## Deployment

**Before going public:** registration is open, so anyone who signs up spends your API credit, up to the daily limit each. Set a spend limit in the Anthropic Console, or set `REGISTRATION_ENABLED=false` once your own account exists.

1. Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` to your HTTPS address, `SESSION_SECURE_COOKIE=true` and a real mail driver.
2. Point the web server at the `public/` directory.
3. Run:

    ```bash
    composer install --no-dev --optimize-autoloader
    php artisan key:generate   # first deployment only
    npm ci && npm run build
    php artisan migrate --force
    php artisan optimize
    ```

4. Make `storage/` and `bootstrap/cache/` writable by the web server.

### Streaming on a real server

A web server or proxy can hold back the stream or hide a disconnect. After deploying, check that words appear one at a time, then press Stop and reload: the partial reply should be saved.

- **Nginx:** the app sends `X-Accel-Buffering: no`. Raise `fastcgi_read_timeout` (for example to `300s`).
- **Apache with PHP-FPM:** add `flushpackets=on` to the FastCGI proxy settings, and raise `ProxyTimeout`.
- **Compression:** do not compress `text/event-stream`.
- **PHP-FPM:** `request_terminate_timeout` must be longer than your longest reply. Each reply in progress holds one worker.

## Not included

File uploads, retrieval, tools, agents, changing the model in the interface, Markdown tables and syntax highlighting.

## License

[MIT](LICENSE)
