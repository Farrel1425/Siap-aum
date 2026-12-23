@php $definition = \App\Services\ReklameLt10Definition::class; @endphp
@if ($section === 'form')
    @php $fields = ['lokasi' => 'Lokasi Reklame', 'materi' => 'Materi / Isi Reklame', 'luas' => 'Luas Reklame (m²)', 'sisi' => 'Jumlah Sisi'];
        if ($reklameConfig->code === $definition::MATERIAL) $fields['nomor_ipr_sebelumnya'] = 'Nomor IPR Sebelumnya';
    @endphp
    <div class="table-responsive"><table class="table bg-white align-middle"><tbody>
        @foreach ($fields as $key => $label)<tr>
            <td class="text-xsm fw-bold">Nama Form</td><td><input class="form-control text-xsm" value="{{ $label }}" readonly></td>
            <td class="text-xsm fw-bold">Kode Isian</td><td><input class="form-control text-xsm" value="{{ $key }}" readonly></td>
            <td class="text-xsm fw-bold">Tipe Form</td><td><input class="form-control text-xsm" value="{{ in_array($key, ['luas','sisi']) ? 'Number' : 'Text' }}" readonly></td>
        </tr>@endforeach
    </tbody></table></div>
@elseif ($section === 'files')
    <div class="table-responsive"><table class="table bg-white align-middle"><tbody>
        @foreach ($definition::initialFiles('baru', $reklameConfig->code) as $label)<tr>
            <td class="text-xsm fw-bold">Nama Berkas</td><td><input class="form-control text-xsm" value="{{ $label }}" readonly></td><td><span class="badge bg-primary">Required</span></td>
        </tr>@endforeach
        <tr><td class="text-xsm fw-bold">Nama Berkas</td><td>Surat Kuasa</td><td>Jika mewakili orang lain</td></tr>
        @if (in_array($reklameConfig->code, [$definition::LT10, $definition::GE10]))
            @foreach ($definition::renewalFiles($reklameConfig->code) as $label)<tr><td class="text-xsm fw-bold">Nama Berkas</td><td>{{ $label }}</td><td>Wajib untuk perpanjangan</td></tr>@endforeach
        @endif
    </tbody></table></div>
@elseif ($section === 'officers')
    <div class="table-responsive"><table class="table bg-white align-middle"><tbody>
        @foreach ($definition::slots($reklameConfig->code) as $slot => $label)<tr>
            <td class="text-xsm fw-bold"><label for="petugas-{{ $slot }}">{{ $label }}</label></td>
            <td><select id="petugas-{{ $slot }}" name="assignments[{{ $slot }}]" class="form-select text-xsm" required><option value="">Pilih Verifikator</option>
                @foreach ($reklameUsers as $user)<option value="{{ $user->id }}" @selected((int) old('assignments.'.$slot, $reklameConfig->assignments[$slot] ?? 0) === $user->id)>{{ $user->name }} — {{ $user->email }}</option>@endforeach
            </select></td>
            <td class="text-xsm">{{ in_array($slot, ['pupr','bakeuda','bakesbangpol','dishub']) && $reklameConfig->code !== $definition::MATERIAL ? 'Tim Teknis · Bersamaan' : 'Sesuai Tahap' }}</td>
        </tr>@endforeach
    </tbody></table></div>
    <p class="text-xsm">JF dan penandatangan memakai akun berbeda. Empat tim teknis dapat memeriksa bersamaan sesuai tahapnya.</p>
@elseif ($section === 'documents')
    <div class="table-responsive"><table class="table bg-white align-middle"><tbody>
        @forelse ($definition::paymentFiles($reklameConfig->code) as $label)<tr><td class="text-xsm fw-bold">Kelengkapan</td><td>{{ $label }}</td><td>Setelah RPR disetujui</td></tr>
        @empty <tr><td>Persetujuan / penolakan perubahan dan penggantian materi reklame</td></tr>@endforelse
    </tbody></table></div>
@endif
