{{-- Badge prioritas tiket. Pemakaian: @include('tickets.partials.priority-badge', ['priority' => $ticket->priority]) --}}
<span class="priority priority-{{ $priority->value }}">{{ $priority->label() }}</span>
