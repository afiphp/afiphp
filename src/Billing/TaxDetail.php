<?php

declare(strict_types=1);

namespace Afiphp\Billing;

/** A non-VAT tax row (Tributo) of an authorized voucher. Amounts are in integer cents. */
final readonly class TaxDetail
{
    /**
     * @param int $type ARCA's tax type code: OtherTaxType::tryFrom($type) when afiphp knows it.
     * @param string $percentage A decimal string with two decimals, such as "3.00".
     * @internal Constructed from the invoice or from ARCA's answer.
     */
    public function __construct(
        public int $type,
        public string $description,
        public int $base,
        public string $percentage,
        public int $amount,
    ) {}
}
