{{-- Tabel tiket Technician. Butuh $tickets (dengan category dan reporter) dan $emptyText. --}}
<div class="table-wrapper">
    <table class="table">
        <thead>
            <tr>
                <th>Nomor</th>
                <th>Judul</th>
                <th>Pelapor</th>
                <th>Kategori</th>
                <th>Prioritas</th>
                <th>Status</th>
                <th>Dibuat</th>
                <th class="text-right">Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tickets as $ticket)
                <tr>
                    <td>
                        <a href="{{ route('technician.tickets.show', $ticket) }}" class="ticket-no">{{ $ticket->ticket_number }}</a>
                    </td>
                    <td class="cell-main">{{ $ticket->title }}</td>
                    <td>{{ $ticket->reporter->name }}</td>
                    <td>{{ $ticket->category->name }}</td>
                    <td>@include('tickets.partials.priority-badge', ['priority' => $ticket->priority])</td>
                    <td>@include('tickets.partials.status-badge', ['status' => $ticket->status])</td>
                    <td>{{ $ticket->created_at->format('d M Y H:i') }}</td>
                    <td class="text-right">
                        {{-- Aksi sesuai status; hak akses tetap dicek TicketPolicy (di sini dan di server) --}}
                        @can('startHandling', $ticket)
                            {{-- Assigned: langsung mulai penanganan dari daftar --}}
                            <form method="POST" action="{{ route('technician.tickets.start', $ticket) }}" class="inline"
                                  data-confirm="Mulai menangani tiket {{ $ticket->ticket_number }}? Status akan berubah menjadi In Progress.">
                                @csrf
                                <button type="submit" class="btn-primary btn-sm">Mulai penanganan</button>
                            </form>
                        @elsecan('resolve', $ticket)
                            {{-- In Progress: buka form penyelesaian (catatan wajib diisi di halaman detail) --}}
                            <a href="{{ route('technician.tickets.show', $ticket) }}#selesaikan" class="btn-secondary btn-sm">Selesaikan</a>
                        @else
                            <a href="{{ route('technician.tickets.show', $ticket) }}" class="btn-secondary btn-sm">Lihat</a>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="table-empty">{{ $emptyText }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
