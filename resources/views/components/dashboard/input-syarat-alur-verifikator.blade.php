@props([
    'jenisOptions' => ['0' => 'Verifikator FO', '1' => 'Verifikator OPD', '2' => 'Verifikator BO', '4' => 'Verifikator JF', '3' => 'Penandatangan'],
    'initialRows' => null,
    'allowSharedAccounts' => false,
])
@if ($initialRows !== null)<input type="hidden" name="alur_editor" value="1">@endif
<div class="form-group mt-4">
    <div class="row align-items-center">
        <div class="col-9">
            <select class="form-select d-block"
                    id="verifikator_data">
                <option></option>
            </select>
        </div>
        <div class="col-3">
            <button class="btn btn-primary"
                    onclick="add()"
                    type="button">+ Tambah Verifikator</button>
        </div>
    </div>
</div>
<table class="table rounded table-sm alur-verifikator"
       id="alur-verifikator-table">
    <thead>
        <tr class="d-none">
            <td></td>
            <td></td>
            <td></td>
            <td></td>
        </tr>
    </thead>
    <tbody>
    </tbody>
</table>

@push('styles')
    <style>
        .alur-verifikator .row>* {
            padding: 0 !important;
        }

        .alur-verifikator label {
            font-size: 0.775rem !important;
        }

        .alur-verifikator input,
        .alur-verifikator select {
            font-size: 0.775rem !important;
        }

        .delete-data {
            cursor: pointer;
        }
    </style>
@endpush

@push('scripts')
    <script>
        let alurVerifikatorCounter = 0;
        const alurJenisOptions = @json($jenisOptions);
        $(document).ready(function() {
            $('#alur-verifikator-table').DataTable({
                lengthChange: false,
                searching: false,
                paging: false,
                info: false,
                // row reorder
                rowReorder: {
                    enable: true,
                }
            });

            $('#alur-verifikator-table tbody').on('click', '.delete-data', function() {
                Swal.fire({
                    title: 'Apakah Anda yakin?',
                    text: "Data yang dihapus tidak dapat dikembalikan!",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'Ya, hapus!',
                    cancelButtonText: 'Batal'
                }).then((result) => {
                    if (result.isConfirmed) {
                        var table = $('#alur-verifikator-table').DataTable();
                        table.row($(this).parents('tr')).remove().draw();
                    }
                });
            });

            $('#verifikator_data').select2({
                placeholder: 'Pilih Verifikator',
                theme: 'bootstrap-5',
                allowClear: true,
                width: '100%',
                ajax: {
                    url: '{{ route('admin.master-data.jenis-izin.list-verifikator') }}',
                    dataType: 'json',
                    delay: 500,
                    data: function(params) {
                        return {
                            search: params.term,
                            page: params.page || 1,
                            except: @if ($allowSharedAccounts) [] @else $('#alur-verifikator-table tbody tr').find('input[name*="[id]"]')
                                .map(function() {
                                    return $(this).val();
                                }).get() @endif
                        }
                    }
                },
            });
        });

        @if ($initialRows !== null)
        $(document).ready(function() {
            const initialAlurRows = @json($initialRows);
            initialAlurRows.forEach(function(row) {
                tambahAlurVerifikator(row.nama, row.id, row.jenis_verifikator);
            });
        });
        @endif

        function tambahAlurVerifikator(nama_verifikator, id_verifikator, jenis_verifikator) {
            if (nama_verifikator == null || id_verifikator == null || nama_verifikator == '' || id_verifikator == '') {
                Swal.fire({
                    icon: 'error',
                    title: 'Oops...',
                    text: 'Pilih verifikator terlebih dahulu!',
                });
                return;
            } else {
                var newCounter = ++alurVerifikatorCounter;
                var table = $('#alur-verifikator-table').DataTable();
                var row = table.row.add([
                    '<p class="d-none counter">' + newCounter +
                    '</p><i class="isax isax-textalign-justifycenter fs-4"></i>',
                    '<div class="form-group mb-0 row align-items-center gap-2"><div class="col-auto"><label class="col-form-label fw-bold text-sm" for="nama_' +
                    newCounter +
                    '">Nama Verifikator</label></div><div class="col-8"><input class="form-control" id="nama_verifikator_' +
                    newCounter +
                    '" name="alur_verifikator[' + newCounter +
                    '][nama]" type="hidden"><input class="form-control" id="id_verifikator_' +
                    newCounter +
                    '" name="alur_verifikator[' + newCounter +
                    '][id]" type="hidden"><input class="form-control" id="nama_' +
                    newCounter +
                    '" readonly type="text"></div></div>',
                    '<div class="form-group mb-0 row align-items-center gap-2"><div class="col-auto"><label class="col-form-label fw-bold text-sm" for="jenis_verifikator_' +
                    newCounter +
                    '">Jenis Verifikator</label></div><div class="col-8"><select class="form-select" id="jenis_verifikator_' +
                    newCounter +
                    '" name="alur_verifikator[' + newCounter +
                    '][jenis_verifikator]" required><option></option></select></div></div>',
                    '<i class="isax isax-trash fs-4 delete-data"></i>'
                ]).draw(false).node();
                $(row).addClass('bg-white');
                $(row).find('td').eq(0).addClass('text-start').css('width', '5%');
                $(row).find('td').eq(1).addClass('text-start').css('width', '50%');
                $(row).find('td').eq(2).addClass('text-start').css('width', '40%');
                $(row).find('td').eq(3).css('width', '15%');

                // set value
                $('#nama_verifikator_' + newCounter).val(nama_verifikator);
                $('#nama_' + newCounter).val(nama_verifikator);
                // $('#nama_' + newCounter).text(nama_verifikator);
                $('#id_verifikator_' + newCounter).val(id_verifikator);
                Object.entries(alurJenisOptions).forEach(function([value, label]) {
                    $('#jenis_verifikator_' + newCounter).append(new Option(label, value));
                });
                $('#jenis_verifikator_' + newCounter).select2({
                    placeholder: 'Pilih Jenis Verifikator',
                    theme: 'bootstrap-5',
                    width: '100%'
                });
                $('#jenis_verifikator_' + newCounter).val(jenis_verifikator).trigger('change');

                // clear select2
                $('#verifikator_data').val(null).trigger('change');
            }
        }

        function add() {
            var nama_verifikator = $('#verifikator_data option:selected').text();
            var id_verifikator = $('#verifikator_data').val();
            var selectedUser = $('#verifikator_data').select2('data')[0];
            var jenis_verifikator = @if ($initialRows !== null) null @else selectedUser?.jenis_verifikator @endif;
            tambahAlurVerifikator(nama_verifikator, id_verifikator, jenis_verifikator);
        }
    </script>
@endpush
