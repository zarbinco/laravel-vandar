<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\DTO;

use Zarbinco\LaravelVandar\Contracts\VandarRequestData;

final readonly class SettlementCreateData implements VandarRequestData
{
    /**
     * @param  array<string, mixed>  $additional
     */
    public function __construct(
        public string $iban,
        public int|string $amount,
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
            $additional['iban'],
            $additional['amount'],
            $additional['track_id'],
        );

        $required = [
            'iban' => $this->iban,
            'amount' => $this->amount,
        ];

        $optional = array_filter([
            'track_id' => $this->trackId,
        ], static fn (mixed $value): bool => $value !== null);

        return array_merge($required, $additional, $optional);
    }
}
