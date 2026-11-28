@php
    $id = $refund_id ?? data_get($refund, 'id');
    $refundData = $refund ?? null;
    $executive = $requesting_executive ?? data_get($refundData, 'requesting_executive');
    $ticket = $ticket_id ?? data_get($refundData, 'ticket_id');
    $client = $client_name ?? data_get($refundData, 'client_name');
    $operation = $operation_number ?? data_get($refundData, 'operation_number');
    $insurer = $proveedor_name ?? data_get($refundData, 'proveedor_name');
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Solicitud recibida</title>
</head>
<body style="margin:0; padding:24px; background:#f8fafc; color:#0f172a; font-family:Arial, Helvetica, sans-serif; line-height:1.5;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:640px; background:#ffffff; border:1px solid #e2e8f0;">
                    <tr><td style="height:4px; background:#233266; font-size:0; line-height:0;">&nbsp;</td></tr>
                    <tr>
                        <td style="padding:28px;">
                            <h1 style="margin:0 0 20px; color:#1e3a8a; font-size:20px;">Solicitud recibida</h1>
                            <p style="margin:0 0 16px;">Estimado/a {{ $executive ?: 'ejecutivo/a del banco' }}:</p>
                            <p style="margin:0 0 16px;">Gracias por contactar con nosotros a través de nuestro canal Gestión Segura. Estamos gustosos de poderle ayudarle</p>
                            <p style="margin:0 0 20px;">Nuestro equipo de Servicio al Cliente recibió su requerimiento y está en proceso de liquidación con el ticket número {{ $id }}</p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse; margin:0 0 20px;">
                                <tr><td style="padding:8px 0; border-bottom:1px solid #e2e8f0; color:#64748b;">Asegurado</td><td style="padding:8px 0; border-bottom:1px solid #e2e8f0;">{{ $client ?: '' }}</td></tr>
                                <tr><td style="padding:8px 0; border-bottom:1px solid #e2e8f0; color:#64748b;">Número de operación</td><td style="padding:8px 0; border-bottom:1px solid #e2e8f0;">{{ $operation ?: '' }}</td></tr>
                                <tr><td style="padding:8px 0; color:#64748b;">Compañía de seguros</td><td style="padding:8px 0;">{{ $insurer ?: 'No disponible' }}</td></tr>
                            </table>

                            <p style="margin:0 0 20px;">En el transcurso de los siguientes 15 días hábiles enviaremos respuesta a su requerimiento.</p>
                            <p style="margin:0;">Servicio al Cliente,<br>Gestión Segura</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
