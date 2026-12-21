@extends('layouts.dashboard.dashboard-base')
@section('content')
<div class="page-heading">
    <div class="page-title mb-4"><h3><a class="text-color-heading fs-4" href="{{ route('reklame-lt10.create', ['jenis' => $jenis, 'draft' => $draft]) }}"><i class="isax-bold isax-arrow-circle-left"></i></a> {{ $jenis->nama }}</h3></div>
    <p class="text-xsm">1. Data Pemohon dan Detail Permohonan → <strong>2. Upload Berkas</strong></p>
    @include('pages.reklame-lt10.messages')
    <section class="section">
        <h5>Data Diri Pemohon</h5>
        <div class="card card-body">
            <p>Memohon untuk: {{ $data['memohon_untuk'] == 1 ? 'Mewakili Orang Lain' : 'Diri Sendiri' }}</p>
            @foreach (['nama' => 'Nama', 'telepon' => 'Nomor Telepon', 'nik' => 'NIK / Nomor Identitas', 'npwp' => 'NPWP', 'tempat_lahir' => 'Tempat Lahir', 'alamat' => 'Alamat Pemohon'] as $key => $label)
                <x-dashboard.input-inline-text class="mb-3" :label="$label" :name="$key" :value="$data[$key]" :readonly="true" />
            @endforeach
        </div>
        <h5>Data Detail Permohonan</h5>
        <div class="card card-body">
            @foreach (['kind' => 'Jenis Pengajuan', 'lokasi' => 'Lokasi Reklame', 'materi' => 'Materi / Isi Reklame', 'luas' => 'Luas Reklame (m²)', 'sisi' => 'Jumlah Sisi'] as $key => $label)
                <x-dashboard.input-inline-text class="mb-3" :label="$label" :name="$key" :value="$data[$key]" :readonly="true" />
            @endforeach
            <a href="{{ route('reklame-lt10.create', ['jenis' => $jenis, 'draft' => $draft]) }}" class="btn btn-outline-primary align-self-start">Ubah Data Pemohon / Permohonan</a>
        </div>
        <form method="POST" enctype="multipart/form-data" action="{{ route('reklame-lt10.upload.submit', [$jenis, $draft]) }}">
            @csrf
            <h5 class="mt-4">Upload Berkas Permohonan</h5>
            <p class="text-xsm mb-2">Setiap berkas berupa PDF maksimal 5 MB. Gabungkan foto lokasi dari empat sisi dalam satu PDF.</p>
            @foreach ($labels as $key => $label)
                <x-dashboard.input-inline-file-upload :required="true"
                    class="bg-white p-2 mx-1 mb-3 text-xsm" class_input="text-xsm" accept="application/pdf"
                    :label="$label" :name="'berkas_'.$key"
                    :uploadUrl="route('reklame-lt10.upload.file', [$jenis, $draft])"
                    :downloadUrl="isset($files[$key]) ? route('reklame-lt10.upload.preview', [$jenis, $draft, $key]) : ''"
                    :fileName="$files[$key]['name'] ?? ''" />
            @endforeach
            <button type="submit" @disabled(count(array_intersect_key($files, $labels)) !== count($labels)) class="btn btn-primary bg-primary mt-3 w-100 d-block mb-5">Simpan dan Ajukan Permohonan</button>
        </form>
    </section>
</div>
@endsection
