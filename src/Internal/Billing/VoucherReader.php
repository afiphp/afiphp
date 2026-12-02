<?php

declare(strict_types=1);

namespace Afiphp\Internal\Billing;

use Afiphp\Billing\ArcaMessage;
use Afiphp\Billing\AssociatedPeriod;
use Afiphp\Billing\AssociatedVoucher;
use Afiphp\Billing\Authorization;
use Afiphp\Billing\Buyer;
use Afiphp\Billing\Currency;
use Afiphp\Billing\Invoice;
use Afiphp\Billing\InvoiceClass;
use Afiphp\Billing\InvoiceKind;
use Afiphp\Billing\IssueResult;
use Afiphp\Billing\Item;
use Afiphp\Billing\OptionalField;
use Afiphp\Billing\OtherTax;
use Afiphp\Billing\OtherTaxType;
use Afiphp\Billing\Preview;
use Afiphp\Billing\QrCode;
use Afiphp\Billing\Receiver;
use Afiphp\Billing\ServicePeriod;
use Afiphp\Billing\TaxDetail;
use Afiphp\Billing\VatCondition;
use Afiphp\Billing\VatRate;
use Afiphp\Billing\VatSubtotal;
use Afiphp\Exceptions\InvalidResponseException;
use Afiphp\Internal\WebServices\WsResponse;
use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;
use UnexpectedValueException;

/** @internal Reads a FECompConsultar answer strictly, and derives a full credit note from it. */
final class VoucherReader
{
    private const OPERATION = 'FECompConsultar';

    /** The voucher in a FECompConsultar result. */
    public static function resultGet(object $result): object
    {
        $voucher = $result->ResultGet ?? null;
        if (!is_object($voucher)) {
            throw new InvalidResponseException(
                'ARCA returned an empty or invalid ResultGet.',
                $result,
                self::OPERATION,
            );
        }

        return $voucher;
    }

    /**
     * Observations of a voucher whose identity is already proven. Malformed ones are dropped, never
     * the authorization they came with.
     * @return list<ArcaMessage>
     */
    public static function lenientMessages(object $voucher): array
    {
        try {
            return WsResponse::arcaMessages($voucher->Observaciones->Obs ?? null);
        } catch (UnexpectedValueException) {
            return [];
        }
    }

    /**
     * @param object $result The whole FECompConsultar result.
     * @throws InvalidResponseException When the answer is malformed or about another voucher.
     * @throws UnexpectedValueException When the voucher was not authorized with a CAE.
     */
    public static function read(
        object $result,
        InvoiceClass $class,
        InvoiceKind $kind,
        int $salesPoint,
        int $number,
        string $issuerCuit,
    ): IssueResult {
        $found = self::resultGet($result);
        $type = InvoiceMapper::type($class, $kind);
        $integer = static function (mixed $value, string $field) use ($found): int {
            $value = FiscalEvidence::integer($value);
            if ($value === null || strlen($value) > 18) {
                throw self::invalid("ARCA's voucher has an invalid {$field}.", $found);
            }

            return (int) $value;
        };
        $cents = static function (mixed $value, string $field) use ($found): int {
            $value = FiscalEvidence::decimal($value, 2);
            if ($value === null) {
                throw self::invalid("ARCA's voucher has an invalid {$field}.", $found);
            }

            return Amounts::fromDecimal($value);
        };
        foreach ([
            'CbteTipo' => $type,
            'PtoVta' => $salesPoint,
            'CbteDesde' => $number,
            'CbteHasta' => $number,
        ] as $field => $expected) {
            if ($integer($found->{$field} ?? null, $field) !== $expected) {
                throw self::invalid('ARCA returned a different voucher than the one requested.', $found);
            }
        }
        if (($found->Resultado ?? null) !== 'A') {
            throw self::invalid('ARCA returned a voucher that is not authorized.', $found);
        }
        if (($found->EmisionTipo ?? null) !== 'CAE') {
            throw new UnexpectedValueException(
                'The voucher was not authorized with a CAE; afiphp only reads CAE vouchers.',
            );
        }
        $date = self::date($found->CbteFch ?? null, 'CbteFch', $found);
        try {
            $authorization = new Authorization(
                is_string($found->CodAutorizacion ?? null) || is_int($found->CodAutorizacion ?? null)
                    ? (string) $found->CodAutorizacion
                    : '',
                self::date($found->FchVto ?? null, 'FchVto', $found),
            );
        } catch (InvalidArgumentException $exception) {
            throw self::invalid("ARCA's voucher has an invalid authorization code.", $found, $exception);
        }

        $vatByRate = [];
        foreach (WsResponse::items($found->Iva->AlicIva ?? null) as $row) {
            $id = $integer(WsResponse::field($row, 'Id'), 'VAT rate');
            if (isset($vatByRate[$id])) {
                throw self::invalid("ARCA's voucher repeats the VAT rate {$id}.", $found);
            }
            $vatByRate[$id] = new VatSubtotal(
                $id,
                $cents(WsResponse::field($row, 'BaseImp'), 'VAT base'),
                $cents(WsResponse::field($row, 'Importe'), 'VAT amount'),
            );
        }
        ksort($vatByRate);
        $vatByRate = array_values($vatByRate);

        $otherTaxes = [];
        foreach (WsResponse::items($found->Tributos->Tributo ?? null) as $row) {
            $percentage = FiscalEvidence::decimal(WsResponse::field($row, 'Alic'), 2);
            $description = WsResponse::field($row, 'Desc', '');
            if ($percentage === null || !is_string($description)) {
                throw self::invalid("ARCA's voucher has an invalid tax row.", $found);
            }
            $otherTaxes[] = new TaxDetail(
                $integer(WsResponse::field($row, 'Id'), 'tax type'),
                $description,
                $cents(WsResponse::field($row, 'BaseImp'), 'tax base'),
                $percentage,
                $cents(WsResponse::field($row, 'Importe'), 'tax amount'),
            );
        }

        $net = $cents($found->ImpNeto ?? null, 'ImpNeto');
        $vat = $cents($found->ImpIVA ?? null, 'ImpIVA');
        $exempt = $cents($found->ImpOpEx ?? null, 'ImpOpEx');
        $untaxed = $cents($found->ImpTotConc ?? null, 'ImpTotConc');
        $taxes = $cents($found->ImpTrib ?? null, 'ImpTrib');
        $total = $cents($found->ImpTotal ?? null, 'ImpTotal');
        if (($net + $vat + $exempt + $untaxed + $taxes) !== $total) {
            throw self::invalid("ARCA's voucher amounts do not add up to its total.", $found);
        }
        if (
            $vatByRate !== []
            && (
                array_sum(array_map(static fn (VatSubtotal $row): int => $row->base, $vatByRate)) !== $net
                || array_sum(array_map(static fn (VatSubtotal $row): int => $row->amount, $vatByRate)) !== $vat
            )
            || $vatByRate === [] && $vat !== 0
        ) {
            throw self::invalid("ARCA's voucher VAT rows do not add up to its net and VAT amounts.", $found);
        }
        $totals = new Preview($class, $net, $vat, $exempt, $untaxed, $total, $vatByRate, $taxes);

        $concept = $integer($found->Concepto ?? null, 'Concepto');
        $service = null;
        if ($concept === 2 || $concept === 3) {
            try {
                $service = new ServicePeriod(
                    self::date($found->FchServDesde ?? null, 'FchServDesde', $found),
                    self::date($found->FchServHasta ?? null, 'FchServHasta', $found),
                    self::date($found->FchVtoPago ?? null, 'FchVtoPago', $found),
                    $concept === 3,
                );
            } catch (InvalidArgumentException $exception) {
                throw self::invalid("ARCA's voucher has an invalid service period.", $found, $exception);
            }
        } elseif ($concept !== 1) {
            throw self::invalid("ARCA's voucher has an unknown concept.", $found);
        }

        $documentType = $integer($found->DocTipo ?? null, 'DocTipo');
        $document = FiscalEvidence::integer($found->DocNro ?? null) ?? throw self::invalid(
            "ARCA's voucher has an invalid document number.",
            $found,
        );
        $condition = $found->CondicionIVAReceptorId ?? null;
        $condition = $condition === null || $condition === '' ? null : $integer($condition, 'CondicionIVAReceptorId');

        $currency = $found->MonId ?? null;
        if (!is_string($currency) || $currency === '') {
            throw self::invalid("ARCA's voucher has no currency.", $found);
        }
        $exchangeRate = FiscalEvidence::decimal($found->MonCotiz ?? null, 6) ?? throw self::invalid(
            "ARCA's voucher has an invalid exchange rate.",
            $found,
        );
        $exchangeRate = rtrim(rtrim($exchangeRate, '0'), '.');
        $paidInSameCurrency = match ($found->CanMisMonExt ?? null) {
            'S' => true,
            'N' => false,
            null, '' => null,
            default => throw self::invalid("ARCA's voucher has an invalid CanMisMonExt.", $found),
        };

        $associatedVouchers = [];
        foreach (WsResponse::items($found->CbtesAsoc->CbteAsoc ?? null) as $row) {
            $cuit = FiscalEvidence::integer(WsResponse::field($row, 'Cuit'));
            $associatedDate = WsResponse::field($row, 'CbteFch');
            $associatedVouchers[] = new AssociatedVoucher(
                $integer(WsResponse::field($row, 'Tipo'), 'associated voucher type'),
                $integer(WsResponse::field($row, 'PtoVta'), 'associated sales point'),
                $integer(WsResponse::field($row, 'Nro'), 'associated number'),
                $cuit === null || $cuit === '0' ? null : $cuit,
                $associatedDate === null || $associatedDate === ''
                    ? null
                    : self::date($associatedDate, 'associated CbteFch', $found),
            );
        }
        $associatedPeriod = null;
        $period = $found->PeriodoAsoc ?? null;
        $periodFrom = WsResponse::field($period, 'FchDesde');
        $periodTo = WsResponse::field($period, 'FchHasta');
        if ($periodFrom !== null && $periodFrom !== '' || $periodTo !== null && $periodTo !== '') {
            try {
                $associatedPeriod = new AssociatedPeriod(
                    self::date($periodFrom, 'PeriodoAsoc', $found),
                    self::date($periodTo, 'PeriodoAsoc', $found),
                );
            } catch (InvalidArgumentException $exception) {
                throw self::invalid("ARCA's voucher has an invalid associated period.", $found, $exception);
            }
        }

        $optionalFields = [];
        foreach (WsResponse::items($found->Opcionales->Opcional ?? null) as $row) {
            $id = WsResponse::field($row, 'Id');
            $value = WsResponse::field($row, 'Valor', '');
            if (!is_string($id) && !is_int($id) || !is_string($value) && !is_int($value)) {
                throw self::invalid("ARCA's voucher has an invalid optional field.", $found);
            }
            $optionalFields[] = new OptionalField((string) $id, (string) $value);
        }
        $buyers = [];
        foreach (WsResponse::items($found->Compradores->Comprador ?? null) as $row) {
            $percentage = WsResponse::field($row, 'Porcentaje');
            if (!is_int($percentage) && !is_float($percentage) && !is_numeric($percentage)) {
                throw self::invalid("ARCA's voucher has an invalid buyer.", $found);
            }
            $buyers[] = new Buyer(
                $integer(WsResponse::field($row, 'DocTipo'), 'buyer DocTipo'),
                FiscalEvidence::integer(WsResponse::field($row, 'DocNro')) ?? throw self::invalid(
                    "ARCA's voucher has an invalid buyer.",
                    $found,
                ),
                (float) $percentage,
            );
        }
        $activities = array_map(static fn (mixed $row): int => $integer(
            WsResponse::field($row, 'Id'),
            'activity',
        ), WsResponse::items($found->Actividades->Actividad ?? null));

        try {
            $observations = WsResponse::arcaMessages($found->Observaciones->Obs ?? null);
        } catch (UnexpectedValueException $exception) {
            throw self::invalid("ARCA's voucher has malformed observations.", $found, $exception);
        }

        return new IssueResult(
            $class,
            $kind,
            $type,
            $salesPoint,
            $number,
            $date,
            $concept,
            $documentType,
            $document,
            $condition,
            $currency,
            $exchangeRate,
            $paidInSameCurrency,
            $totals,
            $otherTaxes,
            $service,
            $associatedVouchers,
            $associatedPeriod,
            $optionalFields,
            $buyers,
            $activities,
            $authorization,
            $observations,
            FiscalEvidence::events($result),
            FiscalEvidence::timestamp($found->FchProceso ?? null),
            false,
            QrCode::encode(
                $issuerCuit,
                $date,
                $salesPoint,
                $type,
                $number,
                $total,
                $currency,
                $exchangeRate,
                $documentType,
                $document,
                $authorization->cae,
            ),
        );
    }

    /**
     * A credit note that mirrors the voucher: the same receiver, currency, exchange rate, amounts by
     * VAT rate and other taxes. Throws InvalidArgumentException when it cannot reproduce them exactly.
     */
    public static function fullCreditNote(
        IssueResult $original,
        DateTimeImmutable $date,
        int $salesPoint,
        VatCondition $issuer,
    ): Invoice {
        $fail = static fn (string $reason): InvalidArgumentException => new InvalidArgumentException(
            "Cannot mirror voucher {$original->salesPoint}-{$original->number} in a full credit note: {$reason} "
            . 'Issue the note with explicit items instead.',
        );
        $unsupported = array_keys(array_filter([
            'Opcionales' => $original->optionalFields !== [],
            'Compradores' => $original->buyers !== [],
            'Actividades' => $original->activities !== [],
        ]));
        if ($unsupported !== []) {
            throw $fail('it carries ' . implode(', ', $unsupported) . '.');
        }
        $vatCondition = $original->receiverVatCondition === null
            ? null
            : VatCondition::tryFrom($original->receiverVatCondition);
        if ($vatCondition === null) {
            throw $fail('its receiver has no VAT condition that afiphp knows.');
        }
        try {
            $receiver = Receiver::fromArcaDocument($original->documentType, $original->document, $vatCondition);
        } catch (InvalidArgumentException) {
            throw $fail("its receiver (document type {$original->documentType}) is not supported.");
        }
        try {
            $currency = match ($original->currency) {
                'PES' => Currency::pesos(),
                'DOL' => Currency::dollars(
                    $original->exchangeRate,
                    $original->paidInSameCurrency ?? throw new InvalidArgumentException(
                        'it does not say whether it is paid in dollars.',
                    ),
                ),
                default => throw new InvalidArgumentException("its currency {$original->currency} is not supported."),
            };
        } catch (InvalidArgumentException $exception) {
            throw $fail($exception->getMessage());
        }
        $totals = $original->totals;

        $items = [];
        if ($original->class === InvoiceClass::C) {
            if ($totals->vat !== 0 || $totals->exempt !== 0 || $totals->untaxed !== 0 || $totals->vatByRate !== []) {
                throw $fail('a class C voucher must not discriminate VAT, exempt or untaxed amounts.');
            }
            if ($totals->net > 0) {
                $items[] = Item::amount($totals->net);
            }
        } else {
            foreach ($totals->vatByRate as $row) {
                $items[] = self::mirroredItem($row) ?? throw $fail(
                    "its VAT at rate {$row->rate} is not its base times the rate, rounded once.",
                );
            }
            if ($totals->exempt > 0) {
                $items[] = Item::netAmount($totals->exempt, VatRate::EXEMPT);
            }
            if ($totals->untaxed > 0) {
                $items[] = Item::netAmount($totals->untaxed, VatRate::UNTAXED);
            }
        }
        if ($items === []) {
            throw $fail('it has no amounts besides other taxes.');
        }

        $otherTaxes = [];
        foreach ($original->otherTaxes as $row) {
            try {
                $tax = new OtherTax(
                    OtherTaxType::tryFrom($row->type) ?? throw new InvalidArgumentException(
                        "unknown tax type {$row->type}.",
                    ),
                    $row->description,
                    $row->base,
                    $row->percentage,
                );
            } catch (InvalidArgumentException $exception) {
                throw $fail("its tax \"{$row->description}\" is not supported: {$exception->getMessage()}");
            }
            if ($tax->amount !== $row->amount) {
                throw $fail("its tax \"{$row->description}\" is not its base times its percentage.");
            }
            $otherTaxes[] = $tax;
        }

        $service = null;
        if ($original->service !== null) {
            $due = $original->service->paymentDue;
            $service = new ServicePeriod(
                $original->service->from,
                $original->service->to,
                // ARCA rejects a payment due date before the note's date.
                $due->format('Y-m-d') < $date->format('Y-m-d') ? $date : $due,
                $original->service->includesProducts,
            );
        }

        $note = new Invoice(
            $salesPoint,
            $receiver,
            $items,
            $date,
            service: $service,
            currency: $currency,
            kind: InvoiceKind::CREDIT_NOTE,
            original: $original->invoiceReference(),
            otherTaxes: $otherTaxes,
        );
        $mirrored = InvoiceCalculator::calculate($note, $issuer);
        if ($mirrored != $totals) {
            throw $fail('its amounts cannot be reproduced exactly.');
        }

        return $note;
    }

    /** The single item whose calculation gives exactly this base and VAT, or null when none does. */
    private static function mirroredItem(VatSubtotal $row): ?Item
    {
        $rate = VatRate::tryFrom($row->rate);
        if ($rate === null || $rate === VatRate::EXEMPT || $rate === VatRate::UNTAXED) {
            return null;
        }
        $points = InvoiceCalculator::basisPoints($rate);
        if (Amounts::ratio($row->base, $points, 10000) === $row->amount) {
            return Item::netAmount($row->base, $rate);
        }
        $gross = $row->base + $row->amount;
        if (Amounts::ratio($gross, 10000, 10000 + $points) === $row->base) {
            return Item::amount($gross, $rate);
        }

        return null;
    }

    private static function date(mixed $value, string $field, object $found): DateTimeImmutable
    {
        if (!is_string($value) && !is_int($value) || !preg_match('/^[0-9]{8}$/D', (string) $value)) {
            throw self::invalid("ARCA's voucher has an invalid {$field}.", $found);
        }
        $text = (string) $value;
        try {
            return InvoiceMapper::parseDate(
                substr($text, 0, 4) . '-' . substr($text, 4, 2) . '-' . substr($text, 6, 2),
            );
        } catch (InvalidArgumentException $exception) {
            throw self::invalid("ARCA's voucher has an invalid {$field}.", $found, $exception);
        }
    }

    private static function invalid(
        string $message,
        object $found,
        ?Throwable $previous = null,
    ): InvalidResponseException {
        return new InvalidResponseException($message, $found, self::OPERATION, $previous);
    }
}
