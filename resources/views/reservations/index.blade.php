@extends('layouts.app')

@section('title', 'Reservas y Caja — LuxStay PMS')

@section('content')
<div class="space-y-4">
    <div class="flex flex-wrap justify-between items-center gap-3 bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Gestión de Reservas, Check-in y Caja</h1>
            <p class="text-xs text-slate-500">Filtra por estado o abre una reserva para cobrar, añadir extras, registrar destrozos o descargar Ficha Policial.</p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('reservations.index') }}" class="btn btn-xs {{ !request('status') ? 'btn-neutral' : 'btn-ghost' }}">Todas</a>
            <a href="{{ route('reservations.index', ['status' => 'pending_confirmation']) }}" class="btn btn-xs {{ request('status') === 'pending_confirmation' ? 'btn-warning' : 'btn-ghost' }}">Pre-reservas Web</a>
            <a href="{{ route('reservations.index', ['status' => 'confirmed']) }}" class="btn btn-xs {{ request('status') === 'confirmed' ? 'btn-info' : 'btn-ghost' }}">Confirmadas</a>
            <a href="{{ route('reservations.index', ['status' => 'checked_in']) }}" class="btn btn-xs {{ request('status') === 'checked_in' ? 'btn-primary' : 'btn-ghost' }}">En Casa (Check-in)</a>
            <a href="{{ route('reservations.create') }}" class="btn btn-xs btn-success text-white">+ Nueva Reserva</a>
        </div>
    </div>

    <div class="card bg-white shadow-sm border border-slate-200">
        <div class="overflow-x-auto">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Sede</th>
                        <th>Titular / DNI</th>
                        <th>Habitación</th>
                        <th>Fechas</th>
                        <th>Total / Pagado (PEN)</th>
                        <th>Estado</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($reservations as $res)
                    <tr class="{{ $res->checkout_blocked_by_damage ? 'bg-rose-50' : '' }}">
                        <td class="font-bold">{{ $res->code }}</td>
                        <td class="text-xs">{{ $res->branch->code }}</td>
                        <td>
                            <div class="font-medium">{{ $res->primaryGuest->full_name }}</div>
                            <div class="text-xs text-slate-500">{{ $res->primaryGuest->document_type }} {{ $res->primaryGuest->document_number }}</div>
                        </td>
                        <td class="text-xs">
                            {{ $res->roomType->name }}
                            @if($res->room)
                                <span class="badge badge-xs badge-neutral ml-1">#{{ $res->room->room_number }}</span>
                            @endif
                        </td>
                        <td class="text-xs">
                            In: {{ $res->check_in_at->format('d/m H:i') }}<br>
                            Out: {{ $res->check_out_at->format('d/m H:i') }}
                        </td>
                        <td class="text-xs">
                            <strong>S/ {{ number_format($res->grand_total_pen, 2) }}</strong><br>
                            <span class="text-emerald-700">Pagado: S/ {{ number_format($res->paid_total_pen, 2) }}</span>
                        </td>
                        <td>
                            <span class="badge badge-xs uppercase">{{ $res->status }}</span>
                            @if($res->checkout_blocked_by_damage)
                                <span class="badge badge-xs badge-error block mt-1">Bloqueada Destrozo</span>
                            @endif
                        </td>
                        <td>
                            <a href="{{ route('reservations.show', $res) }}" class="btn btn-xs btn-primary">Gestionar</a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="text-center py-8 text-slate-400">No hay reservas registradas con este filtro.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4">{{ $reservations->links() }}</div>
    </div>
</div>
@endsection