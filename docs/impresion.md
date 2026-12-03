# Comprobante impreso

[Inicio](../README.md) · [Facturación](facturacion.md)

ARCA no genera el PDF de un comprobante emitido por web service: lo arma tu
sistema, y las normas fijan qué datos lleva. afiphp no lo dibuja ni lo arma.
Lo que ARCA autorizó está en `IssueResult` (número, fecha, totales, CAE, su
vencimiento y el QR); lo demás lo pone tu sistema.
Para imprimirlo más tarde, consultalo con `voucher()`; guardalo con
`json_encode()` si querés el registro de lo que autorizó ([referencia](referencia.md#issueresult)).

Esta guía resume qué lleva un comprobante clase A, B o C (RG 1415, Anexo II;
RG 4291; RG 4892; Ley 27.743; Ley 27.618). Las normas cambian: que un contador
revise el resultado con tus casos reales.

## Datos

| Dato | De dónde sale |
|---|---|
| Letra y `Código Nº` (`001`, `006`, `011`, …) | `$result->class` y `$result->voucherType`. |
| `FACTURA`, `NOTA DE DÉBITO` o `NOTA DE CRÉDITO` | `$result->kind`. |
| Número `00002-00000050` | `$result->salesPoint` y `$result->number`. |
| Fecha | `$result->date`. |
| Emisor: razón social, nombre de fantasía (si tiene), domicilio comercial, CUIT, condición frente al IVA, ingresos brutos (o la condición de no contribuyente) e `INICIO DE ACTIVIDADES` | Tu sistema. |
| Receptor: nombre, domicilio, documento y condición frente al IVA | Nombre y domicilio, tu sistema; obligatorios salvo para consumidor final. Documento y condición, `$result->documentType`, `$result->document` y `$result->receiverVatCondition`. |
| Condiciones de venta (contado, cuenta corriente, …) y remitos, si los hay | Tu sistema. |
| Período de servicio y vencimiento del pago, si es de servicios | `$result->service`. |
| Líneas: descripción, cantidad, precio unitario, bonificación e importe | Tu sistema; los importes, del `Invoice`. |
| Subtotal, exento, no gravado, IVA por alícuota, otros tributos y total | `$result->totals` y `$result->otherTaxes`. |
| `C.A.E. N°` y `Fecha Vto.:` | `$result->authorization`. |
| QR | `$result->qr`. |

Textos de la condición frente al IVA: `IVA RESPONSABLE INSCRIPTO`,
`IVA EXENTO`, `NO RESPONSABLE IVA`, `RESPONSABLE MONOTRIBUTO`,
`MONOTRIBUTISTA SOCIAL`, `MONOTRIBUTO TRABAJADOR INDEPENDIENTE PROMOVIDO` y, en
el receptor, `A CONSUMIDOR FINAL`.

## Importes de las líneas

- Clase A: sin IVA, con la alícuota de cada línea, y el IVA por alícuota debajo.
- Clase B: con IVA.
- Clase C: como se emitieron.

Si pasás un importe de una base a la otra, redondeá de modo que las líneas de
cada alícuota sumen exactamente lo que autorizó ARCA (`$result->totals->vatByRate`):
un centavo de diferencia es un comprobante que no cierra.

## Leyendas que dependen del caso

- **Clase B a consumidor final, exento o no alcanzado** (Ley 27.743): el bloque
  `Régimen de Transparencia Fiscal al Consumidor (Ley 27.743)` con
  `IVA Contenido` (el IVA del comprobante) y
  `Otros Impuestos Nacionales Indirectos` (tributos nacionales e internos).
- **Clase A a un monotributista** (RG 1415, art. 15, inc. a), según RG 5003):
  `El crédito fiscal discriminado en el presente comprobante, sólo podrá ser
  computado a efectos del Régimen de Sostenimiento e Inclusión Fiscal para
  Pequeños Contribuyentes de la Ley Nº 27.618`.
- **Clase A con pago en CBU informada** (RG 5762): `PAGO EN CBU INFORMADA`,
  junto a la letra.
- **Clase A con observaciones de ARCA**: `Observaciones de ARCA:` y sus códigos
  (`$result->observations`).

## Dónde va cada dato

La RG 1415 (Anexo II, apartado B) ubica los datos:

- Arriba a la izquierda: nombre de fantasía, razón social, domicilio y
  condición frente al IVA.
- Arriba en el centro, destacada: la letra y, debajo, `Código Nº` con el
  código. Las leyendas de la letra, junto a ella.
- Arriba a la derecha: número, fecha, CUIT, ingresos brutos e inicio de
  actividades. Estos datos y los de la izquierda van en un recuadro de al menos
  7 × 3 cm.
- Después: el receptor, las condiciones de venta y las líneas, con el IVA por
  alícuota a continuación en la clase A.
- Abajo a la izquierda: el bloque de transparencia fiscal.
- Abajo a la derecha: el CAE y `Fecha Vto.:` con su vencimiento, en letra de
  12 puntos o más.
- El QR, en el frente, sin tapar ningún dato obligatorio. No uses el logo de
  ARCA.

## Reimprimir

Guardá con cada venta lo que ARCA no conoce (descripciones, cantidades,
condiciones de venta, datos del receptor). Lo autorizado lo devuelve
`$arca->voucher()` con la misma forma que `issue()`.
