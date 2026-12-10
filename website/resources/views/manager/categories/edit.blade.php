{{-- Halaman edit kategori --}}
@extends('layouts.app')

@section('title', 'Edit kategori')

@section('content')
    <div class="page-header">
        <h1 class="page-title">Edit kategori</h1>
    </div>

    <div class="card card-form">
        <form method="POST" action="{{ route('manager.categories.update', $category) }}" class="form">
            @csrf
            {{-- Form HTML hanya mendukung GET/POST; @method mengirim PUT ke Laravel --}}
            @method('PUT')

            @include('manager.categories._form')

            <div class="form-actions">
                <a href="{{ route('manager.categories.index') }}" class="btn-secondary">Batal</a>
                <button type="submit" class="btn-primary">Simpan perubahan</button>
            </div>
        </form>
    </div>
@endsection
