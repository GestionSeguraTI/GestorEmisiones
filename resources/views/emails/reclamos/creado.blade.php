<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Nuevo Reclamo Registrado</title>
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');

    * { margin: 0; padding: 0; box-sizing: border-box; }

    body{
      font-family:'Inter',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;
      line-height:1.55;
      color:#0f172a;
      background:#f8fafc;
      padding:20px;
    }

    /* Contenedor plano (sin cards/boxes) */
    .wrap{
      max-width: 680px;
      margin: 0 auto;
      background:#ffffff;
      border:1px solid #e2e8f0;
      padding: 28px 28px 22px;
    }

    /* Encabezado minimalista, llamativo pero serio */
    .brandline{
      height: 4px;
      background: linear-gradient(90deg, #1e3a8a 0%, #3730a3 55%, #2563eb 100%);
      margin: -28px -28px 18px;
    }

    .header{
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:16px;
      padding-bottom:14px;
      border-bottom:1px solid #e2e8f0;
      margin-bottom:16px;
    }

    .brand{
      display:flex;
      align-items:center;
      gap:12px;
      min-width: 0;
    }

    .logo{
      height:36px;
      width:auto;
      display:block;
    }

    .titleblock{
      min-width: 0;
    }

    h1{
      font-size:18px;
      letter-spacing:0.2px;
      font-weight:700;
      color:#0f172a;
      margin-bottom:2px;
    }

    .subtitle{
      font-size:12px;
      color:#475569;
    }

    .stamp{
      text-align:right;
      white-space:nowrap;
    }

    .stamp .label{
      font-size:11px;
      color:#64748b;
      text-transform:uppercase;
      letter-spacing:.08em;
      font-weight:600;
      display:block;
      margin-bottom:2px;
    }

    .stamp .value{
      font-size:12px;
      color:#0f172a;
      font-weight:600;
    }

    .hr{
      height:1px;
      background:#e2e8f0;
      margin: 16px 0;
    }

    /* Secciones formales (sin cajas, sólo líneas y tipografía) */
    .section-title{
      font-size:12px;
      font-weight:700;
      color:#1e293b;
      text-transform:uppercase;
      letter-spacing:.08em;
      margin: 14px 0 10px;
    }

    .kv{
      width:100%;
      border-collapse:collapse;
      margin-top: 4px;
    }

    .kv td{
      padding: 6px 0;
      vertical-align:top;
      border-bottom: 1px solid #f1f5f9;
    }

    .kv td.k{
      width: 170px;
      color:#64748b;
      font-size:12px;
      font-weight:600;
      padding-right: 14px;
    }

    .kv td.v{
      color:#0f172a;
      font-size:12.5px;
      font-weight:500;
    }

    .badge{
      display:inline-block;
      font-size:11px;
      font-weight:700;
      letter-spacing:.06em;
      text-transform:uppercase;
      color:#065f46;
      background: #ecfdf5;
      border:1px solid #a7f3d0;
      padding: 2px 8px;
      border-radius: 999px;
      margin-left: 10px;
      vertical-align: middle;
    }

    .desc{
      font-size:13px;
      color:#0f172a;
      white-space:pre-wrap;
      padding: 2px 0 0;
    }

    .desc pre{
      margin: 0;
      font-family: inherit;
      white-space: pre-wrap;
      word-break: break-word;
    }

    /* Línea de énfasis (sin caja) */
    .emphasis{
      margin-top: 10px;
      padding-left: 12px;
      border-left: 3px solid #2563eb;
      color:#0f172a;
    }

    .emphasis .hint{
      font-size:12px;
      color:#475569;
      margin-top:4px;
    }

    .footer{
      margin-top: 18px;
      padding-top: 14px;
      border-top: 1px solid #e2e8f0;
      color:#64748b;
      font-size:11.5px;
      line-height:1.6;
    }

    .muted{
      color:#94a3b8;
      font-size:11px;
    }

    @media (max-width: 560px){
      body{ padding: 12px; }
      .wrap{ padding: 22px 18px 18px; }
      .brandline{ margin: -22px -18px 16px; }
      .header{ flex-direction:column; align-items:flex-start; }
      .stamp{ text-align:left; }
      .kv td.k{ width: 140px; }
    }
  </style>
</head>
<body>
  <div class="wrap">
    <div class="brandline"></div>

    <div class="header">
      <div class="brand">
        <img src="cid:company-logo" alt="GestiónSegura" class="logo" onerror="this.style.display='none'">
        <div class="titleblock">
          <h1>Nuevo reclamo registrado</h1>
          <div class="subtitle">Sistema de Gestión de Reclamos</div>
        </div>
      </div>

      <div class="stamp">
        <span class="label">Fecha / Hora</span>
        <span class="value">{{ optional($r->created_at)->format('d/m/Y H:i') }}</span>
      </div>
    </div>

    <div class="section-title">Identificación</div>
    <table class="kv" role="presentation" aria-hidden="true">
      <tr>
        <td class="k">Referencia</td>
        <td class="v">#{{ str_pad($r->id ?? '0000', 6, '0', STR_PAD_LEFT) }}</td>
      </tr>
      <tr>
        <td class="k">Estado</td>
        <td class="v">Nuevo <span class="badge">NUEVO</span></td>
      </tr>
    </table>

    <div class="section-title">Cliente</div>
    <table class="kv" role="presentation" aria-hidden="true">
      <tr>
        <td class="k">Nombres</td>
        <td class="v">{{ $r->nombres }} {{ $r->apellidos }}</td>
      </tr>
      <tr>
        <td class="k">Cédula</td>
        <td class="v">{{ $r->cedula }}</td>
      </tr>
      <tr>
        <td class="k">Correo</td>
        <td class="v">{{ $r->email }}</td>
      </tr>
      <tr>
        <td class="k">Celular</td>
        <td class="v">{{ $r->celular }}</td>
      </tr>
    </table>

    <div class="section-title">Reclamo</div>
    <div class="emphasis">
      <div class="desc">
        <pre>{{ $r->descripcion }}</pre>
      </div>
      <div class="hint">Se solicita gestionar este reclamo dentro de las próximas 48 horas hábiles.</div>
    </div>

    <div class="footer">
      Este es un mensaje automático del Sistema de Gestión de Reclamos.<br>
      <span class="muted">Los datos del cliente están protegidos conforme a la política de privacidad.</span>
    </div>
  </div>
</body>
</html>
