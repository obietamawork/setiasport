<?php

namespace App\Support;

use App\Models\Product;

/**
 * Data terstruktur schema.org (JSON-LD) untuk mesin pencari (KEP-089, KEP-185).
 *
 * Isinya diambil dari pengaturan dan katalog yang sama dengan yang tampil di
 * halaman, tidak ada yang dikarang. Alamat dipecah hanya kalau bentuknya
 * dikenali (MesinPencari::bagianAlamat), jam buka hanya kalau setiap barisnya
 * terbaca: jam yang salah di Google lebih buruk daripada tanpa jam.
 */
class DataTerstruktur
{
    private const HARI = [
        'senin' => 'Monday', 'selasa' => 'Tuesday', 'rabu' => 'Wednesday', 'kamis' => 'Thursday',
        'jumat' => 'Friday', 'sabtu' => 'Saturday', 'minggu' => 'Sunday', 'ahad' => 'Sunday',
    ];

    /**
     * Halaman depan: situs dan tokonya. WebSite membuat Google menampilkan
     * "Setia Sport" sebagai nama situs, bukan alamat domain.
     *
     * @return array<string, mixed>
     */
    public static function situs(): array
    {
        $nama = (string) setting('toko_nama', 'Setia Sport');
        $namaLokal = MesinPencari::namaTokoDanKota();

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                array_filter([
                    '@type' => 'WebSite',
                    '@id' => self::id('situs'),
                    'name' => $nama,
                    'alternateName' => $namaLokal !== $nama ? $namaLokal : null,
                    'url' => route('beranda'),
                    'inLanguage' => 'id-ID',
                    'publisher' => ['@id' => self::id('toko')],
                ]),
                self::toko(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function toko(): array
    {
        $alamat = (string) setting('toko_alamat', '');
        $bagian = MesinPencari::bagianAlamat($alamat);

        return array_filter([
            '@type' => 'SportingGoodsStore',
            '@id' => self::id('toko'),
            'name' => setting('toko_nama', 'Setia Sport'),
            'url' => route('beranda'),
            'logo' => asset('logo.png'),
            'image' => asset('logo-lengkap.webp'),
            'telephone' => self::telepon((string) setting('toko_telepon', '')),
            'address' => filled($alamat) ? array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $bagian['jalan'],
                'addressLocality' => $bagian['kota'],
                'addressRegion' => $bagian['provinsi'],
                'postalCode' => $bagian['kode_pos'],
                'addressCountry' => 'ID',
            ]) : null,
            'hasMap' => setting('maps_embed') ?: null,
            'openingHoursSpecification' => self::jamBuka((string) setting('toko_jam_buka', '')),
            'sameAs' => array_values(array_filter([
                setting('sosial_instagram'), setting('sosial_tiktok'), setting('sosial_facebook'),
            ])) ?: null,
        ]);
    }

    /**
     * Barang stok memakai Offer berharga pasti. Produk yang hanya dibuat
     * berdasarkan pesanan memakai AggregateOffer "mulai dari" harga termurah,
     * persis angka yang tampil di halamannya.
     *
     * @return array<string, mixed>
     */
    public static function produk(Product $produk): array
    {
        $harga = self::harga($produk);
        $penawaran = null;

        if ($harga && ! $harga['mulai']) {
            $penawaran = [
                '@type' => 'Offer',
                'price' => $harga['nominal'],
                'priceCurrency' => 'IDR',
                'availability' => $produk->variants->sum('stok_tersedia') > 0
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'url' => route('produk', $produk),
            ];
        } elseif ($harga) {
            $penawaran = [
                '@type' => 'AggregateOffer',
                'lowPrice' => $harga['nominal'],
                'priceCurrency' => 'IDR',
                'availability' => 'https://schema.org/MadeToOrder',
                'url' => route('produk', $produk),
            ];
        }

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $produk->nama,
            'sku' => $produk->sku,
            'url' => route('produk', $produk),
            'description' => filled($produk->deskripsi) ? strip_tags($produk->deskripsi) : null,
            'image' => $produk->images->map(fn ($g) => url($g->url))->filter()->values()->all() ?: null,
            'category' => $produk->category?->nama,
            'offers' => $penawaran ? $penawaran + [
                'seller' => ['@type' => 'Organization', 'name' => setting('toko_nama', 'Setia Sport')],
            ] : null,
        ]);
    }

    /**
     * Harga yang tampil di halaman produk: harga pasti untuk barang stok,
     * harga satuan termurah ("mulai") untuk produk yang dibuat berdasarkan
     * pesanan. Dipakai JSON-LD dan deskripsi pencarian, supaya keduanya sama.
     *
     * @return array{nominal: int, mulai: bool}|null
     */
    public static function harga(Product $produk): ?array
    {
        if ($produk->punyaJalurReadyStock() && $produk->harga_dasar) {
            return ['nominal' => (int) $produk->harga_dasar, 'mulai' => false];
        }

        if ($produk->punyaJalurKustom()) {
            $termurah = $produk->prices->isNotEmpty()
                ? $produk->prices->min('harga_satuan')
                : $produk->priceTiers->min('harga_satuan');

            if ($termurah) {
                return ['nominal' => (int) $termurah, 'mulai' => true];
            }
        }

        return null;
    }

    /**
     * Jejak halaman untuk Google, sama dengan remah roti yang tampil.
     *
     * @param  array<int, array{0: string, 1: string}>  $jejak  nama dan alamat tiap langkah
     * @return array<string, mixed>
     */
    public static function remah(array $jejak): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (int $i, array $langkah) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $langkah[0],
                'item' => $langkah[1],
            ], array_keys($jejak), array_values($jejak)),
        ];
    }

    private static function id(string $nama): string
    {
        return rtrim(route('beranda'), '/').'/#'.$nama;
    }

    /** "0851-6002-5810" menjadi "+62-851-6002-5810", format internasional schema.org. */
    private static function telepon(string $nomor): ?string
    {
        $nomor = trim($nomor);

        return $nomor === '' ? null : (string) preg_replace('/^0/', '+62-', $nomor);
    }

    /**
     * "Senin-Sabtu 08.00-16.00" per baris menjadi OpeningHoursSpecification.
     * Satu baris saja yang tidak terbaca membatalkan semuanya.
     *
     * @return list<array<string, mixed>>|null
     */
    private static function jamBuka(string $teks): ?array
    {
        $hasil = [];
        $urutanHari = array_values(array_unique(self::HARI));

        foreach (preg_split('/\R/', trim($teks)) ?: [] as $baris) {
            $baris = trim($baris);
            if ($baris === '') {
                continue;
            }

            $cocok = preg_match(
                '/^([\p{L}\']+)(?:\s*[-–]\s*([\p{L}\']+))?\s*:?\s*(\d{1,2})[.:](\d{2})\s*[-–]\s*(\d{1,2})[.:](\d{2})$/u',
                $baris,
                $m,
            );
            $dari = self::HARI[str_replace("'", '', mb_strtolower($m[1] ?? ''))] ?? null;
            $sampai = ($m[2] ?? '') === '' ? $dari : (self::HARI[str_replace("'", '', mb_strtolower($m[2]))] ?? null);

            if (! $cocok || ! $dari || ! $sampai) {
                return null;
            }

            $hari = [];
            for ($i = array_search($dari, $urutanHari, true); ; $i = ($i + 1) % 7) {
                $hari[] = $urutanHari[$i];
                if ($urutanHari[$i] === $sampai) {
                    break;
                }
            }

            $hasil[] = [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => $hari,
                'opens' => sprintf('%02d:%s', $m[3], $m[4]),
                'closes' => sprintf('%02d:%s', $m[5], $m[6]),
            ];
        }

        return $hasil ?: null;
    }
}
