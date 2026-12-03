<?php

namespace App\Http\Controllers;

use App\Domain\Finance\Models\ExchangeRate;
use App\Domain\Finance\Services\PaymentCurrencyService;
use App\Domain\Hotel\Models\Branch;
use App\Domain\Hotel\Models\ExtraService;
use App\Domain\Hotel\Models\Room;
use App\Domain\Hotel\Models\RoomType;
use App\Domain\Incidents\Models\DamageCatalog;
use App\Domain\Incidents\Models\RoomDamage;
use App\Domain\Incidents\Services\IncidentAndPoliceService;
use App\Domain\Reservations\Models\Guest;
use App\Domain\Reservations\Models\Reservation;
use App\Domain\Reservations\Services\CancellationPenaltyService;
use App\Domain\Reservations\Services\ReservationService;
use App\Events\HotelOperationsUpdated;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Laravel\Facades\Image;

class ReservationController extends Controller
{
    private function isReservationStayExpiredOrClosed(Reservation $reservation): bool
    {
        if (in_array($reservation->status, ['checked_out', 'cancelled', 'no_show'])) {
            return true;
        }

        return $reservation->check_out_at && now()->greaterThan($reservation->check_out_at);
    }

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = Auth::user();

        $query = Reservation::with(['branch', 'roomType', 'room', 'primaryGuest', 'payments', 'damages']);

        if (!$user->hasRole('admin')) {
            $query->where('branch_id', $user->branch_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->get('status'));
        }

        $reservations = $query->latest()->paginate(15);

        return view('reservations.index', compact('reservations'));
    }

    public function create(): View
    {
        /** @var User $user */
        $user = Auth::user();

        $branches = $user->hasRole('admin')
            ? Branch::where('is_active', true)->get()
            : Branch::where('id', $user->branch_id)->get();

        $roomTypes = RoomType::all();
        $extraServices = ExtraService::where('is_active', true)->get();

        $usdRate = ExchangeRate::where('currency', 'USD')->orderByDesc('effective_date')->first();
        $eurRate = ExchangeRate::where('currency', 'EUR')->orderByDesc('effective_date')->first();

        return view('reservations.create', compact('branches', 'roomTypes', 'extraServices', 'usdRate', 'eurRate'));
    }

    public function store(
        Request $request,
        ReservationService $reservationService,
        PaymentCurrencyService $paymentService
    ): RedirectResponse {
        /** @var User $user */
        $user = Auth::user();

        $validated = $request->validate([
            'branch_id'                  => ['required', 'exists:branches,id'],
            'room_type_id'               => ['required', 'exists:room_types,id'],
            'check_in_at'                => ['required', 'date'],
            'check_out_at'               => ['required', 'date', 'after:check_in_at'],
            'adults_count'               => ['required', 'integer', 'min:1', 'max:4'],
            'children_count'             => ['required', 'integer', 'min:0', 'max:1'],
            'extras'                     => ['nullable', 'array'],
            'extras.*.id'                => ['required_with:extras', 'exists:extra_services,id'],
            'extras.*.qty'               => ['required_with:extras', 'integer', 'min:0', 'max:50'],
            'primary.document_type'      => ['required', Rule::in(['DNI', 'PASAPORTE', 'CE', 'RUC'])],
            'primary.document_number'    => ['required', 'string', 'max:30'],
            'primary.full_name'          => ['required', 'string', 'max:150'],
            'primary.nationality'        => ['required', 'string', 'max:80'],
            'primary.birth_date'         => ['required', 'date', 'before:today'],
            'primary.phone'              => ['nullable', 'string', 'max:30'],
            'primary.email'              => ['nullable', 'email', 'max:120'],
            'primary.origin_city'        => ['required', 'string', 'max:100'],
            'primary.destination_city'   => ['required', 'string', 'max:100'],
            'primary.vehicle_plate'      => ['nullable', 'string', 'max:20'],
            'primary_id_scan'            => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'companions'                 => ['nullable', 'array'],
            'companions.*.role'          => ['required_with:companions', Rule::in(['companion', 'child'])],
            'companions.*.document_type' => ['required_with:companions', Rule::in(['DNI', 'PASAPORTE', 'CE'])],
            'companions.*.document_number' => ['required_with:companions', 'string', 'max:30'],
            'companions.*.full_name'     => ['required_with:companions', 'string', 'max:150'],
            'companions.*.nationality'   => ['required_with:companions', 'string', 'max:80'],
            'payments'                   => ['nullable', 'array', 'max:3'],
            'payments.*.payer_name'      => ['nullable', 'string', 'max:120'],
            'payments.*.payment_method'  => ['required_with:payments', Rule::in(['cash', 'card', 'transfer'])],
            'payments.*.currency'        => ['required_with:payments', Rule::in(['PEN', 'USD', 'EUR'])],
            'payments.*.amount_original' => ['required_with:payments', 'numeric', 'min:0.01'],
            'payments.*.cash_tendered'   => ['nullable', 'numeric', 'min:0'],
            'payments.*.change_currency' => ['nullable', Rule::in(['PEN', 'USD', 'EUR'])],
            'payments.*.reference_code'  => ['nullable', 'string', 'max:60'],
        ]);

        if (!$user->hasRole('admin') && (int) $validated['branch_id'] !== (int) $user->branch_id) {
            return back()->withErrors(['branch_id' => 'No tienes permiso para registrar reservas en otra sede.'])->withInput();
        }

        // Detectar si incluye Late Check-out para fijar salida a las 16:00 (4 PM) en vez de 11:00 AM
        $hasLateCheckout = false;
        foreach ($validated['extras'] ?? [] as $ext) {
            if ((int) ($ext['qty'] ?? 0) > 0) {
                $srv = ExtraService::find($ext['id']);
                if ($srv && str_contains(mb_strtolower($srv->name), 'late check')) {
                    $hasLateCheckout = true;
                }
            }
        }

        $roomType = RoomType::findOrFail($validated['room_type_id']);
        $checkIn = Carbon::parse($validated['check_in_at'])->setTime(14, 0);
        $checkOut = Carbon::parse($validated['check_out_at'])->setTime($hasLateCheckout ? 16 : 11, 0);

        $allDocs = [[
            'document_type'   => $validated['primary']['document_type'],
            'document_number' => $validated['primary']['document_number'],
        ]];
        foreach ($validated['companions'] ?? [] as $comp) {
            $allDocs[] = [
                'document_type'   => $comp['document_type'],
                'document_number' => $comp['document_number'],
            ];
        }

        try {
            $reservationService->validateCapacityAndGuests(
                $roomType,
                (int) $validated['adults_count'],
                (int) $validated['children_count'],
                $allDocs,
                $checkIn,
                $checkOut
            );

            $scanFile = $request->file('primary_id_scan');
            $encoded = Image::decodePath($scanFile->getRealPath())
                ->scaleDown(width: 1200)
                ->encode(new JpegEncoder(quality: 82));
            $privateScanPath = 'id_scans/' . now()->format('Y/m') . '/' . Str::uuid() . '.jpg';
            Storage::disk('local')->put($privateScanPath, (string) $encoded);

            $reservation = DB::transaction(function () use ($validated, $roomType, $checkIn, $checkOut, $privateScanPath, $reservationService, $paymentService, $user) {
                $primaryData = $validated['primary'];
                $primaryGuest = Guest::updateOrCreate(
                    [
                        'document_type'   => $primaryData['document_type'],
                        'document_number' => $primaryData['document_number'],
                    ],
                    [
                        'full_name'            => $primaryData['full_name'],
                        'nationality'          => $primaryData['nationality'],
                        'birth_date'           => $primaryData['birth_date'],
                        'phone'                => $primaryData['phone'] ?? null,
                        'email'                => $primaryData['email'] ?? null,
                        'origin_city'          => $primaryData['origin_city'],
                        'destination_city'     => $primaryData['destination_city'],
                        'vehicle_plate'        => $primaryData['vehicle_plate'] ?? null,
                        'id_scan_private_path' => $privateScanPath,
                    ]
                );

                $nights = max(1, (int) $checkIn->copy()->startOfDay()->diffInDays($checkOut->copy()->startOfDay()));
                $roomSubtotal = round((float) $roomType->base_price_pen * $nights, 2);

                $reservation = Reservation::create([
                    'code'              => $reservationService->generateUniqueCode(),
                    'branch_id'         => $validated['branch_id'],
                    'room_type_id'      => $roomType->id,
                    'primary_guest_id'  => $primaryGuest->id,
                    'created_by'        => $user->id,
                    'source'            => 'reception',
                    'check_in_at'       => $checkIn,
                    'check_out_at'      => $checkOut,
                    'adults_count'      => $validated['adults_count'],
                    'children_count'    => $validated['children_count'],
                    'status'            => 'confirmed',
                    'room_subtotal_pen' => $roomSubtotal,
                    'grand_total_pen'   => $roomSubtotal,
                ]);

                $reservation->guests()->attach($primaryGuest->id, [
                    'role'       => 'primary',
                    'entered_at' => $checkIn,
                    'exited_at'  => $checkOut,
                ]);

                foreach ($validated['companions'] ?? [] as $comp) {
                    $compGuest = Guest::firstOrCreate(
                        [
                            'document_type'   => $comp['document_type'],
                            'document_number' => $comp['document_number'],
                        ],
                        [
                            'full_name'   => $comp['full_name'],
                            'nationality' => $comp['nationality'],
                        ]
                    );

                    $reservation->guests()->attach($compGuest->id, [
                        'role'       => $comp['role'],
                        'entered_at' => $checkIn,
                        'exited_at'  => $checkOut,
                    ]);
                }

                foreach ($validated['extras'] ?? [] as $ext) {
                    if ((int) ($ext['qty'] ?? 0) > 0) {
                        $reservationService->addExtraService($reservation, (int) $ext['id'], (int) $ext['qty'], 'booking', (int) $user->id);
                    }
                }

                foreach ($validated['payments'] ?? [] as $pay) {
                    if ((float) ($pay['amount_original'] ?? 0) > 0) {
                        $paymentService->registerPayment($reservation, $pay, (int) $user->id);
                    }
                }

                return $reservation;
            });

            event(new HotelOperationsUpdated('reservations', "Nueva reserva {$reservation->code} registrada en recepción.", $reservation->branch_id));

            return redirect()->route('reservations.show', $reservation)
                ->with('success', "Reserva {$reservation->code} confirmada exitosamente.");
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()])->withInput();
        }
    }

    public function show(Reservation $reservation, CancellationPenaltyService $penaltyService): View
    {
        $this->authorizeBranchAccess($reservation->branch_id);

        $reservation->load([
            'branch', 'roomType', 'room', 'primaryGuest', 'guests',
            'extraServices', 'payments.receiver', 'damages', 'roomChangeLogs.fromRoom', 'roomChangeLogs.toRoom'
        ]);

        $extraServicesHistory = DB::table('reservation_extra_services as res_ext')
            ->join('extra_services as es', 'es.id', '=', 'res_ext.extra_service_id')
            ->leftJoin('users as u', 'u.id', '=', 'res_ext.added_by')
            ->where('res_ext.reservation_id', $reservation->id)
            ->select(
                'res_ext.id',
                'es.name as service_name',
                'res_ext.quantity',
                'res_ext.unit_price_pen',
                'res_ext.subtotal_pen',
                'res_ext.added_stage',
                'res_ext.created_at',
                'u.name as added_by_name'
            )
            ->orderByDesc('res_ext.created_at')
            ->get();

        $availableRooms = Room::where('branch_id', $reservation->branch_id)
            ->where('status', 'available')
            ->with('roomType')
            ->get();

        $extraServices = ExtraService::where('is_active', true)->get();
        $damageCatalog = DamageCatalog::all();
        $cancellationPreview = $penaltyService->previewCancellation($reservation);

        $usdRate = ExchangeRate::where('currency', 'USD')->where('status', 'approved')->orderByDesc('effective_date')->orderByDesc('id')->first();
        $eurRate = ExchangeRate::where('currency', 'EUR')->where('status', 'approved')->orderByDesc('effective_date')->orderByDesc('id')->first();

        $isStayClosedOrExpired = $this->isReservationStayExpiredOrClosed($reservation);

        return view('reservations.show', compact(
            'reservation',
            'extraServicesHistory',
            'availableRooms',
            'extraServices',
            'damageCatalog',
            'cancellationPreview',
            'usdRate',
            'eurRate',
            'isStayClosedOrExpired'
        ));
    }

    public function addExtra(Request $request, Reservation $reservation, ReservationService $service): RedirectResponse
    {
        $this->authorizeBranchAccess($reservation->branch_id);

        if ($this->isReservationStayExpiredOrClosed($reservation)) {
            return back()->withErrors(['error' => 'No se pueden agregar servicios extra a una reserva ya finalizada o cuya fecha de Check-out ya venció.']);
        }

        $validated = $request->validate([
            'extra_service_id' => ['required', 'exists:extra_services,id'],
            'quantity'         => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $autoStage = $reservation->status === 'checked_in' ? 'mid_stay' : 'booking';

        try {
            $service->addExtraService(
                $reservation,
                (int) $validated['extra_service_id'],
                (int) $validated['quantity'],
                $autoStage,
                (int) Auth::id()
            );

            // Si agregó Late Check-out, extender automáticamente su hora de salida a las 16:00 (4:00 PM)
            $extraAdded = ExtraService::find($validated['extra_service_id']);
            if ($extraAdded && str_contains(mb_strtolower($extraAdded->name), 'late check') && $reservation->check_out_at) {
                $reservation->update([
                    'check_out_at' => $reservation->check_out_at->copy()->setTime(16, 0),
                ]);
            }

            return back()->with('success', 'Servicio extra añadido con fecha y hora registrada en la cuenta.');
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function addPayment(Request $request, Reservation $reservation, PaymentCurrencyService $service): RedirectResponse
    {
        $this->authorizeBranchAccess($reservation->branch_id);

        $validated = $request->validate([
            'payer_name'      => ['nullable', 'string', 'max:120'],
            'payment_method'  => ['required', Rule::in(['cash', 'card', 'transfer'])],
            'currency'        => ['required', Rule::in(['PEN', 'USD', 'EUR'])],
            'amount_original' => ['required', 'numeric', 'min:0.01'],
            'change_currency' => ['nullable', Rule::in(['PEN', 'USD', 'EUR'])],
            'reference_code'  => ['nullable', 'string', 'max:60'],
        ]);

        try {
            $payment = $service->registerPayment($reservation, $validated, (int) Auth::id());

            $msg = "Pago registrado por {$payment->currency} " . number_format((float) $payment->amount_original, 2) . " (Equiv. S/ " . number_format((float) $payment->amount_pen, 2) . ").";

            if ((float) $payment->change_amount > 0) {
                $changeStr = "{$payment->change_currency} " . number_format((float) $payment->change_amount, 2);
                return back()
                    ->with('success', $msg . " VUELTO A ENTREGAR: {$changeStr}.")
                    ->with('change_alert', $changeStr);
            }

            return back()->with('success', $msg);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function checkIn(Request $request, Reservation $reservation, ReservationService $service): RedirectResponse
    {
        $this->authorizeBranchAccess($reservation->branch_id);

        $validated = $request->validate(['room_id' => ['required', 'exists:rooms,id']]);

        try {
            $service->checkIn($reservation, (int) $validated['room_id']);
            event(new HotelOperationsUpdated('reservations', "Check-in realizado en reserva {$reservation->code}.", $reservation->branch_id));
            return back()->with('success', 'Check-in realizado. Habitación asignada y marcada como Ocupada.');
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function confirmPreReservation(Request $request, Reservation $reservation): RedirectResponse
    {
        $this->authorizeBranchAccess($reservation->branch_id);

        if ($reservation->status !== 'pending_confirmation') {
            return back()->withErrors(['error' => 'Esta reserva ya fue procesada anteriormente.']);
        }

        $validated = $request->validate([
            'room_id'    => ['nullable', Rule::exists('rooms', 'id')->where('branch_id', $reservation->branch_id)],
            'staff_note' => ['nullable', 'string', 'max:500'],
        ]);

        $reservation->update([
            'status'  => 'confirmed',
            'room_id' => $validated['room_id'] ?? $reservation->room_id,
        ]);

        $roomLabel = $reservation->room ? "Habitación #{$reservation->room->room_number} asignada" : 'Habitación reservada';

        event(new HotelOperationsUpdated('reservations', "Pre-reserva {$reservation->code} confirmada.", $reservation->branch_id));

        return back()->with('success', "Pre-reserva {$reservation->code} CONFIRMADA ({$roomLabel}). El cliente ya puede visualizar la confirmación y el resumen de su estadía en su portal.");
    }

    public function checkOut(Reservation $reservation, ReservationService $service): RedirectResponse
    {
        $this->authorizeBranchAccess($reservation->branch_id);

        try {
            $service->checkOut($reservation);
            event(new HotelOperationsUpdated('reservations', "Check-out completado en {$reservation->code}. Habitación enviada a limpieza.", $reservation->branch_id));
            return back()->with('success', 'Check-out completado. Habitación enviada a cola de Housekeeping (Sucia).');
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function cancel(Request $request, Reservation $reservation, CancellationPenaltyService $service): RedirectResponse
    {
        $this->authorizeBranchAccess($reservation->branch_id);

        if (!in_array($reservation->status, ['pending_confirmation', 'confirmed'], true)) {
            return back()->withErrors(['error' => 'Solo se pueden cancelar reservas pendientes o confirmadas que aún no iniciaron su estadía.']);
        }

        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:5', 'max:500'],
            'is_no_show'          => ['nullable', 'boolean'],
        ]);

        $service->executeCancellation($reservation, $validated['cancellation_reason'], $request->boolean('is_no_show'));

        event(new HotelOperationsUpdated('reservations', "Reserva {$reservation->code} cancelada.", $reservation->branch_id));

        return back()->with('success', 'Reserva cancelada aplicando la política escalonada y habitación liberada.');
    }

    public function storeDamage(Request $request, Reservation $reservation, IncidentAndPoliceService $service): RedirectResponse
    {
        $this->authorizeBranchAccess($reservation->branch_id);

        if ($this->isReservationStayExpiredOrClosed($reservation)) {
            return back()->withErrors(['error' => 'No es posible registrar destrozos cuando el huésped ya realizó Check-out o la fecha de salida ya venció.']);
        }

        $validated = $request->validate([
            'damage_catalog_id'  => ['nullable', 'exists:damage_catalogs,id'],
            'description'        => ['required', 'string', 'max:200'],
            'staff_note'         => ['required', 'string', 'min:5'],
            'penalty_amount_pen' => ['required', 'numeric', 'min:1'],
        ]);

        $service->reportDamage($reservation, $validated, (int) Auth::id());

        event(new HotelOperationsUpdated('reservations', "Destrozo reportado en reserva {$reservation->code}.", $reservation->branch_id));

        return back()->with('success', 'Destrozo registrado. El Check-out queda bloqueado hasta el pago o firma de Acta de Cargo.');
    }

    public function signDamageAct(Request $request, RoomDamage $damage, IncidentAndPoliceService $service): RedirectResponse
    {
        $this->authorizeBranchAccess($damage->reservation?->branch_id);

        $validated = $request->validate([
            'signature_base64' => ['required', 'string', 'starts_with:data:image/png;base64,'],
        ]);

        $service->signDamageAct($damage, $validated['signature_base64']);

        return back()->with('success', 'Acta firmada. El check-out permanecerá bloqueado hasta saldar el pago del cargo por daño.');
    }

    public function policeReportPdf(Reservation $reservation, IncidentAndPoliceService $service)
    {
        $this->authorizeBranchAccess($reservation->branch_id);

        $pdf = $service->generatePoliceReportPdf($reservation);

        return $pdf->download("Ficha_Policial_{$reservation->code}.pdf");
    }
}