/**
 * Tombol lihat/sembunyikan password.
 *
 * Pemakaian di Blade:
 *   <input id="password" type="password">
 *   <button type="button" data-password-toggle="password" aria-pressed="false">...</button>
 *
 * Tombol mengganti type input antara "password" dan "text", lalu memperbarui
 * aria-pressed dan aria-label agar status tombol terbaca pembaca layar.
 */
document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.dataset.passwordToggle);

    if (!(input instanceof HTMLInputElement)) {
        return;
    }

    button.addEventListener('click', () => {
        const show = input.type === 'password';

        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(show));
        button.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
    });
});
