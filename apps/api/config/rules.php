<?php

return [
    'enabled' => (bool) env('RULES_ENGINE_ENABLED', true),
    'debug_log_skipped' => (bool) env('RULES_ENGINE_DEBUG_LOG_SKIPPED', false),
    'async_processing' => (bool) env('RULES_ENGINE_ASYNC_PROCESSING', true),
    'queue' => env('RULES_ENGINE_QUEUE', 'rules'),
];
