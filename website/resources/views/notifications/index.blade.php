{{-- Semua notifikasi milik pengguna yang login (semua role) --}}
@extends('layouts.app')

@section('title', 'Notifikasi')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Notifikasi</h1>
            <p class="page-subtitle">Kabar terbaru tentang tiket yang terkait dengan Anda.</p>
        </div>

        @if ($notifications->isNotEmpty())
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button type="submit" class="btn-secondary">Tandai semua dibaca</button>
            </form>
        @endif
    </div>

    <section class="panel">
        <ul class="notif-page-list">
            @forelse ($notifications as $notification)
                <li>
                    {{-- POST: tandai dibaca lalu diarahkan ke halaman tiket --}}
                    <form method="POST" action="{{ route('notifications.read', $notification->id) }}" data-no-loading>
                        @csrf
                        <button type="submit" class="notif-item {{ $notification->read_at ? '' : 'is-unread' }}">
                            <span class="notif-dot" aria-hidden="true"></span>
                            <span class="notif-body">
                                <span class="notif-title">{{ $notification->data['title'] ?? 'Notifikasi' }}</span>
                                <span class="notif-message">{{ $notification->data['message'] ?? '' }}</span>
                                <span class="notif-time">{{ $notification->created_at->diffForHumans() }}</span>
                            </span>
                            @unless ($notification->read_at)
                                <span class="sr-only">(belum dibaca)</span>
                            @endunless
                        </button>
                    </form>
                </li>
            @empty
                <li class="notif-empty">Belum ada notifikasi.</li>
            @endforelse
        </ul>
    </section>

    <div>{{ $notifications->links() }}</div>
@endsection
