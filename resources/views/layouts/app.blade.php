<!DOCTYPE html>
<html lang="es" data-theme="corporate">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f172a">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="manifest" href="/manifest.json">
    <title>@yield('title', 'LuxStay PMS')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        /* Protección responsiva global para móviles, tablets y escritorio */
        html, body {
            max-width: 100vw;
            overflow-x: hidden;
        }
        /* Scroll horizontal suave en tablas para evitar desbordes en celular */
        .table-responsive, .overflow-x-auto {
            -webkit-overflow-scrolling: touch;
        }
        /* Ocultar barra de scroll visual en menús horizontales táctiles */
        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }
        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-800 min-h-screen flex flex-col">

    <!-- Navbar Superior Responsivo -->
    <header class="bg-slate-900 text-white shadow-md px-3 sm:px-6 lg:px-8 py-2.5 sticky top-0 z-40">
        <div class="flex items-center justify-between gap-2">
            <!-- Logo + Sede -->
            <div class="flex flex-wrap items-center gap-1.5 sm:gap-3 min-w-0">
                <a href="{{ route('login') }}" class="flex items-center gap-1.5 font-bold text-lg sm:text-xl tracking-tight shrink-0">
                    <i data-lucide="hotel" class="w-5 h-5 sm:w-6 sm:h-6 text-amber-400 shrink-0"></i>
                    <span>LuxStay <span class="text-amber-400">PMS</span></span>
                </a>
                @auth
                    <span class="badge badge-warning badge-xs sm:badge-sm font-semibold truncate max-w-[175px] sm:max-w-none">
                        {{ auth()->user()->branch?->name ?? 'TODAS LAS SEDES (GLOBAL)' }}
                    </span>
                @endauth
            </div>

            <!-- Acciones Derecha -->
            <div class="flex items-center gap-1 sm:gap-3 shrink-0">
                @if(!auth()->check() || !auth()->user()->hasRole('housekeeping'))
                    <a href="{{ route('public.booking') }}" target="_blank" class="btn btn-ghost btn-xs sm:btn-sm text-slate-200 px-2">
                        <i data-lucide="globe" class="w-4 h-4 shrink-0"></i>
                        <span class="hidden md:inline">Portal Web Clientes</span>
                    </a>
                @endif

                @auth
                    <div class="dropdown dropdown-end">
                        <div tabindex="0" role="button" class="btn btn-ghost btn-xs sm:btn-sm text-white gap-1.5 px-2">
                            <i data-lucide="user-check" class="w-4 h-4 text-amber-400 shrink-0"></i>
                            <span class="hidden sm:inline max-w-[140px] truncate">{{ auth()->user()->name }}</span>
                        </div>
                        <ul tabindex="0" class="menu menu-sm dropdown-content bg-base-100 text-slate-800 rounded-box z-50 mt-3 w-60 p-2 shadow-xl border border-slate-200">
                            <li class="menu-title text-xs text-slate-500">
                                {{ auth()->user()->name }} ({{ strtoupper(auth()->user()->getRoleNames()->first() ?? '') }})
                            </li>
                            <li>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="text-error font-semibold w-full text-left flex items-center gap-2 py-2">
                                        <i data-lucide="log-out" class="w-4 h-4"></i> Cerrar Sesión
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>
                @endauth
            </div>
        </div>
    </header>

    <!-- Barra de Navegación Operativa Responsiva (Scroll horizontal táctil en móvil) -->
    @auth
    <nav class="bg-white border-b border-slate-200 px-3 sm:px-6 lg:px-8 py-2 flex items-center gap-1.5 sm:gap-2 overflow-x-auto no-scrollbar shadow-xs">
        @role('admin')
            <a href="{{ route('admin.dashboard') }}" class="btn btn-xs sm:btn-sm shrink-0 {{ request()->routeIs('admin.dashboard') ? 'btn-neutral' : 'btn-ghost' }}">
                <i data-lucide="bar-chart-3" class="w-4 h-4"></i> Analíticas
            </a>
            <a href="{{ route('admin.users.index') }}" class="btn btn-xs sm:btn-sm shrink-0 {{ request()->routeIs('admin.users.*') ? 'btn-neutral' : 'btn-ghost' }}">
                <i data-lucide="users" class="w-4 h-4"></i> Usuarios y Sedes
            </a>
            <a href="{{ route('admin.rates.index') }}" class="btn btn-xs sm:btn-sm relative shrink-0 {{ request()->routeIs('admin.rates.*') ? 'btn-neutral' : 'btn-ghost' }}">
                <i data-lucide="coins" class="w-4 h-4"></i> Divisas
                @if(!empty($hasRateAlert))
                    <span class="flex h-2.5 w-2.5 -top-0.5 -right-0.5 absolute" title="Nueva cotización SUNAT disponible">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-500 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-rose-600"></span>
                    </span>
                @endif
            </a>
            <a href="{{ route('admin.extras.index') }}" class="btn btn-xs sm:btn-sm shrink-0 {{ request()->routeIs('admin.extras.*') ? 'btn-neutral' : 'btn-ghost' }}">
                <i data-lucide="concierge-bell" class="w-4 h-4"></i> Servicios Extra
            </a>
        @endrole

        @hasanyrole('admin|recepcion')
            <a href="{{ route('reception.dashboard') }}" class="btn btn-xs sm:btn-sm shrink-0 {{ request()->routeIs('reception.dashboard') ? 'btn-primary' : 'btn-ghost' }}">
                <i data-lucide="layout-grid" class="w-4 h-4"></i> Matriz Habitaciones
            </a>
            <a href="{{ route('reservations.create') }}" class="btn btn-xs sm:btn-sm shrink-0 {{ request()->routeIs('reservations.create') ? 'btn-primary' : 'btn-ghost' }}">
                <i data-lucide="calendar-plus" class="w-4 h-4"></i> Nueva Reserva
            </a>
            <a href="{{ route('reservations.index') }}" class="btn btn-xs sm:btn-sm shrink-0 {{ request()->routeIs('reservations.index') ? 'btn-primary' : 'btn-ghost' }}">
                <i data-lucide="clipboard-list" class="w-4 h-4"></i> Reservas / Caja
            </a>
            <a href="{{ route('complaints.index') }}" class="btn btn-xs sm:btn-sm shrink-0 {{ request()->routeIs('complaints.*') ? 'btn-primary' : 'btn-ghost' }}">
                <i data-lucide="book-open-check" class="w-4 h-4"></i> Reclamaciones
            </a>
        @endhasanyrole

        @hasanyrole('admin|recepcion|housekeeping')
            <a href="{{ route('housekeeping.index') }}" class="btn btn-xs sm:btn-sm shrink-0 {{ request()->routeIs('housekeeping.*') ? 'btn-accent' : 'btn-ghost' }}">
                <i data-lucide="sparkles" class="w-4 h-4"></i> Housekeeping & Lost/Found
            </a>
        @endhasanyrole
    </nav>
    @endauth

    <!-- Contenedor Principal Responsivo -->
    <main class="flex-1 w-full max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-4 sm:py-6">
        @if(!empty($hasRateAlert) && !request()->routeIs('admin.rates.*'))
            <div class="alert bg-slate-900 text-white border-l-4 border-rose-500 mb-4 shadow-md flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 p-3 sm:p-4">
                <div class="flex items-start sm:items-center gap-2.5">
                    <span class="relative flex h-3 w-3 shrink-0 mt-1 sm:mt-0">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-3 w-3 bg-rose-500"></span>
                    </span>
                    <div class="text-xs sm:text-sm leading-snug">
                        <strong class="text-amber-400">¡Nueva cotización SUNAT detectada!</strong>
                        Propuesta hotel — <strong>USD:</strong> Compra S/ {{ number_format($rateAlertSummary['usd_buy'], 4) }} / Venta S/ {{ number_format($rateAlertSummary['usd_sell'], 4) }} ·
                        <strong>EUR:</strong> Compra S/ {{ number_format($rateAlertSummary['eur_buy'], 4) }} / Venta S/ {{ number_format($rateAlertSummary['eur_sell'], 4) }}
                    </div>
                </div>
                <a href="{{ route('admin.rates.index') }}" class="btn btn-xs btn-warning font-bold w-full sm:w-auto">
                    Revisar y Aprobar →
                </a>
            </div>
        @endif

        @if(session('success'))
            <div class="alert alert-success mb-4 shadow-sm text-xs sm:text-sm py-3">
                <i data-lucide="check-circle-2" class="w-5 h-5 shrink-0"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-error mb-4 shadow-sm text-xs sm:text-sm py-3">
                <i data-lucide="alert-triangle" class="w-5 h-5 shrink-0"></i>
                <ul class="list-disc list-inside">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    @auth
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/sw.js').catch(() => {});
        }

        const isUserBusy = () => {
            const active = document.activeElement;
            if (active && ['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName)) return true;
            return document.querySelector('[x-show="selectedRoomModal"]:not([style*="display: none"])') !== null;
        };

        const syncScreenSmoothly = (toastMsg = null) => {
            if (isUserBusy()) return;
            if (toastMsg && window.Swal) {
                Swal.fire({
                    toast: true,
                    position: 'bottom-end',
                    icon: 'info',
                    title: toastMsg,
                    showConfirmButton: false,
                    timer: 2200
                });
            }
            setTimeout(() => window.location.reload(), toastMsg ? 900 : 150);
        };

        if (window.Echo) {
            window.Echo.channel('luxstay.operations')
                .listen('.operations.updated', (e) => {
                    syncScreenSmoothly(e.message || 'Actualización operativa recibida');
                });
        }

        let currentFingerprint = null;
        const pollSync = async () => {
            if (document.hidden || isUserBusy()) return;
            try {
                const res = await fetch('{{ route("api.sync-fingerprint") }}', {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) return;
                const data = await res.json();
                if (currentFingerprint === null) {
                    currentFingerprint = data.fingerprint;
                } else if (data.fingerprint !== currentFingerprint) {
                    currentFingerprint = data.fingerprint;
                    syncScreenSmoothly('Sincronizando cambios en vivo...');
                }
            } catch (err) {}
        };

        setInterval(pollSync, 5000);
        pollSync();
    });
    </script>
    @endauth

    @stack('scripts')
</body>
</html>