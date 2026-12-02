<?php

declare(strict_types=1);

namespace Afiphp\Billing;

use DateTimeImmutable;

/** A voucher that a note adjusts (CbteAsoc), as ARCA has it. */
final readonly class AssociatedVoucher
{
    /**
     * @param int $type ARCA's voucher type code (CbteTipo), such as 1 for a class A invoice.
     * @param string|null $cuit The issuer of the associated voucher, when ARCA has it.
     * @internal Constructed from the invoice or from ARCA's answer.
     */
    public function __construct(
        public int $type,
        public int $salesPoint,
        public int $number,
        public ?string $cuit,
        public ?DateTimeImmutable $date,
    ) {}
}
