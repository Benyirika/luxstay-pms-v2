@extends('layouts.app')

@section('title', 'Housekeeping & Lost/Found — LuxStay PMS')

@section('content')
<div class="max-w-6xl mx-auto space-y-4 sm:space-y-6" x-data="{ filterType: 'all', reportType: 'lost_and_found' }">
    <!-- Cabecera PWA Responsiva -->
    <div class="bg-slate-900 text-white p-4 sm:p-5 rounded-2xl shadow-md flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
        <div class="space-y-1">
            <span class="badge badge-accent badge-xs sm:badge-sm font-bold">OPERACIONES & CUSTODIA</span>
            <h1 class="text-lg sm:text-xl font-bold leading-snug">Housekeeping, Averías y Objetos Olvidados (Lost & Found)</h1>
            <p class="text-xs text-slate-300">Sede operativa: {{ auth()->user()->branch?->name ?? 'Todas las sedes' }}</p>
        </div>
        <div class="grid grid-cols-3 gap-2 sm:gap-3 w-full lg:w-auto">
            <div class="bg-amber-500/20 border border-amber-400/30 px-2.5 sm:px-4 py-2 rounded-xl text-center">
                <div class="text-amber-400 font-extrabold text-lg sm:text-xl">{{ $rooms->where('status', 'dirty')->count() }}</div>
                <div class="text-[10px] sm:text-[11px] text-slate-300 leading-tight">Sucias</div>
            </div>
            <div class="bg-rose-500/20 border border-rose-400/30 px-2.5 sm:px-4 py-2 rounded-xl text-center">
                <div class="text-rose-400 font-extrabold text-lg sm:text-xl">{{ $rooms->where('status', 'blocked')->count() }}</div>
                <div class="text-[10px] sm:text-[11px] text-slate-300 leading-tight">Bloqueadas</div>
            </div>
            <div class="bg-blue-500/20 border border-blue-400/30 px-2.5 sm:px-4 py-2 rounded-xl text-center">
                <div class="text-blue-400 font-extrabold text-lg sm:text-xl">{{ $reports->where('type', 'lost_and_found')->where('status', 'open')->count() }}</div>
                <div class="text-[10px] sm:text-[11px] text-slate-300 leading-tight">En Custodia</div>
            </div>
        </div>
    </div>

    <!-- Habitaciones Pendientes de Limpieza o Bloqueadas por Avería -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6">
        <!-- Cola de Habitaciones Sucias -->
        <div class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body p-4 sm:p-5">
                <h2 class="card-title text-sm sm:text-base flex items-center gap-2">
                    <i data-lucide="sparkles" class="w-5 h-5 text-amber-500 shrink-0"></i>
                    <span>Cola de Habitaciones Sucias por Higienizar</span>
                </h2>

                @php $dirtyRooms = $rooms->where('status', 'dirty'); @endphp
                @if($dirtyRooms->isEmpty())
                    <div class="alert alert-success text-xs mt-2 py-3">
                        <i data-lucide="check-circle" class="w-4 h-4 shrink-0"></i>
                        <span>No hay habitaciones sucias pendientes.</span>
                    </div>
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-2">
                        @foreach($dirtyRooms as $room)
                            <div class="p-3.5 rounded-xl border-2 border-amber-300 bg-amber-50/70 flex flex-col justify-between gap-3">
                                <div>
                                    <div class="flex justify-between items-center gap-2">
                                        <span class="font-extrabold text-base text-slate-900">Hab. #{{ $room->room_number }}</span>
                                        <span class="badge badge-warning badge-xs font-bold">{{ $room->branch->code }}</span>
                                    </div>
                                    <div class="text-xs text-slate-600 mt-0.5">{{ $room->roomType->name }} · Piso {{ $room->floor }}</div>
                                </div>
                                <form method="POST" action="{{ route('housekeeping.rooms.clean', $room) }}">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn btn-success btn-sm w-full text-white font-bold">
                                        ✓ Marcar Lista y Libre
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <!-- Habitaciones Bloqueadas en Rojo por Avería / Desperfecto -->
        <div class="card bg-white shadow-sm border border-rose-200">
            <div class="card-body p-4 sm:p-5">
                <h2 class="card-title text-sm sm:text-base text-rose-800 flex items-center gap-2">
                    <i data-lucide="octagon-alert" class="w-5 h-5 text-rose-600 shrink-0"></i>
                    <span>Habitaciones Bloqueadas en Rojo (No Usar hasta Reparar)</span>
                </h2>

                @php $blockedRooms = $rooms->where('status', 'blocked'); @endphp
                @if($blockedRooms->isEmpty())
                    <div class="p-4 rounded-xl bg-slate-50 border border-dashed border-slate-200 text-xs text-slate-500 mt-2 text-center">
                        Todas las habitaciones están operativas sin bloqueos por avería.
                    </div>
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-2">
                        @foreach($blockedRooms as $room)
                            <div class="p-3.5 rounded-xl border-2 border-rose-500 bg-rose-50 flex flex-col justify-between gap-3">
                                <div>
                                    <div class="flex justify-between items-center gap-2">
                                        <span class="font-extrabold text-base text-rose-950">Hab. #{{ $room->room_number }}</span>
                                        <span class="badge badge-error text-white badge-xs font-bold">{{ $room->branch->code }} · ROJO</span>
                                    </div>
                                    <div class="text-xs text-rose-800 mt-0.5">{{ $room->roomType->name }} · Piso {{ $room->floor }}</div>
                                </div>
                                <form method="POST" action="{{ route('housekeeping.rooms.clean', $room) }}">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn btn-neutral btn-sm w-full font-bold">
                                        ✓ Reparación Lista (Habilitar)
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Formulario Rápido de Incidencia / Avería / Objetos Olvidados -->
    <div class="card bg-white shadow-sm border border-slate-200">
        <div class="card-body p-4 sm:p-5">
            <h2 class="card-title text-sm sm:text-base flex items-center gap-2">
                <i data-lucide="clipboard-plus" class="w-5 h-5 text-blue-600 shrink-0"></i>
                <span>Registrar Reporte de Housekeeping, Avería u Objeto Olvidado</span>
            </h2>

            <form method="POST" action="{{ route('housekeeping.reports.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 mt-2">
                @csrf
                <div class="form-control">
                    <label class="label py-1"><span class="label-text text-xs font-semibold">Habitación</span></label>
                    <select name="room_id" required class="select select-bordered select-sm w-full">
                        @foreach($rooms as $r)
                            <option value="{{ $r->id }}">{{ $r->branch->code }} — Hab. #{{ $r->room_number }} ({{ $r->roomType->name }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-control">
                    <label class="label py-1"><span class="label-text text-xs font-semibold">Categoría</span></label>
                    <select name="type" x-model="reportType" required class="select select-bordered select-sm w-full">
                        <option value="lost_and_found">Objeto Olvidado (Lost & Found)</option>
                        <option value="maintenance_issue">Avería / Bloqueo (Marca en ROJO)</option>
                        <option value="supply_request">Solicitud de Insumos / Ropa Blanca</option>
                    </select>
                </div>

                <div class="form-control" x-show="reportType === 'maintenance_issue'" x-cloak>
                    <label class="label py-1"><span class="label-text text-xs font-semibold">Responsabilidad del Bloqueo</span></label>
                    <select name="responsibility" class="select select-bordered select-sm w-full">
                        <option value="hotel">Culpa del Hotel (Pieza vieja / Desperfecto)</option>
                        <option value="client">Culpa del Cliente (Mal uso / Mal olor / Daño)</option>
                    </select>
                </div>

                <div class="form-control" :class="reportType === 'maintenance_issue' ? 'lg:col-span-1' : 'sm:col-span-2'">
                    <label class="label py-1"><span class="label-text text-xs font-semibold">Detalle del hallazgo o falla</span></label>
                    <input type="text" name="description" required placeholder="Ej. Cargador MacBook / Fuga ducha..." class="input input-bordered input-sm w-full">
                </div>

                <div class="sm:col-span-2 lg:col-span-4 flex justify-end pt-1">
                    <button type="submit" class="btn btn-primary btn-sm w-full sm:w-auto">Guardar y Notificar a Recepción</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Bitácora Visual con Filtros, Ficha de Contacto del Huésped y Botón de Devolución -->
    <div class="card bg-white shadow-sm border border-slate-200">
        <div class="card-body p-4 sm:p-5 space-y-4">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
                <div>
                    <h2 class="card-title text-sm sm:text-base">Bitácora de Incidencias & Custodia Lost & Found</h2>
                    <p class="text-xs text-slate-500">Cada tarjeta muestra al huésped vinculado a la habitación para contactarlo y registrar la devolución.</p>
                </div>

                <div class="flex flex-wrap gap-1.5 w-full sm:w-auto">
                    <button type="button" @click="filterType = 'all'" class="btn btn-xs" :class="filterType === 'all' ? 'btn-neutral' : 'btn-ghost'">Todos</button>
                    <button type="button" @click="filterType = 'lost_and_found'" class="btn btn-xs" :class="filterType === 'lost_and_found' ? 'btn-info text-white' : 'btn-ghost'">Objetos Olvidados</button>
                    <button type="button" @click="filterType = 'maintenance_issue'" class="btn btn-xs" :class="filterType === 'maintenance_issue' ? 'btn-error text-white' : 'btn-ghost'">Averías</button>
                    <button type="button" @click="filterType = 'supply_request'" class="btn btn-xs" :class="filterType === 'supply_request' ? 'btn-warning' : 'btn-ghost'">Insumos</button>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 sm:gap-4">
                @foreach($reports as $rep)
                    @php
                        $typeConfig = [
                            'cleaning_done'     => ['label' => 'Limpieza OK', 'badge' => 'badge-success text-white', 'border' => 'border-slate-200'],
                            'maintenance_issue' => ['label' => 'Avería / Bloqueo', 'badge' => 'badge-error text-white', 'border' => 'border-rose-300 bg-rose-50/30'],
                            'supply_request'    => ['label' => 'Insumos', 'badge' => 'badge-warning', 'border' => 'border-amber-200'],
                            'lost_and_found'    => ['label' => 'Objeto Olvidado', 'badge' => 'badge-info text-white', 'border' => 'border-blue-300 bg-blue-50/30'],
                        ];
                        $cfg = $typeConfig[$rep->type] ?? ['label' => $rep->type, 'badge' => 'badge-ghost', 'border' => 'border-slate-200'];
                        $res = $rep->associated_reservation;
                        $guest = $res?->primaryGuest;
                    @endphp

                    <div x-show="filterType === 'all' || filterType === '{{ $rep->type }}'"
                         class="p-3.5 sm:p-4 rounded-xl border {{ $cfg['border'] }} flex flex-col justify-between gap-3 transition hover:shadow-md">
                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-1.5">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-extrabold text-sm text-slate-900">{{ $rep->branch->code }} #{{ $rep->room->room_number }}</span>
                                    <span class="badge badge-xs whitespace-nowrap font-semibold {{ $cfg['badge'] }}">{{ $cfg['label'] }}</span>
                                </div>
                                <span class="text-[11px] text-slate-400">{{ $rep->created_at->format('d/m/Y H:i') }}</span>
                            </div>

                            <p class="text-xs text-slate-700 leading-relaxed break-words">{{ $rep->description }}</p>

                            @if($guest)
                                <div class="p-2.5 rounded-lg bg-white border border-slate-200 text-[11px] space-y-0.5">
                                    <div class="font-bold text-slate-800 flex flex-wrap items-center justify-between gap-1">
                                        <span>Dueño / Huésped: {{ $guest->full_name }}</span>
                                        <span class="badge badge-ghost badge-xs">{{ $res->code }}</span>
                                    </div>
                                    <div class="text-slate-500">
                                        Doc: <strong>{{ $guest->document_type }} {{ $guest->document_number }}</strong> ·
                                        Tel: <strong>{{ $guest->phone ?? 'Sin teléfono' }}</strong>
                                    </div>
                                    <div class="text-slate-500 truncate">
                                        Email: <strong>{{ $guest->email ?? 'Sin correo' }}</strong> ·
                                        Estadía: {{ $res->check_in_at->format('d/m') }} al {{ $res->check_out_at->format('d/m') }}
                                    </div>
                                </div>
                            @else
                                <div class="text-[11px] text-slate-400 italic">Sin reserva previa asociada a esta habitación.</div>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200/70">
                            <span class="badge badge-xs {{ $rep->status === 'open' ? 'badge-warning' : 'badge-success text-white' }}">
                                {{ $rep->status === 'open' ? 'PENDIENTE' : ($rep->status === 'returned_to_guest' ? 'DEVUELTO AL DUEÑO' : 'RESUELTO') }}
                            </span>

                            @if($rep->status === 'open')
                                <form method="POST" action="{{ route('housekeeping.reports.resolve', $rep) }}" class="w-full sm:w-auto">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn btn-xs btn-neutral w-full sm:w-auto">
                                        {{ $rep->type === 'lost_and_found' ? '✓ Marcar Devuelto al Dueño' : '✓ Marcar Resuelto' }}
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection