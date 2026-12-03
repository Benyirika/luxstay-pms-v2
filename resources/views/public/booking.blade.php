@php
    if (request()->has('resume_step')) {
        $rawStep = request()->query('resume_step');
        if (!is_string($rawStep) || !ctype_digit($rawStep) || (int) $rawStep < 1 || (int) $rawStep > 5) {
            abort(404);
        }
    }
@endphp
<!DOCTYPE html>
<html lang="es" data-theme="corporate">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title>LuxStay Hotels — Cusco, Písac y Ollantaytambo</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        html, body { max-width: 100vw; overflow-x: hidden; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col" x-data="{ authModal: false, authTab: 'register' }">

    <!-- Navbar Público Responsivo -->
    <header class="bg-slate-900 text-white px-3 sm:px-6 lg:px-12 py-2.5 shadow-lg sticky top-0 z-40">
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                <i data-lucide="hotel" class="w-6 h-6 sm:w-7 sm:h-7 text-amber-400 shrink-0"></i>
                <span class="font-extrabold text-base sm:text-xl tracking-tight">LuxStay <span class="text-amber-400">HOTELS</span></span>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-1.5 sm:gap-2">
                <a href="{{ route('complaints.index') }}" class="btn btn-ghost btn-xs text-slate-200 px-1.5 sm:px-2" title="Libro de Reclamaciones">
                    <i data-lucide="book-open-check" class="w-4 h-4 text-amber-400 shrink-0"></i>
                    <span class="hidden md:inline">Libro de Reclamaciones</span>
                </a>

                @auth
                    <span class="badge badge-warning badge-xs sm:badge-sm font-semibold max-w-[110px] sm:max-w-none truncate">{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}" onsubmit="localStorage.removeItem('luxstay_booking_draft')">
                        @csrf
                        <button class="btn btn-ghost btn-xs text-rose-300 px-1.5">Salir</button>
                    </form>
                @else
                    <button @click="
                        try {
                            const d = JSON.parse(localStorage.getItem('luxstay_booking_draft') || '{}');
                            d.readyForAuthStep4 = false;
                            localStorage.setItem('luxstay_booking_draft', JSON.stringify(d));
                        } catch (e) {}
                        authModal = true;
                        authTab = 'login';
                    " class="btn btn-outline btn-xs text-white border-slate-600 px-2">
                        <span class="sm:hidden">Entrar</span>
                        <span class="hidden sm:inline">Iniciar Sesión / Registrarse</span>
                    </button>
                @endauth

                <a href="{{ route('login') }}" class="btn btn-warning btn-xs font-bold px-2">Intranet</a>
            </div>
        </div>
    </header>

    <!-- Hero Banner Responsivo -->
    <section class="bg-gradient-to-r from-slate-900 via-slate-800 to-slate-900 text-white py-8 sm:py-10 px-4">
        <div class="max-w-5xl mx-auto text-center space-y-2.5">
            <span class="badge badge-warning badge-xs sm:badge-sm font-semibold">CUSCO CENTRO HISTÓRICO · PÍSAC · OLLANTAYTAMBO</span>
            <h1 class="text-2xl sm:text-3xl md:text-5xl font-extrabold tracking-tight leading-tight">Hospitalidad Andina de Primer Nivel</h1>
            <p class="text-slate-300 max-w-2xl mx-auto text-xs sm:text-sm">
                Reserva tu habitación al instante. Inicia sesión o crea tu cuenta para gestionar tus estadías y revisar el estado de confirmación.
            </p>
        </div>
    </section>

    <main class="flex-1 max-w-5xl w-full mx-auto px-3 sm:px-4 py-6 sm:py-8 space-y-6 sm:space-y-8">
        @if(session('success'))
            <div class="alert alert-success shadow-md text-xs sm:text-sm">
                <i data-lucide="check-circle-2" class="w-5 h-5 shrink-0"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-error shadow-md text-white text-xs sm:text-sm">
                <i data-lucide="alert-circle" class="w-5 h-5 shrink-0"></i>
                <ul class="list-disc list-inside">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @php
            $roomTypesPub = $roomTypes->map(fn($rt) => [
                'id' => $rt->id,
                'name' => $rt->name,
                'description' => $rt->description,
                'max_adults' => (int) $rt->max_adults,
                'max_children' => (int) $rt->max_children,
                'base_price_pen' => (float) $rt->base_price_pen,
            ])->values();

            $extrasPub = $extraServices->map(fn($es) => [
                'id'           => $es->id,
                'name'         => $es->name,
                'price_pen'    => (float) $es->price_pen,
                'limit_type'   => $es->limit_type ?? 'fixed',
                'max_quantity' => max(1, (int) ($es->max_quantity ?: 1)),
            ])->values();

            $lockedDocType = session('client_doc_type', 'DNI');
            $lockedNationality = session('client_nationality', 'Peruana');
            $userHasDoc = auth()->check() && !empty(auth()->user()->document_number);
        @endphp

        <!-- Asistente Web Responsivo -->
        <div class="card bg-white shadow-xl border border-slate-200" x-data="{
            step: 1,
            maxReachedStep: 1,
            readyForAuthStep4: false,
            branchId: '{{ $branches->first()?->id }}',
            validBranchIds: @js($branches->pluck('id')->map(fn($id) => (string) $id)->values()),
            todayStr: '{{ now()->timezone('America/Lima')->format('Y-m-d') }}',
            checkIn: '{{ now()->timezone('America/Lima')->format('Y-m-d') }}',
            checkOut: '{{ now()->timezone('America/Lima')->addDay()->format('Y-m-d') }}',
            nights: 1,
            isLoggedIn: {{ auth()->check() ? 'true' : 'false' }},
            roomTypes: @js($roomTypesPub),
            extras: @js($extrasPub),
            selectedTypeId: {{ $roomTypesPub->first()['id'] ?? 1 }},
            adults: 1,
            children: 0,
            selectedExtras: {},
            docType: '{{ $lockedDocType }}',
            docNumber: '{{ auth()->user()?->document_number ?? '' }}',
            nationality: '{{ $lockedNationality }}',
            phonePrefix: '+51',
            phoneNumber: '',
            validationMsg: '',

            get selectedType() {
                return this.roomTypes.find(r => r.id == this.selectedTypeId) || this.roomTypes[0];
            },

            saveDraft(overrideReady = null) {
                if (overrideReady !== null) {
                    this.readyForAuthStep4 = overrideReady;
                }
                localStorage.setItem('luxstay_booking_draft', JSON.stringify({
                    branchId: String(this.branchId),
                    checkIn: this.checkIn,
                    checkOut: this.checkOut,
                    selectedTypeId: this.selectedTypeId,
                    adults: this.adults,
                    children: this.children,
                    selectedExtras: this.selectedExtras,
                    maxReachedStep: this.maxReachedStep,
                    readyForAuthStep4: this.readyForAuthStep4,
                }));
            },

            hasValidSteps1To3(d) {
                if (!d || typeof d !== 'object') return false;
                const branchOk = this.validBranchIds.includes(String(d.branchId || ''));
                const datesOk = typeof d.checkIn === 'string' && typeof d.checkOut === 'string'
                    && d.checkIn >= this.todayStr && d.checkOut > d.checkIn;
                const roomObj = this.roomTypes.find(r => r.id == d.selectedTypeId);
                const guestsOk = roomObj && Number(d.adults) >= 1 && Number(d.adults) <= roomObj.max_adults
                    && (Number(d.children || 0) === 0 || Number(d.children) === 1);
                return Boolean(branchOk && datesOk && roomObj && guestsOk && Number(d.maxReachedStep) >= 3);
            },

            scanAndValidateFlow() {
                const params = new URLSearchParams(window.location.search);
                const requestedStepRaw = params.get('resume_step');

                // Limpiar parámetros de paso de la URL para evitar manipulación externa
                if (requestedStepRaw !== null) {
                    window.history.replaceState({}, document.title, window.location.pathname);
                }

                if (params.get('clear_draft') === '1') {
                    localStorage.removeItem('luxstay_booking_draft');
                    this.step = 1;
                    this.maxReachedStep = 1;
                    this.readyForAuthStep4 = false;
                    return;
                }

                let d = null;
                const raw = localStorage.getItem('luxstay_booking_draft');
                if (raw) {
                    try { d = JSON.parse(raw); } catch (e) { d = null; }
                }

                const validProgress = this.hasValidSteps1To3(d);

                if (validProgress) {
                    this.branchId = String(d.branchId);
                    this.checkIn = d.checkIn;
                    this.checkOut = d.checkOut;
                    this.selectedTypeId = d.selectedTypeId;
                    this.adults = Number(d.adults);
                    this.children = Number(d.children || 0);
                    this.selectedExtras = d.selectedExtras || {};
                    this.maxReachedStep = Math.min(4, Math.max(1, Number(d.maxReachedStep || 1)));
                    this.readyForAuthStep4 = Boolean(d.readyForAuthStep4);
                    this.calcNights();
                } else {
                    localStorage.removeItem('luxstay_booking_draft');
                    this.step = 1;
                    this.maxReachedStep = 1;
                    this.readyForAuthStep4 = false;
                    return;
                }

                // Caso A: El usuario venía del Paso 3 esperando autenticarse para entrar al Paso 4
                if (this.isLoggedIn && this.readyForAuthStep4 && validProgress) {
                    this.step = 4;
                    this.maxReachedStep = 4;
                    this.saveDraft(false);
                    return;
                }

                // Caso B: Intentó forzar ?resume_step=2..5 por URL -> solo se permite si ya alcanzó ese paso legítimamente
                if (requestedStepRaw !== null) {
                    const target = parseInt(requestedStepRaw, 10);
                    if (target >= 2 && target <= 3 && this.maxReachedStep >= target) {
                        this.step = target;
                    } else if (target === 4 && this.isLoggedIn && validProgress) {
                        this.step = 4;
                    } else {
                        this.step = 1;
                    }
                    return;
                }

                // Caso C: Inició sesión desde la cabecera sin haber completado flujo hacia Paso 4 -> queda en Paso 1
                this.step = 1;
            },

            selectRoomType(rt) {
                this.selectedTypeId = rt.id;
                if (this.adults > rt.max_adults) this.adults = rt.max_adults;
                if (this.adults < 1) this.adults = 1;
                this.reclampAllExtras();
                this.saveDraft();
            },

            getMaxQty(srv) {
                const base = srv.max_quantity || 1;
                if (srv.limit_type === 'per_night') return base * this.nights;
                if (srv.limit_type === 'per_guest_night') return base * this.nights * Math.max(1, this.adults + this.children);
                return base;
            },

            getLimitHint(srv) {
                const max = this.getMaxQty(srv);
                if (srv.limit_type === 'per_night') return `Máx. ${max} (${srv.max_quantity}/noche × ${this.nights} noche/s)`;
                if (srv.limit_type === 'per_guest_night') return `Máx. ${max} (${srv.max_quantity}/huésped/noche)`;
                return `Máx. ${max} por reserva`;
            },

            clampExtra(srv) {
                const max = this.getMaxQty(srv);
                let val = parseInt(this.selectedExtras[srv.id] || 0, 10);
                if (isNaN(val) || val < 0) val = 0;
                if (val > max) val = max;
                this.selectedExtras[srv.id] = val;
                this.saveDraft();
            },

            reclampAllExtras() {
                this.extras.forEach(srv => {
                    if (this.selectedExtras[srv.id]) {
                        this.clampExtra(srv);
                    }
                });
            },

            init() {
                this.scanAndValidateFlow();
                flatpickr(this.$refs.inPicker, {
                    minDate: 'today',
                    defaultDate: this.checkIn,
                    dateFormat: 'Y-m-d',
                    onChange: (dates, str) => {
                        this.checkIn = str;
                        if (this.checkOut <= this.checkIn) {
                            const next = new Date(dates[0]);
                            next.setDate(next.getDate() + 1);
                            this.checkOut = next.toISOString().split('T')[0];
                            this.outFp.setDate(this.checkOut);
                        }
                        this.outFp.set('minDate', new Date(dates[0].getTime() + 86400000));
                        this.calcNights();
                        this.reclampAllExtras();
                        this.saveDraft();
                    }
                });
                this.outFp = flatpickr(this.$refs.outPicker, {
                    minDate: new Date(Date.now() + 86400000),
                    defaultDate: this.checkOut,
                    dateFormat: 'Y-m-d',
                    onChange: (dates, str) => {
                        this.checkOut = str;
                        this.calcNights();
                        this.reclampAllExtras();
                        this.saveDraft();
                    }
                });
            },

            calcNights() {
                const d1 = new Date(this.checkIn);
                const d2 = new Date(this.checkOut);
                const diff = Math.round((d2 - d1) / (1000 * 60 * 60 * 24));
                this.nights = diff > 0 ? diff : 1;
            },

            goToStep2() {
                this.maxReachedStep = Math.max(this.maxReachedStep, 2);
                this.saveDraft(false);
                this.step = 2;
            },

            goToStep3() {
                this.maxReachedStep = Math.max(this.maxReachedStep, 3);
                this.saveDraft(false);
                this.step = 3;
            },

            goToStep4() {
                this.maxReachedStep = Math.max(this.maxReachedStep, 3);
                if (!this.isLoggedIn) {
                    this.saveDraft(true);
                    authModal = true;
                    return;
                }
                this.maxReachedStep = 4;
                this.saveDraft(false);
                this.step = 4;
            },

            validateStep4AndContinue() {
                this.validationMsg = '';
                const doc = (this.docNumber || '').trim();
                if (this.docType === 'DNI' && !/^[0-9]{8}$/.test(doc)) {
                    this.validationMsg = 'El DNI peruano debe tener exactamente 8 dígitos numéricos.';
                    return;
                }
                if (this.docType !== 'DNI' && !/^[A-Za-z0-9]{6,12}$/.test(doc)) {
                    this.validationMsg = 'El Pasaporte o Carné de Extranjería debe tener entre 6 y 12 caracteres alfanuméricos.';
                    return;
                }
                const phone = (this.phoneNumber || '').trim();
                if (!/^[0-9]{7,12}$/.test(phone)) {
                    this.validationMsg = 'Ingresa un número de celular válido (entre 7 y 12 dígitos, solo números).';
                    return;
                }
                if (!(this.nationality || '').trim() || this.nationality.trim().length < 3) {
                    this.validationMsg = 'Ingresa una nacionalidad válida.';
                    return;
                }
                this.step = 5;
            },

            totalPen() {
                let base = (this.selectedType ? this.selectedType.base_price_pen : 0) * this.nights;
                this.extras.forEach(e => base += (this.selectedExtras[e.id] || 0) * e.price_pen);
                return base;
            }
        }">
            <div class="card-body p-4 sm:p-6 space-y-5 sm:space-y-6">
                <div class="overflow-x-auto no-scrollbar pb-1">
                    <ul class="steps steps-horizontal min-w-[460px] w-full text-[11px] sm:text-xs">
                        <li class="step" :class="step >= 1 ? 'step-primary font-bold' : ''">1. Sede y Fechas</li>
                        <li class="step" :class="step >= 2 ? 'step-primary font-bold' : ''">2. Habitación</li>
                        <li class="step" :class="step >= 3 ? 'step-primary font-bold' : ''">3. Servicios Extra</li>
                        <li class="step" :class="step >= 4 ? 'step-primary font-bold' : ''">4. Tus Datos</li>
                        <li class="step" :class="step >= 5 ? 'step-primary font-bold' : ''">5. Pre-Reserva</li>
                    </ul>
                </div>

                <form method="POST" action="{{ route('public.booking.store') }}" @submit="localStorage.removeItem('luxstay_booking_draft')" class="space-y-5">
                    @csrf

                    <!-- Paso 1 -->
                    <div x-show="step === 1" class="space-y-4">
                        <h2 class="text-base sm:text-lg font-bold">1. Elige Sede y Fechas (Solo fechas vigentes)</h2>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 sm:gap-4">
                            <div class="form-control">
                                <label class="label py-1"><span class="label-text font-semibold text-xs sm:text-sm">Sede LuxStay</span></label>
                                <select name="branch_id" x-model="branchId" @change="saveDraft()" class="select select-bordered w-full" required>
                                    @foreach($branches as $b)
                                        <option value="{{ $b->id }}">{{ $b->name }} — {{ $b->city }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-control">
                                <label class="label py-1"><span class="label-text font-semibold text-xs sm:text-sm">Fecha Check-In</span></label>
                                <input type="text" x-ref="inPicker" name="check_in_at" x-model="checkIn" readonly required class="input input-bordered w-full bg-white cursor-pointer">
                            </div>
                            <div class="form-control">
                                <label class="label py-1"><span class="label-text font-semibold text-xs sm:text-sm">Fecha Check-Out</span></label>
                                <input type="text" x-ref="outPicker" name="check_out_at" x-model="checkOut" readonly required class="input input-bordered w-full bg-white cursor-pointer">
                            </div>
                        </div>
                        <div class="text-xs text-slate-500">Estadía seleccionada: <strong x-text="nights"></strong> noche(s).</div>
                        <div class="flex justify-end">
                            <button type="button" @click="goToStep2()" class="btn btn-primary w-full sm:w-auto">Ver Habitaciones Disponibles →</button>
                        </div>
                    </div>

                    <!-- Paso 2 -->
                    <div x-show="step === 2" class="space-y-4">
                        <h2 class="text-base sm:text-lg font-bold">2. Elige tu Habitación (Máx. 1 niño adicional por habitación)</h2>
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 sm:gap-4">
                            <template x-for="rt in roomTypes" :key="rt.id">
                                <div @click="selectRoomType(rt)"
                                     :class="selectedType && selectedType.id === rt.id ? 'border-primary bg-blue-50/40 ring-2 ring-primary/30' : 'border-slate-200'"
                                     class="p-4 rounded-xl border-2 cursor-pointer transition">
                                    <div class="font-bold text-slate-900" x-text="rt.name"></div>
                                    <div class="text-amber-600 font-extrabold text-sm mt-1">S/ <span x-text="rt.base_price_pen.toFixed(2)"></span> / noche</div>
                                    <p class="text-xs text-slate-500 mt-1" x-text="rt.description"></p>
                                    <div class="text-xs font-semibold mt-2">Máx. <span x-text="rt.max_adults"></span> adulto(s) + 1 niño</div>
                                </div>
                            </template>
                        </div>
                        <input type="hidden" name="room_type_id" :value="selectedType ? selectedType.id : ''">

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4 pt-2">
                            <div class="form-control">
                                <label class="label py-1">
                                    <span class="label-text font-semibold text-xs sm:text-sm">
                                        Adultos (Máx. <span x-text="selectedType?.max_adults ?? 1"></span> para <span x-text="selectedType?.name"></span>)
                                    </span>
                                </label>
                                <select name="adults_count" x-model.number="adults" @change="reclampAllExtras(); saveDraft()" class="select select-bordered w-full" required>
                                    <template x-for="n in (selectedType?.max_adults ?? 1)" :key="n">
                                        <option :value="n" x-text="n + (n === 1 ? ' adulto' : ' adultos')"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="form-control">
                                <label class="label py-1"><span class="label-text font-semibold text-xs sm:text-sm">Niños (Máximo 1 adicional)</span></label>
                                <select name="children_count" x-model.number="children" @change="reclampAllExtras(); saveDraft()" class="select select-bordered w-full">
                                    <option :value="0">Sin niños</option>
                                    <option :value="1">1 niño</option>
                                </select>
                            </div>
                        </div>

                        <div class="flex flex-col-reverse sm:flex-row justify-between gap-2">
                            <button type="button" @click="step = 1" class="btn btn-ghost w-full sm:w-auto">← Atrás</button>
                            <button type="button" @click="goToStep3()" class="btn btn-primary w-full sm:w-auto">Personalizar Servicios →</button>
                        </div>
                    </div>

                    <!-- Paso 3 -->
                    <div x-show="step === 3" class="space-y-4">
                        <h2 class="text-base sm:text-lg font-bold">3. Añade Servicios Extra a tu Estadía</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <template x-for="srv in extras" :key="srv.id">
                                <div class="flex justify-between items-center gap-3 p-3 rounded-xl border border-slate-200 bg-slate-50">
                                    <div class="min-w-0">
                                        <div class="font-semibold text-sm truncate" x-text="srv.name"></div>
                                        <div class="text-xs text-slate-500">
                                            S/ <span x-text="srv.price_pen.toFixed(2)"></span> ·
                                            <span class="text-blue-700 font-medium" x-text="getLimitHint(srv)"></span>
                                        </div>
                                    </div>
                                    <input type="number" :name="'extras['+srv.id+']'"
                                           x-model.number="selectedExtras[srv.id]"
                                           @input="clampExtra(srv)"
                                           min="0" :max="getMaxQty(srv)" value="0"
                                           class="input input-bordered input-sm w-20 text-center font-bold shrink-0">
                                </div>
                            </template>
                        </div>
                        <div class="flex flex-col-reverse sm:flex-row justify-between gap-2">
                            <button type="button" @click="step = 2" class="btn btn-ghost w-full sm:w-auto">← Atrás</button>
                            <button type="button" @click="goToStep4()" class="btn btn-primary w-full sm:w-auto">
                                <span x-text="isLoggedIn ? 'Continuar a Tus Datos →' : 'Inicia Sesión para Reservar →'"></span>
                            </button>
                        </div>
                    </div>

                    <!-- Paso 4 -->
                    <div x-show="step === 4" class="space-y-4">
                        <div class="flex flex-wrap justify-between items-center gap-2">
                            <h2 class="text-base sm:text-lg font-bold">4. Datos de Validación del Huésped Titular</h2>
                            <span class="badge badge-info badge-sm text-white font-semibold">Titular verificado</span>
                        </div>

                        <div x-show="validationMsg" x-cloak class="alert alert-error text-white text-xs py-2.5">
                            <span x-text="validationMsg"></span>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div class="form-control">
                                <label class="label py-1"><span class="label-text text-xs font-semibold">Tipo Documento</span></label>
                                <select name="document_type" x-model="docType" class="select select-bordered w-full {{ $userHasDoc ? 'bg-slate-100 pointer-events-none' : '' }}" required>
                                    <option value="DNI">DNI (8 dígitos)</option>
                                    <option value="PASAPORTE">Pasaporte (6-12 car.)</option>
                                    <option value="CE">Carné Extranjería (6-12 car.)</option>
                                </select>
                            </div>
                            <div class="form-control">
                                <label class="label py-1"><span class="label-text text-xs font-semibold">N° Documento {{ $userHasDoc ? '(Bloqueado)' : '*' }}</span></label>
                                <input type="text" name="document_number" x-model="docNumber"
                                       {{ $userHasDoc ? 'readonly' : '' }}
                                       :maxlength="docType === 'DNI' ? 8 : 12"
                                       placeholder="N° de Documento *" required
                                       class="input input-bordered w-full {{ $userHasDoc ? 'bg-slate-100 font-bold text-slate-700 cursor-not-allowed' : '' }}">
                            </div>
                            <div class="form-control">
                                <label class="label py-1"><span class="label-text text-xs font-semibold">Nacionalidad {{ session()->has('client_nationality') ? '(Registrada)' : '*' }}</span></label>
                                <input type="text" name="nationality" x-model="nationality"
                                       {{ session()->has('client_nationality') ? 'readonly' : '' }}
                                       placeholder="Nacionalidad *" required
                                       class="input input-bordered w-full {{ session()->has('client_nationality') ? 'bg-slate-100 font-semibold text-slate-700 cursor-not-allowed' : '' }}">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div class="form-control">
                                <label class="label py-1"><span class="label-text text-xs font-semibold">Titular de la Reserva</span></label>
                                <input type="text" name="full_name" value="{{ auth()->user()?->name }}" readonly required class="input input-bordered w-full bg-slate-100 font-semibold text-slate-700 cursor-not-allowed">
                            </div>
                            <div class="form-control">
                                <label class="label py-1"><span class="label-text text-xs font-semibold">Teléfono / WhatsApp *</span></label>
                                <div class="join w-full">
                                    <select name="phone_prefix" x-model="phonePrefix" class="select select-bordered join-item w-24 sm:w-28 text-xs font-bold">
                                        <option value="+51">🇵🇪 +51</option>
                                        <option value="+1">🇺🇸 +1</option>
                                        <option value="+34">🇪🇸 +34</option>
                                        <option value="+33">🇫🇷 +33</option>
                                        <option value="+49">🇩🇪 +49</option>
                                        <option value="+44">🇬🇧 +44</option>
                                        <option value="+39">🇮🇹 +39</option>
                                        <option value="+54">🇦🇷 +54</option>
                                        <option value="+55">🇧🇷 +55</option>
                                        <option value="+56">🇨🇱 +56</option>
                                        <option value="+57">🇨🇴 +57</option>
                                        <option value="+52">🇲🇽 +52</option>
                                        <option value="+81">🇯🇵 +81</option>
                                    </select>
                                    <input type="text" name="phone_number" x-model="phoneNumber"
                                           @input="phoneNumber = phoneNumber.replace(/[^0-9]/g, '').slice(0, 12)"
                                           maxlength="12" placeholder="987654321" required
                                           class="input input-bordered join-item w-full">
                                </div>
                            </div>
                            <div class="form-control">
                                <label class="label py-1"><span class="label-text text-xs font-semibold">Correo Electrónico</span></label>
                                <input type="email" name="email" value="{{ auth()->user()?->email }}" readonly required class="input input-bordered w-full bg-slate-100 text-slate-700 cursor-not-allowed">
                            </div>
                        </div>

                        <div class="flex flex-col-reverse sm:flex-row justify-between gap-2">
                            <button type="button" @click="step = 3" class="btn btn-ghost w-full sm:w-auto">← Atrás</button>
                            <button type="button" @click="validateStep4AndContinue()" class="btn btn-primary w-full sm:w-auto">Revisar Pre-Reserva →</button>
                        </div>
                    </div>

                    <!-- Paso 5 -->
                    <div x-show="step === 5" class="space-y-4">
                        <h2 class="text-base sm:text-lg font-bold text-emerald-700">5. Confirmar Solicitud de Pre-Reserva</h2>
                        <div class="p-4 rounded-xl bg-slate-100 text-xs sm:text-sm space-y-1.5 border border-slate-200">
                            <div><strong>Titular Único:</strong> {{ auth()->user()?->name }} (<span x-text="docType + ' ' + docNumber"></span>)</div>
                            <div><strong>Habitación:</strong> <span x-text="selectedType?.name"></span> (<span x-text="nights"></span> noches)</div>
                            <div><strong>Fechas:</strong> <span x-text="checkIn"></span> al <span x-text="checkOut"></span></div>
                            <div><strong>Huéspedes:</strong> <span x-text="adults"></span> adulto(s), <span x-text="children"></span> niño(s)</div>
                            <div><strong>Contacto:</strong> <span x-text="phonePrefix + ' ' + phoneNumber"></span> · {{ auth()->user()?->email }}</div>
                            <div class="text-base sm:text-lg font-extrabold text-slate-900 pt-2 border-t border-slate-300">Total Estimado: S/ <span x-text="totalPen().toFixed(2)"></span></div>
                        </div>
                        <div class="flex flex-col-reverse sm:flex-row justify-between gap-2">
                            <button type="button" @click="step = 4" class="btn btn-ghost w-full sm:w-auto">← Atrás</button>
                            <button type="submit" class="btn btn-success text-white w-full sm:w-auto">Enviar Pre-Reserva</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Panel "Mis Reservas" -->
        @auth
        <div class="card bg-white shadow-lg border border-slate-200">
            <div class="card-body p-4 sm:p-6 space-y-4">
                <div class="flex flex-wrap justify-between items-center gap-2 border-b border-slate-100 pb-3">
                    <div>
                        <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">Mis Reservas y Pre-Reservas ({{ $myReservations->count() }})</h2>
                        <p class="text-xs text-slate-500">Consulta el estado de confirmación, detalle de servicios contratados y notificaciones del hotel.</p>
                    </div>
                    <span class="badge badge-neutral badge-sm max-w-full truncate">{{ auth()->user()->email }}</span>
                </div>

                @if($myReservations->isEmpty())
                    <div class="p-6 text-center bg-slate-50 rounded-xl border border-dashed border-slate-200 text-xs text-slate-500">
                        Aún no tienes reservas registradas con esta cuenta. Completa el asistente superior para enviar tu primera solicitud.
                    </div>
                @else
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @foreach($myReservations as $res)
                            @php
                                $statusUi = [
                                    'pending_confirmation' => ['label' => 'Pendiente de Confirmación', 'badge' => 'badge-warning font-bold', 'border' => 'border-amber-300 bg-amber-50/30'],
                                    'confirmed'            => ['label' => 'Reserva Confirmada', 'badge' => 'badge-success text-white font-bold', 'border' => 'border-emerald-300 bg-emerald-50/30'],
                                    'checked_in'           => ['label' => 'Estadía en Curso (Check-in)', 'badge' => 'badge-primary font-bold', 'border' => 'border-blue-300 bg-blue-50/30'],
                                    'checked_out'          => ['label' => 'Estadía Finalizada', 'badge' => 'badge-neutral', 'border' => 'border-slate-200'],
                                    'cancelled'            => ['label' => 'Rechazada / Cancelada', 'badge' => 'badge-error text-white font-bold', 'border' => 'border-rose-300 bg-rose-50/40'],
                                    'no_show'              => ['label' => 'No-Show', 'badge' => 'badge-error text-white', 'border' => 'border-rose-300'],
                                ];
                                $ui = $statusUi[$res->status] ?? ['label' => strtoupper($res->status), 'badge' => 'badge-ghost', 'border' => 'border-slate-200'];
                            @endphp
                            <div class="p-4 rounded-2xl border-2 {{ $ui['border'] }} space-y-2.5 flex flex-col justify-between">
                                <div class="space-y-2">
                                    <div class="flex flex-wrap justify-between items-center gap-2">
                                        <span class="font-extrabold text-sm text-slate-900">{{ $res->code }}</span>
                                        <span class="badge badge-xs sm:badge-sm {{ $ui['badge'] }}">{{ $ui['label'] }}</span>
                                    </div>

                                    <div class="text-xs text-slate-700 space-y-0.5">
                                        <div><strong>Sede:</strong> {{ $res->branch->name }}</div>
                                        <div><strong>Habitación:</strong> {{ $res->roomType->name }} {{ $res->room ? '(Hab. #' . $res->room->room_number . ')' : '' }}</div>
                                        <div><strong>Fechas:</strong> {{ $res->check_in_at->format('d/m/Y') }} al {{ $res->check_out_at->format('d/m/Y') }} ({{ $res->adults_count }} ad., {{ $res->children_count }} niño)</div>
                                    </div>

                                    @if($res->extraServices->isNotEmpty())
                                        <div class="text-[11px] bg-white p-2 rounded-lg border border-slate-200">
                                            <strong class="block text-slate-600 mb-0.5">Servicios Extra Pedidos:</strong>
                                            @foreach($res->extraServices as $ex)
                                                <div>• {{ $ex->pivot->quantity }}x {{ $ex->name }} (S/ {{ number_format($ex->pivot->subtotal_pen, 2) }})</div>
                                            @endforeach
                                        </div>
                                    @endif

                                    @if($res->status === 'confirmed')
                                        <div class="p-2.5 rounded-lg bg-emerald-100/80 border border-emerald-300 text-xs text-emerald-950">
                                            <strong>¡Tu reserva está confirmada!</strong> Te esperamos en {{ $res->branch->name }} el {{ $res->check_in_at->format('d/m/Y') }} desde las 14:00 hrs. Presenta tu documento {{ $res->primaryGuest->document_number }} en recepción.
                                        </div>
                                    @elseif($res->status === 'cancelled')
                                        <div class="p-2.5 rounded-lg bg-rose-100 border border-rose-300 text-xs text-rose-950">
                                            <strong>Motivo de rechazo / cancelación del hotel:</strong>
                                            <p class="mt-0.5">{{ $res->cancellation_reason ?: 'Solicitud cancelada por administración de recepción.' }}</p>
                                        </div>
                                    @elseif($res->status === 'pending_confirmation')
                                        <div class="p-2 rounded-lg bg-amber-100/70 text-[11px] text-amber-900">
                                            Tu solicitud está en revisión por Recepción. Aquí mismo verás la confirmación o notificación oficial.
                                        </div>
                                    @endif
                                </div>

                                <div class="pt-2 border-t border-slate-200/80 flex justify-between items-center text-xs">
                                    <span class="text-slate-500">Total Reserva:</span>
                                    <strong class="text-base font-extrabold text-slate-900">S/ {{ number_format($res->grand_total_pen, 2) }}</strong>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
        @endauth
    </main>

    <!-- Footer -->
    <footer class="bg-slate-900 text-slate-400 text-xs py-6 px-4 text-center space-y-2">
        <div>LuxStay Hotels Perú — Cusco Centro Histórico · Písac · Ollantaytambo</div>
        <div>
            <a href="{{ route('complaints.index') }}" class="underline text-amber-400 font-semibold">Libro de Reclamaciones Virtual (INDECOPI)</a>
        </div>
    </footer>

    <!-- Modal Autenticación Clientes -->
    <div x-show="authModal" x-cloak class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-3 sm:p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 shadow-2xl space-y-4 max-h-[92vh] overflow-y-auto" @click.away="authModal = false">
            <div class="flex justify-between items-center">
                <h3 class="text-base sm:text-lg font-bold text-slate-900">Identifícate para Continuar</h3>
                <button @click="authModal = false" class="btn btn-xs btn-circle btn-ghost">✕</button>
            </div>

            <a href="{{ route('auth.google') }}" class="btn btn-outline btn-sm w-full gap-2">
                <i data-lucide="chrome" class="w-4 h-4 text-rose-500"></i> Continuar con Google
            </a>

            <div class="divider text-xs text-slate-400 my-1">O con tu cuenta LuxStay</div>

            <div class="tabs tabs-boxed grid grid-cols-2">
                <a class="tab text-xs" :class="authTab === 'login' ? 'tab-active' : ''" @click="authTab = 'login'">Iniciar Sesión</a>
                <a class="tab text-xs" :class="authTab === 'register' ? 'tab-active' : ''" @click="authTab = 'register'">Crear Cuenta</a>
            </div>

            <form x-show="authTab === 'login'" method="POST" action="{{ route('client.login') }}" class="space-y-3">
                @csrf
                <input type="email" name="email" required placeholder="Correo electrónico" class="input input-bordered input-sm w-full">
                <input type="password" name="password" required placeholder="Contraseña" class="input input-bordered input-sm w-full">
                <button type="submit" class="btn btn-primary btn-sm w-full">Ingresar y Continuar</button>
            </form>

            <form x-show="authTab === 'register'" method="POST" action="{{ route('client.register') }}" class="space-y-2.5" x-data="{ regDocType: 'DNI' }">
                @csrf
                <input type="text" name="name" required placeholder="Apellidos y Nombres Completos *" class="input input-bordered input-sm w-full">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <select name="document_type" x-model="regDocType" class="select select-bordered select-sm w-full" required>
                        <option value="DNI">DNI (8 dígitos)</option>
                        <option value="PASAPORTE">Pasaporte</option>
                        <option value="CE">Carné Extranjería</option>
                    </select>
                    <input type="text" name="document_number" required
                           :maxlength="regDocType === 'DNI' ? 8 : 12"
                           placeholder="N° Documento *" class="input input-bordered input-sm w-full">
                </div>
                <input type="text" name="nationality" value="Peruana" required placeholder="Nacionalidad *" class="input input-bordered input-sm w-full">
                <input type="email" name="email" required placeholder="Correo electrónico *" class="input input-bordered input-sm w-full">
                <input type="password" name="password" required minlength="6" placeholder="Contraseña (mín. 6 caracteres) *" class="input input-bordered input-sm w-full">
                <input type="password" name="password_confirmation" required minlength="6" placeholder="Confirmar contraseña *" class="input input-bordered input-sm w-full">
                <button type="submit" class="btn btn-neutral btn-sm w-full">Registrarme y Continuar</button>
            </form>
        </div>
    </div>
</body>
</html>