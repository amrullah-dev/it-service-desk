<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\McpTestCase;

/**
 * Pemetaan sembilan tool ke REST API Laravel dan penanganan error (Task 13).
 *
 * Laravel ditiru: test memeriksa endpoint, method, body, dan token yang dikirim MCP Server,
 * serta bagaimana respons Laravel diteruskan ke AI.
 */
final class ToolsTest extends McpTestCase
{
    private const CATEGORIES = [200, ['data' => [['id' => 1, 'name' => 'Hardware'], ['id' => 4, 'name' => 'Account & Access']], 'message' => 'ok']];

    private static function ticket(array $overrides = []): array
    {
        return array_merge([
            'id' => 10, 'ticket_number' => 'TKT-20261210-0001', 'title' => 'Printer macet', 'description' => 'Kertas nyangkut',
            'status' => 'open', 'priority' => 'medium', 'category' => ['id' => 1, 'name' => 'Hardware'],
        ], $overrides);
    }

    // ---------------- Employee ----------------

    public function test_buat_tiket_resolves_category_name_and_posts_to_employee_tickets(): void
    {
        $client = $this->clientAs('employee', '12|token-employee');

        $rpc = $this->call($client, 'employee', 'buat_tiket', [
            'title' => 'Printer macet', 'description' => 'Kertas nyangkut', 'category' => 'account & ACCESS', 'priority' => 'high',
        ], [self::CATEGORIES, [201, ['data' => self::ticket(), 'message' => 'Tiket dibuat.']]]);

        $this->assertFalse(self::isToolError($rpc), self::text($rpc));
        $this->assertSame(10, $rpc['result']['structuredContent']['ticket']['id']);

        $post = $this->laravel->last();
        $this->assertSame('POST', $post->getMethod());
        $this->assertSame('/api/v1/employee/tickets', $post->getUri()->getPath());
        $this->assertSame(['title' => 'Printer macet', 'description' => 'Kertas nyangkut', 'category_id' => 4, 'priority' => 'high'], self::jsonBody($post));
        $this->assertSame('Bearer token-employee', $post->getHeaderLine('Authorization'));
    }

    public function test_buat_tiket_with_unknown_category_lists_valid_choices_without_creating(): void
    {
        $client = $this->clientAs('employee');

        $rpc = $this->call($client, 'employee', 'buat_tiket', [
            'title' => 'x', 'description' => 'x', 'category' => 'Listrik', 'priority' => 'low',
        ], [self::CATEGORIES]);

        $this->assertTrue(self::isToolError($rpc));
        $this->assertStringContainsString('Hardware, Account & Access', self::text($rpc));
        $this->assertSame('/api/v1/categories/active', $this->laravel->last()->getUri()->getPath());
    }

    public function test_daftar_tiket_saya_passes_filters_or_fetches_detail(): void
    {
        $client = $this->clientAs('employee');

        $list = $this->call($client, 'employee', 'daftar_tiket_saya', ['status' => 'open', 'page' => 2],
            [[200, ['data' => [self::ticket()], 'meta' => ['total' => 16, 'current_page' => 2], 'message' => 'ok']]]);
        $this->assertSame('/api/v1/employee/tickets', $this->laravel->last()->getUri()->getPath());
        $this->assertSame('status=open&page=2', $this->laravel->last()->getUri()->getQuery());
        $this->assertSame(16, $list['result']['structuredContent']['meta']['total']);

        $this->call($client, 'employee', 'daftar_tiket_saya', ['ticket_id' => 10], [[200, ['data' => self::ticket(), 'message' => 'ok']]]);
        $this->assertSame('/api/v1/employee/tickets/10', $this->laravel->last()->getUri()->getPath());
    }

    public function test_kelola_tiket_saya_update_keeps_fields_that_were_not_given(): void
    {
        $client = $this->clientAs('employee');

        $this->call($client, 'employee', 'kelola_tiket_saya', ['ticket_id' => 10, 'action' => 'update', 'priority' => 'critical'], [
            [200, ['data' => self::ticket(), 'message' => 'ok']],
            [200, ['data' => self::ticket(['priority' => 'critical']), 'message' => 'Tiket diperbarui.']],
        ]);

        $put = $this->laravel->last();
        $this->assertSame('PUT', $put->getMethod());
        $this->assertSame('/api/v1/employee/tickets/10', $put->getUri()->getPath());
        $this->assertSame(['title' => 'Printer macet', 'description' => 'Kertas nyangkut', 'category_id' => 1, 'priority' => 'critical'], self::jsonBody($put));
    }

    public function test_kelola_tiket_saya_cancel_and_ownership_404_is_passed_through(): void
    {
        $client = $this->clientAs('employee');

        $this->call($client, 'employee', 'kelola_tiket_saya', ['ticket_id' => 10, 'action' => 'cancel'],
            [[200, ['data' => self::ticket(['status' => 'cancelled']), 'message' => 'Tiket dibatalkan.']]]);
        $this->assertSame('/api/v1/employee/tickets/10/cancel', $this->laravel->last()->getUri()->getPath());

        $rpc = $this->call($client, 'employee', 'kelola_tiket_saya', ['ticket_id' => 99, 'action' => 'cancel'],
            [[404, ['message' => 'Data tidak ditemukan.']]]);
        $this->assertTrue(self::isToolError($rpc));
        $this->assertSame('[404] Data tidak ditemukan.', self::text($rpc));
    }

    public function test_kelola_tiket_saya_update_without_fields_is_rejected_locally(): void
    {
        $client = $this->clientAs('employee');
        $before = count($this->laravel->requests());

        $rpc = $this->call($client, 'employee', 'kelola_tiket_saya', ['ticket_id' => 10, 'action' => 'update']);

        $this->assertTrue(self::isToolError($rpc));
        $this->assertCount(1, array_slice($this->laravel->requests(), $before), 'Hanya /auth/me; tidak ada PUT kosong.');
    }

    // ---------------- Technician ----------------

    public function test_technician_tools_map_to_handling_and_resolve_endpoints(): void
    {
        $client = $this->clientAs('technician');

        $this->call($client, 'technician', 'update_penanganan_tiket', ['ticket_id' => 10, 'action' => 'start'],
            [[200, ['data' => self::ticket(['status' => 'in_progress']), 'message' => 'ok']]]);
        $this->assertSame('PATCH', $this->laravel->last()->getMethod());
        $this->assertSame(['action' => 'start'], self::jsonBody($this->laravel->last()));

        $note = $this->call($client, 'technician', 'update_penanganan_tiket', ['ticket_id' => 10, 'action' => 'note', 'note' => 'Cek roller'],
            [[201, ['data' => ['id' => 3, 'is_internal' => true], 'message' => 'ok']]]);
        $this->assertSame(['action' => 'note', 'note' => 'Cek roller'], self::jsonBody($this->laravel->last()));
        $this->assertTrue($note['result']['structuredContent']['note']['is_internal']);

        $this->call($client, 'technician', 'selesaikan_tiket', ['ticket_id' => 10, 'resolution_note' => 'Roller diganti'],
            [[200, ['data' => self::ticket(['status' => 'resolved']), 'message' => 'ok']]]);
        $this->assertSame('/api/v1/technician/tickets/10/resolve', $this->laravel->last()->getUri()->getPath());
        $this->assertSame(['resolution_note' => 'Roller diganti'], self::jsonBody($this->laravel->last()));
    }

    public function test_status_based_403_and_validation_422_are_readable_for_the_ai(): void
    {
        $client = $this->clientAs('technician');

        $forbidden = $this->call($client, 'technician', 'selesaikan_tiket', ['ticket_id' => 10, 'resolution_note' => 'x'],
            [[403, ['message' => 'Tiket belum dimulai.']]]);
        $this->assertSame('[403] Tiket belum dimulai.', self::text($forbidden));

        $invalid = $this->call($client, 'technician', 'update_penanganan_tiket', ['ticket_id' => 10, 'action' => 'note'],
            [[422, ['message' => 'note wajib diisi.', 'errors' => ['note' => ['note wajib diisi saat action = note.']]]]]);
        $this->assertTrue(self::isToolError($invalid));
        $this->assertSame('[422] note wajib diisi. Detail: note: note wajib diisi saat action = note.', self::text($invalid));
    }

    // ---------------- Manager ----------------

    public function test_manager_tools_map_to_monitoring_assignment_and_report(): void
    {
        $client = $this->clientAs('manager');

        $this->call($client, 'manager', 'monitoring_tiket', ['q' => 'TKT-1', 'technician' => 'none', 'priority' => 'high'],
            [[200, ['data' => [], 'meta' => ['total' => 0], 'message' => 'ok']]]);
        $this->assertSame('/api/v1/manager/tickets', $this->laravel->last()->getUri()->getPath());
        parse_str($this->laravel->last()->getUri()->getQuery(), $query);
        $this->assertSame(['q' => 'TKT-1', 'priority' => 'high', 'technician' => 'none'], $query);

        $this->call($client, 'manager', 'kelola_penugasan_tiket', ['action' => 'list_technicians'],
            [[200, ['data' => [['id' => 3, 'name' => 'Teknisi', 'active_tickets_count' => 2]], 'message' => 'ok']]]);
        $this->assertSame('/api/v1/manager/technicians', $this->laravel->last()->getUri()->getPath());
        $this->assertSame('active=1', $this->laravel->last()->getUri()->getQuery());

        $this->call($client, 'manager', 'kelola_penugasan_tiket', ['action' => 'assign', 'ticket_id' => 10, 'technician_id' => 3, 'note' => 'Ganti'],
            [[200, ['data' => self::ticket(['status' => 'assigned']), 'message' => 'ok']]]);
        $this->assertSame('/api/v1/manager/tickets/10/assign', $this->laravel->last()->getUri()->getPath());
        $this->assertSame(['technician_id' => 3, 'note' => 'Ganti'], self::jsonBody($this->laravel->last()));

        $this->call($client, 'manager', 'laporan_service_desk', ['from' => '2026-12-01', 'to' => '2026-12-10'],
            [[200, ['data' => ['total' => 5], 'message' => 'ok']]]);
        $this->assertSame('from=2026-12-01&to=2026-12-10', $this->laravel->last()->getUri()->getQuery());
    }

    public function test_assign_without_ids_and_bad_date_format_are_rejected_before_laravel(): void
    {
        $client = $this->clientAs('manager');
        $before = count($this->laravel->requests());

        $assign = $this->call($client, 'manager', 'kelola_penugasan_tiket', ['action' => 'assign', 'ticket_id' => 10]);
        $this->assertTrue(self::isToolError($assign));
        $this->assertStringContainsString('list_technicians', self::text($assign));

        $report = $this->call($client, 'manager', 'laporan_service_desk', ['from' => '10-12-2026']);
        $this->assertTrue(isset($report['error']) || self::isToolError($report), 'Format tanggal salah harus ditolak schema.');

        // Hanya dua /auth/me (satu per request); tidak ada panggilan endpoint
        $after = array_map(fn ($r) => $r->getUri()->getPath(), array_slice($this->laravel->requests(), $before));
        $this->assertSame(['/api/v1/auth/me', '/api/v1/auth/me'], $after);
    }

    // ---------------- Gangguan ----------------

    public function test_laravel_down_during_tool_call_gives_safe_message(): void
    {
        $client = $this->clientAs('manager');
        $this->laravel->me('manager')->down();

        $rpc = $client->callTool('laporan_service_desk');

        $this->assertTrue(self::isToolError($rpc));
        $this->assertSame('Layanan IT Service Desk sedang tidak bisa dihubungi. Coba lagi beberapa saat lagi.', self::text($rpc));
    }
}
