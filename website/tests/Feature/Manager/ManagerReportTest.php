<?php

namespace Tests\Feature\Manager;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ManagerReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Pengujian laporan Manager (Task 07 Tahap 3).
 *
 * Tiket dibuat pada tahun 2019 agar tidak bercampur dengan data pengembangan.
 */
class ManagerReportTest extends TestCase
{
    use DatabaseTransactions;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->manager = User::factory()->manager()->create();
    }

    /**
     * Buat tiket dengan waktu dibuat tertentu.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function ticketAt(string $createdAt, array $attributes = []): Ticket
    {
        $this->travelTo(CarbonImmutable::parse($createdAt));
        $ticket = Ticket::factory()->create($attributes);
        $this->travelBack();

        return $ticket;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range2019(): array
    {
        return app(ManagerReportService::class)->resolveRange('2019-03-01', '2019-03-31');
    }

    public function test_default_range_is_last_30_days_including_today(): void
    {
        $this->travelTo(CarbonImmutable::parse('2031-09-30 15:00'));

        [$start, $end] = app(ManagerReportService::class)->resolveRange(null, null);

        $this->assertSame('2031-09-01 00:00:00', $start->format('Y-m-d H:i:s'));
        $this->assertSame('2031-09-30 23:59:59', $end->format('Y-m-d H:i:s'));
    }

    public function test_counts_only_tickets_created_within_inclusive_range(): void
    {
        $category = Category::factory()->create(['name' => 'Kategori Laporan']);

        $this->ticketAt('2019-03-01 00:00', ['category_id' => $category->id, 'priority' => TicketPriority::High]);
        $this->ticketAt('2019-03-31 23:59', ['category_id' => $category->id, 'status' => TicketStatus::Cancelled]);
        $this->ticketAt('2019-02-28 23:59', ['category_id' => $category->id]); // di luar rentang
        $this->ticketAt('2019-04-01 00:00', ['category_id' => $category->id]); // di luar rentang

        $report = app(ManagerReportService::class)->build(...$this->range2019());

        $this->assertSame(2, $report['total']);
        $this->assertSame(1, $report['byStatus']['open']);
        $this->assertSame(1, $report['byStatus']['cancelled']);
        $this->assertSame(1, $report['byPriority']['high']);
        $this->assertSame(1, $report['byPriority']['medium']);
        $this->assertSame(0, $report['byPriority']['critical']);
        $this->assertSame(2, $report['byCategory']->firstWhere('name', 'Kategori Laporan')['count']);
    }

    public function test_inactive_category_without_tickets_is_hidden(): void
    {
        Category::factory()->inactive()->create(['name' => 'Kategori Mati Kosong']);
        $usedInactive = Category::factory()->inactive()->create(['name' => 'Kategori Mati Terpakai']);
        $this->ticketAt('2019-03-10 10:00', ['category_id' => $usedInactive->id]);

        $names = app(ManagerReportService::class)->build(...$this->range2019())['byCategory']->pluck('name');

        $this->assertNotContains('Kategori Mati Kosong', $names);
        $this->assertContains('Kategori Mati Terpakai', $names);
    }

    public function test_technician_performance_counts_and_average_resolution_time(): void
    {
        $technician = User::factory()->technician()->create();

        // Selesai dalam 2 jam dan 4 jam -> rata-rata 180 menit
        $a = $this->ticketAt('2019-03-05 08:00', ['technician_id' => $technician->id, 'status' => TicketStatus::Resolved]);
        $a->update(['resolved_at' => '2019-03-05 10:00:00']);
        $b = $this->ticketAt('2019-03-06 08:00', ['technician_id' => $technician->id, 'status' => TicketStatus::Resolved]);
        $b->update(['resolved_at' => '2019-03-06 12:00:00']);
        // Masih dikerjakan: dihitung ditugaskan, tidak dihitung resolved/rata-rata
        $this->ticketAt('2019-03-07 08:00', ['technician_id' => $technician->id, 'status' => TicketStatus::InProgress]);
        // Di luar rentang: tidak dihitung
        $this->ticketAt('2019-05-01 08:00', ['technician_id' => $technician->id, 'status' => TicketStatus::Assigned]);

        $row = app(ManagerReportService::class)->build(...$this->range2019())['technicians']->firstWhere('id', $technician->id);

        $this->assertSame(3, $row['assigned']);
        $this->assertSame(2, $row['resolved']);
        $this->assertSame(180, $row['avg_resolution_minutes']);
    }

    public function test_technician_without_resolved_tickets_has_no_average_and_inactive_idle_is_hidden(): void
    {
        $idle = User::factory()->technician()->create();
        $inactiveIdle = User::factory()->technician()->inactive()->create();

        $technicians = app(ManagerReportService::class)->build(...$this->range2019())['technicians'];

        $this->assertNull($technicians->firstWhere('id', $idle->id)['avg_resolution_minutes']);
        $this->assertNull($technicians->firstWhere('id', $inactiveIdle->id));
    }

    public function test_report_page_renders_with_range_and_formatted_duration(): void
    {
        $technician = User::factory()->technician()->create(['name' => 'Teknisi Laporan']);
        $ticket = $this->ticketAt('2019-03-05 08:00', ['technician_id' => $technician->id, 'status' => TicketStatus::Resolved]);
        $ticket->update(['resolved_at' => '2019-03-06 11:00:00']); // 1 hari 3 jam

        $this->actingAs($this->manager)
            ->get(route('manager.reports.index', ['from' => '2019-03-01', 'to' => '2019-03-31']))
            ->assertOk()
            ->assertSee('Performa Technician')
            ->assertSee('Teknisi Laporan')
            ->assertSee('1 hari 3 jam');
    }

    public function test_invalid_range_is_rejected(): void
    {
        $this->actingAs($this->manager);

        $this->get(route('manager.reports.index', ['from' => '2019-03-31', 'to' => '2019-03-01']))
            ->assertSessionHasErrors(['to' => 'Tanggal akhir tidak boleh sebelum tanggal awal.']);

        $this->get(route('manager.reports.index', ['from' => '31-03-2019']))
            ->assertSessionHasErrors('from');

        // Tanpa parameter: rentang bawaan, halaman tetap tampil
        $this->get(route('manager.reports.index'))->assertOk();
    }

    public function test_employee_and_technician_cannot_open_reports(): void
    {
        foreach ([User::factory()->create(), User::factory()->technician()->create()] as $user) {
            $this->actingAs($user)->get(route('manager.reports.index'))->assertForbidden();
        }
    }
}
