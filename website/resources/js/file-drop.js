/**
 * Area upload drag & drop untuk lampiran tiket.
 *
 * Markup (resources/views/employee/tickets/_form.blade.php):
 *   <div data-dropzone data-max-bytes="2097152" data-extensions="jpg,jpeg,png,pdf">
 *     <div class="dropzone"> <input type="file" class="dropzone-input"> ...teks... </div>
 *     <div data-dropzone-file hidden> ...preview... </div>
 *     <p data-dropzone-error hidden></p>
 *   </div>
 *
 * Input file asli menutupi area, jadi klik dan seret-lepas ditangani browser.
 * Di sini hanya: efek saat diseret, preview, dan cek tipe/ukuran sebelum dikirim.
 * Server tetap memvalidasi ulang (mimes dan max di TicketRequest).
 */
import { icon } from './icons';

function formatBytes(bytes) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(0)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`;
}

function setup(root) {
    const zone = root.querySelector('.dropzone');
    const input = root.querySelector('input[type="file"]');
    const filePanel = root.querySelector('[data-dropzone-file]');
    const errorText = root.querySelector('[data-dropzone-error]');
    const maxBytes = Number(root.dataset.maxBytes);
    const extensions = root.dataset.extensions.split(',');
    let previewUrl = null;

    const showError = (message) => {
        errorText.textContent = message;
        errorText.hidden = !message;
        zone.classList.toggle('is-invalid', Boolean(message));
    };

    const clear = () => {
        input.value = '';
        filePanel.hidden = true;
        zone.hidden = false;
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
    };

    const render = (file) => {
        const isImage = file.type.startsWith('image/');
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = isImage ? URL.createObjectURL(file) : null;

        const thumb = filePanel.querySelector('.dropzone-thumb');
        thumb.innerHTML = isImage ? '' : icon('document');
        if (isImage) {
            const img = document.createElement('img');
            img.src = previewUrl;
            img.alt = '';
            thumb.append(img);
        }
        filePanel.querySelector('.dropzone-name').textContent = file.name;
        filePanel.querySelector('.dropzone-size').textContent = formatBytes(file.size);
        filePanel.hidden = false;
        zone.hidden = true;
    };

    input.addEventListener('change', () => {
        const file = input.files?.[0];
        if (!file) {
            clear();
            return;
        }

        const extension = file.name.split('.').pop()?.toLowerCase() ?? '';
        if (!extensions.includes(extension)) {
            clear();
            showError('Lampiran harus berupa file JPG, PNG, atau PDF.');
            return;
        }
        if (file.size > maxBytes) {
            clear();
            showError(`Ukuran lampiran maksimal 2 MB (file ini ${formatBytes(file.size)}).`);
            return;
        }

        showError('');
        render(file);
    });

    root.querySelector('[data-dropzone-remove]').addEventListener('click', () => {
        clear();
        showError('');
        input.focus();
    });

    ['dragenter', 'dragover'].forEach((type) => zone.addEventListener(type, () => zone.classList.add('is-dragover')));
    ['dragleave', 'drop'].forEach((type) => zone.addEventListener(type, () => zone.classList.remove('is-dragover')));
}

document.querySelectorAll('[data-dropzone]').forEach(setup);
