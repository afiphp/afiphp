<?php

declare(strict_types=1);

namespace Afiphp\Billing;

/**
 * A fiscal assertion by the caller, not inferred from a document or a registry. Valued by ARCA's code
 * (CondicionIVAReceptorId).
 */
enum VatCondition: int
{
    case RESPONSABLE_INSCRIPTO = 1;
    case EXENTO = 4;
    case CONSUMIDOR_FINAL = 5;
    case MONOTRIBUTISTA = 6;
    case MONOTRIBUTISTA_SOCIAL = 13;
    case NO_ALCANZADO = 15;
    case MONOTRIBUTO_TRABAJADOR_INDEPENDIENTE_PROMOVIDO = 16;
}
