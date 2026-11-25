<?php
// Copy this file to config.php and fill in your values. Never commit config.php.
return [
    // Any OpenAI-compatible Chat Completions endpoint: OpenAI, DeepSeek, OpenRouter, Groq, a local server…
    'api_url'   => 'https://api.openai.com/v1/chat/completions',
    'api_key'   => getenv('ASSISTANT_API_KEY') ?: '',
    'model'     => 'gpt-4o-mini',
    'extra_body' => [],               // provider-specific fields, e.g. ['thinking' => ['type' => 'disabled']]

    // Who the assistant speaks for. Keep it factual: the model must not invent anything beyond this and the knowledge base.
    'business'  => 'ACME Dental, a dental clinic in Kyiv. Opening hours Mon–Sat 9:00–20:00. Phone +380 00 000 00 00.',
    'tone'      => 'friendly, concise, professional',

    // Only these origins may call the API from a browser (exact scheme + host).
    'allowed_origins' => ['https://example.com', 'https://www.example.com'],

    // Where leads go. Leave a value empty to disable that channel.
    'telegram_token' => '',           // bot token from @BotFather
    'telegram_chat'  => '',           // your chat id or channel id
    'leads_file'     => __DIR__ . '/data/leads.jsonl',

    // Spending and abuse limits (per day).
    'limits' => [
        'visitor_messages' => 25,     // per visitor (hashed IP)
        'global_messages'  => 500,
        'global_tokens'    => 1000000,
        'max_input_chars'  => 700,
        'max_history'      => 10,
        'max_answer_tokens'=> 500,
    ],

    // Shown when a limit is reached or the AI provider fails.
    'fallback_message' => 'Thanks for your interest! Our assistant is resting right now — please call us or leave your phone number and we will get back to you.',

    // Set to true only if your server is behind a trusted reverse proxy that sets X-Forwarded-For.
    'trust_proxy' => false,
];
