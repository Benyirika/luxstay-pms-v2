@extends('layouts.app')

@section('title', 'Reserva ' . $reservation->code . ' — LuxStay PMS')

@section('content')
@php
    $usdBuy  = $usdRate ? (float) $usdRate->buy_rate : 3.50;
    $usdSell = $usdRate ? (float) $usdRate->sell_rate : 3.60;
    $eurBuy  = $eurRate ? (float) $eurRate->buy_rate : 3.80;
    $eurSell = $eurRate ? (float) $eurRate->sell_rate : 3.92;

    $grandPen   = (float) $reservation->grand_total_pen;
    $paidPen    = (float) $reservation->paid_total_pen;
    $pendingPen = (float) $reservation->pendingBalancePen();
@endphp

<div class="space-y-6">
    @if(session('change_alert'))
        <div class="alert bg-emerald-600 text-white shadow-lg border-2 border-emerald-300">
            <i data-lucide="banknote" class="w-7 h-7 shrink-0"></i>
            <div>
                <div class="font-extrabold text-base">¡ATENCIÓN CAJA — ENTREGAR VUELTO AL CLIENTE!</div>
                <div class="text-sm">Monto exacto a devolver en mano: <strong class="underline text-lg">{{ session('change_alert') }}</strong></div>
            </div>
        </div>
    @endif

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
                Check-in: <strong>{{ $reservation->check_in_at->format('d/m/Y H:i') }}</strong> ·
                Check-out: <strong>{{ $reservation->check_out_at->format('d/m/Y H:i') }}</strong>
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('reservations.police-pdf', $reservation) }}" class="btn btn-sm btn-neutral">
                <i data-lucide="file-badge" class="w-4 h-4 text-amber-400"></i> Exportar Ficha Policial PDF (Con DNI)
            </a>
        </div>
    </div>

    <!-- 3 Columnas Principales -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Columna 1: Operación de Habitación -->
        <div class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body space-y-4">
                <h2 class="card-title text-base">Control de Estadía y Habitación</h2>

                @if($reservation->status === 'pending_confirmation')
                    <form method="POST" action="{{ route('reservations.confirm', $reservation) }}" class="p-3 rounded-xl bg-blue-50 border border-blue-200 space-y-2">
                        @csrf
                        <div class="text-xs font-bold text-blue-900">1. Aprobar / Confirmar Pre-Reserva Web</div>
                        <select name="room_id" class="select select-bordered select-xs w-full bg-white">
                            <option value="">Pre-asignar habitación (opcional)...</option>
                            @foreach($availableRooms->where('room_type_id', $reservation->room_type_id) as $rm)
                                <option value="{{ $rm->id }}">Hab. #{{ $rm->room_number }} (Piso {{ $rm->floor }})</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-primary btn-xs w-full">✓ Confirmar Reserva al Cliente</button>
                    </form>
                @endif

                @if(in_array($reservation->status, ['pending_confirmation', 'confirmed']))
                    <form method="POST" action="{{ route('reservations.checkin', $reservation) }}" class="space-y-2">
                        @csrf
                        <label class="label"><span class="label-text text-xs font-semibold">Asignar Habitación Libre ({{ $reservation->roomType->name }})</span></label>
                        <select name="room_id" required class="select select-bordered select-sm w-full">
                            @foreach($availableRooms->where('room_type_id', $reservation->room_type_id) as $rm)
                                <option value="{{ $rm->id }}" {{ $reservation->room_id === $rm->id ? 'selected' : '' }}>
                                    Hab. #{{ $rm->room_number }} (Piso {{ $rm->floor }})
                                </option>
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
                        @if($reservation->cancellation_reason)
                            <div class="text-rose-700 pt-1"><strong>Motivo:</strong> {{ $reservation->cancellation_reason }}</div>
                        @endif
                    </div>
                @endif

                <!-- Cancelación / Rechazo Desplegable con Fecha de Check-in Explícita -->
                @if(in_array($reservation->status, ['pending_confirmation', 'confirmed']))
                    <details class="pt-2 border-t border-slate-100 group">
                        <summary class="text-xs font-bold text-rose-700 cursor-pointer select-none flex items-center justify-between py-1">
                            <span>Opciones de Rechazo / Cancelación</span>
                            <span class="text-[10px] font-normal text-slate-400 group-open:hidden">Mostrar ▼</span>
                        </summary>
                        <div class="mt-2 space-y-2">
                            <div class="text-[11px] bg-rose-50 p-2.5 rounded-lg border border-rose-200 space-y-0.5 text-rose-950">
                                <div><strong>Check-in programado:</strong> {{ $reservation->check_in_at->format('d/m/Y H:i') }} (Faltan <strong>{{ $cancellationPreview['hours_until_checkin'] }}h</strong>)</div>
                                <div>Penalidad por cancelar hoy: <strong>{{ $cancellationPreview['penalty_percent'] }}%</strong> (S/ {{ number_format($cancellationPreview['penalty_amount_pen'], 2) }})</div>
                                <div>Reembolso si cancela hoy: <strong>S/ {{ number_format($cancellationPreview['refund_amount_pen'], 2) }}</strong></div>
                            </div>
                            <form method="POST" action="{{ route('reservations.cancel', $reservation) }}" class="space-y-2">
                                @csrf
                                <input type="text" name="cancellation_reason" required placeholder="Justificación obligatoria para el cliente..." class="input input-bordered input-xs w-full">
                                <label class="label cursor-pointer justify-start gap-2 py-0">
                                    <input type="checkbox" name="is_no_show" value="1" class="checkbox checkbox-xs checkbox-error">
                                    <span class="label-text text-xs">Marcar como No-Show (100% penalidad)</span>
                                </label>
                                <button type="submit" class="btn btn-error btn-xs w-full text-white">Rechazar / Cancelar Reserva</button>
                            </form>
                        </div>
                    </details>
                @endif
            </div>
        </div>

        <!-- Columna 2: Estado de Cuenta Multi-Divisa y Servicios Extra -->
        <div class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body space-y-3">
                <h2 class="card-title text-base">Estado de Cuenta y Servicios Extra</h2>

                <!-- Resumen en Soles + Equivalencias en USD y EUR -->
                <div class="text-xs space-y-1 bg-slate-50 p-3 rounded-xl border border-slate-200">
                    <div class="flex justify-between"><span>Alojamiento:</span> <strong>S/ {{ number_format($reservation->room_subtotal_pen, 2) }}</strong></div>
                    <div class="flex justify-between"><span>Servicios Extra:</span> <strong>S/ {{ number_format($reservation->extras_total_pen, 2) }}</strong></div>
                    <div class="flex justify-between text-rose-700"><span>Cargos por Destrozos:</span> <strong>S/ {{ number_format($reservation->damages_total_pen, 2) }}</strong></div>
                    <div class="divider my-1"></div>

                    <div class="flex justify-between items-baseline text-sm font-extrabold text-slate-900">
                        <span>TOTAL CUENTA:</span>
                        <div class="text-right">
                            <div>S/ {{ number_format($grandPen, 2) }}</div>
                            <div class="text-[10px] font-semibold text-slate-500">
                                $ {{ number_format($grandPen / $usdBuy, 2) }} USD · € {{ number_format($grandPen / $eurBuy, 2) }} EUR
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-between items-baseline text-emerald-700 font-bold pt-1">
                        <span>TOTAL PAGADO:</span>
                        <div class="text-right">
                            <div>S/ {{ number_format($paidPen, 2) }}</div>
                            <div class="text-[10px] font-normal text-emerald-600">
                                $ {{ number_format($paidPen / $usdBuy, 2) }} USD · € {{ number_format($paidPen / $eurBuy, 2) }} EUR
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-between items-baseline text-amber-800 font-extrabold pt-1 border-t border-slate-200">
                        <span>SALDO PENDIENTE:</span>
                        <div class="text-right">
                            <div class="text-sm">S/ {{ number_format($pendingPen, 2) }}</div>
                            <div class="text-[10px] font-bold text-amber-700">
                                $ {{ number_format($pendingPen / $usdBuy, 2) }} USD · € {{ number_format($pendingPen / $eurBuy, 2) }} EUR
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Historial Cronológico de Servicios Extra -->
                <div class="space-y-1.5">
                    <div class="text-xs font-bold text-slate-700">Servicios Solicitados ({{ $extraServicesHistory->count() }}):</div>
                    @if($extraServicesHistory->isEmpty())
                        <p class="text-xs text-slate-400 italic">Sin servicios extra registrados en esta reserva.</p>
                    @else
                        <div class="max-h-36 overflow-y-auto space-y-1.5 pr-1">
                            @foreach($extraServicesHistory as $item)
                                <div class="p-2 rounded-lg bg-blue-50/70 border border-blue-200 text-[11px]">
                                    <div class="flex justify-between font-bold text-slate-900">
                                        <span>{{ $item->quantity }}x {{ $item->service_name }}</span>
                                        <span class="text-blue-800">S/ {{ number_format($item->subtotal_pen, 2) }}</span>
                                    </div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">
                                        Registrado: <strong>{{ \Carbon\Carbon::parse($item->created_at)->format('d/m/Y H:i') }}</strong>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <!-- Añadir Servicio Extra (Selector ancho completo + Cantidad abajo) -->
                @if(!$isStayClosedOrExpired)
                    <form method="POST" action="{{ route('reservations.extras.store', $reservation) }}" class="space-y-2 pt-2 border-t border-slate-100">
                        @csrf
                        <label class="label py-0"><span class="label-text text-xs font-semibold">Añadir Servicio Extra a la Cuenta</span></label>
                        <select name="extra_service_id" class="select select-bordered select-sm w-full font-medium">
                            @foreach($extraServices as $srv)
                                <option value="{{ $srv->id }}">{{ $srv->name }} — S/ {{ number_format($srv->price_pen, 2) }}</option>
                            @endforeach
                        </select>
                        <div class="flex items-center gap-2">
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="text-xs font-semibold text-slate-600">Cant.:</span>
                                <input type="number" name="quantity" value="1" min="1" max="20" title="Cantidad" class="input input-bordered input-sm w-16 text-center font-bold">
                            </div>
                            <button type="submit" class="btn btn-outline btn-sm flex-1">+ Sumar a la Cuenta</button>
                        </div>
                    </form>
                @else
                    <div class="p-2.5 rounded-lg bg-slate-100 border border-slate-200 text-[11px] text-slate-500 text-center">
                        No se pueden agregar más servicios porque la estadía ya concluyó o pasó la fecha de Check-out.
                    </div>
                @endif
            </div>
        </div>

        <!-- Columna 3: Caja Multi-Moneda con Calculadora Instantánea y Vuelto Automático -->
        <div class="card bg-white shadow-sm border border-slate-200" x-data="{
            pendingPen: {{ $pendingPen }},
            usdBuy: {{ $usdBuy }},
            usdSell: {{ $usdSell }},
            eurBuy: {{ $eurBuy }},
            eurSell: {{ $eurSell }},
            payCurrency: 'PEN',
            amountDelivered: '',
            changeCurrency: 'PEN',

            get rateForPay() {
                if (this.payCurrency === 'USD') return this.usdBuy;
                if (this.payCurrency === 'EUR') return this.eurBuy;
                return 1;
            },
            get deliveredNum() {
                const v = parseFloat(this.amountDelivered);
                return isNaN(v) || v < 0 ? 0 : v;
            },
            get equivalentPen() {
                return +(this.deliveredNum * this.rateForPay).toFixed(2);
            },
            get remainingAfterPen() {
                return Math.max(0, +(this.pendingPen - this.equivalentPen).toFixed(2));
            },
            get changePen() {
                return Math.max(0, +(this.equivalentPen - this.pendingPen).toFixed(2));
            },
            get changeInTargetCurrency() {
                if (this.changePen <= 0) return 0;
                if (this.changeCurrency === 'USD') return +(this.changePen / this.usdSell).toFixed(2);
                if (this.changeCurrency === 'EUR') return +(this.changePen / this.eurSell).toFixed(2);
                return this.changePen;
            },
            fillExactPending() {
                if (this.payCurrency === 'PEN') this.amountDelivered = this.pendingPen.toFixed(2);
                else if (this.payCurrency === 'USD') this.amountDelivered = (this.pendingPen / this.usdBuy).toFixed(2);
                else this.amountDelivered = (this.pendingPen / this.eurBuy).toFixed(2);
            }
        }">
            <div class="card-body space-y-3">
                <h2 class="card-title text-base">Pagos Registrados ({{ $reservation->payments->count() }}/3)</h2>

                <div class="space-y-1.5 max-h-40 overflow-y-auto">
                    @forelse($reservation->payments as $p)
                        <div class="text-xs p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 space-y-0.5">
                            <div class="flex justify-between">
                                <strong>#{{ $p->payer_slot }} {{ $p->payer_name }}</strong>
                                <span class="badge badge-xs badge-neutral">{{ strtoupper($p->payment_method) }}</span>
                            </div>
                            <div>
                                Aplicado a deuda: <strong>{{ $p->currency }} {{ number_format($p->amount_original, 2) }}</strong>
                                <span class="text-slate-500">(S/ {{ number_format($p->amount_pen, 2) }})</span>
                            </div>
                            @if((float) $p->change_amount > 0)
                                <div class="mt-1 px-2 py-1 rounded bg-amber-200/80 text-amber-950 font-extrabold text-[11px]">
                                    Vuelto entregado: {{ $p->change_currency }} {{ number_format($p->change_amount, 2) }}
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="text-xs text-slate-400 italic">Aún no se han registrado pagos en esta reserva.</p>
                    @endforelse
                </div>

                @if($reservation->payments->count() < 3 && $pendingPen > 0.009)
                    <form method="POST" action="{{ route('reservations.payments.store', $reservation) }}" class="space-y-2.5 pt-2 border-t border-slate-100">
                        @csrf
                        <div class="p-2 rounded-lg bg-slate-100 text-[11px] flex justify-between items-center">
                            <span class="font-semibold text-slate-600">Deuda actual:</span>
                            <span class="font-extrabold text-slate-900">
                                S/ {{ number_format($pendingPen, 2) }} | $ {{ number_format($pendingPen / $usdBuy, 2) }} | € {{ number_format($pendingPen / $eurBuy, 2) }}
                            </span>
                        </div>

                        <input type="text" name="payer_name" placeholder="Nombre del pagador (opcional, por defecto titular)" class="input input-bordered input-xs w-full">

                        <div class="grid grid-cols-2 gap-2">
                            <select name="payment_method" class="select select-bordered select-xs w-full">
                                <option value="cash">Efectivo</option>
                                <option value="card">Tarjeta</option>
                                <option value="transfer">Transferencia</option>
                            </select>
                            <select name="currency" x-model="payCurrency" class="select select-bordered select-xs w-full font-bold">
                                <option value="PEN">Paga en PEN (S/)</option>
                                <option value="USD">Paga en USD ($)</option>
                                <option value="EUR">Paga en EUR (€)</option>
                            </select>
                        </div>

                        <div>
                            <div class="flex justify-between items-center mb-1">
                                <label class="text-[11px] font-bold text-slate-700">Monto que entrega el cliente:</label>
                                <button type="button" @click="fillExactPending()" class="text-[10px] text-primary underline font-semibold">Cobrar monto exacto</button>
                            </div>
                            <input type="number" step="0.01" min="0.01" name="amount_original" x-model="amountDelivered"
                                   placeholder="Ej. 220.00" required class="input input-bordered input-sm w-full font-extrabold text-base">
                        </div>

                        <!-- Calculadora en Vivo de Equivalencia, Restante y Vuelto -->
                        <div x-show="deliveredNum > 0" x-cloak class="p-2.5 rounded-xl border text-xs space-y-1"
                             :class="changePen > 0 ? 'bg-emerald-50 border-emerald-400 text-emerald-950' : 'bg-blue-50 border-blue-200 text-blue-950'">
                            <div class="flex justify-between">
                                <span>Equivalente en Soles (TC <span x-text="rateForPay.toFixed(4)"></span>):</span>
                                <strong>S/ <span x-text="equivalentPen.toFixed(2)"></span></strong>
                            </div>

                            <template x-if="remainingAfterPen > 0">
                                <div class="flex justify-between text-amber-800 font-bold pt-1 border-t border-blue-200/70">
                                    <span>Quedará faltando:</span>
                                    <span>
                                        S/ <span x-text="remainingAfterPen.toFixed(2)"></span>
                                        ($ <span x-text="(remainingAfterPen / usdBuy).toFixed(2)"></span>)
                                    </span>
                                </div>
                            </template>

                            <template x-if="changePen > 0">
                                <div class="pt-1 border-t border-emerald-300 space-y-1.5">
                                    <div class="flex justify-between font-extrabold text-sm text-emerald-800">
                                        <span>VUELTO A DEVOLVER:</span>
                                        <span x-text="changeCurrency + ' ' + changeInTargetCurrency.toFixed(2)"></span>
                                    </div>
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[11px]">Entregar vuelto en:</span>
                                        <select name="change_currency" x-model="changeCurrency" class="select select-bordered select-xs bg-white font-bold">
                                            <option value="PEN">Soles (PEN)</option>
                                            <option value="USD">Dólares (USD)</option>
                                            <option value="EUR">Euros (EUR)</option>
                                        </select>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <button type="submit" class="btn btn-neutral btn-sm w-full">Registrar Pago</button>
                    </form>
                @elseif($pendingPen <= 0.009)
                    <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-800 font-semibold text-center">
                        ✓ Cuenta saldada al 100%. Si agregas nuevos servicios o cargos, el cobro se habilitará automáticamente.
                    </div>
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