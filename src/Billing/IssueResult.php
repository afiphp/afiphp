<?php

declare(strict_types=1);

namespace Afiphp\Billing;

use DateTimeImmutable;

/**
 * A voucher ARCA authorized: just issued, or looked up with Arca::voucher(). Everything ARCA answers is
 * here. Dates, amounts (integer cents) and yes/no flags are native values; ARCA's codes are the ints ARCA
 * sent, so a code afiphp does not know is never lost: convert it with the enum's tryFrom() when you need
 * one. On issue(), the fields ARCA does not echo come from the invoice sent, which ARCA authorized as is.
 */
final readonly class IssueResult
{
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
}
