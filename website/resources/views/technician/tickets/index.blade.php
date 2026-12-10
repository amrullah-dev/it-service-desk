{{-- Daftar tiket yang ditugaskan ke Technician --}}
@extends('layouts.app')

@section('title', 'Tiket Ditugaskan')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Tiket Ditugaskan</h1>
            <p class="page-subtitle">Tiket yang saat ini ditugaskan kepada Anda.</p>
        </div>
    </div>

    <section class="panel">
        {{-- Filter status lewat query string ?status=... --}}
        <nav class="filter-tabs" aria-label="Filter status">
            <a href="{{ route('technician.tickets.index') }}"
               class="filter-tab {{ $currentStatus === null ? 'is-active' : '' }}">Semua</a>
            @foreach ($statuses as $status)
                <a href="{{ route('technician.tickets.index', ['status' => $status->value]) }}"
                   class="filter-tab {{ $currentStatus === $status->value ? 'is-active' : '' }}">{{ $status->label() }}</a>
            @endforeach
        </nav>

        @include('technician.tickets._table', ['emptyText' => 'Belum ada tiket.'])
    </section>

    <div>{{ $tickets->links() }}</div>
@endsection
