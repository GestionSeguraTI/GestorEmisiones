<?php

namespace App\Http\Controllers;

use App\Models\DesgravamenFeedHeader;
use App\Models\DesgravamenPolicyCommission;
use App\Models\Product\Product;
use App\Services\Desgravamen\DesgravamenEndosoService;
use App\Services\Desgravamen\DesgravamenFeedUploadService;
use App\Services\Desgravamen\HipotecarioEndosoService;
use App\Services\InsurerService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ZurichFeedController extends Controller
{
    public function index(Request $request, InsurerService $insurers): Response
    {
        $providers = $insurers->all();
        $insurerId = $request->integer('insurer_id') ?: null;
        $tab = $request->query('tab') === 'reconciliation' ? 'reconciliation' : 'upload';

        $periodQuery = $this->consumptionHeaders()
            ->whereNotNull('dfh.desembolso')
            ->when($insurerId, fn ($query) => $query->where('dfh.insurer_id', $insurerId))
            ->selectRaw('YEAR(dfh.desembolso) as year, MONTH(dfh.desembolso) as month')
            ->groupByRaw('YEAR(dfh.desembolso), MONTH(dfh.desembolso)')
            ->orderByDesc('year')
            ->orderByDesc('month');

        $periods = $periodQuery->get()
            ->map(fn ($period) => [
                'year' => (int) $period->year,
                'month' => (int) $period->month,
            ])
            ->values();

        $requestedYear = $request->integer('year') ?: null;
        $requestedMonth = $request->integer('month') ?: null;
        $selectedPeriod = $periods->first(fn ($period) =>
            $period['year'] === $requestedYear && $period['month'] === $requestedMonth
        ) ?? $periods->first();

        $year = $selectedPeriod['year'] ?? null;
        $month = $selectedPeriod['month'] ?? null;
        $months = $periods->filter(fn ($period) => $period['year'] === $year)->values();

        return Inertia::render('Desgravamen/Zurich/Feed/Index', [
            'providers' => $providers,
            'filters' => [
                'tab' => $tab,
                'insurer_id' => $insurerId,
                'year' => $year,
                'month' => $month,
            ],
            'periods' => $periods,
            'months' => $months,
            'fileRows' => $tab === 'reconciliation' && $year && $month
                ? $this->fileRows($insurerId, $year, $month)
                : [],
            'policyRows' => $tab === 'reconciliation' && $year && $month
                ? $this->policyRows($insurerId, $year, $month)
                : [],
            'massiveProducts' => $this->massiveProducts(),
            'canGenerateEndosos' => (bool) $request->user()?->can('endosos.update'),
        ]);
    }

    public function store(Request $request, DesgravamenFeedUploadService $uploadService): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
            'insurer_id' => ['required', 'integer'],
            'product_id' => ['required', 'integer'],
        ], [
            'file.required' => 'Seleccione un archivo Excel.',
            'file.mimes' => 'Solo se permiten archivos Excel (.xlsx, .xls).',
            'file.max' => 'El archivo supera 10 MB. Divídalo en partes e intente de nuevo.',
            'file.uploaded' => 'No se pudo subir el archivo. Revise el tamaño (máx. 10 MB) o el límite del servidor.',
            'product_id.required' => 'Seleccione un producto habilitado para la carga masiva.',
            'product_id.integer' => 'Seleccione un producto habilitado para la carga masiva.',
        ]);

        $this->assertMassiveProduct((int) $data['product_id'], (int) $data['insurer_id']);

        $batch = $uploadService->store(
            $data['file'],
            (int) $data['insurer_id'],
            $request->user()?->id,
            (int) $data['product_id']
        );

        return back()->with($this->uploadFlash($batch->fresh()));
    }

    /**
     * @return array<string, string>
     */
    private function uploadFlash(\App\Models\ZurichFeedBatch $batch): array
    {
        if ($batch->status === 'failed') {
            return ['error' => 'No se pudo procesar el archivo. '.$batch->last_error];
        }

        if ($batch->status === 'queued') {
            return ['success' => 'El archivo quedó en cola. El endoso de preproducción se creará al terminar el proceso.'];
        }

        $counts = \Illuminate\Support\Facades\DB::table('desgravamen_feed_headers')
            ->where('batch_id', $batch->id)
            ->selectRaw("SUM(CASE WHEN tipo_cartera = 'hipotecario' THEN 1 ELSE 0 END) as hipotecario")
            ->selectRaw("SUM(CASE WHEN tipo_cartera IS NULL OR tipo_cartera = 'consumo' THEN 1 ELSE 0 END) as consumo")
            ->first();

        $consumo = (int) ($counts->consumo ?? 0);
        $hipotecario = (int) ($counts->hipotecario ?? 0);

        if ($hipotecario > 0 && $consumo === 0) {
            return ['success' => $this->hipotecarioFlash($batch, $hipotecario)];
        }

        if ($consumo > 0 && $hipotecario > 0) {
            return ['success' => "Se procesaron {$consumo} filas de consumo y {$hipotecario} filas hipotecarias o inmobiliarias. ".$this->hipotecarioOutcome($batch)];
        }

        if ($consumo > 0) {
            return ['success' => "Se procesaron {$consumo} filas de consumo. El endoso quedó en Operaciones → Endosos. Si el código ya existía, se conservaron sus datos, las revisiones manuales y el estado de envío. Revíselo allí; esta carga no lo actualizó."];
        }

        return ['error' => 'El archivo se guardó, pero no se encontraron filas de consumo ni hipotecarias.'];
    }

    private function hipotecarioFlash(\App\Models\ZurichFeedBatch $batch, int $rows): string
    {
        return "Se procesaron {$rows} filas hipotecarias o inmobiliarias. ".$this->hipotecarioOutcome($batch);
    }

    private function hipotecarioOutcome(\App\Models\ZurichFeedBatch $batch): string
    {
        $result = HipotecarioEndosoService::$results[$batch->id] ?? null;
        $code = is_array($result) ? (string) ($result['code'] ?? '') : '';
        $productNote = '';
        if (is_array($result) && array_key_exists('product_attached', $result)) {
            $productNote = ! empty($result['product_attached'])
                ? ' Quedó vinculado al producto hipotecario seleccionado.'
                : ' El producto seleccionado no corresponde a cartera hipotecaria o inmobiliaria de esta aseguradora, así que no se vinculó.';
        }

        if (is_array($result) && ! empty($result['refreshed']) && $code !== '') {
            $change = ! empty($result['changed'])
                ? 'se actualizó con la nueva carga'
                : 'no cambió de importes';

            return "El endoso {$code} {$change} y quedó primero en Operaciones → Endosos.".$productNote;
        }

        if (is_array($result) && ! empty($result['kept']) && $code !== '') {
            return "El endoso {$code} ya fue aceptado por Odoo. No se modificó.".$productNote;
        }

        if (is_array($result) && ! empty($result['created']) && $code !== '') {
            return "Se generó el endoso {$code} en Operaciones → Endosos.".$productNote;
        }

        return 'El endoso de preproducción quedó en Operaciones → Endosos. Si el código ya existía, se conservaron sus datos y su estado de envío. Revíselo allí; esta recarga no lo actualizó.';
    }

    public function generateEndosos(Request $request, DesgravamenEndosoService $endosoService): RedirectResponse
    {
        $data = $request->validate([
            'insurer_id' => ['nullable', 'integer'],
            'year' => ['required', 'integer', 'min:2000', 'max:2200'],
            'month' => ['required', 'integer', 'between:1,12'],
            'row_keys' => ['required', 'array', 'min:1'],
            'row_keys.*' => ['required', 'string', 'max:255'],
        ]);

        $rows = collect($this->policyRows(
            isset($data['insurer_id']) ? (int) $data['insurer_id'] : null,
            (int) $data['year'],
            (int) $data['month']
        ))->keyBy('row_key');

        $created = 0;
        $kept = 0;
        $missing = [];

        foreach (array_unique($data['row_keys']) as $rowKey) {
            $row = $rows->get($rowKey);

            if (! $row) {
                $missing[] = $rowKey;
                continue;
            }

            $result = $endosoService->storeFromPolicyRow($row, (int) $data['year'], (int) $data['month']);
            if ($result['created']) {
                $created++;
            } else {
                $kept++;
            }
        }

        $message = $created.' endoso(s) creado(s).';

        if ($kept > 0) {
            $message .= ' '.$kept.' ya existía(n): se conservaron sus datos y su estado de envío. Revíselos en Operaciones → Endosos; esta carga no los actualizó.';
        }

        if ($missing) {
            $message .= ' No se encontraron '.count($missing).' fila(s) seleccionada(s).';
        }

        return back()->with('success', $message);
    }

    /**
     * @return array<int, array{id: int, insurer_id: int|null, name: string, policy_number: string|null}>
     */
    private function massiveProducts(): array
    {
        return Product::query()
            ->where('status', true)
            ->where('is_masive_card', true)
            ->orderBy('name')
            ->get(['id', 'insurer_id', 'name', 'policy_number'])
            ->map(fn (Product $product) => [
                'id' => (int) $product->id,
                'insurer_id' => $product->insurer_id !== null ? (int) $product->insurer_id : null,
                'name' => $product->name,
                'policy_number' => $product->policy_number,
            ])
            ->all();
    }

    private function assertMassiveProduct(int $productId, int $insurerId): void
    {
        $product = Product::query()->find($productId);

        if ($product
            && (int) $product->insurer_id === $insurerId
            && $product->status
            && $product->is_masive_card) {
            return;
        }

        throw ValidationException::withMessages([
            'product_id' => 'Seleccione un producto activo de la aseguradora, habilitado para carga masiva.',
        ]);
    }

    private function consumptionHeaders()
    {
        return DesgravamenFeedHeader::query()
            ->from('desgravamen_feed_headers as dfh')
            ->where(function ($query) {
                $query->whereNull('dfh.tipo_cartera')
                    ->orWhere('dfh.tipo_cartera', 'consumo');
            });
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function periodRange(int $year, int $month): array
    {
        $from = Carbon::create($year, $month, 1)->startOfMonth();

        return [$from, $from->copy()->addMonth()];
    }

    /**
     * @return array<int, array{insurer_name: string, file: string, capital: float, premium_total: float}>
     */
    private function fileRows(?int $insurerId, int $year, int $month): array
    {
        [$from, $to] = $this->periodRange($year, $month);

        $rows = $this->consumptionHeaders()
            ->join('proveedores as p', 'p.id', '=', 'dfh.insurer_id')
            ->join('zurich_feed_batches as zfb', 'zfb.id', '=', 'dfh.batch_id')
            ->whereBetween('dfh.desembolso', [$from->toDateString(), $to->copy()->subDay()->toDateString()])
            ->when($insurerId, fn ($query) => $query->where('dfh.insurer_id', $insurerId))
            ->selectRaw('p.name as insurer_name, zfb.original_filename, SUM(dfh.capital) as capital, SUM(dfh.seguro) as premium_total')
            ->groupBy('p.name', 'zfb.original_filename')
            ->orderBy('p.name')
            ->orderBy('zfb.original_filename')
            ->get();

        return $rows
            ->groupBy(fn ($row) => $row->insurer_name.'|'.$this->logicalFilename($row->original_filename))
            ->map(function (Collection $group) {
                $first = $group->first();

                return [
                    'insurer_name' => $first->insurer_name,
                    'file' => $this->logicalFilename($first->original_filename),
                    'capital' => round((float) $group->sum('capital'), 2),
                    'premium_total' => round((float) $group->sum('premium_total'), 2),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function policyRows(?int $insurerId, int $year, int $month): array
    {
        [$from, $to] = $this->periodRange($year, $month);
        $policyTable = (new DesgravamenPolicyCommission())->getTable();

        $rows = $this->consumptionHeaders()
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
            ->whereBetween('dfh.desembolso', [$from->toDateString(), $to->copy()->subDay()->toDateString()])
            ->when($insurerId, fn ($query) => $query->where('dfh.insurer_id', $insurerId))
            ->selectRaw('dfh.insurer_id, p.name as insurer_name, TRUNCATE(dfh.tasa_seguro, 3) as rate, dpc.policy_number, SUM(dfh.capital) as capital, SUM(dfh.seguro) as premium_total')
            ->groupByRaw('dfh.insurer_id, p.name, TRUNCATE(dfh.tasa_seguro, 3), dpc.policy_number')
            ->orderBy('dpc.policy_number')
            ->orderBy('rate')
            ->get();

        return $rows->map(fn ($row) => [
            'insurer_id' => (int) $row->insurer_id,
            'insurer_name' => $row->insurer_name,
            'period' => sprintf('%04d-%02d', $year, $month),
            'rate' => $row->rate !== null ? number_format((float) $row->rate, 3, '.', '') : null,
            'policy_number' => $row->policy_number,
            'capital' => round((float) $row->capital, 2),
            'premium_net' => $this->consumptionNetPremium((float) $row->premium_total),
            'premium_total' => round((float) $row->premium_total, 2),
            'row_key' => implode('|', [
                (int) $row->insurer_id,
                sprintf('%04d-%02d', $year, $month),
                $row->rate !== null ? number_format((float) $row->rate, 3, '.', '') : '0.000',
                $row->policy_number ?: 'SINPOLIZA',
            ]),
        ])->all();
    }

    private function consumptionNetPremium(float $premiumTotal): float
    {
        $divisor = (float) config('desgravamen.consumo.premium_divisor', 1.04);

        return $divisor > 0 ? round($premiumTotal / $divisor, 2) : 0.0;
    }

    private function logicalFilename(?string $filename): string
    {
        $filename = (string) $filename;

        return preg_replace('/_[0-9]{3}(?=\.(?:xlsx|xls)$)/i', '', $filename) ?: $filename;
    }
}
