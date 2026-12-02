@extends('layouts.app')

@section('title', 'Iniciar Sesión — LuxStay PMS')

@section('content')
<div class="max-w-md mx-auto mt-10">
    <div class="card bg-white shadow-xl border border-slate-200">
        <div class="card-body">
            <div class="text-center mb-4">
                <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-slate-900 text-amber-400 mb-3">
                    <i data-lucide="shield-check" class="w-8 h-8"></i>
                </div>
                <h1 class="text-2xl font-bold text-slate-900">LuxStay PMS</h1>
                <p class="text-sm text-slate-500">Acceso Operativo Multisucursal (Cusco · Písac · Arequipa)</p>
            </div>

            <form method="POST" action="{{ route('login.submit') }}" class="space-y-4">
                @csrf
                <div class="form-control">
                    <label class="label"><span class="label-text font-semibold">Correo Institucional</span></label>
                    <input type="email" name="email" value="{{ old('email') }}" required autofocus
                           placeholder="ejemplo@luxstay.com" class="input input-bordered w-full">
                </div>

                <div class="form-control">
                    <label class="label"><span class="label-text font-semibold">Contraseña</span></label>
                    <input type="password" name="password" required
                           placeholder="••••••••" class="input input-bordered w-full">
                </div>

                <div class="flex items-center justify-between">
                    <label class="label cursor-pointer gap-2">
                        <input type="checkbox" name="remember" class="checkbox checkbox-sm checkbox-primary">
                        <span class="label-text text-xs">Mantener sesión</span>
                    </label>
                </div>

                <button type="submit" class="btn btn-neutral w-full">
                    <i data-lucide="log-in" class="w-4 h-4"></i> Ingresar al Sistema
                </button>
            </form>

            <div class="divider text-xs text-slate-400">Credenciales de Prueba (Clave: LuxStay2026!)</div>
            <div class="grid grid-cols-1 gap-1.5 text-xs bg-slate-50 p-3 rounded-lg border border-slate-200">
                <div><strong>Admin Global:</strong> <code>admin@luxstay.com</code></div>
                <div><strong>Recepción Cusco:</strong> <code>recepcion.cusco@luxstay.com</code></div>
                <div><strong>Recepción Písac:</strong> <code>recepcion.pisac@luxstay.com</code></div>
                <div><strong>Recepción Arequipa:</strong> <code>recepcion.arequipa@luxstay.com</code></div>
                <div><strong>Housekeeping Cusco:</strong> <code>hk.cusco@luxstay.com</code></div>
            </div>
        </div>
    </div>
</div>
@endsection