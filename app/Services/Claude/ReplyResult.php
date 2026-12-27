<?php

namespace App\Services\Claude;

use App\Enums\MessageStatus;

class ReplyResult
{
    /**
     * @param  list<array<string, mixed>>  $blocks  Content blocks exactly as the API returned them.
     */
    public function __construct(
        public readonly array $blocks,
        public readonly MessageStatus $status,
        public readonly ?string $stopReason,
        public readonly string $model,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly int $cacheReadTokens,
        public readonly int $cacheWriteTokens,
    ) {}
}
