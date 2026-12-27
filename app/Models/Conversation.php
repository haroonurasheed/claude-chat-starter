<?php

namespace App\Models;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string|null $system_prompt
 * @property string $model
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['title', 'system_prompt', 'model'])]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * The messages to send to Claude: questions, and complete replies exactly
     * as saved. A refused reply also takes its question out.
     *
     * @return list<array{role: string, content: list<array<string, mixed>>}>
     */
    public function history(): array
    {
        $history = [];

        foreach ($this->messages()->oldest('id')->get() as $message) {
            if ($message->status === MessageStatus::Complete) {
                $history[] = ['role' => $message->role->value, 'content' => $message->content];
            } elseif ($message->status === MessageStatus::Refused && $message->role === MessageRole::Assistant) {
                array_pop($history);
            }
        }

        return $history;
    }
}
