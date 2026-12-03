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
use App\Events\HotelOperationsUpdated;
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
    private function calculateIndecopiDeadline(Carbon $createdAt): Carbon
    {
        $cursor = $createdAt->copy();
        $businessDaysAdded = 0;

        while ($businessDaysAdded < 15) {
            $cursor->addDay();
            if (!$cursor->isWeekend()) {
                $businessDaysAdded++;
            }
        }

        return $cursor;
    }

    // --- MÓDULO HOUSEKEEPING (PWA MÓVIL Y LOST & FOUND) ---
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
        $reports = $reportsQuery->limit(40)->get();

        $reports->each(function ($rep) {
            $lastRes = Reservation::with(['primaryGuest', 'guests'])
                ->where('room_id', $rep->room_id)
                ->whereIn('status', ['checked_in', 'checked_out'])
                ->orderByDesc('check_in_at')
                ->first();

            $rep->associated_reservation = $lastRes;
        });

        return view('housekeeping.index', compact('rooms', 'reports'));
    }

    public function markRoomClean(Room $room): RedirectResponse
    {
        $this->authorizeBranchAccess($room->branch_id);

        $room->update(['status' => 'available']);

        HousekeepingReport::where('room_id', $room->id)
            ->whereIn('status', ['open', 'in_progress'])
            ->whereIn('type', ['maintenance_issue', 'supply_request'])
            ->update([
                'status'      => 'resolved',
                'resolved_by' => Auth::id(),
            ]);

        HousekeepingReport::create([
            'branch_id'   => $room->branch_id,
            'room_id'     => $room->id,
            'type'        => 'cleaning_done',
            'description' => "Habitación #{$room->room_number} higienizada/reparada y habilitada como Libre.",
            'status'      => 'resolved',
            'reported_by' => Auth::id(),
            'resolved_by' => Auth::id(),
        ]);

        event(new HotelOperationsUpdated('rooms', "Habitación #{$room->room_number} marcada como LIBRE por Housekeeping.", $room->branch_id));

        return back()->with('success', "Habitación #{$room->room_number} marcada como LIBRE y lista para huéspedes.");
    }

    public function storeHousekeepingReport(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'room_id'        => ['required', 'exists:rooms,id'],
            'type'           => ['required', Rule::in(['maintenance_issue', 'supply_request', 'lost_and_found'])],
            'responsibility' => ['nullable', Rule::in(['hotel', 'client'])],
            'description'    => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $room = Room::findOrFail($validated['room_id']);
        $this->authorizeBranchAccess($room->branch_id);

        $hasPriorStay = Reservation::where('room_id', $room->id)
            ->whereIn('status', ['checked_in', 'checked_out'])
            ->exists();

        if (!$hasPriorStay) {
            return back()->withErrors(['error' => "La habitación #{$room->room_number} nunca ha tenido una estadía previa; no puede tener objetos olvidados ni bloqueos por uso."]);
        }

        $prefix = '';
        if ($validated['type'] === 'maintenance_issue') {
            $prefix = ($validated['responsibility'] ?? 'hotel') === 'client'
                ? '[CLIENTE - Mal uso/Daño] '
                : '[HOTEL - Desperfecto técnico] ';
        }

        HousekeepingReport::create([
            'branch_id'   => $room->branch_id,
            'room_id'     => $room->id,
            'type'        => $validated['type'],
            'description' => $prefix . $validated['description'],
            'status'      => 'open',
            'reported_by' => Auth::id(),
        ]);

        if ($validated['type'] === 'maintenance_issue' && $room->status !== 'occupied') {
            $room->update(['status' => 'blocked']);
        }

        $msg = $validated['type'] === 'maintenance_issue'
            ? "Avería registrada. Habitación #{$room->room_number} marcada en ROJO (Bloqueada) hasta reparar la falla."
            : 'Reporte enviado a Recepción en tiempo real.';

        event(new HotelOperationsUpdated('housekeeping', "Nuevo reporte en Habitación #{$room->room_number}.", $room->branch_id));

        return back()->with('success', $msg);
    }

    public function resolveHousekeepingReport(HousekeepingReport $report): RedirectResponse
    {
        $this->authorizeBranchAccess($report->branch_id);

        $newStatus = $report->type === 'lost_and_found' ? 'returned_to_guest' : 'resolved';

        $report->update([
            'status'      => $newStatus,
            'resolved_by' => Auth::id(),
        ]);

        if ($report->type === 'maintenance_issue' && $report->room && $report->room->status === 'blocked') {
            $report->room->update(['status' => 'available']);
        }

        event(new HotelOperationsUpdated('housekeeping', "Incidencia resuelta en Habitación #{$report->room?->room_number}.", $report->branch_id));

        return back()->with('success', $report->type === 'lost_and_found'
            ? 'Objeto marcado como devuelto/entregado al huésped.'
            : 'Incidencia resuelta y habitación habilitada.');
    }

    // --- PORTAL PÚBLICO WEB TIPO BOOKING (/reservar) ---
    public function publicBooking(): View
    {
        $branches = Branch::where('is_active', true)->get();
        $roomTypes = RoomType::all();
        $extraServices = ExtraService::where('is_active', true)->get();

        $myReservations = collect();
        if (Auth::check()) {
            /** @var User $user */
            $user = Auth::user();
            $myReservations = Reservation::with(['branch', 'roomType', 'room', 'extraServices', 'primaryGuest'])
                ->whereHas('primaryGuest', function ($q) use ($user) {
                    $q->where('email', $user->email);
                    if (!empty($user->document_number)) {
                        $q->orWhere('document_number', $user->document_number);
                    }
                })
                ->latest()
                ->get();
        }

        return view('public.booking', compact('branches', 'roomTypes', 'extraServices', 'myReservations'));
    }

    public function storePublicPreReservation(Request $request, ReservationService $service): RedirectResponse
    {
        if (!Auth::check()) {
            return back()->withErrors(['error' => 'Debes iniciar sesión o registrarte para enviar una pre-reserva.']);
        }

        /** @var User $user */
        $user = Auth::user();
        $docType = strtoupper($request->input('document_type', 'DNI'));

        $docRules = match ($docType) {
            'DNI'   => ['required', 'regex:/^[0-9]{8}$/'],
            default => ['required', 'regex:/^[A-Za-z0-9]{6,12}$/'],
        };

        $validated = $request->validate([
            'branch_id'       => ['required', 'exists:branches,id'],
            'room_type_id'    => ['required', 'exists:room_types,id'],
            'check_in_at'     => ['required', 'date', 'after_or_equal:today'],
            'check_out_at'    => ['required', 'date', 'after:check_in_at'],
            'adults_count'    => ['required', 'integer', 'min:1', 'max:4'],
            'children_count'  => ['required', 'integer', 'min:0', 'max:1'],
            'document_type'   => ['required', Rule::in(['DNI', 'PASAPORTE', 'CE'])],
            'document_number' => $docRules,
            'full_name'       => ['required', 'string', 'max:150'],
            'nationality'     => ['required', 'string', 'max:80'],
            'phone_prefix'    => ['required', 'regex:/^\+[0-9]{1,4}$/'],
            'phone_number'    => ['required', 'regex:/^[0-9]{7,12}$/'],
            'email'           => ['required', 'email', 'max:120'],
            'extras'          => ['nullable', 'array'],
        ], [
            'document_number.regex' => $docType === 'DNI'
                ? 'El DNI debe contener exactamente 8 dígitos numéricos.'
                : 'El Pasaporte o CE debe tener entre 6 y 12 caracteres alfanuméricos.',
            'phone_number.regex'    => 'El número de celular debe contener entre 7 y 12 dígitos numéricos sin espacios ni letras.',
        ]);

        $finalDocNumber = !empty($user->document_number)
            ? strtoupper($user->document_number)
            : strtoupper(trim($validated['document_number']));

        $fullPhone = $validated['phone_prefix'] . ' ' . $validated['phone_number'];

        // Verificar si solicitó Late Check-out para fijar salida a las 16:00 (4 PM) en vez de 11:00 AM
        $hasLateCheckout = false;
        foreach ($validated['extras'] ?? [] as $serviceId => $qty) {
            if ((int) $qty > 0) {
                $srv = ExtraService::find($serviceId);
                if ($srv && str_contains(mb_strtolower($srv->name), 'late check')) {
                    $hasLateCheckout = true;
                }
            }
        }

        $roomType = RoomType::findOrFail($validated['room_type_id']);
        $checkIn = Carbon::parse($validated['check_in_at'])->setTime(14, 0);
        $checkOut = Carbon::parse($validated['check_out_at'])->setTime($hasLateCheckout ? 16 : 11, 0);

        try {
            $service->validateCapacityAndGuests(
                $roomType,
                (int) $validated['adults_count'],
                (int) $validated['children_count'],
                [['document_type' => $validated['document_type'], 'document_number' => $finalDocNumber]],
                $checkIn,
                $checkOut
            );

            $reservation = DB::transaction(function () use ($validated, $user, $finalDocNumber, $fullPhone, $roomType, $checkIn, $checkOut, $service) {
                if (empty($user->document_number)) {
                    $user->update(['document_number' => $finalDocNumber]);
                }

                $guest = Guest::updateOrCreate(
                    ['document_type' => $validated['document_type'], 'document_number' => $finalDocNumber],
                    [
                        'full_name'   => $user->name,
                        'nationality' => trim($validated['nationality']),
                        'phone'       => $fullPhone,
                        'email'       => $user->email,
                    ]
                );

                $nights = max(1, (int) $checkIn->copy()->startOfDay()->diffInDays($checkOut->copy()->startOfDay()));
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

                $totalGuests = max(1, (int) $validated['adults_count'] + (int) $validated['children_count']);
                foreach ($validated['extras'] ?? [] as $serviceId => $qty) {
                    $qtyInt = (int) $qty;
                    if ($qtyInt <= 0) {
                        continue;
                    }
                    $srvModel = ExtraService::find($serviceId);
                    if (!$srvModel || !$srvModel->is_active) {
                        continue;
                    }
                    $maxAllowed = $srvModel->maxAllowedFor($nights, $totalGuests);
                    $qtyInt = min($qtyInt, $maxAllowed);

                    $service->addExtraService($reservation, (int) $serviceId, $qtyInt, 'booking');
                }

                return $reservation;
            });

            event(new HotelOperationsUpdated('reservations', "Nueva pre-reserva web {$reservation->code} recibida.", (int) $validated['branch_id']));

            return redirect()->route('public.booking', ['clear_draft' => 1])
                ->with('success', "¡Pre-reserva {$reservation->code} enviada con éxito! Puedes revisar su estado y confirmación en tu panel 'Mis Reservas' aquí abajo.");
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()])->withInput();
        }
    }

    // --- LIBRO DE RECLAMACIONES VIRTUAL (NORMATIVA INDECOPI PERÚ) ---
    public function complaintsIndex(Request $request): View
    {
        $branches = Branch::where('is_active', true)->get();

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

        $complaints->getCollection()->transform(function (ComplaintBook $c) {
            $deadline = $c->response_deadline_at
                ? Carbon::parse($c->response_deadline_at)
                : $this->calculateIndecopiDeadline($c->created_at);

            $c->deadline_iso = $deadline->toIso8601String();
            $c->deadline_formatted = $deadline->format('d/m/Y H:i');
            $c->created_formatted = $c->created_at->format('d/m/Y H:i');

            return $c;
        });

        return view('complaints.index', compact('branches', 'complaints', 'totalComplaints', 'pendingComplaints', 'byBranchCounts'));
    }

    public function storeComplaint(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id'                   => ['required', 'exists:branches,id'],
            'consumer_name'               => ['required', 'string', 'max:150'],
            'consumer_document'           => ['required', 'string', 'max:30'],
            'consumer_email'              => ['required', 'email', 'max:120'],
            'consumer_phone'              => ['required', 'string', 'max:30'],
            'consumer_address'            => ['required', 'string', 'max:250'],
            'is_minor'                    => ['nullable', 'boolean'],
            'guardian_name'               => ['required_if:is_minor,1', 'nullable', 'string', 'max:150'],
            'guardian_address'            => ['required_if:is_minor,1', 'nullable', 'string', 'max:250'],
            'guardian_phone'              => ['required_if:is_minor,1', 'nullable', 'string', 'max:30'],
            'guardian_email'              => ['required_if:is_minor,1', 'nullable', 'email', 'max:120'],
            'record_type'                 => ['required', Rule::in(['reclamo', 'queja', 'consulta'])],
            'contracted_good_type'        => ['required', Rule::in(['servicio', 'producto'])],
            'contracted_good_description' => ['required', 'string', 'max:250'],
            'claimed_amount_pen'          => ['nullable', 'numeric', 'min:0'],
            'detail'                      => ['required', 'string', 'min:10'],
            'consumer_request'            => ['required', 'string', 'min:5'],
        ]);

        $branch = Branch::findOrFail($validated['branch_id']);
        $code = 'HR-' . $branch->code . '-' . now()->format('Y') . '-' . strtoupper(Str::random(5));
        $now = now();
        $deadline = $this->calculateIndecopiDeadline($now);

        ComplaintBook::create([
            'tracking_code'               => $code,
            'branch_id'                   => $branch->id,
            'consumer_name'               => $validated['consumer_name'],
            'consumer_document'           => $validated['consumer_document'],
            'consumer_email'              => $validated['consumer_email'],
            'consumer_phone'              => $validated['consumer_phone'],
            'consumer_address'            => $validated['consumer_address'],
            'is_minor'                    => $request->boolean('is_minor'),
            'guardian_name'               => $request->boolean('is_minor') ? ($validated['guardian_name'] ?? null) : null,
            'guardian_address'            => $request->boolean('is_minor') ? ($validated['guardian_address'] ?? null) : null,
            'guardian_phone'              => $request->boolean('is_minor') ? ($validated['guardian_phone'] ?? null) : null,
            'guardian_email'              => $request->boolean('is_minor') ? ($validated['guardian_email'] ?? null) : null,
            'record_type'                 => $validated['record_type'],
            'contracted_good_type'        => $validated['contracted_good_type'],
            'contracted_good_description' => $validated['contracted_good_description'],
            'claimed_amount_pen'          => $validated['claimed_amount_pen'] ?? 0,
            'detail'                      => $validated['detail'],
            'consumer_request'            => $validated['consumer_request'],
            'status'                      => 'pending',
            'response_deadline_at'        => $deadline,
        ]);

        return back()->with('success', "Hoja de Reclamación {$code} registrada. Plazo máximo legal de respuesta: 15 días hábiles (hasta el {$deadline->format('d/m/Y H:i')}).");
    }

    public function replyComplaint(Request $request, ComplaintBook $complaint): RedirectResponse
    {
        $this->authorizeBranchAccess($complaint->branch_id);

        $validated = $request->validate(['hotel_response' => ['required', 'string', 'min:5']]);

        $complaint->update([
            'hotel_response' => $validated['hotel_response'],
            'status'         => 'answered',
            'answered_at'    => now(),
        ]);

        return back()->with('success', "Respuesta oficial registrada para {$complaint->tracking_code}.");
    }
}