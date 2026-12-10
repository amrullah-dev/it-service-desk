/**
 * Notifikasi popup (toast) di atas tengah layar.
 *
 * - Toast dari server (pesan flash) sudah ada di HTML: di sini diberi animasi dan tombol tutup.
 * - Toast bertanda data-toast-autoclose (sukses/info) hilang sendiri setelah 5 detik,
 *   dijeda saat kursor di atasnya. Toast error/peringatan tetap tampil sampai ditutup.
 * - Toast baru dari JavaScript: window.toast({ type: 'success'|'error'|'warning'|'info', message, title? }).
 *   Teks dimasukkan lewat textContent sehingga aman dari XSS.
 */
import { icon } from './icons';

const AUTOCLOSE_MS = 5000;
const ICONS = { success: 'check-circle', error: 'x-circle', warning: 'exclamation-triangle', info: 'information-circle' };

function dismiss(toast) {
    if (toast.classList.contains('is-leaving')) {
        return;
    }
    toast.classList.add('is-leaving');
    toast.addEventListener('animationend', () => toast.remove(), { once: true });
    // Cadangan jika animasi dimatikan (prefers-reduced-motion)
    setTimeout(() => toast.remove(), 300);
}

function startAutoclose(toast) {
    const progress = toast.querySelector('.toast-progress');
    let remaining = AUTOCLOSE_MS;
    let startedAt = Date.now();
    let timer = setTimeout(() => dismiss(toast), remaining);

    if (progress) {
        progress.style.animation = `toast-progress ${AUTOCLOSE_MS}ms linear forwards`;
    }

    toast.addEventListener('mouseenter', () => {
        clearTimeout(timer);
        remaining -= Date.now() - startedAt;
        if (progress) progress.style.animationPlayState = 'paused';
    });
    toast.addEventListener('mouseleave', () => {
        startedAt = Date.now();
        timer = setTimeout(() => dismiss(toast), Math.max(remaining, 800));
        if (progress) progress.style.animationPlayState = 'running';
    });
}

function enhance(toast) {
    toast.querySelector('[data-toast-close]')?.addEventListener('click', () => dismiss(toast));
    if (toast.hasAttribute('data-toast-autoclose')) {
        startAutoclose(toast);
    }
}

function stack() {
    let element = document.querySelector('[data-toast-stack]');
    if (!element) {
        element = document.createElement('div');
        element.className = 'toast-stack';
        element.dataset.toastStack = '';
        element.setAttribute('aria-live', 'polite');
        document.body.append(element);
    }
    return element;
}

export function toast({ type = 'info', message, title = null }) {
    const element = document.createElement('div');
    const autoclose = type === 'success' || type === 'info';
    element.className = `toast toast-${type}`;
    element.setAttribute('role', autoclose ? 'status' : 'alert');
    element.dataset.toast = '';
    if (autoclose) element.dataset.toastAutoclose = '';

    element.innerHTML = `
        <span class="toast-icon">${icon(ICONS[type] ?? ICONS.info)}</span>
        <p class="toast-message"></p>
        <button type="button" class="toast-close" data-toast-close aria-label="Tutup notifikasi">${icon('x-mark')}</button>
        ${autoclose ? '<span class="toast-progress" aria-hidden="true"></span>' : ''}`;

    const text = element.querySelector('.toast-message');
    if (title) {
        const strong = document.createElement('strong');
        strong.className = 'toast-title';
        strong.textContent = title;
        text.append(strong);
    }
    text.append(document.createTextNode(message));

    stack().append(element);
    enhance(element);

    return element;
}

window.toast = toast;

document.querySelectorAll('[data-toast]').forEach(enhance);
