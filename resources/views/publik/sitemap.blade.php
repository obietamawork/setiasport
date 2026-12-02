{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
@foreach ($alamat as $a)
    <url>
        <loc>{{ $a['loc'] }}</loc>
@if (! empty($a['lastmod']))
        <lastmod>{{ $a['lastmod']->toAtomString() }}</lastmod>
@endif
@foreach ($a['gambar'] ?? [] as $gambar)
        <image:image>
            <image:loc>{{ $gambar }}</image:loc>
        </image:image>
@endforeach
    </url>
@endforeach
</urlset>
