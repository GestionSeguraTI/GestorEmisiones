<?php

namespace App\Services;

use App\Models\CaseStatus;
use Illuminate\Database\Eloquent\Builder;

class CaseDashboardKpiService
{
    public function executiveKpis(Builder $baseCases): array
    {
        $documentedMeta = (float) config('cases.kpis.documented_meta', 95);
        $completedMeta = (float) config('cases.kpis.liquidated_meta', 85);
        $followUpMeta = (float) config('cases.kpis.follow_up_meta', 90);

        $documentedStatus = $this->findStatus('documentado', 'documentado');
        $documentedOrder = $documentedStatus ? (int) $documentedStatus->order : null;

        $documentedExpr = $documentedOrder !== null
            ? "COALESCE(cs.`order`, 0) >= {$documentedOrder}"
            : '0 = 1';
        $completedExpr = $this->completedCaseSql();
        $followUpExpr = $this->followUpCaseSql();
        $completedDocumentedExpr = "({$documentedExpr} AND {$completedExpr})";

        $summary = (clone $baseCases)
            ->selectRaw('COUNT(*) as total_notificaciones')
            ->selectRaw("SUM(CASE WHEN {$documentedExpr} THEN 1 ELSE 0 END) as total_documentados")
            ->selectRaw("SUM(CASE WHEN {$completedDocumentedExpr} THEN 1 ELSE 0 END) as total_finalizados_documentados")
            ->selectRaw("SUM(CASE WHEN {$followUpExpr} THEN 1 ELSE 0 END) as total_con_seguimiento")
            ->first();

        $totalNotifications = (int) ($summary->total_notificaciones ?? 0);
        $totalDocumented = (int) ($summary->total_documentados ?? 0);
        $totalCompleted = (int) ($summary->total_finalizados_documentados ?? 0);
        $totalWithFollowUp = (int) ($summary->total_con_seguimiento ?? 0);
        $totalWithoutFollowUp = max($totalNotifications - $totalWithFollowUp, 0);
        $totalPendingCompletion = max($totalDocumented - $totalCompleted, 0);

        $documentedRate = $this->safeRate($totalDocumented, $totalNotifications);
        $completedRate = $this->safeRate($totalCompleted, $totalDocumented);
        $followUpRate = $this->safeRate($totalWithFollowUp, $totalNotifications);

        return [
            'documented_vs_notifications' => [
                'total_notificaciones'     => $totalNotifications,
                'total_documentados'       => $totalDocumented,
                'porcentaje_documentados'  => $documentedRate,
                'meta'                     => $documentedMeta,
                'cumple_meta'              => $documentedRate >= $documentedMeta,
                'reference_status'         => $documentedStatus?->only(['id', 'name', 'slug', 'order']),
            ],
            'completed_vs_documented' => [
                'total_documentados'          => $totalDocumented,
                'total_finalizados'           => $totalCompleted,
                'total_pendientes_cierre'     => $totalPendingCompletion,
                'porcentaje_finalizados'      => $completedRate,
                'meta'                        => $completedMeta,
                'cumple_meta'                 => $completedRate >= $completedMeta,
                'reference_statuses'       => [
                    'documentado' => $documentedStatus?->only(['id', 'name', 'slug', 'order']),
                    'incluidos'   => ['cerrado', 'liquidado', 'entregado'],
                ],
            ],
            'follow_up_vs_registered' => [
                'total_registrados'            => $totalNotifications,
                'total_con_seguimiento'        => $totalWithFollowUp,
                'total_sin_seguimiento'        => $totalWithoutFollowUp,
                'porcentaje_con_seguimiento'   => $followUpRate,
                'meta'                         => $followUpMeta,
                'cumple_meta'                  => $followUpRate >= $followUpMeta,
            ],
        ];
    }

    public function workflowOverview(Builder $baseCases): array
    {
        $documentedStatus = $this->findStatus('documentado', 'documentado');
        $documentedOrder = $documentedStatus ? (int) $documentedStatus->order : PHP_INT_MAX;
        $overdueDays = (int) config('cases.workflow.overdue_days', 30);

        $closedExpr = $this->closedCaseSql();
        $overdueExpr = $this->overdueCaseSql($overdueDays, $closedExpr);
        $executionExpr = $this->inExecutionCaseSql($documentedOrder, $closedExpr, $overdueExpr);
        $pendingExpr = $this->pendingCaseSql($documentedOrder, $closedExpr, $overdueExpr);

        $summary = (clone $baseCases)
            ->selectRaw('COUNT(*) as total_cases')
            ->selectRaw("SUM(CASE WHEN {$closedExpr} THEN 1 ELSE 0 END) as closed_cases")
            ->selectRaw("SUM(CASE WHEN {$overdueExpr} THEN 1 ELSE 0 END) as overdue_cases")
            ->selectRaw("SUM(CASE WHEN {$executionExpr} THEN 1 ELSE 0 END) as in_execution_cases")
            ->selectRaw("SUM(CASE WHEN {$pendingExpr} THEN 1 ELSE 0 END) as pending_cases")
            ->selectRaw("AVG(CASE WHEN NOT ({$closedExpr}) THEN DATEDIFF(NOW(), cases.created_at) END) as avg_open_days")
            ->first();

        $totalCases = (int) ($summary->total_cases ?? 0);
        $closedCases = (int) ($summary->closed_cases ?? 0);
        $overdueCases = (int) ($summary->overdue_cases ?? 0);
        $inExecutionCases = (int) ($summary->in_execution_cases ?? 0);
        $pendingCases = (int) ($summary->pending_cases ?? 0);

        $topOpenStatuses = (clone $baseCases)
            ->whereRaw("NOT ({$closedExpr})")
            ->selectRaw('cs.id as id, cs.name as name, cs.slug as slug, COUNT(*) as value')
            ->groupBy('cs.id', 'cs.name', 'cs.slug')
            ->orderByDesc('value')
            ->limit(3)
            ->get()
            ->map(fn ($row) => [
                'id'    => $row->id,
                'name'  => $row->name ?? 'Sin estado',
                'slug'  => $row->slug,
                'value' => (int) $row->value,
            ])
            ->values()
            ->all();

        return [
            'cards' => [
                'total' => $this->buildWorkflowCard('Total', 'total', $totalCases, $totalCases),
                'closed' => $this->buildWorkflowCard('Cerrados', 'closed', $closedCases, $totalCases),
                'overdue' => $this->buildWorkflowCard('Atrasados', 'overdue', $overdueCases, $totalCases),
                'in_execution' => $this->buildWorkflowCard('En ejecucion', 'in_execution', $inExecutionCases, $totalCases),
                'pending' => $this->buildWorkflowCard('Pendientes', 'pending', $pendingCases, $totalCases),
            ],
            'bar' => [
                ['key' => 'closed', 'label' => 'Cerrados', 'value' => $closedCases],
                ['key' => 'overdue', 'label' => 'Atrasados', 'value' => $overdueCases],
                ['key' => 'in_execution', 'label' => 'En ejecucion', 'value' => $inExecutionCases],
                ['key' => 'pending', 'label' => 'Pendientes', 'value' => $pendingCases],
            ],
            'alerts' => [
                'overdue_cases'    => $overdueCases,
                'overdue_days'     => $overdueDays,
                'avg_open_days'    => round((float) ($summary->avg_open_days ?? 0), 1),
                'top_open_statuses'=> $topOpenStatuses,
                'closed_rate'      => $this->safeRate($closedCases, $totalCases),
            ],
            'reference' => [
                'documentado_order' => $documentedStatus?->order,
            ],
        ];
    }

    protected function findStatus(string $slug, string $name): ?CaseStatus
    {
        return CaseStatus::query()
            ->where(function ($query) use ($slug, $name) {
                $query->where('slug', $slug)
                    ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($name)]);
            })
            ->first();
    }

    protected function liquidatedCaseSql(): string
    {
        return '(cases.liquidated_at IS NOT NULL AND cases.value_pay IS NOT NULL AND cases.value_pay > 0)';
    }

    protected function completedCaseSql(): string
    {
        $liquidatedCaseSql = $this->liquidatedCaseSql();

        return "({$liquidatedCaseSql}
            OR cases.closed_at IS NOT NULL
            OR LOWER(COALESCE(cs.slug, '')) IN ('closed', 'cerrado', 'liquidado', 'entregado', 'delivered')
            OR LOWER(COALESCE(cs.name, '')) IN ('closed', 'cerrado', 'liquidado', 'entregado', 'delivered'))";
    }

    protected function followUpCaseSql(): string
    {
        return "EXISTS (
            SELECT 1
            FROM case_logs
            WHERE case_logs.case_id = cases.id
              AND LOWER(COALESCE(case_logs.action, '')) = 'follow_up'
        )";
    }

    public function closedCaseSql(): string
    {
        $liquidatedCaseSql = $this->liquidatedCaseSql();

        return "({$liquidatedCaseSql} OR cases.closed_at IS NOT NULL OR cs.is_final = 1 OR LOWER(COALESCE(cs.slug, '')) IN ('closed', 'cerrado'))";
    }

    public function overdueCaseSql(int $overdueDays, ?string $closedExpr = null): string
    {
        $closedExpr ??= $this->closedCaseSql();

        return "(NOT ({$closedExpr}) AND cases.created_at < DATE_SUB(NOW(), INTERVAL {$overdueDays} DAY))";
    }

    public function inExecutionCaseSql(int $documentedOrder, ?string $closedExpr = null, ?string $overdueExpr = null): string
    {
        $closedExpr ??= $this->closedCaseSql();
        $overdueExpr ??= $this->overdueCaseSql((int) config('cases.workflow.overdue_days', 30), $closedExpr);

        return "(NOT ({$closedExpr}) AND NOT ({$overdueExpr}) AND COALESCE(cs.`order`, 0) >= {$documentedOrder})";
    }

    public function pendingCaseSql(int $documentedOrder, ?string $closedExpr = null, ?string $overdueExpr = null): string
    {
        $closedExpr ??= $this->closedCaseSql();
        $overdueExpr ??= $this->overdueCaseSql((int) config('cases.workflow.overdue_days', 30), $closedExpr);

        return "(NOT ({$closedExpr}) AND NOT ({$overdueExpr}) AND (cs.`order` IS NULL OR cs.`order` < {$documentedOrder}))";
    }

    protected function safeRate(int $numerator, int $denominator): float
    {
        if ($denominator <= 0) {
            return 0.0;
        }

        return round(($numerator / $denominator) * 100, 2);
    }

    protected function emptyDocumentedKpi(float $meta): array
    {
        return [
            'total_notificaciones'    => 0,
            'total_documentados'      => 0,
            'porcentaje_documentados' => 0.0,
            'meta'                    => $meta,
            'cumple_meta'             => false,
            'reference_status'        => null,
        ];
    }

    protected function emptyCompletedKpi(float $meta): array
    {
        return [
            'total_documentados'         => 0,
            'total_finalizados'          => 0,
            'total_pendientes_cierre'    => 0,
            'porcentaje_finalizados'     => 0.0,
            'meta'                       => $meta,
            'cumple_meta'                => false,
            'reference_statuses'         => [
                'documentado' => null,
                'incluidos'   => ['cerrado', 'liquidado', 'entregado'],
            ],
        ];
    }

    protected function emptyFollowUpKpi(float $meta): array
    {
        return [
            'total_registrados'          => 0,
            'total_con_seguimiento'      => 0,
            'total_sin_seguimiento'      => 0,
            'porcentaje_con_seguimiento' => 0.0,
            'meta'                       => $meta,
            'cumple_meta'                => false,
        ];
    }

    protected function buildWorkflowCard(string $label, string $key, int $value, int $total): array
    {
        return [
            'key'        => $key,
            'label'      => $label,
            'value'      => $value,
            'percentage' => $this->safeRate($value, $total),
        ];
    }
}
