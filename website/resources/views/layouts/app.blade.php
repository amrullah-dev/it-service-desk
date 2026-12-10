{{-- Layout utama untuk pengguna yang sudah login: sidebar kiri 240px, top bar breadcrumb, konten --}}
@php
    $user = auth()->user();
    $roleLabel = ucfirst($user->role->value);

    // Inisial untuk avatar, misalnya "Rina Pratama" -> "RP"
    $initials = collect(explode(' ', trim($user->name)))
        ->filter()
        ->take(2)
        ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');

    // Jumlah awal untuk lonceng; selanjutnya diperbarui resources/js/notifications.js
    $unreadCount = $user->unreadNotifications()->count();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Token CSRF untuk request fetch() dari JavaScript (header X-CSRF-TOKEN) --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') — {{ config('app.name') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-body">
    <aside id="sidebar" class="sidebar">
        <div>
            <a href="{{ route('dashboard') }}" class="sidebar-brand">
                @include('layouts.partials.brand')
            </a>

            {{-- Menu sesuai role pengguna --}}
            @include('layouts.partials.nav')
        </div>

        {{-- Data pengguna dari session yang terautentikasi; {{ }} otomatis meng-escape HTML --}}
        <div class="sidebar-user">
            <div class="sidebar-user-info">
                <span class="avatar" aria-hidden="true">{{ $initials }}</span>
                <div class="min-w-0">
                    <p class="sidebar-user-name">{{ $user->name }}</p>
                    <p class="sidebar-user-role">{{ $roleLabel }}</p>
                </div>
            </div>

            {{-- Logout wajib POST + token CSRF, bukan link GET --}}
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="icon-button" aria-label="Keluar" title="Keluar">
                    @include('layouts.partials.icon', ['name' => 'logout'])
                </button>
            </form>
        </div>
    </aside>

    {{-- Latar gelap saat sidebar terbuka di layar kecil; klik untuk menutup --}}
    <div class="sidebar-backdrop" data-sidebar-close></div>

    <div class="app-shell">
        <header class="topbar">
            <div class="topbar-left">
                {{-- Tombol membuka sidebar di layar kecil (resources/js/sidebar.js) --}}
                <button type="button" class="topbar-menu" data-sidebar-toggle
                        aria-controls="sidebar" aria-expanded="false" aria-label="Buka menu">
                    @include('layouts.partials.icon', ['name' => 'menu'])
                </button>

                <nav class="breadcrumb" aria-label="Breadcrumb">
                    <span class="breadcrumb-root">{{ $roleLabel }}</span>
                    @include('layouts.partials.icon', ['name' => 'chevron-right'])
                    <span class="breadcrumb-current">@yield('breadcrumb', View::yieldContent('title'))</span>
                </nav>
            </div>

            <div class="topbar-right">
                @include('layouts.partials.notifications', ['unreadCount' => $unreadCount])

                <div class="topbar-user">
                    <span class="avatar" aria-hidden="true">{{ $initials }}</span>
                    <span class="topbar-user-name">{{ $user->name }}</span>
                </div>
            </div>
        </header>

        <main class="app-main">
            {{-- Pesan sukses/gagal dari redirect()->with(...) tampil sebagai toast --}}
            @include('layouts.partials.toasts')

            @yield('content')
        </main>
    </div>
</body>
</html>
