<?php

return [
    'primary_provider' => env('AI_PRIMARY_PROVIDER', 'groq'),
    'fallback_provider' => env('AI_FALLBACK_PROVIDER', 'gemini'),

    'features' => [
        'cassie_enabled' => env('FEATURE_CASSIE_ENABLED', true),
        'groq_enabled' => env('AI_GROQ_ENABLED', true),
        'gemini_enabled' => env('AI_GEMINI_ENABLED', true),
    ],

    'quiz_difficulties' => [
        'beginner' => [
            'rubric' => 'Assess one core concept using basic syntax and code of 1-5 lines. Use very plausible but clearly incorrect distractors.',
        ],
        'intermediate' => [
            'rubric' => 'Combine two related concepts and trace code up to about 10 lines. Target common mistakes.',
        ],
        'advanced' => [
            'rubric' => 'Test relevant edge cases, scope, references versus values, built-in function behavior, or performance trade-offs.',
        ],
        'expert' => [
            'rubric' => 'Test subtle language semantics or quirks, multi-step tracing, complexity, and concurrency or memory behavior where relevant. Keep code to about 20 lines.',
        ],
    ],

    'topic_cache_seconds' => 90,
    'document_chunk_characters' => 24000,
];
