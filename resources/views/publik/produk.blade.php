@extends('layouts.publik')
@section('judul', $produk->nama)
{{-- Untuk Google (KEP-185): kota di judul tab, harga dan tempat di deskripsi. --}}
@section('judul_lengkap', \App\Support\MesinPencari::judul($produk->nama))
@section('deskripsi', \App\Support\MesinPencari::deskripsiProduk($produk))
@section('og_tipe', 'product')
@if ($produk->images->first()?->url)
    @section('og_gambar', url($produk->images->first()->url))
@endif
@section('subjudul', $produk->nama)
@section('subcatatan', 'Lihat rincian produk, harga, dan cara memesannya.')

{{-- Data produk untuk mesin pencari (KEP-089): harga dan ketersediaan yang
     sama dengan yang tampil di halaman ini. --}}
@push('kepala')
    <script type="application/ld+json">@json(\App\Support\DataTerstruktur::produk($produk), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)</script>
    <script type="application/ld+json">@json($remah, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)</script>
@endpush

@section('isi')
@php
    $adaStok = $produk->punyaJalurReadyStock();
    $adaKustom = $produk->punyaJalurKustom();
    $jalurAwal = $adaStok ? 'stok' : 'kustom';

    $ukuran = collect(urutkan_ukuran($produk->variants->pluck('ukuran')));
    $warna = $produk->variants->pluck('warna')->filter()->unique()->sort()->values();
    $matriks = $ukuran->isNotEmpty() && $warna->isNotEmpty();

    // Dipakai pilihan kotak di bawah: satu baris per kombinasi yang benar-benar
    // ada, lengkap dengan sisa stoknya.
    $dataVarian = $produk->variants->map(fn ($v) => [
        'id' => $v->id,
        'warna' => $v->warna ?? '',
        'ukuran' => $v->ukuran ?? '',
        'stok' => $v->stok_tersedia,
    ])->values();

    // Warna -> indeks gambar, dan nilai opsi kustom -> indeks gambar (KEP-066).
    // Dua peta terpisah karena dua sistem varian yang berbeda: warna dari
    // varian ready stock, nilai opsi dari konfigurator kustom (bahan, kerah,
    // dst). Gambar pertama yang menandai suatu warna/pilihan yang dipakai
    // kalau lebih dari satu ditandai sama.
    $gambarPerWarna = [];
    $gambarPerOpsi = [];
    foreach ($produk->images as $i => $g) {
        if ($g->warna && ! isset($gambarPerWarna[$g->warna])) {
            $gambarPerWarna[$g->warna] = $i;
        }
        if ($g->option_value_id && ! isset($gambarPerOpsi[$g->option_value_id])) {
            $gambarPerOpsi[$g->option_value_id] = $i;
        }
    }
@endphp

<div class="mx-auto max-w-6xl px-5 py-8">

    <nav class="text-sm text-muted" aria-label="Remah roti">
        <a href="{{ route('katalog') }}" class="tautan area-sentuh">Katalog</a>
        @if ($produk->category->parent)
            <span class="mx-2 text-line-strong">/</span>
            <a href="{{ route('katalog', ['kategori' => $produk->category->parent->slug]) }}" class="tautan area-sentuh">
                {{ $produk->category->parent->nama }}
            </a>
        @endif
        <span class="mx-2 text-line-strong">/</span>
        <a href="{{ route('katalog', ['kategori' => $produk->category->slug]) }}" class="tautan area-sentuh">
            {{ $produk->category->nama }}
        </a>
    </nav>

    {{-- Di layar sempit urutannya gambar, kotak beli, lalu spesifikasi. Harga
         dan tombol beli tidak boleh terkubur di bawah tabel rujukan yang
         panjang; itu pertanyaan pertama pelanggan. --}}
    {{-- Dua kolom mulai tablet (md), bukan baru di layar lebar: di tablet
         tegak gambarnya dulu melebar selebar layar (±730×545px) dan kotak
         beli terdorong ke bawah lipatan pertama. --}}
    <div class="mt-6 flex flex-col gap-8 md:flex-row md:items-start md:gap-8 lg:gap-10">
        {{-- Gambar dan spesifikasi dibungkus jadi satu kolom di layar lebar
             (display:contents di bawah lg supaya kotak beli tetap bisa
             disisipkan di antara keduanya secara visual lewat urutan flex).
             Tanpa pembungkus ini, baris grid lama memaksa tinggi kolom kiri
             mengikuti kotak beli yang jauh lebih tinggi, menyisakan area
             kosong raksasa di bawah gambar. --}}
        <div class="contents md:flex md:min-w-0 md:flex-1 md:flex-col md:gap-8">
        <div class="min-w-0">
            @if ($produk->images->isNotEmpty())
                {{-- gambarPerWarna/gambarPerOpsi dikirim dari server (KEP-066);
                     event 'warna-dipilih' dan 'opsi-dipilih' datang dari kotak
                     beli, komponen Alpine yang berbeda di bagian lain halaman. --}}
                <div x-data="{ aktif: 0, gambarPerWarna: @js($gambarPerWarna), gambarPerOpsi: @js($gambarPerOpsi) }"
                     @warna-dipilih.window="if ($event.detail in gambarPerWarna) aktif = gambarPerWarna[$event.detail]"
                     @opsi-dipilih.window="if ($event.detail in gambarPerOpsi) aktif = gambarPerOpsi[$event.detail]">
                    {{-- Keterangan gambar (KEP-141) ditulis toko di Panel dan tampil di
                         bawah foto yang sedang dilihat. Keterangan kosong tersimpan
                         sebagai nama produk, yang sudah jadi judul, jadi tidak diulang. --}}
                    @php
                        $keteranganFoto = $produk->images->map(fn ($g) => filled($g->alt)
                            && Str::lower(trim($g->alt)) !== Str::lower(trim($produk->nama)) ? $g->alt : null);
                    @endphp
                    <figure>
                        <div class="kartu relative aspect-4/3 overflow-hidden bg-navy-50">
                            @foreach ($produk->images as $g)
                                <img x-show="aktif === {{ $loop->index }}" src="{{ $g->url }}"
                                     alt="{{ $g->alt ?? $produk->nama }}"
                                     width="{{ $g->lebar }}" height="{{ $g->tinggi }}"
                                     class="absolute inset-0 h-full w-full object-cover"
                                     {{ $loop->first ? '' : 'loading=lazy' }} decoding="async">
                            @endforeach
                        </div>
                        @if ($keteranganFoto->filter()->isNotEmpty())
                            <figcaption class="text-sm leading-relaxed text-muted">
                                @foreach ($keteranganFoto as $i => $teks)
                                    @if ($teks)
                                        <span x-show="aktif === {{ $i }}" @if ($i > 0) x-cloak @endif class="mt-2 block">{{ $teks }}</span>
                                    @endif
                                @endforeach
                            </figcaption>
                        @endif
                    </figure>

                    @if ($produk->images->count() > 1)
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ($produk->images as $g)
                                <button type="button" @click="aktif = {{ $loop->index }}"
                                        :class="aktif === {{ $loop->index }} ? 'border-navy' : 'border-line hover:border-navy-300'"
                                        class="relative size-16 overflow-hidden rounded-[7px] border-2 bg-navy-50"
                                        aria-label="Lihat gambar {{ $loop->iteration }}">
                                    <img src="{{ $g->thumb_url }}" alt=""
                                         class="absolute inset-0 h-full w-full object-cover" loading="lazy">
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>
            @elseif ($produk->pola)
                {{-- Sketsa pola (KEP-106) selama produk belum punya foto. --}}
                <div class="kartu p-5 sm:p-8">
                    <x-pola :pola="$produk->pola" class="mx-auto max-w-lg" />
                    <p class="mt-5 text-center text-xs text-muted">
                        Sketsa pola tanpa desain. Warna, motif, dan logo mengikuti pesanan Anda.
                    </p>
                </div>
            @else
                {{-- Ikon jenis barang, bukan inisial (KEP-169). --}}
                @php
                    $ikonBarang = ikon_barang($produk->nama);
                @endphp
                <div class="kartu flex aspect-4/3 items-center justify-center bg-navy-50">
                    <span aria-hidden="true" class="flex size-28 items-center justify-center rounded-full bg-field text-navy shadow-sm">
                        <x-ikon :nama="$ikonBarang" ukuran="size-14" />
                    </span>
                </div>
            @endif
        </div>
        <div class="order-3 min-w-0 space-y-10">
            @if ($produk->deskripsi)
                <div class="kolom-baca mt-8 leading-relaxed text-muted">{!! nl2br(e($produk->deskripsi)) !!}</div>
            @endif

            @if ($adaStok && $matriks)
                {{-- Matriks ukuran x warna dengan stok sebenarnya. Dropdown akan
                     menyembunyikan justru informasi yang paling menentukan
                     keputusan: ukuran mana yang masih ada. --}}
                <section class="mt-10">
                    <h2 class="judul-tampil text-[1.75rem]">Stok per ukuran</h2>
                    {{-- tabindex: tabel yang lebih lebar dari layar HP harus bisa
                         digeser dengan papan ketik juga, bukan hanya jari (KEP-107). --}}
                    <div class="mt-4 overflow-x-auto" tabindex="0" role="region" aria-label="Stok per ukuran, bisa digeser">
                        <table class="w-full min-w-100 border-collapse border border-line bg-field text-sm">
                            <thead>
                                <tr>
                                    <th class="border border-line px-3 py-2 text-left font-semibold">Ukuran</th>
                                    @foreach ($warna as $w)
                                        <th class="border border-line px-3 py-2 text-left font-semibold">{{ $w }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($ukuran as $u)
                                    <tr>
                                        <th class="border border-line px-3 py-2 text-left font-semibold">{{ $u }}</th>
                                        @foreach ($warna as $w)
                                            @php
                                                $v = $produk->variants->first(fn ($x) => $x->ukuran === $u && $x->warna === $w);
                                                $sisa = $v?->stok_tersedia ?? 0;
                                            @endphp
                                            <td class="border border-line px-3 py-2 tabular {{ $sisa === 0 ? 'bg-paper text-muted' : '' }}">
                                                @if (! $v)
                                                   
                                                @elseif ($sisa === 0)
                                                    Habis
                                                @else
                                                    {{ $sisa }}
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            @if ($adaKustom && $produk->options->isNotEmpty())
                <section class="mt-10">
                    <h2 class="judul-tampil text-[1.75rem]">Pilihan untuk pesanan kustom</h2>
                    <dl class="mt-4 divide-y divide-line border border-line bg-field">
                        @foreach ($produk->options as $opsi)
                            <div class="grid gap-2 p-4 sm:grid-cols-[160px_1fr]">
                                <dt class="font-semibold">{{ $opsi->nama }}</dt>
                                <dd class="text-sm">
                                    <div class="flex flex-wrap gap-x-5 gap-y-1.5">
                                        @foreach ($opsi->values as $v)
                                            <span>
                                                {{ $v->label }}
                                                @if ($v->tambahan_harga !== 0)
                                                    <span class="tabular text-muted">
                                                        {{ $v->tambahan_harga > 0 ? '+' : '−' }}{{ rupiah(abs($v->tambahan_harga)) }}
                                                        @if ($v->basis === \App\Enums\PriceBasis::PER_ITEM)
                                                            <span class="font-semibold text-navy-700">sekali</span>
                                                        @else
                                                            / pcs
                                                        @endif
                                                    </span>
                                                @endif
                                            </span>
                                        @endforeach
                                    </div>

                                    {{-- Kamus bahan (KEP-072): penjelasan untuk pelanggan awam,
                                         cuma ditampilkan untuk nilai yang memang ditautkan. Fotonya
                                         (KEP-110) memperlihatkan emboss dan tekstur kain; diketuk
                                         untuk melihat ukuran penuhnya. --}}
                                    @if ($opsi->values->contains(fn ($v) => $v->material?->deskripsi || $v->material?->gambar_path))
                                        <dl class="mt-3 space-y-2.5 border-t border-line pt-3 text-xs leading-relaxed text-muted">
                                            @foreach ($opsi->values as $v)
                                                @if ($v->material?->deskripsi || $v->material?->gambar_path)
                                                    <div class="flex items-start gap-3">
                                                        @if ($v->material->thumb_url)
                                                            <a href="{{ $v->material->gambar_url }}" target="_blank" rel="noopener" class="shrink-0"
                                                               title="Lihat tekstur {{ $v->label }} lebih dekat">
                                                                <img src="{{ $v->material->thumb_url }}" alt="Tekstur bahan {{ $v->label }}"
                                                                     width="56" height="56" loading="lazy"
                                                                     class="size-14 rounded-[6px] border border-line object-cover">
                                                            </a>
                                                        @endif
                                                        <div class="min-w-0">
                                                            <dt class="font-medium text-ink">{{ $v->label }}</dt>
                                                            @if ($v->material->deskripsi)
                                                                <dd>{{ $v->material->deskripsi }}</dd>
                                                            @endif
                                                        </div>
                                                    </div>
                                                @endif
                                            @endforeach
                                        </dl>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                    <p class="mt-3 text-sm text-muted">
                        Biaya bertanda <span class="font-semibold text-navy-700">sekali</span> dikenakan satu kali
                        untuk seluruh pesanan, bukan per potong.
                    </p>
                </section>
            @endif
        </div>
        </div>
        <aside x-data="{ jalur: '{{ $jalurAwal }}' }"
               class="order-2 min-w-0 md:w-80 md:shrink-0 md:sticky md:top-20 md:self-start lg:w-[390px]">
            {{-- Kotak beli Kit Tim (KEP-169): kartu bersudut bulat, nama produk huruf
                 tampil, harga tinta. Merah hanya di tombol beli atau pesan. --}}
            <div class="kartu overflow-hidden">
                <div class="border-b border-line p-5">
                    <h1 class="judul-tampil text-[2rem] text-balance">{{ $produk->nama }}</h1>
                    <p class="mt-1 text-sm text-muted tabular">{{ $produk->sku }}</p>
                </div>

                @if ($adaStok && $adaKustom)
                    {{-- Produk hybrid: dua jalur benar-benar terpisah, termasuk harganya.
                         Harga kustom pada jumlah besar bisa LEBIH MURAH daripada stok
                         satuan, dan itu memang wajar. --}}
                    <div class="grid grid-cols-2 border-b border-line">
                        {{-- Label dua baris (KEP-107): "Custom (Pre-Order)" sebaris patah
                             di tengah kata pada HP 360 px. aria-pressed membawa
                             pilihan yang aktif, yang dulu hanya terlihat dari warna. --}}
                        <button type="button" @click="jalur = 'stok'" :aria-pressed="(jalur === 'stok').toString()"
                                :class="jalur === 'stok' ? 'bg-navy text-white' : 'bg-field hover:bg-navy-50'"
                                class="px-4 py-2.5 text-sm leading-tight font-semibold">
                            Ready Stock
                            <span class="block text-xs font-normal">Siap kirim</span>
                        </button>
                        <button type="button" @click="jalur = 'kustom'" :aria-pressed="(jalur === 'kustom').toString()"
                                :class="jalur === 'kustom' ? 'bg-navy text-white' : 'bg-field hover:bg-navy-50'"
                                class="border-l border-line px-4 py-2.5 text-sm leading-tight font-semibold">
                            Custom
                            <span class="block text-xs font-normal">Pre-Order</span>
                        </button>
                    </div>
                @endif

                @if ($adaStok)
                    <div x-show="jalur === 'stok'" class="space-y-4 p-5">
                        <div>
                            <p class="numeral text-4xl text-ink">{{ rupiah($produk->harga_dasar) }}</p>
                            <p class="mt-2 flex items-center gap-1.5 text-sm font-semibold text-ok"><x-ikon nama="centang" ukuran="size-4" class="shrink-0" />Siap diambil {{ siap_stok() }} pada jam buka.</p>
                        </div>

                        @php
                            $tersedia = $produk->variants->filter(fn ($v) => $v->stok_tersedia > 0);
                        @endphp

                        @if ($tersedia->isEmpty())
                            <p class="border-l-2 border-line-strong bg-paper p-3 text-sm leading-relaxed">
                                Semua ukuran sedang habis. Kami bisa membuatkannya lewat pesanan
                                kustom, atau hubungi toko untuk menanyakan stok masuk berikutnya.
                            </p>
                        @else
                            <form method="POST" action="{{ route('keranjang.tambah') }}" class="space-y-3"
                                  x-data="pilihVarian(@js($dataVarian), @js($warna->values()), @js($ukuran->values()))">
                                @csrf

                                @if ($tersedia->count() === 1 && ! $matriks)
                                    <input type="hidden" name="variant_id" value="{{ $tersedia->first()->id }}">
                                    <p class="text-sm tabular">
                                        Stok tersedia: <strong>{{ $tersedia->first()->stok_tersedia }}</strong>
                                    </p>
                                @else
                                    {{-- Kotak pilihan, bukan dropdown (KEP-045). Ukuran yang
                                         habis tetap ditampilkan dalam keadaan mati: pembeli
                                         perlu tahu ukurannya memang ada tapi sedang kosong,
                                         bukan mengira toko tidak pernah menjualnya. --}}
                                    <div class="space-y-4">
                                        <template x-if="warna.length > 0">
                                            <div>
                                                <p class="label-form">Warna: <span class="font-normal" x-text="warnaDipilih"></span></p>
                                                <div class="flex flex-wrap gap-2">
                                                    <template x-for="w in warna" :key="w">
                                                        <button type="button" @click="pilihWarna(w)"
                                                                class="rounded-[8px] border px-3 py-2 text-sm transition-colors"
                                                                :class="warnaDipilih === w
                                                                    ? 'border-navy bg-navy-50 font-medium text-navy-800'
                                                                    : 'border-line hover:border-navy-300'"
                                                                x-text="w"></button>
                                                    </template>
                                                </div>
                                            </div>
                                        </template>

                                        <div>
                                            <p class="label-form">Ukuran</p>
                                            <div class="flex flex-wrap gap-2">
                                                {{-- Sisa stok yang tinggal sedikit tertulis di tombolnya
                                                     sendiri (KEP-169), jadi pembeli tidak perlu mengetuk
                                                     ukuran satu per satu untuk tahu mana yang hampir habis. --}}
                                                <template x-for="u in ukuran" :key="u">
                                                    <button type="button" @click="ukuranDipilih = u"
                                                            :disabled="stokUntuk(u) < 1"
                                                            class="flex min-h-12 min-w-14 flex-col items-center justify-center rounded-[8px] border px-3 py-1.5 text-sm leading-tight transition-colors disabled:cursor-not-allowed disabled:border-dashed disabled:bg-paper disabled:text-muted"
                                                            :class="ukuranDipilih === u
                                                                ? 'border-navy bg-navy-50 font-bold text-navy-800 ring-1 ring-navy'
                                                                : 'border-line-strong font-semibold hover:border-navy-300'">
                                                        <span x-text="u"></span>
                                                        <span x-show="stokUntuk(u) > 0 && stokUntuk(u) <= 5" x-cloak
                                                              class="text-xs font-semibold text-warn" x-text="'sisa ' + stokUntuk(u)"></span>
                                                        <span x-show="stokUntuk(u) < 1" x-cloak class="text-xs font-medium">habis</span>
                                                    </button>
                                                </template>
                                            </div>
                                            <p class="mt-2 text-sm text-muted" x-show="ukuranDipilih" x-cloak>
                                                Sisa <span class="tabular" x-text="stokUntuk(ukuranDipilih)"></span> pcs.
                                            </p>
                                        </div>

                                        <input type="hidden" name="variant_id" :value="varianId">
                                    </div>
                                @endif

                                <div>
                                    <label for="qty" class="label-form">Jumlah</label>
                                    @if ($tersedia->count() === 1 && ! $matriks)
                                        <x-jumlah id="qty" name="qty" value="1" :max="$tersedia->first()->stok_tersedia" required />
                                    @else
                                        {{-- Batasnya mengikuti sisa stok ukuran yang dipilih. --}}
                                        <x-jumlah id="qty" name="qty" value="1" ::max="ukuranDipilih ? stokUntuk(ukuranDipilih) : null" required />
                                    @endif
                                </div>

                                {{-- Dua jalan dari satu formulir (KEP-091). "Beli sekarang"
                                     langsung ke data pemesan; "Masukkan ke keranjang" untuk
                                     yang masih ingin menambah barang lain. Keduanya memakai
                                     keranjang yang sama, jadi isi keranjang sebelumnya ikut
                                     ke checkout dan tetap bisa dikeluarkan di sana. --}}
                                <div class="grid gap-2">
                                    {{-- Di HP "Beli sekarang" menempel di dasar layar bersama
                                         tombol Chat, menggantikan bilah navigasi (KEP-174). --}}
                                    @section('kelas-body', 'ada-aksi-bawah')
                                    <div class="aksi-bawah">
                                        <x-tombol-chat-bawah />
                                        <button type="submit" name="lanjut" value="checkout" class="tombol tombol-utama w-full"
                                                @if ($tersedia->count() !== 1 || $matriks) x-bind:disabled="!varianId" @endif>
                                            Beli sekarang
                                        </button>
                                    </div>
                                    <button type="submit" name="lanjut" value="keranjang" class="tombol tombol-garis w-full"
                                            @if ($tersedia->count() !== 1 || $matriks) x-bind:disabled="!varianId" @endif>
                                        <x-ikon nama="tambah" ukuran="size-4" />
                                        Masukkan ke keranjang
                                    </button>
                                    {{-- Tombol yang mati tanpa alasan membuat pembeli mengira
                                         halamannya rusak (KEP-107). --}}
                                    @if ($tersedia->count() !== 1 || $matriks)
                                        <p x-show="!varianId" class="text-center text-xs text-muted" aria-live="polite">
                                            Pilih ukuran dulu untuk melanjutkan.
                                        </p>
                                    @endif
                                </div>
                            </form>
                        @endif
                    </div>
                @endif

                @if ($adaKustom)
                    @php
                        $perUkuran = $produk->prices->isNotEmpty();
                        $termurah = $perUkuran
                            ? $produk->prices->min('harga_satuan')
                            : $produk->priceTiers->min('harga_satuan');
                    @endphp
                    <div x-show="jalur === 'kustom'" class="space-y-5 p-5">
                        <div>
                            <p class="numeral text-4xl text-ink">
                                {{ rupiah($termurah) }}<span class="text-base font-medium text-muted"> / pcs</span>
                            </p>
                            <p class="mt-2 text-sm text-muted">
                                @if ($perUkuran)
                                    Harga terendah. Harga akhirnya mengikuti bahan, model, dan ukuran
                                    yang Anda pilih, dan langsung terlihat saat memesan.
                                @else
                                    Harga terendah, berlaku mulai
                                    {{ $produk->priceTiers->firstWhere('harga_satuan', $termurah)?->min_qty }} pcs.
                                @endif
                            </p>
                        </div>

                        @if (! $perUkuran && $produk->priceTiers->isNotEmpty())
                            <div>
                                <p class="text-sm font-semibold">Harga per jumlah</p>
                                <ul class="mt-2 divide-y divide-line border border-line">
                                    @foreach ($produk->priceTiers as $t)
                                        <li class="flex items-baseline justify-between gap-4 px-3 py-2 text-sm">
                                            <span class="tabular">{{ $t->label }}</span>
                                            <span class="tabular font-semibold">{{ rupiah($t->harga_satuan) }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <dl class="space-y-2 text-sm">
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted">Minimum pesan</dt>
                                <dd class="tabular font-semibold">{{ $produk->moq }} pcs</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted">Waktu pengerjaan</dt>
                                <dd class="tabular font-semibold">{{ $produk->lead_time_hari }} hari kerja</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted">Nama &amp; nomor punggung</dt>
                                <dd class="font-semibold">{{ $produk->roster_wajib ? 'Wajib diisi' : 'Opsional' }}</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted">Uang muka</dt>
                                <dd class="tabular font-semibold">{{ setting('dp_minimum_persen', 50) }}%</dd>
                            </div>
                        </dl>

                        <p class="border-l-2 border-navy bg-navy-50 p-3 text-sm leading-relaxed">
                            Waktu pengerjaan dihitung sejak Anda menyetujui mockup, bukan sejak
                            pesanan masuk. Sisa pembayaran dilunasi setelah barang selesai dikerjakan,
                            lewat transfer atau di kasir, lalu barang siap diambil.
                        </p>

                        @if ($produk->prices->isNotEmpty())
                            {{-- Harganya per ukuran (KEP-039), jadi jumlah pesanan baru
                                 diketahui setelah daftar ukurannya diisi. Pemesanannya
                                 lewat alur empat langkah, bukan satu kotak jumlah. --}}
                            {{-- Merah: tombol ini memulai pesanan (KEP-169). --}}
                            @section('kelas-body', 'ada-aksi-bawah')
                            <div class="aksi-bawah">
                                <x-tombol-chat-bawah />
                                <a href="{{ route('kustom.buat', $produk) }}"
                                   class="tombol tombol-utama w-full justify-center">
                                    Buat pesanan
                                </a>
                            </div>
                            <p class="text-xs leading-relaxed text-muted">
                                Pilih bahan dan model, isi daftar ukuran, lalu harganya muncul
                                sebelum Anda memutuskan. Minimal {{ $produk->moq }} pcs.
                            </p>
                        @elseif ($produk->priceTiers->isEmpty())
                            <p class="border-l-2 border-line-strong bg-paper p-3 text-sm leading-relaxed">
                                Harga produk ini belum lengkap di sistem. Hubungi toko untuk penawaran.
                            </p>
                        @else
                            @include('komponen.konfigurator', ['produk' => $produk])
                        @endif
                    </div>
                @endif
            </div>
        </aside>
    </div>
</div>
@push('skrip')
<script nonce="{{ Vite::cspNonce() }}">
    function pilihVarian(varian, warna, ukuran) {
        return {
            varian, warna, ukuran,
            // Warna pertama yang benar-benar punya stok; membuka halaman pada
            // warna yang habis membuat semua ukuran tampak mati.
            warnaDipilih: warna.find(w => varian.some(v => v.warna === w && v.stok > 0)) ?? (warna[0] ?? ''),
            ukuranDipilih: '',

            init() {
                const adaStok = this.ukuran.filter(u => this.stokUntuk(u) > 0);
                if (adaStok.length === 1) this.ukuranDipilih = adaStok[0];
                if (this.warnaDipilih) this.$dispatch('warna-dipilih', this.warnaDipilih);
            },

            pilihWarna(w) {
                this.warnaDipilih = w;
                if (this.stokUntuk(this.ukuranDipilih) < 1) this.ukuranDipilih = '';
                // Galeri gambar adalah komponen Alpine terpisah; event window
                // ini satu-satunya jalan memberitahunya warna baru dipilih.
                this.$dispatch('warna-dipilih', w);
            },

            cari(u) {
                return this.varian.find(v => v.ukuran === u
                    && (this.warna.length === 0 || v.warna === this.warnaDipilih));
            },

            stokUntuk(u) {
                return u ? (this.cari(u)?.stok ?? 0) : 0;
            },

            get varianId() {
                return this.ukuranDipilih ? (this.cari(this.ukuranDipilih)?.id ?? '') : '';
            },
        };
    }
</script>
@endpush
@endsection
