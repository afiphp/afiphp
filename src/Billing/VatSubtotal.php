<?php

declare(strict_types=1);

namespace Afiphp\Billing;

/** Base and VAT amount in integer cents. */
final readonly class VatSubtotal
{
    /** @param int $rate ARCA's VAT rate code: VatRate::tryFrom($rate) when afiphp knows it. */
    public function __construct(
        public int $rate,
        public int $base,
        public int $amount,
    ) {}
}
