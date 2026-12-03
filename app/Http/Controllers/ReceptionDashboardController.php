<?php

namespace App\Http\Controllers;

use App\Domain\Hotel\Models\Branch;
use App\Domain\Incidents\Models\HousekeepingReport;
use App\Domain\Incidents\Models\RoomDamage;
use App\Domain\Incidents\Services\IncidentAndPoliceService;
use App\Domain\Reservations\Models\Reservation;
use App\Events\HotelOperationsUpdated;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\Auth;
use App\Models\User;

class ReceptionDashboardController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = Auth::user();

        $branches = $user->hasRole('admin')
            ? Branch::with(['rooms.roomType'])->get()
            : Branch::where('id', $user->branch_id)->with(['rooms.roomType'])->get();

        $branchIds = $branches->pluck('id');

        // Reservas activas (checked_in) + últimas finalizadas (checked_out) para consultar historial en habitaciones sucias o bloqueadas
        $recentReservations = Reservation::with(['primaryGuest', 'guests', 'room', 'roomType', 'extraServices', 'damages'])
            ->whereIn('branch_id', $branchIds)
            ->whereIn('status', ['pending_confirmation', 'confirmed', 'checked_in', 'checked_out'])
            ->orderByDesc('check_in_at')
            ->get();

        $openReports = HousekeepingReport::with(['room', 'branch'])
            ->whereIn('branch_id', $branchIds)
            ->whereIn('status', ['open', 'in_progress'])
            ->latest()
            ->get();

        $roomDamages = RoomDamage::with(['reservation.primaryGuest'])
            ->whereHas('reservation', fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->latest()
            ->get();

        return view('reception.dashboard', compact('branches', 'recentReservations', 'openReports', 'roomDamages'));
    }

    public function changeRoom(Request $request, Reservation $reservation, IncidentAndPoliceService $service): RedirectResponse
    {
        $this->authorizeBranchAccess($reservation->branch_id);

        $validated = $request->validate([
            'new_room_id' => ['required', 'exists:rooms,id'],
            'reason'      => ['required', 'string', 'min:5', 'max:500'],
        ]);

        try {
            $service->changeRoomWithLog($reservation, (int) $validated['new_room_id'], $validated['reason'], Auth::id());
            event(new HotelOperationsUpdated('rooms', "Cambio de habitación registrado en {$reservation->code}.", $reservation->branch_id));
            return back()->with('success', 'Cambio de habitación registrado en bitácora. La habitación anterior pasó a Bloqueada.');
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}