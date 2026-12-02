<?php

declare(strict_types=1);

namespace Afiphp\Billing;

/** Receiver identification, valued by ARCA's code (DocTipo). */
enum DocumentType: int
{
    case CUIT = 80;
    case CUIL = 86;
    case DNI = 96;
}
