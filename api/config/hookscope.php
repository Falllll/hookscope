<?php

declare(strict_types=1);

return [

    // Largest request body the capture endpoint stores; larger bodies get 413.
    'max_body_bytes' => (int) env('HOOKSCOPE_MAX_BODY_BYTES', 1024 * 1024),

    // Anonymous bins expire this many hours after creation.
    'anonymous_ttl_hours' => (int) env('HOOKSCOPE_ANONYMOUS_TTL_HOURS', 24),

    // Abuse limits.
    'anonymous_bins_per_ip_per_day' => (int) env('HOOKSCOPE_ANONYMOUS_BINS_PER_IP_PER_DAY', 5),
    'capture_per_token_per_minute' => (int) env('HOOKSCOPE_CAPTURE_PER_TOKEN_PER_MINUTE', 120),
    'capture_per_ip_per_minute' => (int) env('HOOKSCOPE_CAPTURE_PER_IP_PER_MINUTE', 300),
    'viewer_per_ip_per_minute' => (int) env('HOOKSCOPE_VIEWER_PER_IP_PER_MINUTE', 240),

];
