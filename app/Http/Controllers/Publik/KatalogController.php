<?php

namespace App\Http\Controllers\Publik;

use App\Enums\FulfillmentType;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Support\DataTerstruktur;
use App\Support\MesinPencari;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class KatalogController extends Controller
{
    /**
     * Pilihan urutan katalog (KEP-165). Kunci pertama adalah bawaan: nama A
     * sampai Z, seperti sebelum pilihan ini ada.
     *
     * @var array<string, string>
     */
    public const URUTAN = [
        'nama' => 'Nama A–Z',
        'terbaru' => 'Terbaru',
    ];

    public function index(Request $request): View
    {
        $urut = array_key_exists($request->string('urut')->toString(), self::URUTAN)
            ? $request->string('urut')->toString()
            : 'nama';

        $kategoriTerpilih = $request->filled('kategori')
            ? Category::where('slug', $request->string('kategori'))->first()
            : null;

        $jalur = $request->string('jalur')->toString();

        $produk = Product::query()
            ->aktif()
            ->with(['images', 'priceTiers', 'prices', 'variants'])
            ->when($kategoriTerpilih, function ($q) use ($kategoriTerpilih) {
                // Memilih kategori induk ikut menampilkan seluruh anaknya.
                $ids = Category::where('parent_id', $kategoriTerpilih->id)
                    ->pluck('id')
                    ->push($kategoriTerpilih->id);

                $q->whereIn('category_id', $ids);
            })
            ->when($jalur === 'stok', fn ($q) => $q->whereIn('fulfillment_type', [
                FulfillmentType::READY_STOCK->value, FulfillmentType::BOTH->value,
            ]))
            ->when($jalur === 'kustom', fn ($q) => $q->whereIn('fulfillment_type', [
                FulfillmentType::PREORDER->value, FulfillmentType::BOTH->value,
            ]))
            ->when($request->filled('q'), function ($q) use ($request) {
                // % dan _ dibaca sebagai huruf biasa, bukan pola (KEP-105, seperti pesanan di KEP-099).
                $cari = '%'.addcslashes($request->string('q')->toString(), '%_\\').'%';
                $q->where(fn ($w) => $w->where('nama', 'like', $cari)->orWhere('sku', 'like', $cari));
            })
            ->when(
                $urut === 'terbaru',
                fn ($q) => $q->latest()->orderByDesc('id'),
                fn ($q) => $q->orderBy('nama'),
            )
            ->paginate(24);

        [$judul, $keterangan] = $this->judul($request, $kategoriTerpilih, $jalur);
        $judulPencarian = $this->judulPencarian($kategoriTerpilih, $jalur);

        return view('publik.katalog', [
            'produk' => $produk,
            'urut' => $urut,
            'judul' => $judul,
            // Judul tab untuk Google (KEP-185). Hasil pencarian tidak diindeks,
            // jadi tetap memakai judul biasa.
            'judulTabLengkap' => $request->filled('q') ? null : MesinPencari::judul($judulPencarian, $produk->currentPage()),
            'deskripsi' => MesinPencari::deskripsiKatalog($kategoriTerpilih, $jalur, $judulPencarian),
            // Satu alamat resmi: kategori yang tidak ada, jalur yang tidak
            // dikenal, dan "page=1" tidak boleh menjadi halaman tersendiri.
            'kanonik' => route('katalog', array_filter([
                'kategori' => $kategoriTerpilih?->slug,
                'jalur' => in_array($jalur, ['stok', 'kustom'], true) ? $jalur : null,
                'page' => $produk->currentPage() > 1 ? $produk->currentPage() : null,
            ])),
            'remah' => $kategoriTerpilih && ! $request->filled('q')
                ? DataTerstruktur::remah(array_values(array_filter([
                    ['Katalog', route('katalog')],
                    $kategoriTerpilih->parent
                        ? [$kategoriTerpilih->parent->nama, route('katalog', ['kategori' => $kategoriTerpilih->parent->slug])]
                        : null,
                    [$kategoriTerpilih->nama, route('katalog', ['kategori' => $kategoriTerpilih->slug])],
                ])))
                : null,
            // Judul besar kategori anak cukup namanya; induknya tampil sebagai
            // jejak tepat di atasnya.
            'judulBesar' => $request->filled('q') || ! $kategoriTerpilih ? $judul : $kategoriTerpilih->nama,
            'induk' => $request->filled('q') ? null : $kategoriTerpilih?->parent,
            'judulTab' => $produk->currentPage() > 1 ? $judul.' (halaman '.$produk->currentPage().')' : $judul,
            'keterangan' => $keterangan,
            // Jumlah awal diambil dari MOQ terkecil, jadi angkanya masuk akal
            // sejak halaman dibuka dan tidak menampilkan peringatan minimum.
            'qtyAwal' => (int) (Product::query()
                ->aktif()
                ->whereIn('fulfillment_type', [
                    FulfillmentType::PREORDER->value, FulfillmentType::BOTH->value,
                ])
                ->min('moq') ?: 12),
            // Pembeda dua jalur pindah ke sini dari halaman depan (KEP-024).
            'semuaKategori' => Category::with('parent')
                ->whereNotNull('parent_id')
                ->where('aktif', true)
                ->orderBy('nama')
                ->get(),
        ]);
    }

    public function show(Product $produk): View
    {
        abort_unless($produk->aktif, 404);

        $produk->load(['category.parent', 'images', 'variants', 'priceTiers', 'options.values.material', 'prices']);

        // Jejak yang sama dengan remah roti di atas judul produk (KEP-185).
        $remah = DataTerstruktur::remah(array_values(array_filter([
            ['Katalog', route('katalog')],
            $produk->category->parent
                ? [$produk->category->parent->nama, route('katalog', ['kategori' => $produk->category->parent->slug])]
                : null,
            [$produk->category->nama, route('katalog', ['kategori' => $produk->category->slug])],
            [$produk->nama, route('produk', $produk)],
        ])));

        return view('publik.produk', compact('produk', 'remah'));
    }

    /**
     * Satu judul untuk tab, judul besar, dan judul yang menempel di HP
     * (KEP-101). Dulu ketiganya berbeda: tab "Bola › Futsal" dengan judul
     * besar "Futsal", tab "Custom jersey" dengan judul besar "Pesan kustom",
     * dan bilah yang menempel di HP selalu "Katalog" apa pun yang dibuka.
     *
     * Nama kategori anak tidak unik ("Futsal" ada di bawah Bola dan di bawah
     * Jersey, "Custom" di bawah Celana dan Jaket), jadi induknya ikut. Hasil
     * pencarian tidak boleh berjudul sama dengan katalog tanpa pencarian.
     * "Custom jersey" mengikuti label menu yang diklik pelanggan.
     *
     * @return array{0: string, 1: ?string} judul dan keterangan di bawahnya
     */
    private function judul(Request $request, ?Category $kategori, string $jalur): array
    {
        if ($request->filled('q')) {
            return ['Hasil pencarian "'.$request->string('q')->squish()->limit(40).'"', null];
        }

        if ($kategori) {
            return [
                $kategori->parent ? $kategori->parent->nama.' › '.$kategori->nama : $kategori->nama,
                $kategori->deskripsi,
            ];
        }

        // Penjelasan jalur ada di kartu cara belanja yang sedang aktif (KEP-142);
        // kalimat kedua di bawah judul membuatnya terbaca dobel.
        return match ($jalur) {
            'stok' => ['Ready Stock', null],
            'kustom' => ['Custom jersey', null],
            default => ['Katalog produk', null],
        };
    }

    /**
     * Nama halaman seperti yang diketik orang di Google (KEP-185): "Sepatu
     * Futsal", bukan "Sepatu › Futsal"; "Katalog perlengkapan olahraga",
     * bukan "Katalog produk". Kotanya ditambahkan MesinPencari::judul().
     */
    private function judulPencarian(?Category $kategori, string $jalur): string
    {
        if ($kategori) {
            $induk = $kategori->parent?->nama;

            return $induk && ! Str::contains($kategori->nama, $induk, true)
                ? $induk.' '.$kategori->nama
                : $kategori->nama;
        }

        return match ($jalur) {
            'stok' => 'Perlengkapan olahraga ready stock',
            'kustom' => 'Custom jersey',
            default => 'Katalog perlengkapan olahraga',
        };
    }
}
