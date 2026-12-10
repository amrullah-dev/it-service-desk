{{-- Dashboard Manager: ringkasan seluruh tiket --}}
@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Dashboard</h1>
            <p class="page-subtitle">Kondisi layanan IT saat ini: tiket yang perlu ditugaskan dan beban kerja Technician.</p>
        </div>
        <a href="{{ route('manager.tickets.index') }}" class="btn-secondary">Monitoring tiket</a>
    </div>

    {{-- Kartu ringkasan seluruh tiket. Setiap kartu membuka daftar tiket terfilter. --}}
    @include('tickets.partials.summary', [
        'statuses' => [
            \App\Enums\TicketStatus::Open,
            \App\Enums\TicketStatus::Assigned,
            \App\Enums\TicketStatus::InProgress,
            \App\Enums\TicketStatus::Resolved,
        ],
        'route' => 'manager.tickets.index',
    ])

    <div class="dashboard-grid">
        {{-- Tiket open yang belum punya Technician --}}
        <section class="panel">
            <header class="panel-header">
                <div>
                    <h2 class="section-heading">Perlu penugasan</h2>
                    <p class="panel-subtitle">Tiket Open tanpa Technician, prioritas tertinggi di atas.</p>
                </div>
                <a href="{{ route('manager.tickets.index', ['status' => 'open', 'technician' => 'none']) }}" class="panel-link">
                    Lihat semua
                </a>
            </header>

            <div class="table-wrapper">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Nomor</th>
                            <th>Judul</th>
                            <th>Pelapor</th>
                            <th>Prioritas</th>
                            <th>Menunggu sejak</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($unassignedTickets as $ticket)
                            <tr>
                                <td>
                                    <a href="{{ route('manager.tickets.show', $ticket) }}" class="ticket-no">{{ $ticket->ticket_number }}</a>
                                </td>
                                <td class="cell-main">{{ $ticket->title }}</td>
                                <td>{{ $ticket->reporter->name }}</td>
                                <td>@include('tickets.partials.priority-badge', ['priority' => $ticket->priority])</td>
                                <td>{{ $ticket->created_at->diffForHumans() }}</td>
                                <td class="text-right">
                                    <a href="{{ route('manager.tickets.show', $ticket) }}#penugasan" class="btn-primary btn-sm">Tugaskan</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="table-empty">Tidak ada tiket yang menunggu penugasan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Jumlah tiket aktif yang dipegang tiap Technician --}}
        <section class="panel">
            <header class="panel-header">
                <div>
                    <h2 class="section-heading">Beban kerja Technician</h2>
                    <p class="panel-subtitle">Tiket aktif per Technician.</p>
                </div>
            </header>

            <div class="table-wrapper">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Technician</th>
                            <th class="text-right">Assigned</th>
                            <th class="text-right">In Progress</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($workload as $technician)
                            <tr>
                                <td>
                                    <a href="{{ route('manager.tickets.index', ['technician' => $technician->id]) }}" class="link">
                                        {{ $technician->name }}
                                    </a>
                                    @unless ($technician->is_active)
                                        <span class="badge badge-gray">Nonaktif</span>
                                    @endunless
                                </td>
                                <td class="text-right tabular-nums">{{ $technician->assigned_count }}</td>
                                <td class="text-right tabular-nums">{{ $technician->in_progress_count }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="table-empty">Belum ada Technician.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
