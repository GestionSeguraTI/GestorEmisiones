<?php

return [
    'powerbi' => [
        'hall_bancario_bda' => [
            'title' => 'Cumplimiento Hall Bancario BDA',
            'embedUrl' => 'https://app.powerbi.com/view?r=eyJrIjoiMDRhMTc3ZTMtY2E5Ny00MWY5LWE0NmUtNjJiNjRmNDMxZGU4IiwidCI6ImI3Zjk3MjU3LWY2ZjctNDMyOS05NTZjLTJmZDJiODk0YTMwOSJ9',
            'permission' => 'reportes.view.hall_bancario_bda',
        ],
        'hall_bancario' => [
            'title' => 'Cumplimiento Hall Bancario',
            'embedUrl' => 'https://app.powerbi.com/view?r=eyJrIjoiMmU3ZGRlMDItM2UzOS00MTBmLTg3YjctMTAyZGE4ZGJjNmY3IiwidCI6ImI3Zjk3MjU3LWY2ZjctNDMyOS05NTZjLTJmZDJiODk0YTMwOSJ9', 
            'permission' => 'reportes.view.hall_bancario',
        ],
        'cumplimiento_promotoria' => [
            'title' => 'Cumplimiento Promotoría',
            'embedUrl' => 'https://app.powerbi.com/view?r=eyJrIjoiMjA4NDBjYTgtYzA0MS00MzAyLTkwNTctYzk4ZjQ5MzBkY2VhIiwidCI6ImI3Zjk3MjU3LWY2ZjctNDMyOS05NTZjLTJmZDJiODk0YTMwOSJ9',
            'permission' => 'reportes.view.cumplimiento_promotoria',
        ],
        'seguimiento_promotoria' => [
            'title' => 'Seguimiento Promotoría',
            'embedUrl' => 'https://app.powerbi.com/view?r=eyJrIjoiYjg4OTE2ZDgtZjFkOC00ODgwLTliNTMtODNjMTZlYTlhMDQyIiwidCI6ImI3Zjk3MjU3LWY2ZjctNDMyOS05NTZjLTJmZDJiODk0YTMwOSJ9',
            'permission' => 'reportes.view.seguimiento_promotoria',
        ],
        'ventas_app' => [
            'title' => 'Ventas App',
            'embedUrl' => 'https://app.powerbi.com/view?r=eyJrIjoiZjI5OTAyODItMjcxMS00MzVlLWJkYmQtZWQyZmY2YmIxYTg0IiwidCI6ImI3Zjk3MjU3LWY2ZjctNDMyOS05NTZjLTJmZDJiODk0YTMwOSJ9',
            'permission' => 'reportes.view.ventas_app',
        ],
        'reporte_gerencial' => [
            'title' => 'Reporte Gerencial HALL BANCARIO BDA',
            'embedUrl' => 'https://app.powerbi.com/view?r=eyJrIjoiODRjYjExM2QtYWM1Yy00YWVhLTkwNjUtZGQxY2E3ZTEyMDA4IiwidCI6ImI3Zjk3MjU3LWY2ZjctNDMyOS05NTZjLTJmZDJiODk0YTMwOSJ9',
            'permission' => 'reportes.view.reporte_gerencial',
        ],
        'reporte_ventanilla' => [
            'title' => 'Reporte Ventanilla BDA',
            'embedUrl' => 'https://app.powerbi.com/view?r=eyJrIjoiYzhhZDczNGItMTdkMC00MzRmLTk0YjEtNzNkZjgyZGRmZGVkIiwidCI6ImI3Zjk3MjU3LWY2ZjctNDMyOS05NTZjLTJmZDJiODk0YTMwOSJ9',
            'permission' => 'reportes.view.reporte_ventanilla',
        ],
        'su_retiro_protegido_cobros' => [
            'title' => 'SU Retiro Protegido Cobros',
            'embedUrl' => 'https://app.powerbi.com/view?r=eyJrIjoiMWNlMzU5OTItM2FiOS00Nzg5LTg1OTktMDUyZjA0NjE5NWQ4IiwidCI6ImI3Zjk3MjU3LWY2ZjctNDMyOS05NTZjLTJmZDJiODk0YTMwOSJ9',
            'permission' => 'reportes.view.reporte_ventanilla',
        ],
    ],

    // 👇 Mapa por aseguradora (proveedor_id)
    // Ajusta IDs reales:
    'providers' => [
        // Proveedores que ven los 3
        1 =>  ['hall_bancario_bda', 'hall_bancario', 'cumplimiento_promotoria','seguimiento_promotoria', 'ventas_app', 'reporte_gerencial', 'reporte_ventanilla','su_retiro_protegido_cobros'],
        31 => ['hall_bancario_bda', 'hall_bancario', 'cumplimiento_promotoria','seguimiento_promotoria', 'ventas_app', 'reporte_gerencial', 'reporte_ventanilla','su_retiro_protegido_cobros'],

        // Proveedores que ven solo 1 (pon aquí el slug que corresponde)
        2 => ['hall_bancario', 'hall_bancario_bda', 'cumplimiento_promotoria','seguimiento_promotoria', 'ventas_app'],
        3 => ['hall_bancario', 'hall_bancario_bda', 'cumplimiento_promotoria','seguimiento_promotoria', 'ventas_app'],
    ],
];
