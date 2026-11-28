@php
    $refundData = $refund ?? null;
    $executive = $requesting_executive ?? data_get($refundData, 'requesting_executive');
    $ticket = $ticket_id ?? data_get($refundData, 'ticket_id');
    $client = $client_name ?? data_get($refundData, 'client_name');
    $operation = $operation_number ?? data_get($refundData, 'operation_number');
    $insurer = $proveedor_name ?? data_get($refundData, 'proveedor_name');
    $amount = $refund->settled_amount ?? 'No disponible';
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transferencia realizada</title>
</head>
<body style="margin:0; padding:24px; background:#f8fafc; color:#0f172a; font-family:Arial, Helvetica, sans-serif; line-height:1.5;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:640px; background:#ffffff; border:1px solid #e2e8f0;">
                    <tr><td style="height:4px; background:#2563eb; font-size:0; line-height:0;">&nbsp;</td></tr>
                    <tr>
                        <td style="padding:28px;">
                            <h1 style="margin:0 0 20px; color:#1e3a8a; font-size:20px;">Transferencia realizada</h1>
                            <p style="margin:0 0 16px;">Estimado/a {{ $executive ?: 'ejecutivo/a del banco' }}:</p>
                            <p style="margin:0 0 16px;">Comunico a usted que el valor de ${{ $amount ?? 'No disponible' }} ha sido transferido a la cuenta del cliente.</p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse; margin:0 0 20px;">
                                <tr><td style="padding:8px 0; border-bottom:1px solid #e2e8f0; color:#64748b;">Asegurado</td><td style="padding:8px 0; border-bottom:1px solid #e2e8f0;">{{ $client ?: 'No disponible' }}</td></tr>
                                <tr><td style="padding:8px 0; border-bottom:1px solid #e2e8f0; color:#64748b;">Número de operación</td><td style="padding:8px 0; border-bottom:1px solid #e2e8f0;">{{ $operation ?: 'No disponible' }}</td></tr>
                                <tr><td style="padding:8px 0; color:#64748b;">Compañía de seguros</td><td style="padding:8px 0;">{{ $insurer ?: 'No disponible' }}</td></tr>
                            </table>

                            <p style="margin:0 0 20px;">Por favor, informar al cliente que la transferencia debe hacerse efectiva en un plazo de 72 horas hábiles y que revise su cuenta.<br>De existir alguna observación o inquietud, agradeceremos que nos la comunique.</p>
                            <p style="margin:0 0 20px;">Sin otro particular, reciba un cordial saludo.</p>
                            <p style="margin:0;">Servicio al Cliente,<br>Gestión Segura</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
