@php
    $client  = $case->client;
    $ramo    = $case->ramoRef;
    $status  = $case->status;
    $pre     = $case->preNotification;
    $vehicle = $case->vehicle ?? null;
@endphp

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Registro de siniestro</title>
</head>
<body style="font-family: Arial, sans-serif; font-size: 14px; color:#111827;">
    <p>Estimado(a) {{ $client->name ?? 'cliente' }},</p>

    @if($customBody)
        {{-- 🔹 Usamos el cuerpo personalizado escrito en el formulario --}}
        {!! nl2br(e($customBody)) !!}

        {{-- 🔹 SIEMPRE añadimos los documentos del ramo justo después --}}
        @if($ramo && $ramo->documents)
            <p style="margin-top:16px;"><strong>Documentos requeridos para la gestión de su siniestro:</strong></p>
            <div style="border:1px solid #e5e7eb; padding:12px; background:#f9fafb; margin-top:4px;">
                {!! $ramo->documents !!}
            </div>
        @endif
    @else
        {{-- 🔹 Versión por defecto cuando no viene cuerpo personalizado --}}
        <p>
            Hemos registrado su siniestro asociado a
            <strong>{{ $ramo->name ?? 'su póliza' }}</strong>
            en nuestro sistema de gestión de siniestros.
        </p>

        <p><strong>Detalles del siniestro:</strong></p>
        <ul>
            <li><strong>N.º de siniestro:</strong> {{ $case->id }}</li>
            <li><strong>Estado inicial:</strong> {{ $status->name ?? '—' }}</li>
            <li><strong>Fecha y hora del evento:</strong> {{ $case->incident_at ?? $pre->occurred_at ?? '—' }}</li>
            <li><strong>Lugar:</strong> {{ $case->incident_place ?? $pre->location ?? '—' }}</li>
            <li><strong>Descripción:</strong> {{ $case->damage_description ?? $pre->description ?? '—' }}</li>
            <li><strong>Póliza:</strong> {{ $case->policy_number ?? '—' }}</li>
            <li><strong>N.º de reclamo (aseguradora):</strong> {{ $case->claim_number ?? '—' }}</li>
        </ul>
docsssssss
        @if($vehicle)
            <p><strong>Datos del vehículo:</strong></p>
            <ul>
                <li><strong>Placa:</strong> {{ $vehicle->plate ?? '—' }}</li>
                <li><strong>Marca:</strong> {{ $vehicle->brand ?? '—' }}</li>
                <li><strong>Modelo:</strong> {{ $vehicle->model ?? '—' }}</li>
                <li><strong>Año:</strong> {{ $vehicle->year ?? '—' }}</li>
                <li><strong>Color:</strong> {{ $vehicle->color ?? '—' }}</li>
            </ul>
        @endif
dics
        @if($ramo && $ramo->documents)
            <p><strong>Documentos requeridos para la gestión de su siniestro:</strong></p>
            <div style="border:1px solid #e5e7eb; padding:12px; background:#f9fafb; margin-top:4px;">
                {!! $ramo->documents !!}
            </div>
        @endif
    @endif

    <p style="margin-top:16px;">
        Cualquier duda o comentario, no dudes en contactarnos.
    </p>

    <p>Atentamente,<br>
    <strong>Equipo de Gestión de Siniestros</strong></p>
</body>
</html>
