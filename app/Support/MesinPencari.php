<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Str;

/**
 * Judul tab dan deskripsi yang tampil di hasil pencarian Google (KEP-185).
 *
 * Orang mencari toko seperti ini bersama nama kotanya ("jersey custom
 * wonogiri", "sepatu futsal wonogiri"), jadi halaman katalog dan produk
 * menyebut kota toko di judul tab. Kotanya dibaca dari alamat toko di
 * Pengaturan, tidak ditulis mati.
 */
class MesinPencari
{
    /**
     * Alamat bergaya Google Maps ("Jl. ..., Kec. Wonogiri, Kabupaten Wonogiri,
     * Jawa Tengah 57612") dipecah menjadi bagian schema.org. Yang tidak
     * ditemukan bernilai null, tidak ditebak: provinsi hanya dibaca dari
     * bagian sesudah kabupaten/kota.
     *
     * @return array{jalan: string, kota: ?string, provinsi: ?string, kode_pos: ?string}
     */
    public static function bagianAlamat(string $alamat): array
    {
        $alamat = Str::squish($alamat);
        $kodePos = preg_match('/\b(\d{5})\s*(?:,\s*Indonesia)?$/iu', $alamat, $m) ? $m[1] : null;

        $bagian = array_values(array_filter(
            array_map('trim', explode(',', $alamat)),
            fn (string $b) => $b !== '' && strcasecmp($b, 'Indonesia') !== 0,
        ));

        $posisiKota = null;
        $kota = null;
        foreach ($bagian as $i => $b) {
            if (preg_match('/^(?:Kabupaten|Kab\.|Kota)\s+(.+)$/iu', $b, $m)) {
                $posisiKota = $i;
                $kota = trim($m[1]);
            }
        }

        $provinsi = null;
        if ($posisiKota !== null && $posisiKota < count($bagian) - 1) {
            $provinsi = trim((string) preg_replace('/\s*\d{5}$/', '', end($bagian))) ?: null;
        }

        return [
            'jalan' => $posisiKota ? implode(', ', array_slice($bagian, 0, $posisiKota)) : $alamat,
            'kota' => $kota,
            'provinsi' => $provinsi,
            'kode_pos' => $kodePos,
        ];
    }

    public static function kota(): ?string
    {
        return self::bagianAlamat((string) setting('toko_alamat', ''))['kota'];
    }

    /** "Setia Sport Wonogiri": nama toko berikut kotanya, untuk kalimat deskripsi. */
    public static function namaTokoDanKota(): string
    {
        $toko = (string) setting('toko_nama', 'Setia Sport');
        $kota = self::kota();

        return $kota && ! Str::contains($toko, $kota, true) ? $toko.' '.$kota : $toko;
    }

    /** "Sepatu Futsal di Wonogiri (halaman 2) | Setia Sport". */
    public static function judul(string $judul, int $halaman = 1): string
    {
        $kota = self::kota();
        $lokasi = $kota && ! Str::contains($judul, $kota, true) ? ' di '.$kota : '';
        $urutan = $halaman > 1 ? ' (halaman '.$halaman.')' : '';

        return $judul.$lokasi.$urutan.' | '.setting('toko_nama', 'Setia Sport');
    }

    /**
     * Deskripsi produk ditutup harga dan tempatnya, angka yang sama dengan
     * yang tampil di halaman. Deskripsi toko dipotong lebih dulu supaya
     * kalimat harga tidak terpotong Google (±160 huruf).
     */
    public static function deskripsiProduk(Product $produk): string
    {
        $harga = DataTerstruktur::harga($produk);
        $tempat = self::namaTokoDanKota();

        $penutup = match (true) {
            $harga === null => 'Tersedia di '.$tempat.'.',
            $harga['mulai'] => 'Mulai '.rupiah($harga['nominal']).' per pcs di '.$tempat.'.',
            default => 'Harga '.rupiah($harga['nominal']).' di '.$tempat.'.',
        };

        $isi = Str::squish(strip_tags((string) $produk->deskripsi));
        if ($isi === '' || strcasecmp($isi, $produk->nama) === 0) {
            $isi = $produk->nama;
        }

        $pembuka = Str::limit($isi, 158 - mb_strlen($penutup), '…', preserveWords: true);
        if (! preg_match('/[.!?…]$/u', $pembuka)) {
            $pembuka .= '.';
        }

        return $pembuka.' '.$penutup;
    }

    /**
     * Deskripsi katalog: keterangan kategori dari panel kalau diisi, selain
     * itu kalimat umum yang menyebut nama kategori dan tempatnya.
     */
    public static function deskripsiKatalog(?Category $kategori, string $jalur, string $judul): string
    {
        $tempat = self::namaTokoDanKota();

        if ($kategori && filled($kategori->deskripsi)) {
            return Str::limit(Str::squish($kategori->deskripsi), 160, '…', preserveWords: true);
        }

        if ($kategori) {
            return 'Lihat pilihan '.$judul.' di '.$tempat.' lengkap dengan harganya, lalu pesan langsung dari situs ini.';
        }

        return match ($jalur) {
            'kustom' => 'Pesan jersey custom di '.$tempat.' untuk tim, sekolah, dan instansi. '
                .'Atur bahan, model, ukuran, dan daftar pemain, lalu lihat harganya langsung.',
            'stok' => 'Perlengkapan olahraga ready stock di '.$tempat.'. Lihat harga dan stoknya, lalu pesan langsung dari situs ini.',
            default => 'Katalog perlengkapan olahraga dan jersey custom di '.$tempat.', lengkap dengan harga. Pesan langsung dari situs ini.',
        };
    }
}
