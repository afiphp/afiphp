<?php

declare(strict_types=1);

namespace Afiphp\Billing;

use DateTimeImmutable;
use DateTimeZone;
use JsonSerializable;

/**
 * A voucher ARCA authorized: just issued, or looked up with Arca::voucher(). Everything ARCA answers is
 * here. Dates, amounts (integer cents) and yes/no flags are native values; ARCA's codes are the ints ARCA
 * sent, so a code afiphp does not know is never lost: convert it with the enum's tryFrom() when you need
 * one. On issue(), the fields ARCA does not echo come from the invoice sent, which ARCA authorized as is.
 *
 * json_encode() it to keep it: calendar dates are YYYY-MM-DD, processedAt is ARCA's local time as
 * YYYY-MM-DD HH:MM:SS, and kind is the case name.
 */
final readonly class IssueResult implements JsonSerializable
{
    private const string TIMEZONE = 'America/Argentina/Buenos_Aires';

    /**
     * @param int $voucherType ARCA's voucher type code (CbteTipo), such as 6 for a class B invoice.
     * @param int $concept 1 products, 2 services, 3 products and services.
     * @param int $documentType The receiver's document type code: DocumentType::tryFrom() when afiphp knows it.
     * @param int|null $receiverVatCondition The receiver's VAT condition code: VatCondition::tryFrom() when
     *     afiphp knows it. Null when ARCA does not have it, as in vouchers issued before RG 5616.
     * @param string $currency ARCA's currency code (MonId), such as PES or DOL.
     * @param string $exchangeRate A decimal string, such as "1" or "1050.5".
     * @param bool|null $paidInSameCurrency CanMisMonExt; null when the voucher does not say.
     * @param list<TaxDetail> $otherTaxes
     * @param list<AssociatedVoucher> $associatedVouchers
     * @param list<OptionalField> $optionalFields
     * @param list<Buyer> $buyers
     * @param list<int> $activities ARCA's activity codes.
     * @param list<ArcaMessage> $observations ARCA's remarks on the voucher; review them anyway.
     * @param list<ArcaMessage> $events ARCA's notices that came with the answer, about the service.
     * @param DateTimeImmutable|null $processedAt When ARCA processed it (FchProceso), when it says.
     * @param bool $reprocessed ARCA recognized a repeated request and answered the original authorization.
     * @param string $qr RG 4892 QR URL for the printed voucher.
     * @internal Constructed by Arca.
     */
    public function __construct(
        public InvoiceClass $class,
        public InvoiceKind $kind,
        public int $voucherType,
        public int $salesPoint,
        public int $number,
        public DateTimeImmutable $date,
        public int $concept,
        public int $documentType,
        public string $document,
        public ?int $receiverVatCondition,
        public string $currency,
        public string $exchangeRate,
        public ?bool $paidInSameCurrency,
        public Preview $totals,
        public array $otherTaxes,
        public ?ServicePeriod $service,
        public array $associatedVouchers,
        public ?AssociatedPeriod $associatedPeriod,
        public array $optionalFields,
        public array $buyers,
        public array $activities,
        public Authorization $authorization,
        public array $observations,
        public array $events,
        public ?DateTimeImmutable $processedAt,
        public bool $reprocessed,
        public string $qr,
    ) {}

    public function invoiceReference(): InvoiceReference
    {
        return new InvoiceReference($this->class, $this->salesPoint, $this->number, $this->date, $this->kind);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $date = static fn (?DateTimeImmutable $date): ?string => $date?->format('Y-m-d');
        $messages = static fn (array $messages): array => array_map(static fn (ArcaMessage $message): array => [
            'code' => $message->code,
            'message' => $message->message,
        ], $messages);

        return [
            'class' => $this->class->value,
            'kind' => $this->kind->name,
            'voucherType' => $this->voucherType,
            'salesPoint' => $this->salesPoint,
            'number' => $this->number,
            'date' => $date($this->date),
            'concept' => $this->concept,
            'documentType' => $this->documentType,
            'document' => $this->document,
            'receiverVatCondition' => $this->receiverVatCondition,
            'currency' => $this->currency,
            'exchangeRate' => $this->exchangeRate,
            'paidInSameCurrency' => $this->paidInSameCurrency,
            'totals' => [
                'class' => $this->totals->class->value,
                'net' => $this->totals->net,
                'vat' => $this->totals->vat,
                'exempt' => $this->totals->exempt,
                'untaxed' => $this->totals->untaxed,
                'total' => $this->totals->total,
                'vatByRate' => array_map(static fn (VatSubtotal $subtotal): array => [
                    'rate' => $subtotal->rate,
                    'base' => $subtotal->base,
                    'amount' => $subtotal->amount,
                ], $this->totals->vatByRate),
                'otherTaxes' => $this->totals->otherTaxes,
            ],
            'otherTaxes' => array_map(static fn (TaxDetail $tax): array => [
                'type' => $tax->type,
                'description' => $tax->description,
                'base' => $tax->base,
                'percentage' => $tax->percentage,
                'amount' => $tax->amount,
            ], $this->otherTaxes),
            'service' => $this->service === null
                ? null
                : [
                    'from' => $date($this->service->from),
                    'to' => $date($this->service->to),
                    'paymentDue' => $date($this->service->paymentDue),
                    'includesProducts' => $this->service->includesProducts,
                ],
            'associatedVouchers' => array_map(static fn (AssociatedVoucher $voucher): array => [
                'type' => $voucher->type,
                'salesPoint' => $voucher->salesPoint,
                'number' => $voucher->number,
                'cuit' => $voucher->cuit,
                'date' => $date($voucher->date),
            ], $this->associatedVouchers),
            'associatedPeriod' => $this->associatedPeriod === null
                ? null
                : [
                    'from' => $date($this->associatedPeriod->from),
                    'to' => $date($this->associatedPeriod->to),
                ],
            'optionalFields' => array_map(static fn (OptionalField $field): array => [
                'id' => $field->id,
                'value' => $field->value,
            ], $this->optionalFields),
            'buyers' => array_map(static fn (Buyer $buyer): array => [
                'documentType' => $buyer->documentType,
                'document' => $buyer->document,
                'percentage' => $buyer->percentage,
            ], $this->buyers),
            'activities' => $this->activities,
            'authorization' => [
                'cae' => $this->authorization->cae,
                'expiresOn' => $date($this->authorization->expiresOn),
            ],
            'observations' => $messages($this->observations),
            'events' => $messages($this->events),
            'processedAt' => $this->processedAt?->setTimezone(new DateTimeZone(self::TIMEZONE))->format('Y-m-d H:i:s'),
            'reprocessed' => $this->reprocessed,
            'qr' => $this->qr,
        ];
    }
}
