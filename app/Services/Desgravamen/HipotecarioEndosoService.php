<?php

namespace App\Services\Desgravamen;

use App\Models\Endosos\EndosoContract;
use App\Services\Endosos\EndosoFinancialCalculator;
use App\Models\Product\Product;
use App\Models\ZurichFeedBatch;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Un endoso de preproducción por archivo hipotecario o inmobiliario.
 * No agrupa por tasa ni por póliza, y no aplica el perfil de consumo.
 * Si ya existe un endoso del mismo período, aseguradora y producto,
 * reescribe los importes del archivo y lo deja primero en el listado.
 * Un contrato aceptado por Odoo no se modifica.
 */
class HipotecarioEndosoService
{
    public const CAMPANA_ORIGEN = 'desgravamen_hipotecario';

    /** @var array<int, array<string, mixed>> */
    public static array $results = [];

    /**
     * @return array{
     *     created: bool,
     *     kept: bool,
     *     skipped: bool,
     *     code: ?string,
     *     product_attached: bool
     * }
     */
    public function generateForBatch(ZurichFeedBatch $batch): array
    {
        // El generador original ordenaba el desembolso de menor a mayor.
        // En el lote que produjo DESG-202607-3-001 todas las fechas eran el corte.
        // En los Excel actuales FDESEMBOLSO es la fecha del crédito, y el corte es la más reciente.
        $totals = DB::table('desgravamen_feed_headers')
            ->where('batch_id', $batch->id)
            ->where('tipo_cartera', 'hipotecario')
            ->selectRaw('COUNT(*) as rows_count, SUM(capital) as capital, SUM(seguro) as seguro, MAX(desembolso) as corte')
            ->first();

        if ((int) ($totals->rows_count ?? 0) === 0) {
            return $this->remember($batch->id, [
                'created' => false,
                'kept' => false,
                'skipped' => true,
                'code' => null,
                'product_attached' => false,
            ]);
        }

        if ($totals->corte === null || $totals->corte === '') {
            throw new RuntimeException(
                "El lote {$batch->id} no tiene fecha de desembolso en las filas hipotecarias."
            );
        }

        $yyyymm = Carbon::parse($totals->corte)->format('Ym');
        $capital = round((float) $totals->capital, 2);
        $breakdown = self::financialBreakdown((float) $totals->seguro);
        $product = $this->compatibleProduct($batch);
        $prefix = sprintf('DESG-%s-%d-', $yyyymm, (int) $batch->insurer_id);

        try {
            $result = DB::transaction(function () use ($batch, $prefix, $capital, $breakdown, $product, $totals) {
                $existing = $this->findExisting(
                    $prefix,
                    $capital,
                    $breakdown['prima_neta'],
                    $product?->id
                );

                if ($existing && $this->reloadDecision(true, $existing->send_status === EndosoContract::SEND_SENT) === 'keep') {
                    $this->logExisting($existing);

                    return [
                        'created' => false,
                        'kept' => true,
                        'refreshed' => false,
                        'changed' => false,
                        'skipped' => false,
                        'code' => $existing->codigo_externo,
                        'product_attached' => $product instanceof Product,
                    ];
                }

                if ($existing) {
                    $changed = $this->applyLoad(
                        $existing,
                        $breakdown,
                        $capital,
                        $product,
                        Carbon::parse($totals->corte)->toDateString()
                    );

                    return [
                        'created' => false,
                        'kept' => false,
                        'refreshed' => true,
                        'changed' => $changed,
                        'skipped' => false,
                        'code' => $existing->codigo_externo,
                        'product_attached' => $product instanceof Product,
                    ];
                }

                $contract = $this->createContract(
                    $batch,
                    $this->nextCode($prefix),
                    $capital,
                    $breakdown,
                    $product,
                    Carbon::parse($totals->corte)->toDateString()
                );

                return [
                    'created' => true,
                    'kept' => false,
                    'skipped' => false,
                    'code' => $contract->codigo_externo,
                    'product_attached' => $product instanceof Product,
                ];
            });
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            $existing = $this->findExisting($prefix, $capital, $breakdown['prima_neta'], $product?->id);
            if (! $existing) {
                throw $exception;
            }

            $this->logExisting($existing);
            $result = [
                'created' => false,
                'kept' => true,
                'skipped' => false,
                'code' => $existing->codigo_externo,
                'product_attached' => $product instanceof Product,
            ];
        }

        return $this->remember($batch->id, $result);
    }

    /**
     * @param  array<string, mixed>|null  $cfg
     * @return array{
     *     prima_neta: float,
     *     supercias: float,
     *     campesino: float,
     *     derechos: float,
     *     iva: float,
     *     otros: float,
     *     cartera_total: float,
     *     commission: float,
     *     commission_percentage: float
     * }
     */
    /**
     * Una recarga reescribe los importes del archivo y sube el endoso
     * en el listado. Un contrato ya aceptado por Odoo no se toca.
     */
    public function reloadDecision(bool $exists, bool $sent = false): string
    {
        if (! $exists) {
            return 'create';
        }

        return $sent ? 'keep' : 'refresh';
    }

    /**
     * @param  array<string, mixed>  $breakdown
     * @return array<string, mixed>
     */
    public function loadAttributes(array $breakdown, float $capital, ?int $productId, ?int $ramoId, ?string $policy, string $cutDate): array
    {
        $policy = trim((string) $policy);

        return [
            'product_id' => $productId,
            'ramo_id' => $ramoId,
            'nro_poliza' => $policy !== '' ? $policy : null,
            'nro_poliza_origen' => $policy !== '' ? $policy : null,
            'endoso_prima' => $breakdown['prima_neta'],
            'endoso_supercias' => $breakdown['supercias'],
            'endoso_campesino' => $breakdown['campesino'],
            'endoso_iva' => $breakdown['iva'],
            'endoso_derechos' => $breakdown['derechos'],
            'endoso_otros' => $breakdown['otros'],
            'endoso_cartera_total' => $breakdown['cartera_total'],
            'endoso_porcentaje_comision' => $breakdown['commission_percentage'],
            'endoso_comision_saldo' => $breakdown['commission'],
            'endoso_comision' => $breakdown['commission'],
            'endoso_fecha_emision' => $cutDate,
            'endoso_va' => $capital,
            'nro_cuotas' => 1,
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $next
     */
    public function loadChanged(array $current, array $next): bool
    {
        foreach ($next as $field => $value) {
            $stored = $current[$field] ?? null;
            if (is_numeric($value) && is_numeric($stored)) {
                if (round((float) $stored, 2) !== round((float) $value, 2)) {
                    return true;
                }
                continue;
            }
            if (trim((string) $stored) !== trim((string) $value)) {
                return true;
            }
        }

        return false;
    }

    public static function financialBreakdown(float $primaBase, ?array $cfg = null): array
    {
        return EndosoFinancialCalculator::fromGrossPremium(
            $primaBase,
            $cfg ?? config('desgravamen.hipotecario', [])
        );
    }

    private function compatibleProduct(ZurichFeedBatch $batch): ?Product
    {
        $batch->loadMissing('product');
        $product = $batch->product;
        if (! $product instanceof Product) {
            return null;
        }

        if (! $this->acceptsSelectedProduct(
            $product->insurer_id !== null ? (int) $product->insurer_id : null,
            (int) $batch->insurer_id,
            (bool) $product->status,
            (bool) $product->is_masive_card,
        )) {
            return null;
        }

        return $product;
    }

    public function acceptsSelectedProduct(?int $productInsurerId, int $batchInsurerId, bool $active, bool $massive): bool
    {
        return $productInsurerId === $batchInsurerId && $active && $massive;
    }

    public function sameLoadProduct(?int $storedProductId, ?int $selectedProductId): bool
    {
        $stored = (int) ($storedProductId ?? 0);
        $selected = (int) ($selectedProductId ?? 0);

        return $stored === $selected || ($stored === 0 && $selected > 0);
    }

    private function findExisting(string $prefix, float $capital, float $primaNeta, ?int $productId): ?EndosoContract
    {
        $fallback = null;
        $candidates = EndosoContract::query()
            ->where('campana_origen', self::CAMPANA_ORIGEN)
            ->where('codigo_externo', 'like', $prefix.'%')
            ->orderBy('codigo_externo')
            ->lockForUpdate()
            ->get();

        foreach ($candidates as $contract) {
            $suffix = substr((string) $contract->codigo_externo, strlen($prefix));
            if ($suffix === '' || ! ctype_digit($suffix)) {
                continue;
            }

            if (! $this->sameLoadProduct($contract->product_id, $productId)) {
                continue;
            }

            $sameCapital = round((float) $contract->endoso_va, 2) === $capital;
            $samePrima = round((float) $contract->endoso_prima, 2) === $primaNeta;
            if ($sameCapital && $samePrima) {
                return $contract;
            }

            $fallback = $contract;
        }

        return $fallback;
    }

    private function nextCode(string $prefix): string
    {
        $codes = EndosoContract::query()
            ->where('codigo_externo', 'like', $prefix.'%')
            ->lockForUpdate()
            ->pluck('codigo_externo');

        $max = 0;
        foreach ($codes as $code) {
            $suffix = substr((string) $code, strlen($prefix));
            if ($suffix !== '' && ctype_digit($suffix)) {
                $max = max($max, (int) $suffix);
            }
        }

        return $prefix.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array{
     *     prima_neta: float,
     *     supercias: float,
     *     campesino: float,
     *     derechos: float,
     *     iva: float,
     *     otros: float,
     *     cartera_total: float,
     *     commission: float,
     *     commission_percentage: float
     * }  $breakdown
     */
    private function createContract(
        ZurichFeedBatch $batch,
        string $externalCode,
        float $capital,
        array $breakdown,
        ?Product $product,
        string $cutDate
    ): EndosoContract {
        $policy = trim((string) ($product?->policy_number ?? ''));
        $ramoId = $product?->ramo_id ? (int) $product->ramo_id : null;
        $commission = $breakdown['commission'];
        $cartera = $breakdown['cartera_total'];

        $contract = EndosoContract::query()->create([
            'codigo_externo' => $externalCode,
            'cliente_id' => (int) config('desgravamen.endosos.cliente_id'),
            'asegurado_id' => (int) config('desgravamen.endosos.asegurado_id'),
            'pagador_id' => (int) config('desgravamen.endosos.pagador_id'),
            'ramo_id' => $ramoId,
            'campana_origen' => self::CAMPANA_ORIGEN,
            'estado_contrato' => 'pendiente_revision',
            'sucursal' => config('desgravamen.endosos.sucursal'),
            'sponsor' => config('desgravamen.endosos.sponsor'),
            'canal' => '',
            'referido_identificacion' => '',
            'referido_nombre' => '',
            'ejecutivo' => '',
            'agencia' => config('desgravamen.endosos.agencia'),
            'aseguradora' => config('desgravamen.endosos.aseguradora'),
            'nro_certificado' => '',
            'linea_negocio' => 'MASIVOS / MASIVOS DIRECTOS',
            'tipo_periodo' => 'Financiado',
            'inicio_vigencia' => null,
            'fin_vigencia' => null,
            'es_migrado' => false,
            'es_renovacion' => false,
            'product_id' => $product?->id,
            'nro_poliza' => $policy !== '' ? $policy : null,
            'nro_poliza_origen' => $policy !== '' ? $policy : null,
            'endoso_tipo' => 'POL',
            'endoso_nro' => '1',
            'endoso_inicio_vigencia' => null,
            'endoso_fin_vigencia' => null,
            'endoso_prima' => $breakdown['prima_neta'],
            'endoso_supercias' => $breakdown['supercias'],
            'endoso_campesino' => $breakdown['campesino'],
            'endoso_iva' => $breakdown['iva'],
            'endoso_derechos' => $breakdown['derechos'],
            'endoso_otros' => $breakdown['otros'],
            'endoso_cartera_total' => $cartera,
            'endoso_porcentaje_comision' => $breakdown['commission_percentage'],
            'endoso_comision_saldo' => $commission,
            'endoso_comision' => $commission,
            'endoso_nro_factura' => null,
            'endoso_cant_facturas' => null,
            'endoso_fecha_emision' => $cutDate,
            'endoso_fecha_factura' => null,
            'endoso_va' => $capital,
            'nro_cuotas' => 1,
            'send_status' => EndosoContract::SEND_PENDING,
        ]);

        $contract->installments()->create([
            'numero_cuota' => 1,
            'valor' => $cartera,
            'saldo' => $cartera,
            'fecha' => null,
        ]);

        return $contract;
    }

    /**
     * @param  array<string, mixed>  $breakdown
     */
    private function applyLoad(EndosoContract $contract, array $breakdown, float $capital, ?Product $product, string $cutDate): bool
    {
        $next = $this->loadAttributes(
            $breakdown,
            $capital,
            $product?->id,
            $product?->ramo_id ? (int) $product->ramo_id : $contract->ramo_id,
            $product?->policy_number,
            $cutDate
        );
        $current = [];
        foreach ($next as $field => $value) {
            $stored = $contract->getAttribute($field);
            $current[$field] = $stored instanceof \DateTimeInterface
                ? $stored->format('Y-m-d')
                : $stored;
        }
        $changed = $this->loadChanged($current, $next);
        $contract->fill($next);
        if ($changed) {
            $contract->save();
            $this->syncSingleInstallment($contract, (float) $breakdown['cartera_total']);
        } else {
            $contract->touch();
        }

        return $changed;
    }

    private function syncSingleInstallment(EndosoContract $contract, float $cartera): void
    {
        $installments = $contract->installments()->orderBy('numero_cuota')->get();
        if ($installments->count() > 1) {
            return;
        }

        if ($installments->isEmpty()) {
            $contract->installments()->create([
                'numero_cuota' => 1,
                'valor' => $cartera,
                'saldo' => $cartera,
                'fecha' => null,
            ]);

            return;
        }

        $installments->first()->fill([
            'valor' => $cartera,
            'saldo' => $cartera,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function remember(int $batchId, array $result): array
    {
        self::$results[$batchId] = $result;

        return $result;
    }

    private function logExisting(EndosoContract $contract): void
    {
        Log::info('desgravamen.hipotecario.endoso.existente', [
            'codigo_externo' => $contract->codigo_externo,
            'endoso_contract_id' => $contract->id,
        ]);
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return $sqlState === '23000' || $driverCode === 1062 || $driverCode === 19;
    }
}
