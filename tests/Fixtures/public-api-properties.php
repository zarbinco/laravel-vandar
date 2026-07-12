<?php

declare(strict_types=1);

return [
    'Zarbinco\\LaravelVandar\\DTO\\IpgSendData' => [
        'amount' => [
            'type' => 'string|int',
            'visibility' => 'public',
            'readonly' => true,
        ],
        'callbackUrl' => [
            'type' => '?string',
            'visibility' => 'public',
            'readonly' => true,
        ],
        'factorNumber' => [
            'type' => 'string|int|null',
            'visibility' => 'public',
            'readonly' => true,
        ],
        'description' => [
            'type' => '?string',
            'visibility' => 'public',
            'readonly' => true,
        ],
        'additional' => [
            'type' => 'array',
            'visibility' => 'public',
            'readonly' => true,
        ],
    ],
    'Zarbinco\\LaravelVandar\\DTO\\SettlementCreateData' => [
        'iban' => [
            'type' => 'string',
            'visibility' => 'public',
            'readonly' => true,
        ],
        'amount' => [
            'type' => 'string|int',
            'visibility' => 'public',
            'readonly' => true,
        ],
        'trackId' => [
            'type' => '?string',
            'visibility' => 'public',
            'readonly' => true,
        ],
        'additional' => [
            'type' => 'array',
            'visibility' => 'public',
            'readonly' => true,
        ],
    ],
    'Zarbinco\\LaravelVandar\\DTO\\RefundCreateData' => [
        'amount' => [
            'type' => 'string|int|null',
            'visibility' => 'public',
            'readonly' => true,
        ],
        'trackId' => [
            'type' => '?string',
            'visibility' => 'public',
            'readonly' => true,
        ],
        'additional' => [
            'type' => 'array',
            'visibility' => 'public',
            'readonly' => true,
        ],
    ],
];
