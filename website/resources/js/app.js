// Titik masuk JavaScript aplikasi (dibundel oleh Vite)
import './bootstrap';

// Font di-host sendiri dari node_modules (tanpa request ke server luar):
// Inter untuk seluruh UI, Source Code Pro (500) untuk nomor tiket
import '@fontsource-variable/inter';
import '@fontsource/source-code-pro/500.css';
// Plus Jakarta Sans untuk judul halaman, judul kartu, dan angka KPI
import '@fontsource-variable/plus-jakarta-sans';

// Buka/tutup sidebar di layar kecil
import './sidebar';

// Tombol lihat/sembunyikan password (halaman login)
import './password-toggle';

// Notifikasi popup (toast) untuk pesan flash; window.toast() untuk modul lain
import './toast';

// Modal konfirmasi untuk form dengan atribut data-confirm.
// Diimpor sebelum submit-loading agar kiriman yang dibatalkan tidak memicu spinner.
import './confirm';

// Spinner "Memproses..." dan cegah kirim ganda pada semua form
import './submit-loading';

// Area upload drag & drop untuk lampiran tiket
import './file-drop';

// Filter daftar terkirim otomatis (form dengan data-auto-filter)
import './auto-filter';

// Lonceng notifikasi: panel, polling 30 detik, dan toast untuk notifikasi baru
import './notifications';
