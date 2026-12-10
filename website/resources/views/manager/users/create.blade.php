{{-- Halaman tambah akun Employee/Technician --}}
@extends('layouts.app')

@section('title', 'Tambah akun')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('manager.users.index') }}" class="page-back">
                @include('layouts.partials.icon', ['name' => 'chevron-left'])
                Pengguna
            </a>
            <h1 class="page-title">Tambah akun</h1>
        </div>
    </div>

    <div class="card card-form">
        <form method="POST" action="{{ route('manager.users.store') }}" class="form">
            @csrf

            @include('manager.users._form')

            <div class="form-actions">
                <a href="{{ route('manager.users.index') }}" class="btn-secondary">Batal</a>
                <button type="submit" class="btn-primary">Simpan</button>
            </div>
        </form>
    </div>
@endsection
