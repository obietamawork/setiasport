<?php

namespace Tests\Feature;

use App\Jobs\KabariIndexNow;
use App\Models\Product;
use App\Services\IndexNow;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Produk baru atau yang berubah dikabarkan ke Bing lewat IndexNow, dan foto
 * atau harga baru ikut memperbarui tanggal ubah produknya (KEP-186).
 */
class IndexNowTest extends TestCase
{
    use RefreshDatabase;

    private const KUNCI = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SettingSeeder::class, CatalogSeeder::class]);
    }

    private function bola(): Product
    {
        return Product::where('sku', 'BOLA-MITRE-01')->firstOrFail();
    }

    public function test_produk_yang_berubah_dikabarkan_lima_menit_kemudian(): void
    {
        config(['services.indexnow.kunci' => self::KUNCI]);
        Queue::fake();
        $this->freezeTime();
        $produk = $this->bola();

        $produk->update(['nama' => 'Bola Futsal Mitre Ultimatch 2027']);

        Queue::assertPushed(KabariIndexNow::class, fn (KabariIndexNow $kabar) => $kabar->produkId === $produk->id
            && $kabar->delay->eq(now()->addMinutes(5)));
    }

    public function test_tanpa_kunci_tidak_ada_kabar(): void
    {
        Queue::fake();

        $this->bola()->update(['nama' => 'Bola Futsal Mitre Ultimatch 2027']);

        Queue::assertNothingPushed();
    }

    public function test_simpan_tanpa_perubahan_tidak_dikabarkan(): void
    {
        config(['services.indexnow.kunci' => self::KUNCI]);
        Queue::fake();

        $this->bola()->save();

        Queue::assertNothingPushed();
    }

    public function test_foto_baru_memperbarui_tanggal_produk_dan_dikabarkan(): void
    {
        config(['services.indexnow.kunci' => self::KUNCI]);
        Queue::fake();
        $produk = $this->bola();
        $this->travelTo('2026-12-10 09:30:00');

        $produk->images()->create(['external_url' => 'https://cdn.contoh.test/bola.jpg', 'urutan' => 0]);

        $this->assertSame('2026-12-10 09:30:00', $produk->fresh()->updated_at->format('Y-m-d H:i:s'));
        Queue::assertPushed(KabariIndexNow::class, fn (KabariIndexNow $kabar) => $kabar->produkId === $produk->id);
    }

    public function test_kabar_berisi_alamat_produk_terkini_dan_lokasi_kunci(): void
    {
        config(['services.indexnow.kunci' => self::KUNCI]);
        Http::fake([IndexNow::TITIK => Http::response('', 202)]);
        $produk = $this->bola();

        $produk->update(['slug' => 'bola-mitre-ultimatch']);

        Http::assertSent(fn (Request $kirim) => $kirim->url() === IndexNow::TITIK
            && $kirim['host'] === parse_url(url('/'), PHP_URL_HOST)
            && $kirim['key'] === self::KUNCI
            && $kirim['keyLocation'] === url('/indexnow.txt')
            && $kirim['urlList'] === [url('/produk/bola-mitre-ultimatch')]);
    }

    /** Nama produk draf ada di alamatnya; mengumumkannya sama dengan membocorkannya. */
    public function test_produk_tidak_aktif_tidak_dikabarkan(): void
    {
        config(['services.indexnow.kunci' => self::KUNCI]);
        Http::fake();
        $produk = $this->bola();

        $produk->update(['aktif' => false, 'nama' => 'Jersey Rahasia Tim Juara']);
        $produk->images()->create(['external_url' => 'https://cdn.contoh.test/rahasia.jpg', 'urutan' => 0]);

        Http::assertNothingSent();
    }

    public function test_penolakan_indexnow_hanya_dicatat(): void
    {
        config(['services.indexnow.kunci' => self::KUNCI]);
        Http::fake([IndexNow::TITIK => Http::response('Key not valid', 403)]);
        Log::spy();

        $terkirim = app(IndexNow::class)->kirim([url('/produk/bola-futsal-mitre-ultimatch')]);

        $this->assertFalse($terkirim);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $pesan, array $data) => $data['status'] === 403);
    }

    public function test_berkas_kunci_hanya_ada_kalau_kunci_diisi(): void
    {
        $this->get(route('indexnow'))->assertNotFound();

        config(['services.indexnow.kunci' => self::KUNCI]);

        $this->get(route('indexnow'))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertContent(self::KUNCI);
    }
}
