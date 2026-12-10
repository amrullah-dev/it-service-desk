/**
 * Filter daftar terkirim otomatis.
 *
 * Pemakaian: <form method="GET" data-auto-filter>
 * - select / date diganti: langsung dikirim
 * - kolom cari: dikirim 500 ms setelah berhenti mengetik
 * - tombol bertanda data-auto-filter-hide disembunyikan (tetap ada tanpa JavaScript)
 * Setelah halaman dimuat ulang, fokus dan posisi kursor di kolom cari dipulihkan
 * agar pengguna bisa lanjut mengetik.
 */
const DEBOUNCE_MS = 500;
const FOCUS_KEY = 'auto-filter-focus';

function submit(form, field) {
    if (field) {
        sessionStorage.setItem(FOCUS_KEY, JSON.stringify({ path: location.pathname, name: field.name }));
    }
    form.requestSubmit();
}

document.querySelectorAll('form[data-auto-filter]').forEach((form) => {
    form.querySelectorAll('[data-auto-filter-hide]').forEach((element) => { element.hidden = true; });

    let timer;
    form.addEventListener('input', (event) => {
        const field = event.target;
        if (!(field instanceof HTMLInputElement) || field.type !== 'search') return;

        clearTimeout(timer);
        timer = setTimeout(() => submit(form, field), DEBOUNCE_MS);
    });

    form.addEventListener('change', (event) => {
        const field = event.target;
        if (field instanceof HTMLSelectElement) {
            submit(form, null);
        }
    });

    // Pulihkan fokus kolom cari setelah dimuat ulang
    const saved = JSON.parse(sessionStorage.getItem(FOCUS_KEY) ?? 'null');
    sessionStorage.removeItem(FOCUS_KEY);
    if (saved?.path === location.pathname) {
        const field = form.elements.namedItem(saved.name);
        if (field instanceof HTMLInputElement) {
            field.focus();
            field.setSelectionRange(field.value.length, field.value.length);
        }
    }
});
