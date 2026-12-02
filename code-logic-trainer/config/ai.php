<?php

return [
    'primary_provider' => env('AI_PRIMARY_PROVIDER', 'groq'),
    'fallback_provider' => env('AI_FALLBACK_PROVIDER', 'gemini'),

    'features' => [
        'cassie_enabled' => env('FEATURE_CASSIE_ENABLED', true),
        'groq_enabled' => env('AI_GROQ_ENABLED', true),
        'gemini_enabled' => env('AI_GEMINI_ENABLED', true),
    ],

    'topic_cache_seconds' => 90,
    'document_chunk_characters' => 24000,
];
