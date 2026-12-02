<?php

declare(strict_types=1);

namespace Afiphp\Billing;

/**
 * A VAT rate, valued by ARCA's code (the Id of an Iva row, FEParamGetTiposIva). WSFE has no code for
 * EXEMPT and UNTAXED, whose amounts go in ImpOpEx and ImpTotConc: they take the codes of WSMTXCA's VAT
 * table (2 Exento, 1 No gravado), and WSFE never receives them in an Iva row.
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
