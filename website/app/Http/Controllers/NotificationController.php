<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

/**
 * Notifikasi lonceng milik pengguna yang sedang login (semua role).
 *
 * Semua query lewat $request->user()->notifications(), jadi pengguna hanya bisa
 * melihat dan menandai notifikasinya sendiri; id milik orang lain menghasilkan 404.
 */
class NotificationController extends Controller
{
    /** Jumlah notifikasi di panel lonceng */
    public const FEED_LIMIT = 10;

    public const PER_PAGE = 20;

    /**
     * Halaman semua notifikasi (juga dipakai jika JavaScript mati).
     */
    public function index(Request $request): View
    {
        return view('notifications.index', [
            'notifications' => $request->user()->notifications()->paginate(self::PER_PAGE),
        ]);
    }

    /**
     * Data panel lonceng untuk polling JavaScript (GET /notifications/feed).
     */
    public function feed(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => [
                'unread_count' => $user->unreadNotifications()->count(),
                'items' => $user->notifications()
                    ->limit(self::FEED_LIMIT)
                    ->get()
                    ->map(fn (DatabaseNotification $notification) => $this->present($notification))
                    ->values(),
            ],
        ]);
    }

    /**
     * Tandai satu notifikasi dibaca, lalu menuju halaman tiketnya.
     */
    public function read(Request $request, string $notification): JsonResponse|RedirectResponse
    {
        $item = $request->user()->notifications()->findOrFail($notification);
        $item->markAsRead();

        $url = $this->safeUrl($item->data['url'] ?? null);

        return $request->expectsJson()
            ? response()->json(['data' => ['url' => $url]])
            : redirect($url);
    }

    /**
     * Tandai semua notifikasi dibaca.
     */
    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson()
            ? response()->json(['data' => ['unread_count' => 0]])
            : back()->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(DatabaseNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'title' => $notification->data['title'] ?? 'Notifikasi',
            'message' => $notification->data['message'] ?? '',
            'ticket_number' => $notification->data['ticket_number'] ?? null,
            'read' => $notification->read_at !== null,
            'created_at' => $notification->created_at?->toIso8601String(),
            'time' => $notification->created_at?->diffForHumans(),
            'read_url' => route('notifications.read', $notification->id, absolute: false),
        ];
    }

    /**
     * Hanya path relatif di aplikasi ini (mencegah open redirect); selain itu ke halaman notifikasi.
     */
    private function safeUrl(mixed $url): string
    {
        return is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//')
            ? $url
            : route('notifications.index', absolute: false);
    }
}
