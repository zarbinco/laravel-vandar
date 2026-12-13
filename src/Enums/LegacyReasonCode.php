<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Enums;

use Zarbinco\LaravelVandar\Support\ReasonCodes;

enum LegacyReasonCode: string
{
    case CODE_01 = '01';
    case CODE_02 = '02';
    case CODE_03 = '03';
    case CODE_04 = '04';
    case CODE_05 = '05';
    case CODE_06 = '06';
    case CODE_07 = '07';
    case CODE_08 = '08';
    case CODE_09 = '09';
    case CODE_10 = '10';
    case CODE_11 = '11';
    case CODE_12 = '12';
    case CODE_13 = '13';
    case CODE_14 = '14';
    case CODE_15 = '15';
    case CODE_16 = '16';
    case CODE_17 = '17';
    case CODE_18 = '18';
    case CODE_19 = '19';

    public function title(string $locale = 'fa'): string
    {
        return ReasonCodes::title($this, $locale);
    }
}
