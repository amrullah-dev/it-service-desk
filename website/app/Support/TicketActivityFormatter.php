<?php

namespace App\Support;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\TicketActivity;
use App\Services\TicketActivityLogger;
use Illuminate\Support\Str;

/**
 * Mengubah satu baris activity log menjadi teks yang mudah dibaca di riwayat tiket.
 *
 * Hasil describe():
 * - summary : kalimat setelah nama pelaku, misalnya "menugaskan tiket ke Dimas"
 * - changes : daftar [label, nilai lama, nilai baru] untuk ditampilkan "lama → baru"
 * - note    : catatan penugasan (hanya jika $showNotes = true)
 *
 * Logika tampilan dipisah dari Blade agar view tetap sederhana dan bisa diuji.
 */
class TicketActivityFormatter
{
    // Batas panjang nilai teks (misalnya judul) agar riwayat tetap ringkas
    private const VALUE_LIMIT = 60;

    /** @var array<int, string>|null nama kategori per id, dimuat sekali per request */
    private ?array $categoryNames = null;

    /**
     * @return array{summary: string, changes: list<array{0: string, 1: string, 2: string}>, note: string|null}
     */
    public function describe(TicketActivity $activity, bool $showNotes): array
    {
        $old = $activity->old_values ?? [];
        $new = $activity->new_values ?? [];

        $summary = match ($activity->action) {
            TicketActivityLogger::CREATED => 'membuat tiket',
            TicketActivityLogger::UPDATED => 'mengubah tiket',
            TicketActivityLogger::CANCELLED => 'membatalkan tiket',
            TicketActivityLogger::STARTED => 'memulai penanganan',
            TicketActivityLogger::RESOLVED => 'menyelesaikan tiket',
            TicketActivityLogger::ASSIGNED => 'menugaskan tiket ke '.($new['technician_name'] ?? 'Technician'),
            TicketActivityLogger::REASSIGNED => 'mengganti Technician',
            TicketActivityLogger::PRIORITY_CHANGED => 'mengubah prioritas',
            default => $activity->action,
        };

        $changes = [];

        if ($activity->action === TicketActivityLogger::REASSIGNED) {
            $changes[] = ['Technician', $old['technician_name'] ?? '-', $new['technician_name'] ?? '-'];
        }

        // Saat tiket dibuat, nilai awal tidak ditampilkan sebagai perubahan
        if ($activity->action !== TicketActivityLogger::CREATED) {
            foreach (['status', 'priority', 'title', 'category_id', 'has_attachment'] as $field) {
                if (array_key_exists($field, $new) && ($old[$field] ?? null) !== $new[$field]) {
                    $changes[] = [
                        $this->fieldLabel($field),
                        $this->formatValue($field, $old[$field] ?? null),
                        $this->formatValue($field, $new[$field]),
                    ];
                }
            }

            // Isi deskripsi bisa panjang: cukup tandai bahwa deskripsi berubah
            if (array_key_exists('description', $new)) {
                $changes[] = ['Deskripsi', 'versi lama', 'diperbarui'];
            }
        }

        $note = $showNotes && ! empty($new['note']) ? (string) $new['note'] : null;

        return ['summary' => $summary, 'changes' => $changes, 'note' => $note];
    }

    private function fieldLabel(string $field): string
    {
        return match ($field) {
            'status' => 'Status',
            'priority' => 'Prioritas',
            'title' => 'Judul',
            'category_id' => 'Kategori',
            'has_attachment' => 'Lampiran',
            default => $field,
        };
    }

    private function formatValue(string $field, mixed $value): string
    {
        if ($value === null) {
            return '-';
        }

        return match ($field) {
            'status' => TicketStatus::tryFrom((string) $value)?->label() ?? (string) $value,
            'priority' => TicketPriority::tryFrom((string) $value)?->label() ?? (string) $value,
            'category_id' => $this->categoryName((int) $value),
            'has_attachment' => $value ? 'ada' : 'tidak ada',
            default => Str::limit((string) $value, self::VALUE_LIMIT),
        };
    }

    private function categoryName(int $id): string
    {
        $this->categoryNames ??= Category::query()->pluck('name', 'id')->all();

        return $this->categoryNames[$id] ?? "#{$id}";
    }
}
