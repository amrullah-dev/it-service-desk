{{-- Navigasi sidebar. Menu ditentukan dari role user yang login (di server). --}}
@php
    use App\Enums\UserRole;

    $role = auth()->user()->role;

    // Grup menu per role: [judul grup => daftar [label, route, pola route aktif, ikon]].
    // Pola bisa berupa array agar "Buat Tiket" dan "Tiket Saya" tidak aktif bersamaan.
    $groups = match ($role) {
        UserRole::Manager => [
            'Manager' => [
                ['Dashboard', 'manager.dashboard', 'manager.dashboard', 'dashboard'],
                ['Monitoring Tiket', 'manager.tickets.index', 'manager.tickets.*', 'ticket'],
                ['Laporan', 'manager.reports.index', 'manager.reports.*', 'report'],
            ],
            'Administrasi' => [
                ['Pengguna', 'manager.users.index', 'manager.users.*', 'users'],
                ['Kategori', 'manager.categories.index', 'manager.categories.*', 'tag'],
            ],
        ],
        UserRole::Technician => [
            'Technician' => [
                ['Dashboard', 'technician.dashboard', 'technician.dashboard', 'dashboard'],
                ['Tiket Ditugaskan', 'technician.tickets.index', 'technician.tickets.*', 'wrench'],
            ],
        ],
        UserRole::Employee => [
            'Employee' => [
                ['Dashboard', 'employee.dashboard', 'employee.dashboard', 'dashboard'],
                ['Buat Tiket', 'employee.tickets.create', 'employee.tickets.create', 'plus-circle'],
                ['Tiket Saya', 'employee.tickets.index', ['employee.tickets.index', 'employee.tickets.show', 'employee.tickets.edit'], 'ticket'],
            ],
        ],
    };
@endphp

<nav class="sidebar-nav" aria-label="Navigasi utama">
    @foreach ($groups as $groupLabel => $items)
        <span class="sidebar-group-label">{{ $groupLabel }}</span>

        @foreach ($items as [$label, $routeName, $pattern, $icon])
            @php $active = request()->routeIs(...(array) $pattern); @endphp
            <a href="{{ route($routeName) }}" class="sidebar-link {{ $active ? 'is-active' : '' }}"
               @if ($active) aria-current="page" @endif>
                @include('layouts.partials.icon', ['name' => $icon])
                <span>{{ $label }}</span>
            </a>
        @endforeach
    @endforeach
</nav>
