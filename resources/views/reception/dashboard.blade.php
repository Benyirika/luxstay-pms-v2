@extends('layouts.app')

@section('title', 'Matriz de Habitaciones — LuxStay PMS')

@section('content')
<div class="space-y-6">
    <!-- Leyenda y Acceso Rápido -->
    <div class="flex flex-wrap items-center justify-between gap-4 bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex flex-wrap items-center gap-3 text-xs font-semibold">
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-emerald-500"></span> Libre</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-blue-600"></span> Ocupada</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-amber-500"></span> Sucia (Housekeeping)</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-slate-500"></span> Mantenimiento</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-rose-600"></span> Bloqueada (Destrozo)</span>
        </div>
        <a href="{{ route('reservations.create') }}" class="btn btn-primary btn-sm">
            <i data-lucide="plus-circle" class="w-4 h-4"></i> Nueva Reserva (Asistente 6 Pasos)
        </a>
    </div>

    <!-- Alertas de Housekeeping abiertas -->
    @if($openReports->isNotEmpty())
    <div class="alert alert-warning shadow-sm">
        <i data-lucide="bell-ring" class="w-5 h-5"></i>
        <div class="text-xs">
            <strong>Incidencias / Reportes de Housekeeping activos ({{ $openReports->count() }}):</strong>
            @foreach($openReports->take(3) as $rep)
                <span class="ml-2 badge badge-sm badge-neutral">{{ $rep->branch->code }} Hab. {{ $rep->room->room_number }}: {{ $rep->description }}</span>
            @endforeach
        </div>
    </div>
    @endif

    <!-- Matriz Agrupada por Sede -->
    @foreach($branches as $branch)
    <div class="card bg-white shadow-sm border border-slate-200">
        <div class="card-body p-5">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">{{ $branch->name }}</h2>
                    <p class="text-xs text-slate-500">{{ $branch->address }}</p>
                </div>
                <span class="badge badge-neutral">{{ $branch->rooms->count() }} Habitaciones</span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-6 lg:grid-cols-8 gap-3">
                @foreach($branch->rooms as $room)
                    @php
                        $statusColors = [
                            'available'   => 'border-emerald-300 bg-emerald-50 text-emerald-900',
                            'occupied'    => 'border-blue-300 bg-blue-50 text-blue-900',
                            'dirty'       => 'border-amber-300 bg-amber-50 text-amber-900',
                            'maintenance' => 'border-slate-300 bg-slate-100 text-slate-700',
                            'blocked'     => 'border-rose-400 bg-rose-50 text-rose-900',
                        ];
                        $statusLabels = [
                            'available'   => 'Libre',
                            'occupied'    => 'Ocupada',
                            'dirty'       => 'Sucia',
                            'maintenance' => 'Mant.',
                            'blocked'     => 'Destrozo',
                        ];
                        $currentRes = $activeReservations->firstWhere('room_id', $room->id);
                    @endphp
                    <div class="p-3 rounded-xl border-2 {{ $statusColors[$room->status] ?? '' }} flex flex-col justify-between transition hover:shadow-md">
                        <div class="flex justify-between items-center">
                            <span class="font-extrabold text-base">#{{ $room->room_number }}</span>
                            <span class="text-[10px] uppercase font-bold px-1.5 py-0.5 rounded bg-white/80">
                                {{ $statusLabels[$room->status] ?? $room->status }}
                            </span>
                        </div>
                        <div class="text-[11px] font-medium mt-1 truncate" title="{{ $room->roomType->name }}">
                            {{ $room->roomType->name }}
                        </div>
                        <div class="text-[10px] opacity-80 mt-0.5">
                            S/ {{ number_format($room->roomType->base_price_pen, 0) }}/noche
                        </div>
                        @if($currentRes)
                            <div class="mt-2 pt-1.5 border-t border-black/10 text-[10px] truncate font-semibold">
                                {{ $currentRes->primaryGuest->full_name }}
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    @endforeach
</div>
@endsection