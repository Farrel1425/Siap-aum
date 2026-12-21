@extends('layouts.dashboard.dashboard-base')

@section('content')
    <div class="page-heading">
        <div class="page-title mb-4">
            <div class="row align-items-center g-2">
                <div class="col-12 col-lg-auto gap-0 order-md-1">
                    <h3 class="d-inline mb-0">
                        <a class="text-color-heading fs-4"
                           href="{{ route('dashboard') }}">
                            <i class="isax-bold isax-arrow-circle-left"></i>
                        </a> Pengajuan Ijin
                    </h3>
                </div>
            </div>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-body">
                    <div id="jenis-izin-filters" class="d-flex flex-nowrap justify-content-end align-items-center gap-2 mb-3">
                        <div class="d-flex align-items-center gap-2" style="min-width: 0;">
                            <label for="kategori-izin-filter" class="mb-0 text-nowrap">Kategori</label>
                            <select id="kategori-izin-filter" class="form-select" style="width: 200px; min-width: 0;">
                                <option value="">Semua kategori</option>
                                @foreach ($kategori_izins as $kategori)
                                    <option value="{{ $kategori->id }}">{{ $kategori->nama }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="d-flex align-items-center gap-2" style="min-width: 0;">
                            <label for="jenis-izin-search" class="mb-0 text-nowrap">Cari Izin</label>
                            <input type="search" id="jenis-izin-search" class="form-control" style="width: 180px; min-width: 0;" placeholder="Cari nama izin…" aria-controls="jenis-ijin-table">
                        </div>
                    </div>
                    {{-- table jenis Ijin --}}
                    <div class="table-responsive">
                        <table class="table table-sm"
                               id="jenis-ijin-table">
                            <thead>
                                <tr>
                                    <th class="d-none">No</th>
                                    <th class="d-none">Jenis Izin</th>
                                    <th class="d-none">Aksi</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('modals')
    <div class="modal fade" id="syarat-izin-modal" tabindex="-1" aria-labelledby="syarat-izin-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="syarat-izin-title"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body text-start" id="syarat-izin-body"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary w-100" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endpush

@push('scripts')
    <script>
        const jenisIzinTable = $('#jenis-ijin-table').DataTable({
            processing: true,
            serverSide: true,
            layout: {
                topEnd: function() {
                    return document.getElementById('jenis-izin-filters');
                },
            },
            searchDelay: 300,
            ajax: {
                url: '{{ route('public.permohonan.jenis-izin-table') }}',
                data: function(d) {
                    d.kategori_izin_id = $('#kategori-izin-filter').val();
                }
            },
            language: {
                emptyTable: 'Belum ada jenis izin tersedia.',
                zeroRecords: 'Tidak ada jenis izin yang sesuai dengan kategori atau pencarian.',
            },
            columns: [{
                    data: null,
                    name: 'index',
                    searchable: false,
                    orderable: false,
                    className: 'text-center',
                    render: function(data, type, row, meta) {
                        return meta.row + meta.settings._iDisplayStart + 1;
                    }
                },
                {
                    data: 'nama',
                    name: 'nama'
                },
                {
                    data: 'id',
                    name: 'id',
                    orderable: false,
                    searchable: false,
                    className: 'text-center',
                    render: function(data, type, row) {
                        const action = row.can_apply
                            ? `<a href="${row.apply_url}" class="btn btn-primary btn-sm"><i class="isax isax-element-plus"></i> Pengajuan Baru</a>`
                            : '<span class="badge bg-secondary">Belum dibuka</span>';
                        return `
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#syarat-izin-modal"><i class="isax isax-info-circle"></i> Syarat</button>
                            ${action}
                        `;
                    }
                }
            ]
        });

        $('#kategori-izin-filter').on('change', function() {
            jenisIzinTable.ajax.reload(null, true);
        });

        let jenisIzinSearchTimer;
        $('#jenis-izin-search').on('input', function() {
            const value = this.value;
            window.clearTimeout(jenisIzinSearchTimer);
            jenisIzinSearchTimer = window.setTimeout(function() {
                jenisIzinTable.search(value).draw();
            }, 300);
        });

        document.getElementById('syarat-izin-modal').addEventListener('show.bs.modal', function(event) {
            const row = event.relatedTarget?.closest('tr');
            const jenisIzin = row ? jenisIzinTable.row(row).data() : null;
            if (!jenisIzin) {
                event.preventDefault();
                return;
            }

            document.getElementById('syarat-izin-title').textContent = jenisIzin.nama;
            document.getElementById('syarat-izin-body').innerHTML = jenisIzin.deskripsi ?? '';
        });
    </script>
@endpush
