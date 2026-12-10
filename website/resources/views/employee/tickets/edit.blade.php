{{-- Halaman edit tiket (hanya bisa dibuka saat status masih Open) --}}
@extends('layouts.app')

@section('title', 'Edit '.$ticket->ticket_number)

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Edit tiket {{ $ticket->ticket_number }}</h1>
            <p class="page-subtitle">Tiket hanya bisa diubah selama belum ditugaskan ke Technician.</p>
        </div>
    </div>

    <div class="card card-form">
        <form method="POST" action="{{ route('employee.tickets.update', $ticket) }}" enctype="multipart/form-data" class="form">
            @csrf
            @method('PUT')

            @include('employee.tickets._form')

            <div class="form-actions">
                <a href="{{ route('employee.tickets.show', $ticket) }}" class="btn-secondary">Batal</a>
                <button type="submit" class="btn-primary">Simpan perubahan</button>
            </div>
        </form>
    </div>
@endsection
