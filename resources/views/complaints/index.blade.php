<!DOCTYPE html>
<html lang="es" data-theme="corporate">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Libro de Reclamaciones — LuxStay Hotels</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-100 text-slate-800 min-h-screen flex flex-col">

    <!-- Navbar adaptado si es personal autenticado o cliente público -->
    <header class="navbar bg-slate-900 text-white px-4 lg:px-8 shadow-md">
        <div class="flex-1 gap-2">
            <i data-lucide="book-open-check" class="w-6 h-6 text-amber-400"></i>
            <span class="font-bold text-lg">LuxStay <span class="text-amber-400">Libro de Reclamaciones</span></span>
        </div>
        <div class="flex-none gap-2">
            <a href="{{ route('public.booking') }}" class="btn btn-ghost btn-xs text-slate-200">← Volver a Reservas Web</a>
            @auth
                @hasanyrole('admin|recepcion')
                    <a href="{{ route('reception.dashboard') }}" class="btn btn-warning btn-xs font-bold">Panel Operativo</a>
                @endhasanyrole
            @endauth
        </div>
    </header>

    <main class="flex-1 container mx-auto px-4 py-6 space-y-6" x-data="{ selectedComplaint: null }">
        @if(session('success'))
            <div class="alert alert-success shadow-sm">
                <i data-lucide="check-circle-2" class="w-5 h-5"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        <!-- Panel Ejecutivo Exclusivo para Admin y Recepción -->
        @if(auth()->check() && auth()->user()->hasAnyRole(['admin', 'recepcion']))
            <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
                <div class="p-4 rounded-xl bg-slate-900 text-white">
                    <div class="text-xs text-slate-400">Total Global</div>
                    <div class="text-2xl font-extrabold">{{ $totalComplaints }}</div>
                </div>
                <div class="p-4 rounded-xl bg-amber-500 text-white">
                    <div class="text-xs text-amber-100">Pendientes</div>
                    <div class="text-2xl font-extrabold">{{ $pendingComplaints }}</div>
                </div>
                @foreach($byBranchCounts as $bc)
                    <div class="p-4 rounded-xl bg-white border border-slate-200">
                        <div class="text-xs text-slate-500 truncate">{{ $bc->name }}</div>
                        <div class="text-2xl font-extrabold text-slate-900">{{ $bc->complaints_count }}</div>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="grid grid-cols-1 {{ (auth()->check() && auth()->user()->hasAnyRole(['admin', 'recepcion'])) ? 'lg:grid-cols-3' : 'max-w-2xl mx-auto w-full' }} gap-6">
            <!-- Formulario Público de Registro -->
            <div class="card bg-white shadow-sm border border-slate-200 h-fit">
                <div class="card-body space-y-3">
                    <h1 class="card-title text-lg">Registrar Reclamo, Queja o Consulta</h1>
                    <p class="text-xs text-slate-500">Conforme al Código de Protección y Defensa del Consumidor (INDECOPI).</p>

                    <form method="POST" action="{{ route('complaints.store') }}" class="space-y-2.5">
                        @csrf
                        <select name="branch_id" required class="select select-bordered select-sm w-full">
                            @foreach($branches as $b)
                                <option value="{{ $b->id }}">{{ $b->name }}</option>
                            @endforeach
                        </select>

                        <select name="record_type" required class="select select-bordered select-sm w-full">
                            <option value="reclamo">Reclamo (Disconformidad con el servicio o habitación)</option>
                            <option value="queja">Queja (Malestar respecto a la atención del personal)</option>
                            <option value="consulta">Consulta / Sugerencia General</option>
                        </select>

                        <input type="text" name="consumer_name" value="{{ auth()->check() && auth()->user()->hasRole('cliente') ? auth()->user()->name : '' }}" required placeholder="Nombres y Apellidos *" class="input input-bordered input-sm w-full">
                        <input type="text" name="consumer_document" required placeholder="DNI / Pasaporte / CE *" class="input input-bordered input-sm w-full">
                        <input type="email" name="consumer_email" value="{{ auth()->check() && auth()->user()->hasRole('cliente') ? auth()->user()->email : '' }}" required placeholder="Correo Electrónico *" class="input input-bordered input-sm w-full">
                        <input type="text" name="consumer_phone" placeholder="Teléfono / WhatsApp (opcional)" class="input input-bordered input-sm w-full">
                        <textarea name="detail" rows="3" required placeholder="Detalle del reclamo, queja o consulta *" class="textarea textarea-bordered textarea-sm w-full"></textarea>
                        <textarea name="consumer_request" rows="2" required placeholder="Pedido concreto o solución esperada *" class="textarea textarea-bordered textarea-sm w-full"></textarea>

                        <button type="submit" class="btn btn-neutral btn-sm w-full">Enviar Registro Oficial</button>
                    </form>
                </div>
            </div>

            <!-- Bandeja Ejecutiva (Solo visible para Admin / Recepción) -->
            @if(auth()->check() && auth()->user()->hasAnyRole(['admin', 'recepcion']))
            <div class="lg:col-span-2 card bg-white shadow-sm border border-slate-200">
                <div class="card-body">
                    <div class="flex flex-wrap justify-between items-center gap-2 mb-3">
                        <h2 class="card-title text-lg">Bandeja de Hojas Registradas</h2>
                        <div class="flex gap-1.5">
                            <a href="{{ route('complaints.index') }}" class="btn btn-xs {{ !request('branch_id') ? 'btn-neutral' : 'btn-ghost' }}">Todas</a>
                            @foreach($branches as $b)
                                <a href="{{ route('complaints.index', ['branch_id' => $b->id]) }}" class="btn btn-xs {{ request('branch_id') == $b->id ? 'btn-primary' : 'btn-ghost' }}">{{ $b->code }}</a>
                            @endforeach
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="table table-xs">
                            <thead>
                                <tr>
                                    <th>Código / Sede</th>
                                    <th>Cliente</th>
                                    <th>Tipo</th>
                                    <th>Descripción Breve</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($complaints as $c)
                                <tr @click="selectedComplaint = @js($c)" class="cursor-pointer hover:bg-blue-50 transition">
                                    <td>
                                        <div class="font-bold">{{ $c->tracking_code }}</div>
                                        <div class="text-[10px] text-slate-500">{{ $c->branch->name }}</div>
                                    </td>
                                    <td>
                                        <div class="font-medium">{{ $c->consumer_name }}</div>
                                        <div class="text-[10px] text-slate-500">{{ $c->consumer_document }}</div>
                                    </td>
                                    <td>
                                        <span class="badge badge-xs uppercase {{ $c->record_type === 'reclamo' ? 'badge-error' : ($c->record_type === 'queja' ? 'badge-warning' : 'badge-info') }}">
                                            {{ $c->record_type }}
                                        </span>
                                    </td>
                                    <td class="max-w-xs truncate">{{ \Illuminate\Support\Str::limit($c->detail, 55) }}</td>
                                    <td>
                                        <span class="badge badge-xs {{ $c->status === 'answered' ? 'badge-success' : 'badge-ghost' }}">
                                            {{ $c->status === 'answered' ? 'Respondido' : 'Pendiente' }}
                                        </span>
                                    </td>
                                </tr>
                                @empty
                                <tr><td colspan="5" class="text-center py-6 text-slate-400">No hay registros en esta sede.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3">{{ $complaints->links() }}</div>
                </div>
            </div>
            @endif
        </div>

        <!-- Modal de Detalle Completo y Respuesta al Hacer Clic -->
        <div x-show="selectedComplaint" x-cloak class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl space-y-4" @click.away="selectedComplaint = null">
                <div class="flex justify-between items-start border-b pb-3">
                    <div>
                        <span class="badge badge-neutral badge-sm" x-text="selectedComplaint?.tracking_code"></span>
                        <h3 class="text-lg font-bold text-slate-900 mt-1" x-text="selectedComplaint?.consumer_name"></h3>
                        <p class="text-xs text-slate-500">
                            Doc: <span x-text="selectedComplaint?.consumer_document"></span> ·
                            Email: <span x-text="selectedComplaint?.consumer_email"></span> ·
                            Tel: <span x-text="selectedComplaint?.consumer_phone || 'No registrado'"></span>
                        </p>
                    </div>
                    <button @click="selectedComplaint = null" class="btn btn-xs btn-circle btn-ghost">✕</button>
                </div>

                <div class="space-y-2 text-xs">
                    <div class="p-3 rounded-lg bg-slate-50 border">
                        <strong class="block text-slate-700 mb-1">Detalle Completo:</strong>
                        <p x-text="selectedComplaint?.detail"></p>
                    </div>
                    <div class="p-3 rounded-lg bg-amber-50 border border-amber-200">
                        <strong class="block text-amber-900 mb-1">Pedido del Consumidor:</strong>
                        <p x-text="selectedComplaint?.consumer_request"></p>
                    </div>
                    <template x-if="selectedComplaint?.hotel_response">
                        <div class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900">
                            <strong class="block mb-1">Respuesta Oficial Emitida:</strong>
                            <p x-text="selectedComplaint?.hotel_response"></p>
                        </div>
                    </template>
                </div>

                <template x-if="selectedComplaint && !selectedComplaint.hotel_response">
                    <form method="POST" :action="'/libro-reclamaciones/' + selectedComplaint.id + '/responder'" class="space-y-2 pt-2 border-t">
                        @csrf @method('PATCH')
                        <label class="label"><span class="label-text text-xs font-bold">Escribir Respuesta Oficial del Hotel</span></label>
                        <textarea name="hotel_response" rows="3" required class="textarea textarea-bordered textarea-sm w-full" placeholder="Redacte la solución formal para el cliente..."></textarea>
                        <div class="flex justify-end gap-2">
                            <button type="button" @click="selectedComplaint = null" class="btn btn-xs btn-ghost">Cerrar</button>
                            <button type="submit" class="btn btn-xs btn-primary">Guardar y Notificar Respuesta</button>
                        </div>
                    </form>
                </template>
            </div>
        </div>
    </main>
</body>
</html>