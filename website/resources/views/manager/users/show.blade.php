{{-- Detail akun Employee/Technician untuk Manager --}}
@extends('layouts.app')

@section('title', $user->name)

@section('content')
    @php($canDelete = $blockers['handling']->isEmpty() && $blockers['reported']->isEmpty())

    <div class="page-header">
        <div>
            <a href="{{ route('manager.users.index') }}" class="page-back">
                @include('layouts.partials.icon', ['name' => 'chevron-left'])
                Pengguna
            </a>
            <h1 class="page-title">{{ $user->name }}</h1>
            <p class="page-subtitle">{{ $user->email }}</p>
        </div>

        <div class="table-actions">
            <a href="{{ route('manager.users.edit', $user) }}" class="btn-secondary">Edit</a>

            {{-- Aktif/nonaktif: PATCH + CSRF, dengan konfirmasi dari resources/js/confirm.js --}}
            <form method="POST" action="{{ route('manager.users.status', $user) }}"
                  data-confirm="{{ $user->is_active
                      ? 'Nonaktifkan akun ini? Pengguna langsung keluar dan tidak bisa login sampai diaktifkan lagi.'
                      : 'Aktifkan kembali akun ini?' }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="is_active" value="{{ $user->is_active ? 0 : 1 }}">
                <button type="submit" class="{{ $user->is_active ? 'btn-danger' : 'btn-primary' }}">
                    {{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                </button>
            </form>

            {{-- Hapus (soft delete): DELETE + CSRF; dinonaktifkan selama masih ada tiket aktif --}}
            <form method="POST" action="{{ route('manager.users.destroy', $user) }}"
                  data-confirm="Hapus akun {{ $user->name }}? Pengguna tidak bisa login lagi dan hilang dari daftar pengguna. Riwayat tiketnya tetap tersimpan.">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn-danger" @disabled(! $canDelete)
                        @unless ($canDelete) title="Alihkan atau selesaikan tiket aktif terlebih dahulu" @endunless>
                    Hapus
                </button>
            </form>
        </div>
    </div>

    <div class="detail-grid">
        <div class="detail-main">
            {{-- Ringkasan tiket: sebagai Technician (ditugaskan) atau Employee (dilaporkan) --}}
            <div class="card">
                <h2 class="section-title">{{ $isTechnician ? 'Tiket yang ditugaskan' : 'Tiket yang dilaporkan' }}</h2>
                <dl class="detail-list">
                    @foreach ($statuses as $status)
                        <dt>{{ $status->label() }}</dt>
                        <dd>{{ $summary[$status->value] }}</dd>
                    @endforeach
                </dl>
            </div>

            <div class="card">
                <h2 class="section-title">Tiket terbaru</h2>
                <ul class="space-y-2 text-sm">
                    @forelse ($recentTickets as $ticket)
                        <li class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('manager.tickets.show', $ticket) }}" class="ticket-no">{{ $ticket->ticket_number }}</a>
                            <span>{{ $ticket->title }}</span>
                            @include('tickets.partials.status-badge', ['status' => $ticket->status])
                        </li>
                    @empty
                        <li class="text-muted">Belum ada tiket.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        <div class="detail-side">
        <div class="card">
            <h2 class="section-title">Informasi akun</h2>
            <dl class="detail-list">
                <dt>Role</dt>
                <dd>{{ ucfirst($user->role->value) }}</dd>

                <dt>Status</dt>
                <dd>
                    @if ($user->is_active)
                        <span class="badge badge-green">Aktif</span>
                    @else
                        <span class="badge badge-gray">Nonaktif</span>
                    @endif
                </dd>

                <dt>Dibuat</dt>
                <dd>{{ $user->created_at?->format('d M Y H:i') ?? '—' }}</dd>
            </dl>
        </div>

        {{-- Syarat hapus akun: tidak ada tiket yang masih dipegang atau masih berjalan --}}
        <div class="card" id="hapus-akun">
            <h2 class="section-title">Hapus akun</h2>

            @if ($canDelete)
                <p class="text-sm text-muted">
                    Akun ini tidak memegang tiket aktif, jadi bisa dihapus. Riwayat tiketnya tetap tersimpan.
                </p>
            @else
                <p class="text-sm text-muted">Akun belum bisa dihapus karena tiket berikut masih aktif.</p>

                @if ($blockers['handling']->isNotEmpty())
                    <h3 class="blocker-title">Alihkan ke Technician lain</h3>
                    <ul class="blocker-list">
                        @foreach ($blockers['handling'] as $ticket)
                            <li>
                                <a href="{{ route('manager.tickets.show', $ticket) }}#penugasan" class="ticket-no">{{ $ticket->ticket_number }}</a>
                                @include('tickets.partials.status-badge', ['status' => $ticket->status])
                                <span class="blocker-ticket-title">{{ $ticket->title }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($blockers['reported']->isNotEmpty())
                    <h3 class="blocker-title">Tunggu selesai atau dibatalkan (sebagai pelapor)</h3>
                    <ul class="blocker-list">
                        @foreach ($blockers['reported'] as $ticket)
                            <li>
                                <a href="{{ route('manager.tickets.show', $ticket) }}" class="ticket-no">{{ $ticket->ticket_number }}</a>
                                @include('tickets.partials.status-badge', ['status' => $ticket->status])
                                <span class="blocker-ticket-title">{{ $ticket->title }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endif
        </div>
        </div>
    </div>
@endsection
