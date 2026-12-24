<{{ '?' }}xml version="1.0" encoding="UTF-8"{{ '?' }}>
<rss version="2.0"><channel><title>{{ $ws->name }}</title><link>{{ \App\Support\Site::url($ws, 'blog', true) }}</link><description>{{ $ws->setting('site.blog_title') ?: 'Blog' }} {{ $ws->name }}. Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id</description><language>id</language>
@foreach ($rows as $x)<item><title>{{ $x->title ?: $x->name }}</title><link>{{ $x->url() }}</link><guid>{{ $x->url() }}</guid><pubDate>{{ $x->published_at->toRssString() }}</pubDate><description>{{ $x->excerpt(300) }}</description></item>
@endforeach</channel></rss>
