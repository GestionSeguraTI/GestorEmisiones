<?php

return [
    'kpis' => [
        'documented_meta' => (float) env('CASES_KPI_DOCUMENTED_META', 95),
        'liquidated_meta' => (float) env('CASES_KPI_LIQUIDATED_META', 85),
        'follow_up_meta' => (float) env('CASES_KPI_FOLLOW_UP_META', 90),
    ],
    'workflow' => [
        'overdue_days' => (int) env('CASES_WORKFLOW_OVERDUE_DAYS', 30),
    ],
];
