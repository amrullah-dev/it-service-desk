# IT Service Desk

Aplikasi web untuk mencatat, menangani, memantau, dan melaporkan permintaan bantuan IT dalam satu alur kerja yang terdokumentasi. Terdiri dari website Laravel dengan REST API, dan MCP Server terpisah yang memakai REST API tersebut (sembilan MCP tools).

## Tampilan

| Dashboard Manager | Monitoring tiket |
| --- | --- |
| ![Dashboard Manager](docs/screenshots/dashboard-manager.png) | ![Monitoring tiket](docs/screenshots/tickets.png) |

| Laporan | Detail tiket Technician |
| --- | --- |
| ![Laporan](docs/screenshots/reports.png) | ![Detail tiket](docs/screenshots/ticket-detail.png) |

Data pada gambar berasal dari `DemoSeeder`.

## Fitur

| Peran | Kemampuan |
| --- | --- |
| **Employee** | Membuat tiket (kategori, prioritas, lampiran opsional), melihat tiket sendiri beserta riwayatnya, mengubah atau membatalkan tiket selama masih `open`, memberi komentar publik |
| **Technician** | Melihat tiket yang ditugaskan, memulai penanganan, menulis komentar publik dan catatan internal, menyelesaikan tiket dengan catatan penyelesaian |
| **Manager** | Memantau seluruh tiket (filter dan pencarian), menugaskan atau mengganti Technician, mengubah prioritas, melihat laporan, mengelola kategori serta akun Employee/Technician |

Fitur lain:

- Notifikasi lonceng (Laravel Notifications, channel database) untuk tiket baru, penugasan, perubahan status, dan komentar.
- Activity log untuk setiap perubahan penting dan riwayat penugasan Technician.
- REST API v1 dengan Laravel Sanctum Bearer Token (berlaku 24 jam).

Manager tidak membuat tiket. Akun Manager pertama dibuat lewat seeder.

### Alur status tiket

```text
open ──(Manager menugaskan)──▶ assigned ──(Technician mulai)──▶ in_progress ──(Technician selesai)──▶ resolved
  │                                ▲                                  │
  └─(Employee batal)─▶ cancelled   └──(Manager mengganti Technician)──┘
```

`resolved` dan `cancelled` adalah status akhir; belum ada fitur reopen.

## Teknologi

- **Backend:** PHP 8.2+, Laravel 12, Laravel Sanctum 4
- **Database:** MySQL / MariaDB
- **Frontend:** Blade, Tailwind CSS 4, Vite, JavaScript tanpa framework
- **MCP Server:** PHP 8.2+ standalone dengan Official MCP PHP SDK (`mcp/sdk` 0.10) dan transport Streamable HTTP; berkomunikasi lewat REST API, tidak mengakses database langsung

## Struktur repository

```text
it-service-desk/
├── website/        # Laravel 12: website, REST API, database, business logic
│   ├── app/        # Controllers, Requests, Services, Policies, Models, Notifications
│   ├── docs/postman/  # Postman collection dan environment REST API v1
│   ├── routes/     # web.php (website) dan api.php (REST API v1)
│   └── tests/      # Feature test, termasuk tests/Feature/Security
└── mcp-server/     # MCP Server PHP (Streamable HTTP)
    ├── public/index.php  # Entry point HTTP
    └── src/              # Auth (validasi token), Laravel (client REST API), Tools (9 tool), Support
```

## Menjalankan secara lokal

### Kebutuhan

- PHP 8.2 atau lebih baru, dengan ekstensi `pdo_mysql`
- Composer 2
- Node.js dan npm
- MySQL atau MariaDB (misalnya bawaan XAMPP)

### Langkah instalasi

1. Clone repository lalu masuk ke folder website:

   ```bash
   git clone https://github.com/amrullah-dev/it-service-desk.git
   cd it-service-desk/website
   ```

2. Pasang dependensi:

   ```bash
   composer install
   npm install
   ```

3. Salin file environment dan buat application key:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. Buat database kosong bernama `it_service_desk`, lalu sesuaikan `DB_*` di `.env` bila perlu.

5. Isi kredensial akun awal di `.env`. Nilainya kosong di `.env.example` dan **jangan pernah di-commit**:

   | Variabel | Fungsi |
   | --- | --- |
   | `SEED_MANAGER_NAME`, `SEED_MANAGER_EMAIL` | Identitas akun Manager pertama |
   | `SEED_MANAGER_PASSWORD` | Password akun Manager pertama (wajib) |
   | `SEED_SAMPLE_PASSWORD` | Password akun contoh Employee/Technician (wajib saat `APP_ENV=local`) |

6. Jalankan migration dan seeder:

   ```bash
   php artisan migrate --seed
   ```

   Seeder membuat empat kategori awal (Hardware, Software, Network, Account & Access) dan akun Manager pertama. Khusus saat `APP_ENV=local`, seeder juga membuat akun contoh: `employee1@itservicedesk.test`, `employee2@itservicedesk.test`, `technician1@itservicedesk.test`, dan `technician2@itservicedesk.test`.

7. Build aset frontend lalu jalankan server:

   ```bash
   npm run build
   php artisan serve
   ```

   Buka `http://127.0.0.1:8000` lalu login dengan salah satu akun di atas. Untuk pengembangan dengan hot reload, jalankan `npm run dev` di terminal terpisah.

## MCP Server

MCP Server berjalan terpisah dan hanya memanggil REST API Laravel. Setiap request MCP wajib membawa **token Sanctum milik pengguna sendiri** di header `Authorization: Bearer <token>`. Token itu diperoleh dari `POST /api/v1/auth/login` dan boleh disalin apa adanya, termasuk awalan `ID|`. MCP Server memvalidasi token lewat `GET /api/v1/auth/me`, lalu meneruskannya ke setiap panggilan API. Hak akses tetap ditentukan Laravel.

```bash
cd mcp-server
composer install
cp .env.example .env          # sesuaikan LARAVEL_API_URL bila Laravel tidak di port 8001
php -S 127.0.0.1:8100 -t public public/index.php
```

- Endpoint MCP: `http://127.0.0.1:8100/`.
- Server ini memakai Bearer token biasa, bukan OAuth, sehingga tidak menyediakan dokumen discovery OAuth (`/.well-known/*` dibalas `404`).
- Request tanpa token, dengan token salah atau kedaluwarsa, atau milik akun nonaktif dibalas `401`.
- Setiap request dicatat di `mcp-server/storage/logs/mcp.log` (method, path, status, dan ada/tidaknya token; isi token tidak pernah dicatat).
- Session MCP hanya bisa dipakai oleh pengguna yang membukanya.
- Token berlaku 24 jam; setelah itu buat token baru dan perbarui header di MCP client.

### Menghubungkan Claude Code (token lewat Artisan)

Dari folder `website`, buat token baru untuk salah satu role. Perintah ini hanya bisa dijalankan saat `APP_ENV=local`:

```powershell
php artisan mcp:token            # employee (akun employee1)
php artisan mcp:token technician # akun technician1
php artisan mcp:token manager    # akun Manager dari SEED_MANAGER_EMAIL
```

Command mencabut token `mcp-cli` lama milik akun itu (kecuali diberi `--keep`), lalu mencetak:

- perintah `claude mcp remove itsd` dan `claude mcp add --transport http itsd ... --header "Authorization: Bearer <token>"`, untuk dijalankan dari folder proyek;
- blok JSON format `mcpServers` untuk client MCP lain.

Opsi lain:

- `--email=...` memakai akun tertentu; role-nya diambil dari database.
- `--url=...` mengganti URL MCP Server, misalnya URL tunnel.
- `--name=...` mengganti nama server di Claude Code.

Contoh konfigurasi tanpa token ada di [`mcp-client-config.example.json`](mcp-client-config.example.json): satu entri lokal dan satu template URL tunnel. Salin menjadi `mcp-client-config.json` atau `.mcp.json`, lalu ganti `<TOKEN>`. Kedua nama file itu sudah di-gitignore. Token tidak boleh di-commit.

### Client MCP berbasis browser (CORS)

Secara bawaan MCP Server menolak request lintas origin dari browser. Untuk client MCP yang berjalan di browser, isi daftar origin yang diizinkan di `mcp-server/.env` (dipisahkan koma, lengkap dengan skema dan port):

```dotenv
MCP_ALLOWED_ORIGINS=http://localhost:6274,https://client.contoh.com
```

Origin yang terdaftar mendapat header CORS yang sesuai; header yang boleh dikirim termasuk `Authorization`, `Content-Type`, dan `Mcp-Session-Id`, dan `Mcp-Session-Id` dibuka agar bisa dibaca client. Origin lain tetap ditolak `403`. Token Bearer tetap wajib di setiap request.

### Mencoba dengan MCP Inspector

Ambil token salah satu role lewat Postman (request **Login sebagai …**), simpan di variabel PowerShell supaya tidak tercatat di riwayat, lalu jalankan Inspector:

```powershell
$env:ITSD_TOKEN = Read-Host "Token"
npx @modelcontextprotocol/inspector@2.13.0 --server-url http://127.0.0.1:8100/ --transport http --header "Authorization: Bearer $env:ITSD_TOKEN"
```

Versi 2.13.0 dipakai karena Inspector terbaru (2.18) mensyaratkan Node `^24.22.1`. Untuk cek cepat tanpa browser, pakai mode CLI:

```powershell
npx @modelcontextprotocol/inspector@2.13.0 --cli http://127.0.0.1:8100/ --transport http --method tools/list --header "Authorization: Bearer $env:ITSD_TOKEN"
```

### Sembilan MCP tools

`tools/list` hanya menampilkan tiga tool sesuai role pemilik token. Argumen memakai nama field API, sedangkan deskripsinya berbahasa Indonesia.

| Role | Tool | Fungsi |
| --- | --- | --- |
| Employee | `buat_tiket` | Membuat tiket (`category` boleh berupa nama kategori) |
| Employee | `daftar_tiket_saya` | Daftar tiket sendiri; isi `ticket_id` untuk detail |
| Employee | `kelola_tiket_saya` | `action` `update` (field yang tidak diisi tetap) atau `cancel`, selama tiket masih `open` |
| Technician | `daftar_tiket_teknisi` | Daftar tiket yang ditugaskan; isi `ticket_id` untuk detail dengan catatan internal |
| Technician | `update_penanganan_tiket` | `action` `start` atau `note` (catatan internal) |
| Technician | `selesaikan_tiket` | Menyelesaikan tiket `in_progress` dengan `resolution_note` |
| Manager | `monitoring_tiket` | Pencarian dan filter seluruh tiket; isi `ticket_id` untuk detail |
| Manager | `kelola_penugasan_tiket` | `action` `list_technicians` atau `assign` (`note` wajib saat mengganti Technician) |
| Manager | `laporan_service_desk` | Laporan per status, prioritas, kategori, dan performa Technician (`from`/`to` YYYY-MM-DD) |

Penolakan dari Laravel (403, 404, 422) dikembalikan sebagai hasil tool berstatus error dengan pesan Laravel, misalnya `[404] Data tidak ditemukan.`

## REST API v1

- Base URL: `/api/v1`
- Autentikasi: `POST /api/v1/auth/login` dengan body `{"email", "password", "device_name"}` mengembalikan token. Kirim token di header `Authorization: Bearer <token>`.
- Selalu kirim header `Accept: application/json`.
- Format respons sukses: `{"data": ..., "message": "..."}`. Daftar berhalaman menambahkan `meta` (`current_page`, `per_page`, `total`, `last_page`).

| Kelompok | Endpoint |
| --- | --- |
| Auth | `POST /auth/login`, `GET /auth/me`, `POST /auth/logout` |
| Employee | `GET/POST /employee/tickets`, `GET/PUT /employee/tickets/{id}`, `POST /employee/tickets/{id}/cancel`, `POST /employee/tickets/{id}/comments` |
| Technician | `GET /technician/tickets`, `GET /technician/tickets/{id}`, `PATCH /technician/tickets/{id}/handling`, `POST /technician/tickets/{id}/resolve`, `POST /technician/tickets/{id}/comments` |
| Manager | `GET /manager/tickets`, `GET /manager/tickets/{id}`, `POST /manager/tickets/{id}/assign`, `GET /manager/technicians`, `GET /manager/reports`, CRUD `/manager/categories`, CRUD `/manager/users` dan `PATCH /manager/users/{id}/status` |
| Shared | `GET /tickets/{id}/comments`, `GET /tickets/{id}/activities`, `GET /categories/active` |

Kode status yang perlu diketahui:

| Kode | Arti |
| --- | --- |
| `401` | Token tidak ada, salah, atau kedaluwarsa |
| `403` | Akun nonaktif (token langsung dicabut), role tidak sesuai, atau aksi tidak diizinkan pada status tiket saat ini |
| `404` | Data tidak ada atau di luar hak akses (misalnya tiket milik orang lain) |
| `422` | Isian tidak valid (`errors`) atau aturan bisnis dilanggar (`message`) |

Lampiran tidak bisa diunggah lewat API; respons hanya memuat `has_attachment`.

### Postman

Import `website/docs/postman/IT-Service-Desk-API-v1.postman_collection.json` dan `website/docs/postman/IT-Service-Desk-Local.postman_environment.json`. Isi variabel `manager_password` dan `sample_password` di environment Postman (jangan di file). Request login otomatis menyimpan token, dan ID tiket, kategori, serta pengguna tersimpan otomatis dari respons.

## Pengujian

```bash
cd website
php artisan test
```

Test memakai `DatabaseTransactions`: setiap test di-rollback, tetapi berjalan di database yang dikonfigurasi di `.env`. Folder `tests/Feature/Security` berisi:

- matriks akses semua route web dan API untuk tamu dan setiap role;
- pemeriksaan kebocoran catatan internal ke Employee;
- pemeriksaan field sensitif di respons API;
- uji CSRF;
- uji urutan otorisasi sebelum validasi.

### MCP Server

```bash
cd mcp-server
composer test               # unit test: Laravel ditiru, tidak butuh server
composer test:integration   # uji integrasi: Laravel (8001) dan MCP Server (8100) harus berjalan
```

- **Unit test** (`tests/Unit`) menjalankan protokol MCP lengkap dengan Laravel tiruan. Yang diuji: autentikasi token, tepat 9 tool (3 per role), penolakan argumen identitas (`role`, `user_id`, dan sejenisnya), pemetaan argumen ke endpoint, serta penerusan error 403/404/422.
- **Uji integrasi** (`tests/Integration/mcp_e2e.php`) membuat akun uji sementara `e2e-mcp-*@itservicedesk.test` dan menjalankan alur sembilan tool ke server sungguhan. Uji ini juga mencakup token kedaluwarsa, token setelah logout, dan akun yang dinonaktifkan di tengah session. Setelah selesai, token dicabut dan akun di-soft-delete, tetapi tiket uji tetap tersimpan di database.

## Keamanan

- Otorisasi selalu dicek di backend berdasarkan user yang terautentikasi dan role dari database, bukan dari input request.
- Employee hanya bisa mengakses tiket miliknya, dan Technician hanya tiket yang ditugaskan kepadanya. Catatan internal dan catatan penugasan tidak pernah dikirim ke Employee.
- Lampiran disimpan di disk privat dan hanya bisa diunduh oleh pihak yang berhak melihat tiketnya.
- Data pengguna dan kategori yang masih direferensikan dinonaktifkan atau di-soft-delete, tidak dihapus permanen.
- Jangan commit `.env` atau kredensial apa pun.
