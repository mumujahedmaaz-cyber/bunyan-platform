<?php

return [
    'proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('APP_TRUSTED_PROXIES', '172.19.0.1'))),
        static fn (string $proxy): bool => $proxy !== '' && $proxy !== '*' && $proxy !== '**',
    )),
];
