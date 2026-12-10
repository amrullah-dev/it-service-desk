{{-- Dashboard Employee: ringkasan tiket milik sendiri --}}
@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Selamat datang, {{ auth()->user()->name }}</h1>
            <p class="page-subtitle">Pantau tiket bantuan IT Anda atau laporkan kendala baru ke service desk.</p>
        </div>
        <a href="{{ route('employee.tickets.create') }}" class="btn-primary">
            @include('layouts.partials.icon', ['name' => 'plus'])
            Buat tiket
        </a>
    </div>

    {{-- Kartu ringkasan. Setiap kartu membuka daftar tiket dengan filter status yang sama. --}}
    @include('tickets.partials.summary', [
        'statuses' => [
            \App\Enums\TicketStatus::Open,
            \App\Enums\TicketStatus::Assigned,
            \App\Enums\TicketStatus::InProgress,
            \App\Enums\TicketStatus::Resolved,
        ],
        'route' => 'employee.tickets.index',
    ])

    {{-- Tiket terbaru --}}
    <section class="panel">
        <header class="panel-header">
            <div>
                <h2 class="section-heading">Tiket terbaru</h2>
                <p class="panel-subtitle">Lima tiket yang paling baru Anda buat.</p>
            </div>
            <a href="{{ route('employee.tickets.index') }}" class="panel-link">Lihat semua tiket</a>
        </header>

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
                    @forelse ($recentTickets as $ticket)
                        <tr>
                            <td>
                                <a href="{{ route('employee.tickets.show', $ticket) }}" class="ticket-no">{{ $ticket->ticket_number }}</a>
                            </td>
                            <td class="cell-main">{{ $ticket->title }}</td>
                            <td>{{ $ticket->category->name }}</td>
                            <td>@include('tickets.partials.priority-badge', ['priority' => $ticket->priority])</td>
                            <td>@include('tickets.partials.status-badge', ['status' => $ticket->status])</td>
                            <td class="tabular-nums">{{ $ticket->created_at->format('d M Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="table-empty">
                                Anda belum punya tiket.
                                <a href="{{ route('employee.tickets.create') }}" class="link">Buat tiket pertama</a>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
