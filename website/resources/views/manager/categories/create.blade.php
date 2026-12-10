{{-- Halaman tambah kategori --}}
@extends('layouts.app')

@section('title', 'Tambah kategori')

@section('content')
    <div class="page-header">
        <h1 class="page-title">Tambah kategori</h1>
    </div>

    <div class="card card-form">
        <form method="POST" action="{{ route('manager.categories.store') }}" class="form">
            @csrf

            @include('manager.categories._form')

            <div class="form-actions">
                <a href="{{ route('manager.categories.index') }}" class="btn-secondary">Batal</a>
                <button type="submit" class="btn-primary">Simpan</button>
            </div>
        </form>
    </div>
@endsection
