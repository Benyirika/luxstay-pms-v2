@extends('layouts.app')

@section('title', 'Matriz de Habitaciones — LuxStay PMS')

@section('content')
<div class="space-y-4 sm:space-y-6" x-data="{ selectedRoomModal: null }">
    <!-- Leyenda y Acceso Rápido -->
    <div class="flex flex-col lg:flex-row items-start lg:items-center justify-between gap-3 sm:gap-4 bg-white p-3.5 sm:p-4 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex flex-wrap items-center gap-2.5 sm:gap-3 text-xs font-semibold">
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-emerald-500"></span> Libre</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-blue-600"></span> Ocupada</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-amber-500"></span> Sucia</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-slate-500"></span> Mant.</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-rose-600"></span> Bloqueada</span>
            <span class="text-slate-400 font-normal hidden md:inline">· Haz clic en Ocupadas, Sucias o Bloqueadas para ver detalles</span>
        </div>
        <a href="{{ route('reservations.create') }}" class="btn btn-primary btn-sm w-full sm:w-auto">
            <i data-lucide="plus-circle" class="w-4 h-4"></i> Nueva Reserva (Asistente 6 Pasos)
        </a>
    </div>

    <!-- Banner Compacto de Alertas Housekeeping / Lost & Found -->
    @if($openReports->isNotEmpty())
        @php
            $lostCount = $openReports->where('type', 'lost_and_found')->count();
            $maintCount = $openReports->where('type', 'maintenance_issue')->count();
            $supplyCount = $openReports->where('type', 'supply_request')->count();
        @endphp
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 bg-amber-50 border border-amber-300 text-amber-950 p-3.5 sm:px-4 sm:py-3 rounded-2xl shadow-sm">
            <div class="flex items-start sm:items-center gap-3 text-xs">
                <div class="p-2 rounded-xl bg-amber-400/30 text-amber-800 shrink-0">
                    <i data-lucide="bell-ring" class="w-5 h-5"></i>
                </div>
                <div>
                    <div class="font-bold text-sm">
                        {{ $openReports->count() }} {{ $openReports->count() === 1 ? 'alerta operativa pendiente' : 'alertas operativas pendientes' }} en Housekeeping
                    </div>
                    <div class="text-slate-600 mt-1 flex flex-wrap gap-1.5">
                        @if($lostCount > 0)<span class="badge badge-xs badge-info text-white font-semibold">{{ $lostCount }} Objetos Olvidados</span>@endif
                        @if($maintCount > 0)<span class="badge badge-xs badge-error text-white font-semibold">{{ $maintCount }} Averías / Bloqueos</span>@endif
                        @if($supplyCount > 0)<span class="badge badge-xs badge-warning font-semibold">{{ $supplyCount }} Insumos</span>@endif
                    </div>
                </div>
            </div>
            <a href="{{ route('housekeeping.index') }}" class="btn btn-xs sm:btn-sm btn-neutral w-full sm:w-auto">
                Ver detalle en Housekeeping →
            </a>
        </div>
    @endif

    <!-- Matriz Agrupada por Sede -->
    @foreach($branches as $branch)
    <div class="card bg-white shadow-sm border border-slate-200">
        <div class="card-body p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3 mb-4">
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-slate-900">{{ $branch->name }}</h2>
                    <p class="text-xs text-slate-500">{{ $branch->address }}</p>
                </div>
                <span class="badge badge-neutral badge-sm">{{ $branch->rooms->count() }} Habitaciones</span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8 gap-2.5 sm:gap-3">
                @foreach($branch->rooms as $room)
                    @php
                        $statusColors = [
                            'available'   => 'border-emerald-300 bg-emerald-50 text-emerald-900',
                            'occupied'    => 'border-blue-400 bg-blue-50 text-blue-950 cursor-pointer hover:ring-2 hover:ring-blue-400',
                            'dirty'       => 'border-amber-400 bg-amber-50 text-amber-950 cursor-pointer hover:ring-2 hover:ring-amber-400',
                            'maintenance' => 'border-slate-400 bg-slate-100 text-slate-800 cursor-pointer hover:ring-2 hover:ring-slate-400',
                            'blocked'     => 'border-rose-500 bg-rose-100 text-rose-950 cursor-pointer hover:ring-2 hover:ring-rose-500',
                        ];
                        $statusLabels = [
                            'available'   => 'Libre',
                            'occupied'    => 'Ocupada',
                            'dirty'       => 'Sucia',
                            'maintenance' => 'Mant.',
                            'blocked'     => 'Bloqueada',
                        ];

                        $targetRes = $room->status === 'occupied'
                            ? $recentReservations->where('room_id', $room->id)->firstWhere('status', 'checked_in')
                            : $recentReservations->where('room_id', $room->id)->whereIn('status', ['checked_in', 'checked_out'])->first();

                        $roomReport = $openReports->firstWhere('room_id', $room->id);
                        $roomDamage = $targetRes ? $targetRes->damages->first() : $roomDamages->firstWhere('room_id', $room->id);

                        $isInteractive = in_array($room->status, ['occupied', 'dirty', 'blocked', 'maintenance']);
                        $modalPayload = null;

                        if ($isInteractive) {
                            $isOverdue = $targetRes ? now()->greaterThan($targetRes->check_out_at) : false;
                            $remainingText = $targetRes
                                ? ($room->status === 'occupied'
                                    ? ($isOverdue ? 'Vencido hace ' . $targetRes->check_out_at->diffForHumans(now(), true) : 'Faltan ' . now()->diffForHumans($targetRes->check_out_at, true))
                                    : 'Estadía finalizada (' . $targetRes->check_in_at->format('d/m/Y') . ' al ' . $targetRes->check_out_at->format('d/m/Y') . ')')
                                : 'Sin reserva previa vinculada';

                            $blockReason = null;
                            $faultAttribution = null;
                            $faultLabel = null;

                            if (in_array($room->status, ['blocked', 'maintenance'])) {
                                if ($roomDamage) {
                                    $blockReason = $roomDamage->description . ($roomDamage->staff_note ? ' — ' . $roomDamage->staff_note : '');
                                    $faultAttribution = 'client';
                                    $faultLabel = 'Culpa del Cliente (Mal uso / Daño / Mal olor — Cargo: S/ ' . number_format($roomDamage->penalty_amount_pen, 2) . ')';
                                } elseif ($roomReport) {
                                    $blockReason = $roomReport->description;
                                    $descLower = mb_strtolower($roomReport->description);
                                    if (str_contains($descLower, '[cliente]') || str_contains($descLower, 'mal uso') || str_contains($descLower, 'mal olor') || str_contains($descLower, 'cigarro') || str_contains($descLower, 'destrozo')) {
                                        $faultAttribution = 'client';
                                        $faultLabel = 'Culpa del Cliente (Mal uso / Mal olor / Daño ocasionado)';
                                    } else {
                                        $faultAttribution = 'hotel';
                                        $faultLabel = 'Culpa del Hotel (Desperfecto técnico / Pieza desgastada / Mantenimiento)';
                                    }
                                } else {
                                    $blockReason = 'Bloqueo preventivo registrado por mantenimiento o cambio de habitación.';
                                    $faultAttribution = 'hotel';
                                    $faultLabel = 'Culpa del Hotel (Mantenimiento preventivo / Desperfecto técnico)';
                                }
                            }

                            $modalPayload = [
                                'room_status'       => $room->status,
                                'room_status_label' => $statusLabels[$room->status] ?? $room->status,
                                'room_number'       => $room->room_number,
                                'branch_name'       => $branch->name,
                                'room_type'         => $room->roomType->name,
                                'has_reservation'   => (bool) $targetRes,
                                'res_code'          => $targetRes?->code ?? 'Sin reserva asociada',
                                'res_url'           => $targetRes ? route('reservations.show', $targetRes) : route('housekeeping.index'),
                                'guest_name'        => $targetRes?->primaryGuest?->full_name ?? 'Sin huésped reciente registrado',
                                'guest_doc'         => $targetRes?->primaryGuest ? ($targetRes->primaryGuest->document_type . ' ' . $targetRes->primaryGuest->document_number) : '—',
                                'guest_phone'       => $targetRes?->primaryGuest?->phone ?? 'No registrado',
                                'guest_email'       => $targetRes?->primaryGuest?->email ?? 'No registrado',
                                'nationality'       => $targetRes?->primaryGuest?->nationality ?? '—',
                                'adults'            => $targetRes?->adults_count ?? 0,
                                'children'          => $targetRes?->children_count ?? 0,
                                'check_in'          => $targetRes?->check_in_at?->format('d/m/Y H:i') ?? '—',
                                'check_out'         => $targetRes?->check_out_at?->format('d/m/Y H:i') ?? '—',
                                'remaining'         => $remainingText,
                                'is_overdue'        => $isOverdue,
                                'balance'           => $targetRes ? number_format($targetRes->pendingBalancePen(), 2) : '0.00',
                                'block_reason'      => $blockReason,
                                'fault_attribution' => $faultAttribution,
                                'fault_label'       => $faultLabel,
                                'extras'            => $targetRes ? $targetRes->extraServices->map(fn ($e) => [
                                    'name'  => $e->name,
                                    'qty'   => $e->pivot->quantity ?? 1,
                                    'total' => number_format($e->pivot->subtotal_pen ?? $e->price_pen, 2),
                                    'date'  => $e->pivot->created_at ? \Carbon\Carbon::parse($e->pivot->created_at)->format('d/m/Y H:i') : '',
                                ])->values() : [],
                            ];
                        }
                    @endphp
                    <div
                        @if($modalPayload) @click="selectedRoomModal = @js($modalPayload)" @endif
                        class="p-2.5 sm:p-3 rounded-xl border-2 {{ $statusColors[$room->status] ?? '' }} flex flex-col justify-between transition hover:shadow-md">
                        <div class="flex justify-between items-center gap-1">
                            <span class="font-extrabold text-sm sm:text-base">#{{ $room->room_number }}</span>
                            <span class="text-[9px] sm:text-[10px] uppercase font-bold px-1.5 py-0.5 rounded {{ $room->status === 'blocked' ? 'bg-rose-600 text-white' : 'bg-white/80' }}">
                                {{ $statusLabels[$room->status] ?? $room->status }}
                            </span>
                        </div>
                        <div class="text-[11px] font-medium mt-1 truncate" title="{{ $room->roomType->name }}">
                            {{ $room->roomType->name }}
                        </div>
                        <div class="text-[10px] opacity-80 mt-0.5">
                            S/ {{ number_format($room->roomType->base_price_pen, 0) }}/noche
                        </div>
                        @if($isInteractive)
                            <div class="mt-2 pt-1.5 border-t border-black/10 text-[10px] truncate font-semibold flex items-center justify-between gap-1">
                                <span class="truncate">{{ $targetRes?->primaryGuest?->full_name ?? ($room->status === 'dirty' ? 'Ver última estadía' : 'Ver motivo bloqueo') }}</span>
                                <i data-lucide="eye" class="w-3 h-3 shrink-0"></i>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    @endforeach

    <!-- Modal Detallado Universal Responsivo -->
    <div x-show="selectedRoomModal" x-cloak class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-50 flex items-center justify-center p-3 sm:p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full p-4 sm:p-6 shadow-2xl border border-slate-200 space-y-4 max-h-[90vh] overflow-y-auto" @click.away="selectedRoomModal = null">
            <div class="flex justify-between items-start gap-2 border-b border-slate-100 pb-3">
                <div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="badge font-bold text-white"
                              :class="{
                                  'badge-primary': selectedRoomModal?.room_status === 'occupied',
                                  'badge-warning text-slate-900': selectedRoomModal?.room_status === 'dirty',
                                  'badge-error': selectedRoomModal?.room_status === 'blocked',
                                  'badge-neutral': selectedRoomModal?.room_status === 'maintenance'
                              }"
                              x-text="'Hab. #' + selectedRoomModal?.room_number + ' · ' + selectedRoomModal?.room_status_label"></span>
                        <span class="badge badge-neutral badge-sm" x-text="selectedRoomModal?.res_code"></span>
                    </div>
                    <h3 class="text-base sm:text-lg font-extrabold text-slate-900 mt-1" x-text="selectedRoomModal?.guest_name"></h3>
                    <p class="text-xs text-slate-500" x-text="selectedRoomModal?.branch_name + ' · ' + selectedRoomModal?.room_type"></p>
                </div>
                <button type="button" @click="selectedRoomModal = null" class="btn btn-xs btn-circle btn-ghost shrink-0">✕</button>
            </div>

            <!-- Alerta de Bloqueo y Responsabilidad -->
            <template x-if="selectedRoomModal?.block_reason">
                <div class="p-3.5 rounded-xl border-2 space-y-1.5"
                     :class="selectedRoomModal?.fault_attribution === 'client' ? 'bg-rose-50 border-rose-400 text-rose-950' : 'bg-amber-50 border-amber-400 text-amber-950'">
                    <div class="flex flex-wrap items-center justify-between gap-1">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider">Motivo del Bloqueo de Habitación</span>
                        <span class="badge badge-xs font-bold text-white"
                              :class="selectedRoomModal?.fault_attribution === 'client' ? 'badge-error' : 'badge-warning text-slate-900'"
                              x-text="selectedRoomModal?.fault_attribution === 'client' ? 'RESPONSABILIDAD: CLIENTE' : 'RESPONSABILIDAD: HOTEL'"></span>
                    </div>
                    <p class="text-xs font-semibold" x-text="selectedRoomModal?.block_reason"></p>
                    <p class="text-[11px] opacity-90 font-medium" x-text="selectedRoomModal?.fault_label"></p>
                </div>
            </template>

            <!-- Fechas de Estadía -->
            <div class="p-3 rounded-xl border flex flex-col sm:flex-row sm:items-center justify-between gap-2"
                 :class="selectedRoomModal?.is_overdue && selectedRoomModal?.room_status === 'occupied' ? 'bg-rose-50 border-rose-300 text-rose-900' : 'bg-blue-50 border-blue-200 text-blue-950'">
                <div class="text-xs">
                    <div class="font-bold uppercase tracking-wide text-[10px] opacity-75">Periodo de Estadía</div>
                    <div class="font-extrabold text-sm mt-0.5" x-text="selectedRoomModal?.remaining"></div>
                </div>
                <div class="sm:text-right text-[11px]">
                    <div><strong>Desde:</strong> <span x-text="selectedRoomModal?.check_in"></span></div>
                    <div><strong>Hasta:</strong> <span x-text="selectedRoomModal?.check_out"></span></div>
                </div>
            </div>

            <!-- Datos del Huésped -->
            <template x-if="selectedRoomModal?.has_reservation">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs bg-slate-50 p-3 rounded-xl border border-slate-200">
                    <div><span class="text-slate-500 block text-[10px]">Documento</span><strong x-text="selectedRoomModal?.guest_doc"></strong></div>
                    <div><span class="text-slate-500 block text-[10px]">Nacionalidad</span><strong x-text="selectedRoomModal?.nationality"></strong></div>
                    <div><span class="text-slate-500 block text-[10px]">Teléfono / WhatsApp</span><strong x-text="selectedRoomModal?.guest_phone"></strong></div>
                    <div><span class="text-slate-500 block text-[10px]">Correo</span><strong class="truncate block" x-text="selectedRoomModal?.guest_email"></strong></div>
                    <div class="sm:col-span-2 pt-1 border-t border-slate-200 flex flex-wrap justify-between gap-1">
                        <span>Ocupación: <strong x-text="selectedRoomModal?.adults + ' adulto(s), ' + selectedRoomModal?.children + ' niño(s)'"></strong></span>
                        <span>Saldo pendiente: <strong class="text-amber-700" x-text="'S/ ' + selectedRoomModal?.balance"></strong></span>
                    </div>
                </div>
            </template>

            <!-- Servicios extra -->
            <div class="space-y-1.5">
                <div class="text-xs font-bold text-slate-700">Servicios Extra Solicitados en esa Estadía:</div>
                <template x-if="!selectedRoomModal?.extras || selectedRoomModal?.extras?.length === 0">
                    <p class="text-xs text-slate-400 italic">No solicitó servicios adicionales durante esa estadía.</p>
                </template>
                <div class="max-h-28 overflow-y-auto space-y-1">
                    <template x-for="(ex, i) in selectedRoomModal?.extras" :key="i">
                        <div class="flex justify-between items-center text-xs bg-emerald-50/70 border border-emerald-200 px-2.5 py-1.5 rounded-lg">
                            <div>
                                <strong x-text="ex.qty + 'x'"></strong> <span x-text="ex.name"></span>
                                <span class="text-[10px] text-slate-500 block" x-show="ex.date" x-text="'Pedido: ' + ex.date"></span>
                            </div>
                            <strong class="text-emerald-800" x-text="'S/ ' + ex.total"></strong>
                        </div>
                    </template>
                </div>
            </div>

            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" @click="selectedRoomModal = null" class="btn btn-sm btn-ghost w-full sm:w-auto">Cerrar</button>
                <a :href="selectedRoomModal?.res_url" class="btn btn-sm btn-primary w-full sm:w-auto"
                   x-text="selectedRoomModal?.has_reservation ? 'Ver Reserva Completa →' : 'Ir a Housekeeping & Mantenimiento →'"></a>
            </div>
        </div>
    </div>
</div>
@endsection