<?php

namespace App\Services\Desgravamen;

use App\Models\DesgravamenFeedHeader;
use App\Models\DesgravamenPolicyCommission;
use App\Models\Endosos\EndosoContract;
use App\Services\Endosos\EndosoFinancialCalculator;
use App\Models\Product\Product;
use App\Models\ZurichFeedBatch;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Crea un endoso de preproducción por grupo de Desgravamen Consumo.
 * Si el codigo_externo ya existe, conserva el contrato y sus relaciones.
 */
class DesgravamenEndosoService
{
    public const CAMPANA_ORIGEN = 'desgravamen_feed';

    /**
     * @param  array<string, mixed>  $row
     * @return array{contract: EndosoContract, created: bool}
     */
    public function storeFromPolicyRow(array $row, int $year, int $month): array
    {
        $externalCode = $this->externalCode($row, $year, $month);

        try {
            return DB::transaction(function () use ($row, $year, $month, $externalCode) {
                $existing = EndosoContract::query()
                    ->where('codigo_externo', $externalCode)
                    ->lockForUpdate()
                    ->first();

                if ($this->reloadDecision($existing !== null) === 'keep') {
                    $this->logExisting($existing);

                    return ['contract' => $existing, 'created' => false];
                }

                $base = round((float) ($row['premium_total'] ?? 0), 2);
                $breakdown = $this->consumptionFinancialBreakdown($base);
                $assignment = $this->resolveConsumptionLink($row, $year, $month);
                $product = $assignment['product'];
                $rowPolicy = trim((string) ($row['policy_number'] ?? ''));
                $policy = $product ? trim((string) ($product->policy_number ?? '')) : '';
                if ($policy === '') {
                    $policy = $rowPolicy;
                }

                $today = now()->toDateString();
                $commission = $breakdown['commission'];
                $commissionPercentage = $breakdown['commission_percentage'];
                $cartera = $breakdown['cartera_total'];

                $contract = EndosoContract::query()->create([
                    'codigo_externo' => $externalCode,
                    'cliente_id' => (int) config('desgravamen.endosos.cliente_id'),
                    'asegurado_id' => (int) config('desgravamen.endosos.asegurado_id'),
                    'pagador_id' => (int) config('desgravamen.endosos.pagador_id'),
                    'ramo_id' => $assignment['ramo_id'],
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
                    'linea_negocio' => config('desgravamen.endosos.linea_negocio'),
                    'tipo_periodo' => 'Financiado',
                    'inicio_vigencia' => $today,
                    'fin_vigencia' => null,
                    'es_migrado' => false,
                    'es_renovacion' => false,
                    'product_id' => $product?->id,
                    'nro_poliza' => $policy !== '' ? $policy : null,
                    'nro_poliza_origen' => $policy !== '' ? $policy : null,
                    'endoso_tipo' => 'POL',
                    'endoso_nro' => '',
                    'endoso_inicio_vigencia' => $today,
                    'endoso_fin_vigencia' => null,
                    'endoso_prima' => $breakdown['prima_neta'],
                    'endoso_supercias' => $breakdown['supercias'],
                    'endoso_campesino' => $breakdown['campesino'],
                    'endoso_iva' => $breakdown['iva'],
                    'endoso_derechos' => $breakdown['derechos'],
                    'endoso_otros' => $breakdown['otros'],
                    'endoso_cartera_total' => $cartera,
                    'endoso_porcentaje_comision' => $commissionPercentage,
                    'endoso_comision_saldo' => $commission,
                    'endoso_comision' => $commission,
                    'endoso_nro_factura' => null,
                    'endoso_cant_facturas' => null,
                    'endoso_fecha_emision' => $today,
                    'endoso_fecha_factura' => null,
                    'endoso_va' => round((float) ($row['capital'] ?? 0), 2),
                    'nro_cuotas' => 1,
                    'send_status' => EndosoContract::SEND_PENDING,
                ]);

                $contract->installments()->create([
                    'numero_cuota' => 1,
                    'valor' => $cartera,
                    'saldo' => $cartera,
                    'fecha' => null,
                ]);

                return [
                    'contract' => $contract->fresh(['commissions', 'installments']),
                    'created' => true,
                ];
            });
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            $existing = EndosoContract::query()
                ->where('codigo_externo', $externalCode)
                ->first();

            if (! $existing) {
                throw $exception;
            }

            $this->logExisting($existing);

            return ['contract' => $existing, 'created' => false];
        }
    }

    /**
     * Un código ya existente se conserva. No hay registro de qué campos
     * revisó Operaciones, así que una recarga no reescribe el endoso.
     */
    public function reloadDecision(bool $exists): string
    {
        return $exists ? 'keep' : 'create';
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function externalCode(array $row, int $year, int $month): string
    {
        $period = sprintf('%04d%02d', $year, $month);
        $insurerId = (int) ($row['insurer_id'] ?? 0);
        $rate = (string) ($row['rate'] ?? '0');
        $rowPolicy = trim((string) ($row['policy_number'] ?? ''));
        $policyNumber = $rowPolicy !== '' ? $rowPolicy : 'SINPOLIZA';
        $identity = implode('-', [$period, $insurerId, $rate, $policyNumber]);

        return 'DES-'.Str::upper(Str::slug($identity, '-'));
    }

    /**
     * @param  array<string, mixed>  $cfg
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
    public static function consumptionBreakdown(float $primaBase, array $cfg): array
    {
        return EndosoFinancialCalculator::fromGrossPremium($primaBase, $cfg);
    }

    /**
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
    private function consumptionFinancialBreakdown(float $primaBase): array
    {
        $cfg = config('desgravamen.consumo', []);
        $cfg['commission_percentage'] ??= config('desgravamen.endosos.commission_percentage', 12);
        $cfg['emission_rights'] ??= config('desgravamen.endosos.emission_rights', 0.50);

        return self::consumptionBreakdown($primaBase, $cfg);
    }

    /**
     * El producto sale del lote cuando todos los lotes del grupo traen el mismo
     * y la póliza no se contradice. Si ningún lote trae producto, se acepta
     * un único producto de la misma aseguradora y póliza. Varias coincidencias
     * o ninguna dejan el ramo vacío: no se usa ASISTENCIA EN VIAJE.
     *
     * @param  array<string, mixed>  $row
     * @return array{product: ?Product, ramo_id: ?int}
     */
    private function resolveConsumptionLink(array $row, int $year, int $month): array
    {
        $insurerId = (int) ($row['insurer_id'] ?? 0);
        $from = Carbon::create($year, $month, 1)->startOfMonth();
        $to = $from->copy()->addMonth()->subDay();
        $rate = $row['rate'] ?? null;
        $policy = trim((string) ($row['policy_number'] ?? ''));

        $headers = DesgravamenFeedHeader::query()
            ->where('insurer_id', $insurerId)
            ->where(function ($query) {
                $query->whereNull('tipo_cartera')
                    ->orWhere('tipo_cartera', 'consumo');
            })
            ->whereBetween('desembolso', [$from->toDateString(), $to->toDateString()])
            ->get(['batch_id', 'tasa_seguro']);

        if ($rate !== null && $rate !== '') {
            $expected = number_format((float) $rate, 3, '.', '');
            $headers = $headers->filter(
                fn ($header) => number_format((float) $header->tasa_seguro, 3, '.', '') === $expected
            );
        }

        $batchIds = $headers->pluck('batch_id')->filter()->unique()->values();
        $batchProductIds = [];
        $batchProduct = null;
        if ($batchIds->isNotEmpty()) {
            $batches = ZurichFeedBatch::query()->with('product')->whereIn('id', $batchIds)->get();
            $batchProductIds = $batches->pluck('product_id')->map(
                fn ($id) => $id === null ? null : (int) $id
            )->all();
            $fromBatches = $this->consumptionFromBatches($batchProductIds, $batches->first()?->product, $insurerId, $policy);
            if ($fromBatches['product'] instanceof Product) {
                $batchProduct = $fromBatches['product'];
            } elseif (! $fromBatches['lookup']) {
                return ['product' => null, 'ramo_id' => null];
            }
        }

        if ($batchProduct instanceof Product) {
            return [
                'product' => $batchProduct,
                'ramo_id' => $this->ramoIdFor($batchProduct),
            ];
        }

        $matches = [];
        if ($insurerId > 0 && $policy !== '') {
            $matches = Product::query()
                ->where('insurer_id', $insurerId)
                ->where('policy_number', $policy)
                ->get()
                ->all();
        }

        $product = $this->selectUniquePolicyProduct($matches, $insurerId, $policy);

        return [
            'product' => $product,
            'ramo_id' => $this->ramoIdFor($product),
        ];
    }

    /**
     * @param  list<int|null>  $batchProductIds
     * @return array{product: ?Product, lookup: bool}
     */
    public function consumptionFromBatches(array $batchProductIds, mixed $batchProduct, int $insurerId, string $rowPolicy): array
    {
        $ids = array_values($batchProductIds);
        if ($ids === []) {
            return ['product' => null, 'lookup' => true];
        }

        $nonNull = array_values(array_unique(array_filter($ids, fn ($id) => $id !== null)));
        $hasGap = in_array(null, $ids, true);
        if ($hasGap || count($nonNull) !== 1 || ! $batchProduct instanceof Product) {
            return ['product' => null, 'lookup' => $nonNull === []];
        }

        if ((int) $batchProduct->insurer_id !== $insurerId) {
            return ['product' => null, 'lookup' => false];
        }

        $productPolicy = trim((string) ($batchProduct->policy_number ?? ''));
        $rowPolicy = trim($rowPolicy);
        if ($rowPolicy !== '' && $productPolicy !== '' && $rowPolicy !== $productPolicy) {
            return ['product' => null, 'lookup' => false];
        }

        return ['product' => $batchProduct, 'lookup' => false];
    }

    /**
     * @param  list<Product>  $products
     */
    public function selectUniquePolicyProduct(array $products, int $insurerId, string $policy): ?Product
    {
        $policy = trim($policy);
        $matches = [];
        foreach ($products as $product) {
            if (! $product instanceof Product) {
                continue;
            }
            if ((int) $product->insurer_id !== $insurerId) {
                continue;
            }
            if (trim((string) ($product->policy_number ?? '')) !== $policy || $policy === '') {
                continue;
            }
            $matches[] = $product;
        }

        return count($matches) === 1 ? $matches[0] : null;
    }

    public function ramoIdFor(?Product $product): ?int
    {
        if (! $product instanceof Product || ! $product->ramo_id) {
            return null;
        }

        return (int) $product->ramo_id;
    }

    /**
     * Crea endosos solo con las filas de consumo de este lote.
     * Un archivo hipotecario o inmobiliario no genera endosos de consumo
     * y no modifica los que ya existen.
     *
     * @return array{created: int, kept: int}
     */
    public function generateForBatch(ZurichFeedBatch $batch): array
    {
        $periods = DesgravamenFeedHeader::query()
            ->where('batch_id', $batch->id)
            ->where(function ($query) {
                $query->whereNull('tipo_cartera')
                    ->orWhere('tipo_cartera', 'consumo');
            })
            ->whereNotNull('desembolso')
            ->selectRaw('YEAR(desembolso) as year, MONTH(desembolso) as month')
            ->groupByRaw('YEAR(desembolso), MONTH(desembolso)')
            ->get();

        $created = 0;
        $kept = 0;

        foreach ($periods as $period) {
            $rows = $this->policyRowsForBatch($batch->id, (int) $period->year, (int) $period->month);
            foreach ($rows as $row) {
                $result = $this->storeFromPolicyRow($row, (int) $period->year, (int) $period->month);
                if ($result['created']) {
                    $created++;
                } else {
                    $kept++;
                }
            }
        }

        return ['created' => $created, 'kept' => $kept];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function policyRowsForBatch(int $batchId, int $year, int $month): array
    {
        $from = Carbon::create($year, $month, 1)->startOfMonth();
        $to = $from->copy()->addMonth()->subDay();
        $policyTable = (new DesgravamenPolicyCommission())->getTable();

        $rows = DesgravamenFeedHeader::query()
            ->from('desgravamen_feed_headers as dfh')
            ->where('dfh.batch_id', $batchId)
            ->where(function ($query) {
                $query->whereNull('dfh.tipo_cartera')
                    ->orWhere('dfh.tipo_cartera', 'consumo');
            })
            ->join('proveedores as p', 'p.id', '=', 'dfh.insurer_id')
            ->leftJoin($policyTable.' as dpc', function ($join) {
                $join->on('dpc.rate', '=', DB::raw('TRUNCATE(dfh.tasa_seguro, 3)'))
                    ->whereColumn('dfh.desembolso', '>=', 'dpc.start_date')
                    ->where(function ($query) {
                        $query->whereNull('dpc.end_date')
                            ->orWhereColumn('dfh.desembolso', '<=', 'dpc.end_date');
                    });
            })
            ->where(function ($query) use ($policyTable) {
                $query->whereNull('dpc.id')
                    ->orWhereNotExists(function ($subquery) use ($policyTable) {
                        $subquery->selectRaw('1')
                            ->from($policyTable.' as newer')
                            ->whereColumn('newer.rate', 'dpc.rate')
                            ->whereColumn('newer.start_date', '<=', 'dfh.desembolso')
                            ->where(function ($validity) {
                                $validity->whereNull('newer.end_date')
                                    ->orWhereColumn('newer.end_date', '>=', 'dfh.desembolso');
                            })
                            ->where(function ($priority) {
                                $priority->whereColumn('newer.start_date', '>', 'dpc.start_date')
                                    ->orWhere(function ($sameDate) {
                                        $sameDate->whereColumn('newer.start_date', 'dpc.start_date')
                                            ->whereColumn('newer.id', '>', 'dpc.id');
                                    });
                            });
                    });
            })
            ->whereBetween('dfh.desembolso', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('dfh.insurer_id, p.name as insurer_name, TRUNCATE(dfh.tasa_seguro, 3) as rate, dpc.policy_number, SUM(dfh.capital) as capital, SUM(dfh.seguro) as premium_total')
            ->groupByRaw('dfh.insurer_id, p.name, TRUNCATE(dfh.tasa_seguro, 3), dpc.policy_number')
            ->get();

        return $rows->map(fn ($row) => [
            'insurer_id' => (int) $row->insurer_id,
            'insurer_name' => $row->insurer_name,
            'rate' => $row->rate !== null ? number_format((float) $row->rate, 3, '.', '') : null,
            'policy_number' => $row->policy_number,
            'capital' => round((float) $row->capital, 2),
            'premium_total' => round((float) $row->premium_total, 2),
        ])->all();
    }

    private function logExisting(EndosoContract $contract): void
    {
        Log::info('desgravamen.consumo.endoso.existente', [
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
