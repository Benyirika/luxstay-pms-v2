<?php

namespace App\Http\Controllers;

use App\Domain\Hotel\Models\Branch;
use App\Domain\Hotel\Models\ExtraService;
use App\Domain\Hotel\Models\Room;
use App\Domain\Hotel\Models\RoomType;
use App\Domain\Incidents\Models\ComplaintBook;
use App\Domain\Incidents\Models\HousekeepingReport;
use App\Domain\Reservations\Models\Guest;
use App\Domain\Reservations\Models\Reservation;
use App\Domain\Reservations\Services\ReservationService;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HousekeepingAndPublicController extends Controller
{
    // --- MÓDULO HOUSEKEEPING (PWA MÓVIL) ---
    public function housekeepingIndex(): View
    {
        /** @var User $user */
        $user = Auth::user();

        $roomsQuery = Room::with(['branch', 'roomType'])->orderBy('branch_id')->orderBy('room_number');
        $reportsQuery = HousekeepingReport::with(['branch', 'room'])->latest();

        if (!$user->hasRole('admin')) {
            $roomsQuery->where('branch_id', $user->branch_id);
            $reportsQuery->where('branch_id', $user->branch_id);
        }

        $rooms = $roomsQuery->get();
        $reports = $reportsQuery->limit(25)->get();

        return view('housekeeping.index', compact('rooms', 'reports'));
    }

    public function markRoomClean(Room $room): RedirectResponse
    {
        $room->update(['status' => 'available']);

        HousekeepingReport::create([
            'branch_id'   => $room->branch_id,
            'room_id'     => $room->id,
            'type'        => 'cleaning_done',
            'description' => "Habitación #{$room->room_number} higienizada y lista para huéspedes.",
            'status'      => 'resolved',
            'reported_by' => Auth::id(),
            'resolved_by' => Auth::id(),
        ]);

        return back()->with('success', "Habitación #{$room->room_number} marcada como LIBRE y limpia.");
    }

    public function storeHousekeepingReport(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'room_id'     => ['required', 'exists:rooms,id'],
            'type'        => ['required', Rule::in(['maintenance_issue', 'supply_request', 'lost_and_found'])],
            'description' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $room = Room::findOrFail($validated['room_id']);

        HousekeepingReport::create([
            'branch_id'   => $room->branch_id,
            'room_id'     => $room->id,
            'type'        => $validated['type'],
            'description' => $validated['description'],
            'status'      => 'open',
            'reported_by' => Auth::id(),
        ]);

        if ($validated['type'] === 'maintenance_issue' && $room->status !== 'occupied') {
            $room->update(['status' => 'maintenance']);
        }

        return back()->with('success', 'Reporte enviado a Recepción en tiempo real.');
    }

    // --- PORTAL PÚBLICO WEB TIPO BOOKING (/reservar) ---
    public function publicBooking(): View
    {
        $branches = Branch::where('is_active', true)->get();
        $roomTypes = RoomType::all();
        $extraServices = ExtraService::where('is_active', true)->get();

        return view('public.booking', compact('branches', 'roomTypes', 'extraServices'));
    }

    public function storePublicPreReservation(Request $request, ReservationService $service): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id'       => ['required', 'exists:branches,id'],
            'room_type_id'    => ['required', 'exists:room_types,id'],
            'check_in_at'     => ['required', 'date', 'after_or_equal:today'],
            'check_out_at'    => ['required', 'date', 'after:check_in_at'],
            'adults_count'    => ['required', 'integer', 'min:1', 'max:4'],
            'children_count'  => ['required', 'integer', 'min:0', 'max:1'],
            'document_type'   => ['required', Rule::in(['DNI', 'PASAPORTE', 'CE'])],
            'document_number' => ['required', 'string', 'max:30'],
            'full_name'       => ['required', 'string', 'max:150'],
            'nationality'     => ['required', 'string', 'max:80'],
            'phone'           => ['required', 'string', 'max:30'],
            'email'           => ['required', 'email', 'max:120'],
            'extras'          => ['nullable', 'array'],
        ]);

        $roomType = RoomType::findOrFail($validated['room_type_id']);
        $checkIn = Carbon::parse($validated['check_in_at'])->setTime(14, 0);
        $checkOut = Carbon::parse($validated['check_out_at'])->setTime(12, 0);

        try {
            $service->validateCapacityAndGuests(
                $roomType,
                (int) $validated['adults_count'],
                (int) $validated['children_count'],
                [['document_type' => $validated['document_type'], 'document_number' => $validated['document_number']]],
                $checkIn,
                $checkOut
            );

            $reservation = DB::transaction(function () use ($validated, $roomType, $checkIn, $checkOut, $service) {
                $guest = Guest::firstOrCreate(
                    ['document_type' => $validated['document_type'], 'document_number' => $validated['document_number']],
                    [
                        'full_name'   => $validated['full_name'],
                        'nationality' => $validated['nationality'],
                        'phone'       => $validated['phone'],
                        'email'       => $validated['email'],
                    ]
                );

                $nights = max(1, (int) $checkIn->startOfDay()->diffInDays($checkOut->startOfDay()));
                $subtotal = round((float) $roomType->base_price_pen * $nights, 2);

                $reservation = Reservation::create([
                    'code'              => $service->generateUniqueCode(),
                    'branch_id'         => $validated['branch_id'],
                    'room_type_id'      => $roomType->id,
                    'primary_guest_id'  => $guest->id,
                    'source'            => 'web',
                    'check_in_at'       => $checkIn,
                    'check_out_at'      => $checkOut,
                    'adults_count'      => $validated['adults_count'],
                    'children_count'    => $validated['children_count'],
                    'status'            => 'pending_confirmation',
                    'room_subtotal_pen' => $subtotal,
                    'grand_total_pen'   => $subtotal,
                ]);

                $reservation->guests()->attach($guest->id, [
                    'role'       => 'primary',
                    'entered_at' => $checkIn,
                    'exited_at'  => $checkOut,
                ]);

                foreach ($validated['extras'] ?? [] as $serviceId => $qty) {
                    if ((int) $qty > 0) {
                        $service->addExtraService($reservation, (int) $serviceId, (int) $qty, 'booking');
                    }
                }

                return $reservation;
            });

            return back()->with('success', "¡Pre-reserva {$reservation->code} enviada! Recepción validará sus datos y confirmará su habitación.");
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()])->withInput();
        }
    }

    // --- LIBRO DE RECLAMACIONES VIRTUAL ---
    public function complaintsIndex(Request $request): View
    {
        $branches = Branch::where('is_active', true)->get();

        // Contadores globales y por sede
        $totalComplaints = ComplaintBook::count();
        $pendingComplaints = ComplaintBook::where('status', 'pending')->count();
        $byBranchCounts = Branch::withCount('complaints')->get();

        $query = ComplaintBook::with('branch')->latest();
        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->get('branch_id'));
        }
        if ($request->filled('record_type')) {
            $query->where('record_type', $request->get('record_type'));
        }

        $complaints = $query->paginate(15);

        return view('complaints.index', compact('branches', 'complaints', 'totalComplaints', 'pendingComplaints', 'byBranchCounts'));
    }

    public function storeComplaint(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id'         => ['required', 'exists:branches,id'],
            'consumer_name'     => ['required', 'string', 'max:150'],
            'consumer_document' => ['required', 'string', 'max:30'],
            'consumer_email'    => ['required', 'email', 'max:120'],
            'consumer_phone'    => ['nullable', 'string', 'max:30'],
            'record_type'       => ['required', Rule::in(['reclamo', 'queja', 'consulta'])],
            'detail'            => ['required', 'string', 'min:10'],
            'consumer_request'  => ['required', 'string', 'min:5'],
        ]);

        $branch = Branch::findOrFail($validated['branch_id']);
        $code = 'REC-' . $branch->code . '-' . now()->format('Y') . '-' . strtoupper(Str::random(5));

        ComplaintBook::create([
            'tracking_code'     => $code,
            'branch_id'         => $branch->id,
            'consumer_name'     => $validated['consumer_name'],
            'consumer_document' => $validated['consumer_document'],
            'consumer_email'    => $validated['consumer_email'],
            'consumer_phone'    => $validated['consumer_phone'] ?? null,
            'record_type'       => $validated['record_type'],
            'detail'            => $validated['detail'],
            'consumer_request'  => $validated['consumer_request'],
            'status'            => 'pending',
        ]);

        return back()->with('success', "Registro enviado con código {$code}. Nuestro equipo responderá a su correo electrónico.");
    }

    public function replyComplaint(Request $request, ComplaintBook $complaint): RedirectResponse
    {
        $validated = $request->validate(['hotel_response' => ['required', 'string', 'min:5']]);

        $complaint->update([
            'hotel_response' => $validated['hotel_response'],
            'status'         => 'answered',
            'answered_at'    => now(),
        ]);

        return back()->with('success', "Respuesta oficial registrada para {$complaint->tracking_code}.");
    }
}