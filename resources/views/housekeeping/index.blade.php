@extends('layouts.app')

@section('title', 'Housekeeping PWA — LuxStay PMS')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <!-- Cabecera PWA -->
    <div class="bg-slate-900 text-white p-5 rounded-2xl shadow-md flex flex-wrap justify-between items-center gap-3">
        <div>
            <span class="badge badge-accent badge-sm font-bold">MODO MÓVIL / PWA</span>
            <h1 class="text-xl font-bold mt-1">Control de Limpieza, Incidencias y Objetos Olvidados</h1>
            <p class="text-xs text-slate-300">Sede operativa: {{ auth()->user()->branch?->name ?? 'Todas las sedes' }}</p>
        </div>
        <div class="text-right text-xs">
            <div class="text-amber-400 font-bold text-lg">{{ $rooms->where('status', 'dirty')->count() }}</div>
            <div class="text-slate-300">Habitaciones Sucias</div>
        </div>
    </div>

    <!-- Habitaciones Pendientes de Limpieza -->
    <div class="card bg-white shadow-sm border border-slate-200">
        <div class="card-body p-4 sm:p-6">
            <h2 class="card-title text-base flex items-center gap-2">
                <i data-lucide="sparkles" class="w-5 h-5 text-amber-500"></i>
                Cola de Habitaciones Sucias por Higienizar
            </h2>

            @php $dirtyRooms = $rooms->where('status', 'dirty'); @endphp
            @if($dirtyRooms->isEmpty())
                <div class="alert alert-success text-xs mt-2">
                    <i data-lucide="check-circle" class="w-4 h-4"></i>
                    <span>¡Excelente! No hay habitaciones sucias pendientes en este momento.</span>
                </div>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 mt-3" x-auto-animate>
                    @foreach($dirtyRooms as $room)
                        <div class="p-4 rounded-xl border-2 border-amber-300 bg-amber-50 flex flex-col justify-between gap-3">
                            <div>
                                <div class="flex justify-between items-center">
                                    <span class="font-extrabold text-lg text-slate-900">Hab. #{{ $room->room_number }}</span>
                                    <span class="badge badge-warning badge-xs font-bold">{{ $room->branch->code }}</span>
                                </div>
                                <div class="text-xs text-slate-600">{{ $room->roomType->name }} · Piso {{ $room->floor }}</div>
                            </div>
                            <form method="POST" action="{{ route('housekeeping.rooms.clean', $room) }}">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn btn-success btn-sm w-full text-white">
                                    <i data-lucide="check" class="w-4 h-4"></i> Marcar Lista y Libre
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <!-- Formulario Rápido de Incidencia / Avería / Objetos Olvidados (Lost & Found) -->
    <div class="card bg-white shadow-sm border border-slate-200">
        <div class="card-body p-4 sm:p-6">
            <h2 class="card-title text-base flex items-center gap-2">
                <i data-lucide="clipboard-plus" class="w-5 h-5 text-blue-600"></i>
                Reportar Avería, Insumos u Objeto Olvidado (Lost & Found)
            </h2>

            <form method="POST" action="{{ route('housekeeping.reports.store') }}" class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-2">
                @csrf
                <div class="form-control">
                    <label class="label"><span class="label-text text-xs font-semibold">Habitación</span></label>
                    <select name="room_id" required class="select select-bordered select-sm w-full">
                        @foreach($rooms as $r)
                            <option value="{{ $r->id }}">{{ $r->branch->code }} — Hab. #{{ $r->room_number }} ({{ $r->roomType->name }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-control">
                    <label class="label"><span class="label-text text-xs font-semibold">Tipo de Reporte</span></label>
                    <select name="type" required class="select select-bordered select-sm w-full">
                        <option value="lost_and_found">Objeto Olvidado (Lost & Found)</option>
                        <option value="maintenance_issue">Avería / Desperfecto Técnico</option>
                        <option value="supply_request">Solicitud de Ropa Blanca / Insumos</option>
                    </select>
                </div>

                <div class="form-control md:col-span-3">
                    <label class="label"><span class="label-text text-xs font-semibold">Detalle del Reporte</span></label>
                    <input type="text" name="description" required placeholder="Ej. Cargador blanco Apple encontrado en mesa de noche / Fuga en ducha..." class="input input-bordered input-sm w-full">
                </div>

                <div class="md:col-span-3 flex justify-end">
                    <button type="submit" class="btn btn-neutral btn-sm">Enviar Alerta a Recepción</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Historial Reciente de Reportes -->
    <div class="card bg-white shadow-sm border border-slate-200">
        <div class="card-body p-4 sm:p-6">
            <h2 class="card-title text-base mb-2">Bitácora Reciente de Housekeeping</h2>
            <div class="overflow-x-auto">
                <table class="table table-xs">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Habitación</th>
                            <th>Tipo</th>
                            <th>Descripción</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($reports as $rep)
                        <tr>
                            <td>{{ $rep->created_at->format('d/m H:i') }}</td>
                            <td class="font-bold">{{ $rep->branch->code }} #{{ $rep->room->room_number }}</td>
                            <td>
                                @php
                                    $typeNames = [
                                        'cleaning_done' => 'Limpieza OK',
                                        'maintenance_issue' => 'Avería',
                                        'supply_request' => 'Insumos',
                                        'lost_and_found' => 'Objeto Olvidado',
                                    ];
                                @endphp
                                <span class="badge badge-xs badge-outline">{{ $typeNames[$rep->type] ?? $rep->type }}</span>
                            </td>
                            <td>{{ $rep->description }}</td>
                            <td><span class="badge badge-xs {{ $rep->status === 'resolved' ? 'badge-success' : 'badge-warning' }}">{{ strtoupper($rep->status) }}</span></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection