<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\DTO;

use InvalidArgumentException;
use Zarbinco\LaravelVandar\Contracts\VandarRequestData;
use Zarbinco\LaravelVandar\Enums\ReasonCode;
use Zarbinco\LaravelVandar\Support\ReasonCodes;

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
        public ReasonCode|string|null $reasonCode = null,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public function toArray(): array
    {
        $additional = $this->additional;

        unset(
            $additional['iban'],
            $additional['amount'],
            $additional['track_id'],
        );

        // DTOs serialized before reasonCode was introduced may lack the property.
        $reasonCode = $this->reasonCode ?? null;

        if ($reasonCode !== null) {
            $reasonCode = ReasonCodes::require($reasonCode);

            if (array_key_exists('reason_code', $additional) && $additional['reason_code'] !== $reasonCode) {
                throw new InvalidArgumentException('The additional reason_code must match the explicit reasonCode.');
            }

            $additional['reason_code'] = $reasonCode;
        }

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
