<?php

namespace App\Services;

use App\Jobs\KabariIndexNow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Kabar ke mesin pencari bahwa sebuah halaman baru atau berubah (KEP-186).
 *
 * IndexNow dipakai Bing, Yandex, Seznam, dan Naver; Bing meneruskannya ke
 * DuckDuckGo, Yahoo, dan pencarian di asisten AI. Google tidak ikut IndexNow
 * dan sejak 2023 tidak menerima ping sitemap: ia membaca sitemap sendiri,
 * jadi untuk Google yang dijaga adalah lastmod yang akurat di sitemap.
 *
 * Kabar ini tambahan, bukan satu-satunya jalan: kalau gagal, hanya dicatat
 * di log, karena halaman tetap ditemukan lewat sitemap. Tanpa INDEXNOW_KEY
 * (lokal, staging) tidak ada yang dikirim.
 */
class IndexNow
{
    public const TITIK = 'https://api.indexnow.org/indexnow';

    public static function aktif(): bool
    {
        return filled(config('services.indexnow.kunci'));
    }

    /**
     * Produk atau foto/harganya berubah. Dikirim setelah jeda dan sekali per
     * produk, jadi menyimpan sepuluh sel harga berturut-turut tetap satu kabar.
     */
    public static function produkBerubah(int $produkId): void
    {
        if (self::aktif()) {
            KabariIndexNow::dispatch($produkId)->delay(now()->addMinutes(KabariIndexNow::JEDA_MENIT));
        }
    }

    /**
     * Foto dan harga tampil di halaman produk, jadi mengubahnya berarti
     * halaman produk itu berubah. Model bagian produk memanggil ini dari
     * booted() dan memasang $touches = ['product'] untuk lastmod sitemap.
     *
     * @param  class-string<Model>  $kelas
     */
    public static function pantauBagianProduk(string $kelas): void
    {
        $kelas::saved(function (Model $bagian) {
            if ($bagian->wasRecentlyCreated || $bagian->wasChanged()) {
                self::produkBerubah((int) $bagian->getAttribute('product_id'));
            }
        });

        $kelas::deleted(fn (Model $bagian) => self::produkBerubah((int) $bagian->getAttribute('product_id')));
    }

    /** @param list<string> $alamat */
    public function kirim(array $alamat): bool
    {
        if (! self::aktif() || $alamat === []) {
            return false;
        }

        try {
            $respons = Http::timeout(10)->post(self::TITIK, [
                'host' => parse_url($alamat[0], PHP_URL_HOST),
                'key' => config('services.indexnow.kunci'),
                'keyLocation' => route('indexnow'),
                'urlList' => $alamat,
            ]);
        } catch (ConnectionException $e) {
            Log::warning('IndexNow tidak terjangkau', ['pesan' => $e->getMessage()]);

            return false;
        }

        // 200 diterima, 202 diterima sambil kuncinya diperiksa.
        if ($respons->failed()) {
            Log::warning('IndexNow menolak kabar', [
                'status' => $respons->status(),
                'isi' => Str::limit($respons->body(), 200),
            ]);

            return false;
        }

        return true;
    }
}
