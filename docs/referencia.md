# Referencia de la API

[Inicio](../README.md) · [Facturación](facturacion.md) · [Errores y reintentos](conciliacion.md)

Todos los objetos son inmutables. Los importes son `int` en centavos y las
fechas, `DateTimeImmutable`. Salvo que se indique otro, los tipos están en
`Afiphp\Billing`.

## Arca

`new Afiphp\Arca(Configuration $configuration)`

| Método | Devuelve | Hace |
|---|---|---|
| `preview(Invoice $invoice)` | `Preview` | **Obsoleto desde 6.2; se quita en 7.0.** Usar [`Preview::of()`](#preview) con la condición de IVA del emisor. |
| `issue(Invoice $invoice)` | `IssueResult` | Emite un comprobante nuevo. |
| `retryIssue(Invoice $invoice, int $unconfirmedNumber)` | `IssueResult` | Retoma un intento sin confirmar. Ver [errores y reintentos](conciliacion.md). |
| `fullCreditNote(InvoiceReference $original, DateTimeImmutable $date, ?int $salesPoint = null)` | `Invoice` | Arma la [nota de crédito total](facturacion.md#nota-de-crédito-total) consultando el original. No emite. |
| `voucher(InvoiceClass $class, int $salesPoint, int $number, InvoiceKind $kind = INVOICE)` | `?IssueResult` | [Consulta](facturacion.md#consultar-comprobantes) un comprobante autorizado. `null` si no existe. |
| `lastNumber(int $salesPoint, InvoiceClass $class, InvoiceKind $kind = INVOICE)` | `int` | Último número autorizado de la serie; `0` si no hay. |
| `check(?int $salesPoint = null)` | `void` | Prueba si se puede facturar ahora. Lanza `ArcaUnavailable` o `ConfigurationError`. |
| `salesPoints()` | `list<Afiphp\SalesPoint>` | Puntos de venta que ARCA lista para web services. |
| `status()` | `Afiphp\ServiceStatus` | Estado de WSFE (`FEDummy`). No usa el certificado. |
| `dollarRate(?DateTimeImmutable $date = null)` | `string` | Cotización publicada por ARCA. |
| `taxpayer(string $cuit)` | `?Taxpayer` | Consulta el Padrón A5. |
| `cuitsByDni(string $dni)` | `list<string>` | Consulta el Padrón A13. |

`status()` responde si ARCA funciona; `check()`, si este emisor puede facturar:
un servicio disponible todavía puede rechazar el certificado o la CUIT. Ver
[verificar la instalación](configuracion.md#verificar-la-instalación).

`CERTIFICATE_WARNING_DAYS` (30) es desde cuándo `check()` advierte que vence
el certificado.

## Configuración

### Configuration (`Afiphp`)

| Parámetro | Tipo | Predeterminado |
|---|---|---|
| `cuit` | `string` | Obligatorio. 11 dígitos, verificador válido. |
| `vatCondition` | `VatCondition` | Obligatorio. No admite `CONSUMIDOR_FINAL`. |
| `credentials` | `Credentials` | Obligatorio. |
| `storage` | `Afiphp\Storage\Storage` | Obligatorio. |
| `environment` | `Environment` | `HOMOLOGATION` |
| `timeout` | `int` | `60` segundos de espera de cada respuesta de ARCA. |
| `logger` | `Psr\Log\LoggerInterface` | `new NullLogger()`. Ver [logs](configuracion.md#logs). |

### Credentials (`Afiphp`)

| Parámetro | Tipo | Predeterminado |
|---|---|---|
| `certificate` | `string` | Obligatorio. Contenido PEM. |
| `privateKey` | `string` | Obligatorio. Contenido PEM. |
| `passphrase` | `string` | `''` |

Expone `fingerprint` (SHA-256 del certificado DER), `validFrom` y `expiresAt`
(`DateTimeImmutable`), e `isValidAt(?DateTimeImmutable $at = null): bool`.

### FileStorage (`Afiphp\Storage`)

| Parámetro | Tipo | Predeterminado |
|---|---|---|
| `directory` | `string` | Obligatorio. |

## Comprobante

### Invoice

| Parámetro | Tipo | Predeterminado |
|---|---|---|
| `salesPoint` | `int` | Obligatorio. De 1 a 99999. |
| `receiver` | `Receiver` | Obligatorio. |
| `items` | `list<Item>` | Obligatorio. No vacía. |
| `date` | `DateTimeImmutable` | Obligatorio. |
| `service` | `?ServicePeriod` | `null` (productos). |
| `currency` | `?Currency` | `null` (pesos). |
| `kind` | `InvoiceKind` | `INVOICE` |
| `original` | `?InvoiceReference` | `null` |
| `otherTaxes` | `list<OtherTax>` | `[]` |
| `period` | `?AssociatedPeriod` | `null` |

Una factura no admite `original` ni `period`; una nota requiere uno de los dos.

### Receiver

| Fábrica | Documento |
|---|---|
| `Receiver::business(string $cuit, VatCondition $vatCondition)` | CUIT |
| `Receiver::finalConsumerWithDni(string $dni)` | DNI |
| `Receiver::finalConsumerWithCuil(string $cuil)` | CUIL |
| `Receiver::finalConsumerWithCuit(string $cuit)` | CUIT |
| `Receiver::fromArcaDocument(int $documentType, string $number, VatCondition $vatCondition)` | Código ARCA: 80 (CUIT), 86 (CUIL) o 96 (DNI). Si no es consumidor final, exige CUIT. |

Expone `document`, `documentType` (`DocumentType`) y `vatCondition`.

### Item

| Fábrica | Uso |
|---|---|
| `Item::amount(int $amount)` | Monotributista o exento. |
| `Item::amount(int $amount, VatRate $vat)` | Responsable inscripto, IVA incluido. |
| `Item::netAmount(int $amount, VatRate $vat)` | Responsable inscripto, sin IVA. |

Expone `amount`, `vat` (`?VatRate`) e `includesVat`.

### Otros componentes

| Constructor | Parámetros |
|---|---|
| `new ServicePeriod(from, to, paymentDue, includesProducts: false)` | Fechas y `bool`. |
| `new AssociatedPeriod(from, to)` | Fechas. Solo notas sin `original`. |
| `new InvoiceReference(class, salesPoint, number, date, kind: InvoiceKind::INVOICE)` | Preferí `$result->invoiceReference()`. |
| `Currency::pesos()` | — |
| `Currency::dollars(string $exchangeRate, bool $paidInDollars)` | Cotización decimal, hasta 4 enteros y 6 decimales. |
| `new OtherTax(type, description, base, percentage)` | `OtherTaxType`, `string` (≤ 80 bytes), `int`, `string` (0 a 999.99). Expone `amount`. |

## Resultados

### IssueResult

Un comprobante autorizado: el que devuelve `issue()` o el que consulta
`voucher()`. Trae todo lo que responde ARCA. Las fechas, los montos (centavos)
y los sí/no vienen como valores nativos. Los códigos de ARCA vienen como el
`int` que mandó ARCA, aunque afiphp no lo conozca: convertilo con `tryFrom()`
del enum si lo necesitás (`VatCondition::tryFrom($result->receiverVatCondition)`).
En `issue()`, lo que ARCA no devuelve sale de la factura enviada, que es la que
ARCA autorizó.

| Campo | Tipo | Contenido |
|---|---|---|
| `class` | `InvoiceClass` | A, B o C. |
| `kind` | `InvoiceKind` | |
| `voucherType` | `int` | Código de ARCA (`CbteTipo`): 1, 6, 11, … |
| `salesPoint` | `int` | |
| `number` | `int` | |
| `date` | `DateTimeImmutable` | La de la autorización. Con `retryIssue()`, puede ser anterior a la de la factura. |
| `concept` | `int` | 1 productos, 2 servicios, 3 productos y servicios. |
| `documentType` | `int` | Código del documento del receptor (`DocTipo`): 80, 86, 96, 99, … |
| `document` | `string` | Número de documento del receptor. |
| `receiverVatCondition` | `?int` | Código de la condición frente al IVA del receptor. `null` si ARCA no la tiene, como en comprobantes anteriores a la RG 5616. |
| `currency` | `string` | Código de ARCA (`MonId`): `PES`, `DOL`, … |
| `exchangeRate` | `string` | Cotización decimal, como `'1'` o `'1050.5'`. |
| `paidInSameCurrency` | `?bool` | `CanMisMonExt`; `null` si el comprobante no lo dice. |
| `totals` | `Preview` | |
| `otherTaxes` | `list<TaxDetail>` | `type` (código), `description`, `base`, `percentage` (`string`) y `amount`. |
| `service` | `?ServicePeriod` | Período del servicio y vencimiento del pago. |
| `associatedVouchers` | `list<AssociatedVoucher>` | `type` (código), `salesPoint`, `number`, `cuit` y `date` (estos dos, `null` si ARCA no los tiene). |
| `associatedPeriod` | `?AssociatedPeriod` | |
| `optionalFields` | `list<OptionalField>` | `id` y `value`, sin interpretar. afiphp no los emite. |
| `buyers` | `list<Buyer>` | `documentType`, `document` y `percentage` (`float`). afiphp no los emite. |
| `activities` | `list<int>` | Códigos de actividad. afiphp no los emite. |
| `authorization` | `Authorization` | CAE y vencimiento. |
| `observations` | `list<ArcaMessage>` | `code` y `message`. Revisarlas aunque se haya autorizado. |
| `events` | `list<ArcaMessage>` | Avisos de ARCA sobre el servicio que vinieron con la respuesta. |
| `processedAt` | `?DateTimeImmutable` | Cuándo lo procesó ARCA (`FchProceso`). |
| `reprocessed` | `bool` | ARCA reconoció un pedido repetido y devolvió la autorización original. |
| `qr` | `string` | URL del QR (RG 4892). |

`invoiceReference()` devuelve la referencia para asociar una nota.

Para guardarlo, `json_encode($result)`: las fechas van como `AAAA-MM-DD`,
`processedAt` como `AAAA-MM-DD HH:MM:SS` en hora de Argentina y `kind` como el
nombre del caso (`INVOICE`, `CREDIT_NOTE`, `DEBIT_NOTE`). Es un registro de lo
que autorizó ARCA, no un `IssueResult`: para volver a tener uno, consultalo con
`voucher()`.
`ArcaMessage` se convierte a texto como `(10217) mensaje`.

### QrCode

Para imprimir más tarde un comprobante ya autorizado, sin el `IssueResult`:

```php
use Afiphp\Billing\QrCode;

$url = QrCode::url(
    issuerCuit: '20111111112',
    voucher: new InvoiceReference(InvoiceClass::B, 2, 50, $fecha),
    total: 18150, // Centavos.
    cae: '71372966559657',
    currency: null, // Pesos.
    documentType: 96, // Opcionales, juntos: omitilos si los datos del cliente pudieron cambiar.
    document: '12345678',
);
```

### Authorization

| Campo | Tipo |
|---|---|
| `cae` | `string` (14 dígitos; no convertir a número) |
| `expiresOn` | `DateTimeImmutable` |

### Preview

`Preview::of(Invoice $invoice, VatCondition $issuer)` calcula y valida la clase
y los importes que tendría el comprobante para un emisor con esa condición de
IVA. No usa la configuración ni el certificado, y no contacta ARCA.

| Campo | Tipo | Contenido |
|---|---|---|
| `class` | `InvoiceClass` | |
| `net` | `int` | Neto gravado (en C, el importe de los ítems). |
| `vat` | `int` | IVA. |
| `exempt` | `int` | Exento. |
| `untaxed` | `int` | No gravado. |
| `otherTaxes` | `int` | Otros tributos. |
| `total` | `int` | Suma de todo lo anterior. |
| `vatByRate` | `list<VatSubtotal>` | `rate` (código de ARCA), `base` y `amount` por alícuota, ordenados por código. Vacío en C. |

### SalesPoint (`Afiphp`)

Campos `number`, `emissionType` (`string`, como lo informa ARCA), `blocked`
(`bool`) y `deregisteredOn` (`?DateTimeImmutable`). `isActive()` es `true` si
no está bloqueado ni dado de baja.

### ServiceStatus (`Afiphp`)

Campos `appServer`, `dbServer` y `authServer` (`string`, tal como los informa
ARCA). `isAvailable()` es `true` cuando los tres dicen `OK`.

### Taxpayer

Campos: `cuit`, `name`, `personType`, `vatCondition` (`?VatCondition`),
`address`, `city`, `postalCode`, `province` (todos `?string` salvo `cuit`) y
`errors` (`list<string>`). `receiver()` crea el `Receiver` o lanza
`LogicException` si `vatCondition` es `null`.

## Línea de comandos

`vendor/bin/afiphp init` y `vendor/bin/afiphp check`. Ver
[configuración](configuracion.md#con-el-comando-afiphp).

## Enums

| Enum | Casos |
|---|---|
| `Afiphp\Environment` | `HOMOLOGATION`, `PRODUCTION` |
| `VatCondition` | `RESPONSABLE_INSCRIPTO`, `MONOTRIBUTISTA`, `MONOTRIBUTISTA_SOCIAL`, `MONOTRIBUTO_TRABAJADOR_INDEPENDIENTE_PROMOVIDO`, `EXENTO`, `NO_ALCANZADO`, `CONSUMIDOR_FINAL` (solo receptor) |
| `VatRate` | `ZERO`, `REDUCED_2_5`, `REDUCED_5`, `REDUCED_10_5`, `STANDARD_21`, `INCREASED_27`, `EXEMPT`, `UNTAXED` |
| `InvoiceKind` | `INVOICE`, `CREDIT_NOTE`, `DEBIT_NOTE` |
| `InvoiceClass` | `A`, `B`, `C` |
| `DocumentType` | `CUIT`, `CUIL`, `DNI` |
| `OtherTaxType` | `NATIONAL`, `PROVINCIAL`, `MUNICIPAL`, `INTERNAL`, `GROSS_INCOME`, `VAT_PERCEPTION`, `GROSS_INCOME_PERCEPTION`, `MUNICIPAL_PERCEPTION`, `OTHER_PERCEPTION`, `OTHER` |

`VatCondition`, `VatRate`, `DocumentType` y `OtherTaxType` tienen como valor el
código de ARCA: `VatCondition::RESPONSABLE_INSCRIPTO->value` es `1` y
`VatCondition::tryFrom(1)` es `RESPONSABLE_INSCRIPTO`. `tryFrom()` devuelve
`null` para un código que afiphp no conoce. WSFE no tiene código para
`VatRate::EXEMPT` ni `VatRate::UNTAXED`: usan los de la tabla de IVA de WSMTXCA
(2 y 1), y WSFE nunca los recibe como alícuota.

## Excepciones

Las propias están en `Afiphp\Exceptions`.

| Excepción | Indica |
|---|---|
| `InvoiceRejected` | ARCA rechazó la factura. `observations` (`list<ArcaMessage>`), `number`. |
| `UnconfirmedIssue` | Se perdió la respuesta y no se pudo confirmar. `number`; la falla original en `getPrevious()`. |
| `ArcaUnavailable` | ARCA no respondió o falló internamente. `sent` es `false` si el pedido no salió. |
| `ConfigurationError` | Certificado, habilitación del servicio, reloj, TLS o un ticket tomado por otro almacenamiento. |
| `WsException` | Otro error informado por ARCA. `getErrors()`, `getResponse()`. |
| `SoapException` | Otra falla SOAP, como un pedido mal formado. `getFaultCode()`. |
| `InvalidResponseException` | Respuesta inválida. `getResponse()`, `getOperation()`. |
| `InvalidArgumentException` | Datos inválidos o PEM incorrecto. Se lanza antes de contactar ARCA. |
| `NeedsReconciliation` | `retryIssue()`: el número está más adelante que la secuencia de ARCA, o ARCA lo informa como usado pero no lo encuentra. `number`. No se envió nada; se concilia a mano. |
| `UnexpectedValueException` | `voucher()` encontró un comprobante autorizado con CAEA. |
| `LockTimeout` | Otro worker retuvo el bloqueo de emisión o de login más que el tiempo de espera. No se envió nada. |

Ver [qué hacer con cada una](conciliacion.md#qué-puede-pasar-al-emitir).
