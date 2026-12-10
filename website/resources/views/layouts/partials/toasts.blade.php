{{--
    Notifikasi popup (toast) di atas tengah layar.
    Pesan flash dirender server agar tetap terbaca tanpa JavaScript;
    resources/js/toast.js menambahkan animasi, auto-tutup, dan tombol tutup.
    Toast baru dari JavaScript memakai window.toast({ type, message }).
--}}
<div class="toast-stack" data-toast-stack aria-live="polite">
    @if (session('success'))
        <div class="toast toast-success" role="status" data-toast data-toast-autoclose>
            <span class="toast-icon">@include('layouts.partials.icon', ['name' => 'check-circle'])</span>
            <p class="toast-message">{{ session('success') }}</p>
            <button type="button" class="toast-close" data-toast-close aria-label="Tutup notifikasi">
                @include('layouts.partials.icon', ['name' => 'x-mark'])
            </button>
            <span class="toast-progress" aria-hidden="true"></span>
        </div>
    @endif

    @if (session('error'))
        <div class="toast toast-error" role="alert" data-toast>
            <span class="toast-icon">@include('layouts.partials.icon', ['name' => 'x-circle'])</span>
            <p class="toast-message">{{ session('error') }}</p>
            <button type="button" class="toast-close" data-toast-close aria-label="Tutup notifikasi">
                @include('layouts.partials.icon', ['name' => 'x-mark'])
            </button>
        </div>
    @endif

    {{-- Validasi form gagal: pesan detail tetap di bawah tiap kolom --}}
    @if ($errors->any())
        <div class="toast toast-warning" role="alert" data-toast>
            <span class="toast-icon">@include('layouts.partials.icon', ['name' => 'exclamation-triangle'])</span>
            <p class="toast-message">Ada isian yang perlu diperbaiki. Periksa kolom yang ditandai merah.</p>
            <button type="button" class="toast-close" data-toast-close aria-label="Tutup notifikasi">
                @include('layouts.partials.icon', ['name' => 'x-mark'])
            </button>
        </div>
    @endif
</div>
