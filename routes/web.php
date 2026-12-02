<?php

use App\Http\Controllers\BuktiBayarController;
use App\Http\Controllers\Publik\AkunController;
use App\Http\Controllers\Publik\AkunSayaController;
use App\Http\Controllers\Publik\BerandaController;
use App\Http\Controllers\Publik\CheckoutController;
use App\Http\Controllers\Publik\CsController;
use App\Http\Controllers\Publik\GaleriController;
use App\Http\Controllers\Publik\HalamanHukumController;
use App\Http\Controllers\Publik\KatalogController;
use App\Http\Controllers\Publik\KeranjangController;
use App\Http\Controllers\Publik\KerjaController;
use App\Http\Controllers\Publik\KonfirmasiDiterimaController;
use App\Http\Controllers\Publik\KustomController;
use App\Http\Controllers\Publik\LacakController;
use App\Http\Controllers\Publik\OngkirController;
use App\Http\Controllers\Publik\PembatalanController;
use App\Http\Controllers\Publik\PesananItemController;
use App\Http\Controllers\Publik\PesananSayaController;
use App\Http\Controllers\Publik\RollController;
use App\Http\Controllers\Publik\SandiPelangganController;
use App\Http\Controllers\Publik\SitemapController;
use App\Http\Controllers\TokenSesiController;
use App\Http\Controllers\Webhook\ResendController;
use Illuminate\Support\Facades\Route;

Route::get('/', BerandaController::class)->name('beranda');

// Token CSRF terkini untuk halaman yang lama terbuka (KEP-159).
Route::get('/token-sesi', TokenSesiController::class)->middleware('throttle:60,1,token-sesi')->name('token-sesi');

// Untuk mesin pencari (KEP-089). public/robots.txt sengaja tidak ada lagi:
// berkas statis tidak bisa menyebut alamat sitemap yang bergantung pada domain.
Route::get('/sitemap.xml', [SitemapController::class, 'peta'])->name('sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');
// Bukti kunci IndexNow (KEP-186): Bing membacanya sebelum menerima kabar.
Route::get('/indexnow.txt', [SitemapController::class, 'kunciIndexNow'])->name('indexnow');

// Kebijakan Privasi dan Syarat & Ketentuan (KEP-085). Isinya dikelola di Pengaturan.
Route::get('/kebijakan-privasi', [HalamanHukumController::class, 'privasi'])->name('kebijakan-privasi');
Route::get('/syarat-ketentuan', [HalamanHukumController::class, 'syarat'])->name('syarat-ketentuan');
Route::get('/katalog', [KatalogController::class, 'index'])->name('katalog');
Route::get('/portofolio', [GaleriController::class, 'portofolio'])->name('portofolio');
Route::get('/testimoni', [GaleriController::class, 'testimoni'])->name('testimoni');
Route::get('/produk/{produk:slug}', [KatalogController::class, 'show'])->name('produk');

// Pemesanan kustom empat langkah (KEP-040).
Route::get('/pesan/{produk:slug}', [KustomController::class, 'form'])->name('kustom.buat');
Route::get('/keranjang', [KeranjangController::class, 'index'])->name('keranjang');
Route::get('/checkout', [CheckoutController::class, 'form'])->name('checkout');

/*
 * Semua yang mengubah keranjang dibatasi lajunya (KEP-096). Keranjang disimpan
 * di sesi database, dan tiap baris dihitung ulang harganya di setiap halaman:
 * tanpa batas, satu skrip bisa menggelembungkan sesi sebanyak yang ia mau.
 * Enam puluh per menit jauh di atas kecepatan orang mengklik.
 *
 * SETIAP throttle di berkas ini wajib punya awalan sendiri (parameter ketiga).
 * Tanpa awalan, Laravel memakai satu penghitung per IP untuk semua route:
 * mencari area ongkir dan menambah barang ikut menghabiskan jatah enam unggahan
 * bukti transfer, dan pembeli ditolak 429 tepat saat hendak membayar (KEP-097).
 * PembatasLajuTest menolak throttle tanpa awalan.
 */
Route::middleware('throttle:60,1,keranjang')->group(function () {
    Route::post('/pesan/{produk:slug}', [KustomController::class, 'simpan'])->name('kustom.simpan');
    Route::post('/keranjang', [KeranjangController::class, 'tambah'])->name('keranjang.tambah');
    Route::post('/keranjang/kustom/{produk:slug}', [KeranjangController::class, 'tambahKustom'])
        ->name('keranjang.kustom');
    Route::put('/keranjang', [KeranjangController::class, 'ubah'])->name('keranjang.ubah');
    Route::delete('/keranjang', [KeranjangController::class, 'hapus'])->name('keranjang.hapus');
});

// Pembatas di dalam controller baru dihitung setelah pesanan jadi. Yang ini
// menahan percobaan yang gagal, yang tiap kalinya bisa memanggil tarif
// Biteship berbayar untuk area tujuan acak (KEP-096).
Route::post('/checkout', [CheckoutController::class, 'proses'])
    ->middleware('throttle:20,1,checkout')->name('checkout.proses');

/*
 * Pilihan pengiriman di checkout (KEP-058). Dibatasi lajunya karena tiap
 * panggilan ke penyedia ongkir berbiaya, dan kotak pencarian yang mengetik
 * sendiri adalah cara termudah menghabiskan saldo orang lain.
 */
Route::middleware('throttle:30,1,ongkir')->group(function () {
    Route::get('/pengiriman/area', [OngkirController::class, 'area'])->name('pengiriman.area');
    Route::get('/pengiriman/tarif', [OngkirController::class, 'tarif'])->name('pengiriman.tarif');
});

/*
 * Akun pelanggan: jalur kedua, bukan pengganti (KEP-020). Tautan bertoken di
 * bawah tetap bekerja penuh untuk pelanggan yang tidak mau membuat akun.
 */
Route::middleware('guest:pelanggan')->group(function () {
    Route::get('/masuk', [AkunController::class, 'formMasuk'])->name('masuk');
    Route::post('/masuk', [AkunController::class, 'masuk'])->name('masuk.proses');
    Route::get('/daftar', [AkunController::class, 'formDaftar'])->name('daftar');
    Route::post('/daftar', [AkunController::class, 'daftar'])->name('daftar.proses');
    Route::get('/daftar/terkirim', [AkunController::class, 'terkirim'])->name('daftar.terkirim');

    // Penguasaan email dibuktikan di sini, bukan di formulir (KEP-021).
    Route::get('/daftar/konfirmasi/{token}', [AkunController::class, 'konfirmasi'])
        ->name('daftar.konfirmasi');
    // Kata sandi diminta sebelum akun aktif (KEP-096).
    Route::post('/daftar/konfirmasi/{token}', [AkunController::class, 'konfirmasiProses'])
        ->middleware('throttle:10,1,konfirmasi-akun')->name('daftar.konfirmasi.proses');
});

Route::middleware('auth:pelanggan')->group(function () {
    Route::get('/pesanan-saya', PesananSayaController::class)->name('pesanan-saya');
    Route::post('/keluar', [AkunController::class, 'keluar'])->name('keluar');

    // Akun saya: profil, kata sandi, dan buku alamat (KEP-157).
    Route::get('/akun', [AkunSayaController::class, 'show'])->name('akun');
    Route::middleware('throttle:30,1,akun-saya')->group(function () {
        Route::put('/akun/profil', [AkunSayaController::class, 'profil'])->name('akun.profil');
        Route::put('/akun/sandi', [AkunSayaController::class, 'sandi'])->name('akun.sandi');
        Route::post('/akun/alamat', [AkunSayaController::class, 'simpanAlamat'])->name('akun.alamat.simpan');
        Route::put('/akun/alamat/{alamat}', [AkunSayaController::class, 'ubahAlamat'])->whereNumber('alamat')->name('akun.alamat.ubah');
        Route::delete('/akun/alamat/{alamat}', [AkunSayaController::class, 'hapusAlamat'])->whereNumber('alamat')->name('akun.alamat.hapus');
        Route::post('/akun/alamat/{alamat}/utama', [AkunSayaController::class, 'jadikanUtama'])->whereNumber('alamat')->name('akun.alamat.utama');
    });
});

/*
 * Lupa kata sandi pelanggan (KEP-157). Di luar grup tamu: pelanggan yang
 * sedang masuk di perangkat lain tetap bisa memakai tautannya.
 */
Route::get('/lupa-sandi', [SandiPelangganController::class, 'form'])->name('lupa-sandi');
Route::post('/lupa-sandi', [SandiPelangganController::class, 'kirim'])
    ->middleware('throttle:10,10,lupa-sandi')->name('lupa-sandi.kirim');
Route::get('/atur-sandi/{token}', [SandiPelangganController::class, 'formAtur'])
    ->middleware('throttle:20,1,atur-sandi-lihat')->name('atur-sandi');
Route::post('/atur-sandi/{token}', [SandiPelangganController::class, 'atur'])
    ->middleware('throttle:10,1,atur-sandi')->name('atur-sandi.simpan');

// Halaman pesanan pelanggan: tanpa akun, tanpa kata sandi (KEP-008).
Route::get('/lacak', [LacakController::class, 'form'])->name('lacak');
Route::post('/lacak', [LacakController::class, 'cari'])->name('lacak.cari');
Route::get('/lacak/{token}', [LacakController::class, 'show'])->name('lacak.token');

/*
 * Bukti bayar dari pelanggan (KEP-029). Dibatasi ketat karena rute ini publik:
 * tanpa batas, siapa pun yang memegang satu tautan bisa memenuhi disk hosting.
 */
Route::post('/lacak/{token}/bukti', [BuktiBayarController::class, 'unggah'])
    ->middleware('throttle:6,10,bukti')->name('lacak.bukti');
Route::get('/lacak/{token}/pembayaran/{pembayaran}/bukti', [BuktiBayarController::class, 'lihatPelanggan'])
    ->middleware('throttle:30,1,lihat-bukti')->name('lacak.bukti.lihat');

/*
 * Chat CS (KEP-030). Batasnya ketat karena semuanya publik: membuka percakapan
 * dibatasi per jam supaya kotak masuk staf tidak bisa dibanjiri, dan polling
 * cadangan dibatasi supaya widget yang macet tidak menghantam hosting.
 */
Route::prefix('/cs')->name('cs.')->group(function () {
    Route::get('/', [CsController::class, 'status'])->middleware('throttle:30,1,cs-status')->name('status');
    Route::post('/mulai', [CsController::class, 'mulai'])->middleware('throttle:5,60,cs-mulai')->name('mulai');
    Route::post('/akhiri', [CsController::class, 'akhiri'])->middleware('throttle:10,1,cs-akhiri')->name('akhiri');
    Route::post('/pesan', [CsController::class, 'kirim'])->middleware('throttle:20,1,cs-kirim')->name('kirim');
    Route::get('/pesan', [CsController::class, 'pesanBaru'])->middleware('throttle:20,1,cs-pesan')->name('pesan');
    Route::post('/auth', [CsController::class, 'otorisasi'])->middleware('throttle:20,1,cs-auth')->name('auth');
    Route::get('/lampiran/{pesan}', [CsController::class, 'lampiran'])->middleware('throttle:30,1,cs-lampiran')->name('lampiran');
});

/*
 * Lembar kerja konveksi yang dibuka lewat pindai QR (KEP-047). Publik tanpa
 * akun: yang menjaganya token panjang di tautan, dan PIN pekerja saat menandai.
 * Batasnya ketat karena PIN cuma empat angka.
 */
Route::get('/kerja/{token}', [KerjaController::class, 'show'])
    ->middleware('throttle:60,1,kerja')->name('kerja');
Route::post('/kerja/{token}/selesai', [KerjaController::class, 'selesai'])
    ->middleware('throttle:10,1,kerja-selesai')->name('kerja.selesai');

// Roll printing (KEP-051), dibuka operator lewat pindai QR di lembar roll.
Route::get('/roll/{token}', [RollController::class, 'show'])
    ->middleware('throttle:60,1,roll')->name('roll');
Route::post('/roll/{token}/selesai', [RollController::class, 'selesai'])
    ->middleware('throttle:10,1,roll-selesai')->name('roll.selesai');

// Pengajuan pembatalan dari pelanggan (KEP-041). Dibatasi supaya satu tautan
// tidak bisa dipakai membanjiri panel dengan pengajuan.
Route::post('/lacak/{token}/pembatalan', [PembatalanController::class, 'ajukan'])
    ->middleware('throttle:6,60,pembatalan')->name('lacak.pembatalan');

// Konfirmasi paket diterima oleh pelanggan sendiri (KEP-131).
Route::post('/lacak/{token}/diterima', KonfirmasiDiterimaController::class)
    ->middleware('throttle:6,10,diterima')->name('lacak.diterima');

// Pemegang satu tautan pesanan tidak boleh bisa menulis ulang roster ribuan
// kali per menit; tiap simpan menghapus dan menulis ulang seluruh barisnya.
Route::prefix('/lacak/{token}/item/{item}')->name('lacak.item.')->middleware('throttle:30,1,item-pesanan')->group(function () {
    Route::post('roster', [PesananItemController::class, 'simpanRoster'])->name('roster');
    // Tidak ada unggah berkas desain di sini (KEP-095): file desain pelanggan
    // lewat WhatsApp atau tautan https Drive/Dropbox (KEP-139).
    Route::post('setujui', [PesananItemController::class, 'setujuiDesain'])->name('setujui');
    Route::post('revisi', [PesananItemController::class, 'mintaRevisi'])->name('revisi');
    // Catatan desain dari pelanggan, terbuka sampai desain disetujui (KEP-122).
    Route::post('catatan', [PesananItemController::class, 'ubahCatatan'])->name('catatan');
    // Tautan file desain dari pelanggan (KEP-139).
    Route::post('tautan-desain', [PesananItemController::class, 'kirimTautanDesain'])->name('tautan-desain');
});

/*
 * Webhook status email. Pengirimnya bukan browser pelanggan, jadi tidak ada
 * sesi maupun token CSRF; keabsahannya sepenuhnya bergantung pada pemeriksaan
 * tanda tangan di dalam controller.
 */
Route::post('/webhook/resend', ResendController::class)->name('webhook.resend');

require __DIR__.'/panel.php';
