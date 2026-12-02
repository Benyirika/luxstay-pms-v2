<?php

namespace App\Http\Controllers;

use App\Domain\Hotel\Models\Branch;
use App\Domain\Incidents\Models\HousekeepingReport;
use App\Domain\Incidents\Services\IncidentAndPoliceService;
use App\Domain\Reservations\Models\Reservation;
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

        // Admin puede ver todas o filtrar por sede; Recepción ve estrictamente su sede asignada
        $branches = $user->hasRole('admin')
            ? Branch::with(['rooms.roomType'])->get()
            : Branch::where('id', $user->branch_id)->with(['rooms.roomType'])->get();

        $branchIds = $branches->pluck('id');

        $activeReservations = Reservation::with(['primaryGuest', 'room', 'roomType'])
            ->whereIn('branch_id', $branchIds)
            ->whereIn('status', ['pending_confirmation', 'confirmed', 'checked_in'])
            ->orderBy('check_in_at')
            ->get();

        $openReports = HousekeepingReport::with(['room', 'branch'])
            ->whereIn('branch_id', $branchIds)
            ->whereIn('status', ['open', 'in_progress'])
            ->latest()
            ->get();

        return view('reception.dashboard', compact('branches', 'activeReservations', 'openReports'));
    }

    public function changeRoom(Request $request, Reservation $reservation, IncidentAndPoliceService $service): RedirectResponse
    {
        $validated = $request->validate([
            'new_room_id' => ['required', 'exists:rooms,id'],
            'reason'      => ['required', 'string', 'min:5', 'max:500'],
        ]);

        try {
            $service->changeRoomWithLog($reservation, (int) $validated['new_room_id'], $validated['reason'], Auth::id());
            return back()->with('success', 'Cambio de habitación registrado en bitácora. La habitación anterior pasó a Mantenimiento.');
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}