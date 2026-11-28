# Santrix Music — catatan perubahan source

## Perubahan utama

- Branding aplikasi dan tampilan About diarahkan ke Santrix Music serta solo developer `Sanzz16`.
- Tautan GitHub, website download/changelog, TikTok, Instagram, dan Telegram diselaraskan dengan konfigurasi pengguna.
- Build default memakai owner GitHub `Sanzz16` dan repository `Sanzxcy-Music`.
- Aplikasi melewati onboarding awal dan masuk langsung ke layar utama; izin tetap diminta saat fitur terkait digunakan.
- Deep link baru `santrix://together` ditambahkan. Decoder masih menerima `archivetune://together` untuk kompatibilitas tautan lama.
- Feed aplikasi memakai `https://sanzxcy-music-server.vercel.app/api/app`; field maintenance/early-access tidak dipublikasikan.
- Feed dan endpoint owner menolak URL rilis yang bukan HTTPS langsung berakhiran `.apk`.
- Website InfinityFree tetap berbasis PHP/HTML/JavaScript biasa dan memakai feed Vercel untuk update, berita, dan changelog.
- Owner/join yang sudah ada dipertahankan dengan autentikasi, pembatasan role, validasi input, rate limiting, dan sanitasi output.

## Validasi

- 81 test Node server lulus.
- Seluruh 317 file XML Android berhasil diparse.
- Seluruh file JavaScript server lulus `node --check`.
- Kompilasi Android belum dapat diselesaikan karena Gradle Wrapper gagal mengunduh Gradle 9.9.2 akibat timeout jaringan.

## Batasan penting

Fitur Music Together online tidak dinyatakan sudah kompatibel hanya berdasarkan URL WebSocket. Backend sesi `/v1/together/sessions` dan protokol pesan harus tersedia serta cocok dengan client. Token bearer tidak dimasukkan ke APK; token hanya dapat diberikan melalui konfigurasi build privat dan tidak boleh dikomit. Proteksi view-source pada HTML tidak mungkin absolut, sehingga keamanan ditempatkan pada autentikasi, otorisasi, validasi, CSRF/session policy, rate limiting, dan sanitasi server.
