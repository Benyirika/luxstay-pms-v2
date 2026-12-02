@extends('layouts.app')

@section('title', 'Analíticas & Estrategia — LuxStay PMS')

@section('content')
<div class="space-y-6">
    <!-- Encabezado y Filtros Temporales -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Panel Ejecutivo & Inteligencia de Negocio</h1>
            <p class="text-sm text-slate-500">Todos los ingresos financieros están normalizados en Soles (PEN) según el tipo de cambio aprobado.</p>
        </div>

        <div class="join">
            @foreach(['day' => 'Hoy', 'week' => 'Semana', 'month' => 'Mes', 'year' => 'Año'] as $key => $label)
                <a href="{{ route('admin.dashboard', ['period' => $key, 'branch_id' => $selectedBranch?->id]) }}"
                   class="btn btn-sm join-item {{ $period === $key ? 'btn-neutral' : 'btn-outline' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
    </div>

    <!-- Alertas y Recomendaciones Estratégicas -->
    @if(count($insights) > 0)
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        @foreach($insights as $item)
            <div class="alert {{ $item['type'] === 'warning' ? 'alert-warning' : 'alert-info' }} shadow-sm">
                <i data-lucide="trending-up" class="w-5 h-5 shrink-0"></i>
                <div>
                    <h3 class="font-bold text-sm">{{ $item['title'] }}</h3>
                    <p class="text-xs opacity-90">{{ $item['text'] }}</p>
                </div>
            </div>
        @endforeach
    </div>
    @endif

    <!-- KPIs por Sede -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        @foreach($branchStats as $stat)
            <div class="card bg-white shadow-sm border {{ $selectedBranch?->id === $stat['id'] ? 'border-primary ring-2 ring-primary/20' : 'border-slate-200' }}">
                <div class="card-body p-5">
                    <div class="flex justify-between items-start">
                        <div>
                            <span class="badge badge-neutral badge-sm mb-1">{{ $stat['code'] }}</span>
                            <h2 class="card-title text-lg">{{ $stat['name'] }}</h2>
                        </div>
                        <div class="badge {{ $stat['occupancy'] > 70 ? 'badge-warning' : 'badge-success' }} badge-lg font-bold">
                            Ocupación: {{ $stat['occupancy'] }}%
                        </div>
                    </div>

                    <div class="my-3">
                        <div class="text-xs text-slate-500 uppercase font-semibold">Ingresos Recaudados ({{ strtoupper($period) }})</div>
                        <div class="text-3xl font-extrabold text-slate-900">S/ {{ number_format($stat['revenue_pen'], 2) }}</div>
                        <div class="text-xs text-slate-500 mt-1">{{ $stat['reservations'] }} reservas registradas</div>
                    </div>

                    <div class="grid grid-cols-4 gap-1 text-center text-xs pt-2 border-t border-slate-100">
                        <div class="p-1.5 rounded bg-emerald-50 text-emerald-700">
                            <div class="font-bold">{{ $stat['available'] }}</div>
                            <div>Libres</div>
                        </div>
                        <div class="p-1.5 rounded bg-blue-50 text-blue-700">
                            <div class="font-bold">{{ $stat['occupied'] }}</div>
                            <div>Ocup.</div>
                        </div>
                        <div class="p-1.5 rounded bg-amber-50 text-amber-700">
                            <div class="font-bold">{{ $stat['dirty'] }}</div>
                            <div>Sucias</div>
                        </div>
                        <div class="p-1.5 rounded bg-rose-50 text-rose-700">
                            <div class="font-bold">{{ $stat['maintenance'] }}</div>
                            <div>Mant/Bloq</div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <!-- Gráficos ApexCharts -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Gráfico 1: Comparativa de Ingresos por Sede -->
        <div class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body">
                <div class="flex justify-between items-center mb-2">
                    <h3 class="font-bold text-slate-800 flex items-center gap-2">
                        <i data-lucide="bar-chart-2" class="w-5 h-5 text-amber-500"></i>
                        Comparativa de Ingresos por Sede (S/ PEN)
                    </h3>
                    <span class="badge badge-ghost badge-sm">Todas las sedes</span>
                </div>
                <div id="revenueChart" class="min-h-[290px]"></div>
            </div>
        </div>

        <!-- Gráfico 2: Tipos de Habitación Más Cotizados (Cambio instantáneo sin recargar) -->
        <div class="card bg-white shadow-sm border border-slate-200">
            <div class="card-body space-y-3">
                <div class="flex flex-wrap justify-between items-center gap-2">
                    <div>
                        <h3 class="font-bold text-slate-800 flex items-center gap-2">
                            <i data-lucide="bed-double" class="w-5 h-5 text-blue-500"></i>
                            Tipos de Habitación Más Cotizados
                        </h3>
                        <p class="text-xs text-slate-500">
                            Mostrando: <strong id="donutScopeLabel" class="text-primary">Todas las Sedes (Consolidado Global)</strong>
                        </p>
                    </div>

                    <!-- Botones JS sin recarga de página -->
                    <div class="flex flex-wrap gap-1" id="donutScopeButtons">
                        <button type="button" data-scope="global" class="btn btn-xs btn-neutral">Global</button>
                        @foreach($branches as $b)
                            <button type="button" data-scope="branch_{{ $b->id }}" class="btn btn-xs btn-ghost">{{ $b->code }}</button>
                        @endforeach
                    </div>
                </div>

                <div id="roomTypesEmpty" class="hidden h-[250px] flex-col items-center justify-center text-center bg-slate-50 rounded-xl border border-dashed border-slate-200 p-6">
                    <i data-lucide="pie-chart" class="w-10 h-10 text-slate-300 mb-2"></i>
                    <div class="font-bold text-slate-600 text-sm">Sin reservas registradas (0%)</div>
                    <p class="text-xs text-slate-400 mt-1">No hay habitaciones reservadas en esta sede para este periodo.</p>
                </div>

                <div id="roomTypesChart" class="min-h-[260px]"></div>
            </div>
        </div>
    </div>

    <!-- Desglose por Moneda Original (Sin mezclar divisas) -->
    <div class="card bg-white shadow-sm border border-slate-200">
        <div class="card-body">
            <div class="flex flex-wrap justify-between items-center gap-2 mb-2">
                <h3 class="font-bold text-slate-800">Flujo de Caja por Divisa (Sin Mezclar Monedas)</h3>
                <span class="badge badge-outline badge-sm">{{ $selectedBranch ? $selectedBranch->name : 'Todas las Sedes' }}</span>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                @foreach(['PEN' => 'Soles Peruanos (S/)', 'USD' => 'Dólares Americanos ($)', 'EUR' => 'Euros (€)'] as $curr => $label)
                    @php $row = $currencyBreakdown->firstWhere('currency', $curr); @endphp
                    <div class="p-4 rounded-xl border border-slate-200 bg-slate-50">
                        <div class="text-xs text-slate-500 font-semibold">{{ $label }}</div>
                        <div class="text-2xl font-bold text-slate-900 mt-1">
                            {{ $curr }} {{ number_format($row->total_original ?? 0, 2) }}
                        </div>
                        <div class="text-xs text-emerald-700 mt-1">
                            Equivalente contable: S/ {{ number_format($row->total_pen ?? 0, 2) }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const branchShortNames = @json($branchStats->pluck('short_name'));
    const branchRevenues = @json($branchStats->pluck('revenue_pen'));
    const maxRevenue = Math.max(...branchRevenues, 0);

    new ApexCharts(document.querySelector('#revenueChart'), {
        chart: { type: 'bar', height: 290, toolbar: { show: false } },
        series: [{ name: 'Ingresos (S/ PEN)', data: branchRevenues }],
        xaxis: {
            categories: branchShortNames,
            tickPlacement: 'on',
            labels: {
                rotate: 0,
                trim: false,
                hideOverlappingLabels: false,
                style: { fontSize: '12px', fontWeight: 700, colors: '#1e293b' }
            }
        },
        yaxis: {
            min: 0,
            max: maxRevenue > 0 ? undefined : 100,
            tickAmount: 4,
            title: { text: 'Ingresos en Soles (S/)', style: { fontSize: '11px' } },
            labels: {
                formatter: (val) => 'S/ ' + Number(val).toFixed(2)
            }
        },
        tooltip: {
            y: {
                formatter: (val) => 'S/ ' + Number(val).toFixed(2) + ' PEN'
            }
        },
        dataLabels: {
            enabled: true,
            formatter: (val) => 'S/ ' + Number(val).toFixed(2),
            style: { colors: ['#1e293b'], fontSize: '11px' }
        },
        colors: ['#f59e0b'],
        plotOptions: { bar: { borderRadius: 6, columnWidth: '42%' } }
    }).render();

    // Gráfico circular dinámico sin recargar la página
    const scopesData = @json($roomTypesByScope);
    const chartEl = document.querySelector('#roomTypesChart');
    const emptyEl = document.querySelector('#roomTypesEmpty');
    const labelEl = document.querySelector('#donutScopeLabel');

    let donutChart = new ApexCharts(chartEl, {
        chart: { type: 'donut', height: 260, animations: { enabled: true, speed: 350 } },
        series: scopesData.global.counts,
        labels: scopesData.global.labels,
        colors: ['#0f172a', '#d97706', '#2563eb', '#059669', '#7c3aed', '#db2777'],
        legend: { position: 'right' },
        tooltip: {
            y: {
                formatter: (val) => val + (val === 1 ? ' reserva' : ' reservas')
            }
        }
    });
    donutChart.render();

    const updateDonutScope = (scopeKey) => {
        const current = scopesData[scopeKey] || scopesData.global;
        labelEl.textContent = current.label;
        const total = current.counts.reduce((a, b) => a + b, 0);

        if (total === 0) {
            chartEl.classList.add('hidden');
            emptyEl.classList.remove('hidden');
            emptyEl.classList.add('flex');
        } else {
            emptyEl.classList.add('hidden');
            emptyEl.classList.remove('flex');
            chartEl.classList.remove('hidden');
            donutChart.updateOptions({ labels: current.labels });
            donutChart.updateSeries(current.counts);
        }
    };

    updateDonutScope('global');

    document.querySelectorAll('#donutScopeButtons button').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('#donutScopeButtons button').forEach(b => {
                b.classList.remove('btn-neutral', 'btn-primary');
                b.classList.add('btn-ghost');
            });
            btn.classList.remove('btn-ghost');
            btn.classList.add(btn.dataset.scope === 'global' ? 'btn-neutral' : 'btn-primary');
            updateDonutScope(btn.dataset.scope);
        });
    });
});
</script>
@endpush