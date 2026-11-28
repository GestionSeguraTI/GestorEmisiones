<?php

namespace App\Services;

use App\Services\DTO\ParsedXmlDto;
use Exception;
use SimpleXMLElement;

class XmlInvoiceParser
{
    public function parse(string $xmlContent): ParsedXmlDto
    {
        $xmlContent = $this->normalizeEncoding($xmlContent);

        // ✅ primero unwrap (si viene <autorizacion> con CDATA)
        $xmlContent = $this->unwrapSriAuthorizationServer($xmlContent);

        // ✅ luego quitar namespaces (sin romper tags)
        $xmlContent = $this->stripNamespaces($xmlContent);

        libxml_use_internal_errors(true);

        try {
            $xml = new SimpleXMLElement($xmlContent, LIBXML_NOCDATA);
        } catch (Exception $e) {
            throw new Exception('XML inválido: ' . $e->getMessage());
        }

        $docType = $this->detectDocType($xml);

        return match ($docType) {
            'FACTURA' => $this->parseFactura($xml),
            'RETENCION' => $this->parseRetencion($xml),
            default => $this->parseGeneric($xml),
        };
    }

    private function detectDocType(SimpleXMLElement $xml): string
    {
        $name = $xml->getName();
        if ($name === 'factura') return 'FACTURA';
        if ($name === 'comprobanteRetencion') return 'RETENCION';

        if (isset($xml->infoFactura)) return 'FACTURA';
        if (isset($xml->infoCompRetencion)) return 'RETENCION';

        return 'OTRO';
    }

    private function parseFactura(SimpleXMLElement $xml): ParsedXmlDto
    {
        $infoTrib = $xml->infoTributaria ?? null;
        $info = $xml->infoFactura ?? null;

        $accessKey = $infoTrib->claveAcceso ?? null;

        $items = [];
        if (isset($xml->detalles->detalle)) {
            foreach ($xml->detalles->detalle as $det) {
                $qty  = $this->toFloat($det->cantidad ?? 0);
                $unit = $this->toFloat($det->precioUnitario ?? 0);
                $desc = $this->toFloat($det->descuento ?? 0);
                $sub  = $this->toFloat($det->precioTotalSinImpuesto ?? 0);

                $tax = 0.0;
                if (isset($det->impuestos->impuesto)) {
                    foreach ($det->impuestos->impuesto as $imp) {
                        $tax += $this->toFloat($imp->valor ?? 0);
                    }
                }

                $items[] = [
                    'code' => (string) ($det->codigoPrincipal ?? ''),
                    'description' => (string) ($det->descripcion ?? ''),
                    'quantity' => $qty,
                    'unit_price' => $unit,
                    'discount' => $desc,
                    'subtotal' => $sub,
                    'tax' => $tax,
                    'total' => $sub + $tax,
                    'meta' => [],
                ];
            }
        }

        $subtotal = $this->toFloat($info->totalSinImpuestos ?? 0);

        $taxTotal = 0.0;
        if (isset($info->totalConImpuestos->totalImpuesto)) {
            foreach ($info->totalConImpuestos->totalImpuesto as $imp) {
                $taxTotal += $this->toFloat($imp->valor ?? 0);
            }
        }

        $total = $this->toFloat($info->importeTotal ?? 0);

        return new ParsedXmlDto(
            docType: 'FACTURA',
            accessKey: $accessKey ? (string) $accessKey : null,
            estab: $infoTrib->estab ? (string) $infoTrib->estab : null,
            ptoEmi: $infoTrib->ptoEmi ? (string) $infoTrib->ptoEmi : null,
            sequential: $infoTrib->secuencial ? (string) $infoTrib->secuencial : null,
            emissionDate: $info->fechaEmision ? (string) $info->fechaEmision : null,
            issuerRuc: $infoTrib->ruc ? (string) $infoTrib->ruc : null,
            issuerName: $infoTrib->razonSocial ? (string) $infoTrib->razonSocial : null,
            receiverRuc: $info->identificacionComprador ? (string) $info->identificacionComprador : null,
            receiverName: $info->razonSocialComprador ? (string) $info->razonSocialComprador : null,
            subtotal: $subtotal,
            taxTotal: $taxTotal,
            withholdingTotal: 0.0,
            total: $total,
            items: $items,
            raw: [
                'root' => 'factura',
                'issuer' => [
                    'ruc' => (string)($infoTrib->ruc ?? ''),
                    'name' => (string)($infoTrib->razonSocial ?? ''),
                ],
                'receiver' => [
                    'ruc' => (string)($info->identificacionComprador ?? ''),
                    'name' => (string)($info->razonSocialComprador ?? ''),
                ],
            ]
        );
    }

   
    private function parseRetencion(SimpleXMLElement $xml): ParsedXmlDto
    {
        $infoTrib = $xml->infoTributaria ?? null;
        $info = $xml->infoCompRetencion ?? null;

        $withholdingTotal = 0.0;

        $impuestos = [];
        $docsSustento = [];
        $supportDigits = [];

        // A) docsSustento (MUY IMPORTANTE: aquí suele venir el sustento real)
        if (isset($xml->docsSustento->docSustento)) {
            foreach ($xml->docsSustento->docSustento as $ds) {
                $numDocSustento = (string)($ds->numDocSustento ?? '');

                $estab = (string)($ds->estabDocSustento ?? '');
                $pto   = (string)($ds->ptoEmiDocSustento ?? '');
                $sec   = (string)($ds->secuencialDocSustento ?? '');

                // Intento fuerte: 15 dígitos estab+pto+sec(9)
                $digits15 = $this->buildInvoiceDigits15($estab, $pto, $sec);

                // Fallback: limpiar numDocSustento
                $digitsFromNum = preg_replace('/\D+/', '', $numDocSustento);

                if ($digits15) $supportDigits[] = $digits15;
                if ($digitsFromNum) $supportDigits[] = $digitsFromNum;

                $docsSustento[] = [
                    'codDocSustento' => (string)($ds->codDocSustento ?? ''),
                    'numDocSustento' => $numDocSustento,
                    'fechaEmisionDocSustento' => (string)($ds->fechaEmisionDocSustento ?? ''),
                    'estabDocSustento' => $estab,
                    'ptoEmiDocSustento' => $pto,
                    'secuencialDocSustento' => $sec,
                    'digits15' => $digits15,
                    'digitsFromNum' => $digitsFromNum,
                ];
            }
        }

        // B) impuestos (a veces trae sustento, a veces no)
        if (isset($xml->impuestos->impuesto)) {
            foreach ($xml->impuestos->impuesto as $imp) {
                $valorRetenido = $this->toFloat($imp->valorRetenido ?? 0);
                $withholdingTotal += $valorRetenido;

                $numDocSustento = (string)($imp->numDocSustento ?? '');

                $estab = (string)($imp->estabDocSustento ?? '');
                $pto   = (string)($imp->ptoEmiDocSustento ?? '');
                $sec   = (string)($imp->secuencialDocSustento ?? '');

                $digits15 = $this->buildInvoiceDigits15($estab, $pto, $sec);
                $digitsFromNum = preg_replace('/\D+/', '', $numDocSustento);

                if ($digits15) $supportDigits[] = $digits15;
                if ($digitsFromNum) $supportDigits[] = $digitsFromNum;

                $impuestos[] = [
                    'codDocSustento' => (string)($imp->codDocSustento ?? ''),
                    'numDocSustento' => $numDocSustento,
                    'fechaEmisionDocSustento' => (string)($imp->fechaEmisionDocSustento ?? ''),
                    'estabDocSustento' => $estab,
                    'ptoEmiDocSustento' => $pto,
                    'secuencialDocSustento' => $sec,
                    'digits15' => $digits15,
                    'digitsFromNum' => $digitsFromNum,

                    'codigo' => (string)($imp->codigo ?? ''),
                    'codigoRetencion' => (string)($imp->codigoRetencion ?? ''),
                    'baseImponible' => $this->toFloat($imp->baseImponible ?? 0),
                    'porcentajeRetener' => $this->toFloat($imp->porcentajeRetener ?? 0),
                    'valorRetenido' => $valorRetenido,
                ];
            }
        }

        // Normalizar candidates (algunos vienen con más de 15 dígitos: dejamos últimos 15)
        $supportDigits = array_values(array_unique(array_filter(array_map(function ($d) {
            $d = preg_replace('/\D+/', '', (string)$d);
            if (!$d) return null;
            if (strlen($d) > 15) $d = substr($d, -15);
            return $d;
        }, $supportDigits))));

        return new ParsedXmlDto(
            docType: 'RETENCION',
            accessKey: $infoTrib->claveAcceso ? (string) $infoTrib->claveAcceso : null,
            estab: $infoTrib->estab ? (string) $infoTrib->estab : null,
            ptoEmi: $infoTrib->ptoEmi ? (string) $infoTrib->ptoEmi : null,
            sequential: $infoTrib->secuencial ? (string) $infoTrib->secuencial : null,
            emissionDate: $info->fechaEmision ? (string) $info->fechaEmision : null,
            issuerRuc: $infoTrib->ruc ? (string) $infoTrib->ruc : null,
            issuerName: $infoTrib->razonSocial ? (string) $infoTrib->razonSocial : null,
            receiverRuc: $info->identificacionSujetoRetenido ? (string) $info->identificacionSujetoRetenido : null,
            receiverName: $info->razonSocialSujetoRetenido ? (string) $info->razonSocialSujetoRetenido : null,
            subtotal: 0.0,
            taxTotal: 0.0,
            withholdingTotal: $withholdingTotal,
            total: $withholdingTotal,
            items: [],
            raw: [
                'root' => 'comprobanteRetencion',
                'supportDigits' => $supportDigits,  // ✅ esto es lo que tu Job necesita
                'docsSustento' => $docsSustento,
                'impuestos' => $impuestos,
            ]
        );
    }

    /**
     * Construye los 15 dígitos estab(3)+pto(3)+secuencial(9).
     * Devuelve null si no hay datos suficientes.
     */
    private function buildInvoiceDigits15(?string $estab, ?string $pto, ?string $sec): ?string
    {
        $estab = preg_replace('/\D+/', '', (string)$estab);
        $pto   = preg_replace('/\D+/', '', (string)$pto);
        $sec   = preg_replace('/\D+/', '', (string)$sec);

        if (strlen($estab) !== 3 || strlen($pto) !== 3 || $sec === '') return null;

        $sec = str_pad($sec, 9, '0', STR_PAD_LEFT);

        return $estab.$pto.$sec; // 15
    }




    private function parseGeneric(SimpleXMLElement $xml): ParsedXmlDto
    {
        return new ParsedXmlDto(
            docType: 'OTRO',
            accessKey: null,
            estab: null,
            ptoEmi: null,
            sequential: null,
            emissionDate: null,
            issuerRuc: null,
            issuerName: null,
            receiverRuc: null,
            receiverName: null,
            subtotal: 0.0,
            taxTotal: 0.0,
            withholdingTotal: 0.0,
            total: 0.0,
            items: [],
            raw: ['root' => $xml->getName()]
        );
    }

    private function normalizeEncoding(string $xml): string
    {
        // Quita BOM UTF-8 si existe
        $xml = preg_replace('/^\xEF\xBB\xBF/', '', $xml) ?? $xml;

        // Fuerza header a UTF-8 (texto)
        $xml = preg_replace('/encoding="[^"]+"/i', 'encoding="UTF-8"', $xml) ?? $xml;

        // Si vienen bytes raros, convierte a UTF-8 (sin romper si ya está OK)
        if (!mb_check_encoding($xml, 'UTF-8')) {
            $xml = mb_convert_encoding($xml, 'UTF-8', 'auto');
        }

        return trim($xml);
    }

    private function stripNamespaces(string $xml): string
    {
        $xml = preg_replace('/\sxmlns(:\w+)?="[^"]+"/i', '', $xml) ?? $xml;
        $xml = preg_replace('/<([\/]?)(\w+):/', '<$1', $xml) ?? $xml;

        return $xml;
    }

    private function unwrapSriAuthorizationServer(string $text): string
    {
        if (stripos($text, '<autorizacion') === false) return $text;

        libxml_use_internal_errors(true);

        try {
            $xml = new \SimpleXMLElement($text, LIBXML_NOCDATA);
            if (strtolower($xml->getName()) === 'autorizacion' && isset($xml->comprobante)) {
                $inner = trim((string)$xml->comprobante);
                if ($inner !== '') return $inner;
            }
        } catch (\Throwable $e) {}

        return $text;
    }

    private function toFloat($value): float
    {
        $s = trim((string)$value);
        $s = str_replace([' ', "\t", "\n"], '', $s);
        // si viniera con coma decimal
        $s = str_replace(',', '.', $s);
        return (float) $s;
    }
}
