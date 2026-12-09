<?php

declare(strict_types=1);

namespace Afiphp\Billing;

use Afiphp\Internal\Billing\InvoiceCalculator;

/** Pure calculation in integer cents: no login, number allocation, or fiscal side effects. */
final readonly class Preview
{
    /** @param list<VatSubtotal> $vatByRate */
    public function __construct(
        public InvoiceClass $class,
        public int $net,
        public int $vat,
        public int $exempt,
        public int $untaxed,
        public int $total,
        public array $vatByRate,
        public int $otherTaxes,
    ) {}

    /**
     * Calculate and validate an invoice's class and amounts for an issuer with this VAT condition.
     * Needs no configuration or certificate, and does not contact ARCA or reserve a number.
     */
    public static function of(Invoice $invoice, VatCondition $issuer): self
    {
        return InvoiceCalculator::calculate($invoice, $issuer);
    }
}
