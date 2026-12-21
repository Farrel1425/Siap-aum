@extends('layouts.dashboard.dashboard-base')
@section('content')
<h3>Reklame Permanen &lt; 10 m²</h3>
@if (auth()->user()->is_admin)
    <a href="{{ route('reklame-lt10.config') }}" class="btn btn-outline-primary mb-3">Pengaturan Alur</a>
@elseif (auth()->user()->is_public)
    <a href="{{ route('public.permohonan.create') }}" class="btn btn-primary mb-3">Pengajuan Baru</a>
@endif
<div class="card card-body table-responsive">
<table class="table"><thead><tr><th>Registrasi</th><th>Pemohon</th><th>Tahap</th><th>Aksi</th></tr></thead><tbody>
@forelse ($workflows as $workflow)
    <tr><td>{{ $workflow->permohonan->nomor_registrasi }}</td><td>{{ $workflow->permohonan->nama }}</td><td>{{ $workflow->stage->label() }}</td>
    <td><a class="btn btn-outline-primary btn-sm" href="{{ route('reklame-lt10.show', $workflow) }}">{{ $workflow->activeSlots(auth()->user()) ? 'Proses' : 'Lihat' }}</a></td></tr>
@empty <tr><td colspan="4">Belum ada pengajuan untuk Anda.</td></tr> @endforelse
</tbody></table>{{ $workflows->links() }}
</div>
@endsection
