<?php

namespace Tests\Feature;

use App\Domain\Hotel\Models\Room;
use App\Domain\Incidents\Models\HousekeepingReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HousekeepingOperationsTest extends TestCase
{
    use RefreshDatabase;

    private User $housekeeper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedLuxStay();
        $this->housekeeper = $this->staff('hk.cusco@luxstay.com');
    }

    public function test_housekeeping_pwa_lists_only_rooms_of_its_branch(): void
    {
        $response = $this->actingAs($this->housekeeper)
            ->withHeader('User-Agent', self::ANDROID_UA)
            ->get('/housekeeping');

        $response->assertOk();
        $rooms = $response->viewData('rooms');
        $this->assertCount(24, $rooms);
        $this->assertSame([$this->housekeeper->branch_id], $rooms->pluck('branch_id')->unique()->values()->all());
    }

    public function test_dirty_room_is_marked_clean(): void
    {
        $room = $this->roomInStatus('dirty');

        $this->actingAs($this->housekeeper)
            ->patch("/housekeeping/habitaciones/{$room->id}/limpia")
            ->assertSessionHasNoErrors();

        $this->assertSame('available', $room->fresh()->status);
        $this->assertDatabaseHas('housekeeping_reports', ['room_id' => $room->id, 'type' => 'cleaning_done', 'status' => 'resolved']);
    }

    public function test_lost_and_found_requires_a_prior_stay_and_can_be_returned(): void
    {
        $room = $this->roomInStatus('dirty');

        $this->actingAs($this->housekeeper)->post('/housekeeping/reportes', [
            'room_id' => $room->id, 'type' => 'lost_and_found', 'description' => 'Cargador de laptop olvidado',
        ])->assertSessionHasErrors('error');

        $this->makeReservation($room->branch, $room->roomType, ['room_id' => $room->id, 'status' => 'checked_out']);

        $this->post('/housekeeping/reportes', [
            'room_id' => $room->id, 'type' => 'lost_and_found', 'description' => 'Cargador de laptop olvidado',
        ])->assertSessionHasNoErrors();

        $report = HousekeepingReport::where('room_id', $room->id)->where('type', 'lost_and_found')->sole();
        $this->assertSame('open', $report->status);

        $this->actingAs($this->staff('recepcion.cusco@luxstay.com'))
            ->patch("/housekeeping/reportes/{$report->id}/resolver")
            ->assertSessionHasNoErrors();
        $this->assertSame('returned_to_guest', $report->fresh()->status);
    }

    public function test_maintenance_issue_blocks_room_until_resolved(): void
    {
        $room = $this->roomInStatus('dirty');
        $this->makeReservation($room->branch, $room->roomType, ['room_id' => $room->id, 'status' => 'checked_out']);

        $this->actingAs($this->housekeeper)->post('/housekeeping/reportes', [
            'room_id' => $room->id, 'type' => 'maintenance_issue', 'responsibility' => 'client',
            'description' => 'Grifería del lavabo rota',
        ])->assertSessionHasNoErrors();

        $this->assertSame('blocked', $room->fresh()->status);
        $report = HousekeepingReport::where('room_id', $room->id)->where('type', 'maintenance_issue')->sole();
        $this->assertStringStartsWith('[CLIENTE', $report->description);

        $this->patch("/housekeeping/reportes/{$report->id}/resolver")->assertSessionHasNoErrors();
        $this->assertSame('resolved', $report->fresh()->status);
        $this->assertSame('available', $room->fresh()->status);
    }

    public function test_housekeeping_cannot_operate_rooms_of_another_branch(): void
    {
        $room = $this->roomInStatus('dirty');

        $this->actingAs($this->staff('hk.pisac@luxstay.com'))
            ->patch("/housekeeping/habitaciones/{$room->id}/limpia")
            ->assertForbidden();

        $this->assertSame('dirty', $room->fresh()->status);
    }

    public function test_sync_fingerprint_changes_when_rooms_change(): void
    {
        $this->actingAs($this->housekeeper);

        $first = $this->getJson('/api/sync-fingerprint')->assertOk()->assertJsonStructure(['status', 'fingerprint']);
        $this->assertStringContainsString('no-store', (string) $first->headers->get('Cache-Control'));

        $this->roomInStatus('dirty');

        $second = $this->getJson('/api/sync-fingerprint')->assertOk();
        $this->assertNotSame($first->json('fingerprint'), $second->json('fingerprint'));
    }

    private function roomInStatus(string $status): Room
    {
        $room = Room::where('branch_id', $this->housekeeper->branch_id)->orderBy('room_number')->firstOrFail();
        $room->update(['status' => $status]);

        return $room;
    }
}
