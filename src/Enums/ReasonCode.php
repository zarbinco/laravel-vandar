<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Enums;

use Zarbinco\LaravelVandar\Support\ReasonCodes;

enum ReasonCode: string
{
    case REPM = 'REPM';
    case RENT = 'RENT';
    case DEIP = 'DEIP';
    case MOPP = 'MOPP';
    case LEAS = 'LEAS';
    case DEMP = 'DEMP';
    case BULL = 'BULL';
    case GDDS = 'GDDS';
    case FXAP = 'FXAP';
    case CRYP = 'CRYP';
    case INVF = 'INVF';
    case INVR = 'INVR';
    case INVI = 'INVI';
    case PRIN = 'PRIN';
    case PRIR = 'PRIR';
    case PRII = 'PRII';
    case POSA = 'POSA';
    case RTAP = 'RTAP';
    case IHRP = 'IHRP';
    case INSR = 'INSR';
    case CDAP = 'CDAP';
    case TCAP = 'TCAP';
    case GEAC = 'GEAC';
    case QFCL = 'QFCL';
    case QFCR = 'QFCR';
    case LRPA = 'LRPA';
    case CPAC = 'CPAC';
    case NGOP = 'NGOP';
    case LMAP = 'LMAP';
    case FAML = 'FAML';
    case LOAN = 'LOAN';
    case LOAR = 'LOAR';
    case ALMY = 'ALMY';
    case INHE = 'INHE';
    case COMP = 'COMP';
    case RELF = 'RELF';
    case LIQP = 'LIQP';
    case LIQR = 'LIQR';
    case IMPR = 'IMPR';
    case COLD = 'COLD';
    case COLR = 'COLR';

    public function title(string $locale = 'fa'): string
    {
        return ReasonCodes::title($this, $locale);
    }
}
