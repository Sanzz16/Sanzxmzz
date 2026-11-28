# Analisis pemutaran Santrix vs Sanzxcy

## Ringkasan

`my-project-1-Santrix.zip` dan `my-project-2-Sanzxcy.zip` adalah dua aplikasi Android berbeda, bukan backend server yang dapat ditukar langsung. Sanzxcy menggunakan `InnerTubeXPlayer`/library `innertubex`, sedangkan Santrix menggunakan `YoutubeiResolver` melalui `YoutubeiStreamRepository`, dengan jalur autentikasi, proxy, cache, dan metadata miliknya sendiri. Karena kontraknya berbeda, memindahkan resolver Sanzxcy secara langsung berisiko merusak kompatibilitas playback Santrix.

## Yang sudah dimiliki Santrix

Santrix sudah mempunyai pemulihan error jaringan dan HTTP stream, invalidasi URL/cache, retry yang dibatasi per lagu, refresh sesi untuk kasus tertentu, pemulihan kerusakan cache, serta pengaturan buffer awal 750 ms. Jadi bagian-bagian itu tidak perlu diganti dengan implementasi Sanzxcy.

## Perubahan terarah

Di `app/src/main/kotlin/moe/rukamori/archivetune/playback/MusicService.kt` ditambahkan watchdog startup playback yang terinspirasi dari Sanzxcy:

- Saat lagu online masih `BUFFERING` dan playback memang diminta, mulai timer 15 detik.
- Jika setelah 15 detik masih tersangkut dekat awal lagu (posisi kurang dari 5 detik), watchdog membatalkan URL stream yang tersimpan di resolver Santrix dan meminta player menyiapkan ulang lagu.
- Percobaan hanya dilakukan sekali per item, mempertahankan snapshot posisi/niat playback, dan tidak berlaku untuk media lokal atau audio dari modul.
- Timer dibatalkan saat pemutaran tidak lagi memenuhi kondisi atau item antrean berubah.

Ini menargetkan kasus stream yang macet tetapi tidak menghasilkan `PlaybackException`, yang tidak akan ditangani oleh `onPlayerError` saja. Perubahan ini tidak dapat menjamin playback cepat jika penyebabnya jaringan lambat, pembatasan regional YouTube, atau server sumber sedang bermasalah.

## Pengujian

Gradle wrapper tersedia, tetapi pengujian unit tidak dapat dijalankan di lingkungan ini karena Android SDK tidak ditemukan (`ANDROID_HOME` atau `sdk.dir` belum diatur). Nama task yang benar untuk varian mobile universal adalah `:app:testFossMobileUniversalDebugUnitTest`; jalankan dari root proyek setelah Android SDK tersedia.
