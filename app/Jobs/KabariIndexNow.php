<?php

namespace App\Jobs;

use App\Models\Product;
use App\Services\IndexNow;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Kabar IndexNow untuk satu halaman produk (KEP-186).
 *
 * Dijadwalkan dengan jeda dan unik per produk, seperti KabarkanTagihanDiperbarui:
 * staf yang mengunggah lima foto lalu mengubah harga menghasilkan satu kabar,
 * dan alamatnya dibaca saat dikirim, jadi slug yang baru diubah ikut benar.
 */
class KabariIndexNow implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public const JEDA_MENIT = 5;

    public function __construct(public int $produkId) {}

    public function uniqueId(): string
    {
        return (string) $this->produkId;
    }

    /**
     * Hanya produk yang aktif saat kabar dikirim. Produk draf atau yang
     * disembunyikan tidak boleh diumumkan: alamatnya memuat nama produk,
     * misalnya jersey pesanan sebuah tim yang belum boleh diketahui umum.
     * Produk yang dinonaktifkan hilang dari sitemap, dan Bing menghapusnya
     * sendiri saat halamannya menjawab 404.
     */
    public function handle(IndexNow $indexNow): void
    {
        $produk = Product::aktif()->find($this->produkId);

        if ($produk !== null) {
            $indexNow->kirim([route('produk', $produk)]);
        }
    }
}
