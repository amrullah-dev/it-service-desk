<?php

declare(strict_types=1);

namespace App\Tools;

use App\Auth\CurrentUser;
use App\Laravel\LaravelApiClient;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Builder;

/**
 * Mendaftarkan TEPAT sembilan MCP tool, tiga per role, sesuai keputusan proyek.
 *
 * Hanya tool milik role pengguna terverifikasi yang didaftarkan (keputusan Task 12), jadi
 * tools/list Employee hanya berisi tiga tool Employee, dst. Role berasal dari Laravel (/auth/me).
 * Laravel tetap menolak dengan 403 bila suatu tool dipanggil oleh role yang salah.
 */
final class ToolRegistry
{
    /** Nama tool per role; dipakai juga oleh pengujian untuk memastikan jumlahnya tetap sembilan. */
    public const TOOLS = [
        'employee' => ['buat_tiket', 'daftar_tiket_saya', 'kelola_tiket_saya'],
        'technician' => ['daftar_tiket_teknisi', 'update_penanganan_tiket', 'selesaikan_tiket'],
        'manager' => ['monitoring_tiket', 'kelola_penugasan_tiket', 'laporan_service_desk'],
    ];

    public function __construct(
        private readonly LaravelApiClient $api,
        private readonly CurrentUser $currentUser,
    ) {
    }

    public function register(Builder $builder, string $role): void
    {
        match ($role) {
            'employee' => $this->registerEmployee($builder, new EmployeeTools($this->api, $this->currentUser)),
            'technician' => $this->registerTechnician($builder, new TechnicianTools($this->api, $this->currentUser)),
            'manager' => $this->registerManager($builder, new ManagerTools($this->api, $this->currentUser)),
            default => null, // role tidak dikenal: tidak ada tool
        };
    }

    private function registerEmployee(Builder $builder, EmployeeTools $tools): void
    {
        $builder->addTool(
            [$tools, 'createTicket'],
            name: 'buat_tiket',
            title: 'Buat tiket',
            description: 'Membuat tiket masalah IT baru atas nama pengguna yang login. Tiket baru berstatus open dan menunggu penugasan Manager.',
            annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
            inputSchema: self::object([
                'title' => self::string('Judul singkat masalah (maks. 150 karakter).', maxLength: 150),
                'description' => self::string('Penjelasan masalah secara lengkap (maks. 5000 karakter).', maxLength: 5000),
                'category' => self::string('Nama kategori aktif (misalnya Hardware, Software, Network, Account & Access) atau ID-nya.'),
                'priority' => self::enum(ToolSupport::PRIORITIES, 'Prioritas tiket.'),
            ], ['title', 'description', 'category', 'priority']),
        );

        $builder->addTool(
            [$tools, 'listMyTickets'],
            name: 'daftar_tiket_saya',
            title: 'Daftar tiket saya',
            description: 'Menampilkan tiket milik pengguna yang login, bisa difilter status. Isi ticket_id untuk melihat detail satu tiket beserta komentar publik dan riwayatnya.',
            annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
            inputSchema: self::object([
                'ticket_id' => self::integer('ID tiket untuk melihat detailnya (opsional).'),
                'status' => self::enum(ToolSupport::STATUSES, 'Filter status (opsional).'),
                ...self::pagination(),
            ]),
        );

        $builder->addTool(
            [$tools, 'manageMyTicket'],
            name: 'kelola_tiket_saya',
            title: 'Kelola tiket saya',
            description: 'Mengubah (action update) atau membatalkan (action cancel) tiket milik pengguna. Hanya bisa selama tiket masih berstatus open. Untuk update, field yang tidak diisi tetap seperti semula.',
            annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
            inputSchema: self::object([
                'ticket_id' => self::integer('ID tiket yang dikelola.'),
                'action' => self::enum(['update', 'cancel'], 'update untuk mengubah, cancel untuk membatalkan.'),
                'title' => self::string('Judul baru (opsional, hanya untuk update).', maxLength: 150),
                'description' => self::string('Deskripsi baru (opsional, hanya untuk update).', maxLength: 5000),
                'category' => self::string('Nama atau ID kategori baru (opsional, hanya untuk update).'),
                'priority' => self::enum(ToolSupport::PRIORITIES, 'Prioritas baru (opsional, hanya untuk update).'),
            ], ['ticket_id', 'action']),
        );
    }

    private function registerTechnician(Builder $builder, TechnicianTools $tools): void
    {
        $builder->addTool(
            [$tools, 'listAssignedTickets'],
            name: 'daftar_tiket_teknisi',
            title: 'Daftar tiket teknisi',
            description: 'Menampilkan tiket yang sedang ditugaskan kepada Technician yang login, bisa difilter status. Isi ticket_id untuk detail satu tiket termasuk catatan internal.',
            annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
            inputSchema: self::object([
                'ticket_id' => self::integer('ID tiket untuk melihat detailnya (opsional).'),
                'status' => self::enum(ToolSupport::STATUSES, 'Filter status (opsional).'),
                ...self::pagination(),
            ]),
        );

        $builder->addTool(
            [$tools, 'updateHandling'],
            name: 'update_penanganan_tiket',
            title: 'Update penanganan tiket',
            description: 'Action start memulai penanganan (status assigned menjadi in_progress). Action note menambah catatan internal progres yang tidak terlihat oleh pelapor.',
            annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
            inputSchema: self::object([
                'ticket_id' => self::integer('ID tiket yang ditangani.'),
                'action' => self::enum(['start', 'note'], 'start untuk memulai penanganan, note untuk menambah catatan internal.'),
                'note' => self::string('Isi catatan internal (wajib untuk action note, maks. 2000 karakter).', maxLength: 2000),
            ], ['ticket_id', 'action']),
        );

        $builder->addTool(
            [$tools, 'resolveTicket'],
            name: 'selesaikan_tiket',
            title: 'Selesaikan tiket',
            description: 'Menyelesaikan tiket yang sedang in_progress dengan catatan penyelesaian (penyebab dan solusi). Catatan ini terlihat oleh pelapor. Status menjadi resolved dan tidak bisa dibuka lagi.',
            annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false),
            inputSchema: self::object([
                'ticket_id' => self::integer('ID tiket yang diselesaikan.'),
                'resolution_note' => self::string('Catatan penyelesaian (maks. 5000 karakter).', maxLength: 5000),
            ], ['ticket_id', 'resolution_note']),
        );
    }

    private function registerManager(Builder $builder, ManagerTools $tools): void
    {
        $builder->addTool(
            [$tools, 'monitorTickets'],
            name: 'monitoring_tiket',
            title: 'Monitoring tiket',
            description: 'Memantau seluruh tiket dengan pencarian dan filter. Isi ticket_id untuk detail satu tiket termasuk catatan internal dan riwayat penugasan.',
            annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
            inputSchema: self::object([
                'ticket_id' => self::integer('ID tiket untuk melihat detailnya (opsional).'),
                'q' => self::string('Cari di nomor tiket, judul, atau nama pelapor (opsional).', maxLength: 100),
                'status' => self::enum(ToolSupport::STATUSES, 'Filter status (opsional).'),
                'priority' => self::enum(ToolSupport::PRIORITIES, 'Filter prioritas (opsional).'),
                'category_id' => self::integer('Filter ID kategori (opsional).'),
                'technician' => self::string('Filter Technician: ID Technician, atau "none" untuk tiket yang belum ditugaskan (opsional).'),
                ...self::pagination(),
            ]),
        );

        $builder->addTool(
            [$tools, 'manageAssignment'],
            name: 'kelola_penugasan_tiket',
            title: 'Kelola penugasan tiket',
            description: 'Action list_technicians menampilkan Technician aktif beserta jumlah tiket aktifnya. Action assign menugaskan atau mengganti Technician pada tiket; note wajib saat mengganti Technician.',
            annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
            inputSchema: self::object([
                'action' => self::enum(['assign', 'list_technicians'], 'assign untuk menugaskan, list_technicians untuk melihat Technician aktif.'),
                'ticket_id' => self::integer('ID tiket (wajib untuk assign).'),
                'technician_id' => self::integer('ID Technician tujuan (wajib untuk assign).'),
                'note' => self::string('Catatan penugasan; wajib saat mengganti Technician (maks. 255 karakter).', maxLength: 255),
            ], ['action']),
        );

        $builder->addTool(
            [$tools, 'serviceDeskReport'],
            name: 'laporan_service_desk',
            title: 'Laporan service desk',
            description: 'Ringkasan tiket per status, prioritas, dan kategori serta performa Technician dalam rentang tanggal. Tanpa tanggal, memakai 30 hari terakhir.',
            annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
            inputSchema: self::object([
                'from' => self::string('Tanggal awal, format YYYY-MM-DD (opsional).', pattern: '^\d{4}-\d{2}-\d{2}$'),
                'to' => self::string('Tanggal akhir, format YYYY-MM-DD (opsional).', pattern: '^\d{4}-\d{2}-\d{2}$'),
            ]),
        );
    }

    // ------------------------------------------------------------------
    // Helper JSON Schema
    // ------------------------------------------------------------------

    /**
     * @param array<string, array<string, mixed>> $properties
     * @param list<string>                        $required
     *
     * @return array<string, mixed>
     */
    private static function object(array $properties, array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false];
        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private static function string(string $description, ?int $maxLength = null, ?string $pattern = null): array
    {
        return array_filter([
            'type' => 'string',
            'description' => $description,
            'maxLength' => $maxLength,
            'pattern' => $pattern,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private static function integer(string $description, int $minimum = 1, ?int $maximum = null): array
    {
        return array_filter([
            'type' => 'integer',
            'description' => $description,
            'minimum' => $minimum,
            'maximum' => $maximum,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param list<string> $values
     *
     * @return array<string, mixed>
     */
    private static function enum(array $values, string $description): array
    {
        return ['type' => 'string', 'enum' => $values, 'description' => $description];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function pagination(): array
    {
        return [
            'page' => self::integer('Nomor halaman (opsional, mulai 1).'),
            'per_page' => self::integer('Jumlah per halaman (opsional, bawaan 15, maks. 50).', maximum: 50),
        ];
    }
}
