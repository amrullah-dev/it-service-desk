{{-- Detail tiket untuk Manager: informasi lengkap, tugaskan/ganti Technician, dan ubah prioritas --}}
@extends('layouts.app')

@section('title', $ticket->ticket_number)

@section('content')
    <div class="page-header">
        <div class="ticket-head">
            <a href="{{ route('manager.tickets.index') }}" class="page-back">
                @include('layouts.partials.icon', ['name' => 'chevron-left'])
                Monitoring Tiket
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

            {{-- Komentar publik dan catatan internal (catatan internal diberi label) --}}
            <div class="card" id="komentar">
                <h2 class="section-title">Komentar &amp; catatan</h2>
                @include('tickets.partials.comments')
            </div>
        </div>

        {{-- Kolom kanan: penugasan, prioritas, informasi, dan riwayat aktivitas --}}
        <div class="space-y-6">
            {{-- Form tugaskan/ganti Technician: hanya jika TicketPolicy::assign mengizinkan (belum status akhir) --}}
            @can('assign', $ticket)
                @php $isReassign = $ticket->technician_id !== null; @endphp
                <div class="card" id="penugasan">
                    <h2 class="section-title">{{ $isReassign ? 'Ganti Technician' : 'Tugaskan Technician' }}</h2>
                    <p class="form-hint">
                        @if ($isReassign)
                            Saat ini ditangani <strong class="text-on-surface">{{ $ticket->technician->name }}</strong>.
                            Setelah diganti, status kembali ke Assigned.
                        @else
                            Tiket belum ditugaskan. Status akan menjadi Assigned.
                        @endif
                    </p>

                    <form method="POST" action="{{ route('manager.tickets.assign', $ticket) }}" class="form"
                          @if ($isReassign) data-confirm="Ganti Technician tiket ini? Technician lama tidak lagi bisa mengakses tiket." @endif>
                        @csrf
                        <div class="form-group">
                            <label for="technician_id" class="form-label">Technician</label>
                            <select id="technician_id" name="technician_id" required
                                    class="form-input @error('technician_id') is-invalid @enderror">
                                <option value="">Pilih Technician</option>
                                @foreach ($technicians as $technician)
                                    {{-- Technician yang sedang menangani tidak bisa dipilih lagi --}}
                                    <option value="{{ $technician->id }}"
                                            @selected((string) old('technician_id') === (string) $technician->id)
                                            @disabled($technician->id === $ticket->technician_id)>
                                        {{ $technician->name }} ({{ $technician->active_tickets_count }} tiket aktif)
                                    </option>
                                @endforeach
                            </select>
                            @error('technician_id')
                                <p class="form-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="form-group">
                            <label for="note" class="form-label">Catatan</label>
                            <textarea id="note" name="note" rows="2" maxlength="255" @required($isReassign)
                                      placeholder="{{ $isReassign ? 'Alasan mengganti Technician' : 'Opsional, misalnya instruksi awal' }}"
                                      class="form-input @error('note') is-invalid @enderror">{{ old('note') }}</textarea>
                            @error('note')
                                <p class="form-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <button type="submit" class="btn-primary btn-block">
                            {{ $isReassign ? 'Ganti Technician' : 'Tugaskan' }}
                        </button>
                    </form>
                </div>
            @endcan

            {{-- Ubah prioritas: hanya jika TicketPolicy::changePriority mengizinkan --}}
            @can('changePriority', $ticket)
                <div class="card">
                    <h2 class="section-title">Prioritas</h2>
                    <form method="POST" action="{{ route('manager.tickets.priority', $ticket) }}" class="flex items-end gap-2">
                        @csrf
                        @method('PATCH')
                        <div class="form-group flex-1">
                            <label for="priority" class="sr-only">Prioritas</label>
                            <select id="priority" name="priority" required
                                    class="form-input @error('priority') is-invalid @enderror">
                                @foreach ($priorities as $priority)
                                    <option value="{{ $priority->value }}" @selected($ticket->priority === $priority)>{{ $priority->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="btn-secondary">Ubah</button>
                    </form>
                    @error('priority')
                        <p class="form-error">{{ $message }}</p>
                    @enderror
                </div>
            @endcan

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

            {{-- Riwayat penugasan dari tabel ticket_assignments --}}
            <div class="card">
                <h2 class="section-title">Riwayat penugasan</h2>
                <ol class="assignment-list">
                    @forelse ($ticket->assignments as $assignment)
                        <li class="assignment-item">
                            <div class="assignment-head">
                                <span class="font-medium text-on-surface">{{ $assignment->technician->name }}</span>
                                @if ($assignment->unassigned_at === null)
                                    <span class="badge badge-green">Aktif</span>
                                @else
                                    <span class="badge badge-gray">Diganti</span>
                                @endif
                            </div>
                            <p class="assignment-meta">
                                Oleh {{ $assignment->assignedBy->name }},
                                {{ $assignment->assigned_at->translatedFormat('d M Y, H:i') }}
                                @if ($assignment->unassigned_at)
                                    &ndash; {{ $assignment->unassigned_at->translatedFormat('d M Y, H:i') }}
                                @endif
                            </p>
                            @if ($assignment->note)
                                <p class="timeline-note">{{ $assignment->note }}</p>
                            @endif
                        </li>
                    @empty
                        <li class="text-muted">Belum pernah ditugaskan.</li>
                    @endforelse
                </ol>
            </div>

            <div class="card">
                <h2 class="section-title">Riwayat aktivitas</h2>
                @include('tickets.partials.activities')
            </div>
        </div>
    </div>
@endsection
