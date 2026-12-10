<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Tools\ToolRegistry;
use Tests\Support\McpTestCase;

/**
 * Daftar tool dan pembatasan identitas (Task 13).
 *
 * Keputusan proyek: tepat sembilan tool, tiga per role, dan tools/list hanya menampilkan
 * tool milik role pengguna. Tidak ada argumen yang bisa dipakai AI untuk mengaku sebagai orang lain.
 */
final class ToolRegistryTest extends McpTestCase
{
    /** Argumen yang tidak boleh ada di tool mana pun: identitas selalu dari token. */
    private const IDENTITY_ARGUMENTS = ['role', 'user_id', 'reporter_id', 'token', 'email', 'as_user'];

    public function test_project_defines_exactly_nine_unique_tools(): void
    {
        $all = array_merge(...array_values(ToolRegistry::TOOLS));

        $this->assertCount(9, $all);
        $this->assertCount(9, array_unique($all));
        $this->assertSame(['employee', 'technician', 'manager'], array_keys(ToolRegistry::TOOLS));
        foreach (ToolRegistry::TOOLS as $tools) {
            $this->assertCount(3, $tools);
        }
    }

    public function test_each_role_only_sees_its_own_three_tools(): void
    {
        foreach (ToolRegistry::TOOLS as $role => $expected) {
            $this->laravel->me($role);
            $client = $this->clientAs($role);

            $this->assertSame($expected, $client->toolNames(), "tools/list untuk {$role}");
        }
    }

    public function test_unknown_role_gets_no_tools(): void
    {
        $this->laravel->me('auditor');
        $client = $this->clientAs('auditor');

        $this->assertSame([], $client->toolNames());
    }

    public function test_no_tool_accepts_identity_arguments_and_schemas_are_closed(): void
    {
        foreach (array_keys(ToolRegistry::TOOLS) as $role) {
            $this->laravel->me($role);
            foreach ($this->clientAs($role)->tools() as $tool) {
                $schema = $tool['inputSchema'];
                $properties = array_keys($schema['properties'] ?? []);

                $this->assertSame([], array_intersect($properties, self::IDENTITY_ARGUMENTS), "{$tool['name']} menerima argumen identitas");
                $this->assertFalse($schema['additionalProperties'] ?? true, "{$tool['name']} harus menolak argumen tambahan");
                $this->assertNotEmpty($tool['description'] ?? '', "{$tool['name']} perlu deskripsi");
            }
        }
    }

    public function test_injected_identity_argument_is_rejected_before_reaching_laravel(): void
    {
        $client = $this->clientAs('employee');
        $before = count($this->laravel->requests());

        // AI mencoba mengaku sebagai Manager / pengguna lain lewat argumen tambahan
        $rpc = $this->call($client, 'employee', 'daftar_tiket_saya', ['user_id' => 1, 'role' => 'manager']);

        $this->assertTrue(isset($rpc['error']) || self::isToolError($rpc), 'Argumen identitas harus ditolak.');
        // Hanya /auth/me yang dipanggil untuk request ini; endpoint tiket tidak pernah disentuh
        $after = array_slice($this->laravel->requests(), $before);
        $this->assertCount(1, $after);
        $this->assertSame('/api/v1/auth/me', $after[0]->getUri()->getPath());
    }

    public function test_tool_of_another_role_cannot_be_called(): void
    {
        $client = $this->clientAs('employee');

        $rpc = $this->call($client, 'employee', 'monitoring_tiket');

        $this->assertTrue(isset($rpc['error']) || self::isToolError($rpc));
        $this->assertStringContainsString('monitoring_tiket', self::text($rpc));
    }
}
