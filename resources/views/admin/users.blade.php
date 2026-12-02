@extends('layouts.app')

@section('title', 'Usuarios y Sedes — LuxStay PMS')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Formulario Nuevo Usuario -->
    <div class="card bg-white shadow-sm border border-slate-200 h-fit">
        <div class="card-body">
            <h2 class="card-title text-lg">Registrar Nuevo Trabajador</h2>
            <p class="text-xs text-slate-500 mb-2">Solo el Administrador Maestro puede crear credenciales y asignar sedes.</p>

            <form method="POST" action="{{ route('admin.users.store') }}" class="space-y-3" x-data="{ role: 'recepcion' }">
                @csrf
                <div class="form-control">
                    <label class="label"><span class="label-text text-xs font-semibold">Nombre Completo</span></label>
                    <input type="text" name="name" required class="input input-bordered input-sm w-full">
                </div>

                <div class="form-control">
                    <label class="label"><span class="label-text text-xs font-semibold">DNI / Documento</span></label>
                    <input type="text" name="document_number" required class="input input-bordered input-sm w-full">
                </div>

                <div class="form-control">
                    <label class="label"><span class="label-text text-xs font-semibold">Correo Institucional</span></label>
                    <input type="email" name="email" required class="input input-bordered input-sm w-full">
                </div>

                <div class="form-control">
                    <label class="label"><span class="label-text text-xs font-semibold">Rol del Sistema</span></label>
                    <select name="role" x-model="role" class="select select-bordered select-sm w-full">
                        <option value="recepcion">Recepción (Reservas, Caja y Check-in)</option>
                        <option value="housekeeping">Housekeeping (Limpieza, Averías y Lost/Found)</option>
                        <option value="admin">Administrador General (Acceso Total)</option>
                    </select>
                </div>

                <div class="form-control" x-show="role !== 'admin'">
                    <label class="label"><span class="label-text text-xs font-semibold">Sede Asignada</span></label>
                    <select name="branch_id" class="select select-bordered select-sm w-full">
                        <option value="">Seleccione sede...</option>
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-control">
                    <label class="label"><span class="label-text text-xs font-semibold">Contraseña Inicial (mín. 8 caracteres)</span></label>
                    <input type="password" name="password" required minlength="8" class="input input-bordered input-sm w-full">
                </div>

                <button type="submit" class="btn btn-neutral btn-sm w-full mt-2">
                    <i data-lucide="user-plus" class="w-4 h-4"></i> Crear Usuario
                </button>
            </form>
        </div>
    </div>

    <!-- Tabla de Usuarios -->
    <div class="lg:col-span-2 card bg-white shadow-sm border border-slate-200">
        <div class="card-body">
            <h2 class="card-title text-lg mb-2">Personal Registrado ({{ $users->count() }})</h2>
            <div class="overflow-x-auto">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>Correo</th>
                            <th>Rol</th>
                            <th>Sede</th>
                            <th>Estado</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $u)
                        <tr>
                            <td class="font-medium">{{ $u->name }}</td>
                            <td class="text-xs">{{ $u->email }}</td>
                            <td>
                                <span class="badge badge-sm badge-outline uppercase">
                                    {{ $u->getRoleNames()->first() }}
                                </span>
                            </td>
                            <td class="text-xs">{{ $u->branch?->name ?? 'Global (3 Sedes)' }}</td>
                            <td>
                                <span class="badge badge-sm {{ $u->is_active ? 'badge-success' : 'badge-error' }}">
                                    {{ $u->is_active ? 'Activo' : 'Inactivo' }}
                                </span>
                            </td>
                            <td>
                                @if($u->id !== auth()->id())
                                <form method="POST" action="{{ route('admin.users.toggle', $u) }}">
                                    @csrf @method('PATCH')
                                    <button class="btn btn-xs btn-ghost">
                                        {{ $u->is_active ? 'Desactivar' : 'Activar' }}
                                    </button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection