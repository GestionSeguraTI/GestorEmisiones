<?php

namespace App\Services\Endosos;

/**
 * Traduce respuestas conocidas de Tandicorp sin modificar el endoso.
 * Un campo desconocido es un problema de mapeo, no un dato mal digitado.
 */
class EndosoOdooErrorInterpreter
{
    /**
     * Clave exacta del payload o del formulario. No hay coincidencias parciales.
     *
     * @var array<string, array{label: string, section: string, form_field: ?string, anchor: ?string}>
     */
    private const FIELDS = [
        'cliente_id' => ['label' => 'Cliente', 'section' => 'Partes y ramo', 'form_field' => 'cliente_id', 'anchor' => 'campo-cliente'],
        'asegurado_id' => ['label' => 'Asegurado', 'section' => 'Partes y ramo', 'form_field' => 'asegurado_id', 'anchor' => 'campo-asegurado'],
        'pagador_id' => ['label' => 'Pagador', 'section' => 'Partes y ramo', 'form_field' => 'pagador_id', 'anchor' => 'campo-pagador'],
        'ramo_id' => ['label' => 'Ramo', 'section' => 'Partes y ramo', 'form_field' => 'ramo_id', 'anchor' => 'campo-ramo'],
        'aseguradora' => ['label' => 'Aseguradora (VAT)', 'section' => 'Póliza y vigencia', 'form_field' => 'aseguradora', 'anchor' => 'campo-aseguradora'],
        'nro_poliza' => ['label' => 'Nro. póliza', 'section' => 'Póliza y vigencia', 'form_field' => 'nro_poliza', 'anchor' => 'campo-nro-poliza'],
        'nro_certificado' => ['label' => 'Nro. certificado', 'section' => 'Póliza y vigencia', 'form_field' => 'nro_certificado', 'anchor' => 'campo-nro-certificado'],
        'inicio_vigencia' => ['label' => 'Inicio vigencia', 'section' => 'Póliza y vigencia', 'form_field' => 'inicio_vigencia', 'anchor' => 'campo-inicio-vigencia'],
        'fin_vigencia' => ['label' => 'Fin vigencia', 'section' => 'Póliza y vigencia', 'form_field' => 'fin_vigencia', 'anchor' => 'campo-fin-vigencia'],
        'estado_contrato' => ['label' => 'Estado contrato', 'section' => 'Póliza y vigencia', 'form_field' => 'estado_contrato', 'anchor' => 'campo-estado-contrato'],
        'sucursal' => ['label' => 'Sucursal', 'section' => 'Póliza y vigencia', 'form_field' => 'sucursal', 'anchor' => 'campo-sucursal'],
        'agencia' => ['label' => 'Agencia', 'section' => 'Póliza y vigencia', 'form_field' => 'agencia', 'anchor' => 'campo-agencia'],
        'ejecutivo' => ['label' => 'Ejecutivo', 'section' => 'Póliza y vigencia', 'form_field' => 'ejecutivo', 'anchor' => 'campo-ejecutivo'],
        'campana_origen' => ['label' => 'Campaña', 'section' => 'Póliza y vigencia', 'form_field' => 'campana_origen', 'anchor' => 'campo-campana'],
        'linea_negocio' => ['label' => 'Línea de negocio', 'section' => 'Póliza y vigencia', 'form_field' => 'linea_negocio', 'anchor' => 'campo-linea-negocio'],
        'tipo_periodo' => ['label' => 'Tipo periodo', 'section' => 'Póliza y vigencia', 'form_field' => 'tipo_periodo', 'anchor' => 'campo-tipo-periodo'],
        'nro_poliza_origen' => ['label' => 'Póliza origen', 'section' => 'Póliza y vigencia', 'form_field' => 'nro_poliza_origen', 'anchor' => 'campo-poliza-origen'],
    ];

    /**
     * @return list<array{
     *     technical_field: ?string,
     *     label: ?string,
     *     problem: ?string,
     *     detail: ?string,
     *     action: ?string,
     *     section: ?string,
     *     form_field: ?string,
     *     anchor: ?string,
     *     integration: bool,
     *     original: string
     * }>
     */
    public function interpret(?string $message): array
    {
        $message = trim((string) $message);
        if ($message === '') {
            return [];
        }

        if ($this->looksInternal($message)) {
            return [[
                'technical_field' => null,
                'label' => null,
                'problem' => 'Respuesta no interpretable',
                'detail' => 'Odoo devolvió una respuesta interna que no se muestra.',
                'action' => null,
                'section' => 'Error de integración con Odoo',
                'form_field' => null,
                'anchor' => null,
                'integration' => true,
                'original' => 'Respuesta HTML o traza interna omitida.',
            ]];
        }

        $visibleOriginal = $this->maskIdentifications($message);
        $fields = $this->fieldsIn($message);
        if ($fields === []) {
            return [$this->plain($visibleOriginal)];
        }

        $issues = [];
        foreach ($fields as $field => $clause) {
            $issues[] = $this->issue($field, $clause, $visibleOriginal);
        }

        return $issues;
    }

    /**
     * @return array<string, string>
     */
    private function fieldsIn(string $message): array
    {
        preg_match_all("/campo\s+['\"]([^'\"]+)['\"]/iu", $message, $matches, PREG_OFFSET_CAPTURE);
        $found = [];
        $count = count($matches[1] ?? []);
        for ($index = 0; $index < $count; $index++) {
            $name = trim((string) $matches[1][$index][0]);
            if ($name === '' || array_key_exists($name, $found)) {
                continue;
            }
            $start = (int) $matches[0][$index][1];
            $end = $index + 1 < $count ? (int) $matches[0][$index + 1][1] : strlen($message);
            $found[$name] = substr($message, $start, max(0, $end - $start));
        }

        return $found;
    }

    /**
     * @return array<string, mixed>
     */
    private function issue(string $field, string $clause, string $original): array
    {
        $kind = $this->kind($clause);
        $known = self::FIELDS[$field] ?? null;
        $integration = $kind === 'unknown_field' || ($known === null && $kind !== null);
        $formField = null;
        $anchor = null;
        $section = null;
        if (is_array($known) && ! $integration) {
            $formField = $known['form_field'] ?? null;
            $anchor = $formField !== null ? ($known['anchor'] ?? null) : null;
            $section = $known['section'] ?? null;
        } elseif ($integration) {
            $section = 'Error de integración con Odoo';
        }

        return [
            'technical_field' => $field,
            'label' => is_array($known) ? ($known['label'] ?? null) : null,
            'problem' => $this->problem($kind),
            'detail' => $this->detail($kind, $clause),
            'action' => $this->action($kind, $known, $integration),
            'section' => $section,
            'form_field' => $formField,
            'anchor' => $anchor,
            'integration' => $integration,
            'original' => $original,
        ];
    }

    private function kind(string $clause): ?string
    {
        $text = mb_strtolower($clause);
        if (str_contains($text, 'unknown field') || str_contains($text, 'campo desconocido')) {
            return 'unknown_field';
        }
        if (str_contains($text, 'tipo de dato inválido') || str_contains($text, 'invalid type') || str_contains($text, 'tipo inválido')) {
            return 'invalid_type';
        }
        if (str_contains($text, 'required field') || str_contains($text, 'campo obligatorio') || str_contains($text, 'obligatorio')) {
            return 'required_field';
        }
        if (str_contains($text, 'missing field') || str_contains($text, 'campo ausente') || str_contains($text, 'falta el campo')) {
            return 'missing_field';
        }
        if (str_contains($text, 'invalid value') || str_contains($text, 'valor inválido') || str_contains($text, 'valor no válido')) {
            return 'invalid_value';
        }

        return null;
    }

    private function problem(?string $kind): ?string
    {
        return match ($kind) {
            'unknown_field' => 'Campo no reconocido por Odoo',
            'invalid_type' => 'Formato de dato incorrecto',
            'required_field', 'missing_field' => 'Campo obligatorio ausente',
            'invalid_value' => 'Valor no aceptado por Odoo',
            default => null,
        };
    }

    private function detail(?string $kind, string $clause): ?string
    {
        if ($kind === 'invalid_type' && preg_match('/se esperaba un[a]?\s+([^).]+)/iu', $clause, $match) === 1) {
            return 'Odoo esperaba un '.mb_strtolower(trim($match[1])).'.';
        }

        return null;
    }

    /**
     * @param  array{label: string, section: string, form_field: ?string, anchor: ?string}|null  $known
     */
    private function action(?string $kind, ?array $known, bool $integration): ?string
    {
        if ($kind === 'unknown_field' || ($integration && $kind !== null)) {
            return 'Revisar el mapeo de integración.';
        }

        if ($kind === null || $known === null) {
            return null;
        }

        return 'Revise '.$known['label'].' en '.$known['section'].'.';
    }

    /**
     * @return array<string, mixed>
     */
    private function plain(string $original): array
    {
        return [
            'technical_field' => null,
            'label' => null,
            'problem' => null,
            'detail' => null,
            'action' => null,
            'section' => null,
            'form_field' => null,
            'anchor' => null,
            'integration' => false,
            'original' => $original,
        ];
    }

    private function looksInternal(string $message): bool
    {
        return preg_match('/<\s*html|<\s*body|<\s*div|traceback|stack trace/i', $message) === 1;
    }

    private function maskIdentifications(string $message): string
    {
        return (string) preg_replace('/\d{8,}/', '********', $message);
    }
}
