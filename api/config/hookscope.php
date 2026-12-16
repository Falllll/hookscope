<?php

declare(strict_types=1);

return [

    // Largest request body the capture endpoint stores; larger bodies get 413.
    'max_body_bytes' => (int) env('HOOKSCOPE_MAX_BODY_BYTES', 1024 * 1024),

    // Largest custom response body a bin may return.
    'max_response_body_bytes' => (int) env('HOOKSCOPE_MAX_RESPONSE_BODY_BYTES', 64 * 1024),

    // Stripe-style signatures: max distance between the signed timestamp and arrival.
    'stripe_tolerance_seconds' => (int) env('HOOKSCOPE_STRIPE_TOLERANCE_SECONDS', 300),

    // Anonymous bins expire this many hours after creation.
    'anonymous_ttl_hours' => (int) env('HOOKSCOPE_ANONYMOUS_TTL_HOURS', 24),

    // Abuse limits.
    'anonymous_bins_per_ip_per_day' => (int) env('HOOKSCOPE_ANONYMOUS_BINS_PER_IP_PER_DAY', 5),
    'capture_per_token_per_minute' => (int) env('HOOKSCOPE_CAPTURE_PER_TOKEN_PER_MINUTE', 120),
    'capture_per_ip_per_minute' => (int) env('HOOKSCOPE_CAPTURE_PER_IP_PER_MINUTE', 300),
    'viewer_per_ip_per_minute' => (int) env('HOOKSCOPE_VIEWER_PER_IP_PER_MINUTE', 240),

    // Accounts.
    'saved_ttl_days' => (int) env('HOOKSCOPE_SAVED_TTL_DAYS', 7),
    // Stored requests per bin; older ones are deleted first (on capture, and hourly).
    'max_requests_per_bin' => (int) env('HOOKSCOPE_MAX_REQUESTS_PER_BIN', 500),

    'max_bins_per_user' => (int) env('HOOKSCOPE_MAX_BINS_PER_USER', 20),
    'login_per_email_per_minute' => (int) env('HOOKSCOPE_LOGIN_PER_EMAIL_PER_MINUTE', 5),
    'login_per_ip_per_minute' => (int) env('HOOKSCOPE_LOGIN_PER_IP_PER_MINUTE', 20),
    'register_per_ip_per_hour' => (int) env('HOOKSCOPE_REGISTER_PER_IP_PER_HOUR', 10),

    // Replay (outbound requests through the SSRF guard).
    'replay_timeout_seconds' => (int) env('HOOKSCOPE_REPLAY_TIMEOUT_SECONDS', 10),
    'replays_per_bin_per_minute' => (int) env('HOOKSCOPE_REPLAYS_PER_BIN_PER_MINUTE', 10),
    'replays_per_ip_per_minute' => (int) env('HOOKSCOPE_REPLAYS_PER_IP_PER_MINUTE', 30),

    // DEVELOPMENT ONLY. Comma-separated CIDRs the SSRF guard may let replays reach, e.g.
    // "127.0.0.1/32" for a local echo server. Empty (off) by default; never set it in
    // production. Only loopback/private ranges can be opened this way: link-local
    // (169.254.0.0/16, cloud metadata) and every other blocked range stay blocked.
    'replay_dev_allow_cidrs' => (string) env('HOOKSCOPE_REPLAY_DEV_ALLOW_CIDRS', ''),

];
