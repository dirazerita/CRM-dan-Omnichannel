<{{ '?' }}xml version="1.0" encoding="UTF-8"{{ '?' }}>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>{{ \App\Support\Site::url($ws, '', true) }}</loc></url>
@foreach ($rows as $x)<url><loc>{{ \App\Support\Site::url($ws, ($x->type === 'post' ? 'blog/' : '').$x->slug, true) }}</loc><lastmod>{{ $x->updated_at->toAtomString() }}</lastmod></url>
@endforeach</urlset>
