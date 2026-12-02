@extends('layouts.app')

@section('title', 'Catálogo de Servicios Extra — LuxStay PMS')

@section('content')
<div class="max-w-6xl mx-auto space-y-6">
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex flex-wrap justify-between items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Catálogo de Servicios Extra y Límites por Reserva</h1>
            <p class="text-sm text-slate-500">Define precio, disponibilidad y cantidad máxima permitida (fija, por noche o por huésped/noche) tanto en Web como en Recepción.</p>
        </div>
        <span class="badge badge-neutral badge-lg font-bold">{{ $services->count() }} Servicios Registrados</span>
    </div>

    <!-- Crear Nuevo Servicio Extra -->
    <div class="card bg-white shadow-sm border border-slate-200">
        <div class="card-body p-5">
            <h2 class="card-title text-base flex items-center gap-2">
                <i data-lucide="plus-circle" class="w-5 h-5 text-primary"></i>
                Agregar Nuevo Servicio Extra
            </h2>

            <form method="POST" action="{{ route('admin.extras.store') }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 mt-2 items-end">
                @csrf
                <div class="form-control md:col-span-2">
                    <label class="label"><span class="label-text text-xs font-semibold">Nombre del Servicio *</span></label>
                    <input type="text" name="name" required placeholder="Ej. Cena Romántica Andina" class="input input-bordered input-sm w-full">
                </div>

                <div class="form-control">
                    <label class="label"><span class="label-text text-xs font-semibold">Categoría *</span></label>
                    <select name="category" required class="select select-bordered select-sm w-full">
                        <option value="alimentacion">Alimentación</option>
                        <option value="transporte">Transporte / Cochera</option>
                        <option value="bienestar">Spa / Bienestar</option>
                        <option value="habitacion">Habitación / Late Check-out</option>
                        <option value="tours">Tours y Experiencias</option>
                    </select>
                </div>

                <div class="form-control">
                    <label class="label"><span class="label-text text-xs font-semibold">Precio (S/ PEN) *</span></label>
                    <input type="number" step="0.01" min="0" name="price_pen" required placeholder="0.00" class="input input-bordered input-sm w-full">
                </div>

                <div class="form-control">
                    <label class="label"><span class="label-text text-xs font-semibold">Regla de Tope *</span></label>
                    <select name="limit_type" required class="select select-bordered select-sm w-full">
                        <option value="fixed">Tope fijo por reserva</option>
                        <option value="per_night">Por noche de estadía</option>
                        <option value="per_guest_night">Por huésped y noche</option>
                    </select>
                </div>

                <div class="form-control">
                    <label class="label"><span class="label-text text-xs font-semibold">Cant. Máxima *</span></label>
                    <div class="flex gap-2">
                        <input type="number" name="max_quantity" value="2" min="1" max="50" required class="input input-bordered input-sm w-20 text-center font-bold">
                        <input type="hidden" name="is_active" value="1">
                        <button type="submit" class="btn btn-primary btn-sm flex-1">+ Crear</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Listado Editable de Servicios Existentes -->
    <div class="card bg-white shadow-sm border border-slate-200">
        <div class="card-body p-5 space-y-2">
            <h2 class="card-title text-base">Servicios Existentes (Configuración de Precios y Máximos)</h2>

            <div class="space-y-2">
                @foreach($services as $srv)
                    <div class="flex flex-wrap lg:flex-nowrap items-center gap-2 bg-slate-50 p-3 rounded-xl border border-slate-200">
                        <form method="POST" action="{{ route('admin.extras.update', $srv) }}" class="flex-1 grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                            @csrf @method('PUT')
                            <div class="md:col-span-3">
                                <label class="text-[10px] text-slate-400 block">Nombre</label>
                                <input type="text" name="name" value="{{ $srv->name }}" required class="input input-bordered input-xs w-full bg-white font-semibold">
                            </div>
                            <div class="md:col-span-2">
                                <label class="text-[10px] text-slate-400 block">Categoría</label>
                                <select name="category" class="select select-bordered select-xs w-full bg-white">
                                    @foreach(['alimentacion' => 'Alimentación', 'transporte' => 'Transporte / Cochera', 'bienestar' => 'Spa / Bienestar', 'habitacion' => 'Habitación / Late Check', 'tours' => 'Tours'] as $catKey => $catLabel)
                                        <option value="{{ $catKey }}" {{ $srv->category === $catKey ? 'selected' : '' }}>{{ $catLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-2">
                                <label class="text-[10px] text-slate-400 block">Precio (S/)</label>
                                <input type="number" step="0.01" min="0" name="price_pen" value="{{ $srv->price_pen }}" required class="input input-bordered input-xs w-full bg-white font-bold">
                            </div>
                            <div class="md:col-span-2">
                                <label class="text-[10px] text-slate-400 block">Regla de Tope</label>
                                <select name="limit_type" class="select select-bordered select-xs w-full bg-white">
                                    <option value="fixed" {{ $srv->limit_type === 'fixed' ? 'selected' : '' }}>Fijo por reserva</option>
                                    <option value="per_night" {{ $srv->limit_type === 'per_night' ? 'selected' : '' }}>Por noche</option>
                                    <option value="per_guest_night" {{ $srv->limit_type === 'per_guest_night' ? 'selected' : '' }}>Por huésped/noche</option>
                                </select>
                            </div>
                            <div class="md:col-span-1">
                                <label class="text-[10px] text-slate-400 block">Máx.</label>
                                <input type="number" name="max_quantity" value="{{ $srv->max_quantity }}" min="1" max="50" required class="input input-bordered input-xs w-full bg-white text-center font-bold">
                            </div>
                            <div class="md:col-span-2 flex items-end gap-1.5">
                                <div class="flex-1">
                                    <label class="text-[10px] text-slate-400 block">Estado</label>
                                    <select name="is_active" class="select select-bordered select-xs w-full {{ $srv->is_active ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : 'bg-rose-50 text-rose-800 border-rose-300' }}">
                                        <option value="1" {{ $srv->is_active ? 'selected' : '' }}>Activo</option>
                                        <option value="0" {{ !$srv->is_active ? 'selected' : '' }}>Inactivo</option>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-xs btn-neutral">Guardar</button>
                            </div>
                        </form>

                        <form method="POST" action="{{ route('admin.extras.destroy', $srv) }}" class="self-end" onsubmit="return confirm('¿Eliminar o desactivar este servicio?');">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-xs btn-error text-white" title="Eliminar">✕</button>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection