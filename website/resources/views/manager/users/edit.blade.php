{{-- Halaman edit akun Employee/Technician (termasuk reset password) --}}
@extends('layouts.app')

@section('title', 'Edit akun')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Edit akun</h1>
            {{-- Nama dan email akun yang sedang diedit (pengganti tautan kembali; tombol Batal tetap kembali ke detail) --}}
            <p class="page-subtitle">{{ $user->name }} &middot; {{ $user->email }}</p>
        </div>
    </div>

    <div class="card card-form">
        <form method="POST" action="{{ route('manager.users.update', $user) }}" class="form">
            @csrf
            @method('PUT')

            @include('manager.users._form')

            <div class="form-actions">
                <a href="{{ route('manager.users.show', $user) }}" class="btn-secondary">Batal</a>
                <button type="submit" class="btn-primary">Simpan perubahan</button>
            </div>
        </form>
    </div>
@endsection
