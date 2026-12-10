{{-- Daftar kategori untuk Manager --}}
@extends('layouts.app')

@section('title', 'Kategori')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Kategori</h1>
            <p class="page-subtitle">Kelola kategori kendala IT yang dipilih Employee saat membuat tiket.</p>
        </div>
        <a href="{{ route('manager.categories.create') }}" class="btn-primary">Tambah kategori</a>
    </div>

    <div class="table-wrapper">
        <table class="table">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Deskripsi</th>
                    <th>Status</th>
                    <th class="text-right">Jumlah tiket</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($categories as $category)
                    <tr>
                        <td class="font-medium">{{ $category->name }}</td>
                        <td>{{ $category->description ?? '—' }}</td>
                        <td>
                            @if ($category->is_active)
                                <span class="badge badge-green">Aktif</span>
                            @else
                                <span class="badge badge-gray">Nonaktif</span>
                            @endif
                        </td>
                        <td class="text-right">{{ $category->tickets_count }}</td>
                        <td class="text-right">
                            <div class="table-actions">
                                <a href="{{ route('manager.categories.edit', $category) }}" class="btn-secondary btn-sm">Edit</a>

                                {{-- Tombol hapus: pesan konfirmasi dibaca oleh resources/js/confirm.js --}}
                                <form method="POST" action="{{ route('manager.categories.destroy', $category) }}"
                                      data-confirm="{{ $category->tickets_count > 0
                                          ? 'Kategori ini sudah dipakai tiket, jadi akan dinonaktifkan (tidak dihapus). Lanjutkan?'
                                          : 'Hapus kategori ini secara permanen?' }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-danger btn-sm">
                                        {{ $category->tickets_count > 0 ? 'Nonaktifkan' : 'Hapus' }}
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="table-empty">Belum ada kategori.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Navigasi halaman (15 kategori per halaman) --}}
    <div class="mt-4">{{ $categories->links() }}</div>
@endsection
