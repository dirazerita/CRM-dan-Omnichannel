@php($shop = \App\Support\Tenant::get())
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Label kirim</title>
<style>
    @page { size: 100mm 150mm; margin: 0 }
    * { box-sizing: border-box; margin: 0 }
    body { font: 10.5pt/1.35 Arial, sans-serif; color: #000; background: #eef0ee }
    .bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: center; padding: 14px; background: #fff; border-bottom: 1px solid #ccc; font-size: 14px }
    .bar button { font: inherit; font-weight: 700; padding: 9px 18px; border: 0; border-radius: 9px; background: #0b6b53; color: #fff; cursor: pointer }
    .label { width: 100mm; height: 150mm; margin: 14px auto; padding: 4mm; background: #fff; display: flex; flex-direction: column; gap: 2.5mm; overflow: hidden; page-break-after: always; break-after: page }
    .row { display: flex; justify-content: space-between; align-items: center; gap: 3mm }
    .kurir { font-size: 17pt; font-weight: 800; text-transform: uppercase }
    .kotak { border: .4mm solid #000; padding: 2mm 2.5mm }
    .kode svg { display: block; width: 100%; height: 17mm }
    .kode p { text-align: center; font-weight: 700; font-size: 12pt; letter-spacing: .5px }
    h2 { font-size: 8pt; text-transform: none; font-weight: 700; margin-bottom: .6mm }
    .nama { font-size: 12.5pt; font-weight: 800 }
    ul { list-style: none; padding: 0; font-size: 9pt }
    li { display: flex; gap: 2mm; border-bottom: .2mm dashed #888; padding: .7mm 0 }
    li b { min-width: 8mm }
    .isi { flex: 1; overflow: hidden }
    small { font-size: 7.5pt }
    @media print { body { background: #fff } .bar { display: none } .label { margin: 0 } }
</style></head><body>
<div class="bar"><button onclick="print()">Cetak {{ $orders->count() }} label</button><span>Ukuran kertas 100 x 150 mm. Di jendela cetak, pilih margin Tidak ada.</span><x-brand /></div>
@foreach ($orders as $o)<section class="label">
    <div class="row"><span class="kurir">{{ $o->courier ?: 'Kurir' }}</span><span style="text-align:right"><b>{{ $o->courier_service }}</b><br><small>{{ $o->channel?->name }}</small></span></div>
    <div class="kotak kode">{!! \App\Support\Barcode::svg($o->awb ?: $o->number) !!}<p>{{ $o->awb ? 'Resi '.$o->awb : $o->number }}</p></div>
    <div class="kotak"><h2>Penerima</h2><p class="nama">{{ $o->ship_name ?: $o->contact?->name }}</p><p>{{ $o->ship_phone }}</p><p>{{ $o->ship_address }}</p><p><b>{{ $o->ship_city }}</b></p></div>
    <div class="kotak"><h2>Pengirim</h2><p><b>{{ $shop->name }}</b> {{ $o->warehouse?->phone }}</p>@if ($o->warehouse)<p>{{ $o->warehouse->address }} {{ $o->warehouse->city }}</p>@endif</div>
    <div class="isi"><h2>Isi paket, {{ $o->number }}</h2><ul>@foreach ($o->items as $i)<li><b>{{ angka($i->qty, 2) }}x</b><span>{{ $i->name }}{{ ($s = $i->variant?->sku ?? $i->product?->sku) ? ' ('.$s.')' : '' }}</span></li>@endforeach</ul>@if ($o->note)<p style="margin-top:1mm"><small>Catatan: {{ \Illuminate\Support\Str::limit($o->note, 160) }}</small></p>@endif</div>
    <div class="row"><small>Berat {{ angka($o->items->sum(fn ($i) => $i->qty * ($i->variant?->weight ?? $i->product?->weight ?? 0)) / 1000, 2) }} kg</small><small>{{ $o->payment_status === 'paid' ? 'Sudah dibayar' : 'Belum dibayar '.rupiah($o->total) }}</small></div>
</section>@endforeach
</body></html>
