{{--
    Banner promo di puncak halaman depan (KEP-092), diatur di Panel > Banner beranda.

    Satu banner tampil diam. Dua atau lebih bergeser sendiri tiap 6 detik
    (KEP-166, permintaan klien; sebelumnya hanya manual) dan tetap bisa digeser:
    jari (scroll-snap bawaan peramban), panah di layar lebar, titik, atau tombol
    panah papan ketik. Pergeserannya berhenti selama kursor, jari, atau fokus
    papan ketik ada di banner, dan tombol jeda menghentikannya sama sekali
    (WCAG 2.2.2). Perangkat yang meminta gerakan dikurangi tetap berganti
    banner, tetapi langsung tanpa animasi geser.
    Hanya gambar pertama yang dimuat segera (gambar terbesar di layar pertama);
    sisanya menyusul saat mendekat.
--}}
@php
    $banyak = $banner->count() > 1;
    $selangMs = 6000;

    // Ukuran banner di HP (KEP-184). Kotak persegi setinggi 390px terlalu
    // besar, 8:3 seperti layar lebar terlalu kecil (KEP-183), jadi gambar HP
    // tampil 2:1 seperti banner HP toko daring pada umumnya: kira-kira 188px
    // di layar 375px. Gambar HP yang tulisannya tercetak tampil utuh tanpa
    // dipotong, dan sisi kosongnya diisi gambar yang sama yang diburamkan.
    // Deret yang memuat banner bertulisan HTML di atas gambar memakai 3:2,
    // karena judul dan tombolnya butuh ruang. Deret tanpa gambar HP tetap
    // 8:3, karena hanya punya gambar lebar. Satu bentuk untuk seluruh deret,
    // supaya slide yang berganti tidak mengubah tinggi banner.
    $bentukHp = match (true) {
        $banner->contains(fn ($b) => $b->teks_di_atas) => 'aspect-[3/2]',
        $banner->contains(fn ($b) => filled($b->gambar_hp_path)) => 'aspect-[2/1]',
        default => 'aspect-[8/3]',
    };
    $pakaiGambarHp = $bentukHp !== 'aspect-[8/3]';
@endphp

<div class="relative"
     @if ($banyak)
         x-data="carouselBanner({{ $banner->count() }}, {{ $selangMs }})"
         @keydown.left.prevent="ke(aktif - 1)" @keydown.right.prevent="ke(aktif + 1)"
         @pointerenter="$event.pointerType === 'mouse' && tahan()"
         @pointerleave="$event.pointerType === 'mouse' && lepas()"
         @touchstart.passive="tahan()" @touchend.passive="lepas()" @touchcancel.passive="lepas()"
         @focusin="$event.target.matches(':focus-visible') && tahan()"
         @focusout="$el.contains($event.relatedTarget) || lepas()"
         role="region" aria-roledescription="carousel" aria-label="Promo toko"
     @endif>

    <div class="banner-jalur" @if ($banyak) x-ref="jalur" @scroll.debounce.60ms="sinkron()" @endif>
        @foreach ($banner as $i => $b)
            @php $tautan = $b->tautan; @endphp
            @php
                $gambarHp = $pakaiGambarHp && $b->gambar_hp_path ? asset('storage/'.$b->gambar_hp_path) : null;
                $utuhDiHp = $pakaiGambarHp && ! $b->teks_di_atas;
            @endphp
            <div class="relative w-full shrink-0 snap-start overflow-hidden"
                 @if ($banyak)
                     role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} dari {{ $banner->count() }}"
                     :inert="aktif !== {{ $i }}"
                 @endif>
                @if ($utuhDiHp)
                    {{-- Latar buram di kiri-kanan gambar yang tampil utuh, hanya di HP.
                         Di banner pertama inilah elemen terbesar layar pertama (LCP),
                         jadi tidak boleh ditunda (KEP-185). --}}
                    <img src="{{ $gambarHp ?? asset('storage/'.$b->gambar_path) }}" alt="" aria-hidden="true"
                         @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif
                         class="absolute inset-0 size-full scale-110 object-cover blur-xl sm:hidden">
                @endif
                <picture>
                    @if ($gambarHp)
                        <source media="(max-width: 639px)" srcset="{{ $gambarHp }}">
                    @endif
                    <img src="{{ asset('storage/'.$b->gambar_path) }}"
                         alt="{{ $b->teks_di_atas || $tautan ? '' : $b->judul }}"
                         width="1920" height="720"
                         @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif
                         class="relative block w-full sm:aspect-[8/3] sm:object-cover {{ $bentukHp }} {{ $utuhDiHp ? 'object-contain' : 'object-cover' }}">
                </picture>

                @if ($b->teks_di_atas)
                    {{-- Bayangan dari bawah di HP, dari kiri di layar lebar: tulisan
                         putih tetap terbaca di atas foto seterang apa pun. --}}
                    <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-navy-900/90 via-navy-900/35 to-transparent sm:bg-gradient-to-r sm:from-navy-900/85 sm:via-navy-900/40"></div>
                    <div class="absolute inset-0 mx-auto flex max-w-6xl items-end px-5 pb-12 sm:items-center sm:pb-0">
                        <div class="max-w-xl">
                            <h2 class="text-2xl leading-tight font-extrabold text-balance sm:text-4xl lg:text-5xl">{{ $b->judul }}</h2>
                            @if ($b->subjudul)
                                <p class="mt-2 text-sm leading-relaxed text-white/80 sm:mt-4 sm:text-lg">{{ $b->subjudul }}</p>
                            @endif
                            @if ($tautan && $b->teks_tombol)
                                <a href="{{ $tautan }}" class="tombol tombol-utama mt-4 sm:mt-6">
                                    {{ $b->teks_tombol }}
                                    <x-ikon nama="lanjut" ukuran="size-4" />
                                </a>
                            @elseif ($tautan)
                                <a href="{{ $tautan }}" class="absolute inset-0"><span class="sr-only">{{ $b->judul }}</span></a>
                            @endif
                        </div>
                    </div>
                @elseif ($tautan)
                    {{-- Tulisannya sudah di gambar: seluruh banner menjadi tautan. --}}
                    <a href="{{ $tautan }}" class="absolute inset-0"><span class="sr-only">{{ $b->judul }}</span></a>
                @endif
            </div>
        @endforeach
    </div>

    @if ($banyak)
        <button type="button" @click="ke(aktif - 1)" aria-label="Banner sebelumnya"
                class="banner-panah left-4"><x-ikon nama="kembali" ukuran="size-5" /></button>
        <button type="button" @click="ke(aktif + 1)" aria-label="Banner berikutnya"
                class="banner-panah right-4"><x-ikon nama="lanjut" ukuran="size-5" /></button>

        {{-- Titiknya kecil, kotak ketuknya tidak (24px, WCAG 2.5.8). --}}
        <div class="absolute inset-x-0 bottom-2 flex justify-center gap-1">
            @foreach ($banner as $i => $b)
                <button type="button" @click="ke({{ $i }})" class="group p-2"
                        aria-label="Banner {{ $i + 1 }}: {{ $b->judul }}" :aria-current="aktif === {{ $i }}">
                    <span class="block size-2.5 rounded-full transition-colors"
                          :class="aktif === {{ $i }} ? 'bg-white' : 'bg-white/45 group-hover:bg-white/70'"></span>
                </button>
            @endforeach
        </div>

        {{-- Tombol jeda di pojok kanan bawah, sebaris dengan titik. --}}
        <button type="button" @click="alihJeda()" class="banner-jeda"
                :aria-pressed="jeda.toString()">
            <span x-show="! jeda" class="contents">
                <x-ikon nama="jeda" ukuran="size-4" />
                <span class="sr-only">Jeda pergeseran banner</span>
            </span>
            <span x-show="jeda" x-cloak class="contents">
                <x-ikon nama="putar" ukuran="size-4" />
                <span class="sr-only">Putar pergeseran banner</span>
            </span>
        </button>

        {{-- Diam selama bergeser sendiri, supaya pembaca layar tidak
             mengumumkan pergantian tiap enam detik. --}}
        <p class="sr-only" :aria-live="berputar ? 'off' : 'polite'" x-text="`Banner ${aktif + 1} dari {{ $banner->count() }}`"></p>
    @endif
</div>
