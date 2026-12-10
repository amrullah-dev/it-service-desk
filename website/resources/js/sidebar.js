/**
 * Sidebar di layar kecil (< lg).
 *
 * Tombol [data-sidebar-toggle] membuka/menutup sidebar dengan memasang atribut
 * data-sidebar-open di <body>; tampilannya diatur di resources/css/app.css.
 * Sidebar ditutup lagi saat backdrop diklik atau tombol Escape ditekan.
 * Di desktop sidebar selalu tampil, jadi skrip ini tidak berpengaruh.
 */
const body = document.body;
const toggle = document.querySelector('[data-sidebar-toggle]');

function setOpen(open) {
    body.toggleAttribute('data-sidebar-open', open);
    toggle?.setAttribute('aria-expanded', String(open));
}

toggle?.addEventListener('click', () => setOpen(!body.hasAttribute('data-sidebar-open')));

document.querySelector('[data-sidebar-close]')?.addEventListener('click', () => setOpen(false));

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && body.hasAttribute('data-sidebar-open')) {
        setOpen(false);
        toggle?.focus();
    }
});
