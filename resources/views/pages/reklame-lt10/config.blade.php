@extends('layouts.dashboard.dashboard-base')
@section('content')
<div class="page-heading">
    <div class="page-title mb-4"><h3><a class="text-color-heading fs-4" href="{{ route('admin.master-data.jenis-izin.index') }}"><i class="isax-bold isax-arrow-circle-left"></i></a> Edit Jenis Ijin</h3></div>
    <a class="btn btn-outline-primary mb-3" href="{{ route('admin.master-data.jenis-izin.index') }}">Kembali ke Jenis Izin</a>
    @include('pages.reklame-lt10.messages')
    <div class="card card-body mb-3">
        <h5>Status Alur Reklame</h5>
        <p>Semua jenis izin dapat aktif bersamaan, termasuk izin biasa. Menyimpan satu izin tidak mengubah status izin lainnya.</p>
        <div class="table-responsive"><table class="table align-middle">
            <thead><tr><th>Jenis Izin</th><th>Status</th><th></th></tr></thead>
            <tbody>@foreach ($configs as $config)<tr>
                <td>{{ $config->jenisIzin->nama }}</td>
                <td><span class="badge {{ $config->active ? 'bg-success' : 'bg-secondary' }}">{{ $config->active ? 'Aktif' : 'Nonaktif' }}</span></td>
                <td><a class="btn btn-outline-primary btn-sm" href="{{ route('reklame-lt10.config', ['jenis' => $config->jenis_izin_id]) }}">Edit</a></td>
            </tr>@endforeach</tbody>
        </table></div>
    </div>
    @if ($selected)
    @php
        $jenis = $selected->jenisIzin;
        $selectedCode = $selected->code;
        $useOld = (int) old('jenis_izin_id', 0) === $jenis->id;
        $value = fn ($key, $default = null) => $useOld ? old($key, $default) : $default;
    @endphp
    <section class="section">
    <form method="POST" action="{{ route('reklame-lt10.config.save') }}">
        @csrf <input type="hidden" name="jenis_izin_id" value="{{ $jenis->id }}">
        <div class="card mb-3"><div class="card-body p-4">
            <x-dashboard.input-inline-text label="Nama" name="nama" required :value="$value('nama', $jenis->nama)" />
        </div></div>
        <div class="card mb-3"><div class="card-body p-4">
            <x-dashboard.input-inline-select-group label="Kategori" name="sektor_izin_id" required placeholder="Pilih sektor ijin"
                :value="$value('sektor_izin_id', $jenis->sektor_izin_id)"
                :options="$sectors->groupBy('kategori_izin_id')->map(fn ($group) => ['key' => $group->first()->kategoriIzin?->nama ?? 'Kategori', 'value' => $group->pluck('nama', 'id')])" />
        </div></div>
        <div class="card mb-3"><div class="card-body p-4">
            <div class="form-group row align-items-center">
                <label for="deskripsi" class="text-primary col-form-label fw-bold col-4 col-md-3 col-lg-2">Deskripsi Syarat Ijin</label>
                <div class="col-8 col-md-9 col-lg-10"><textarea id="deskripsi" name="deskripsi" class="form-control" rows="5" required maxlength="20000">{{ $value('deskripsi', $jenis->deskripsi) }}</textarea></div>
            </div>
        </div></div>
        <h5 class="mt-4">Syarat Form Detail Pemohon</h5>
        <div class="card card-body"><p>Isian mengikuti ketentuan jenis izin ini.</p>
            @foreach (['Memohon Untuk', 'Nama', 'Nomor Telepon', 'NIK / Nomor Identitas', 'NPWP', 'Tempat Lahir', 'Alamat Pemohon', 'Jenis Pengajuan', 'Lokasi Reklame', 'Materi / Isi Reklame', 'Luas Reklame (m²)', 'Jumlah Sisi'] as $field)<div class="border-bottom py-2">{{ $field }}</div>@endforeach
            @if ($selectedCode === \App\Services\ReklameLt10Definition::MATERIAL)<div class="border-bottom py-2">Nomor IPR Sebelumnya</div>@endif
        </div>
        <h5 class="mt-4">Syarat Upload Berkas Pemohon</h5>
        <div class="card card-body">
            @foreach (\App\Services\ReklameLt10Definition::initialFiles('baru', $selectedCode) as $label)<div class="d-flex justify-content-between border-bottom py-2"><span>{{ $label }}</span><span class="badge bg-primary">Required</span></div>@endforeach
            <p class="mt-3 mb-0">Surat kuasa wajib jika mewakili orang lain.</p>
            @if (in_array($selectedCode, [\App\Services\ReklameLt10Definition::LT10, \App\Services\ReklameLt10Definition::GE10]))
                <h6 class="mt-3">Tambahan Perpanjangan</h6>
                @foreach (\App\Services\ReklameLt10Definition::renewalFiles($selectedCode) as $label)<div class="border-bottom py-2">{{ $label }}</div>@endforeach
            @endif
        </div>
        <h5 class="mt-4">Alur Verifikator</h5>
        <div class="card card-body">
            <p>Alur tetap: {{ \App\Services\ReklameLt10Definition::TYPES[$selectedCode] }}. Pilih akun untuk setiap tugas berikut.</p>
            @foreach (\App\Services\ReklameLt10Definition::slots($selectedCode) as $slot => $label)
                <div class="form-group row align-items-center mb-3">
                    <label for="petugas-{{ $slot }}" class="text-primary col-form-label fw-bold col-4 col-md-3 col-lg-2">{{ $label }}</label>
                    <div class="col-8 col-md-9 col-lg-10"><select id="petugas-{{ $slot }}" name="assignments[{{ $slot }}]" class="form-select" required>
                        <option value="">Pilih petugas</option>
                        @foreach ($users as $user)<option value="{{ $user->id }}" @selected((int) $value('assignments.'.$slot, $selected->assignments[$slot] ?? 0) === $user->id)>{{ $user->name }} — {{ $user->email }}</option>@endforeach
                    </select></div>
                </div>
            @endforeach
            <p>Gunakan akun berbeda untuk JF dan penandatangan. Untuk alur dengan empat tim teknis, keempat petugasnya harus berbeda.</p>
        </div>
        <div class="card card-body">
            <x-dashboard.input-inline-select label="Status Alur Izin Ini" name="active" :options="['0' => 'Nonaktif', '1' => 'Aktif']" :value="(string) (int) $value('active', $selected->active)" required />
        </div>
        <button class="btn btn-primary w-100 d-block mb-5" type="submit">Simpan Jenis Ijin</button>
    </form>
    </section>
    @else <div class="alert alert-info">Belum ada jenis izin reklame yang dikonfigurasi.</div> @endif
    <details class="card card-body mb-5"><summary>Buat Jenis Izin Khusus Baru</summary>
        <form method="POST" action="{{ route('reklame-lt10.config.create-type') }}" class="mt-3">
            @csrf
            <label class="form-label" for="new-type-code">Alur tetap</label><select id="new-type-code" name="code" class="form-select mb-3" required>
                @foreach (\App\Services\ReklameLt10Definition::TYPES as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach
            </select>
            <label class="form-label" for="new-type-name">Nama jenis izin</label><input id="new-type-name" name="nama" class="form-control mb-3" maxlength="255" required>
            <label class="form-label" for="new-type-sector">Kategori / sektor izin</label><select id="new-type-sector" name="sektor_izin_id" class="form-select mb-3" required>
                <option value="">Pilih sektor</option>@foreach ($sectors as $sector)<option value="{{ $sector->id }}">{{ $sector->kategoriIzin?->nama }} / {{ $sector->nama }}</option>@endforeach
            </select>
            <button class="btn btn-outline-primary">Buat Jenis Izin Nonaktif</button>
        </form>
    </details>
</div>
@endsection
