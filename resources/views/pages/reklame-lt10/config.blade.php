@extends('layouts.dashboard.dashboard-base')
@section('content')
<a href="{{ route('admin.master-data.jenis-izin.index') }}" class="btn btn-outline-primary mb-3">Kembali ke Jenis Izin</a>
<h3>Alur Jenis Izin Reklame</h3>
<p>Pengaturan hanya berlaku untuk pengajuan baru. Jenis izin lain tetap menggunakan alur umum.</p>
@include('pages.reklame-lt10.messages')
<details class="card card-body mb-3"><summary>Buat Jenis Izin Khusus Baru</summary>
    <p class="mt-3">Gunakan ini agar jenis izin umum yang sudah ada tidak perlu diubah.</p>
    <form method="POST" action="{{ route('reklame-lt10.config.create-type') }}">
        @csrf
        <label for="new-type-code" class="form-label">Alur tetap</label>
        <select id="new-type-code" name="code" class="form-select mb-3" required>
            @foreach (\App\Services\ReklameLt10Definition::TYPES as $typeCode => $typeLabel)<option value="{{ $typeCode }}" @selected(old('code') === $typeCode)>{{ $typeLabel }}</option>@endforeach
        </select>
        <label for="new-type-name" class="form-label">Nama jenis izin</label>
        <input id="new-type-name" name="nama" class="form-control mb-3" required maxlength="255" value="{{ old('nama', 'Izin Reklame Permanen Ukuran < 10 m²') }}">
        <label for="new-type-sector" class="form-label">Kategori / sektor izin</label>
        <select id="new-type-sector" name="sektor_izin_id" class="form-select mb-3" required>
            <option value="">Pilih sektor</option>
            @foreach ($sectors as $sector)<option value="{{ $sector->id }}" @selected((int) old('sektor_izin_id') === $sector->id)>{{ $sector->kategoriIzin?->nama }} / {{ $sector->nama }}</option>@endforeach
        </select>
        <button class="btn btn-outline-primary">Buat Jenis Izin Nonaktif</button>
    </form>
</details>
@php
    $selectedId = old('jenis_izin_id', request('jenis', $configs->first()?->jenis_izin_id));
    $selected = $configs->firstWhere('jenis_izin_id', $selectedId);
@endphp
<form method="GET" class="card card-body">
    <label for="jenis-select" class="form-label">Pilih jenis izin yang akan dikonfigurasi</label>
    <div class="d-flex gap-2"><select id="jenis-select" name="jenis" class="form-select" required>
        <option value="">Pilih jenis izin</option>
        @foreach ($jenisIzins as $jenis)<option value="{{ $jenis->id }}" @selected((int) $selectedId === $jenis->id)>{{ $jenis->nama }}</option>@endforeach
    </select><button class="btn btn-outline-primary">Pilih</button></div>
</form>
@if ($selectedId)
<form method="POST" action="{{ route('reklame-lt10.config.save') }}" class="card card-body">
    @csrf <input type="hidden" name="jenis_izin_id" value="{{ $selectedId }}">
    <h5>{{ $jenisIzins->firstWhere('id', $selectedId)?->nama }}</h5>
    <label for="configured-sector" class="form-label">Kategori / sektor izin</label>
    <select id="configured-sector" name="sektor_izin_id" class="form-select mb-3" required>
        <option value="">Pilih sektor</option>
        @foreach ($sectors as $sector)<option value="{{ $sector->id }}" @selected((int) old('sektor_izin_id', $jenisIzins->firstWhere('id', $selectedId)?->sektor_izin_id) === $sector->id)>{{ $sector->kategoriIzin?->nama }} / {{ $sector->nama }}</option>@endforeach
    </select>
    @php $selectedCode = $selected?->code ?? \App\Services\ReklameLt10Definition::LT10; @endphp
    <p>Kode alur: {{ $selectedCode }} · Luas {{ \App\Services\ReklameLt10Definition::areaLabel($selectedCode) }}.</p>
    <div class="row">
        @foreach (\App\Services\ReklameLt10Definition::slots($selectedCode) as $slot => $label)
        <div class="col-md-6 mb-3"><label for="petugas-{{ $slot }}" class="form-label">{{ $label }}</label>
            <select id="petugas-{{ $slot }}" name="assignments[{{ $slot }}]" class="form-select" required>
                <option value="">Pilih petugas</option>
                @foreach ($users as $user)<option value="{{ $user->id }}" @selected((int) old('assignments.'.$slot, $selected?->assignments[$slot] ?? 0) === $user->id)>{{ $user->name }} — {{ $user->email }}</option>@endforeach
            </select></div>
        @endforeach
    </div>
    <p>Gunakan akun berbeda untuk JF dan penandatangan. Untuk alur dengan empat tim teknis, keempat petugasnya harus berbeda.</p>
    <label for="alur-active" class="form-label">Status alur</label>
    <select id="alur-active" name="active" class="form-select mb-3">
        <option value="0" @selected(!old('active', $selected?->active))>Nonaktif</option>
        <option value="1" @selected(old('active', $selected?->active))>Aktif</option>
    </select>
    <button class="btn btn-primary">Simpan Pengaturan</button>
</form>
@endif
<h5>Jenis izin yang sudah dikonfigurasi</h5>
@forelse ($configs as $config)
    <p><a href="{{ route('reklame-lt10.config', ['jenis' => $config->jenis_izin_id]) }}">{{ $config->jenisIzin->nama }}</a> — {{ $config->active ? 'Aktif' : 'Nonaktif' }}</p>
@empty <p>Belum ada konfigurasi.</p> @endforelse
@endsection
