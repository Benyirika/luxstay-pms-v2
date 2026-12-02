<?php

namespace App\Domain\Incidents\Services;

use App\Domain\Hotel\Models\Room;
use App\Domain\Incidents\Models\RoomChangeLog;
use App\Domain\Incidents\Models\RoomDamage;
use App\Domain\Reservations\Models\Reservation;
use App\Domain\Reservations\Services\ReservationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class IncidentAndPoliceService
{
    public function __construct(private ReservationService $reservationService) {}

    public function changeRoomWithLog(Reservation $reservation, int $newRoomId, string $reason, int $userId): RoomChangeLog
    {
        return DB::transaction(function () use ($reservation, $newRoomId, $reason, $userId) {
            if (!$reservation->room_id) {
                throw new InvalidArgumentException('La reserva aún no tiene una habitación física asignada.');
            }

            $oldRoom = $reservation->room;
            $newRoom = Room::where('branch_id', $reservation->branch_id)->findOrFail($newRoomId);

            if ($newRoom->status !== 'available') {
                throw new InvalidArgumentException("La habitación destino {$newRoom->room_number} no está libre.");
            }

            $oldRoom->update(['status' => 'maintenance', 'notes' => "Cambio por desperfecto: {$reason}"]);
            $newRoom->update(['status' => 'occupied']);
            $reservation->update(['room_id' => $newRoom->id]);

            return RoomChangeLog::create([
                'reservation_id' => $reservation->id,
                'from_room_id'   => $oldRoom->id,
                'to_room_id'     => $newRoom->id,
                'reason'         => $reason,
                'changed_by'     => $userId,
            ]);
        });
    }

    public function reportDamage(Reservation $reservation, array $data, int $userId): RoomDamage
    {
        return DB::transaction(function () use ($reservation, $data, $userId) {
            $damage = RoomDamage::create([
                'reservation_id'        => $reservation->id,
                'room_id'               => $reservation->room_id,
                'damage_catalog_id'     => $data['damage_catalog_id'] ?? null,
                'description'           => $data['description'],
                'staff_note'            => $data['staff_note'],
                'penalty_amount_pen'    => $data['penalty_amount_pen'],
                'evidence_private_path' => $data['evidence_private_path'] ?? null,
                'resolution_status'     => 'pending',
                'reported_by'           => $userId,
            ]);

            $this->reservationService->recalculateTotals($reservation);

            return $damage;
        });
    }

    public function signDamageAct(RoomDamage $damage, string $base64Signature): RoomDamage
    {
        return DB::transaction(function () use ($damage, $base64Signature) {
            $cleanBase64 = preg_replace('#^data:image/\w+;base64,#i', '', $base64Signature);
            $binary = base64_decode($cleanBase64);

            $fileName = 'signatures/acta_' . $damage->id . '_' . Str::random(8) . '.png';
            Storage::disk('local')->put($fileName, $binary);

            $damage->update([
                'resolution_status'       => 'signed_act',
                'signed_act_private_path' => $fileName,
                'resolved_at'             => now(),
            ]);

            $this->reservationService->recalculateTotals($damage->reservation);

            return $damage->fresh();
        });
    }

    /**
     * Genera el PDF oficial de reporte policial incluyendo titular, acompañantes,
     * placa, procedencia/destino y la imagen privada escaneada del DNI del titular.
     */
    public function generatePoliceReportPdf(Reservation $reservation)
    {
        $reservation->load(['branch', 'room.roomType', 'primaryGuest', 'guests']);

        $idScanBase64 = null;
        $scanPath = $reservation->primaryGuest->id_scan_private_path;

        if ($scanPath && Storage::disk('local')->exists($scanPath)) {
            $fullPath = Storage::disk('local')->path($scanPath);
            $mime = mime_content_type($fullPath) ?: 'image/jpeg';
            $content = base64_encode(Storage::disk('local')->get($scanPath));
            $idScanBase64 = "data:{$mime};base64,{$content}";
        }

        return Pdf::loadView('pdf.police-report', [
            'reservation'  => $reservation,
            'idScanBase64' => $idScanBase64,
            'generatedAt'  => now(),
        ])->setPaper('a4', 'portrait');
    }
}