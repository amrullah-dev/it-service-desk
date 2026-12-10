/**
 * Modal konfirmasi sebelum submit form penting (menggantikan window.confirm).
 *
 * Pemakaian di Blade:
 *   <form ... data-confirm="Pesan konfirmasi"
 *        data-confirm-title="Judul (opsional)"
 *        data-confirm-button="Teks tombol (opsional, bawaan: teks tombol submit)">
 * Tombol aksi berwarna merah jika tombol submit memakai .btn-danger
 * atau form diberi data-confirm-variant="danger".
 *
 * Memakai elemen <dialog> bawaan browser: fokus terkunci di dalam modal,
 * Escape dan tombol Batal membatalkan. Tanpa JavaScript, form tetap terkirim
 * tanpa konfirmasi dan aturan tetap dicek di server.
 */
import { icon } from './icons';

let dialog;

function buildDialog() {
    dialog = document.createElement('dialog');
    dialog.className = 'modal';
    dialog.setAttribute('aria-labelledby', 'confirm-title');
    dialog.setAttribute('aria-describedby', 'confirm-message');
    dialog.innerHTML = `
        <form method="dialog">
            <div class="modal-body">
                <span class="modal-icon" data-confirm-icon></span>
                <div>
                    <h2 class="modal-title" id="confirm-title"></h2>
                    <p class="modal-message" id="confirm-message"></p>
                </div>
            </div>
            <div class="modal-actions">
                <button type="submit" value="cancel" class="btn-secondary" data-confirm-cancel>Batal</button>
                <button type="submit" value="confirm" data-confirm-ok></button>
            </div>
        </form>`;
    document.body.append(dialog);

    // Klik di luar kotak modal (backdrop) = batal
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close('cancel');
    });

    return dialog;
}

function ask(form, submitter) {
    const modal = dialog ?? buildDialog();
    const danger = form.dataset.confirmVariant === 'danger' || submitter?.classList.contains('btn-danger');
    const label = form.dataset.confirmButton || submitter?.textContent.trim() || 'Lanjutkan';

    modal.classList.toggle('is-danger', danger);
    modal.querySelector('[data-confirm-icon]').innerHTML = icon(danger ? 'exclamation-triangle' : 'question-mark-circle');
    modal.querySelector('#confirm-title').textContent = form.dataset.confirmTitle || 'Konfirmasi';
    modal.querySelector('#confirm-message').textContent = form.dataset.confirm;

    const ok = modal.querySelector('[data-confirm-ok]');
    ok.textContent = label;
    ok.className = danger ? 'btn-danger-solid' : 'btn-primary';

    return new Promise((resolve) => {
        modal.addEventListener('close', () => resolve(modal.returnValue === 'confirm'), { once: true });
        modal.returnValue = 'cancel';
        modal.showModal();
        // Fokus awal di Batal agar Enter tidak langsung menjalankan aksi berbahaya
        modal.querySelector('[data-confirm-cancel]').focus();
    });
}

document.addEventListener('submit', async (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) {
        return;
    }

    // Sudah dikonfirmasi: biarkan terkirim
    if (form.dataset.confirmed === 'true') {
        delete form.dataset.confirmed;
        return;
    }

    event.preventDefault();
    const submitter = event.submitter;

    if (await ask(form, submitter)) {
        form.dataset.confirmed = 'true';
        form.requestSubmit(submitter ?? undefined);
    }
});
