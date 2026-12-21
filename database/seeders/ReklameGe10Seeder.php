<?php

namespace Database\Seeders;

use App\Models\JenisIzin;
use App\Models\ReklameLt10Config;
use App\Services\ReklameLt10Definition as Definition;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReklameGe10Seeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            if (ReklameLt10Config::where('code', Definition::GE10)->exists()) {
                return;
            }
            $first = ReklameLt10Config::where('code', Definition::LT10)->with('jenisIzin')->first();
            $jenis = JenisIzin::firstOrCreate(['nama' => 'Izin Reklame Permanen Ukuran ≥ 10 m²'], [
                'deskripsi' => 'Reklame permanen 10 m² atau lebih, dengan empat tim teknis, RPR, persetujuan lingkungan, PBG/SLF, dan IPR.',
            ]);
            if ($jenis->wasRecentlyCreated) {
                $jenis->forceFill(['sektor_izin_id' => $first?->jenisIzin?->sektor_izin_id,
                    'kategori_izin_id' => $first?->jenisIzin?->kategori_izin_id])->save();
            }
            ReklameLt10Config::firstOrCreate(['jenis_izin_id' => $jenis->id], [
                'code' => Definition::GE10, 'active' => false, 'assignments' => $first?->assignments ?? [],
            ]);
        });
    }
}
