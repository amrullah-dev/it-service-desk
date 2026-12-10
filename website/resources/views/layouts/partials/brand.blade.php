{{-- Identitas aplikasi: ikon server dalam kotak navy + nama. Dipakai di sidebar dan halaman login. --}}
<span class="sidebar-mark" aria-hidden="true">@include('layouts.partials.icon', ['name' => 'server'])</span>
<span class="sidebar-name">{{ config('app.name') }}</span>
