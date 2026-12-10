{{-- Daftar akun Employee/Technician untuk Manager --}}
@extends('layouts.app')

@section('title', 'Pengguna')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Pengguna</h1>
            <p class="page-subtitle">Kelola akun Employee dan Technician. Akun tidak dihapus, hanya dinonaktifkan.</p>
        </div>
        <a href="{{ route('manager.users.create') }}" class="btn-primary">Tambah akun</a>
    </div>

    {{-- Pencarian dan filter lewat query string (GET) --}}
    <form method="GET" action="{{ route('manager.users.index') }}" class="filter-bar" data-auto-filter data-no-loading>
        <div class="filter-field filter-field-wide">
            <label for="q" class="form-label">Cari</label>
            <input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100"
                   placeholder="Nama atau email" class="form-input">
        </div>

        <div class="filter-field">
            <label for="role" class="form-label">Role</label>
            <select id="role" name="role" class="form-input">
                <option value="">Semua</option>
                @foreach ($roles as $role)
                    <option value="{{ $role->value }}" @selected(($filters['role'] ?? null) === $role->value)>{{ ucfirst($role->value) }}</option>
                @endforeach
            </select>
        </div>

        <div class="filter-field">
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input">
                <option value="">Semua</option>
                <option value="active" @selected(($filters['status'] ?? null) === 'active')>Aktif</option>
                <option value="inactive" @selected(($filters['status'] ?? null) === 'inactive')>Nonaktif</option>
            </select>
        </div>

        <div class="filter-actions">
            {{-- Disembunyikan oleh resources/js/auto-filter.js; tetap dipakai jika JavaScript mati --}}
            <button type="submit" class="btn-primary" data-auto-filter-hide>Terapkan</button>
            <a href="{{ route('manager.users.index') }}" class="btn-link">Reset</a>
        </div>
    </form>

    <div class="table-wrapper">
        <table class="table">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td>
                            <a href="{{ route('manager.users.show', $user) }}" class="link font-medium">{{ $user->name }}</a>
                        </td>
                        <td>{{ $user->email }}</td>
                        <td>{{ ucfirst($user->role->value) }}</td>
                        <td>
                            @if ($user->is_active)
                                <span class="badge badge-green">Aktif</span>
                            @else
                                <span class="badge badge-gray">Nonaktif</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <div class="table-actions">
                                <a href="{{ route('manager.users.edit', $user) }}" class="btn-secondary btn-sm">Edit</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="table-empty">Tidak ada akun yang cocok dengan filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $users->links() }}</div>
@endsection
