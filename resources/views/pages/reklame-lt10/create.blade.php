@extends('layouts.dashboard.dashboard-base')
@section('content')
<div class="page-heading">
    <div class="page-title mb-4"><h3><a class="text-color-heading fs-4" href="{{ route('public.permohonan.create') }}"><i class="isax-bold isax-arrow-circle-left"></i></a> {{ $jenis->nama }}</h3></div>
    <p class="text-xsm">1. Data Pemohon dan Detail Permohonan → 2. Upload Berkas</p>
    @include('pages.reklame-lt10.messages')
    <section class="section">
        <form method="POST" action="{{ route('reklame-lt10.data.save', $jenis) }}">
            @csrf
            @if ($draft)<input type="hidden" name="draft" value="{{ $draft }}">@endif
            <h5>Data Diri Pemohon</h5>
            <x-dashboard.input-inline-select :options="['0' => 'Diri Sendiri', '1' => 'Mewakili Orang Lain']"
                class="bg-white p-2 mx-1 mb-3 text-xsm" class_input="text-xsm" label="Memohon Untuk" name="memohon_untuk"
                placeholder="Pilih memohon untuk" required :value="old('memohon_untuk', $data['memohon_untuk'] ?? '0')" />
            @foreach (['nama' => 'Nama', 'telepon' => 'Nomor Telepon', 'nik' => 'NIK / Nomor Identitas', 'npwp' => 'NPWP', 'tempat_lahir' => 'Tempat Lahir', 'alamat' => 'Alamat Pemohon'] as $key => $label)
                <x-dashboard.input-inline-text class="bg-white p-2 mx-1 mb-3 text-xsm" class_input="text-xsm"
                    :label="$label" :name="$key" :placeholder="'Masukkan '.strtolower($label)" required
                    :value="old($key, $data[$key] ?? data_get(auth()->user(), $key === 'nama' ? 'name' : $key, ''))" />
            @endforeach
            <h5 class="mt-4">Data Detail Permohonan</h5>
            <x-dashboard.input-inline-select :options="in_array($code, [\App\Services\ReklameLt10Definition::LT10, \App\Services\ReklameLt10Definition::GE10]) ? ['baru' => 'Baru', 'perpanjangan' => 'Perpanjangan'] : ['baru' => 'Baru']"
                class="bg-white p-2 mx-1 mb-3 text-xsm" class_input="text-xsm" label="Jenis Pengajuan" name="kind"
                required :value="old('kind', $data['kind'] ?? 'baru')" />
            @foreach (['lokasi' => 'Lokasi Reklame', 'materi' => 'Materi / Isi Reklame'] as $key => $label)
                <x-dashboard.input-inline-text class="bg-white p-2 mx-1 mb-3 text-xsm" class_input="text-xsm"
                    :label="$label" :name="$key" :placeholder="'Masukkan '.strtolower($label)" required :value="old($key, $data[$key] ?? '')" />
            @endforeach
            @if ($code === \App\Services\ReklameLt10Definition::MATERIAL)
                <x-dashboard.input-inline-text class="bg-white p-2 mx-1 mb-3 text-xsm" label="Nomor IPR Sebelumnya" name="nomor_ipr_sebelumnya" required :value="old('nomor_ipr_sebelumnya', $data['nomor_ipr_sebelumnya'] ?? '')" />
            @endif
            <div class="form-group row align-items-center bg-white p-2 mx-1 mb-3 text-xsm">
                <label for="luas" class="text-primary col-form-label fw-bold col-4 col-md-3 col-lg-2">Luas Reklame (m²)</label>
                <div class="col-8 col-md-9 col-lg-10">
                    <input id="luas" name="luas" type="number" step="any" min="{{ $code === \App\Services\ReklameLt10Definition::GE10 ? '10' : '0.000001' }}" @if ($code !== \App\Services\ReklameLt10Definition::GE10) max="9.999999" @endif class="form-control text-xsm" value="{{ old('luas', $data['luas'] ?? '') }}" required>
                    <small>Luas {{ \App\Services\ReklameLt10Definition::areaLabel($code) }}.</small>
                </div>
            </div>
            <div class="form-group row align-items-center bg-white p-2 mx-1 mb-3 text-xsm">
                <label for="sisi" class="text-primary col-form-label fw-bold col-4 col-md-3 col-lg-2">Jumlah Sisi</label>
                <div class="col-8 col-md-9 col-lg-10"><input id="sisi" name="sisi" type="number" min="1" max="100" class="form-control text-xsm" value="{{ old('sisi', $data['sisi'] ?? 1) }}" required></div>
            </div>
            <button type="submit" class="btn btn-primary bg-primary mb-5 mt-3 w-100 d-block">Simpan dan Lanjut Upload Berkas</button>
        </form>
    </section>
</div>
@endsection
