<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Anthropic API
    |--------------------------------------------------------------------------
    */

    'api_key' => env('ANTHROPIC_API_KEY'),

    'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-6'),

    'effort' => env('ANTHROPIC_EFFORT', 'medium'),

    'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 16000),

    /*
    |--------------------------------------------------------------------------
    | Chat Limits
    |--------------------------------------------------------------------------
    */

    'daily_message_limit' => (int) env('CHAT_DAILY_MESSAGE_LIMIT', 50),

    'max_message_chars' => (int) env('CHAT_MAX_MESSAGE_CHARS', 8000),

    'max_messages_per_conversation' => (int) env('CHAT_MAX_MESSAGES_PER_CONVERSATION', 100),

];
