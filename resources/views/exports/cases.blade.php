<table>
    <thead>
        <tr>
            <th>ID</th>
            <th>Cliente</th>
            <th>Email</th>
            <th>Teléfono</th>
            <th>Ramo</th>
            <th>Tipo</th>
            <th>Estado</th>
            <th>Fecha ocurrencia</th>
            <th>Creado</th>
            <th>Tomado</th>
            <th>Liquidado</th>
            <th>Valor liquidado</th>
            <th>Pre-Notificación</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($items as $row)
            <tr>
                <td>{{ $row->id }}</td>
                <td>{{ $row->client->name ?? '—' }}</td>
                <td>{{ $row->client->email ?? '—' }}</td>
                <td>{{ $row->client->phone ?? '—' }}</td>
                <td>{{ $row->ramoRef->name ?? '—' }}</td>
                <td>{{ $row->ramoType->name ?? '—' }}</td>
                <td>{{ $row->status->name ?? '—' }}</td>
                <td>{{ $row->preNotification->occurred_at ?? '—' }}</td>
                <td>{{ $row->created_at }}</td>
                <td>{{ $row->taken_at ?? '—' }}</td>
                <td>{{ $row->liquidated_at ?? 'Pendiente' }}</td>
                <td>{{ $row->value_pay ?? 0 }}</td>
                <td>{{ $row->pre_notification_id ?? '—' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
