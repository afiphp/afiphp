<?php

declare(strict_types=1);

namespace Afiphp\Billing;

use Stringable;

/** An observation or event as ARCA reported it (Obs, Evt). */
final readonly class ArcaMessage implements Stringable
{
    /** @internal Constructed from ARCA's answers. */
    public function __construct(
        public int $code,
        public string $message,
    ) {}

    public function __toString(): string
    {
        return "({$this->code}) {$this->message}";
    }
}
