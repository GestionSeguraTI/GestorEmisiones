<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Cuotas mensuales</title>
    <style>
        @page { size: A4 portrait; margin: 20mm; }
        body { color: #111827; font-family: DejaVu Sans, sans-serif; font-size: 10px; }
        h1 { font-size: 17px; margin: 0 0 16px; text-align: center; }
        h2 { font-size: 12px; margin: 14px 0 6px; }
        .debtor { border-collapse: collapse; margin-bottom: 12px; width: 100%; }
        .debtor td { padding: 4px 6px; }
        .debtor .label { font-weight: bold; width: 15%; }
        .debtor .value { border: 1px solid #6b7280; width: 35%; }
        table.schedule { border-collapse: collapse; width: 100%; }
        .schedule th { background: #1f4e8c; color: #fff; font-weight: bold; padding: 5px; }
        .schedule td { border: 1px solid #cbd5e1; padding: 4px 6px; }
        .schedule td.number { text-align: right; white-space: nowrap; }
        .schedule td.year { text-align: center; vertical-align: middle; }
        .schedule thead { display: table-header-group; }
        .schedule tr { page-break-inside: avoid; }
        .schedule tr:nth-child(even) td { background: #f8fafc; }
    </style>
</head>
<body>
    <h1>SIMULADOR FINANCIAMIENTO VEHICULAR</h1>

    <h2>INFORMACIÓN DEL DEUDOR</h2>
    <table class="debtor">
        <tr>
            <td class="label">APELLIDOS Y NOMBRES:</td>
            <td class="value">{{ trim(implode(' ', array_filter([$quotation->owner?->first_surname, $quotation->owner?->second_surname, $quotation->owner?->first_name, $quotation->owner?->middle_name]))) ?: '-' }}</td>
            <td class="label">TELÉFONO:</td>
            <td class="value">{{ $quotation->owner?->phone ?: '-' }}</td>
        </tr>
        <tr>
            <td class="label">DIRECCIÓN:</td>
            <td class="value">{{ $quotation->owner?->residence_address ?: '-' }}</td>
            <td class="label">EMAIL:</td>
            <td class="value">{{ $quotation->owner?->email ?: '-' }}</td>
        </tr>
    </table>

    <h1>CÁLCULO DE PRIMAS DE SEGURO</h1>
    <table class="schedule">
        <thead>
            <tr>
                <th>AÑO</th>
                <th>CUOTA #</th>
                <th>VALOR ASEGURADO</th>
                <th>PRIMA TOTAL ANUAL</th>
                <th>VALOR CUOTA</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td class="year">{{ $row['year_number'] }}</td>
                    <td class="number">{{ $row['installment_number'] }}</td>
                    <td class="number">{{ number_format($row['insured_amount'], 2, ',', '.') }}</td>
                    <td class="number">{{ number_format($row['total_premium'], 2, ',', '.') }}</td>
                    <td class="number">{{ number_format($row['monthly_installment'], 2, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
