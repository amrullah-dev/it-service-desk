{{-- Status tiket: titik warna + label. Pemakaian: @include('tickets.partials.status-badge', ['status' => $ticket->status]) --}}
<span class="status status-{{ $status->value }}">{{ $status->label() }}</span>
