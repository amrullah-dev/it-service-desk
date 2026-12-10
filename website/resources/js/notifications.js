/**
 * Lonceng notifikasi di top bar (resources/views/layouts/partials/notifications.blade.php).
 *
 * - Mengambil /notifications/feed saat halaman dibuka lalu setiap 30 detik
 *   (dijeda saat tab tidak terlihat, langsung dicek lagi saat tab kembali aktif).
 * - Notifikasi yang lebih baru dari yang terakhir dilihat muncul sebagai toast.
 *   Penanda "terakhir dilihat" disimpan di localStorage per pengguna, sehingga
 *   notifikasi yang sama tidak muncul lagi saat pindah halaman.
 * - Klik item: tandai dibaca (POST) lalu buka halaman tiket.
 * - Polling berhenti jika sesi habis atau akun dinonaktifkan (respons bukan JSON).
 * Semua teks dari server dimasukkan lewat textContent (aman dari XSS).
 */
import { toast } from './toast';

const POLL_MS = 30_000;
const MAX_TOASTS = 3;

const root = document.querySelector('[data-notifications]');

if (root) {
    const toggle = root.querySelector('[data-notif-toggle]');
    const panel = root.querySelector('[data-notif-panel]');
    const list = root.querySelector('[data-notif-list]');
    const badge = root.querySelector('[data-notif-badge]');
    const readAllButton = root.querySelector('[data-notif-read-all]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const seenKey = `notif-last-seen:${root.dataset.userId}`;

    let timer = null;
    let stopped = false;
    let lastCount = Number(badge.textContent) || 0;

    const request = async (url, method = 'GET') => {
        const response = await fetch(url, {
            method,
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
            credentials: 'same-origin',
        });
        const isJson = response.headers.get('content-type')?.includes('application/json');
        if (!response.ok || !isJson) {
            throw Object.assign(new Error('notification request failed'), { status: response.status, fatal: !isJson || [401, 403, 419].includes(response.status) });
        }
        return response.json();
    };

    const setCount = (count) => {
        badge.hidden = count === 0;
        badge.textContent = count > 9 ? '9+' : String(count);
        toggle.setAttribute('aria-label', count ? `Notifikasi, ${count} belum dibaca` : 'Notifikasi');
        if (count > lastCount) {
            badge.classList.remove('is-bumped');
            void badge.offsetWidth; // ulangi animasi
            badge.classList.add('is-bumped');
        }
        lastCount = count;
    };

    const render = (items) => {
        list.replaceChildren();

        if (items.length === 0) {
            const empty = document.createElement('li');
            empty.className = 'notif-empty';
            empty.textContent = 'Belum ada notifikasi.';
            list.append(empty);
            return;
        }

        for (const item of items) {
            const li = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `notif-item${item.read ? '' : ' is-unread'}`;
            button.innerHTML = '<span class="notif-dot" aria-hidden="true"></span><span class="notif-body"><span class="notif-title"></span><span class="notif-message"></span><span class="notif-time"></span></span>';
            button.querySelector('.notif-title').textContent = item.title;
            button.querySelector('.notif-message').textContent = item.message;
            button.querySelector('.notif-time').textContent = item.time;
            button.addEventListener('click', () => open(item));
            li.append(button);
            list.append(li);
        }
    };

    const announceNew = (items) => {
        const newest = items[0]?.created_at ?? null;
        const lastSeen = localStorage.getItem(seenKey);

        // Pertama kali di perangkat ini: jadikan patokan tanpa memunculkan toast lama
        if (lastSeen !== null) {
            const fresh = items.filter((item) => !item.read && item.created_at > lastSeen);
            fresh.slice(0, MAX_TOASTS).forEach((item) => toast({ type: 'info', title: item.title, message: item.message }));
            if (fresh.length > MAX_TOASTS) {
                toast({ type: 'info', message: `dan ${fresh.length - MAX_TOASTS} notifikasi lainnya.` });
            }
        }
        if (newest && (lastSeen === null || newest > lastSeen)) {
            localStorage.setItem(seenKey, newest);
        }
    };

    const stop = () => {
        stopped = true;
        clearTimeout(timer);
    };

    const refresh = async () => {
        if (stopped) return;
        clearTimeout(timer);
        try {
            const { data } = await request(root.dataset.feedUrl);
            setCount(data.unread_count);
            render(data.items);
            announceNew(data.items);
        } catch (error) {
            if (error.fatal) {
                stop();
                return;
            }
            console.warn('Gagal memuat notifikasi', error);
        }
        if (!document.hidden) {
            timer = setTimeout(refresh, POLL_MS);
        }
    };

    const open = async (item) => {
        try {
            const { data } = await request(item.read_url, 'POST');
            window.location.href = data.url;
        } catch {
            toast({ type: 'error', message: 'Notifikasi gagal dibuka. Muat ulang halaman lalu coba lagi.' });
        }
    };

    const setPanel = (show) => {
        panel.hidden = !show;
        toggle.setAttribute('aria-expanded', String(show));
    };

    toggle.addEventListener('click', (event) => {
        event.preventDefault(); // tanpa JavaScript tetap menuju halaman notifikasi
        const show = panel.hidden;
        setPanel(show);
        if (show) refresh();
    });

    readAllButton.addEventListener('click', async () => {
        try {
            await request(root.dataset.readAllUrl, 'POST');
            await refresh();
        } catch {
            toast({ type: 'error', message: 'Gagal menandai notifikasi. Coba lagi.' });
        }
    });

    document.addEventListener('click', (event) => {
        if (!panel.hidden && !root.contains(event.target)) setPanel(false);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden) {
            setPanel(false);
            toggle.focus();
        }
    });

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            clearTimeout(timer);
        } else {
            refresh();
        }
    });

    refresh();
}
