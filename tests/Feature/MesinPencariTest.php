<?php

namespace Tests\Feature;

use App\Enums\FulfillmentType;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Support\MesinPencari;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Kesiapan situs untuk Google (KEP-185): halaman tipis tidak diindeks, judul
 * dan deskripsi menyebut kota toko, dan data terstruktur memakai data toko
 * dari Pengaturan tanpa menebak.
 */
class MesinPencariTest extends TestCase
{
    use RefreshDatabase;

    private const NOINDEX = '<meta name="robots" content="noindex">';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SettingSeeder::class, CatalogSeeder::class]);
    }

    /**
     * Semua blok JSON-LD di halaman, sudah dibaca menjadi array.
     *
     * @return list<array<string, mixed>>
     */
    private function dataTerstruktur(TestResponse $respons): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $respons->getContent(), $m);

        return array_map(fn (string $json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $m[1]);
    }

    /** @return array<string, mixed> */
    private function toko(): array
    {
        return $this->dataTerstruktur($this->get(route('beranda')))[0]['@graph'][1];
    }

    public function test_peta_situs_melewatkan_kategori_kosong_dan_memuat_foto_produk(): void
    {
        Product::where('sku', 'BOLA-MITRE-01')->firstOrFail()
            ->images()->create(['external_url' => 'https://cdn.contoh.test/bola.jpg', 'urutan' => 0]);

        $this->get(route('sitemap'))
            ->assertOk()
            ->assertSee('<loc>'.route('katalog', ['kategori' => 'bola-futsal']).'</loc>', false)
            // Induk tanpa produk langsung tetap terdaftar: katalognya menampilkan produk anaknya.
            ->assertSee('<loc>'.route('katalog', ['kategori' => 'bola']).'</loc>', false)
            ->assertDontSee('<loc>'.route('katalog', ['kategori' => 'volly']).'</loc>', false)
            ->assertSee('<image:loc>https://cdn.contoh.test/bola.jpg</image:loc>', false);
    }

    /** Google mendahulukan halaman yang lastmod-nya baru (KEP-186). */
    public function test_tanggal_halaman_daftar_di_peta_situs_mengikuti_produk_terbaru(): void
    {
        Product::query()->update(['updated_at' => '2026-01-01 00:00:00']);
        Category::query()->update(['updated_at' => '2026-01-01 00:00:00']);
        $this->travelTo('2026-06-01 08:00:00');
        Product::where('sku', 'BOLA-MITRE-01')->firstOrFail()->update(['nama' => 'Bola Futsal Mitre Ultimatch 2027']);
        $lastmod = fn (string $alamat, string $tanggal) => "<loc>{$alamat}</loc>\n        <lastmod>{$tanggal}</lastmod>";

        $peta = $this->get(route('sitemap'));

        $peta->assertSee($lastmod(route('katalog', ['kategori' => 'bola-futsal']), '2026-06-01T08:00:00+07:00'), false)
            // Induk ikut berubah karena katalognya menampilkan produk anaknya.
            ->assertSee($lastmod(route('katalog', ['kategori' => 'bola']), '2026-06-01T08:00:00+07:00'), false)
            ->assertSee($lastmod(route('katalog'), '2026-06-01T08:00:00+07:00'), false)
            ->assertSee($lastmod(route('katalog', ['kategori' => 'sepatu-futsal']), '2026-01-01T00:00:00+07:00'), false)
            // Bola stok bukan produk custom.
            ->assertSee($lastmod(route('katalog', ['jalur' => 'kustom']), '2026-01-01T00:00:00+07:00'), false);
    }

    public function test_katalog_tanpa_produk_tidak_diindeks(): void
    {
        $this->get(route('katalog', ['kategori' => 'volly']))
            ->assertOk()
            ->assertSee(self::NOINDEX, false);

        $this->get(route('katalog', ['kategori' => 'bola-futsal']))
            ->assertOk()
            ->assertDontSee(self::NOINDEX, false);
    }

    public function test_formulir_pesan_custom_tidak_diindeks(): void
    {
        $produk = Product::where('sku', 'CUST-JRS-ATASAN')->firstOrFail();

        $this->get(route('kustom.buat', $produk))
            ->assertOk()
            ->assertSee(self::NOINDEX, false);

        $this->get(route('produk', $produk))
            ->assertOk()
            ->assertDontSee(self::NOINDEX, false);
    }

    public function test_deskripsi_kategori_memakai_keterangan_panel_kalau_diisi(): void
    {
        $this->get(route('katalog', ['kategori' => 'bola-futsal']))
            ->assertSee('<meta name="description" content="Lihat pilihan Bola Futsal di Setia Sport Wonogiri lengkap dengan harganya, lalu pesan langsung dari situs ini.">', false);

        Category::where('slug', 'bola-futsal')->update(['deskripsi' => 'Bola futsal resmi untuk latihan dan pertandingan.']);

        $this->get(route('katalog', ['kategori' => 'bola-futsal']))
            ->assertSee('<meta name="description" content="Bola futsal resmi untuk latihan dan pertandingan.">', false);
    }

    public function test_alamat_kanonik_katalog_membuang_kategori_jalur_dan_halaman_yang_bukan_halaman_sendiri(): void
    {
        $this->get(route('katalog', ['kategori' => 'tidak-ada', 'jalur' => 'aneh', 'page' => 1]))
            ->assertSee('<link rel="canonical" href="'.route('katalog').'">', false);

        $this->get(route('katalog', ['kategori' => 'bola-futsal', 'jalur' => 'stok', 'urut' => 'terbaru']))
            ->assertSee('<link rel="canonical" href="'.e(route('katalog', ['kategori' => 'bola-futsal', 'jalur' => 'stok'])).'">', false);
    }

    public function test_produk_stok_menyebut_kota_di_judul_dan_harga_di_deskripsi(): void
    {
        $produk = Product::where('sku', 'BOLA-MITRE-01')->firstOrFail();

        $this->get(route('produk', $produk))
            ->assertOk()
            ->assertSee('<title>Bola Futsal Mitre Ultimatch di Wonogiri | Setia Sport</title>', false)
            ->assertSee('<meta name="description" content="Bola Futsal Mitre Ultimatch. Harga Rp 285.000 di Setia Sport Wonogiri.">', false);
    }

    public function test_produk_custom_menyebut_harga_termurah_per_pcs(): void
    {
        $produk = Product::create([
            'category_id' => Category::where('slug', 'kaos-sekolah')->value('id'),
            'sku' => 'KAOS-UJI',
            'nama' => 'Kaos Uji',
            'slug' => 'kaos-uji',
            'deskripsi' => 'Kaos sablon untuk kelas dan acara sekolah',
            'fulfillment_type' => FulfillmentType::PREORDER,
            'harga_dasar' => 0,
            'moq' => 12,
            'lead_time_hari' => 7,
            'roster_wajib' => false,
            'aktif' => true,
        ]);
        $produk->priceTiers()->createMany([
            ['min_qty' => 12, 'max_qty' => 23, 'harga_satuan' => 60_000],
            ['min_qty' => 24, 'max_qty' => null, 'harga_satuan' => 55_000],
        ]);

        $this->get(route('produk', $produk))
            ->assertSee('<meta name="description" content="Kaos sablon untuk kelas dan acara sekolah. Mulai Rp 55.000 per pcs di Setia Sport Wonogiri.">', false);
    }

    public function test_beranda_mengenalkan_situs_dan_toko_dengan_alamat_terpecah(): void
    {
        $graf = $this->dataTerstruktur($this->get(route('beranda')))[0]['@graph'];

        $this->assertSame('WebSite', $graf[0]['@type']);
        $this->assertSame('Setia Sport', $graf[0]['name']);
        $this->assertSame('Setia Sport Wonogiri', $graf[0]['alternateName']);

        $this->assertSame('+62-851-6002-5810', $graf[1]['telephone']);
        $this->assertSame([
            '@type' => 'PostalAddress',
            'streetAddress' => 'Jl. Manyar II No.2, Sukorejo, Giripurwo, Kec. Wonogiri',
            'addressLocality' => 'Wonogiri',
            'addressRegion' => 'Jawa Tengah',
            'postalCode' => '57612',
            'addressCountry' => 'ID',
        ], $graf[1]['address']);
    }

    public function test_jam_buka_toko_dikirim_per_rentang_hari(): void
    {
        $this->assertSame([
            [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
                'opens' => '08:00',
                'closes' => '16:00',
            ],
            [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Sunday'],
                'opens' => '08:00',
                'closes' => '14:00',
            ],
        ], $this->toko()['openingHoursSpecification']);
    }

    /** Jam yang salah di Google lebih buruk daripada tanpa jam. */
    public function test_jam_buka_yang_satu_barisnya_tidak_terbaca_tidak_dikirim(): void
    {
        Setting::simpan('toko_jam_buka', "Senin-Sabtu 08.00-16.00\nMinggu tutup");

        $this->assertArrayNotHasKey('openingHoursSpecification', $this->toko());
    }

    public function test_tautan_peta_toko_menjadi_has_map(): void
    {
        Setting::simpan('maps_embed', 'https://maps.app.goo.gl/contoh');

        $this->assertSame('https://maps.app.goo.gl/contoh', $this->toko()['hasMap']);
    }

    public function test_judul_tanpa_kota_kalau_alamat_tidak_menyebut_kabupaten(): void
    {
        Setting::simpan('toko_alamat', 'Jl. Manyar II No.2 Wonogiri');
        $produk = Product::where('sku', 'BOLA-MITRE-01')->firstOrFail();

        $this->get(route('produk', $produk))
            ->assertSee('<title>Bola Futsal Mitre Ultimatch | Setia Sport</title>', false);
    }

    public function test_remah_produk_mengikuti_kategori_dan_induknya(): void
    {
        $produk = Product::where('sku', 'BOLA-MITRE-01')->firstOrFail();

        $remah = $this->dataTerstruktur($this->get(route('produk', $produk)))[1];

        $this->assertSame('BreadcrumbList', $remah['@type']);
        $this->assertSame(
            ['Katalog', 'Bola', 'Futsal', 'Bola Futsal Mitre Ultimatch'],
            array_column($remah['itemListElement'], 'name'),
        );
        $this->assertSame(route('produk', $produk), $remah['itemListElement'][3]['item']);
    }

    public function test_tag_verifikasi_situs_hanya_ditulis_kalau_diisi(): void
    {
        $this->get(route('beranda'))->assertDontSee('google-site-verification', false);

        config(['services.verifikasi_situs.google' => 'kode-google-123']);

        $this->get(route('beranda'))
            ->assertSee('<meta name="google-site-verification" content="kode-google-123">', false);
    }

    /**
     * @return array<string, array{0: string, 1: array{jalan: string, kota: ?string, provinsi: ?string, kode_pos: ?string}}>
     */
    public static function alamat(): array
    {
        return [
            'kabupaten bergaya Google Maps' => [
                'Jl. Manyar II No.2, Sukorejo, Kec. Wonogiri, Kabupaten Wonogiri, Jawa Tengah 57612',
                ['jalan' => 'Jl. Manyar II No.2, Sukorejo, Kec. Wonogiri', 'kota' => 'Wonogiri', 'provinsi' => 'Jawa Tengah', 'kode_pos' => '57612'],
            ],
            'kota dan diakhiri Indonesia' => [
                'Jl. Slamet Riyadi 1, Kota Surakarta, Jawa Tengah 57111, Indonesia',
                ['jalan' => 'Jl. Slamet Riyadi 1', 'kota' => 'Surakarta', 'provinsi' => 'Jawa Tengah', 'kode_pos' => '57111'],
            ],
            'kabupaten di bagian terakhir tanpa provinsi' => [
                'Jl. Pemuda 3, Kab. Wonogiri',
                ['jalan' => 'Jl. Pemuda 3', 'kota' => 'Wonogiri', 'provinsi' => null, 'kode_pos' => null],
            ],
            'tanpa kabupaten tidak ditebak' => [
                'Jl. Manyar II No.2 Wonogiri',
                ['jalan' => 'Jl. Manyar II No.2 Wonogiri', 'kota' => null, 'provinsi' => null, 'kode_pos' => null],
            ],
        ];
    }

    /** @param array{jalan: string, kota: ?string, provinsi: ?string, kode_pos: ?string} $harapan */
    #[DataProvider('alamat')]
    public function test_alamat_dipecah_hanya_bagian_yang_dikenali(string $alamat, array $harapan): void
    {
        $this->assertSame($harapan, MesinPencari::bagianAlamat($alamat));
    }
}
