{{-- Layout untuk halaman tamu (belum login): satu kartu besar di tengah layar --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — {{ config('app.name') }}</title>

    {{-- CSS dan JS dimuat lewat Vite dari resources/css dan resources/js --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="guest-body">
    <main class="auth">
        @yield('content')
    </main>
</body>
</html>
