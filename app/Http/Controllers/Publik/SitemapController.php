<?php

namespace App\Http\Controllers\Publik;

use App\Enums\FulfillmentType;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Portofolio;
use App\Models\Product;
use App\Models\Testimoni;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * Peta situs dan robots.txt untuk mesin pencari (KEP-089).
 *
 * Keduanya dibuat aplikasi, bukan berkas statis di public/: alamat sitemap di
 * robots.txt harus memuat domain, dan domain baru diketahui saat deploy.
 */
class SitemapController extends Controller
{
    public function peta(): Response
    {
        /*
         * Google tidak menerima ping sejak 2023; ia membaca sitemap dan
         * mendahulukan halaman yang lastmod-nya baru (KEP-186). Halaman daftar
         * berubah ketika produk di dalamnya berubah, jadi tanggalnya mengikuti
         * produk aktif terbaru di dalamnya.
         */
        /** @var Collection<int, CarbonImmutable> $terbaruPerKategori */
        $terbaruPerKategori = Product::aktif()
            ->selectRaw('category_id, max(updated_at) as terbaru')
            ->groupBy('category_id')
            ->pluck('terbaru', 'category_id')
            ->map(fn ($t) => CarbonImmutable::parse($t));

        $terbaruKustom = Product::aktif()
            ->whereIn('fulfillment_type', [FulfillmentType::PREORDER->value, FulfillmentType::BOTH->value])
            ->max('updated_at');

        /** @var Collection<int, array<string, mixed>> $alamat */
        $alamat = collect([
            ['loc' => route('beranda'), 'lastmod' => collect([$terbaruPerKategori->max(), $this->tanggal(Banner::max('updated_at'))])->filter()->max()],
            ['loc' => route('katalog'), 'lastmod' => $terbaruPerKategori->max()],
            ['loc' => route('katalog', ['jalur' => 'kustom']), 'lastmod' => $this->tanggal($terbaruKustom)],
        ]);

        // Hanya kategori yang berisi, sendiri atau lewat anaknya, seperti yang
        // ditampilkan katalog. Kategori kosong bertanda noindex (KEP-185).
        Category::where('aktif', true)
            ->where(fn ($q) => $q
                ->whereHas('products', fn ($p) => $p->aktif())
                ->orWhereHas('children.products', fn ($p) => $p->aktif()))
            ->with('children:id,parent_id')
            ->orderBy('urutan')
            ->get(['id', 'slug', 'updated_at'])
            ->each(fn (Category $k) => $alamat->push([
                'loc' => route('katalog', ['kategori' => $k->slug]),
                'lastmod' => collect([$k->updated_at, $terbaruPerKategori->get($k->id)])
                    ->merge($k->children->map(fn (Category $anak) => $terbaruPerKategori->get($anak->id)))
                    ->filter()
                    ->max(),
            ]));

        // Foto produk ikut didaftarkan supaya muncul di Google Gambar (KEP-185).
        Product::aktif()->with('images')->orderBy('nama')->get(['id', 'slug', 'updated_at'])
            ->each(fn (Product $p) => $alamat->push([
                'loc' => route('produk', $p),
                'lastmod' => $p->updated_at,
                'gambar' => $p->images->map(fn ($g) => $g->url ? url($g->url) : null)->filter()->values()->all(),
            ]));

        foreach (['kebijakan-privasi', 'syarat-ketentuan'] as $rute) {
            $alamat->push(['loc' => route($rute)]);
        }

        // Halaman galeri 404 selama kosong, jadi hanya didaftarkan kalau berisi.
        if (Portofolio::aktif()->exists()) {
            $alamat->push(['loc' => route('portofolio')]);
        }
        if (Testimoni::aktif()->exists()) {
            $alamat->push(['loc' => route('testimoni')]);
        }

        return response()
            ->view('publik.sitemap', ['alamat' => $alamat])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /** Isi berkas kunci IndexNow (KEP-186); 404 selama kuncinya belum diisi. */
    public function kunciIndexNow(): Response
    {
        $kunci = config('services.indexnow.kunci');
        abort_unless(filled($kunci), 404);

        return response((string) $kunci)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    private function tanggal(mixed $nilai): ?CarbonImmutable
    {
        return filled($nilai) ? CarbonImmutable::parse($nilai) : null;
    }

    public function robots(): Response
    {
        // Selain produksi (staging, lokal) tidak boleh masuk hasil pencarian.
        if (! app()->isProduction()) {
            return response("User-agent: *\nDisallow: /\n")->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        // Halaman bertoken dan panel tidak perlu dirayapi sama sekali: tautan
        // pesanan pelanggan yang sempat tersebar tidak boleh ikut terindeks.
        $tutup = ['/panel', '/lacak/', '/kerja/', '/roll/', '/keranjang', '/checkout', '/pesanan-saya', '/cs/'];

        $isi = "User-agent: *\n"
            .collect($tutup)->map(fn ($j) => 'Disallow: '.$j)->implode("\n")
            ."\n\nSitemap: ".route('sitemap')."\n";

        return response($isi)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
