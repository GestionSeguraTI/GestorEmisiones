<?php

namespace App\Exports;

use App\Models\CaseModel;
use App\Models\CaseStatus;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;

class CasesExport implements FromView
{
    protected $filters;

    public function __construct($filters = [])
    {
        $this->filters = $filters;
    }

    public function view(): View
    {
        $s = $this->filters['s'] ?? null;
        $ramo = $this->filters['ramo'] ?? null;
        $from = $this->filters['from'] ?? null;
        $to = $this->filters['to'] ?? null;
        $statusId = $this->filters['case_status_id'] ?? null;
        $statusGroup = $this->filters['status_group'] ?? null;

        // === Defaults de fechas (primer día del mes → hoy)
        $from = $from ? Carbon::parse($from) : now()->startOfMonth();
        $to = $to ? Carbon::parse($to) : now()->endOfDay();
        $documentadoOrder = $this->documentadoStatusOrder();
        $overdueCutoff = now()->subDays((int) config('cases.workflow.overdue_days', 30))->startOfDay();

        $q = CaseModel::query()
            ->with([
                'status:id,name,slug,is_final',
                'ramoRef:id,name,slug',
                'ramoType:id,ramo_id,name',
                'client:id,name,phone,email',
                'preNotification:id,occurred_at',
            ])
            ->select(
                'id',
                'ramo_id',
                'ramo_type_id',
                'case_status_id',
                'client_id',
                'assigned_to',
                'taken_at',
                'pre_notification_id',
                'liquidated_at',
                'value_pay',
                'payed_at',
                'created_at'
            )
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->when($ramo, function ($query) use ($ramo) {
                $query->whereHas('ramoRef', function ($w) use ($ramo) {
                    $w->where('slug', $ramo);
                });
            })
            ->when($statusId, fn ($query) => $query->where('case_status_id', $statusId))
            ->when($s, function ($query) use ($s) {
                $query->where(function ($w) use ($s) {
                    $w->where('id', $s)
                        ->orWhereHas('status', fn ($q) => $q->where('name', 'like', "%{$s}%")
                            ->orWhere('slug', 'like', "%{$s}%")
                        );
                });
            });

        $this->applyStatusGroupFilter($q, $statusGroup, $documentadoOrder, $overdueCutoff);

        $items = $q
            ->orderBy('created_at', 'desc')
            ->get();

        return view('exports.cases', [
            'items'  => $items,
            'from'   => $from,
            'to'     => $to,
            'ramo'   => $ramo,
            'search' => $s,
        ]);
    }

    protected function applyStatusGroupFilter($query, $statusGroup, int $documentadoOrder, Carbon $overdueCutoff): void
    {
        if (! $statusGroup) {
            return;
        }

        match ($statusGroup) {
            'closed' => $query->where(function ($q) {
                $this->applyClosedCaseFilter($q);
            }),
            'completed' => $query->where(function ($q) use ($documentadoOrder) {
                $this->applyCompletedCaseFilter($q, $documentadoOrder);
            }),
            'liquidated' => $query->where(function ($q) {
                $q->whereNotNull('liquidated_at')
                    ->whereNotNull('value_pay')
                    ->where('value_pay', '>', 0);
            }),
            'with_followup' => $query->whereHas('caseLogs', function ($q) {
                $q->whereRaw('LOWER(action) = ?', ['follow_up']);
            }),
            'without_followup' => $query->whereDoesntHave('caseLogs', function ($q) {
                $q->whereRaw('LOWER(action) = ?', ['follow_up']);
            }),
            'documented' => $query->whereHas('status', fn ($q) => $q->where('order', '>=', $documentadoOrder)),
            'overdue' => $query
                ->where(function ($q) {
                    $this->applyOpenCaseFilter($q);
                })
                ->whereDate('created_at', '<', $overdueCutoff),
            'in_execution' => $query
                ->where(function ($q) {
                    $this->applyOpenCaseFilter($q);
                })
                ->whereDate('created_at', '>=', $overdueCutoff)
                ->whereHas('status', fn ($q) => $q->where('order', '>=', $documentadoOrder)),
            'pending' => $query
                ->where(function ($q) {
                    $this->applyOpenCaseFilter($q);
                })
                ->whereDate('created_at', '>=', $overdueCutoff)
                ->where(function ($q) use ($documentadoOrder) {
                    $q->whereNull('case_status_id')
                        ->orWhereHas('status', fn ($statusQuery) => $statusQuery->where('order', '<', $documentadoOrder));
                }),
            default => null,
        };
    }

    protected function applyClosedCaseFilter($query): void
    {
        $query->where(function ($q) {
            $q->where(function ($liquidated) {
                $liquidated->whereNotNull('liquidated_at')
                    ->whereNotNull('value_pay')
                    ->where('value_pay', '>', 0);
            })->orWhereNotNull('closed_at')
                ->orWhereHas('status', function ($statusQuery) {
                    $statusQuery->where('is_final', true)
                        ->orWhereIn('slug', ['closed', 'cerrado']);
                });
        });
    }

    protected function applyCompletedCaseFilter($query, ?int $documentadoOrder = null): void
    {
        $query->where(function ($q) {
            $q->where(function ($liquidated) {
                $liquidated->whereNotNull('liquidated_at')
                    ->whereNotNull('value_pay')
                    ->where('value_pay', '>', 0);
            })->orWhereNotNull('closed_at')
                ->orWhereHas('status', function ($statusQuery) {
                    $statusQuery->whereIn('slug', ['closed', 'cerrado', 'liquidado', 'entregado', 'delivered'])
                        ->orWhereRaw(
                            'LOWER(name) IN (?, ?, ?, ?, ?)',
                            ['closed', 'cerrado', 'liquidado', 'entregado', 'delivered']
                        );
                });
        });

        if ($documentadoOrder && $documentadoOrder !== PHP_INT_MAX) {
            $query->whereHas('status', fn ($statusQuery) => $statusQuery->where('order', '>=', $documentadoOrder));
        }
    }

    protected function applyOpenCaseFilter($query): void
    {
        $query->whereNull('closed_at')
            ->where(function ($liquidated) {
                $liquidated->whereNull('liquidated_at')
                    ->orWhereNull('value_pay')
                    ->orWhere('value_pay', '<=', 0);
            })
            ->whereDoesntHave('status', function ($statusQuery) {
                $statusQuery->where('is_final', true)
                    ->orWhereIn('slug', ['closed', 'cerrado']);
            });
    }

    protected function documentadoStatusOrder(): int
    {
        return (int) (
            CaseStatus::query()
                ->where('slug', 'documentado')
                ->orWhereRaw('LOWER(name) = ?', ['documentado'])
                ->value('order')
            ?? PHP_INT_MAX
        );
    }
}
