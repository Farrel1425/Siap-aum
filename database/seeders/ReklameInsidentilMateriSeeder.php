<?php

namespace Database\Seeders;

use App\Models\JenisIzin;
use App\Models\ReklameLt10Config;
use App\Services\ReklameLt10Definition as Definition;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReklameInsidentilMateriSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $first = ReklameLt10Config::where('code', Definition::LT10)->with('jenisIzin')->first();
            foreach ([Definition::INSIDENTIL => 'Izin Reklame Insidentil', Definition::MATERIAL => 'Persetujuan Perubahan dan Penggantian Materi Reklame'] as $code => $name) {
                if (ReklameLt10Config::where('code', $code)->exists()) {
                    continue;
                }
                $jenis = JenisIzin::firstOrCreate(['nama' => $name], ['deskripsi' => Definition::TYPES[$code]]);
                if ($jenis->wasRecentlyCreated) {
                    $jenis->forceFill(['sektor_izin_id' => $first?->jenisIzin?->sektor_izin_id,
                        'kategori_izin_id' => $first?->jenisIzin?->kategori_izin_id])->save();
                }
                ReklameLt10Config::firstOrCreate(['jenis_izin_id' => $jenis->id], [
                    'code' => $code, 'active' => false,
                    'assignments' => array_intersect_key($first?->assignments ?? [], Definition::slots($code)),
                ]);
            }
        });
    }
}
