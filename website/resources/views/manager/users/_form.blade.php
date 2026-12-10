{{-- Field form akun, dipakai bersama halaman tambah dan edit. Butuh $user, $roles, $roleLocked. --}}
{{-- Keterangan arti tanda bintang (kolom wajib) --}}
<p class="form-required-note">Kolom bertanda <span aria-hidden="true">*</span> wajib diisi.</p>

<div class="form-group">
    <label for="name" class="form-label">Nama</label>
    <input id="name" name="name" type="text" maxlength="100" required
           value="{{ old('name', $user->name) }}"
           class="form-input @error('name') is-invalid @enderror">
    @error('name')
        <p class="form-error">{{ $message }}</p>
    @enderror
</div>

<div class="form-group">
    <label for="email" class="form-label">Email</label>
    <input id="email" name="email" type="email" maxlength="255" required autocomplete="off"
           value="{{ old('email', $user->email) }}"
           class="form-input @error('email') is-invalid @enderror">
    @error('email')
        <p class="form-error">{{ $message }}</p>
    @enderror
</div>

<div class="form-group">
    <label for="role" class="form-label">Role</label>
    @if ($roleLocked)
        {{-- Role dikunci: tetap dikirim sebagai hidden agar validasi berjalan, server juga memeriksa ulang --}}
        <input type="hidden" name="role" value="{{ $user->role->value }}">
        <p class="detail-text">{{ ucfirst($user->role->value) }}</p>
        <p class="form-hint">Role tidak bisa diubah karena akun ini sudah terkait dengan tiket.</p>
    @else
        <select id="role" name="role" required class="form-input @error('role') is-invalid @enderror">
            @foreach ($roles as $role)
                <option value="{{ $role->value }}" @selected(old('role', $user->role?->value) === $role->value)>{{ ucfirst($role->value) }}</option>
            @endforeach
        </select>
    @endif
    @error('role')
        <p class="form-error">{{ $message }}</p>
    @enderror
</div>

<div class="form-grid">
    <div class="form-group">
        <label for="password" class="form-label">
            {{ $user->exists ? 'Password baru' : 'Password awal' }}
            @if ($user->exists)
                <span class="text-muted">(kosongkan jika tidak direset)</span>
            @endif
        </label>
        {{-- Password tidak pernah diisi ulang dari old() maupun dari database --}}
        <input id="password" name="password" type="password" minlength="8" autocomplete="new-password"
               @required(! $user->exists)
               class="form-input @error('password') is-invalid @enderror">
        @error('password')
            <p class="form-error">{{ $message }}</p>
        @enderror
    </div>

    <div class="form-group">
        <label for="password_confirmation" class="form-label">Konfirmasi password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" minlength="8"
               autocomplete="new-password" @required(! $user->exists) class="form-input">
    </div>
</div>
<p class="form-hint">Minimal 8 karakter. Serahkan password kepada pengguna secara langsung; password tidak bisa dilihat lagi setelah disimpan.</p>
