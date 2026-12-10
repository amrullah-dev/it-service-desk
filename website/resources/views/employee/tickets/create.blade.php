{{-- Halaman buat tiket baru --}}
@extends('layouts.app')

@section('title', 'Buat tiket')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Buat tiket</h1>
            <p class="page-subtitle">Tiket baru berstatus Open dan akan ditugaskan Manager ke Technician.</p>
        </div>
    </div>

    <div class="card card-form">
        {{-- enctype multipart wajib agar file lampiran ikut terkirim --}}
        <form method="POST" action="{{ route('employee.tickets.store') }}" enctype="multipart/form-data" class="form">
            @csrf

            @include('employee.tickets._form')

            <div class="form-actions">
                <a href="{{ route('employee.tickets.index') }}" class="btn-secondary">Batal</a>
                <button type="submit" class="btn-primary">Kirim tiket</button>
            </div>
        </form>
    </div>
@endsection
