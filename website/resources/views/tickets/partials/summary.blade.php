{{-- Kartu ringkasan jumlah tiket (dashboard dan laporan).
     Variabel:
     - $counts    : [nilai status => jumlah] untuk SEMUA status
     - $statuses  : list TicketStatus yang dibuat kartunya
     - $route     : nama route daftar tiket untuk tautan filter (null = kartu tanpa tautan)
     - $showTotal : tampilkan kartu "Total tiket" di depan (bawaan true) --}}
@php
    use App\Enums\TicketStatus;

    $route = $route ?? null;
    $showTotal = $showTotal ?? true;

    // Ikon dan keterangan singkat tiap status
    $meta = [
        TicketStatus::Open->value => ['inbox', 'Menunggu penugasan'],
        TicketStatus::Assigned->value => ['user', 'Menunggu dikerjakan'],
        TicketStatus::InProgress->value => ['clock', 'Sedang ditangani'],
        TicketStatus::Resolved->value => ['check-circle', 'Sudah selesai'],
        TicketStatus::Cancelled->value => ['x-circle', 'Dibatalkan pelapor'],
    ];

    $cancelled = $counts[TicketStatus::Cancelled->value] ?? 0;
    $cardCount = count($statuses) + ($showTotal ? 1 : 0);
    $gridClass = match (true) {
        $cardCount >= 5 => 'kpi-grid-5',
        $cardCount === 3 => 'kpi-grid-3',
        default => '',
    };
@endphp

<section class="kpi-grid {{ $gridClass }}" aria-label="Ringkasan tiket">
    @if ($showTotal)
        @php $tag = $route ? 'a' : 'div'; @endphp
        <{{ $tag }} @if ($route) href="{{ route($route) }}" @endif class="kpi">
            <div class="kpi-head">
                <h2 class="kpi-label">Total tiket</h2>
                @include('layouts.partials.icon', ['name' => 'ticket'])
            </div>
            <div class="kpi-body">
                <p class="kpi-value">{{ array_sum($counts) }}</p>
                <span class="kpi-caption">{{ $cancelled }} dibatalkan</span>
            </div>
        </{{ $tag }}>
    @endif

    @foreach ($statuses as $status)
        @php
            [$icon, $caption] = $meta[$status->value];
            $tag = $route ? 'a' : 'div';
        @endphp
        <{{ $tag }} @if ($route) href="{{ route($route, ['status' => $status->value]) }}" @endif
            class="kpi kpi-{{ $status->value }}">
            <div class="kpi-head">
                <h2 class="kpi-label">{{ $status->label() }}</h2>
                @include('layouts.partials.icon', ['name' => $icon])
            </div>
            <div class="kpi-body">
                <p class="kpi-value">{{ $counts[$status->value] ?? 0 }}</p>
                <span class="kpi-caption">{{ $caption }}</span>
            </div>
        </{{ $tag }}>
    @endforeach
</section>
