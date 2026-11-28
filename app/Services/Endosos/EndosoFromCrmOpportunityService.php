<?php

namespace App\Services\Endosos;

use App\Models\Client;
use App\Models\Crm\CrmOpportunity;
use App\Models\Endosos\EndosoContract;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Precarga un EndosoContract en Preproducción desde una oportunidad CRM Finalizada.
 * No envía a Odoo. Idempotente por codigo_externo = CRM-OPP-{id}.
 * Si el contrato ya existe, no sobrescribe datos comerciales ni comisiones.
 */
class EndosoFromCrmOpportunityService
{
    public const CAMPANA_ORIGEN = 'crm_opportunity';

    public const COMMISSION_TIPO_BROKER = 'broker';

    /**
     * @var array<string, string>
     */
    private const SYNC_FIELDS = [
        'endoso_prima' => 'Prima neta',
        'endoso_cartera_total' => 'Prima total',
        'endoso_porcentaje_comision' => 'Porcentaje de comisión',
        'endoso_comision' => 'Comisión',
        'cliente_id' => 'Cliente',
        'ramo_id' => 'Ramo',
        'nro_poliza' => 'Póliza',
        'endoso_nro' => 'Número de endoso',
        'endoso_nro_factura' => 'Número de factura',
        'ejecutivo' => 'Ejecutivo',
        'inicio_vigencia' => 'Inicio de vigencia',
        'fin_vigencia' => 'Fin de vigencia',
        'endoso_fecha_emision' => 'Fecha de emisión',
    ];

    /**
     * Nombre de aseguradora, nombre de asegurado y campaña no tienen FK en el endoso.
     * El VAT sí: es el RUC de proveedores, no la identificación del cliente.
     *
     * @return array{insurer_name: ?string, insured_name: ?string, campaign_name: ?string, aseguradora: ?string}
     */
    public function originContext(CrmOpportunity $opportunity): array
    {
        return [
            'insurer_name' => $this->nullableTrim($opportunity->insurer?->name),
            'insured_name' => $this->nullableTrim($opportunity->insured_name),
            'campaign_name' => $this->nullableTrim($opportunity->campaign_name),
            'aseguradora' => $this->insurerVat($opportunity),
        ];
    }

    /**
     * RUC de la aseguradora vinculada. No usa la identificación del cliente.
     * Sin RUC, o con un valor más largo que la columna del endoso, queda vacío.
     */
    public function insurerVat(CrmOpportunity $opportunity): ?string
    {
        $ruc = $this->nullableTrim($opportunity->insurer?->ruc);
        if ($ruc === null || mb_strlen($ruc) > 50) {
            return null;
        }

        return $ruc;
    }

    /**
     * El formulario de endoso guarda al asegurado como cliente.
     * Si el nombre de la oportunidad coincide con su cliente, se usa ese cliente.
     * Si el nombre está vacío, CRM también toma al cliente.
     * Un nombre distinto solo se usa cuando hay un único cliente con ese nombre.
     */
    public function insuredClientId(CrmOpportunity $opportunity): ?int
    {
        $insured = $this->normalizeName($opportunity->insured_name);
        $clientId = $opportunity->client_id !== null ? (int) $opportunity->client_id : null;

        if ($clientId !== null && ($insured === null || $this->sameClientName($opportunity, $insured))) {
            return $clientId;
        }

        return $this->uniqueClientIdByName($opportunity->insured_name);
    }

    /**
     * Completa un asegurado vacío. No reemplaza uno elegido después en la revisión.
     */
    public function assignMissingInsured(EndosoContract $contract, CrmOpportunity $opportunity): void
    {
        if ($contract->asegurado_id !== null) {
            return;
        }

        $insuredId = $this->insuredClientId($opportunity);
        if ($insuredId === null) {
            return;
        }

        $contract->asegurado_id = $insuredId;
        $contract->save();
    }

    public function codigoExterno(int $opportunityId): string
    {
        return 'CRM-OPP-'.$opportunityId;
    }

    public function opportunityIdFromCodigo(?string $codigoExterno): ?int
    {
        $prefix = 'CRM-OPP-';
        $codigoExterno = (string) $codigoExterno;

        if (! str_starts_with($codigoExterno, $prefix)) {
            return null;
        }

        $id = substr($codigoExterno, strlen($prefix));

        return ctype_digit($id) ? (int) $id : null;
    }

    public function generateFromOpportunity(int $opportunityId): EndosoContract
    {
        $opportunity = CrmOpportunity::query()
            ->with(['status', 'executive', 'insurer', 'client'])
            ->findOrFail($opportunityId);

        if ($opportunity->status?->slug !== 'finalizado') {
            throw new RuntimeException(
                "La oportunidad {$opportunityId} no está Finalizada; no se genera el endoso de preproducción."
            );
        }

        return DB::transaction(function () use ($opportunity) {
            $codigo = $this->codigoExterno($opportunity->id);
            $existing = EndosoContract::query()
                ->where('codigo_externo', $codigo)
                ->first();

            if ($this->creationDecision($existing !== null) === 'keep') {
                $this->assignMissingInsured($existing, $opportunity);

                return $existing->fresh(['commissions', 'installments']);
            }

            $installment = $this->initialInstallment($opportunity);

            $contract = EndosoContract::query()->create([
                'codigo_externo' => $codigo,
                ...$this->mapOpportunityAttributes($opportunity),
                'nro_cuotas' => $installment !== null ? 1 : null,
                'estado_contrato' => 'pendiente_revision',
                'send_status' => EndosoContract::SEND_PENDING,
            ]);

            $this->createCommissionFromOpportunity($contract, $opportunity);
            if ($installment !== null) {
                $contract->installments()->create($installment);
            }

            return $contract->fresh(['commissions', 'installments']);
        });
    }

    /**
     * Un endoso ya creado, incluido uno enviado a Odoo, no se vuelve a escribir.
     * No hay marca de revisión manual para sincronizar después con seguridad.
     */
    public function creationDecision(bool $alreadyExists): string
    {
        return $alreadyExists ? 'keep' : 'create';
    }

    /**
     * Copia la prima neta y la comisión de la oportunidad.
     * Calcula superintendencia, seguro campesino y derechos de emisión.
     * Si la oportunidad ya trae prima total, esa cartera se conserva.
     * El IVA no se estima.
     *
     * @return array<string, mixed>
     */
    public function financialAttributes(CrmOpportunity $opportunity): array
    {
        return $this->withStatutoryCharges([
            'endoso_prima' => $this->nullableNumeric($opportunity->net_premium),
            'endoso_cartera_total' => $this->nullableNumeric($opportunity->gross_premium),
            'endoso_porcentaje_comision' => $this->nullableNumeric($opportunity->commission_percentage),
            'endoso_comision' => $this->nullableNumeric($opportunity->calculated_commission),
            'endoso_supercias' => null,
            'endoso_campesino' => null,
            'endoso_derechos' => null,
            'endoso_iva' => null,
            'endoso_otros' => null,
        ]);
    }

    /**
     * Completa los recargos vacíos de un endoso CRM. No pisa un valor ya guardado
     * ni una cartera distinta de cero.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function withStatutoryCharges(array $values): array
    {
        $prima = $this->nullableNumeric($values['endoso_prima'] ?? null);
        if ($prima === null || $prima == 0.0) {
            return $values;
        }

        $charges = EndosoFinancialCalculator::chargesFromNetPremium($prima);

        foreach ([
            'endoso_supercias' => 'supercias',
            'endoso_campesino' => 'campesino',
            'endoso_derechos' => 'derechos',
        ] as $field => $key) {
            if ($this->blank($values[$field] ?? null)) {
                $values[$field] = $charges[$key];
            }
        }

        $cartera = $this->nullableNumeric($values['endoso_cartera_total'] ?? null);
        if ($cartera === null || $cartera == 0.0) {
            $iva = $this->nullableNumeric($values['endoso_iva'] ?? null) ?? 0.0;
            $otros = $this->nullableNumeric($values['endoso_otros'] ?? null) ?? 0.0;
            $values['endoso_cartera_total'] = round(
                $prima
                + (float) $values['endoso_supercias']
                + (float) $values['endoso_campesino']
                + (float) $values['endoso_derechos']
                + $iva
                + $otros,
                2
            );
        }

        return $values;
    }

    /**
     * Compara la oportunidad con el endoso. Solo propone llenar vacíos.
     * Un valor distinto ya guardado, o un endoso enviado, no se pisa.
     * Este método no escribe.
     *
     * @param  array<string, mixed>  $crm
     * @param  array<string, mixed>  $endoso
     * @return array{
     *     protected: bool,
     *     proposed: list<array{field: string, label: string, value: mixed}>,
     *     conflicts: list<array{field: string, label: string, endoso: mixed, crm: mixed}>,
     *     commission_proposed: ?array{porcentaje: ?float, valor: ?float, invoice_number: ?string},
     *     commission_note: ?string
     * }
     */
    public function syncPreview(array $crm, array $endoso, bool $sent, bool $hasBrokerCommission): array
    {
        $proposed = [];
        $conflicts = [];

        foreach (self::SYNC_FIELDS as $field => $label) {
            if (! array_key_exists($field, $crm) || $this->blank($crm[$field])) {
                continue;
            }

            $current = $endoso[$field] ?? null;
            if ($this->blank($current)) {
                if (! $sent) {
                    $proposed[] = [
                        'field' => $field,
                        'label' => $label,
                        'value' => $crm[$field],
                    ];
                }
                continue;
            }

            if (! $this->sameValue($current, $crm[$field])) {
                $conflicts[] = [
                    'field' => $field,
                    'label' => $label,
                    'endoso' => $current,
                    'crm' => $crm[$field],
                ];
            }
        }

        $commission = null;
        $commissionNote = null;
        $crmCommission = $this->blank($crm['endoso_porcentaje_comision'] ?? null)
            && $this->blank($crm['endoso_comision'] ?? null)
            && $this->blank($crm['endoso_nro_factura'] ?? null);
        if ($hasBrokerCommission) {
            $commissionNote = 'Ya existe una comisión de corredor. No se duplica.';
        } elseif (! $crmCommission && ! $sent) {
            $commission = [
                'porcentaje' => $crm['endoso_porcentaje_comision'] ?? null,
                'valor' => $crm['endoso_comision'] ?? null,
                'invoice_number' => $crm['endoso_nro_factura'] ?? null,
            ];
        }

        return [
            'protected' => $sent,
            'proposed' => $proposed,
            'conflicts' => $conflicts,
            'commission_proposed' => $commission,
            'commission_note' => $commissionNote,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function brokerCommissionRow(CrmOpportunity $opportunity): ?array
    {
        $invoiceNumber = $this->mapInvoiceNumber($opportunity);
        $porcentaje = $this->nullableNumeric($opportunity->commission_percentage);
        $valor = $this->nullableNumeric($opportunity->calculated_commission);

        if ($porcentaje === null && $valor === null && $invoiceNumber === null) {
            return null;
        }

        return [
            'tipo' => self::COMMISSION_TIPO_BROKER,
            'valor' => $valor,
            'saldo' => null,
            'porcentaje' => $porcentaje,
            'fecha_vencimiento' => null,
            'invoice_number' => $invoiceNumber,
            'canal_identificacion' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapOpportunityAttributes(CrmOpportunity $opportunity): array
    {
        $executiveName = $this->nullableTrim($opportunity->executive?->name);

        return [
            'cliente_id' => $opportunity->client_id,
            'asegurado_id' => $this->insuredClientId($opportunity),
            'ramo_id' => $opportunity->ramo_id,
            'aseguradora' => $this->insurerVat($opportunity),
            'nro_poliza' => $this->nullableTrim($opportunity->policy_number),
            'endoso_nro' => $this->nullableTrim($opportunity->endorsement_number),
            'inicio_vigencia' => $opportunity->valid_from,
            'fin_vigencia' => $opportunity->valid_to,
            'endoso_fecha_emision' => $opportunity->policy_issued_at,
            ...$this->financialAttributes($opportunity),
            'endoso_nro_factura' => $this->mapInvoiceNumber($opportunity),
            'ejecutivo' => $executiveName !== null ? mb_substr($executiveName, 0, 50) : null,
            'campana_origen' => self::CAMPANA_ORIGEN,
        ];
    }

    /**
     * Precarga de la primera cuota. No sustituye una prima o vigencia ausente.
     *
     * @return array{numero_cuota: int, valor: float, saldo: int, fecha: mixed}|null
     */
    private function initialInstallment(CrmOpportunity $opportunity): ?array
    {
        $valor = $this->nullableNumeric($opportunity->gross_premium);
        if ($valor === null || $opportunity->valid_to === null) {
            return null;
        }

        return [
            'numero_cuota' => 1,
            'valor' => $valor,
            'saldo' => 0,
            'fecha' => $opportunity->valid_to,
        ];
    }

    private function createCommissionFromOpportunity(EndosoContract $contract, CrmOpportunity $opportunity): void
    {
        $row = $this->brokerCommissionRow($opportunity);
        if ($row === null) {
            return;
        }

        $contract->commissions()->create($row);
    }

    private function mapInvoiceNumber(CrmOpportunity $opportunity): ?string
    {
        if ($opportunity->accounting_document_type !== 'factura') {
            return null;
        }

        return $this->nullableTrim($opportunity->accounting_document_number);
    }

    /**
     * Distingue ausencia (null o vacío) de un cero numérico válido.
     */
    private function nullableNumeric(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value) && trim($value) === '') {
            return null;
        }

        return (float) $value;
    }

    private function blank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    private function sameValue(mixed $current, mixed $crm): bool
    {
        if (is_numeric($current) && is_numeric($crm)) {
            return round((float) $current, 4) === round((float) $crm, 4);
        }

        return trim((string) $current) === trim((string) $crm);
    }

    private function sameClientName(CrmOpportunity $opportunity, string $insured): bool
    {
        foreach ([$opportunity->client_name, $opportunity->client?->name] as $name) {
            if ($this->normalizeName($name) === $insured) {
                return true;
            }
        }

        return false;
    }

    private function uniqueClientIdByName(mixed $name): ?int
    {
        $trimmed = $this->nullableTrim($name);
        if ($trimmed === null) {
            return null;
        }

        $ids = Client::query()
            ->where('name', $trimmed)
            ->limit(2)
            ->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    private function normalizeName(mixed $value): ?string
    {
        $value = $this->nullableTrim($value);
        if ($value === null) {
            return null;
        }

        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return mb_strtoupper($value);
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
