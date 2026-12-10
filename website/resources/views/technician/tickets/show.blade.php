{{-- Detail tiket untuk Technician yang ditugaskan --}}
@extends('layouts.app')

@section('title', $ticket->ticket_number)

@section('content')
    <div class="page-header">
        <div class="ticket-head">
            <a href="{{ route('technician.tickets.index') }}" class="page-back">
                @include('layouts.partials.icon', ['name' => 'chevron-left'])
                Tiket Ditugaskan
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
        {{-- Tombol aksi hanya muncul jika TicketPolicy mengizinkan --}}
        <div class="table-actions">
            @can('startHandling', $ticket)
                <form method="POST" action="{{ route('technician.tickets.start', $ticket) }}"
                      data-confirm="Mulai menangani tiket ini? Status akan berubah menjadi In Progress.">
                    @csrf
                    <button type="submit" class="btn-primary">Mulai penanganan</button>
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

            {{-- Form penyelesaian: hanya saat in_progress (TicketPolicy::resolve) --}}
            @can('resolve', $ticket)
                <div class="card" id="selesaikan">
                    <h2 class="section-title">Selesaikan tiket</h2>
                    <form method="POST" action="{{ route('technician.tickets.resolve', $ticket) }}" class="form"
                          data-confirm="Selesaikan tiket ini? Status Resolved adalah status akhir dan tidak bisa dibuka kembali.">
                        @csrf
                        <div>
                            <label for="resolution_note" class="form-label">Catatan penyelesaian</label>
                            <p class="form-hint">Jelaskan penyebab masalah dan solusi yang dilakukan. Catatan ini terlihat oleh pelapor.</p>
                            <textarea id="resolution_note" name="resolution_note" rows="4" maxlength="5000" required
                                      class="form-input @error('resolution_note') is-invalid @enderror">{{ old('resolution_note') }}</textarea>
                            @error('resolution_note')
                                <p class="form-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn-primary">Selesaikan tiket</button>
                        </div>
                    </form>
                </div>
            @endcan

            {{-- Komentar publik dan catatan internal (catatan internal diberi label) --}}
            <div class="card" id="komentar">
                <h2 class="section-title">Komentar &amp; catatan</h2>
                @include('tickets.partials.comments')

                {{-- Form hanya muncul jika TicketPolicy::comment mengizinkan (ditugaskan & status belum akhir) --}}
                @can('comment', $ticket)
                    <form method="POST" action="{{ route('technician.tickets.comments.store', $ticket) }}" class="form">
                        @csrf
                        <div>
                            <label for="message" class="form-label">Tulis komentar atau catatan</label>
                            <textarea id="message" name="message" rows="3" maxlength="2000" required
                                      class="form-input @error('message') is-invalid @enderror">{{ old('message') }}</textarea>
                            @error('message')
                                <p class="form-error">{{ $message }}</p>
                            @enderror
                        </div>
                        @can('writeInternalNote', $ticket)
                            <label class="form-checkbox">
                                <input type="checkbox" name="is_internal" value="1" @checked(old('is_internal'))>
                                Catatan internal (tidak terlihat oleh pelapor)
                            </label>
                        @endcan
                        <div class="form-actions">
                            <button type="submit" class="btn-primary">Kirim</button>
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

                    <dt>Pelapor</dt>
                    <dd>
                        {{ $ticket->reporter->name }}<br>
                        <span class="text-muted">{{ $ticket->reporter->email }}</span>
                    </dd>

                    <dt>Dibuat</dt>
                    <dd>{{ $ticket->created_at->format('d M Y H:i') }}</dd>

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
