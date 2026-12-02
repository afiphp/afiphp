<?php

declare(strict_types=1);

namespace Afiphp\Billing;

/**
 * A VAT rate, valued by ARCA's code (the Id of an Iva row). EXEMPT and UNTAXED use the codes of ARCA's
 * VAT table (2 Exento, 1 No gravado), but WSFE never receives them in an Iva row: those amounts go in
 * ImpOpEx and ImpTotConc.
 */
enum VatRate: int
{
    case UNTAXED = 1;
    case EXEMPT = 2;
    case ZERO = 3;
    case REDUCED_10_5 = 4;
    case STANDARD_21 = 5;
    case INCREASED_27 = 6;
    case REDUCED_5 = 8;
    case REDUCED_2_5 = 9;
}
