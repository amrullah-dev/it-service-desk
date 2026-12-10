<?php

declare(strict_types=1);

/**
 * Uji integrasi MCP Server terhadap Laravel dan MCP Server yang SEDANG BERJALAN (Task 13).
 *
 * Yang diuji lewat protokol MCP sungguhan (Streamable HTTP):
 * - autentikasi: tanpa token, token salah, token kedaluwarsa, token setelah logout, akun nonaktif;
 * - identitas: argumen identitas palsu ditolak, session tidak bisa dipakai pengguna lain,
 *   tools/list sesuai role, tiket orang lain tidak bisa disentuh;
 * - alur lengkap sembilan tool: buat -> ubah -> tugaskan -> mulai -> catatan internal -> selesai -> batal;
 * - kebocoran: catatan internal tidak sampai ke Employee, log tidak memuat token/isi tiket.
 *
 * Akun uji e2e-mcp-*@itservicedesk.test dibuat sementara dengan password acak, tokennya dibuat
 * langsung lewat Laravel (tidak pernah dicetak), lalu dicabut dan akunnya di-soft-delete di akhir.
 * Tiket uji tetap tersimpan sebagai riwayat di database Laravel yang dikonfigurasi.
 *
 * Jalankan dari folder mcp-server (Laravel di 8001 dan MCP di 8100 harus hidup):
 *   php tests/Integration/mcp_e2e.php ../website http://127.0.0.1:8100/
 */

use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use GuzzleHttp\Client;
use Illuminate\Support\Str;

[$script, $websitePath, $mcpUrl] = $argv + [null, null, null];
if ($websitePath === null || $mcpUrl === null) {
    fwrite(STDERR, "Pemakaian: php tests/Integration/mcp_e2e.php <path-website> <url-mcp>\n");
    exit(2);
}

require realpath($websitePath).'/vendor/autoload.php';
$laravel = require realpath($websitePath).'/bootstrap/app.php';
$laravel->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
require __DIR__.'/McpHttpClient.php';

$results = ['ok' => 0, 'fail' => 0];
$check = function (string $id, string $desc, bool $pass, string $detail = '') use (&$results): void {
    $results[$pass ? 'ok' : 'fail']++;
    printf("%s %-4s %s%s\n", $pass ? 'OK   ' : 'GAGAL', $id, $desc, $detail !== '' ? " [{$detail}]" : '');
};

$tag = Str::upper(Str::random(5));
$description = "Printer lantai 3 macet total {$tag}";
$internalNote = "CATATAN-INTERNAL-MCP-{$tag}";
// URL REST API Laravel yang sama dengan yang dipakai MCP Server (LARAVEL_API_URL di mcp-server/.env)
$envFile = dirname(__DIR__, 2).'/.env';
preg_match('/^LARAVEL_API_URL=(.+)$/m', is_file($envFile) ? (string) file_get_contents($envFile) : '', $match);
$apiUrl = rtrim(trim($match[1] ?? 'http://127.0.0.1:8001/api/v1', " \t\r\"'"), '/');

// ---------- Akun uji sementara ----------
$accounts = [
    'emp' => ['e2e-mcp-employee@itservicedesk.test', 'E2E MCP Employee', UserRole::Employee],
    'emp2' => ['e2e-mcp-employee2@itservicedesk.test', 'E2E MCP Employee 2', UserRole::Employee],
    'tech' => ['e2e-mcp-technician@itservicedesk.test', 'E2E MCP Technician', UserRole::Technician],
    'mgr' => ['e2e-mcp-manager@itservicedesk.test', 'E2E MCP Manager', UserRole::Manager],
];
$users = [];
$tokens = [];
foreach ($accounts as $key => [$email, $name, $role]) {
    $user = User::withTrashed()->updateOrCreate(['email' => $email], ['name' => $name, 'role' => $role, 'is_active' => true, 'password' => Str::password(24)]);
    if ($user->trashed()) {
        $user->restore();
    }
    $users[$key] = $user;
    $tokens[$key] = $user->createToken('mcp-e2e', ['*'], now()->addMinutes(15))->plainTextToken;
}

try {
    $http = new Client(['http_errors' => false, 'timeout' => 30]);
    $init = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
        'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass(), 'clientInfo' => ['name' => 'e2e', 'version' => '1'],
    ]]);
    $raw = fn (?string $token) => $http->post($mcpUrl, ['headers' => array_filter([
        'Accept' => 'application/json, text/event-stream', 'Content-Type' => 'application/json',
        'Authorization' => $token !== null ? "Bearer {$token}" : null,
    ]), 'body' => $init]);

    // ===== A. Autentikasi =====
    $r = $raw(null);
    $check('A1', 'Tanpa token: 401 + tantangan Bearer (tanpa iklan OAuth)', $r->getStatusCode() === 401
        && str_starts_with($r->getHeaderLine('WWW-Authenticate'), 'Bearer ') && ! str_contains($r->getHeaderLine('WWW-Authenticate'), 'resource_metadata'), (string) $r->getStatusCode());

    $r = $raw('1|token-salah-'.Str::random(20));
    $check('A2', 'Token salah: 401 invalid_token', $r->getStatusCode() === 401 && str_contains($r->getHeaderLine('WWW-Authenticate'), 'invalid_token'), (string) $r->getStatusCode());

    $expired = $users['emp']->createToken('mcp-e2e-expired', ['*'], now()->subMinute())->plainTextToken;
    $r = $raw($expired);
    $check('A3', 'Token kedaluwarsa: 401', $r->getStatusCode() === 401, (string) $r->getStatusCode());

    $loggedOut = $users['emp']->createToken('mcp-e2e-logout', ['*'], now()->addMinutes(15))->plainTextToken;
    $logout = $http->post("{$apiUrl}/auth/logout",['headers' => ['Accept' => 'application/json', 'Authorization' => "Bearer {$loggedOut}"]]);
    $r = $raw($loggedOut);
    $check('A4', 'Token setelah logout: 401', $logout->getStatusCode() === 200 && $r->getStatusCode() === 401, "logout {$logout->getStatusCode()}, MCP {$r->getStatusCode()}");

    $meta = $http->get(rtrim($mcpUrl, '/').'/.well-known/oauth-protected-resource');
    $check('A5', 'Tidak ada metadata OAuth (404), connector memakai Bearer/API key', $meta->getStatusCode() === 404, (string) $meta->getStatusCode());

    // ===== B. Identitas =====
    $emp = new McpHttpClient($mcpUrl, $tokens['emp']);
    $emp2 = new McpHttpClient($mcpUrl, $tokens['emp2']);
    $tech = new McpHttpClient($mcpUrl, $tokens['tech']);
    $mgr = new McpHttpClient($mcpUrl, $tokens['mgr']);

    $check('B1', 'tools/list Employee', $emp->toolNames() === ['buat_tiket', 'daftar_tiket_saya', 'kelola_tiket_saya']);
    $check('B1', 'tools/list Technician', $tech->toolNames() === ['daftar_tiket_teknisi', 'update_penanganan_tiket', 'selesaikan_tiket']);
    $check('B1', 'tools/list Manager', $mgr->toolNames() === ['monitoring_tiket', 'kelola_penugasan_tiket', 'laporan_service_desk']);

    $r = $emp->call('daftar_tiket_saya', ['user_id' => $users['emp2']->id, 'role' => 'manager']);
    $check('B2', 'Argumen identitas palsu (user_id, role) ditolak', $r['isError'], Str::limit($r['text'], 70));

    $r = $emp->call('monitoring_tiket');
    $check('B3', 'Employee memanggil tool Manager: tidak tersedia', $r['isError'], Str::limit($r['text'], 50));

    $r = $tech->withSession($emp->session())->rawCall('tools/list');
    $check('B4', 'Session Employee dipakai Technician: 404', $r === 404, (string) $r);

    // ===== C. Alur sembilan tool =====
    $r = $emp->call('buat_tiket', ['title' => "MCP E2E {$tag}", 'description' => $description, 'category' => 'hardware', 'priority' => 'high']);
    $tid = $r['data']['ticket']['id'] ?? null;
    $check('C1', 'buat_tiket (nama kategori): open', ! $r['isError'] && $tid !== null && ($r['data']['ticket']['status'] ?? '') === 'open', $r['isError'] ? $r['text'] : '');

    $r = $emp->call('daftar_tiket_saya', ['status' => 'open']);
    $check('C2', 'daftar_tiket_saya memuat tiket baru', ! $r['isError'] && in_array($tid, array_column($r['data']['tickets'] ?? [], 'id'), true));

    $r = $emp->call('kelola_tiket_saya', ['ticket_id' => $tid, 'action' => 'update', 'priority' => 'critical']);
    $ticket = Ticket::find($tid);
    $check('C3', 'kelola_tiket_saya update sebagian', ! $r['isError'] && $ticket->priority->value === 'critical' && $ticket->description === $description);

    $other = $emp2->call('buat_tiket', ['title' => "MCP E2E lain {$tag}", 'description' => 'Milik employee 2', 'category' => 'Software', 'priority' => 'low']);
    $otherId = $other['data']['ticket']['id'] ?? 0;
    $r = $emp->call('kelola_tiket_saya', ['ticket_id' => $otherId, 'action' => 'cancel']);
    $check('C4', 'Tiket milik pengguna lain: [404]', $r['isError'] && str_starts_with($r['text'], '[404]'), Str::limit($r['text'], 40));

    $r = $mgr->call('kelola_penugasan_tiket', ['action' => 'list_technicians']);
    $check('C5', 'list_technicians memuat Technician uji', ! $r['isError'] && in_array($users['tech']->id, array_column($r['data']['technicians'] ?? [], 'id'), true));

    $r = $mgr->call('kelola_penugasan_tiket', ['action' => 'assign', 'ticket_id' => $tid, 'technician_id' => $users['tech']->id, 'note' => 'Prioritaskan']);
    $check('C6', 'assign: assigned', ! $r['isError'] && ($r['data']['ticket']['status'] ?? '') === 'assigned', $r['isError'] ? $r['text'] : '');

    $r = $mgr->call('monitoring_tiket', ['ticket_id' => $tid]);
    $check('C7', 'monitoring_tiket detail dengan riwayat penugasan', ! $r['isError'] && count($r['data']['ticket']['assignments'] ?? []) === 1);

    $r = $tech->call('selesaikan_tiket', ['ticket_id' => $tid, 'resolution_note' => 'Terlalu cepat']);
    $check('C8', 'Resolve sebelum mulai: [403]', $r['isError'] && str_starts_with($r['text'], '[403]'), Str::limit($r['text'], 60));

    $r = $tech->call('update_penanganan_tiket', ['ticket_id' => $tid, 'action' => 'start']);
    $check('C9', 'start: in_progress', ! $r['isError'] && ($r['data']['ticket']['status'] ?? '') === 'in_progress');

    $r = $tech->call('update_penanganan_tiket', ['ticket_id' => $tid, 'action' => 'note', 'note' => $internalNote]);
    $check('C10', 'note: catatan internal', ! $r['isError'] && ($r['data']['note']['is_internal'] ?? null) === true);

    $r = $tech->call('daftar_tiket_teknisi', ['ticket_id' => $tid]);
    $check('C11', 'Technician melihat catatan internal', ! $r['isError'] && str_contains(json_encode($r['data']), $internalNote));

    $r = $emp->call('daftar_tiket_saya', ['ticket_id' => $tid]);
    $check('C12', 'Employee TIDAK melihat catatan internal', ! $r['isError'] && ! str_contains(json_encode($r['data']), $internalNote));

    $r = $tech->call('selesaikan_tiket', ['ticket_id' => $tid, 'resolution_note' => 'Roller diganti lewat MCP.']);
    $check('C13', 'selesaikan_tiket: resolved', ! $r['isError'] && ($r['data']['ticket']['status'] ?? '') === 'resolved');

    $r = $mgr->call('laporan_service_desk', ['from' => now()->subDays(7)->toDateString(), 'to' => now()->toDateString()]);
    $check('C14', 'laporan_service_desk', ! $r['isError'] && isset($r['data']['report']['total']));

    $r = $emp2->call('kelola_tiket_saya', ['ticket_id' => $otherId, 'action' => 'cancel']);
    $check('C15', 'kelola_tiket_saya cancel: cancelled', ! $r['isError'] && ($r['data']['ticket']['status'] ?? '') === 'cancelled');

    // ===== D. Akun dinonaktifkan di tengah session =====
    $users['mgr']->forceFill(['is_active' => false])->save();
    $r = $mgr->rawCall('tools/list');
    $check('D1', 'Manager dinonaktifkan: request berikutnya 401', $r === 401, (string) $r);
} finally {
    foreach ($users as $user) {
        $user->tokens()->delete();
        $user->forceFill(['is_active' => false])->save();
        $user->delete();
    }
}

// ===== E. Log =====
$log = @file_get_contents(dirname(__DIR__, 2).'/storage/logs/mcp.log') ?: '';
$leakedTokens = array_filter($tokens, fn (string $token): bool => str_contains($log, Str::after($token, '|')));
$check('E1', 'Log MCP tanpa token, isi tiket, maupun catatan internal', $leakedTokens === [] && ! str_contains($log, $description) && ! str_contains($log, $internalNote));

printf("\n%d OK, %d gagal\n", $results['ok'], $results['fail']);
exit($results['fail'] === 0 ? 0 : 1);
