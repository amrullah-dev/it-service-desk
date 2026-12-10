{{-- Daftar tiket milik Employee --}}
@extends('layouts.app')

@section('title', 'Tiket Saya')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Tiket Saya</h1>
            <p class="page-subtitle">Pantau tiket masalah IT yang sudah Anda laporkan.</p>
        </div>
        <a href="{{ route('employee.tickets.create') }}" class="btn-primary">
            @include('layouts.partials.icon', ['name' => 'plus'])
            Buat tiket
        </a>
    </div>

    <section class="panel">
        {{-- Filter status lewat query string ?status=... --}}
        <nav class="filter-tabs" aria-label="Filter status">
            <a href="{{ route('employee.tickets.index') }}"
               class="filter-tab {{ $currentStatus === null ? 'is-active' : '' }}">Semua</a>
            @foreach ($statuses as $status)
                <a href="{{ route('employee.tickets.index', ['status' => $status->value]) }}"
                   class="filter-tab {{ $currentStatus === $status->value ? 'is-active' : '' }}">{{ $status->label() }}</a>
            @endforeach
        </nav>

        <div class="table-wrapper">
            <table class="table">
                <thead>
                    <tr>
                        <th>Nomor</th>
                        <th>Judul</th>
                        <th>Kategori</th>
                        <th>Prioritas</th>
                        <th>Status</th>
                        <th>Dibuat</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tickets as $ticket)
                        <tr>
                            <td>
                                <a href="{{ route('employee.tickets.show', $ticket) }}" class="ticket-no">{{ $ticket->ticket_number }}</a>
                            </td>
                            <td class="cell-main">{{ $ticket->title }}</td>
                            <td>{{ $ticket->category->name }}</td>
                            <td>@include('tickets.partials.priority-badge', ['priority' => $ticket->priority])</td>
                            <td>@include('tickets.partials.status-badge', ['status' => $ticket->status])</td>
                            <td>{{ $ticket->created_at->format('d M Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="table-empty">Belum ada tiket.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div>{{ $tickets->links() }}</div>
@endsection
