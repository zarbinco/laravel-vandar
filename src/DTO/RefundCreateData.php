<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\DTO;

use Zarbinco\LaravelVandar\Contracts\VandarRequestData;

final readonly class RefundCreateData implements VandarRequestData
{
    /**
     * @param  array<string, mixed>  $additional
     */
    public function __construct(
        public int|string|null $amount = null,
        public ?string $trackId = null,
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
            $additional['track_id'],
        );

        return array_merge(array_filter([
            'amount' => $this->amount,
            'track_id' => $this->trackId,
        ], static fn (mixed $value): bool => $value !== null), $additional);
    }
}
