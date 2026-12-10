{{-- Field form tiket, dipakai bersama oleh halaman buat dan edit --}}
@php
    use App\Enums\TicketPriority;
@endphp

{{-- Keterangan arti tanda bintang (kolom wajib) --}}
<p class="form-required-note">Kolom bertanda <span aria-hidden="true">*</span> wajib diisi.</p>

<div class="form-group">
    <label for="title" class="form-label">Judul</label>
    <input id="title" name="title" type="text" maxlength="150"
           value="{{ old('title', $ticket->title) }}"
           class="form-input @error('title') is-invalid @enderror"
           placeholder="Contoh: Laptop tidak bisa menyala" required>
    @error('title')
        <p class="form-error">{{ $message }}</p>
    @enderror
</div>

<div class="form-grid">
    <div class="form-group">
        <label for="category_id" class="form-label">Kategori</label>
        <select id="category_id" name="category_id"
                class="form-input @error('category_id') is-invalid @enderror" required>
            <option value="">— Pilih kategori —</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}"
                    @selected((string) old('category_id', $ticket->category_id) === (string) $category->id)>
                    {{ $category->name }}
                </option>
            @endforeach
        </select>
        @error('category_id')
            <p class="form-error">{{ $message }}</p>
        @enderror
    </div>

    <div class="form-group">
        <label for="priority" class="form-label">Prioritas</label>
        <select id="priority" name="priority"
                class="form-input @error('priority') is-invalid @enderror" required>
            <option value="">— Pilih prioritas —</option>
            @foreach (TicketPriority::cases() as $priority)
                <option value="{{ $priority->value }}"
                    @selected(old('priority', $ticket->priority?->value) === $priority->value)>
                    {{ $priority->label() }}
                </option>
            @endforeach
        </select>
        @error('priority')
            <p class="form-error">{{ $message }}</p>
        @enderror
    </div>
</div>

<div class="form-group">
    <label for="description" class="form-label">Deskripsi masalah</label>
    <textarea id="description" name="description" rows="6" maxlength="5000"
              class="form-input @error('description') is-invalid @enderror"
              placeholder="Jelaskan masalah, kapan mulai terjadi, dan langkah yang sudah dicoba." required>{{ old('description', $ticket->description) }}</textarea>
    @error('description')
        <p class="form-error">{{ $message }}</p>
    @enderror
</div>

<div class="form-group">
    <label for="attachment" class="form-label">
        Lampiran <span class="text-muted">(opsional — JPG, PNG, atau PDF, maks 2 MB)</span>
    </label>

    {{-- Saat edit: tampilkan lampiran yang sudah ada dan opsi menghapusnya --}}
    @if ($ticket->exists && $ticket->attachment_path)
        <div class="form-hint">
            Lampiran saat ini:
            <a href="{{ route('tickets.attachment', $ticket) }}" class="link">unduh</a>.
            Unggah file baru untuk menggantinya.
        </div>
        <label class="form-checkbox mb-2">
            <input type="checkbox" name="remove_attachment" value="1" @checked(old('remove_attachment'))>
            <span>Hapus lampiran saat ini</span>
        </label>
    @endif

    {{-- Area drag & drop (resources/js/file-drop.js). Input file asli menutupi area,
         jadi tanpa JavaScript tetap bisa klik untuk memilih file. --}}
    <div data-dropzone data-max-bytes="{{ 2 * 1024 * 1024 }}" data-extensions="jpg,jpeg,png,pdf">
        <div class="dropzone @error('attachment') is-invalid @enderror">
            <input id="attachment" name="attachment" type="file" accept=".jpg,.jpeg,.png,.pdf"
                   class="dropzone-input" aria-describedby="attachment-hint">
            <span class="dropzone-icon">@include('layouts.partials.icon', ['name' => 'arrow-up-tray'])</span>
            <p class="dropzone-text">Seret file ke sini atau <strong>pilih file</strong></p>
            <p class="dropzone-hint" id="attachment-hint">JPG, PNG, atau PDF, maksimal 2 MB</p>
        </div>

        <div class="dropzone-file" data-dropzone-file hidden>
            <span class="dropzone-thumb"></span>
            <div class="dropzone-meta">
                <p class="dropzone-name"></p>
                <p class="dropzone-size"></p>
            </div>
            <button type="button" class="btn-secondary btn-sm" data-dropzone-remove>Ganti / hapus</button>
        </div>

        <p class="form-error" data-dropzone-error role="alert" hidden></p>
    </div>
    @error('attachment')
        <p class="form-error">{{ $message }}</p>
    @enderror
</div>
