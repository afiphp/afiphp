<?php

declare(strict_types=1);

namespace Afiphp\Billing;

use Afiphp\Internal\Billing\Amounts;
use Afiphp\Internal\Billing\InvoiceMapper;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * RG 4892 QR URL of an authorized voucher. An issued result already carries it in $result->qr;
 * this builds it again from the data the application kept. Numbers are written from exact
 * decimal strings, never through floats.
 */
final class QrCode
{
    public const URL = 'https://www.arca.gob.ar/fe/qr/';

    /**
     * @param int $total Integer cents.
     * @param int|null $documentType The receiver's document type code (DocTipo); optional in RG 4892, with
     *     $document: omit both when the receiver data may have changed.
     */
    public static function url(
        string $issuerCuit,
        InvoiceReference $voucher,
        int $total,
        string $cae,
        ?Currency $currency = null,
        ?int $documentType = null,
        ?string $document = null,
    ): string {
        $currency ??= Currency::pesos();

        return self::encode(
            $issuerCuit,
            $voucher->date,
            $voucher->salesPoint,
            InvoiceMapper::type($voucher->class, $voucher->kind),
            $voucher->number,
            $total,
            InvoiceMapper::currency($currency),
            $currency->exchangeRate,
            $documentType,
            $document,
            $cae,
        );
    }

    /**
     * The URL from ARCA's own codes and values.
     * @internal Used by Arca to build IssueResult::$qr.
     */
    public static function encode(
        string $issuerCuit,
        DateTimeImmutable $date,
        int $salesPoint,
        int $voucherType,
        int $number,
        int $total,
        string $currency,
        string $exchangeRate,
        ?int $documentType,
        ?string $document,
        string $cae,
    ): string {
        Receiver::validateCuit($issuerCuit);
        if (!preg_match('/^[0-9]{14}$/D', $cae) || $cae === '00000000000000') {
            throw new InvalidArgumentException('Invalid authorization code.');
        }
        if (($documentType === null) !== ($document === null)) {
            throw new InvalidArgumentException('Give both the document type and the document, or neither.');
        }
        if ($document !== null && !preg_match('/^[0-9]{1,20}$/D', $document)) {
            throw new InvalidArgumentException('The document must be digits only.');
        }
        if (!preg_match('/^[0-9]{1,13}(\.[0-9]{1,6})?$/D', $exchangeRate)) {
            throw new InvalidArgumentException('The exchange rate must be a decimal string.');
        }
        $fields = [
            'ver' => '1',
            'fecha' => json_encode($date->format('Y-m-d'), JSON_THROW_ON_ERROR),
            'cuit' => self::integer($issuerCuit),
            'ptoVta' => self::integer($salesPoint),
            'tipoCmp' => self::integer($voucherType),
            'nroCmp' => self::integer($number),
            'importe' => Amounts::decimal($total),
            'moneda' => json_encode($currency, JSON_THROW_ON_ERROR),
            'ctz' => $exchangeRate,
        ];
        if ($documentType !== null && $document !== null) {
            $fields['tipoDocRec'] = self::integer($documentType);
            $fields['nroDocRec'] = self::integer($document);
        }
        $fields['tipoCodAut'] = '"E"';
        $fields['codAut'] = self::integer($cae);
        $json =
            '{'
            . implode(',', array_map(
                static fn (string $name, string $value): string => "\"{$name}\":{$value}",
                array_keys($fields),
                $fields,
            ))
            . '}';

        return self::URL . '?p=' . base64_encode($json);
    }

    /** A JSON integer token without leading zeros. */
    private static function integer(int|string $value): string
    {
        return ltrim((string) $value, '0') ?: '0';
    }
}
