<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\TestCase;

/**
 * DemoSeeder (Task 14): data contoh lewat Service, tersebar 30 hari, tidak dobel.
 */
class DemoSeederTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Akun dan kategori yang dibutuhkan seeder (dipakai yang sudah ada bila tersedia)
        $accounts = [
            config('seed.manager.email') ?? 'manager@itservicedesk.test' => UserRole::Manager,
            'employee1@itservicedesk.test' => UserRole::Employee,
            'employee2@itservicedesk.test' => UserRole::Employee,
            'technician1@itservicedesk.test' => UserRole::Technician,
            'technician2@itservicedesk.test' => UserRole::Technician,
        ];
        config(['seed.manager.email' => array_key_first($accounts)]);
        foreach ($accounts as $email => $role) {
            User::query()->where('email', $email)->exists()
                || User::factory()->create(['email' => $email, 'role' => $role]);
            User::query()->where('email', $email)->update(['is_active' => true]);
        }
        foreach (['Hardware', 'Software', 'Network', 'Account & Access'] as $name) {
            Category::query()->firstOrCreate(['name' => $name], ['is_active' => true]);
        }

        // Test berjalan di database dev, yang mungkin sudah berisi data demo dari
        // `db:seed --class=DemoSeeder`. Tanpa langkah ini seeder melihat penanda dan melewati
        // proses, sehingga test bergantung pada isi database. Judul penanda lama diganti hanya
        // di dalam transaksi test (dibatalkan otomatis oleh DatabaseTransactions).
        Ticket::query()
            ->where('title', DemoSeeder::MARKER_TITLE)
            ->update(['title' => DemoSeeder::MARKER_TITLE.' (data demo lama)']);
    }

    private function demoTickets()
    {
        $reporters = User::query()->whereIn('email', ['employee1@itservicedesk.test', 'employee2@itservicedesk.test'])->pluck('id');

        return Ticket::query()->whereIn('reporter_id', $reporters)->where('created_at', '>=', now()->subDays(26));
    }

    public function test_seeds_tickets_in_every_status_through_services(): void
    {
        $before = $this->demoTickets()->count();

        $this->seed(DemoSeeder::class);

        $tickets = $this->demoTickets()->get();
        $this->assertSame(13, $tickets->count() - $before);

        $statuses = $tickets->countBy(fn (Ticket $t) => $t->status->value);
        foreach ([TicketStatus::Open, TicketStatus::Assigned, TicketStatus::InProgress, TicketStatus::Resolved, TicketStatus::Cancelled] as $status) {
            $this->assertGreaterThan(0, $statuses[$status->value] ?? 0, "Tidak ada tiket demo berstatus {$status->value}");
        }

        // Activity log dan riwayat penugasan terbentuk lewat Service, termasuk satu pergantian Technician
        $monitor = Ticket::query()->where('title', 'Monitor berkedip-kedip')->latest('id')->firstOrFail();
        $this->assertSame(TicketStatus::Assigned, $monitor->status);
        $this->assertSame(2, $monitor->assignments()->count());
        $this->assertGreaterThanOrEqual(4, $monitor->activities()->count());

        // Waktu Carbon dikembalikan setelah seeding
        $this->assertFalse(Carbon::hasTestNow());
    }

    public function test_ticket_numbers_and_timestamps_follow_the_backdated_creation_time(): void
    {
        $this->seed(DemoSeeder::class);

        $keyboard = Ticket::query()->where('title', 'Keyboard laptop beberapa tombol mati')->latest('id')->firstOrFail();

        $this->assertTrue($keyboard->created_at->isSameDay(now()->subDays(25)));
        $this->assertStringStartsWith('TKT-'.$keyboard->created_at->format('Ymd').'-', $keyboard->ticket_number);
        $this->assertSame(TicketStatus::Resolved, $keyboard->status);
        $this->assertSame(5, (int) $keyboard->created_at->diffInHours($keyboard->resolved_at));
        $this->assertTrue($keyboard->activities()->get()->every(fn ($a) => $a->created_at->isSameDay($keyboard->created_at)));
    }

    public function test_running_twice_does_not_duplicate_demo_data(): void
    {
        $this->seed(DemoSeeder::class);
        $count = Ticket::query()->count();

        $this->seed(DemoSeeder::class);

        $this->assertSame($count, Ticket::query()->count());
    }

    public function test_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('production');

        // Dipanggil langsung: perintah db:seed di production meminta konfirmasi interaktif lebih dulu,
        // sedangkan yang diuji di sini adalah pengaman di dalam seeder itu sendiri
        try {
            app(DemoSeeder::class)->run();
        } finally {
            $this->app['env'] = 'testing';
        }
    }
}
