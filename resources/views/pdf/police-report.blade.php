<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Ficha Policial - {{ $reservation->code }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; }
        .header { border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 14px; }
        .title { font-size: 16px; font-weight: bold; color: #0f172a; }
        .subtitle { font-size: 10px; color: #475569; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        th { background-color: #f1f5f9; font-weight: bold; }
        .section-title { background: #0f172a; color: #fff; padding: 5px 8px; font-weight: bold; margin-bottom: 6px; }
        .dni-box { border: 1px dashed #64748b; padding: 10px; text-align: center; margin-top: 10px; }
        .dni-box img { max-width: 320px; max-height: 210px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">REPORTE DE REGISTRO DE HUÉSPEDES — POLICÍA NACIONAL DEL PERÚ</div>
        <div class="subtitle">
            Establecimiento: {{ $reservation->branch->name }} ({{ $reservation->branch->city }}) |
            Dirección: {{ $reservation->branch->address }} |
            Reserva: {{ $reservation->code }} | Emitido: {{ $generatedAt->format('d/m/Y H:i:s') }}
        </div>
    </div>

    <div class="section-title">1. DATOS DEL REPRESENTANTE / TITULAR DE LA HABITACIÓN</div>
    <table>
        <tr>
            <th>Apellidos y Nombres</th>
            <td>{{ $reservation->primaryGuest->full_name }}</td>
            <th>Documento</th>
            <td>{{ $reservation->primaryGuest->document_type }}: {{ $reservation->primaryGuest->document_number }}</td>
        </tr>
        <tr>
            <th>Nacionalidad</th>
            <td>{{ $reservation->primaryGuest->nationality }}</td>
            <th>Fecha de Nacimiento</th>
            <td>{{ $reservation->primaryGuest->birth_date?->format('d/m/Y') ?? 'No registrada' }}</td>
        </tr>
        <tr>
            <th>Procedencia</th>
            <td>{{ $reservation->primaryGuest->origin_city ?? 'No especificada' }}</td>
            <th>Destino</th>
            <td>{{ $reservation->primaryGuest->destination_city ?? 'No especificado' }}</td>
        </tr>
        <tr>
            <th>Habitación Asignada</th>
            <td>Hab. {{ $reservation->room?->room_number ?? 'Sin asignar' }} ({{ $reservation->roomType->name }})</td>
            <th>Placa de Vehículo</th>
            <td>{{ $reservation->primaryGuest->vehicle_plate ?: 'No aplica / Sin vehículo' }}</td>
        </tr>
        <tr>
            <th>Ingreso Registrado</th>
            <td>{{ ($reservation->actual_check_in_at ?? $reservation->check_in_at)->format('d/m/Y H:i') }}</td>
            <th>Salida Registrada / Prev.</th>
            <td>{{ ($reservation->actual_check_out_at ?? $reservation->check_out_at)->format('d/m/Y H:i') }}</td>
        </tr>
    </table>

    <div class="section-title">2. RELACIÓN COMPLETA DE OCUPANTES (TITULAR Y ACOMPAÑANTES)</div>
    <table>
        <thead>
            <tr>
                <th>Rol</th>
                <th>Tipo y N° Doc.</th>
                <th>Nombres Completos</th>
                <th>Nacionalidad</th>
                <th>Ingreso</th>
                <th>Salida</th>
            </tr>
        </thead>
        <tbody>
            @foreach($reservation->guests as $guest)
            <tr>
                <td>{{ strtoupper($guest->pivot->role) }}</td>
                <td>{{ $guest->document_type }} {{ $guest->document_number }}</td>
                <td>{{ $guest->full_name }}</td>
                <td>{{ $guest->nationality }}</td>
                <td>{{ $guest->pivot->entered_at ? \Carbon\Carbon::parse($guest->pivot->entered_at)->format('d/m/Y H:i') : $reservation->check_in_at->format('d/m/Y H:i') }}</td>
                <td>{{ $guest->pivot->exited_at ? \Carbon\Carbon::parse($guest->pivot->exited_at)->format('d/m/Y H:i') : $reservation->check_out_at->format('d/m/Y H:i') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="section-title">3. DOCUMENTO DE IDENTIDAD ESCANEADO DEL TITULAR</div>
    <div class="dni-box">
        @if($idScanBase64)
            <img src="{{ $idScanBase64 }}" alt="Escaneo Documento Titular">
        @else
            <p><em>No se adjuntó imagen escaneada del documento en el expediente digital.</em></p>
        @endif
    </div>
</body>
</html>