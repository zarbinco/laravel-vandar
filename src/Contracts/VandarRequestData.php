<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Contracts;

interface VandarRequestData
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
