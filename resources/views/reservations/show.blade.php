@extends('layouts.app')

@section('title', 'Reserva ' . $reservation->code . ' — LuxStay PMS')

@section('content')
<div class="space-y-6">
    <!-- Cabecera y Botón Ficha Policial PDF -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex flex-wrap justify-between items-center gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="badge badge-neutral">{{ $reservation->branch->name }}</span>
                <span class="badge badge-primary uppercase">{{ $reservation->status }}</span>
                @if($isStayClosedOrExpired)
                    <span class="badge badge-ghost font-semibold">Estadía Cerrada / Check-out Vencido</span>
                @endif
                @if($reservation->checkout_blocked_by_damage)
                    <span class="badge badge-error font-bold text-white">CHECK-OUT BLOQUEADO POR DESTROZO</span>
                @endif
            </div>
            <h1 class="text-2xl font-extrabold text-slate-900 mt-1">Reserva {{ $reservation->code }}</h1>
            <p class="text-xs text-slate-500">
                Titular: <strong>{{ $reservation->primaryGuest->full_name }}</strong> ({{ $reservation->primaryGuest->document_type }} {{ $reservation->primaryGuest->document_number }}) ·
                Habitación: <strong>{{ $reservation->room ? '#' . $reservation->room->room_number : 'Pendiente asignar' }}</strong> ({{ $reservation->roomType->name }}) ·
                Check-out programado: <strong>{{ $reservation->check_out_at->format('d/m/Y H:i') }}</strong>
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('reservations.police-pdf', $reservation) }}" class="btn btn-sm btn-neutral">
                <i data-lucide="file-badge" class="w-4 h-4 text-amber-400"></i> Exportar Ficha Policial PDF (Con DNI)
            </a>
        </div>
    </div>

    <!-- Acciones de Check-in / Check-out -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Columna 1: Operación de Habitación -->
        <div class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body space-y-4">
                <h2 class="card-title text-base">Control de Estadía y Habitación</h2>

                @if(in_array($reservation->status, ['pending_confirmation', 'confirmed']))
                    <form method="POST" action="{{ route('reservations.checkin', $reservation) }}" class="space-y-2">
                        @csrf
                        <label class="label"><span class="label-text text-xs font-semibold">Asignar Habitación Libre ({{ $reservation->roomType->name }})</span></label>
                        <select name="room_id" required class="select select-bordered select-sm w-full">
                            @foreach($availableRooms->where('room_type_id', $reservation->room_type_id) as $rm)
                                <option value="{{ $rm->id }}">Hab. #{{ $rm->room_number }} (Piso {{ $rm->floor }})</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-success btn-sm w-full text-white">Realizar Check-In</button>
                    </form>
                @endif

                @if($reservation->status === 'checked_in')
                    <form method="POST" action="{{ route('reservations.checkout', $reservation) }}">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm w-full" {{ $reservation->checkout_blocked_by_damage ? 'disabled' : '' }}>
                            Finalizar Check-Out (Liberar a Limpieza)
                        </button>
                    </form>

                    <!-- Cambio de Habitación con Bitácora por Desperfecto -->
                    <div class="divider text-xs">Cambio por Desperfecto</div>
                    <form method="POST" action="{{ route('reservations.change-room', $reservation) }}" class="space-y-2">
                        @csrf
                        <select name="new_room_id" required class="select select-bordered select-xs w-full">
                            <option value="">Nueva habitación libre...</option>
                            @foreach($availableRooms as $rm)
                                <option value="{{ $rm->id }}">Hab. #{{ $rm->room_number }} ({{ $rm->roomType->name }})</option>
                            @endforeach
                        </select>
                        <input type="text" name="reason" required placeholder="Motivo del desperfecto (ej. Fuga de agua)" class="input input-bordered input-xs w-full">
                        <button type="submit" class="btn btn-warning btn-xs w-full">Reubicar y Enviar Anterior a Mantenimiento</button>
                    </form>
                @endif

                @if(in_array($reservation->status, ['checked_out', 'cancelled', 'no_show']))
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600 space-y-1">
                        <div><strong>Estado final:</strong> {{ strtoupper($reservation->status) }}</div>
                        @if($reservation->actual_check_in_at)
                            <div><strong>Check-in real:</strong> {{ $reservation->actual_check_in_at->format('d/m/Y H:i') }}</div>
                        @endif
                        @if($reservation->actual_check_out_at)
                            <div><strong>Check-out real:</strong> {{ $reservation->actual_check_out_at->format('d/m/Y H:i') }}</div>
                        @endif
                    </div>
                @endif

                <!-- Cancelación Escalonada -->
                @if(in_array($reservation->status, ['pending_confirmation', 'confirmed']))
                    <div class="divider text-xs text-error">Cancelación / No-Show</div>
                    <div class="text-xs bg-rose-50 p-2.5 rounded border border-rose-200">
                        Horas al Check-in: <strong>{{ $cancellationPreview['hours_until_checkin'] }}h</strong> ·
                        Penalidad aplicable: <strong>{{ $cancellationPreview['penalty_percent'] }}%</strong> (S/ {{ number_format($cancellationPreview['penalty_amount_pen'], 2) }}) ·
                        Devolución: <strong>S/ {{ number_format($cancellationPreview['refund_amount_pen'], 2) }}</strong>
                    </div>
                    <form method="POST" action="{{ route('reservations.cancel', $reservation) }}" class="space-y-2">
                        @csrf
                        <input type="text" name="cancellation_reason" required placeholder="Motivo de cancelación..." class="input input-bordered input-xs w-full">
                        <label class="label cursor-pointer justify-start gap-2">
                            <input type="checkbox" name="is_no_show" value="1" class="checkbox checkbox-xs checkbox-error">
                            <span class="label-text text-xs">Marcar como No-Show (100% penalidad)</span>
                        </label>
                        <button type="submit" class="btn btn-error btn-xs w-full text-white">Ejecutar Cancelación</button>
                    </form>
                @endif
            </div>
        </div>

        <!-- Columna 2: Cuenta y Servicios Extra con Fecha y Hora -->
        <div class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body space-y-3">
                <h2 class="card-title text-base">Estado de Cuenta y Servicios Extra</h2>

                <div class="text-xs space-y-1 bg-slate-50 p-3 rounded-xl border border-slate-200">
                    <div class="flex justify-between"><span>Alojamiento:</span> <strong>S/ {{ number_format($reservation->room_subtotal_pen, 2) }}</strong></div>
                    <div class="flex justify-between"><span>Servicios Extra:</span> <strong>S/ {{ number_format($reservation->extras_total_pen, 2) }}</strong></div>
                    <div class="flex justify-between text-rose-700"><span>Cargos por Destrozos:</span> <strong>S/ {{ number_format($reservation->damages_total_pen, 2) }}</strong></div>
                    <div class="divider my-1"></div>
                    <div class="flex justify-between text-sm font-bold"><span>TOTAL CUENTA:</span> <span>S/ {{ number_format($reservation->grand_total_pen, 2) }}</span></div>
                    <div class="flex justify-between text-emerald-700 font-semibold"><span>TOTAL PAGADO:</span> <span>S/ {{ number_format($reservation->paid_total_pen, 2) }}</span></div>
                    <div class="flex justify-between text-amber-700 font-bold"><span>SALDO PENDIENTE:</span> <span>S/ {{ number_format($reservation->pendingBalancePen(), 2) }}</span></div>
                </div>

                <!-- Historial Cronológico de Servicios Extra (con fecha y hora) -->
                <div class="space-y-1.5">
                    <div class="text-xs font-bold text-slate-700">Detalle de Servicios Solicitados ({{ $extraServicesHistory->count() }}):</div>
                    @if($extraServicesHistory->isEmpty())
                        <p class="text-xs text-slate-400 italic">Sin servicios extra registrados en esta reserva.</p>
                    @else
                        <div class="max-h-40 overflow-y-auto space-y-1.5 pr-1">
                            @php
                                $stageNames = [
                                    'booking'      => 'Inicio reserva',
                                    'mid_stay'     => 'A mitad de estadía',
                                    'pre_checkout' => 'Antes de Check-out',
                                ];
                            @endphp
                            @foreach($extraServicesHistory as $item)
                                <div class="p-2 rounded-lg bg-blue-50/70 border border-blue-200 text-[11px]">
                                    <div class="flex justify-between font-bold text-slate-900">
                                        <span>{{ $item->quantity }}x {{ $item->service_name }}</span>
                                        <span class="text-blue-800">S/ {{ number_format($item->subtotal_pen, 2) }}</span>
                                    </div>
                                    <div class="text-[10px] text-slate-500 mt-0.5 flex justify-between">
                                        <span>Pedido: <strong>{{ \Carbon\Carbon::parse($item->created_at)->format('d/m/Y H:i') }}</strong></span>
                                        <span>{{ $stageNames[$item->added_stage] ?? $item->added_stage }}</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <!-- Solo permitir agregar servicios si la estadía sigue activa y no ha vencido su check-out -->
                @if(!$isStayClosedOrExpired)
                    <form method="POST" action="{{ route('reservations.extras.store', $reservation) }}" class="space-y-2 pt-2 border-t border-slate-100">
                        @csrf
                        <label class="label"><span class="label-text text-xs font-semibold">Añadir Servicio Extra a la Cuenta</span></label>
                        <select name="extra_service_id" class="select select-bordered select-xs w-full">
                            @foreach($extraServices as $srv)
                                <option value="{{ $srv->id }}">{{ $srv->name }} (S/ {{ number_format($srv->price_pen, 2) }})</option>
                            @endforeach
                        </select>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="number" name="quantity" value="1" min="1" max="20" class="input input-bordered input-xs w-full">
                            <select name="added_stage" class="select select-bordered select-xs w-full">
                                <option value="mid_stay">A mitad de estadía</option>
                                <option value="pre_checkout">Antes de Check-out</option>
                                <option value="booking">Inicio reserva</option>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-outline btn-xs w-full">+ Sumar Servicio a la Cuenta</button>
                    </form>
                @else
                    <div class="p-2.5 rounded-lg bg-slate-100 border border-slate-200 text-[11px] text-slate-500 text-center">
                        No se pueden agregar más servicios porque la estadía ya concluyó o pasó la fecha de Check-out.
                    </div>
                @endif
            </div>
        </div>

        <!-- Columna 3: Caja Multi-Moneda (Máx 3 Pagos) -->
        <div class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body space-y-3">
                <h2 class="card-title text-base">Pagos Registrados ({{ $reservation->payments->count() }}/3)</h2>

                <div class="space-y-1.5 max-h-40 overflow-y-auto">
                    @foreach($reservation->payments as $p)
                        <div class="text-xs p-2 rounded bg-emerald-50 border border-emerald-200">
                            <strong>#{{ $p->payer_slot }} {{ $p->payer_name }}</strong> · {{ strtoupper($p->payment_method) }}<br>
                            Pagó: <strong>{{ $p->currency }} {{ number_format($p->amount_original, 2) }}</strong> (S/ {{ number_format($p->amount_pen, 2) }})
                            @if($p->change_amount > 0)
                                · Vuelto: {{ $p->change_currency }} {{ number_format($p->change_amount, 2) }}
                            @endif
                        </div>
                    @endforeach
                </div>

                @if($reservation->payments->count() < 3 && $reservation->pendingBalancePen() > 0)
                    <form method="POST" action="{{ route('reservations.payments.store', $reservation) }}" class="space-y-2 pt-2 border-t border-slate-100">
                        @csrf
                        <input type="text" name="payer_name" placeholder="Nombre del pagador" class="input input-bordered input-xs w-full">
                        <div class="grid grid-cols-2 gap-2">
                            <select name="payment_method" class="select select-bordered select-xs w-full">
                                <option value="cash">Efectivo</option>
                                <option value="card">Tarjeta</option>
                                <option value="transfer">Transferencia</option>
                            </select>
                            <select name="currency" class="select select-bordered select-xs w-full">
                                <option value="PEN">PEN (S/)</option>
                                <option value="USD">USD ($)</option>
                                <option value="EUR">EUR (€)</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="number" step="0.01" name="amount_original" placeholder="Monto neto" required class="input input-bordered input-xs w-full">
                            <input type="number" step="0.01" name="cash_tendered" placeholder="Recibido (opcional)" class="input input-bordered input-xs w-full">
                        </div>
                        <select name="change_currency" class="select select-bordered select-xs w-full">
                            <option value="PEN">Vuelto en Soles (PEN)</option>
                            <option value="USD">Vuelto en USD</option>
                            <option value="EUR">Vuelto en EUR</option>
                        </select>
                        <button type="submit" class="btn btn-neutral btn-xs w-full">Registrar Abono / Pago</button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    <!-- Sección de Destrozos en Habitación y Firma Digital de Acta de Cargo -->
    <div class="card bg-white shadow-sm border border-rose-200">
        <div class="card-body space-y-4">
            <h2 class="card-title text-base text-rose-800">
                <i data-lucide="shield-alert" class="w-5 h-5"></i> Registro de Destrozos en Habitación y Acta de Cargo Digital
            </h2>

            @if($reservation->room_id && !$isStayClosedOrExpired)
                <form method="POST" action="{{ route('reservations.damages.store', $reservation) }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 bg-rose-50/50 p-3 rounded-xl border border-rose-200">
                    @csrf
                    <select name="damage_catalog_id" class="select select-bordered select-xs w-full">
                        <option value="">Catálogo base (opcional)...</option>
                        @foreach($damageCatalog as $dc)
                            <option value="{{ $dc->id }}">{{ $dc->item_name }} (Ref: S/ {{ $dc->suggested_penalty_pen }})</option>
                        @endforeach
                    </select>
                    <input type="text" name="description" required placeholder="Descripción corta del destrozo" class="input input-bordered input-xs w-full">
                    <input type="number" step="0.01" name="penalty_amount_pen" required placeholder="Monto penalidad libre (S/)" class="input input-bordered input-xs w-full">
                    <input type="text" name="staff_note" required placeholder="Nota obligatoria explicando gravedad..." class="input input-bordered input-xs w-full">
                    <div class="md:col-span-4 flex justify-end">
                        <button type="submit" class="btn btn-error btn-xs text-white">Registrar Destrozo y Bloquear Check-Out</button>
                    </div>
                </form>
            @elseif($isStayClosedOrExpired)
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-500">
                    El registro de nuevos destrozos está deshabilitado porque esta reserva ya finalizó (Check-out realizado o fecha de salida vencida).
                </div>
            @endif

            @foreach($reservation->damages as $dmg)
                <div class="p-4 rounded-xl border border-slate-200 flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                    <div>
                        <div class="font-bold text-sm text-slate-900">{{ $dmg->description }} — <span class="text-rose-700">S/ {{ number_format($dmg->penalty_amount_pen, 2) }}</span></div>
                        <div class="text-xs text-slate-600">Nota del personal: {{ $dmg->staff_note }}</div>
                        <span class="badge badge-xs mt-1 {{ $dmg->resolution_status === 'pending' ? 'badge-error' : 'badge-success' }}">
                            Estado: {{ strtoupper($dmg->resolution_status) }}
                        </span>
                    </div>

                    @if($dmg->resolution_status === 'pending')
                        <div x-data="signatureBox({{ $dmg->id }})" class="w-full md:w-80 bg-slate-50 p-2 rounded-lg border border-slate-300">
                            <div class="text-[11px] font-semibold mb-1">Firma del Huésped (Acta de Cargo):</div>
                            <canvas x-ref="canvas" class="w-full h-24 bg-white border border-slate-300 rounded"></canvas>
                            <form method="POST" action="{{ route('damages.sign-act', $dmg) }}" @submit="saveSignature($event)" class="flex justify-between mt-1.5">
                                @csrf
                                <input type="hidden" name="signature_base64" x-model="dataUrl">
                                <button type="button" @click="clear()" class="btn btn-xs btn-ghost">Limpiar</button>
                                <button type="submit" class="btn btn-xs btn-neutral">Firmar y Desbloquear Check-Out</button>
                            </form>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function signatureBox(id) {
    return {
        pad: null,
        dataUrl: '',
        init() {
            this.pad = new SignaturePad(this.$refs.canvas);
        },
        clear() {
            this.pad.clear();
        },
        saveSignature(e) {
            if (this.pad.isEmpty()) {
                e.preventDefault();
                Swal.fire('Firma requerida', 'El huésped debe firmar en el recuadro para validar el Acta de Cargo.', 'warning');
                return;
            }
            this.dataUrl = this.pad.toDataURL('image/png');
        }
    };
}
</script>
@endpush