{{-- Laporan layanan IT untuk Manager --}}
@extends('layouts.app')

@section('title', 'Laporan')

@section('content')
    @php
        use Carbon\CarbonInterval;

        // Ubah menit menjadi teks seperti "1 hari 3 jam" (maksimal 2 satuan, bahasa sesuai locale aplikasi)
        $formatDuration = fn (?int $minutes) => $minutes === null
            ? '—'
            : ($minutes < 1 ? '< 1 menit' : CarbonInterval::minutes($minutes)->cascade()->forHumans(['parts' => 2]));

        // Nilai maksimum untuk elemen <progress> (hindari pembagian dengan 0)
        $maxValue = max(1, $report['total']);
    @endphp

    <div class="page-header">
        <div>
            <h1 class="page-title">Laporan</h1>
            <p class="page-subtitle">
                Tiket yang dibuat {{ $start->translatedFormat('d M Y') }} &ndash; {{ $end->translatedFormat('d M Y') }}.
            </p>
        </div>
    </div>

    {{-- Filter rentang tanggal (GET), bawaan 30 hari terakhir --}}
    <form method="GET" action="{{ route('manager.reports.index') }}" class="filter-bar">
        <div class="filter-field">
            <label for="from" class="form-label">Dari tanggal</label>
            <input id="from" type="date" name="from" value="{{ $start->format('Y-m-d') }}"
                   class="form-input @error('from') is-invalid @enderror">
            @error('from')
                <p class="form-error">{{ $message }}</p>
            @enderror
        </div>
        <div class="filter-field">
            <label for="to" class="form-label">Sampai tanggal</label>
            <input id="to" type="date" name="to" value="{{ $end->format('Y-m-d') }}"
                   class="form-input @error('to') is-invalid @enderror">
            @error('to')
                <p class="form-error">{{ $message }}</p>
            @enderror
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn-primary">Tampilkan</button>
            <a href="{{ route('manager.reports.index') }}" class="btn-link">30 hari terakhir</a>
        </div>
    </form>

    {{-- Ringkasan per status (kartu tanpa tautan) --}}
    @include('tickets.partials.summary', [
        'counts' => $report['byStatus'],
        'statuses' => [
            \App\Enums\TicketStatus::Open,
            \App\Enums\TicketStatus::Assigned,
            \App\Enums\TicketStatus::InProgress,
            \App\Enums\TicketStatus::Resolved,
        ],
        'route' => null,
    ])

    <div class="report-grid">
        {{-- Per kategori --}}
        <section class="card">
            <h2 class="section-title">Per kategori</h2>
            <table class="report-table">
                <tbody>
                    @forelse ($report['byCategory'] as $row)
                        <tr>
                            <th scope="row">
                                {{ $row['name'] }}
                                @unless ($row['is_active'])
                                    <span class="badge badge-gray">Nonaktif</span>
                                @endunless
                            </th>
                            <td><progress class="report-bar" value="{{ $row['count'] }}" max="{{ $maxValue }}"></progress></td>
                            <td class="report-number">{{ $row['count'] }}</td>
                        </tr>
                    @empty
                        <tr><td>Belum ada kategori.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        {{-- Per prioritas --}}
        <section class="card">
            <h2 class="section-title">Per prioritas</h2>
            <table class="report-table">
                <tbody>
                    @foreach ($priorities as $priority)
                        <tr>
                            <th scope="row">@include('tickets.partials.priority-badge', ['priority' => $priority])</th>
                            <td><progress class="report-bar" value="{{ $report['byPriority'][$priority->value] }}" max="{{ $maxValue }}"></progress></td>
                            <td class="report-number">{{ $report['byPriority'][$priority->value] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    </div>

    {{-- Performa Technician --}}
    <div class="section-header mt-8">
        <h2 class="section-heading">Performa Technician</h2>
    </div>
    <div class="table-wrapper">
        <table class="table">
            <thead>
                <tr>
                    <th>Technician</th>
                    <th class="text-right">Ditugaskan</th>
                    <th class="text-right">Resolved</th>
                    <th class="text-right">Rata-rata waktu penyelesaian</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report['technicians'] as $row)
                    <tr>
                        <td>
                            {{ $row['name'] }}
                            @if ($row['is_deleted'])
                                <span class="badge badge-gray">Dihapus</span>
                            @elseif (! $row['is_active'])
                                <span class="badge badge-gray">Nonaktif</span>
                            @endif
                        </td>
                        <td class="text-right">{{ $row['assigned'] }}</td>
                        <td class="text-right">{{ $row['resolved'] }}</td>
                        <td class="text-right">{{ $formatDuration($row['avg_resolution_minutes']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="table-empty">Belum ada Technician.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="form-hint mt-2">
        Dihitung dari tiket yang dibuat dalam rentang tanggal. Rata-rata waktu = dari tiket dibuat sampai berstatus Resolved.
    </p>
@endsection
