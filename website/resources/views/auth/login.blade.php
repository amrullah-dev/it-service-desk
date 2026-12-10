{{-- Halaman login website (layout mengikuti CONTOH-DESAIN-LOGIN: ilustrasi di kiri, form di kanan) --}}
@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
    <div class="auth-card">
        {{-- Panel ilustrasi: maskot IT Service Desk (public/images/login-mascot.svg) --}}
        <section class="auth-visual" aria-hidden="true">
            <img src="{{ asset('images/login-mascot.svg') }}" alt="" class="auth-visual-image">
        </section>

        {{-- Panel form login --}}
        <section class="auth-form">
            <div class="auth-form-inner">
                <div class="auth-brand">
                    @include('layouts.partials.brand')
                </div>

                <header class="auth-header">
                    <h1 class="auth-title">Masuk ke akun Anda</h1>
                    <p class="auth-subtitle">Gunakan email dan password yang diberikan Manager IT.</p>
                </header>

                <form method="POST" action="{{ route('login.store') }}" class="auth-fields" novalidate>
                    {{-- Token CSRF wajib untuk semua form POST --}}
                    @csrf

                    <div class="form-group">
                        <label for="email" class="form-label">Email</label>
                        {{-- old('email') mengisi ulang email jika login gagal --}}
                        <input id="email" name="email" type="email" value="{{ old('email') }}" inputmode="email"
                               placeholder="nama@perusahaan.com"
                               class="form-input auth-input @error('email') is-invalid @enderror"
                               required autofocus autocomplete="username">
                        @error('email')
                            <p class="form-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="form-group">
                        <label for="password" class="form-label">Password</label>
                        <div class="auth-password">
                            {{-- Password tidak pernah diisi ulang --}}
                            <input id="password" name="password" type="password"
                                   class="form-input auth-input pr-11 @error('password') is-invalid @enderror"
                                   required autocomplete="current-password">
                            {{-- Tombol lihat/sembunyikan password (resources/js/password-toggle.js) --}}
                            <button type="button" class="auth-password-toggle" data-password-toggle="password"
                                    aria-pressed="false" aria-label="Tampilkan password">
                                <span class="icon-show">@include('layouts.partials.icon', ['name' => 'eye'])</span>
                                <span class="icon-hide">@include('layouts.partials.icon', ['name' => 'eye-slash'])</span>
                            </button>
                        </div>
                        @error('password')
                            <p class="form-error">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Ingat saya: sesi tetap tersimpan setelah browser ditutup --}}
                    <label class="form-checkbox">
                        <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                        <span>Ingat saya</span>
                    </label>

                    <button type="submit" class="btn-primary auth-submit">Masuk</button>
                </form>

                {{-- Tidak ada registrasi mandiri dan reset password via email (keputusan Task 03) --}}
                <p class="auth-help">
                    Belum punya akun atau lupa password? Hubungi Manager IT.
                </p>
            </div>
        </section>
    </div>
@endsection
