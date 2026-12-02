<!DOCTYPE html>
<html lang="es" data-theme="corporate">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'LuxStay PMS')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-100 text-slate-800 min-h-screen flex flex-col">

    <!-- Navbar Superior -->
    <header class="navbar bg-slate-900 text-white shadow-md px-4 lg:px-8 sticky top-0 z-40">
        <div class="flex-1 gap-3">
            <a href="{{ route('login') }}" class="flex items-center gap-2 font-bold text-xl tracking-tight">
                <i data-lucide="hotel" class="w-6 h-6 text-amber-400"></i>
                <span>LuxStay <span class="text-amber-400">PMS</span></span>
            </a>
            @auth
                <span class="badge badge-warning badge-sm font-semibold ml-2">
                    {{ auth()->user()->branch?->name ?? 'TODAS LAS SEDES (GLOBAL)' }}
                </span>
            @endauth
        </div>

        <div class="flex-none gap-3">
            <a href="{{ route('public.booking') }}" target="_blank" class="btn btn-ghost btn-sm text-slate-200">
                <i data-lucide="globe" class="w-4 h-4"></i> Portal Web Clientes
            </a>

            @auth
                <div class="dropdown dropdown-end">
                    <div tabindex="0" role="button" class="btn btn-ghost btn-sm text-white gap-2">
                        <i data-lucide="user-check" class="w-4 h-4 text-amber-400"></i>
                        <span class="hidden sm:inline">{{ auth()->user()->name }}</span>
                    </div>
                    <ul tabindex="0" class="menu menu-sm dropdown-content bg-base-100 text-slate-800 rounded-box z-50 mt-3 w-56 p-2 shadow-xl">
                        <li class="menu-title">Rol: {{ strtoupper(auth()->user()->getRoleNames()->first() ?? '') }}</li>
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="text-error font-medium w-full text-left flex items-center gap-2">
                                    <i data-lucide="log-out" class="w-4 h-4"></i> Cerrar Sesión
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            @endauth
        </div>
    </header>

<!-- Barra de Navegación Operativa según Rol -->
    @auth
    <nav class="bg-white border-b border-slate-200 px-4 lg:px-8 py-2 flex flex-wrap gap-2 shadow-xs">
        @role('admin')
            <a href="{{ route('admin.dashboard') }}" class="btn btn-sm {{ request()->routeIs('admin.dashboard') ? 'btn-neutral' : 'btn-ghost' }}">
                <i data-lucide="bar-chart-3" class="w-4 h-4"></i> Analíticas & Estrategia
            </a>
            <a href="{{ route('admin.users.index') }}" class="btn btn-sm {{ request()->routeIs('admin.users.*') ? 'btn-neutral' : 'btn-ghost' }}">
                <i data-lucide="users" class="w-4 h-4"></i> Usuarios y Sedes
            </a>
            <a href="{{ route('admin.rates.index') }}" class="btn btn-sm relative {{ request()->routeIs('admin.rates.*') ? 'btn-neutral' : 'btn-ghost' }}">
                <i data-lucide="coins" class="w-4 h-4"></i> Divisas (PEN/USD/EUR)
                @if(!empty($hasRateAlert))
                    <span class="flex h-3 w-3 -top-1 -right-1 absolute" title="Nueva cotización SUNAT disponible">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-500 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-3 w-3 bg-rose-600"></span>
                    </span>
                @endif
            </a>
            <a href="{{ route('admin.extras.index') }}" class="btn btn-sm {{ request()->routeIs('admin.extras.*') ? 'btn-neutral' : 'btn-ghost' }}">
                <i data-lucide="concierge-bell" class="w-4 h-4"></i> Servicios Extra
            </a>
        @endrole

        @hasanyrole('admin|recepcion')
            <a href="{{ route('reception.dashboard') }}" class="btn btn-sm {{ request()->routeIs('reception.dashboard') ? 'btn-primary' : 'btn-ghost' }}">
                <i data-lucide="layout-grid" class="w-4 h-4"></i> Matriz Habitaciones
            </a>
            <a href="{{ route('reservations.create') }}" class="btn btn-sm {{ request()->routeIs('reservations.create') ? 'btn-primary' : 'btn-ghost' }}">
                <i data-lucide="calendar-plus" class="w-4 h-4"></i> Nueva Reserva (6 Pasos)
            </a>
            <a href="{{ route('reservations.index') }}" class="btn btn-sm {{ request()->routeIs('reservations.index') ? 'btn-primary' : 'btn-ghost' }}">
                <i data-lucide="clipboard-list" class="w-4 h-4"></i> Reservas / Check-in / Caja
            </a>
            <a href="{{ route('complaints.index') }}" class="btn btn-sm {{ request()->routeIs('complaints.*') ? 'btn-primary' : 'btn-ghost' }}">
                <i data-lucide="book-open-check" class="w-4 h-4"></i> Libro Reclamaciones
            </a>
        @endhasanyrole

        @hasanyrole('admin|housekeeping')
            <a href="{{ route('housekeeping.index') }}" class="btn btn-sm {{ request()->routeIs('housekeeping.*') ? 'btn-accent' : 'btn-ghost' }}">
                <i data-lucide="sparkles" class="w-4 h-4"></i> Housekeeping & Lost/Found
            </a>
        @endhasanyrole
    </nav>
    @endauth

    <!-- Alertas Globales -->
    <main class="flex-1 container mx-auto px-4 py-6">
        @if(!empty($hasRateAlert) && !request()->routeIs('admin.rates.*'))
            <div class="alert bg-slate-900 text-white border-l-4 border-rose-500 mb-4 shadow-md flex flex-wrap justify-between items-center gap-3">
                <div class="flex items-center gap-3">
                    <span class="relative flex h-3 w-3 shrink-0">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-3 w-3 bg-rose-500"></span>
                    </span>
                    <div class="text-xs sm:text-sm">
                        <strong class="text-amber-400">¡Nueva cotización SUNAT detectada!</strong>
                        Propuesta hotel — <strong>USD:</strong> Compra S/ {{ number_format($rateAlertSummary['usd_buy'], 4) }} / Venta S/ {{ number_format($rateAlertSummary['usd_sell'], 4) }} ·
                        <strong>EUR:</strong> Compra S/ {{ number_format($rateAlertSummary['eur_buy'], 4) }} / Venta S/ {{ number_format($rateAlertSummary['eur_sell'], 4) }}
                    </div>
                </div>
                <a href="{{ route('admin.rates.index') }}" class="btn btn-xs btn-warning font-bold">
                    Revisar y Aprobar / Rechazar →
                </a>
            </div>
        @endif

        @if(session('success'))
            <div class="alert alert-success mb-4 shadow-sm">
                <i data-lucide="check-circle-2" class="w-5 h-5"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-error mb-4 shadow-sm">
                <i data-lucide="alert-triangle" class="w-5 h-5"></i>
                <ul class="list-disc list-inside text-sm">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    @stack('scripts')
</body>
</html>