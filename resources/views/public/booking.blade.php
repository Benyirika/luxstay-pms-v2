<!DOCTYPE html>
<html lang="es" data-theme="corporate">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LuxStay Hotels — Cusco, Písac y Ollantaytambo</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col" x-data="{ authModal: false, authTab: 'login' }">

    <!-- Navbar Público -->
    <header class="navbar bg-slate-900 text-white px-4 lg:px-12 shadow-lg sticky top-0 z-40">
        <div class="flex-1 gap-2">
            <i data-lucide="hotel" class="w-7 h-7 text-amber-400"></i>
            <span class="font-extrabold text-xl tracking-tight">LuxStay <span class="text-amber-400">HOTELS</span></span>
        </div>
        <div class="flex-none gap-2">
            <a href="{{ route('complaints.index') }}" class="btn btn-ghost btn-xs text-slate-200">
                <i data-lucide="book-open-check" class="w-4 h-4 text-amber-400"></i> Libro de Reclamaciones
            </a>

            @auth
                <span class="badge badge-warning badge-sm font-semibold">{{ auth()->user()->name }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="btn btn-ghost btn-xs text-rose-300">Salir</button>
                </form>
            @else
                <button @click="authModal = true; authTab = 'login'" class="btn btn-outline btn-xs text-white border-slate-600">
                    Iniciar Sesión / Registrarse
                </button>
            @endauth

            <a href="{{ route('login') }}" class="btn btn-warning btn-xs font-bold">Intranet Hotel</a>
        </div>
    </header>

    <!-- Hero Banner -->
    <section class="bg-gradient-to-r from-slate-900 via-slate-800 to-slate-900 text-white py-10 px-4">
        <div class="max-w-5xl mx-auto text-center space-y-2">
            <span class="badge badge-warning font-semibold">CUSCO CENTRO HISTÓRICO · PÍSAC · OLLANTAYTAMBO</span>
            <h1 class="text-3xl md:text-5xl font-extrabold tracking-tight">Hospitalidad Andina de Primer Nivel</h1>
            <p class="text-slate-300 max-w-2xl mx-auto text-sm">
                Reserva tu habitación al instante. Inicia sesión con Google o crea tu cuenta de huésped para gestionar tus estadías.
            </p>
        </div>
    </section>

    <main class="flex-1 max-w-5xl w-full mx-auto px-4 py-8 space-y-6">
        @if(session('success'))
            <div class="alert alert-success shadow-md">
                <i data-lucide="check-circle-2" class="w-6 h-6"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-error shadow-md">
                <i data-lucide="alert-circle" class="w-6 h-6"></i>
                <ul class="text-xs list-disc list-inside">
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
                'id' => $es->id,
                'name' => $es->name,
                'price_pen' => (float) $es->price_pen,
            ])->values();
        @endphp

        <!-- Asistente Web con Barra de Progreso y Bloqueo Estricto de Fechas Pasadas y Capacidad -->
        <div class="card bg-white shadow-xl border border-slate-200" x-data="{
            step: 1,
            todayStr: '{{ now()->timezone('America/Lima')->format('Y-m-d') }}',
            checkIn: '{{ now()->timezone('America/Lima')->format('Y-m-d') }}',
            checkOut: '{{ now()->timezone('America/Lima')->addDay()->format('Y-m-d') }}',
            nights: 1,
            isLoggedIn: {{ auth()->check() ? 'true' : 'false' }},
            roomTypes: @js($roomTypesPub),
            extras: @js($extrasPub),
            selectedType: @js($roomTypesPub->first()),
            adults: 1,
            children: 0,
            selectedExtras: {},
            selectRoomType(rt) {
                this.selectedType = rt;
                if (this.adults > rt.max_adults) {
                    this.adults = rt.max_adults;
                }
                if (this.adults < 1) {
                    this.adults = 1;
                }
            },
            init() {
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
                    }
                });
                this.outFp = flatpickr(this.$refs.outPicker, {
                    minDate: new Date(Date.now() + 86400000),
                    defaultDate: this.checkOut,
                    dateFormat: 'Y-m-d',
                    onChange: (dates, str) => {
                        this.checkOut = str;
                        this.calcNights();
                    }
                });
            },
            calcNights() {
                const d1 = new Date(this.checkIn);
                const d2 = new Date(this.checkOut);
                const diff = Math.round((d2 - d1) / (1000 * 60 * 60 * 24));
                this.nights = diff > 0 ? diff : 1;
            },
            goToStep4() {
                if (!this.isLoggedIn) {
                    authModal = true;
                    return;
                }
                this.step = 4;
            },
            totalPen() {
                let base = (this.selectedType ? this.selectedType.base_price_pen : 0) * this.nights;
                this.extras.forEach(e => base += (this.selectedExtras[e.id] || 0) * e.price_pen);
                return base;
            }
        }">
            <div class="card-body p-6 space-y-6">
                <ul class="steps steps-horizontal w-full text-xs">
                    <li class="step" :class="step >= 1 ? 'step-primary font-bold' : ''">1. Sede y Fechas</li>
                    <li class="step" :class="step >= 2 ? 'step-primary font-bold' : ''">2. Habitación</li>
                    <li class="step" :class="step >= 3 ? 'step-primary font-bold' : ''">3. Servicios Extra</li>
                    <li class="step" :class="step >= 4 ? 'step-primary font-bold' : ''">4. Tus Datos</li>
                    <li class="step" :class="step >= 5 ? 'step-primary font-bold' : ''">5. Pre-Reserva</li>
                </ul>

                <form method="POST" action="{{ route('public.booking.store') }}" class="space-y-5">
                    @csrf

                    <!-- Paso 1 -->
                    <div x-show="step === 1" class="space-y-4">
                        <h2 class="text-lg font-bold">1. Elige Sede y Fechas (Solo fechas vigentes)</h2>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div class="form-control">
                                <label class="label"><span class="label-text font-semibold">Sede LuxStay</span></label>
                                <select name="branch_id" class="select select-bordered w-full" required>
                                    @foreach($branches as $b)
                                        <option value="{{ $b->id }}">{{ $b->name }} — {{ $b->city }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-control">
                                <label class="label"><span class="label-text font-semibold">Fecha Check-In</span></label>
                                <input type="text" x-ref="inPicker" name="check_in_at" x-model="checkIn" readonly required class="input input-bordered w-full bg-white cursor-pointer">
                            </div>
                            <div class="form-control">
                                <label class="label"><span class="label-text font-semibold">Fecha Check-Out</span></label>
                                <input type="text" x-ref="outPicker" name="check_out_at" x-model="checkOut" readonly required class="input input-bordered w-full bg-white cursor-pointer">
                            </div>
                        </div>
                        <div class="text-xs text-slate-500">Estadía seleccionada: <strong x-text="nights"></strong> noche(s).</div>
                        <div class="flex justify-end">
                            <button type="button" @click="step = 2" class="btn btn-primary">Ver Habitaciones Disponibles →</button>
                        </div>
                    </div>

                    <!-- Paso 2 -->
                    <div x-show="step === 2" class="space-y-4">
                        <h2 class="text-lg font-bold">2. Elige tu Habitación (Máx. 1 niño adicional por habitación)</h2>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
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

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2">
                            <div class="form-control">
                                <label class="label">
                                    <span class="label-text font-semibold">
                                        Adultos (Máx. <span x-text="selectedType?.max_adults ?? 1"></span> para <span x-text="selectedType?.name"></span>)
                                    </span>
                                </label>
                                <select name="adults_count" x-model.number="adults" class="select select-bordered w-full" required>
                                    <template x-for="n in (selectedType?.max_adults ?? 1)" :key="n">
                                        <option :value="n" x-text="n + (n === 1 ? ' adulto' : ' adultos')"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="form-control">
                                <label class="label"><span class="label-text font-semibold">Niños (Máximo 1 adicional)</span></label>
                                <select name="children_count" x-model.number="children" class="select select-bordered w-full">
                                    <option :value="0">Sin niños</option>
                                    <option :value="1">1 niño</option>
                                </select>
                            </div>
                        </div>

                        <div class="flex justify-between">
                            <button type="button" @click="step = 1" class="btn btn-ghost">← Atrás</button>
                            <button type="button" @click="step = 3" class="btn btn-primary">Personalizar Servicios →</button>
                        </div>
                    </div>

                    <!-- Paso 3 -->
                    <div x-show="step === 3" class="space-y-4">
                        <h2 class="text-lg font-bold">3. Añade Servicios Extra a tu Estadía</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <template x-for="srv in extras" :key="srv.id">
                                <div class="flex justify-between items-center p-3 rounded-xl border border-slate-200 bg-slate-50">
                                    <div>
                                        <div class="font-semibold text-sm" x-text="srv.name"></div>
                                        <div class="text-xs text-slate-500">S/ <span x-text="srv.price_pen.toFixed(2)"></span></div>
                                    </div>
                                    <input type="number" :name="'extras['+srv.id+']'" x-model.number="selectedExtras[srv.id]" min="0" max="10" value="0" class="input input-bordered input-sm w-20 text-center">
                                </div>
                            </template>
                        </div>
                        <div class="flex justify-between">
                            <button type="button" @click="step = 2" class="btn btn-ghost">← Atrás</button>
                            <button type="button" @click="goToStep4()" class="btn btn-primary">
                                <span x-text="isLoggedIn ? 'Continuar a Tus Datos →' : 'Inicia Sesión para Reservar →'"></span>
                            </button>
                        </div>
                    </div>

                    <!-- Paso 4 (Requiere Sesión Iniciada) -->
                    <div x-show="step === 4" class="space-y-4">
                        <h2 class="text-lg font-bold">4. Datos de Validación del Huésped Titular</h2>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <select name="document_type" class="select select-bordered w-full" required>
                                <option value="DNI">DNI</option>
                                <option value="PASAPORTE">Pasaporte</option>
                                <option value="CE">Carné Extranjería</option>
                            </select>
                            <input type="text" name="document_number" value="{{ auth()->user()?->document_number }}" placeholder="N° de Documento *" required class="input input-bordered w-full">
                            <input type="text" name="nationality" value="Peruana" placeholder="Nacionalidad *" required class="input input-bordered w-full">
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <input type="text" name="full_name" value="{{ auth()->user()?->name }}" placeholder="Apellidos y Nombres Completos *" required class="input input-bordered w-full">
                            <input type="text" name="phone" placeholder="Teléfono / WhatsApp *" required class="input input-bordered w-full">
                            <input type="email" name="email" value="{{ auth()->user()?->email }}" placeholder="Correo Electrónico *" required class="input input-bordered w-full">
                        </div>
                        <div class="flex justify-between">
                            <button type="button" @click="step = 3" class="btn btn-ghost">← Atrás</button>
                            <button type="button" @click="step = 5" class="btn btn-primary">Revisar Pre-Reserva →</button>
                        </div>
                    </div>

                    <!-- Paso 5 -->
                    <div x-show="step === 5" class="space-y-4">
                        <h2 class="text-lg font-bold text-emerald-700">5. Confirmar Solicitud de Pre-Reserva</h2>
                        <div class="p-4 rounded-xl bg-slate-100 text-sm space-y-1">
                            <div><strong>Habitación:</strong> <span x-text="selectedType?.name"></span> (<span x-text="nights"></span> noches)</div>
                            <div><strong>Fechas:</strong> <span x-text="checkIn"></span> al <span x-text="checkOut"></span></div>
                            <div><strong>Huéspedes:</strong> <span x-text="adults"></span> adulto(s), <span x-text="children"></span> niño(s)</div>
                            <div class="text-lg font-extrabold text-slate-900 pt-2">Total Estimado: S/ <span x-text="totalPen().toFixed(2)"></span></div>
                        </div>
                        <div class="flex justify-between">
                            <button type="button" @click="step = 4" class="btn btn-ghost">← Atrás</button>
                            <button type="submit" class="btn btn-success text-white">Enviar Pre-Reserva</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <!-- Footer con acceso directo al Libro de Reclamaciones -->
    <footer class="bg-slate-900 text-slate-400 text-xs py-6 px-4 text-center space-y-2">
        <div>LuxStay Hotels Perú — Cusco Centro Histórico · Písac · Ollantaytambo</div>
        <div>
            <a href="{{ route('complaints.index') }}" class="underline text-amber-400 font-semibold">Libro de Reclamaciones Virtual (INDECOPI)</a>
        </div>
    </footer>

    <!-- Modal Autenticación Clientes (Google + Login + Registro) -->
    <div x-show="authModal" x-cloak class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4" @click.away="authModal = false">
            <div class="flex justify-between items-center">
                <h3 class="text-lg font-bold text-slate-900">Identifícate para Continuar</h3>
                <button @click="authModal = false" class="btn btn-xs btn-circle btn-ghost">✕</button>
            </div>

            <a href="{{ route('auth.google') }}" class="btn btn-outline w-full gap-2">
                <i data-lucide="chrome" class="w-4 h-4 text-rose-500"></i> Continuar con Google
            </a>

            <div class="divider text-xs text-slate-400">O con tu cuenta LuxStay</div>

            <div class="tabs tabs-boxed grid grid-cols-2">
                <a class="tab" :class="authTab === 'login' ? 'tab-active' : ''" @click="authTab = 'login'">Iniciar Sesión</a>
                <a class="tab" :class="authTab === 'register' ? 'tab-active' : ''" @click="authTab = 'register'">Crear Cuenta</a>
            </div>

            <form x-show="authTab === 'login'" method="POST" action="{{ route('client.login') }}" class="space-y-3">
                @csrf
                <input type="email" name="email" required placeholder="Correo electrónico" class="input input-bordered input-sm w-full">
                <input type="password" name="password" required placeholder="Contraseña" class="input input-bordered input-sm w-full">
                <button type="submit" class="btn btn-primary btn-sm w-full">Ingresar y Continuar</button>
            </form>

            <form x-show="authTab === 'register'" method="POST" action="{{ route('client.register') }}" class="space-y-2.5">
                @csrf
                <input type="text" name="name" required placeholder="Nombre y Apellidos *" class="input input-bordered input-sm w-full">
                <input type="text" name="document_number" required placeholder="DNI / Pasaporte *" class="input input-bordered input-sm w-full">
                <input type="email" name="email" required placeholder="Correo electrónico *" class="input input-bordered input-sm w-full">
                <input type="password" name="password" required minlength="6" placeholder="Contraseña (mín. 6 caracteres) *" class="input input-bordered input-sm w-full">
                <input type="password" name="password_confirmation" required minlength="6" placeholder="Confirmar contraseña *" class="input input-bordered input-sm w-full">
                <button type="submit" class="btn btn-neutral btn-sm w-full">Registrarme y Reservar</button>
            </form>
        </div>
    </div>
</body>
</html>