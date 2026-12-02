<!DOCTYPE html>
<html lang="es" data-theme="corporate">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Libro de Reclamaciones Virtual (INDECOPI) — LuxStay Hotels</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-100 text-slate-800 min-h-screen flex flex-col">

    <header class="navbar bg-slate-900 text-white px-4 lg:px-8 shadow-md">
        <div class="flex-1 gap-2">
            <i data-lucide="book-open-check" class="w-6 h-6 text-amber-400"></i>
            <span class="font-bold text-lg">LuxStay <span class="text-amber-400">Libro de Reclamaciones Virtual</span></span>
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

    <main class="flex-1 container mx-auto px-4 py-6 space-y-6" x-data="{ selectedComplaint: null, isMinor: false }">
        @if(session('success'))
            <div class="alert alert-success shadow-sm">
                <i data-lucide="check-circle-2" class="w-5 h-5"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-error shadow-sm text-white text-xs">
                <ul class="list-disc pl-4">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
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
                    <div class="text-xs text-amber-100">Pendientes de Respuesta</div>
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

        <!-- Contenedor Principal: Izquierda Registro Oficial | Derecha Bandeja de Hojas -->
        <div class="grid grid-cols-1 {{ (auth()->check() && auth()->user()->hasAnyRole(['admin', 'recepcion'])) ? 'lg:grid-cols-2 items-start' : 'max-w-3xl mx-auto w-full' }} gap-6">
            <!-- COLUMNA IZQUIERDA: Formulario Oficial Hoja de Reclamación INDECOPI -->
            <div class="card bg-white shadow-sm border border-slate-200">
                <div class="card-body space-y-3 p-5">
                    <div class="border-b border-slate-200 pb-3">
                        <div class="flex justify-between items-center">
                            <span class="badge badge-neutral badge-xs font-bold">HOJA DE RECLAMACIÓN VIRTUAL</span>
                            <span class="text-[11px] font-semibold text-slate-500">Fecha: {{ now()->format('d/m/Y') }}</span>
                        </div>
                        <h1 class="text-lg font-extrabold text-slate-900 mt-1">Libro de Reclamaciones — INDECOPI</h1>
                        <div class="mt-2 p-2.5 rounded-lg bg-slate-50 border border-slate-200 text-[11px] text-slate-600 space-y-0.5">
                            <div><strong>Proveedor:</strong> INVERSIONES HOTELERAS LUXSTAY S.A.C.</div>
                            <div><strong>RUC:</strong> 20608945123 · <strong>Plazo máximo legal de atención:</strong> 15 días hábiles</div>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('complaints.store') }}" class="space-y-3">
                        @csrf
                        <div>
                            <label class="text-[11px] font-bold text-slate-700 block mb-1">1. Establecimiento / Sede del Proveedor *</label>
                            <select name="branch_id" required class="select select-bordered select-sm w-full">
                                @foreach($branches as $b)
                                    <option value="{{ $b->id }}">{{ $b->name }} — {{ $b->address }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="space-y-2 pt-2 border-t border-slate-100">
                            <div class="text-[11px] font-bold text-slate-700">2. Identificación del Consumidor Reclamante *</div>
                            <input type="text" name="consumer_name" value="{{ auth()->check() && auth()->user()->hasRole('cliente') ? auth()->user()->name : old('consumer_name') }}" required placeholder="Nombres y Apellidos completos *" class="input input-bordered input-sm w-full">
                            <input type="text" name="consumer_address" value="{{ old('consumer_address') }}" required placeholder="Domicilio completo (Calle/Av., Distrito, Ciudad) *" class="input input-bordered input-sm w-full">
                            <div class="grid grid-cols-2 gap-2">
                                <input type="text" name="consumer_document" value="{{ old('consumer_document') }}" required placeholder="DNI / CE / Pasaporte *" class="input input-bordered input-sm w-full">
                                <input type="text" name="consumer_phone" value="{{ old('consumer_phone') }}" required placeholder="Teléfono / Celular *" class="input input-bordered input-sm w-full">
                            </div>
                            <input type="email" name="consumer_email" value="{{ auth()->check() && auth()->user()->hasRole('cliente') ? auth()->user()->email : old('consumer_email') }}" required placeholder="Correo Electrónico *" class="input input-bordered input-sm w-full">

                            <!-- Opción Menor de Edad -->
                            <label class="label cursor-pointer justify-start gap-2 py-1">
                                <input type="checkbox" name="is_minor" value="1" x-model="isMinor" class="checkbox checkbox-xs checkbox-primary">
                                <span class="label-text text-xs font-medium">El consumidor es menor de edad (Completar datos del padre o representante)</span>
                            </label>

                            <div x-show="isMinor" x-cloak class="p-3 rounded-xl bg-amber-50 border border-amber-200 space-y-2">
                                <div class="text-[11px] font-bold text-amber-900">Datos del Padre, Madre o Representante Legal *</div>
                                <input type="text" name="guardian_name" placeholder="Nombres y Apellidos del Representante *" class="input input-bordered input-xs w-full bg-white">
                                <input type="text" name="guardian_address" placeholder="Domicilio del Representante *" class="input input-bordered input-xs w-full bg-white">
                                <div class="grid grid-cols-2 gap-2">
                                    <input type="text" name="guardian_phone" placeholder="Teléfono *" class="input input-bordered input-xs w-full bg-white">
                                    <input type="email" name="guardian_email" placeholder="Correo electrónico *" class="input input-bordered input-xs w-full bg-white">
                                </div>
                            </div>
                        </div>

                        <div class="space-y-2 pt-2 border-t border-slate-100">
                            <div class="text-[11px] font-bold text-slate-700">3. Identificación del Bien Contratado *</div>
                            <div class="grid grid-cols-2 gap-2">
                                <select name="contracted_good_type" required class="select select-bordered select-sm w-full">
                                    <option value="servicio">Servicio (Hospedaje / Tour)</option>
                                    <option value="producto">Producto (Consumo / Minibar)</option>
                                </select>
                                <input type="number" step="0.01" min="0" name="claimed_amount_pen" value="{{ old('claimed_amount_pen', '0.00') }}" placeholder="Monto reclamado (S/)" class="input input-bordered input-sm w-full">
                            </div>
                            <input type="text" name="contracted_good_description" value="{{ old('contracted_good_description') }}" required placeholder="Descripción del servicio o producto contratado (Ej. Habitación Matrimonial 2 noches) *" class="input input-bordered input-sm w-full">
                        </div>

                        <div class="space-y-2 pt-2 border-t border-slate-100">
                            <div class="text-[11px] font-bold text-slate-700">4. Detalle de la Reclamación y Pedido del Consumidor *</div>
                            <select name="record_type" required class="select select-bordered select-sm w-full">
                                <option value="reclamo">RECLAMO: Disconformidad relacionada con los productos o servicios</option>
                                <option value="queja">QUEJA: Malestar o descontento respecto a la atención al público</option>
                            </select>
                            <textarea name="detail" rows="3" required placeholder="Detalle claro de lo ocurrido (qué, cuándo y cómo pasó) *" class="textarea textarea-bordered textarea-sm w-full">{{ old('detail') }}</textarea>
                            <textarea name="consumer_request" rows="2" required placeholder="Pedido concreto (devolución, cambio, reparación, disculpas, etc.) *" class="textarea textarea-bordered textarea-sm w-full">{{ old('consumer_request') }}</textarea>
                        </div>

                        <p class="text-[10px] text-slate-500 leading-tight">
                            * La formulación del reclamo no impide acudir a otras vías de solución de controversias ni es requisito previo para interponer una denuncia ante el INDECOPI. El proveedor deberá dar respuesta en un plazo no mayor a quince (15) días hábiles.
                        </p>

                        <button type="submit" class="btn btn-neutral btn-sm w-full">Registrar Hoja de Reclamación Oficial</button>
                    </form>
                </div>
            </div>

            <!-- COLUMNA DERECHA: Bandeja Ejecutiva con Contador Individual en Tiempo Real -->
            @if(auth()->check() && auth()->user()->hasAnyRole(['admin', 'recepcion']))
            <div class="card bg-white shadow-sm border border-slate-200">
                <div class="card-body p-5">
                    <div class="flex flex-wrap justify-between items-center gap-2 mb-3">
                        <div>
                            <h2 class="card-title text-lg">Bandeja de Hojas Registradas</h2>
                            <p class="text-xs text-slate-500">Cada hoja cuenta con su propio cronómetro de 15 días hábiles desde su ingreso.</p>
                        </div>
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
                                    <th>Hoja / Fecha</th>
                                    <th>Consumidor</th>
                                    <th>Tipo</th>
                                    <th>Plazo Legal (15 d. hábiles)</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($complaints as $c)
                                <tr @click="selectedComplaint = @js($c)" class="cursor-pointer hover:bg-blue-50 transition">
                                    <td>
                                        <div class="font-bold text-slate-900">{{ $c->tracking_code }}</div>
                                        <div class="text-[10px] text-slate-500">{{ $c->branch->code }} · {{ $c->created_at->format('d/m/Y H:i') }}</div>
                                    </td>
                                    <td>
                                        <div class="font-medium">{{ $c->consumer_name }}</div>
                                        <div class="text-[10px] text-slate-500">{{ $c->consumer_document }}</div>
                                    </td>
                                    <td>
                                        <span class="badge badge-xs uppercase {{ $c->record_type === 'reclamo' ? 'badge-error text-white' : ($c->record_type === 'queja' ? 'badge-warning' : 'badge-info') }}">
                                            {{ $c->record_type }}
                                        </span>
                                    </td>
                                    <td>
                                        @if($c->status === 'answered')
                                            <span class="text-[11px] text-emerald-700 font-semibold">Atendido a tiempo</span>
                                        @else
                                            <div class="indecopi-countdown text-[11px] font-mono font-bold px-2 py-0.5 rounded inline-block"
                                                 data-deadline="{{ $c->deadline_iso }}">
                                                Calculando...
                                            </div>
                                            <div class="text-[9px] text-slate-400">Límite: {{ $c->deadline_formatted }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge badge-xs {{ $c->status === 'answered' ? 'badge-success text-white' : 'badge-warning' }}">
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

        <!-- Modal de Detalle Completo de la Hoja de Reclamación -->
        <div x-show="selectedComplaint" x-cloak class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto" @click.away="selectedComplaint = null">
                <div class="flex justify-between items-start border-b pb-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="badge badge-neutral badge-sm font-bold" x-text="selectedComplaint?.tracking_code"></span>
                            <span class="text-xs text-slate-500" x-text="'Registrado: ' + (selectedComplaint?.created_formatted || '')"></span>
                        </div>
                        <h3 class="text-lg font-bold text-slate-900 mt-1" x-text="selectedComplaint?.consumer_name"></h3>
                        <p class="text-xs text-slate-500">
                            Doc: <strong x-text="selectedComplaint?.consumer_document"></strong> ·
                            Email: <strong x-text="selectedComplaint?.consumer_email"></strong> ·
                            Tel: <strong x-text="selectedComplaint?.consumer_phone || 'No registrado'"></strong>
                        </p>
                        <p class="text-xs text-slate-500" x-show="selectedComplaint?.consumer_address">
                            Domicilio: <span x-text="selectedComplaint?.consumer_address"></span>
                        </p>
                    </div>
                    <button @click="selectedComplaint = null" class="btn btn-xs btn-circle btn-ghost">✕</button>
                </div>

                <!-- Si es menor de edad -->
                <template x-if="selectedComplaint?.is_minor">
                    <div class="p-3 rounded-lg bg-amber-50 border border-amber-200 text-xs">
                        <strong class="text-amber-900 block">Representante Legal (Consumidor Menor de Edad):</strong>
                        <span x-text="selectedComplaint?.guardian_name + ' · Tel: ' + selectedComplaint?.guardian_phone + ' · Email: ' + selectedComplaint?.guardian_email"></span>
                    </div>
                </template>

                <!-- Bien contratado y monto -->
                <div class="grid grid-cols-2 gap-2 p-3 rounded-lg bg-slate-50 border text-xs">
                    <div>
                        <span class="text-slate-500 block text-[10px]">Bien Contratado</span>
                        <strong class="uppercase" x-text="(selectedComplaint?.contracted_good_type || 'Servicio') + ': ' + (selectedComplaint?.contracted_good_description || 'Hospedaje')"></strong>
                    </div>
                    <div>
                        <span class="text-slate-500 block text-[10px]">Monto Reclamado</span>
                        <strong class="text-rose-700" x-text="'S/ ' + Number(selectedComplaint?.claimed_amount_pen || 0).toFixed(2)"></strong>
                    </div>
                </div>

                <div class="space-y-2 text-xs">
                    <div class="p-3 rounded-lg bg-slate-50 border">
                        <strong class="block text-slate-700 mb-1">Detalle de los Hechos:</strong>
                        <p x-text="selectedComplaint?.detail"></p>
                    </div>
                    <div class="p-3 rounded-lg bg-amber-50 border border-amber-200">
                        <strong class="block text-amber-900 mb-1">Pedido Concreto del Consumidor:</strong>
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
                        <label class="label"><span class="label-text text-xs font-bold">Escribir Respuesta Oficial del Proveedor (Plazo límite: <span x-text="selectedComplaint?.deadline_formatted"></span>)</span></label>
                        <textarea name="hotel_response" rows="3" required class="textarea textarea-bordered textarea-sm w-full" placeholder="Redacte la respuesta formal y acciones adoptadas..."></textarea>
                        <div class="flex justify-end gap-2">
                            <button type="button" @click="selectedComplaint = null" class="btn btn-xs btn-ghost">Cerrar</button>
                            <button type="submit" class="btn btn-xs btn-primary">Guardar y Notificar Respuesta</button>
                        </div>
                    </form>
                </template>
            </div>
        </div>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const updateCountdowns = () => {
            const now = new Date();
            document.querySelectorAll('.indecopi-countdown').forEach((el) => {
                const deadline = new Date(el.dataset.deadline);
                const diffMs = deadline - now;

                if (diffMs <= 0) {
                    el.textContent = 'PLAZO VENCIDO';
                    el.className = 'indecopi-countdown text-[11px] font-bold px-2 py-0.5 rounded inline-block bg-rose-600 text-white';
                    return;
                }

                const totalSeconds = Math.floor(diffMs / 1000);
                const days = Math.floor(totalSeconds / 86400);
                const hours = Math.floor((totalSeconds % 86400) / 3600);
                const mins = Math.floor((totalSeconds % 3600) / 60);
                const secs = totalSeconds % 60;

                el.textContent = `${days}d ${hours}h ${String(mins).padStart(2, '0')}m ${String(secs).padStart(2, '0')}s`;

                if (days <= 3) {
                    el.className = 'indecopi-countdown text-[11px] font-mono font-bold px-2 py-0.5 rounded inline-block bg-rose-100 text-rose-800 border border-rose-300';
                } else if (days <= 7) {
                    el.className = 'indecopi-countdown text-[11px] font-mono font-bold px-2 py-0.5 rounded inline-block bg-amber-100 text-amber-900 border border-amber-300';
                } else {
                    el.className = 'indecopi-countdown text-[11px] font-mono font-bold px-2 py-0.5 rounded inline-block bg-emerald-100 text-emerald-800 border border-emerald-300';
                }
            });
        };

        updateCountdowns();
        setInterval(updateCountdowns, 1000);
    });
    </script>
</body>
</html>