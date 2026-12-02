@extends('layouts.app')

@section('title', 'Nueva Reserva (6 Pasos) — LuxStay PMS')

@section('content')
@php
    $roomTypesJson = $roomTypes->map(fn($rt) => [
        'id' => $rt->id,
        'name' => $rt->name,
        'description' => $rt->description,
        'max_adults' => $rt->max_adults,
        'max_children' => $rt->max_children,
        'base_price_pen' => (float) $rt->base_price_pen,
    ])->values();

    $extrasJson = $extraServices->map(fn($es) => [
        'id' => $es->id,
        'name' => $es->name,
        'category' => $es->category,
        'price_pen' => (float) $es->price_pen,
    ])->values();
@endphp

<div class="max-w-5xl mx-auto" x-data="reservationWizard({
    roomTypes: @js($roomTypesJson),
    extras: @js($extrasJson),
    usdBuy: {{ (float) ($usdRate->buy_rate ?? 3.70) }},
    usdSell: {{ (float) ($usdRate->sell_rate ?? 3.82) }},
    eurBuy: {{ (float) ($eurRate->buy_rate ?? 4.00) }},
    eurSell: {{ (float) ($eurRate->sell_rate ?? 4.18) }}
})">

    <!-- Barra de Progreso Persistente (6 Pasos) -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-6">
        <div class="flex items-center justify-between mb-3">
            <h1 class="text-xl font-bold text-slate-900">Asistente de Reserva</h1>
            <span class="badge badge-neutral">Paso <span x-text="step"></span> de 6</span>
        </div>

        <ul class="steps steps-horizontal w-full text-xs">
            <li class="step cursor-pointer" :class="step >= 1 ? 'step-primary font-semibold' : ''" @click="goToStep(1)">1. Fechas y Sede</li>
            <li class="step cursor-pointer" :class="step >= 2 ? 'step-primary font-semibold' : ''" @click="goToStep(2)">2. Habitación</li>
            <li class="step cursor-pointer" :class="step >= 3 ? 'step-primary font-semibold' : ''" @click="goToStep(3)">3. Servicios Extra</li>
            <li class="step cursor-pointer" :class="step >= 4 ? 'step-primary font-semibold' : ''" @click="goToStep(4)">4. Huéspedes y DNI</li>
            <li class="step cursor-pointer" :class="step >= 5 ? 'step-primary font-semibold' : ''" @click="goToStep(5)">5. Pagos y Divisas</li>
            <li class="step cursor-pointer" :class="step >= 6 ? 'step-primary font-semibold' : ''" @click="goToStep(6)">6. Confirmar</li>
        </ul>
    </div>

    <form method="POST" action="{{ route('reservations.store') }}" enctype="multipart/form-data" @submit="prepareSubmit($event)">
        @csrf

        <!-- PASO 1: FECHAS Y SEDE -->
        <div x-show="step === 1" x-transition class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body space-y-4">
                <h2 class="card-title text-lg">Paso 1: Elección de Fechas y Sede</h2>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="form-control">
                        <label class="label"><span class="label-text font-semibold">Sede Hotelera</span></label>
                        <select name="branch_id" x-model="branchId" class="select select-bordered w-full" required>
                            @foreach($branches as $b)
                                <option value="{{ $b->id }}">{{ $b->name }} ({{ $b->city }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-control">
                        <label class="label"><span class="label-text font-semibold">Fecha y Hora de Ingreso</span></label>
                        <input type="datetime-local" name="check_in_at" x-model="checkIn" @change="recalculateNights()" required class="input input-bordered w-full">
                    </div>

                    <div class="form-control">
                        <label class="label"><span class="label-text font-semibold">Fecha y Hora de Salida</span></label>
                        <input type="datetime-local" name="check_out_at" x-model="checkOut" @change="recalculateNights()" required class="input input-bordered w-full">
                    </div>
                </div>

                <div class="alert bg-slate-50 border border-slate-200 text-sm">
                    <i data-lucide="moon" class="w-5 h-5 text-amber-500"></i>
                    <span>Estadía calculada: <strong x-text="nights"></strong> noche(s).</span>
                </div>

                <div class="card-actions justify-end">
                    <button type="button" @click="nextStep()" class="btn btn-primary">Siguiente: Elegir Habitación →</button>
                </div>
            </div>
        </div>

        <!-- PASO 2: HABITACIÓN Y CAPACIDAD ESTRICTA (ADULTOS + MÁX 1 NIÑO) -->
        <div x-show="step === 2" x-transition class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body space-y-4">
                <h2 class="card-title text-lg">Paso 2: Tipo de Habitación y Ocupantes</h2>
                <p class="text-xs text-slate-500">Regla estricta: Cada habitación admite su límite de adultos más <strong>máximo 1 niño adicional</strong>.</p>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <template x-for="rt in roomTypes" :key="rt.id">
                        <div @click="selectRoomType(rt)"
                             :class="selectedRoomType && selectedRoomType.id === rt.id ? 'border-primary bg-blue-50/40 ring-2 ring-primary/30' : 'border-slate-200 hover:border-slate-400'"
                             class="p-4 rounded-xl border-2 cursor-pointer transition">
                            <div class="flex justify-between items-start">
                                <h3 class="font-bold text-slate-900" x-text="rt.name"></h3>
                                <span class="badge badge-neutral badge-sm">S/ <span x-text="rt.base_price_pen.toFixed(2)"></span>/noche</span>
                            </div>
                            <p class="text-xs text-slate-500 mt-1" x-text="rt.description"></p>
                            <div class="mt-3 text-xs font-semibold text-slate-700">
                                Capacidad: Máx. <span x-text="rt.max_adults"></span> adulto(s) + <span x-text="rt.max_children"></span> niño
                            </div>
                        </div>
                    </template>
                </div>

                <input type="hidden" name="room_type_id" :value="selectedRoomType ? selectedRoomType.id : ''">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2 border-t border-slate-100" x-show="selectedRoomType">
                    <div class="form-control">
                        <label class="label">
                            <span class="label-text font-semibold">Cantidad de Adultos (Incluye al Titular)</span>
                            <span class="label-text-alt text-xs" x-text="'Máx: ' + (selectedRoomType?.max_adults ?? 1)"></span>
                        </label>
                        <input type="number" name="adults_count" x-model.number="adultsCount" min="1" :max="selectedRoomType?.max_adults ?? 1" @change="syncCompanions()" required class="input input-bordered w-full">
                    </div>

                    <div class="form-control">
                        <label class="label">
                            <span class="label-text font-semibold">Cantidad de Niños (Máximo 1 adicional)</span>
                        </label>
                        <select name="children_count" x-model.number="childrenCount" @change="syncCompanions()" class="select select-bordered w-full">
                            <option :value="0">0 niños</option>
                            <option :value="1">1 niño adicional</option>
                        </select>
                    </div>
                </div>

                <div class="card-actions justify-between">
                    <button type="button" @click="step = 1" class="btn btn-ghost">← Anterior</button>
                    <button type="button" @click="nextStep()" class="btn btn-primary">Siguiente: Servicios Extra →</button>
                </div>
            </div>
        </div>

        <!-- PASO 3: SERVICIOS EXTRA (EDITABLES EN CUALQUIER MOMENTO) -->
        <div x-show="step === 3" x-transition class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body space-y-4">
                <h2 class="card-title text-lg">Paso 3: Servicios Adicionales (Opcionales)</h2>
                <p class="text-xs text-slate-500">También podrás añadir más servicios a mitad de estadía o antes del check-out.</p>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3" x-auto-animate>
                    <template x-for="(srv, idx) in extras" :key="srv.id">
                        <div class="flex items-center justify-between p-3 rounded-xl border border-slate-200 bg-slate-50">
                            <div>
                                <div class="font-semibold text-sm text-slate-900" x-text="srv.name"></div>
                                <div class="text-xs text-slate-500">S/ <span x-text="srv.price_pen.toFixed(2)"></span> c/u</div>
                            </div>
                            <div class="flex items-center gap-2">
                                <input type="hidden" :name="'extras['+idx+'][id]'" :value="srv.id">
                                <input type="number" :name="'extras['+idx+'][qty]'" x-model.number="selectedExtras[srv.id]" min="0" max="20" class="input input-bordered input-sm w-20 text-center">
                            </div>
                        </div>
                    </template>
                </div>

                <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-sm flex justify-between">
                    <span>Subtotal Habitación + Extras:</span>
                    <strong class="text-slate-900">S/ <span x-text="grandTotalPen().toFixed(2)"></span></strong>
                </div>

                <div class="card-actions justify-between">
                    <button type="button" @click="step = 2" class="btn btn-ghost">← Anterior</button>
                    <button type="button" @click="nextStep()" class="btn btn-primary">Siguiente: Datos Policiales y DNI →</button>
                </div>
            </div>
        </div>

        <!-- PASO 4: DATOS DEL REPRESENTANTE (CON ESCANEO DNI) Y ACOMPAÑANTES -->
        <div x-show="step === 4" x-transition class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body space-y-5">
                <h2 class="card-title text-lg">Paso 4: Registro Obligatorio de Huéspedes (Reporte Policial)</h2>

                <!-- Titular / Representante -->
                <div class="p-4 rounded-xl border border-slate-300 bg-slate-50 space-y-3">
                    <h3 class="font-bold text-sm text-slate-900 uppercase">1. Titular / Representante de la Habitación</h3>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div class="form-control">
                            <label class="label"><span class="label-text text-xs font-semibold">Tipo Documento *</span></label>
                            <select name="primary[document_type]" x-model="primary.document_type" class="select select-bordered select-sm w-full" required>
                                <option value="DNI">DNI</option>
                                <option value="PASAPORTE">Pasaporte</option>
                                <option value="CE">Carné Extranjería</option>
                                <option value="RUC">RUC</option>
                            </select>
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text text-xs font-semibold">N° Documento *</span></label>
                            <input type="text" name="primary[document_number]" x-model="primary.document_number" required class="input input-bordered input-sm w-full">
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text text-xs font-semibold">Nacionalidad *</span></label>
                            <input type="text" name="primary[nationality]" x-model="primary.nationality" required class="input input-bordered input-sm w-full">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div class="form-control md:col-span-2">
                            <label class="label"><span class="label-text text-xs font-semibold">Apellidos y Nombres Completos *</span></label>
                            <input type="text" name="primary[full_name]" x-model="primary.full_name" required class="input input-bordered input-sm w-full">
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text text-xs font-semibold">Fecha de Nacimiento *</span></label>
                            <input type="date" name="primary[birth_date]" x-model="primary.birth_date" required class="input input-bordered input-sm w-full">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div class="form-control">
                            <label class="label"><span class="label-text text-xs font-semibold">Ciudad de Procedencia *</span></label>
                            <input type="text" name="primary[origin_city]" x-model="primary.origin_city" placeholder="Ej. Lima" required class="input input-bordered input-sm w-full">
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text text-xs font-semibold">Ciudad de Destino *</span></label>
                            <input type="text" name="primary[destination_city]" x-model="primary.destination_city" placeholder="Ej. Machu Picchu" required class="input input-bordered input-sm w-full">
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text text-xs font-semibold">Placa de Vehículo (Si aplica)</span></label>
                            <input type="text" name="primary[vehicle_plate]" x-model="primary.vehicle_plate" placeholder="Ej. X1A-452" class="input input-bordered input-sm w-full uppercase">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div class="form-control">
                            <label class="label"><span class="label-text text-xs font-semibold">Teléfono</span></label>
                            <input type="text" name="primary[phone]" x-model="primary.phone" class="input input-bordered input-sm w-full">
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text text-xs font-semibold">Correo Electrónico</span></label>
                            <input type="email" name="primary[email]" x-model="primary.email" class="input input-bordered input-sm w-full">
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text text-xs font-semibold text-rose-700">Escaneo / Foto DNI Titular * (PDF Policial)</span></label>
                            <input type="file" name="primary_id_scan" accept="image/jpeg,image/png,image/webp" required class="file-input file-input-bordered file-input-sm w-full">
                        </div>
                    </div>
                </div>

                <!-- Acompañantes y Niño (Generados automáticamente según capacidad) -->
                <div x-show="companions.length > 0" class="space-y-3" x-auto-animate>
                    <h3 class="font-bold text-sm text-slate-900 uppercase">2. Acompañantes Registrados (<span x-text="companions.length"></span>)</h3>
                    <template x-for="(comp, idx) in companions" :key="idx">
                        <div class="p-3 rounded-xl border border-slate-200 bg-white grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                            <input type="hidden" :name="'companions['+idx+'][role]'" :value="comp.role">
                            <div class="form-control">
                                <label class="label"><span class="label-text text-xs font-semibold" x-text="comp.role === 'child' ? 'Niño Adicional - Tipo Doc' : 'Acompañante #'+(idx+1)+' - Tipo Doc'"></span></label>
                                <select :name="'companions['+idx+'][document_type]'" x-model="comp.document_type" class="select select-bordered select-sm w-full" required>
                                    <option value="DNI">DNI</option>
                                    <option value="PASAPORTE">Pasaporte</option>
                                    <option value="CE">CE</option>
                                </select>
                            </div>
                            <div class="form-control">
                                <label class="label"><span class="label-text text-xs font-semibold">N° Documento *</span></label>
                                <input type="text" :name="'companions['+idx+'][document_number]'" x-model="comp.document_number" required class="input input-bordered input-sm w-full">
                            </div>
                            <div class="form-control">
                                <label class="label"><span class="label-text text-xs font-semibold">Nombres Completos *</span></label>
                                <input type="text" :name="'companions['+idx+'][full_name]'" x-model="comp.full_name" required class="input input-bordered input-sm w-full">
                            </div>
                            <div class="form-control">
                                <label class="label"><span class="label-text text-xs font-semibold">Nacionalidad *</span></label>
                                <input type="text" :name="'companions['+idx+'][nationality]'" x-model="comp.nationality" required class="input input-bordered input-sm w-full">
                            </div>
                        </div>
                    </template>
                </div>

                <div class="card-actions justify-between">
                    <button type="button" @click="step = 3" class="btn btn-ghost">← Anterior</button>
                    <button type="button" @click="nextStep()" class="btn btn-primary">Siguiente: Pagos y Divisas →</button>
                </div>
            </div>
        </div>

        <!-- PASO 5: HASTA 3 PAGOS / 3 MONEDAS CON VUELTO FAVORABLE AL HOTEL -->
        <div x-show="step === 5" x-transition class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body space-y-4">
                <div class="flex flex-wrap justify-between items-center gap-2">
                    <div>
                        <h2 class="card-title text-lg">Paso 5: Pagos Divididos y Cambio de Divisas</h2>
                        <p class="text-xs text-slate-500">Máximo <strong>3 pagos</strong> combinando métodos y monedas (PEN, USD, EUR). Permite adelantos parciales.</p>
                    </div>
                    <button type="button" @click="addPaymentSlot()" x-show="payments.length < 3" class="btn btn-sm btn-outline btn-primary">
                        + Agregar Pago (<span x-text="payments.length"></span>/3)
                    </button>
                </div>

                <div class="text-xs bg-slate-100 p-2.5 rounded-lg flex flex-wrap gap-4">
                    <span><strong>USD Hoy:</strong> Compra S/ <span x-text="usdBuy.toFixed(2)"></span> | Venta S/ <span x-text="usdSell.toFixed(2)"></span></span>
                    <span><strong>EUR Hoy:</strong> Compra S/ <span x-text="eurBuy.toFixed(2)"></span> | Venta S/ <span x-text="eurSell.toFixed(2)"></span></span>
                </div>

                <div class="space-y-3" x-auto-animate>
                    <template x-for="(pay, idx) in payments" :key="idx">
                        <div class="p-4 rounded-xl border border-slate-300 bg-slate-50 space-y-3">
                            <div class="flex justify-between items-center">
                                <span class="font-bold text-xs uppercase text-slate-700">Pago #<span x-text="idx + 1"></span></span>
                                <button type="button" @click="payments.splice(idx, 1)" class="btn btn-xs btn-ghost text-error">Quitar</button>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                                <div class="form-control">
                                    <label class="label"><span class="label-text text-xs font-semibold">Pagador</span></label>
                                    <input type="text" :name="'payments['+idx+'][payer_name]'" x-model="pay.payer_name" placeholder="Nombre pagador" class="input input-bordered input-sm w-full">
                                </div>
                                <div class="form-control">
                                    <label class="label"><span class="label-text text-xs font-semibold">Método</span></label>
                                    <select :name="'payments['+idx+'][payment_method]'" x-model="pay.payment_method" class="select select-bordered select-sm w-full">
                                        <option value="cash">Efectivo</option>
                                        <option value="card">Tarjeta POS</option>
                                        <option value="transfer">Transferencia / Yape / Plin</option>
                                    </select>
                                </div>
                                <div class="form-control">
                                    <label class="label"><span class="label-text text-xs font-semibold">Moneda</span></label>
                                    <select :name="'payments['+idx+'][currency]'" x-model="pay.currency" class="select select-bordered select-sm w-full">
                                        <option value="PEN">PEN (Soles S/)</option>
                                        <option value="USD">USD (Dólares $)</option>
                                        <option value="EUR">EUR (Euros €)</option>
                                    </select>
                                </div>
                                <div class="form-control">
                                    <label class="label"><span class="label-text text-xs font-semibold">Monto a Aplicar (<span x-text="pay.currency"></span>)</span></label>
                                    <input type="number" step="0.01" :name="'payments['+idx+'][amount_original]'" x-model.number="pay.amount_original" min="0.01" required class="input input-bordered input-sm w-full">
                                </div>
                            </div>

                            <!-- Efectivo recibido y elección de vuelto en misma moneda o Soles -->
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 pt-2 border-t border-slate-200" x-show="pay.payment_method === 'cash'">
                                <div class="form-control">
                                    <label class="label"><span class="label-text text-xs">Billete / Efectivo Recibido (<span x-text="pay.currency"></span>)</span></label>
                                    <input type="number" step="0.01" :name="'payments['+idx+'][cash_tendered]'" x-model.number="pay.cash_tendered" class="input input-bordered input-sm w-full">
                                </div>
                                <div class="form-control" x-show="pay.currency !== 'PEN'">
                                    <label class="label"><span class="label-text text-xs">Moneda del Vuelto</span></label>
                                    <select :name="'payments['+idx+'][change_currency]'" x-model="pay.change_currency" class="select select-bordered select-sm w-full">
                                        <option :value="pay.currency">En <span x-text="pay.currency"></span> (misma moneda)</option>
                                        <option value="PEN">En Soles (PEN - tasa hotel)</option>
                                    </select>
                                </div>
                                <div class="flex items-center text-xs font-bold text-emerald-700 pt-6">
                                    <span>Vuelto calculado: <span x-text="calculateChangeText(pay)"></span></span>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Resumen Financiero Vivo -->
                <div class="p-4 rounded-xl bg-slate-900 text-white grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                    <div>
                        <div class="text-slate-400 text-xs">Total Cuenta Reserva</div>
                        <div class="text-xl font-bold">S/ <span x-text="grandTotalPen().toFixed(2)"></span></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-xs">Total Abonado (Equivalente PEN)</div>
                        <div class="text-xl font-bold text-emerald-400">S/ <span x-text="totalPaidPen().toFixed(2)"></span></div>
                    </div>
                    <div>
                        <div class="text-slate-400 text-xs">Saldo Pendiente (Adelanto)</div>
                        <div class="text-xl font-bold text-amber-400">S/ <span x-text="Math.max(0, grandTotalPen() - totalPaidPen()).toFixed(2)"></span></div>
                    </div>
                </div>

                <div class="card-actions justify-between">
                    <button type="button" @click="step = 4" class="btn btn-ghost">← Anterior</button>
                    <button type="button" @click="nextStep()" class="btn btn-primary">Siguiente: Revisar y Confirmar →</button>
                </div>
            </div>
        </div>

        <!-- PASO 6: CONFIRMACIÓN FINAL -->
        <div x-show="step === 6" x-transition class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body space-y-4">
                <h2 class="card-title text-lg text-emerald-700">Paso 6: Resumen Final de Reserva</h2>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm bg-slate-50 p-4 rounded-xl border border-slate-200">
                    <div><strong>Habitación:</strong> <span x-text="selectedRoomType?.name"></span> (<span x-text="nights"></span> noches)</div>
                    <div><strong>Ocupantes:</strong> <span x-text="adultsCount"></span> adulto(s), <span x-text="childrenCount"></span> niño(s)</div>
                    <div><strong>Titular:</strong> <span x-text="primary.full_name"></span> (<span x-text="primary.document_type + ' ' + primary.document_number"></span>)</div>
                    <div><strong>Total a Pagar:</strong> S/ <span x-text="grandTotalPen().toFixed(2)"></span> (Abonado hoy: S/ <span x-text="totalPaidPen().toFixed(2)"></span>)</div>
                </div>

                <div class="card-actions justify-between">
                    <button type="button" @click="step = 5" class="btn btn-ghost">← Anterior</button>
                    <button type="submit" class="btn btn-success text-white">
                        <i data-lucide="check-circle" class="w-4 h-4"></i> Confirmar y Registrar Reserva
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
function reservationWizard(config) {
    return {
        step: 1,
        branchId: '{{ $branches->first()?->id }}',
        checkIn: '{{ now()->format("Y-m-d\T14:00") }}',
        checkOut: '{{ now()->addDay()->format("Y-m-d\T12:00") }}',
        nights: 1,
        roomTypes: config.roomTypes,
        extras: config.extras,
        usdBuy: config.usdBuy,
        usdSell: config.usdSell,
        eurBuy: config.eurBuy,
        eurSell: config.eurSell,
        selectedRoomType: config.roomTypes[0] || null,
        adultsCount: 1,
        childrenCount: 0,
        selectedExtras: {},
        primary: {
            document_type: 'DNI',
            document_number: '',
            full_name: '',
            nationality: 'Peruana',
            birth_date: '',
            origin_city: '',
            destination_city: '',
            vehicle_plate: '',
            phone: '',
            email: ''
        },
        companions: [],
        payments: [],

        init() {
            this.extras.forEach(e => this.selectedExtras[e.id] = 0);
        },

        recalculateNights() {
            const d1 = new Date(this.checkIn);
            const d2 = new Date(this.checkOut);
            const diff = Math.round((d2 - d1) / (1000 * 60 * 60 * 24));
            this.nights = diff > 0 ? diff : 1;
        },

        selectRoomType(rt) {
            this.selectedRoomType = rt;
            if (this.adultsCount > rt.max_adults) this.adultsCount = rt.max_adults;
            this.syncCompanions();
        },

        syncCompanions() {
            const needed = Math.max(0, (this.adultsCount - 1) + this.childrenCount);
            const list = [];
            for (let i = 0; i < (this.adultsCount - 1); i++) {
                list.push(this.companions[i] || { role: 'companion', document_type: 'DNI', document_number: '', full_name: '', nationality: 'Peruana' });
            }
            if (this.childrenCount === 1) {
                list.push({ role: 'child', document_type: 'DNI', document_number: '', full_name: '', nationality: 'Peruana' });
            }
            this.companions = list;
        },

        addPaymentSlot() {
            if (this.payments.length >= 3) return;
            this.payments.push({
                payer_name: this.primary.full_name,
                payment_method: 'cash',
                currency: 'PEN',
                amount_original: 0,
                cash_tendered: 0,
                change_currency: 'PEN'
            });
        },

        grandTotalPen() {
            const room = (this.selectedRoomType ? this.selectedRoomType.base_price_pen : 0) * this.nights;
            let ext = 0;
            this.extras.forEach(e => {
                ext += (this.selectedExtras[e.id] || 0) * e.price_pen;
            });
            return room + ext;
        },

        totalPaidPen() {
            return this.payments.reduce((sum, p) => {
                const amt = parseFloat(p.amount_original) || 0;
                if (p.currency === 'USD') return sum + (amt * this.usdBuy);
                if (p.currency === 'EUR') return sum + (amt * this.eurBuy);
                return sum + amt;
            }, 0);
        },

        calculateChangeText(pay) {
            const amt = parseFloat(pay.amount_original) || 0;
            const tendered = parseFloat(pay.cash_tendered) || 0;
            if (tendered <= amt) return '0.00';
            const diff = tendered - amt;
            if (pay.currency === 'PEN') return 'S/ ' + diff.toFixed(2);
            const target = pay.change_currency || pay.currency;
            if (target === pay.currency) return pay.currency + ' ' + diff.toFixed(2);
            const rate = pay.currency === 'USD' ? this.usdBuy : this.eurBuy;
            return 'S/ ' + (diff * rate).toFixed(2);
        },

        goToStep(target) {
            if (target <= this.step) this.step = target;
        },

        nextStep() {
            if (this.step < 6) this.step++;
        },

        prepareSubmit(e) {
            // Validación previa antes de enviar
            if (!this.primary.full_name || !this.primary.document_number) {
                e.preventDefault();
                this.step = 4;
                Swal.fire('Faltan datos', 'Completa los datos obligatorios y el escaneo del DNI del titular.', 'warning');
            }
        }
    };
}
</script>
@endpush