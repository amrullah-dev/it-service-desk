<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketAssignmentService;
use App\Services\TicketCommentService;
use App\Services\TicketHandlingService;
use App\Services\TicketService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data contoh untuk demo (Task 14): tiket di semua status agar dashboard, daftar tiket,
 * notifikasi, dan laporan terlihat terisi.
 *
 * Dijalankan MANUAL, tidak ikut `db:seed` biasa:
 *   php artisan db:seed --class=DemoSeeder
 *
 * - Hanya untuk environment local; di production ditolak.
 * - Memakai akun dari UserSeeder (Manager pertama + employee1/2 + technician1/2).
 * - Semua data dibuat lewat Service yang sama dengan website, sehingga nomor tiket, activity log,
 *   riwayat penugasan, dan notifikasi terbentuk persis seperti pemakaian nyata.
 * - Tanggal disebar ke 30 hari terakhir dengan Carbon::setTestNow(), jadi nomor tiket
 *   (TKT-YYYYMMDD-NNNN), created_at, resolved_at, dan riwayat konsisten dengan tanggal itu.
 * - Tidak menggandakan data: bila tiket demo pertama sudah ada, seeder berhenti.
 */
class DemoSeeder extends Seeder
{
    /** Judul tiket pertama, dipakai untuk mendeteksi data demo yang sudah ada. */
    public const MARKER_TITLE = 'Laptop tidak bisa menyala setelah update';

    private User $manager;
    private User $employee1;
    private User $employee2;
    private User $technician1;
    private User $technician2;

    /** @var array<string, int> nama kategori => id */
    private array $categories = [];

    public function __construct(
        private readonly TicketService $tickets,
        private readonly TicketAssignmentService $assignments,
        private readonly TicketHandlingService $handling,
        private readonly TicketCommentService $comments,
    ) {}

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoSeeder tidak boleh dijalankan di production.');
        }

        $this->loadAccounts();

        if (Ticket::query()->where('reporter_id', $this->employee1->id)->where('title', self::MARKER_TITLE)->exists()) {
            $this->command?->warn('Data demo sudah ada; DemoSeeder dilewati agar tidak dobel.');

            return;
        }

        $base = now()->copy();

        try {
            $this->seedTickets($base);
        } finally {
            // Kembalikan jam sistem walaupun ada error di tengah jalan
            Carbon::setTestNow();
        }

        // Notifikasi yang sudah lebih dari 2 hari dianggap sudah dibaca, supaya lonceng tetap wajar
        DB::table('notifications')
            ->whereNull('read_at')
            ->where('created_at', '<', $base->copy()->subDays(2))
            ->update(['read_at' => $base]);

        $this->command?->info('DemoSeeder: 13 tiket demo dibuat.');
    }

    private function seedTickets(Carbon $base): void
    {
        // ---------- Resolved (tersebar 3-25 hari lalu, waktu penyelesaian bervariasi) ----------
        $this->resolvedTicket($base->copy()->subDays(25)->setTime(9, 15), $this->employee1, $this->technician1, 'Hardware', 'high',
            'Keyboard laptop beberapa tombol mati', 'Tombol A, S, dan Enter tidak berfungsi sejak pagi.',
            hoursToResolve: 5, resolution: 'Keyboard diganti dengan unit cadangan; semua tombol normal.');

        $this->resolvedTicket($base->copy()->subDays(18)->setTime(13, 40), $this->employee2, $this->technician2, 'Account & Access', 'medium',
            'Akun email terkunci', 'Salah memasukkan password beberapa kali, sekarang tidak bisa login.',
            hoursToResolve: 2, resolution: 'Akun dibuka kembali dan password direset; pengguna sudah bisa login.');

        $this->resolvedTicket($base->copy()->subDays(11)->setTime(10, 0), $this->employee1, $this->technician2, 'Software', 'low',
            'Aplikasi PDF reader sering crash', 'Aplikasi menutup sendiri saat membuka file PDF besar.',
            hoursToResolve: 26, resolution: 'Aplikasi diperbarui ke versi terbaru dan cache dibersihkan.');

        $this->resolvedTicket($base->copy()->subDays(3)->setTime(8, 30), $this->employee2, $this->technician1, 'Network', 'critical',
            'Internet satu lantai mati total', 'Seluruh komputer di lantai 2 tidak bisa mengakses internet.',
            hoursToResolve: 3, resolution: 'Switch lantai 2 mati karena adaptor rusak; adaptor diganti dan koneksi pulih.');

        // ---------- Cancelled ----------
        $at = $base->copy()->subDays(6)->setTime(14, 5);
        $cancelled = $this->create($at, $this->employee2, 'Hardware', 'low', 'Mouse kantor rusak', 'Klik kanan mouse tidak berfungsi.');
        $this->at($at->copy()->addMinutes(40), fn () => $this->tickets->cancel($cancelled, $this->employee2));

        // ---------- In progress ----------
        $at = $base->copy()->subDays(2)->setTime(9, 0);
        $vpn = $this->create($at, $this->employee1, 'Network', 'high', 'VPN gagal terhubung dari rumah', 'Muncul pesan "authentication failed" setiap kali menyambung VPN.');
        $this->at($at->copy()->addHour(), fn () => $this->assignments->assign($vpn, $this->manager, $this->technician1, 'Mohon dicek hari ini, pengguna WFH.'));
        $this->at($at->copy()->addHours(2), fn () => $this->handling->startHandling($vpn->refresh(), $this->technician1));
        $this->at($at->copy()->addHours(3), fn () => $this->comments->addPublicComment($vpn->refresh(), $this->technician1, 'Bisa dicoba ulang setelah restart laptop? Saya sedang cek konfigurasi akun.'));
        $this->at($at->copy()->addHours(4), fn () => $this->comments->addInternalNote($vpn->refresh(), $this->technician1, 'Sertifikat VPN pengguna kedaluwarsa; perlu terbitkan ulang.'));
        $this->at($at->copy()->addHours(5), fn () => $this->comments->addPublicComment($vpn->refresh(), $this->employee1, 'Sudah restart, masih gagal.'));

        $at = $base->copy()->subDay()->setTime(11, 20);
        $email = $this->create($at, $this->employee2, 'Software', 'medium', 'Email tidak sinkron di ponsel', 'Email baru tidak muncul di aplikasi email ponsel sejak kemarin.');
        $this->at($at->copy()->addMinutes(30), fn () => $this->assignments->assign($email, $this->manager, $this->technician2));
        $this->at($at->copy()->addHours(2), fn () => $this->handling->startHandling($email->refresh(), $this->technician2));

        // ---------- Ganti Technician (in_progress -> assigned ke Technician baru) ----------
        $at = $base->copy()->subDays(2)->setTime(15, 10);
        $monitor = $this->create($at, $this->employee1, 'Hardware', 'medium', 'Monitor berkedip-kedip', 'Layar monitor kedua berkedip setiap beberapa detik.');
        $this->at($at->copy()->addMinutes(20), fn () => $this->assignments->assign($monitor, $this->manager, $this->technician1));
        $this->at($at->copy()->addHour(), fn () => $this->handling->startHandling($monitor->refresh(), $this->technician1));
        $this->at($at->copy()->addHours(20), fn () => $this->assignments->assign($monitor->refresh(), $this->manager, $this->technician2, 'Technician 1 sedang cuti; dialihkan ke Technician 2.'));

        // ---------- Assigned ----------
        $at = $base->copy()->subHours(6);
        $printer = $this->create($at, $this->employee2, 'Hardware', 'high', 'Printer lantai 2 macet', 'Kertas sering tersangkut dan lampu error menyala.');
        $this->at($at->copy()->addMinutes(45), fn () => $this->assignments->assign($printer, $this->manager, $this->technician1));

        $at = $base->copy()->subHours(4);
        $office = $this->create($at, $this->employee1, 'Software', 'low', 'Instal ulang Microsoft Office', 'Office meminta aktivasi ulang setelah ganti laptop.');
        $this->at($at->copy()->addMinutes(30), fn () => $this->assignments->assign($office, $this->manager, $this->technician2));

        // ---------- Open (antrean Perlu penugasan) ----------
        $this->create($base->copy()->subMinutes(30), $this->employee1, 'Hardware', 'critical', self::MARKER_TITLE,
            'Laptop mati total setelah update sistem semalam; lampu indikator tidak menyala.');
        $this->create($base->copy()->subHours(2), $this->employee2, 'Account & Access', 'medium', 'Permintaan akses folder Finance',
            'Butuh akses baca ke folder bersama Finance untuk laporan bulanan.');
        $this->create($base->copy()->subDay()->setTime(16, 45), $this->employee1, 'Network', 'high', 'Wi-Fi ruang rapat lantai 3 putus-putus',
            'Koneksi Wi-Fi terputus setiap 5-10 menit saat rapat online.');
    }

    /**
     * Tiket lengkap sampai resolved: dibuat -> ditugaskan (+1 jam) -> dimulai (+2 jam) -> komentar -> selesai.
     */
    private function resolvedTicket(Carbon $at, User $reporter, User $technician, string $category, string $priority,
        string $title, string $description, int $hoursToResolve, string $resolution): void
    {
        $ticket = $this->create($at, $reporter, $category, $priority, $title, $description);
        $this->at($at->copy()->addHour(), fn () => $this->assignments->assign($ticket, $this->manager, $technician));
        $this->at($at->copy()->addHours(2), fn () => $this->handling->startHandling($ticket->refresh(), $technician));
        $this->at($at->copy()->addHours(2)->addMinutes(15), fn () => $this->comments->addPublicComment($ticket->refresh(), $technician, 'Sedang saya tangani, mohon ditunggu.'));
        $this->at($at->copy()->addHours(max(3, $hoursToResolve)), fn () => $this->handling->resolve($ticket->refresh(), $technician, $resolution));
    }

    private function create(Carbon $at, User $reporter, string $category, string $priority, string $title, string $description): Ticket
    {
        return $this->at($at, fn () => $this->tickets->create($reporter, [
            'title' => $title,
            'description' => $description,
            'category_id' => $this->categories[$category] ?? throw new RuntimeException("Kategori {$category} tidak ditemukan; jalankan CategorySeeder."),
            'priority' => $priority,
        ]));
    }

    /**
     * Jalankan satu langkah seolah-olah terjadi pada waktu $at.
     *
     * @template T
     *
     * @param  callable(): T  $step
     * @return T
     */
    private function at(Carbon $at, callable $step): mixed
    {
        Carbon::setTestNow($at);

        return $step();
    }

    private function loadAccounts(): void
    {
        $find = function (?string $email): User {
            return User::query()->where('email', $email)->first()
                ?? throw new RuntimeException("Akun {$email} tidak ditemukan. Jalankan `php artisan db:seed` (APP_ENV=local) lebih dulu.");
        };

        $this->manager = $find(config('seed.manager.email'));
        $this->employee1 = $find('employee1@itservicedesk.test');
        $this->employee2 = $find('employee2@itservicedesk.test');
        $this->technician1 = $find('technician1@itservicedesk.test');
        $this->technician2 = $find('technician2@itservicedesk.test');

        $this->categories = Category::query()->pluck('id', 'name')->all();
    }
}
