{{-- Daftar komentar tiket. Membutuhkan $comments (koleksi TicketComment yang sudah difilter sesuai hak akses). --}}
<ul class="comment-list">
    @forelse ($comments as $comment)
        <li class="comment-item {{ $comment->is_internal ? 'is-internal' : '' }}">
            <div class="comment-meta">
                <span class="font-medium text-slate-800">{{ $comment->user->name }}</span>
                <span class="comment-role">{{ ucfirst($comment->user->role->value) }}</span>
                {{-- Catatan internal hanya pernah dikirim ke view Technician/Manager --}}
                @if ($comment->is_internal)
                    <span class="badge badge-amber">Catatan internal</span>
                @endif
                <span>&middot; {{ $comment->created_at->translatedFormat('d M Y, H:i') }} WIB</span>
            </div>
            {{-- e() dulu untuk mencegah XSS, lalu baris baru menjadi <br> --}}
            <p class="comment-body">{!! nl2br(e($comment->message)) !!}</p>
        </li>
    @empty
        <li class="text-muted text-sm">Belum ada komentar.</li>
    @endforelse
</ul>
