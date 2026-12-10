{{-- Dashboard Technician: ringkasan dan antrean tiket yang ditugaskan --}}
@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Selamat datang, {{ auth()->user()->name }}</h1>
            <p class="page-subtitle">Tiket yang ditugaskan kepada Anda, diurutkan dari yang paling mendesak.</p>
        </div>
    </div>

    {{-- Kartu ringkasan. Setiap kartu membuka daftar tiket terfilter. --}}
    @include('tickets.partials.summary', [
        'statuses' => $statuses,
        'route' => 'technician.tickets.index',
        'showTotal' => false,
    ])

    {{-- Antrean aktif: prioritas tertinggi dulu, lalu yang paling lama menunggu --}}
    <section class="panel">
        <header class="panel-header">
            <div>
                <h2 class="section-heading">Antrean tiket aktif</h2>
                <p class="panel-subtitle">Tiket Assigned dan In Progress, prioritas tertinggi di atas.</p>
            </div>
            <a href="{{ route('technician.tickets.index') }}" class="panel-link">Lihat semua tiket</a>
        </header>

        @include('technician.tickets._table', [
            'tickets' => $activeTickets,
            'emptyText' => 'Tidak ada tiket aktif. Semua tiket yang ditugaskan sudah selesai.',
        ])
    </section>
@endsection
