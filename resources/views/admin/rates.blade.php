@extends('layouts.app')

@section('title', 'Divisas SUNAT en Tiempo Real — LuxStay PMS')

@section('content')
<div class="space-y-6" x-data="sunatMonitor(@js($liveProposal))">
    <!-- Alerta en Tiempo Real SUNAT -->
    <div class="card bg-slate-900 text-white shadow-lg border border-slate-700">
        <div class="card-body p-5 space-y-4">
            <div class="flex flex-wrap justify-between items-start gap-3">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="badge font-bold" :class="proposal.api_connected ? 'badge-success' : 'badge-warning'" x-text="proposal.provider_name"></span>
                        <h1 class="text-lg font-bold">Monitor de Tipo de Cambio en Tiempo Real</h1>
                    </div>
                    <p class="text-xs text-slate-300 mt-1.5">
                        Programación automática: <strong>06:00 AM</strong> y <strong>12:00 PM</strong> (con 3 verificaciones cada 15 min) ·
                        Último ciclo automático: <span class="text-amber-300 font-semibold" x-text="(proposal.schedule_info?.slot ?? 'En espera') + ' (' + (proposal.schedule_info?.executed_at ?? '06:00 AM y 12:00 PM') + ')'"></span>
                    </p>
                </div>

                <div class="flex items-center gap-3 text-xs text-slate-400">
                    <span>
                        Publicación SUNAT: <strong class="text-slate-200" x-text="proposal.sunat_date"></strong> ·
                        Próxima ventana SUNAT: <strong class="text-amber-300" x-text="nextWindowLabel"></strong>
                    </span>
                    <button type="button" @click="refreshNow(true)" :disabled="loading" class="btn btn-xs btn-outline text-white border-slate-600">
                        <span x-text="loading ? 'Consultando...' : '↻ Actualizar Ahora'"></span>
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach(['USD' => 'Dólar Americano ($)', 'EUR' => 'Euro (€) — Ref. Cruzada SUNAT'] as $curr => $label)
                    <div class="p-4 rounded-xl bg-slate-800 space-y-3 border"
                         :class="proposal['{{ $curr }}'].has_diff ? 'border-amber-400' : 'border-slate-700'">
                        <div class="flex justify-between items-center">
                            <span class="font-bold text-amber-400">{{ $label }}</span>
                            <template x-if="proposal['{{ $curr }}'].has_diff">
                                <span class="badge badge-warning badge-xs font-bold animate-pulse">NUEVA TASA SUNAT DETECTADA</span>
                            </template>
                            <template x-if="!proposal['{{ $curr }}'].has_diff">
                                <span class="badge badge-ghost badge-xs">SIN VARIACIÓN</span>
                            </template>
                        </div>

                        <div class="grid grid-cols-3 gap-2 text-xs bg-slate-900/60 p-2.5 rounded-lg">
                            <div>
                                <div class="text-slate-400">Tasa Actual Hotel</div>
                                <div class="font-bold text-white">C: S/ <span x-text="Number(proposal['{{ $curr }}'].current_buy).toFixed(4)"></span></div>
                                <div class="font-bold text-white">V: S/ <span x-text="Number(proposal['{{ $curr }}'].current_sell).toFixed(4)"></span></div>
                            </div>
                            <div>
                                <div class="text-slate-400">Oficial SUNAT</div>
                                <div class="text-slate-200">C: S/ <span x-text="Number(proposal['{{ $curr }}'].sunat_buy).toFixed(4)"></span></div>
                                <div class="text-slate-200">V: S/ <span x-text="Number(proposal['{{ $curr }}'].sunat_sell).toFixed(4)"></span></div>
                            </div>
                            <div>
                                <div class="text-amber-300 font-semibold">Propuesta Hotel</div>
                                <div class="font-bold text-emerald-400">C: S/ <span x-text="Number(proposal['{{ $curr }}'].proposed_buy).toFixed(4)"></span></div>
                                <div class="font-bold text-blue-400">V: S/ <span x-text="Number(proposal['{{ $curr }}'].proposed_sell).toFixed(4)"></span></div>
                            </div>
                        </div>

                        <form method="POST" action="{{ route('admin.rates.store') }}" class="space-y-2">
                            @csrf
                            <input type="hidden" name="currency" value="{{ $curr }}">
                            <input type="hidden" name="source" value="sunat_api">
                            <input type="hidden" name="sunat_buy_ref" :value="proposal['{{ $curr }}'].sunat_buy">
                            <input type="hidden" name="sunat_sell_ref" :value="proposal['{{ $curr }}'].sunat_sell">
                            <input type="hidden" name="effective_date" value="{{ now()->timezone('America/Lima')->toDateString() }}">

                            <div class="grid grid-cols-2 gap-2">
                                <input type="number" step="0.0001" name="buy_rate" x-model="proposal['{{ $curr }}'].proposed_buy" required class="input input-bordered input-xs bg-slate-900 text-white w-full" title="Compra">
                                <input type="number" step="0.0001" name="sell_rate" x-model="proposal['{{ $curr }}'].proposed_sell" required class="input input-bordered input-xs bg-slate-900 text-white w-full" title="Venta">
                            </div>

                            <input type="text" name="justification" required minlength="10"
                                   placeholder="Justificación obligatoria (mín. 10 caracteres, ej. Actualización según cotización SUNAT del día)..."
                                   class="input input-bordered input-xs bg-slate-900 text-white w-full">

                            <div class="flex gap-2 justify-end">
                                <button type="submit" name="decision" value="rejected" class="btn btn-xs btn-error text-white">Rechazar Cambio</button>
                                <button type="submit" name="decision" value="approved" class="btn btn-xs btn-success text-white">Aceptar y Aplicar Globalmente</button>
                            </div>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- Bitácora Auditada de Cambios de Divisas -->
    <div class="card bg-white shadow-sm border border-slate-200">
        <div class="card-body">
            <h2 class="card-title text-lg mb-2">Historial Auditado de Tipos de Cambio (Quién, Cuándo y Por Qué)</h2>
            <div class="overflow-x-auto">
                <table class="table table-xs">
                    <thead>
                        <tr>
                            <th>Fecha y Hora Exacta (Perú)</th>
                            <th>Administrador</th>
                            <th>Divisa</th>
                            <th>Compra (S/)</th>
                            <th>Venta (S/)</th>
                            <th>Fuente</th>
                            <th>Estado</th>
                            <th>Justificación Obligatoria</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rates as $r)
                        <tr>
                            <td class="font-mono">{{ $r->created_at->timezone('America/Lima')->format('d/m/Y H:i:s') }}</td>
                            <td class="font-semibold">{{ $r->updater?->name ?? 'Sistema' }}</td>
                            <td class="font-bold">{{ $r->currency }}</td>
                            <td class="text-emerald-700 font-bold">S/ {{ number_format($r->buy_rate, 4) }}</td>
                            <td class="text-blue-700 font-bold">S/ {{ number_format($r->sell_rate, 4) }}</td>
                            <td class="uppercase text-[10px]">{{ $r->source === 'sunat_api' ? 'SUNAT OFICIAL' : 'APERTURA MANUAL' }}</td>
                            <td>
                                <span class="badge badge-xs {{ $r->status === 'approved' ? 'badge-success' : 'badge-error' }}">
                                    {{ $r->status === 'approved' ? 'APROBADO' : 'RECHAZADO' }}
                                </span>
                            </td>
                            <td class="max-w-xs font-medium text-slate-700">{{ $r->justification }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function sunatMonitor(initialData) {
    return {
        proposal: initialData,
        nextWindowLabel: '',
        loading: false,
        lastTriggeredSlot: '',
        init() {
            this.updateWindowClock();
            setInterval(() => this.updateWindowClock(), 1000);
        },
        updateWindowClock() {
            const now = new Date();
            const slots = [
                { h: 6, m: 0, label: '06:00 AM (Apertura SUNAT)' },
                { h: 6, m: 15, label: '06:15 AM (Check 1/3)' },
                { h: 6, m: 30, label: '06:30 AM (Check 2/3)' },
                { h: 6, m: 45, label: '06:45 AM (Check 3/3)' },
                { h: 12, m: 0, label: '12:00 PM (Medio Día SUNAT)' },
                { h: 12, m: 15, label: '12:15 PM (Check 1/3)' },
                { h: 12, m: 30, label: '12:30 PM (Check 2/3)' },
                { h: 12, m: 45, label: '12:45 PM (Check 3/3)' },
            ];

            const currentKey = `${now.getHours()}:${now.getMinutes()}`;
            const activeSlot = slots.find(s => s.h === now.getHours() && s.m === now.getMinutes());
            if (activeSlot && now.getSeconds() === 0 && this.lastTriggeredSlot !== currentKey) {
                this.lastTriggeredSlot = currentKey;
                this.refreshNow(true);
            }

            const next = slots.find(s => (s.h > now.getHours()) || (s.h === now.getHours() && s.m > now.getMinutes()));
            this.nextWindowLabel = next ? next.label : 'Mañana 06:00 AM (Apertura SUNAT)';
        },
        async refreshNow(force = false) {
            this.loading = true;
            try {
                const url = force
                    ? '{{ route("admin.rates.live") }}?force=1'
                    : '{{ route("admin.rates.live") }}';
                const res = await fetch(url, {
                    headers: { 'Accept': 'application/json' }
                });
                if (res.ok) {
                    this.proposal = await res.json();
                    if (this.proposal.USD.has_diff || this.proposal.EUR.has_diff) {
                        Swal.fire({
                            toast: true,
                            position: 'top-end',
                            icon: 'warning',
                            title: 'Nueva cotización SUNAT detectada',
                            text: 'Revisa y aprueba la propuesta de USD/EUR con tu justificación.',
                            showConfirmButton: false,
                            timer: 5000
                        });
                    }
                }
            } finally {
                this.loading = false;
            }
        }
    };
}
</script>
@endpush