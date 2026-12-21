@extends('layouts.dashboard.dashboard-base')
@section('content')
@php
    $stage = $workflow->stage;
    $isPublic = auth()->user()->is_public;
    $owner = $isPublic && $workflow->permohonan->user_id === auth()->id();
    $ownerTurn = $owner && in_array($stage->value, ['payment', 'revision_initial', 'revision_payment']);
    $initialLabels = \App\Services\ReklameLt10Definition::initialFiles($workflow->applicant_data['kind'], $workflow->code, $workflow->applicant_data['memohon_untuk'] ?? 0);
    $paymentLabels = \App\Services\ReklameLt10Definition::paymentFiles($workflow->code);
@endphp
<a href="{{ route('reklame-lt10.index') }}" class="btn btn-outline-primary mb-3">Kembali ke Daftar</a>
<h3>{{ $workflow->permohonan->nama_jenis_izin }}</h3>
<p>{{ $workflow->permohonan->nomor_registrasi }} · {{ $workflow->stage->label() }}</p>
@include('pages.reklame-lt10.messages')
@if ($workflow->revision_note)<div class="alert alert-warning">Perbaikan yang diperlukan: {{ $workflow->revision_note }}</div>@endif
<div class="card card-body">
    <h5>Data Pengajuan</h5>
    <p>Memohon untuk: {{ ($workflow->applicant_data['memohon_untuk'] ?? 0) == 1 ? 'Mewakili Orang Lain' : 'Diri Sendiri' }}</p>
    <dl class="row mb-0">
    @foreach (['kind' => 'Jenis pengajuan', 'nama' => 'Nama', 'nik' => 'Identitas', 'npwp' => 'NPWP', 'tempat_lahir' => 'Tempat Lahir', 'telepon' => 'Telepon', 'alamat' => 'Alamat', 'lokasi' => 'Lokasi reklame', 'materi' => 'Materi reklame', 'luas' => 'Luas (m²)', 'sisi' => 'Jumlah sisi', 'payment_note' => 'Data / keterangan lanjutan'] as $key => $label)
        @if (isset($workflow->applicant_data[$key]))<dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8 text-break">{{ $workflow->applicant_data[$key] }}</dd>@endif
    @endforeach
    </dl>
</div>
<div class="card card-body">
    <h5>Berkas Pemohon</h5>
    @foreach ($initialLabels + $paymentLabels as $key => $label)
        @if (isset($workflow->files[$key]))<p class="mb-2">{{ $label }}:
        <a href="{{ route('reklame-lt10.file', [$workflow, $key]) }}">{{ $workflow->files[$key]['name'] }}</a></p>@endif
    @endforeach
</div>
@if ($workflow->visit_at || !empty($workflow->technical) || in_array($stage->value, ['technical', 'technical_review', 'opd_technical', 'schedule_visit']))
<div class="card card-body"><h5>Verifikasi Tim Teknis</h5>
    @if ($workflow->visit_at)<p>Jadwal: {{ $workflow->visit_at->timezone('Asia/Makassar')->format('d-m-Y H:i') }} WITA<br>Lokasi: {{ $workflow->visit_location }}</p>@endif
    <p>Pemohon dapat melihat hasil yang telah dikirim tim teknis. Tidak diperlukan konfirmasi pemohon.</p>
    @foreach (\App\Services\ReklameLt10Definition::technicalSlots($workflow->code) as $technicalSlot)
        @php $assessment = $workflow->technical[$technicalSlot] ?? []; @endphp
        <div class="border rounded p-3 mb-3">
            <h6>{{ $slots[$technicalSlot] }} — {{ $actors[$workflow->assignments[$technicalSlot]] ?? 'Petugas' }}</h6>
            @if ($assessment['review']['submitted'] ?? false)
                <p>Kajian dokumen: {{ $assessment['review']['decision'] === 'approved' ? 'Disetujui' : 'Ditolak' }} · {{ $assessment['review']['requires_visit'] ? 'Perlu verifikasi lapangan' : 'Tidak perlu verifikasi lapangan' }}</p>
                <p>Catatan kajian dokumen: {{ $assessment['review']['note'] }}</p>
                @if (!empty($assessment['review']['evidence']))<a href="{{ route('reklame-lt10.file', [$workflow, $technicalSlot.'_review_evidence']) }}">Lampiran kajian dokumen</a>@endif
            @endif
            @if ($assessment['submitted'] ?? false)
                <p class="fw-bold {{ $assessment['decision'] === 'approved' ? 'text-success' : 'text-danger' }}">{{ $assessment['decision'] === 'approved' ? 'Disetujui' : 'Ditolak' }}</p>
                @foreach ($assessment['assessment'] as $key => $value)<p class="mb-1">{{ \App\Services\ReklameLt10Definition::TECH_FIELDS[$technicalSlot][$key] }}: {{ $value }}</p>@endforeach
                <p>Catatan / alasan: {{ $assessment['note'] }}</p>
                @if (!empty($assessment['evidence']))<a href="{{ route('reklame-lt10.file', [$workflow, $technicalSlot.'_evidence']) }}">Lampiran hasil kajian</a>@endif
            @else <p>Menunggu keputusan final petugas.</p> @endif
        </div>
    @endforeach
</div>
@endif
<div class="card card-body"><h5>{{ $workflow->code === \App\Services\ReklameLt10Definition::MATERIAL ? 'Dokumen Persetujuan / Penolakan Materi' : 'Dokumen RPR dan IPR' }}</h5>
    @if (!empty($workflow->applicant_data['nomor_ipr_sebelumnya']))<p>Nomor IPR sebelumnya: {{ $workflow->applicant_data['nomor_ipr_sebelumnya'] }}</p>@endif
    @if ($workflow->rpr_decision)<p>Hasil gabungan tim teknis: <strong>{{ $workflow->rpr_decision === 'approved' ? 'Disetujui' : 'Ditolak' }}</strong>.</p>@endif
    @forelse ($workflow->documents ?? [] as $kind => $document)
        <div class="mb-3"><strong>{{ $kind === 'approval' ? 'Perubahan dan Penggantian Materi Reklame' : strtoupper($kind) }} {{ $document['decision'] === 'rejected' ? '(Surat Penolakan)' : '' }}</strong>
        @if (!$isPublic || isset($document['signed']))<p>Nomor: {{ $document['number'] }}</p>@endif
        @if (!$isPublic)<a class="btn btn-outline-secondary btn-sm" href="{{ route('reklame-lt10.file', [$workflow, $kind.'_draft']) }}">Lihat Draft PDF</a>@endif
        @if (isset($document['signed']))<a class="btn btn-outline-primary btn-sm" href="{{ route('reklame-lt10.file', [$workflow, $kind.'_signed']) }}">Unduh {{ $kind === 'approval' ? 'Surat Materi Reklame' : strtoupper($kind) }} Bertanda Tangan</a>
        @else <span>Menunggu tanda tangan.</span> @endif</div>
    @empty <p>Belum ada dokumen yang diterbitkan.</p> @endforelse
</div>
@if ($ownerTurn)
<form method="POST" enctype="multipart/form-data" action="{{ route('reklame-lt10.act', $workflow) }}" class="card card-body">
    @csrf <input type="hidden" name="revision" value="{{ $workflow->revision }}">
    <input type="hidden" name="action" value="submit">
    <h5>{{ $stage->value === 'revision_initial' ? 'Perbaiki Berkas Awal' : 'Lengkapi Dokumen Lanjutan' }}</h5>
    <p>PDF maksimal 5 MB per file. File yang tidak diganti tetap menggunakan unggahan sebelumnya.</p>
    @foreach ($stage->value === 'revision_initial' ? $initialLabels : $paymentLabels as $key => $label)
        <div class="mb-3"><label for="replace-{{ $key }}" class="form-label">{{ $label }}</label>
        <input id="replace-{{ $key }}" type="file" class="form-control" accept="application/pdf" name="files[{{ $key }}]" @required(!isset($workflow->files[$key]))></div>
    @endforeach
    @if ($stage->value !== 'revision_initial')<label for="payment-note" class="form-label">Data / keterangan lanjutan pembayaran</label><textarea id="payment-note" name="payment_note" class="form-control mb-3" required maxlength="4000">{{ old('payment_note', $workflow->applicant_data['payment_note'] ?? '') }}</textarea>@endif
    <button class="btn btn-primary">Kirim Kelengkapan</button>
</form>
@endif
@foreach ($activeSlots as $slot)
<form method="POST" enctype="multipart/form-data" action="{{ route('reklame-lt10.act', $workflow) }}" class="card card-body">
    @csrf <input type="hidden" name="revision" value="{{ $workflow->revision }}"><input type="hidden" name="slot" value="{{ $slot }}">
    <h5>Tugas Anda: {{ $slots[$slot] }}</h5>
    @if (in_array($stage->value, ['fo','bo','schedule_visit']))
        <p>Periksa seluruh data dan berkas awal. Jika belum sesuai, kembalikan untuk revisi.</p>
        @if ($stage->value === 'schedule_visit' || ($slot === 'bo' && in_array($workflow->code, [\App\Services\ReklameLt10Definition::LT10, \App\Services\ReklameLt10Definition::GE10])))
            <label for="visit-at" class="form-label">Jadwal verifikasi lapangan (WITA)</label><input id="visit-at" type="datetime-local" name="visit_at" class="form-control mb-3" value="{{ old('visit_at') }}" required>
            <label for="visit-location" class="form-label">Lokasi pertemuan lapangan</label><input id="visit-location" name="visit_location" class="form-control mb-3" value="{{ old('visit_location') }}" required>
        @endif
        <label for="review-note" class="form-label">Catatan (wajib jika meminta revisi)</label><textarea id="review-note" name="note" class="form-control mb-3" maxlength="4000">{{ old('note') }}</textarea>
        <div class="d-flex gap-2"><button name="action" value="approve" class="btn btn-primary">{{ $slot === 'bo' ? ($workflow->code === \App\Services\ReklameLt10Definition::MATERIAL ? 'Teruskan ke Bakesbangpol' : 'Teruskan ke Empat Tim Teknis') : 'Teruskan ke Back Office' }}</button>@if ($stage->value !== 'schedule_visit')<button name="action" value="revise" class="btn btn-outline-danger" formnovalidate>Minta Revisi</button>@endif</div>
    @elseif (in_array($stage->value, ['technical','technical_review','opd_technical']))
        @php $draft = $stage->value === 'technical_review' ? ($workflow->technical[$slot]['review'] ?? []) : ($workflow->technical[$slot] ?? []); @endphp
        @if ($stage->value === 'technical_review')
            <label class="form-label" for="requires-visit">Perlu verifikasi lapangan?</label>
            <select name="requires_visit" id="requires-visit" class="form-select mb-3" required><option value="">Pilih</option><option value="1" @selected((string) old('requires_visit', isset($draft['requires_visit']) ? (int) $draft['requires_visit'] : '') === '1')>Perlu</option><option value="0" @selected((string) old('requires_visit', isset($draft['requires_visit']) ? (int) $draft['requires_visit'] : '') === '0')>Tidak perlu</option></select>
        @endif
        @foreach (\App\Services\ReklameLt10Definition::TECH_FIELDS[$slot] as $key => $label)
            <label for="assessment-{{ $slot }}-{{ $key }}" class="form-label">{{ $label }}</label>
            @if (in_array($key, ['kelas_jalan','jenis_reklame']))
                <select id="assessment-{{ $slot }}-{{ $key }}" name="assessment[{{ $key }}]" class="form-select mb-3" required><option value="">Pilih</option>
                    @foreach ($key === 'kelas_jalan' ? ['Strategis','Non Strategis'] : \App\Services\ReklameLt10Definition::AD_TYPES as $option)<option @selected(old('assessment.'.$key, $draft['assessment'][$key] ?? '') === $option)>{{ $option }}</option>@endforeach
                </select>
            @else <input id="assessment-{{ $slot }}-{{ $key }}" name="assessment[{{ $key }}]" class="form-control mb-3" value="{{ old('assessment.'.$key, $draft['assessment'][$key] ?? '') }}" required maxlength="4000"> @endif
        @endforeach
        <label for="decision-{{ $slot }}" class="form-label">Keputusan</label><select id="decision-{{ $slot }}" name="decision" class="form-select mb-3" required>
            <option value="">Pilih keputusan</option><option value="approved" @selected(old('decision', $draft['decision'] ?? '') === 'approved')>Disetujui</option><option value="rejected" @selected(old('decision', $draft['decision'] ?? '') === 'rejected')>Ditolak</option>
        </select>
        <label for="tech-note-{{ $slot }}" class="form-label">Catatan / alasan keputusan</label><textarea id="tech-note-{{ $slot }}" name="note" class="form-control mb-3" required maxlength="4000">{{ old('note', $draft['note'] ?? '') }}</textarea>
        <label for="evidence-{{ $slot }}" class="form-label">Lampiran kajian (PDF, opsional, maksimal 5 MB)</label><input id="evidence-{{ $slot }}" type="file" name="evidence" class="form-control mb-3" accept="application/pdf">
        <p>Keputusan tahap ini terkunci setelah dikirim. {{ $workflow->code === \App\Services\ReklameLt10Definition::MATERIAL ? 'Proses dilanjutkan ke JF.' : 'Proses menunggu keempat keputusan lengkap.' }}</p>
        <div class="d-flex gap-2"><button name="action" value="draft" class="btn btn-outline-primary">Simpan Draft</button><button name="action" value="decide" class="btn btn-primary">Kirim Keputusan Final</button></div>
    @elseif (in_array($stage->value, ['jf_rpr','jf_ipr','jf_approval']))
        @if ($stage->value === 'jf_approval')
            <label for="jf-decision" class="form-label">Konfirmasi keputusan JF</label><select id="jf-decision" name="decision" class="form-select mb-3" required><option value="">Pilih</option>@if ($workflow->rpr_decision === 'approved')<option value="approved">Disetujui</option>@endif<option value="rejected">Ditolak</option></select>
            <label for="jf-note" class="form-label">Catatan / alasan (wajib jika menolak)</label><textarea id="jf-note" name="note" class="form-control mb-3" maxlength="4000">{{ old('note') }}</textarea>
        @endif
        <p>{{ $slot === 'jf_rpr' && $workflow->rpr_decision === 'rejected' ? 'Siapkan surat penolakan RPR sesuai keputusan tim teknis.' : 'Siapkan draft surat sesuai data dan hasil verifikasi.' }} Nomor surat diisi manual sebelum penandatanganan.</p>
        <label for="letter-number" class="form-label">Nomor Surat</label><input id="letter-number" name="number" class="form-control mb-3" value="{{ old('number') }}" required maxlength="255">
        <label for="letter-draft" class="form-label">Draft PDF resmi (maksimal 5 MB)</label><input id="letter-draft" type="file" name="document" class="form-control mb-3" accept="application/pdf" required>
        @if ($slot === 'jf_ipr')<label for="payment-revision" class="form-label">Catatan revisi kelengkapan lanjutan</label><textarea id="payment-revision" name="note" class="form-control mb-3" maxlength="4000">{{ old('note') }}</textarea>@endif
        <div class="d-flex gap-2"><button name="action" value="prepare" class="btn btn-primary">Kirim ke Penandatangan</button>
        @if ($slot === 'jf_ipr')<button name="action" value="revise" class="btn btn-outline-danger" formnovalidate>Minta Revisi Kelengkapan</button>@endif</div>
    @elseif (in_array($stage->value, ['sign_rpr','sign_ipr','sign_approval']))
        <p>Periksa nomor dan draft pada bagian Dokumen sebelum menandatangani.</p>
        <label for="passphrase" class="form-label">Passphrase TTE</label><input id="passphrase" type="password" name="passphrase" class="form-control mb-3" autocomplete="off" required>
        <button name="action" value="sign" class="btn btn-primary">Tandatangani melalui TTE</button>
    @endif
</form>
@endforeach
<details class="card card-body"><summary>Penugasan dan Riwayat</summary>
    @foreach ($workflow->assignments as $slot => $id)<p class="mb-1">{{ $slots[$slot] }}: {{ $actors[$id] ?? 'Petugas tidak tersedia' }}</p>@endforeach
    <hr>
    @foreach ($workflow->history as $event)
        @if (!$isPublic || $event['action'] !== 'draft')<p class="mb-2">{{ $event['at'] }} · {{ $slots[$event['slot']] ?? 'Pemohon' }} · {{ ['approve' => 'Diteruskan', 'revise' => 'Diminta revisi', 'draft' => 'Draft disimpan', 'decide' => 'Keputusan dikirim', 'prepare' => 'Draft surat disiapkan', 'sign' => 'Dokumen ditandatangani', 'submit' => 'Kelengkapan dikirim'][$event['action']] ?? $event['action'] }} @if (!empty($event['note'])) — {{ $event['note'] }} @endif</p>@endif
    @endforeach
</details>
@endsection
