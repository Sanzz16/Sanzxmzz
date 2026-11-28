# Santrix — source InfinityFree

Website unduhan ini memakai PHP, HTML, CSS, dan JavaScript. Tidak memakai Next.js, Node.js, database, atau proses build. `index.php` merender halaman unduhan dan changelog. Browser mengambil feed rilis utama dari `https://sanzxcy-music-server.vercel.app/api/app`; jika feed tersebut tidak dapat dijangkau, situs menampilkan kondisi feed tidak tersedia dan tidak beralih ke data lokal.

## Memperbarui website yang sudah ada

1. Unggah isi arsip **`Santrix-InfinityFree-update-preserve-feed.zip`** ke folder `htdocs`/`public_html` domain. Paket pembaruan tidak berisi `data/status.json` atau `config.php`, sehingga tidak menimpa feed fallback dan kredensial panel yang sudah ada.
2. Pastikan `.htaccess` ikut terunggah. Feed Vercel mengizinkan pembacaan lintas-origin untuk `https://santrix.xo.je`; jika domain kanonis berbeda, origin CORS pada proyek Vercel harus diperbarui oleh pemilik proyek.
3. Uji `https://santrix.xo.je/`, `https://santrix.xo.je/api/status.php`, dan `https://santrix.xo.je/api/changelog.php`. Feed Vercel adalah satu-satunya sumber update dan changelog pada halaman publik; endpoint lokal `/api/status.php` tidak digunakan oleh halaman tersebut.
4. Jangan timpa atau menghapus `data/status.json` dan `config.php` ketika memperbarui source. Simpan salinan cadangan sebelum mengubah file hosting.

## Instalasi awal dan panel admin

1. Unggah isi folder website ke `htdocs`/`public_html`, bukan folder pembungkusnya. `index.php` menjadi halaman utama; `index.html` hanya pengalih kompatibilitas.
2. Buat password admin kuat. Buat `config.php` dari `config.example.php` dan isi hash `password_hash` yang dibuat secara lokal. Jangan unggah password asli atau file sementara pembuat hash.
3. Pastikan PHP dapat membaca dan menulis `data/status.json`. Buka `/api/status.php`; respons feed lokal yang sehat memuat `ok: true`.
4. Buka `/admin.php` lewat HTTPS bila memang perlu mengelola data lokal untuk kompatibilitas. Data yang dikelola panel ini tidak menjadi fallback pada halaman publik. Feed utama Vercel dan changelog aplikasi dikendalikan melalui panel owner di server Vercel.

Login PHP menggunakan hash password, sesi ketat, cookie `Secure`/`HttpOnly`/`SameSite=Strict`, regenerasi ID sesi, token CSRF, validasi input, dan pembatasan lima kegagalan login per alamat IP selama 15 menit. Catatan pembatasan percobaan disimpan sebagai hash di `data/.admin-login-attempts.json`; direktori `data/` harus tetap dilindungi oleh `.htaccess`.

## Feed rilis dan APK

Endpoint Vercel `/api/app` menyediakan objek `update` dan `changelog`. Halaman publik hanya menggunakan feed Vercel; jika feed tidak tersedia, halaman menunjukkan kondisi tidak tersedia dan tidak memakai data lokal. Endpoint PHP lokal dipertahankan untuk kompatibilitas/panel saja, bukan sebagai sumber publik. Field maintenance legacy tidak lagi dipublikasikan.

Tautan unduh harus berupa URL HTTPS langsung ke berkas yang path-nya berakhir `.apk`. Tautan beranda situs atau halaman GitHub Releases bukan tautan APK langsung. Tombol unduh akan tetap nonaktif jika file APK tidak tersedia atau URL tidak valid. Jangan mengarang URL unduhan.

Paket pembaruan tidak menyertakan `data/status.json` atau `config.php`. Jangan menimpa feed produksi dengan template dari arsip source.

## Sambungkan APK Android

Android dan situs membaca berita pengembangan, status update, dan changelog dari `https://sanzxcy-music-server.vercel.app/api/app` (alias lama `/api/status` diarahkan ke feed yang sama). Situs `https://santrix.xo.je/` tetap menjadi halaman unduhan dan tampilan changelog; Vercel adalah sumber datanya. Memperbarui website tidak otomatis membangun atau merilis APK.

## Musik Bersama online

Endpoint feed rilis Vercel bukan endpoint sesi Music Together. Percobaan terhadap `/v1/together/sessions` menghasilkan 404, sedangkan alamat WebSocket yang diberikan baru terbukti menerima handshake HTTP 101; kompatibilitas protokol sesi belum terverifikasi. Server 2 belum memiliki endpoint yang dikonfirmasi. Jangan memasang salah satu alamat tersebut sebagai server sesi yang berfungsi sampai API dan protokolnya cocok.

## Keamanan

- Jangan unggah atau commit `config.php`, password admin, signing keys, token, atau file `.env`.
- Source publik seperti HTML/CSS/JavaScript tidak dapat disembunyikan dengan jaminan “anti view source”. Lindungi tindakan sensitif di server melalui autentikasi, validasi, CSRF, pembatasan percobaan, dan izin file.
- Feed publik hanya berisi status rilis, URL unduhan, dan changelog. Jangan simpan data rahasia di `data/status.json`.
- `.htaccess` menonaktifkan directory listing, memblokir akses ke folder `data/` dan file sensitif, serta memasang header keamanan dasar.
- Gunakan HTTPS untuk panel. APK harus ditandatangani dengan kunci rilis yang sama agar dapat memasang pembaruan di atas versi lama. Source ini tidak menyertakan kredensial signing.
