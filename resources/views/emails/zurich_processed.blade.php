<p>Tu archivo Zurich fue procesado correctamente.</p>

<ul>
  <li><b>Batch:</b> {{ $batch->id }}</li>
  <li><b>Filas procesadas:</b> {{ $batch->total_rows }}</li>
  <li><b>Sin datos:</b> {{ $batch->missing_count }}</li>
</ul>

<p>Se adjunta el Excel enriquecido.</p>
