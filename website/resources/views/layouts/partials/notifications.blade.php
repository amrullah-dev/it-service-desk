{{--
    Lonceng notifikasi di top bar.
    Tanpa JavaScript: tautan ke halaman semua notifikasi.
    Dengan JavaScript (resources/js/notifications.js): panel dropdown, polling tiap 30 detik,
    dan toast untuk notifikasi baru.
--}}
<div class="notif" data-notifications
     data-user-id="{{ auth()->id() }}"
     data-feed-url="{{ route('notifications.feed') }}"
     data-read-all-url="{{ route('notifications.read-all') }}">
    <a href="{{ route('notifications.index') }}" class="notif-button" data-notif-toggle
       aria-haspopup="true" aria-expanded="false" aria-controls="notif-panel"
       aria-label="Notifikasi{{ $unreadCount ? ", {$unreadCount} belum dibaca" : '' }}">
        @include('layouts.partials.icon', ['name' => 'bell'])
        <span class="notif-badge" data-notif-badge @if (! $unreadCount) hidden @endif>{{ $unreadCount > 9 ? '9+' : $unreadCount }}</span>
    </a>

    <div class="notif-panel" id="notif-panel" data-notif-panel hidden>
        <div class="notif-panel-header">
            <p class="notif-panel-title">Notifikasi</p>
            <button type="button" class="btn-link text-xs" data-notif-read-all>Tandai semua dibaca</button>
        </div>
        <ul class="notif-list" data-notif-list>
            <li class="notif-empty">Memuat...</li>
        </ul>
        <a href="{{ route('notifications.index') }}" class="notif-panel-footer">Lihat semua notifikasi</a>
    </div>
</div>
