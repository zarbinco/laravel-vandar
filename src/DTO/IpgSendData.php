<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\DTO;

use Zarbinco\LaravelVandar\Contracts\VandarRequestData;

final readonly class IpgSendData implements VandarRequestData
{
    /**
     * @param  array<string, mixed>  $additional
     */
    public function __construct(
        public int|string $amount,
        public ?string $callbackUrl = null,
        public int|string|null $factorNumber = null,
        public ?string $description = null,
        public array $additional = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $additional = $this->additional;

        unset(
            $additional['amount'],
            $additional['callback_url'],
            $additional['factorNumber'],
            $additional['description'],
        );

        $required = array_filter([
            'amount' => $this->amount,
            'callback_url' => $this->callbackUrl,
        ], static fn (mixed $value): bool => $value !== null);

        $optional = array_filter([
            'factorNumber' => $this->factorNumber,
            'description' => $this->description,
        ], static fn (mixed $value): bool => $value !== null);

        return array_merge($required, $additional, $optional);
    }
}
