<?php

namespace App\Models;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $conversation_id
 * @property MessageRole $role
 * @property list<array<string, mixed>> $content
 * @property MessageStatus $status
 * @property string|null $stop_reason
 * @property string|null $model
 * @property int|null $input_tokens
 * @property int|null $output_tokens
 * @property int|null $cache_read_tokens
 * @property int|null $cache_write_tokens
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['role', 'content', 'status', 'stop_reason', 'model', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens'])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    /**
     * Saving a message moves its chat to the top of the list.
     *
     * @var list<string>
     */
    protected $touches = ['conversation'];

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * What the browser sees. Only text: thinking blocks and signatures stay on the server.
     *
     * @return array{id: int, role: MessageRole, status: MessageStatus, text: string, cutOff: bool, usage: array{input: int, cached: int, output: int}|null}
     */
    public function toChat(): array
    {
        return [
            'id' => $this->id,
            'role' => $this->role,
            'status' => $this->status,
            'text' => collect($this->content)->where('type', 'text')->implode('text', ''),
            'cutOff' => $this->stop_reason === 'max_tokens',
            // Unfinished replies have no final counts. Input includes what was cached.
            'usage' => $this->output_tokens !== null && in_array($this->status, [MessageStatus::Complete, MessageStatus::Refused], true)
                ? [
                    'input' => $this->input_tokens + $this->cache_read_tokens + $this->cache_write_tokens,
                    'cached' => $this->cache_read_tokens ?? 0,
                    'output' => $this->output_tokens,
                ]
                : null,
        ];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'content' => 'array',
            'status' => MessageStatus::class,
        ];
    }
}
