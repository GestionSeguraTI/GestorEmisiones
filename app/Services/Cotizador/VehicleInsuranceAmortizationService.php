<?php

namespace App\Services\Cotizador;

use App\Models\CrediVehiculos\Quotation;
use App\Models\Vehicles\VehVehicle;
use App\Models\Vehicles\VehVehicleState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VehicleInsuranceAmortizationService
{
    public function calculateFromInput(
        Quotation $quotation,
        array $vehicleInput,
        array $creditInput,
        string $mode = 'annual',
    ): array
    {
        $vehicle = new VehVehicle($vehicleInput);
        $connection = $quotation->getConnectionName() ?? 'mysql';
        $vehicle->setConnection($connection);
        $vehicle->vehicle_state_id = $vehicle->is_new ? 1 : 2;
        $vehicle->setRelation('vehicleState', VehVehicleState::on($connection)->find($vehicle->vehicle_state_id));
        $vehicle->setRelation('accessories', collect($vehicleInput['accessories'] ?? []));

        $previewQuotation = clone $quotation;
        $previewQuotation->setRelation('vehicle', $vehicle);
        $previewQuotation->setAttribute('insurance_type_id', $creditInput['insurance_type_id'] ?? null);
        $previewQuotation->setAttribute('plan_id', $creditInput['plan_id'] ?? null);
        $previewQuotation->setAttribute('credit_term_years', $creditInput['credit_term_years'] ?? null);
        $previewQuotation->setAttribute('first_payment_date', $creditInput['first_payment_date'] ?? null);

        return $this->calculate($previewQuotation, $mode);

    }

    public function calculate(Quotation $quotation, string $mode = 'annual'): array
    {
        if (! in_array($mode, ['annual', 'monthly'], true)) {
            throw ValidationException::withMessages(['calculation_mode' => 'El modo de cálculo no es válido.']);
        }
        $quotation->loadMissing(['vehicle', 'product.plans', 'vehicle.vehicleState', 'vehicle.accessories']);
        $vehicle = $quotation->vehicle;
        $plan = $quotation->plan_id ? $quotation->product?->plans->firstWhere('id', $quotation->plan_id) : null;
        $state = $vehicle?->vehicleState;
        $term = (int) $quotation->credit_term_years;
        $accessoryTotal = $vehicle?->accessories?->sum(fn ($accessory) => (float) data_get($accessory, 'value')) ?? 0;
        $initial = (float) ($vehicle?->commercial_value ?? 0) + $accessoryTotal;
        $vehicleValue =  (float) ($vehicle?->commercial_value ?? 0);

        $this->requireValue($vehicle !== null && $state !== null, 'vehicle', 'El vehículo y su estado son obligatorios.');
        $this->requireValue($plan !== null, 'plan_id', 'El plan de seguro es obligatorio.');
        $this->requireValue($term >= 1 && $term <= 6, 'credit.credit_term_years', 'El plazo debe estar entre 1 y 6 años.');
        $this->requireValue($initial > 0, 'vehicle.commercial_value', 'El valor casco debe ser mayor que cero.');
        $this->requireValue($quotation->first_payment_date !== null, 'credit.first_payment_date', 'La fecha del primer pago es obligatoria.');

        $rangeQuery = $plan->insuredAmountRanges()
            ->where('pro_insurance_type_id', $quotation->insurance_type_id)
            ->where('status', true)
            ->where(function ($query) use ($vehicleValue) {
                $query->whereNull('min_amount')->orWhere('min_amount', '<=', $vehicleValue);
            })
            ->where(function ($query) use ($vehicleValue) {
                $query->whereNull('max_amount')->orWhere('max_amount', '>=', $vehicleValue);
            });

        $ranges = $rangeQuery->get();


        
        $this->requireValue($ranges->count() === 1, 'insured_amount_range_id', 'Debe existir exactamente un rango de suma asegurada aplicable.');
        $range = $ranges->first();
        $netRate = (float) $range->net_rate;
        $this->requireValue($netRate > 0, 'net_rate', 'El rango no tiene una tasa neta válida.');

        $depreciations = $state->depreciations()->where('status', true)->whereBetween('year_number', [1, $term])->get()->keyBy('year_number');
        $this->requireValue($depreciations->count() === $term, 'depreciations', 'No existen depreciaciones para todos los años del plazo.');
        $config = config('credivehiculos.insurance_calculation', []);
        foreach (['farmer_insurance_rate', 'superintendency_rate', 'vat_rate'] as $key) {
            $this->requireValue(array_key_exists($key, $config), $key, "Falta el parámetro {$key} en configuración.");
        }

        $rows = [];
        $firstPayment = Carbon::parse($quotation->first_payment_date);
        for ($year = 1; $year <= $term; $year++) {
            $depreciation = $depreciations->get($year);
            $insured = $initial * (float) $depreciation->factor;
            $base = $insured * ($netRate / 100);
            $net = $base;
            $admission = $quotation->product->admissionRights()
                ->where('status', true)
                ->where('minimum_net_premium', '<=', $net)
                ->where(fn ($query) => $query->whereNull('maximum_net_premium')->orWhere('maximum_net_premium', '>=', $net))
                ->get();
            $this->requireValue($admission->count() === 1, 'admission_right', 'Debe existir exactamente un derecho de admisión aplicable.');
            $right = $admission->first();
            $farmer = $net * (float) $config['farmer_insurance_rate'];
            $super = $net * (float) $config['superintendency_rate'];
            $subtotal = $net + $farmer + $super + (float) $right->amount;
            $vat = $subtotal * (float) $config['vat_rate'];
            $total = round($subtotal + $vat, 2);
            $installment = round($total / 12, 2);
            $dates = $this->paymentDates($firstPayment, $year);
            foreach ($dates as $index => $date) {
                if ($mode === 'annual' && $index > 0) {
                    continue;
                }

                $monthlyInstallment = $index === 11
                    ? round($total - ($installment * 11), 2)
                    : $installment;

                
                $rows[] = [
                    'year_number' => $year,
                    'installment_number' => $mode === 'annual'
                        ? $year
                        : (($year - 1) * 12) + $index + 1,
                    'payment_date' => $date->toDateString(), 'depreciation_id' => $depreciation->id,
                    'depreciation_factor' => $depreciation->factor, 'depreciation_percentage' => $depreciation->percentage,
                    'insured_amount' => round($insured, 2), 'net_rate' => $netRate, 'base_net_premium' => round($base, 2),
                    'net_premium' => round($net, 2), 'farmer_insurance_amount' => round($farmer, 2),
                    'superintendency_amount' => round($super, 2), 'admission_right_id' => $right->id,
                    'admission_right_amount' => round((float) $right->amount, 2), 'subtotal_before_vat' => round($subtotal, 2),
                    'vat_rate' => $config['vat_rate'], 'vat_amount' => round($vat, 2), 'total_premium' => $total,
                    'monthly_installment' => $monthlyInstallment,
                ];
                
            }
            
        }

        return ['mode' => $mode, 'quotation_id' => $quotation->id, 'insured_amount_range_id' => $range->id, 'initial_insured_amount' => round($initial, 2), 'net_rate' => $netRate, 'years' => $rows];
    }

    public function persist(Quotation $quotation, string $mode = 'monthly'): array
    {
        $result = $this->calculate($quotation, $mode);
        $connection = $quotation->getConnectionName() ?? 'mysql';
        DB::connection($connection)->transaction(function () use ($quotation, $result): void {
            $quotation->update([
                'vehicle_state_id' => $quotation->vehicle->vehicle_state_id,
                'plan_id' => $quotation->plan_id,
                'insured_amount_range_id' => $result['insured_amount_range_id'],
                'initial_insured_amount' => $result['initial_insured_amount'],
                'net_rate' => $result['net_rate'],
                'farmer_insurance_rate' => config('credivehiculos.insurance_calculation.farmer_insurance_rate'),
                'superintendency_rate' => config('credivehiculos.insurance_calculation.superintendency_rate'),
                'vat_rate' => config('credivehiculos.insurance_calculation.vat_rate'),
                'loss_of_profit_amount' => 0,
                'calculation_mode' => $result['mode'],
                'calculated_at' => now(),
            ]);
            $quotation->amortizations()->delete();
            $quotation->amortizations()->createMany($result['years']);
        });
        return $result;
    }

    private function rangeId(Quotation $quotation): int
    {
        $quotation->loadMissing('vehicle.accessories');

        $accessoryTotal = $quotation->vehicle->accessories
            ->sum(fn ($accessory) => (float) data_get($accessory, 'value'));
        $initial = (float) $quotation->vehicle->commercial_value + $accessoryTotal;

        return (int) $quotation->plan->insuredAmountRanges()
            ->where('pro_insurance_type_id', $quotation->insurance_type_id)
            ->where('status', true)
            ->where('min_amount', '<=', $initial)
            ->where(fn ($q) => $q->whereNull('max_amount')->orWhere('max_amount', '>=', $initial))
            ->value('id');
    }

    private function paymentDates(Carbon $firstPayment, int $year): array
    {
        $dates = [];
        for ($month = 0; $month < 12; $month++) {
            $dates[] = $firstPayment->copy()->addMonthsNoOverflow((($year - 1) * 12) + $month)->endOfMonth()->day($firstPayment->day > $firstPayment->copy()->addMonthsNoOverflow((($year - 1) * 12) + $month)->daysInMonth ? $firstPayment->copy()->addMonthsNoOverflow((($year - 1) * 12) + $month)->daysInMonth : $firstPayment->day);
        }
        return $dates;
    }

    private function requireValue(bool $condition, string $key, string $message): void
    {
        if (! $condition) throw ValidationException::withMessages([$key => $message]);
    }
}
