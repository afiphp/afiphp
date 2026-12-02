<?php

declare(strict_types=1);

namespace Afiphp\Billing;

/** An optional field (Opcional) of a voucher, as ARCA has it. afiphp does not interpret it. */
final readonly class OptionalField
{
    /** @internal Constructed from ARCA's answer. */
    public function __construct(
        public string $id,
        public string $value,
    ) {}
}
