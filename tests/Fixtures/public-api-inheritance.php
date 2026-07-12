<?php

declare(strict_types=1);

return [
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarException' => [
        'parent' => 'RuntimeException',
        'catchable_as' => [
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException' => [
        'parent' => 'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
        'catchable_as' => [
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarAuthenticationException' => [
        'parent' => 'Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException',
        'catchable_as' => [
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException',
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarAuthorizationException' => [
        'parent' => 'Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException',
        'catchable_as' => [
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException',
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarBusinessNotConfiguredException' => [
        'parent' => 'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
        'catchable_as' => [
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarIpgApiKeyNotConfiguredException' => [
        'parent' => 'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
        'catchable_as' => [
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarIpgCallbackException' => [
        'parent' => 'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
        'catchable_as' => [
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarRateLimitException' => [
        'parent' => 'Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException',
        'catchable_as' => [
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException',
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarServerException' => [
        'parent' => 'Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException',
        'catchable_as' => [
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException',
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarTokenException' => [
        'parent' => 'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
        'catchable_as' => [
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarTokenRefreshException' => [
        'parent' => 'Zarbinco\\LaravelVandar\\Exceptions\\VandarTokenException',
        'catchable_as' => [
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarTokenException',
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarTokenUnavailableException' => [
        'parent' => 'Zarbinco\\LaravelVandar\\Exceptions\\VandarTokenException',
        'catchable_as' => [
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarTokenException',
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarUnsupportedTokenStoreException' => [
        'parent' => 'Zarbinco\\LaravelVandar\\Exceptions\\VandarTokenException',
        'catchable_as' => [
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarTokenException',
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
    'Zarbinco\\LaravelVandar\\Exceptions\\VandarValidationException' => [
        'parent' => 'Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException',
        'catchable_as' => [
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException',
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarException',
            'Throwable',
        ],
        'interfaces' => [
            'Throwable',
        ],
    ],
];
