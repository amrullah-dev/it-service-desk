/**
 * Tombol submit menampilkan spinner "Memproses..." dan tidak bisa diklik dua kali
 * setelah form dikirim, mencegah data ganda (misalnya tiket atau komentar dobel).
 *
 * Tidak berlaku untuk form yang dibatalkan (misalnya modal konfirmasi ditutup),
 * form method="dialog", atau form bertanda data-no-loading.
 */
const LABEL = 'Memproses...';

function setLoading(button) {
    button.dataset.originalHtml = button.innerHTML;
    button.style.minWidth = `${button.offsetWidth}px`;
    button.classList.add('is-loading');
    button.setAttribute('aria-busy', 'true');
    button.innerHTML = `<span class="btn-spinner" aria-hidden="true"></span><span>${LABEL}</span>`;
}

function restore(button) {
    if (button.dataset.originalHtml === undefined) return;
    button.innerHTML = button.dataset.originalHtml;
    delete button.dataset.originalHtml;
    button.classList.remove('is-loading');
    button.removeAttribute('aria-busy');
    button.style.minWidth = '';
    button.disabled = false;
}

document.addEventListener('submit', (event) => {
    const form = event.target;

    // form method="dialog" (tombol di modal) hanya menutup dialog, bukan kiriman ke server
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented || form.method === 'dialog' || 'noLoading' in form.dataset) {
        return;
    }

    // Kiriman kedua saat masih memproses: tolak
    if (form.dataset.submitting === 'true') {
        event.preventDefault();
        return;
    }
    form.dataset.submitting = 'true';

    const buttons = [...form.querySelectorAll('button[type="submit"], button:not([type])')];
    const submitter = event.submitter instanceof HTMLButtonElement ? event.submitter : buttons[0];

    if (submitter) setLoading(submitter);

    // Dinonaktifkan setelah data form terkumpul, agar name/value tombol tetap ikut terkirim
    setTimeout(() => buttons.forEach((button) => { button.disabled = true; }), 0);
});

// Kembali lewat tombol Back (bfcache): pulihkan tombol
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    document.querySelectorAll('form[data-submitting]').forEach((form) => {
        delete form.dataset.submitting;
        form.querySelectorAll('button').forEach(restore);
    });
});
