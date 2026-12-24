@php($c ??= null)
<div class="grid gap-4 sm:grid-cols-2">
    <x-input label="Nama" name="name" :value="$c?->name" required wrap="sm:col-span-2" />
    @if (! $c || izin('contacts.reveal'))<x-input label="Nomor HP" name="phone" :value="$c?->phone ? '+'.$c->phone : null" placeholder="0812..." /><x-input label="Email" name="email" type="email" :value="$c?->email" />@endif
    <x-input label="Perusahaan" name="company_name" :value="$c?->company?->name" list="perusahaan" /><x-input label="Jabatan" name="job_title" :value="$c?->job_title" />
    <x-input label="Kota" name="city" :value="$c?->city" /><x-input label="Provinsi" name="province" :value="$c?->province" />
    <x-textarea label="Alamat" name="address" :value="$c?->address" rows="2" wrap="sm:col-span-2" /><x-input label="Titik peta" name="map_point" :value="$c?->lat !== null ? (float) $c->lat.', '.(float) $c->lng : null" placeholder="-6.2088, 106.8456" hint="Untuk rute dan pemeriksaan lokasi kunjungan. Bisa juga menempel tautan Google Maps yang panjang." wrap="sm:col-span-2" />
    <x-input label="Kode pos" name="postal_code" :value="$c?->postal_code" /><x-input label="Tanggal lahir" name="birthday" type="date" :value="$c?->birthday?->format('Y-m-d')" />
    <x-input label="Sumber" name="source" :value="$c?->source" /><x-select label="Pemilik" name="owner_id" :value="$c?->owner_id" :options="$people" empty="Belum ada" />
    <x-select label="Tahap" name="lifecycle_stage_id" :value="$c?->lifecycle_stage_id" :options="$stages->pluck('name', 'id')" empty="Belum diatur" />
    <x-input label="Label" name="tags" :value="$c?->tags->pluck('name')->implode(', ')" hint="Pisahkan dengan koma." />
    @include('partials.custom', ['fields' => $fields, 'values' => $c?->custom ?? []])
</div>
@isset($companies)<datalist id="perusahaan">@foreach ($companies as $n)<option value="{{ $n }}"></option>@endforeach</datalist>@endisset
