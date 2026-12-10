{{-- Field form kategori, dipakai bersama oleh halaman tambah dan edit --}}
{{-- Keterangan arti tanda bintang (kolom wajib) --}}
<p class="form-required-note">Kolom bertanda <span aria-hidden="true">*</span> wajib diisi.</p>

<div class="form-group">
    <label for="name" class="form-label">Nama kategori</label>
    <input id="name" name="name" type="text" maxlength="100"
           value="{{ old('name', $category->name) }}"
           class="form-input @error('name') is-invalid @enderror" required>
    @error('name')
        <p class="form-error">{{ $message }}</p>
    @enderror
</div>

<div class="form-group">
    <label for="description" class="form-label">Deskripsi <span class="text-muted">(opsional)</span></label>
    <textarea id="description" name="description" rows="3" maxlength="1000"
              class="form-input @error('description') is-invalid @enderror">{{ old('description', $category->description) }}</textarea>
    @error('description')
        <p class="form-error">{{ $message }}</p>
    @enderror
</div>

<div class="form-group">
    <label class="form-checkbox">
        {{-- Nilai lama dari old() saat validasi gagal; jika tidak ada, pakai nilai model --}}
        <input type="checkbox" name="is_active" value="1"
               @checked(old('is_active', $category->is_active))>
        <span>Aktif (bisa dipilih saat membuat tiket)</span>
    </label>
</div>
