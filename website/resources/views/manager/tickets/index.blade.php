{{-- Monitoring seluruh tiket oleh Manager --}}
@extends('layouts.app')

@section('title', 'Semua Tiket')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Semua Tiket</h1>
            <p class="page-subtitle">Pantau seluruh tiket dari semua Employee.</p>
        </div>
    </div>

    {{-- Filter dan pencarian lewat query string (GET), sehingga hasil bisa di-bookmark --}}
    <form method="GET" action="{{ route('manager.tickets.index') }}" class="filter-bar" data-auto-filter data-no-loading>
        <div class="filter-field filter-field-wide">
            <label for="q" class="form-label">Cari</label>
            <input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100"
                   placeholder="Nomor tiket atau judul" class="form-input">
        </div>

        <div class="filter-field">
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input">
                <option value="">Semua</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? null) === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>

        <div class="filter-field">
            <label for="priority" class="form-label">Prioritas</label>
            <select id="priority" name="priority" class="form-input">
                <option value="">Semua</option>
                @foreach ($priorities as $priority)
                    <option value="{{ $priority->value }}" @selected(($filters['priority'] ?? null) === $priority->value)>{{ $priority->label() }}</option>
                @endforeach
            </select>
        </div>

        <div class="filter-field">
            <label for="category_id" class="form-label">Kategori</label>
            <select id="category_id" name="category_id" class="form-input">
                <option value="">Semua</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $category->id)>
                        {{ $category->name }}{{ $category->is_active ? '' : ' (nonaktif)' }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="filter-field">
            <label for="technician" class="form-label">Technician</label>
            <select id="technician" name="technician" class="form-input">
                <option value="">Semua</option>
                <option value="{{ $unassignedValue }}" @selected(($filters['technician'] ?? null) === $unassignedValue)>Belum ditugaskan</option>
                @foreach ($technicians as $technician)
                    <option value="{{ $technician->id }}" @selected((string) ($filters['technician'] ?? '') === (string) $technician->id)>
                        {{ $technician->name }}{{ $technician->is_active ? '' : ' (nonaktif)' }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="filter-actions">
            {{-- Disembunyikan oleh resources/js/auto-filter.js; tetap dipakai jika JavaScript mati --}}
            <button type="submit" class="btn-primary" data-auto-filter-hide>Terapkan</button>
            <a href="{{ route('manager.tickets.index') }}" class="btn-link">Reset</a>
        </div>
    </form>

    <div class="table-wrapper">
        <table class="table">
            <thead>
                <tr>
                    <th>Nomor</th>
                    <th>Judul</th>
                    <th>Pelapor</th>
                    <th>Kategori</th>
                    <th>Prioritas</th>
                    <th>Status</th>
                    <th>Technician</th>
                    <th>Dibuat</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tickets as $ticket)
                    <tr>
                        <td>
                            <a href="{{ route('manager.tickets.show', $ticket) }}" class="ticket-no">{{ $ticket->ticket_number }}</a>
                        </td>
                        <td class="cell-main">{{ $ticket->title }}</td>
                        <td>{{ $ticket->reporter->name }}</td>
                        <td>{{ $ticket->category->name }}</td>
                        <td>@include('tickets.partials.priority-badge', ['priority' => $ticket->priority])</td>
                        <td>@include('tickets.partials.status-badge', ['status' => $ticket->status])</td>
                        <td>{{ $ticket->technician?->name ?? '—' }}</td>
                        <td>{{ $ticket->created_at->format('d M Y H:i') }}</td>
                        <td class="text-right">
                            {{-- Tiket belum ditugaskan: tombol utama langsung ke form penugasan --}}
                            @if ($ticket->technician_id === null && ! $ticket->status->isTerminal())
                                <a href="{{ route('manager.tickets.show', $ticket) }}#penugasan" class="btn-primary btn-sm">Tugaskan</a>
                            @else
                                <a href="{{ route('manager.tickets.show', $ticket) }}" class="btn-secondary btn-sm">Lihat</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="table-empty">Tidak ada tiket yang cocok dengan filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $tickets->links() }}</div>
@endsection
