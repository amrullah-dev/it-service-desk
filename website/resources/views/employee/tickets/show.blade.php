{{-- Detail tiket milik Employee --}}
@extends('layouts.app')

@section('title', $ticket->ticket_number)

@section('content')
    <div class="page-header">
        <div class="ticket-head">
            <a href="{{ route('employee.tickets.index') }}" class="page-back">
                @include('layouts.partials.icon', ['name' => 'chevron-left'])
                Tiket Saya
            </a>
            <div class="ticket-tags">
                <span class="ticket-no-chip">{{ $ticket->ticket_number }}</span>
                @include('tickets.partials.status-badge', ['status' => $ticket->status])
                @include('tickets.partials.priority-badge', ['priority' => $ticket->priority])
            </div>
            <h1 class="page-title">{{ $ticket->title }}</h1>
            <p class="ticket-meta">
                Dibuat {{ $ticket->created_at->translatedFormat('d M Y, H:i') }} WIB
                &middot; Diperbarui {{ $ticket->updated_at->diffForHumans() }}
            </p>
        </div>

        {{-- Tombol aksi hanya muncul jika TicketPolicy mengizinkan (pemilik & status Open) --}}
        <div class="table-actions">
            @can('update', $ticket)
                <a href="{{ route('employee.tickets.edit', $ticket) }}" class="btn-secondary">
                    @include('layouts.partials.icon', ['name' => 'pencil'])
                    Edit
                </a>
            @endcan
            @can('cancel', $ticket)
                <form method="POST" action="{{ route('employee.tickets.cancel', $ticket) }}"
                      data-confirm="Batalkan tiket ini? Tiket yang dibatalkan tidak bisa dibuka kembali.">
                    @csrf
                    <button type="submit" class="btn-danger">Batalkan tiket</button>
                </form>
            @endcan
        </div>
    </div>

    <div class="detail-grid">
        {{-- Kolom kiri (lebar): deskripsi dan komentar --}}
        <div class="detail-main">
            <div class="card">
                <h2 class="section-title">Deskripsi masalah</h2>
                {{-- nl2br(e(...)): escape HTML dulu, baru ubah baris baru menjadi <br> --}}
                <p class="detail-text">{!! nl2br(e($ticket->description)) !!}</p>

                @if ($ticket->attachment_path)
                    <div class="detail-divider">
                        <a href="{{ route('tickets.attachment', $ticket) }}" class="attachment-chip">
                            @include('layouts.partials.icon', ['name' => 'paperclip'])
                            Unduh lampiran
                        </a>
                    </div>
                @endif

                @if ($ticket->resolution_note)
                    <h2 class="section-title mt-6">Penyelesaian</h2>
                    <p class="detail-text">{!! nl2br(e($ticket->resolution_note)) !!}</p>
                @endif
            </div>

            {{-- Komentar publik --}}
            <div class="card" id="komentar">
                <h2 class="section-title">Komentar</h2>
                @include('tickets.partials.comments')

                {{-- Form hanya muncul jika TicketPolicy::comment mengizinkan (pemilik & status belum akhir) --}}
                @can('comment', $ticket)
                    <form method="POST" action="{{ route('employee.tickets.comments.store', $ticket) }}" class="form">
                        @csrf
                        <div>
                            <label for="message" class="form-label">Tulis komentar</label>
                            <textarea id="message" name="message" rows="3" maxlength="2000" required
                                      class="form-input @error('message') is-invalid @enderror">{{ old('message') }}</textarea>
                            @error('message')
                                <p class="form-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn-primary">Kirim komentar</button>
                        </div>
                    </form>
                @else
                    <p class="comment-closed">Komentar ditutup karena tiket sudah {{ $ticket->status->label() }}.</p>
                @endcan
            </div>
        </div>

        {{-- Kolom kanan: informasi dan riwayat aktivitas --}}
        <div class="space-y-6">
            <div class="card">
                <h2 class="section-title">Informasi</h2>
                <dl class="detail-list">

                    <dt>Kategori</dt>
                    <dd>{{ $ticket->category->name }}</dd>

                    <dt>Technician</dt>
                    <dd>{{ $ticket->technician?->name ?? 'Belum ditugaskan' }}</dd>

                    <dt>Dibuat</dt>
                    <dd>{{ $ticket->created_at->format('d M Y H:i') }}</dd>

                    @if ($ticket->cancelled_at)
                        <dt>Dibatalkan</dt>
                        <dd>{{ $ticket->cancelled_at->format('d M Y H:i') }}</dd>
                    @endif

                    @if ($ticket->resolved_at)
                        <dt>Diselesaikan</dt>
                        <dd>{{ $ticket->resolved_at->format('d M Y H:i') }}</dd>
                    @endif
                </dl>
            </div>

            <div class="card">
                <h2 class="section-title">Riwayat aktivitas</h2>
                @include('tickets.partials.activities')
            </div>
        </div>
    </div>
@endsection
