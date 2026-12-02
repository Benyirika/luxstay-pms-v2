<?php

namespace App\Http\Controllers;

use App\Domain\Finance\Models\ExchangeRate;
use App\Domain\Finance\Models\ReservationPayment;
use App\Domain\Finance\Services\SunatExchangeRateService;
use App\Domain\Hotel\Models\Branch;
use App\Domain\Hotel\Models\RoomType;
use App\Domain\Reservations\Models\Reservation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use App\Domain\Hotel\Models\ExtraService;

class AdminDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $period = $request->get('period', 'month');
        $selectedBranchId = $request->get('branch_id');

        $startDate = match ($period) {
            'day'   => now()->startOfDay(),
            'week'  => now()->startOfWeek(),
            'year'  => now()->startOfYear(),
            default => now()->startOfMonth(),
        };

        $branches = Branch::with('rooms')->where('is_active', true)->get();
        $selectedBranch = $selectedBranchId ? $branches->firstWhere('id', (int) $selectedBranchId) : null;

        // 1. Métricas por Sede (Normalizado en PEN)
        $branchStats = $branches->map(function (Branch $branch) use ($startDate) {
            $totalRooms = $branch->rooms->count();
            $occupied = $branch->rooms->where('status', 'occupied')->count();
            $dirty = $branch->rooms->where('status', 'dirty')->count();
            $maintenance = $branch->rooms->whereIn('status', ['maintenance', 'blocked'])->count();
            $available = $branch->rooms->where('status', 'available')->count();

            $revenuePen = ReservationPayment::whereHas('reservation', fn ($q) => $q->where('branch_id', $branch->id))
                ->where('created_at', '>=', $startDate)
                ->sum('amount_pen');

            $reservationsCount = Reservation::where('branch_id', $branch->id)
                ->where('created_at', '>=', $startDate)
                ->count();

            $occupancyRate = $totalRooms > 0 ? round(($occupied / $totalRooms) * 100, 1) : 0;

            $shortName = match ($branch->code) {
                'CUS'   => 'Cusco Centro',
                'PIS'   => 'Písac Valle',
                'OLL'   => 'Ollantaytambo',
                default => $branch->name,
            };

            return [
                'id'           => $branch->id,
                'name'         => $branch->name,
                'short_name'   => $shortName,
                'code'         => $branch->code,
                'total_rooms'  => $totalRooms,
                'available'    => $available,
                'occupied'     => $occupied,
                'dirty'        => $dirty,
                'maintenance'  => $maintenance,
                'occupancy'    => $occupancyRate,
                'revenue_pen'  => (float) $revenuePen,
                'reservations' => $reservationsCount,
            ];
        });

        // 2. Tipos de habitación por sede y global (para cambio instantáneo en JS sin recargar)
        $allRoomTypes = RoomType::all();
        $roomTypesByScope = [
            'global' => [
                'label'  => 'Todas las Sedes (Consolidado Global)',
                'labels' => $allRoomTypes->pluck('name')->values(),
                'counts' => $allRoomTypes->map(fn ($rt) => Reservation::where('room_type_id', $rt->id)
                    ->where('created_at', '>=', $startDate)
                    ->count())->values(),
            ],
        ];

        foreach ($branches as $b) {
            $roomTypesByScope['branch_' . $b->id] = [
                'label'  => $b->name,
                'labels' => $allRoomTypes->pluck('name')->values(),
                'counts' => $allRoomTypes->map(fn ($rt) => Reservation::where('room_type_id', $rt->id)
                    ->where('branch_id', $b->id)
                    ->where('created_at', '>=', $startDate)
                    ->count())->values(),
            ];
        }

        // 3. Flujo por moneda original sin mezclar divisas
        $currencyBreakdown = ReservationPayment::where('created_at', '>=', $startDate)
            ->when($selectedBranchId, fn ($q) => $q->whereHas('reservation', fn ($r) => $r->where('branch_id', $selectedBranchId)))
            ->select('currency', DB::raw('SUM(amount_original) as total_original'), DB::raw('SUM(amount_pen) as total_pen'))
            ->groupBy('currency')
            ->get();

        // 4. Recomendaciones automáticas para el Administrador
        $insights = [];
        foreach ($branchStats as $stat) {
            if ($stat['occupancy'] >= 80) {
                $insights[] = ['type' => 'warning', 'title' => "Alta demanda en {$stat['name']} ({$stat['occupancy']}%)", 'text' => 'Sugerencia: Aumentar tarifa dinámica +12% o habilitar upselling de Suites.'];
            } elseif ($stat['occupancy'] <= 25) {
                $insights[] = ['type' => 'info', 'title' => "Baja rotación en {$stat['name']} ({$stat['occupancy']}% ocupación)", 'text' => 'Oportunidad para lanzar promociones corporativas o paquetes turísticos en el portal web.'];
            }
        }

        return view('admin.dashboard', compact(
            'period',
            'branches',
            'selectedBranch',
            'branchStats',
            'roomTypesByScope',
            'currencyBreakdown',
            'insights'
        ));
    }

    public function users(): View
    {
        $users = User::with(['branch', 'roles'])->orderBy('id')->get();
        $branches = Branch::where('is_active', true)->get();

        return view('admin.users', compact('users', 'branches'));
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:120'],
            'email'           => ['required', 'email', 'max:150', 'unique:users,email'],
            'document_number' => ['nullable', 'string', 'max:20'],
            'password'        => ['required', 'string', 'min:6'],
            'role'            => ['required', Rule::in(['admin', 'recepcion', 'housekeeping'])],
            'branch_id'       => ['nullable', 'exists:branches,id'],
        ]);

        if ($validated['role'] !== 'admin' && empty($validated['branch_id'])) {
            return back()->withErrors(['branch_id' => 'Recepción y Housekeeping deben asignarse a una sede específica.']);
        }

        $user = User::create([
            'name'            => $validated['name'],
            'email'           => $validated['email'],
            'document_number' => $validated['document_number'] ?? null,
            'password'        => Hash::make($validated['password']),
            'branch_id'       => $validated['role'] === 'admin' ? null : $validated['branch_id'],
            'is_active'       => true,
        ]);

        $user->assignRole($validated['role']);

        return back()->with('success', "Usuario {$user->name} creado correctamente.");
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name'      => ['required', 'string', 'max:120'],
            'role'      => ['required', Rule::in(['admin', 'recepcion', 'housekeeping', 'cliente'])],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'is_active' => ['required', 'boolean'],
            'password'  => ['nullable', 'string', 'min:6'],
        ]);

        $user->update([
            'name'      => $validated['name'],
            'branch_id' => in_array($validated['role'], ['admin', 'cliente']) ? null : $validated['branch_id'],
            'is_active' => (bool) $validated['is_active'],
            'password'  => !empty($validated['password']) ? Hash::make($validated['password']) : $user->password,
        ]);

        $user->syncRoles([$validated['role']]);

        return back()->with('success', "Permisos y sede actualizados para {$user->name}.");
    }

    public function toggleUserStatus(User $user): RedirectResponse
    {
        if ($user->id === Auth::id()) {
            return back()->withErrors(['error' => 'No puedes suspender tu propia cuenta de Administrador Principal.']);
        }

        $user->update(['is_active' => !$user->is_active]);
        $estado = $user->is_active ? 'ACTIVADO' : 'SUSPENDIDO';

        return back()->with('success', "Usuario {$user->name} {$estado} correctamente.");
    }

    public function rates(SunatExchangeRateService $sunatService): View
    {
        $rates = ExchangeRate::with('updater')->latest('id')->limit(30)->get();
        $liveProposal = $sunatService->fetchLiveProposal();

        return view('admin.rates', compact('rates', 'liveProposal'));
    }

    public function storeRate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'currency'       => ['required', Rule::in(['USD', 'EUR'])],
            'buy_rate'       => ['required', 'numeric', 'min:0.1', 'max:20'],
            'sell_rate'      => ['required', 'numeric', 'gte:buy_rate', 'max:20'],
            'source'         => ['required', Rule::in(['sunat_api', 'manual'])],
            'sunat_buy_ref'  => ['nullable', 'numeric'],
            'sunat_sell_ref' => ['nullable', 'numeric'],
            'decision'       => ['required', Rule::in(['approved', 'rejected'])],
            'justification'  => ['required', 'string', 'min:10', 'max:500'],
            'effective_date' => ['required', 'date'],
        ]);

        ExchangeRate::create([
            'currency'       => $validated['currency'],
            'buy_rate'       => $validated['buy_rate'],
            'sell_rate'      => $validated['sell_rate'],
            'source'         => $validated['source'],
            'sunat_buy_ref'  => $validated['sunat_buy_ref'] ?? null,
            'sunat_sell_ref' => $validated['sunat_sell_ref'] ?? null,
            'justification'  => trim($validated['justification']),
            'status'         => $validated['decision'],
            'effective_date' => $validated['effective_date'],
            'updated_by'     => Auth::id(),
        ]);

        $msg = $validated['decision'] === 'approved'
            ? "Tipo de cambio {$validated['currency']} APROBADO y aplicado en tiempo real (Compra: S/ {$validated['buy_rate']} | Venta: S/ {$validated['sell_rate']})."
            : "Propuesta de cambio {$validated['currency']} RECHAZADA y registrada en bitácora de auditoría.";

        return back()->with('success', $msg);
    }

    public function liveRatesJson(Request $request, SunatExchangeRateService $sunatService): JsonResponse
    {
        return response()->json($sunatService->fetchLiveProposal($request->boolean('force')));
    }
    public function extraServices(): View
    {
        $services = ExtraService::orderBy('category')->orderBy('name')->get();

        return view('admin.extra-services', compact('services'));
    }

  public function storeExtraService(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'         => ['required', 'string', 'max:120'],
            'category'     => ['required', 'string', 'max:60'],
            'price_pen'    => ['required', 'numeric', 'min:0', 'max:9999'],
            'limit_type'   => ['required', 'in:fixed,per_night,per_guest_night'],
            'max_quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'is_active'    => ['nullable', 'boolean'],
        ]);

        ExtraService::create([
            'name'         => trim($validated['name']),
            'category'     => trim($validated['category']),
            'price_pen'    => $validated['price_pen'],
            'limit_type'   => $validated['limit_type'],
            'max_quantity' => (int) $validated['max_quantity'],
            'is_active'    => $request->boolean('is_active', true),
        ]);

        return back()->with('success', "Servicio extra '{$validated['name']}' creado correctamente.");
    }

   public function updateExtraService(Request $request, ExtraService $extraService): RedirectResponse
    {
        $validated = $request->validate([
            'name'         => ['required', 'string', 'max:120'],
            'category'     => ['required', 'string', 'max:60'],
            'price_pen'    => ['required', 'numeric', 'min:0', 'max:9999'],
            'limit_type'   => ['required', 'in:fixed,per_night,per_guest_night'],
            'max_quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'is_active'    => ['required', 'boolean'],
        ]);

        $extraService->update([
            'name'         => trim($validated['name']),
            'category'     => trim($validated['category']),
            'price_pen'    => $validated['price_pen'],
            'limit_type'   => $validated['limit_type'],
            'max_quantity' => (int) $validated['max_quantity'],
            'is_active'    => (bool) $validated['is_active'],
        ]);

        return back()->with('success', "Servicio '{$extraService->name}' actualizado.");
    }

    public function destroyExtraService(ExtraService $extraService): RedirectResponse
    {
        $inUse = DB::table('reservation_extra_services')->where('extra_service_id', $extraService->id)->exists();

        if ($inUse) {
            $extraService->update(['is_active' => false]);
            return back()->with('success', "El servicio tiene historial en reservas previas; se marcó como INACTIVO para ocultarlo del catálogo.");
        }

        $name = $extraService->name;
        $extraService->delete();

        return back()->with('success', "Servicio '{$name}' eliminado permanentemente.");
    }
}