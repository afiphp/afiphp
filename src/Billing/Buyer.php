<?php

declare(strict_types=1);

namespace Afiphp\Billing;

/** One of several buyers of a voucher (Comprador), as ARCA has it. afiphp does not interpret it. */
final readonly class Buyer
{
    /**
     * @param int $documentType ARCA's document type code (DocTipo).
     * @param float $percentage The buyer's share, as ARCA sends it.
     * @internal Constructed from ARCA's answer.
     */
    public function __construct(
        public int $documentType,
        public string $document,
        public float $percentage,
    ) {}
}
