{{-- Riwayat aktivitas tiket (activity log) dengan detail lama -> baru.
     Membutuhkan $ticket->activities yang sudah di-load (beserta user).
     Teks disusun oleh App\Support\TicketActivityFormatter, bukan di Blade. --}}
@inject('formatter', 'App\Support\TicketActivityFormatter')
@php
    // Catatan penugasan hanya untuk Manager dan Technician, tidak untuk Employee (pelapor)
    $showNotes = ! auth()->user()->hasRole(\App\Enums\UserRole::Employee);
@endphp

<ol class="timeline">
    @forelse ($ticket->activities as $activity)
        @php $info = $formatter->describe($activity, $showNotes); @endphp
        <li class="timeline-item">
            <p class="timeline-title">
                <span class="font-medium">{{ $activity->user->name }}</span>
                {{ $info['summary'] }}
            </p>
            <p class="timeline-time">{{ $activity->created_at->translatedFormat('d M Y, H:i') }} WIB</p>

            @foreach ($info['changes'] as [$label, $old, $new])
                <p class="timeline-detail">
                    {{ $label }}: <span class="timeline-old">{{ $old }}</span>
                    <span aria-hidden="true">&rarr;</span><span class="sr-only">menjadi</span>
                    <span class="timeline-new">{{ $new }}</span>
                </p>
            @endforeach

            @if ($info['note'])
                <p class="timeline-note">{{ $info['note'] }}</p>
            @endif
        </li>
    @empty
        <li class="text-muted">Belum ada aktivitas.</li>
    @endforelse
</ol>
