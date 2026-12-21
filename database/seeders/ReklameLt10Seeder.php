<?php

namespace Database\Seeders;

use App\Models\JenisIzin;
use App\Models\ReklameLt10Config;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReklameLt10Seeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            if (ReklameLt10Config::exists()) return;

            $jenis = JenisIzin::firstOrCreate(
                ['nama' => 'Izin Reklame Permanen Ukuran < 10 m²'],
                ['deskripsi' => 'Pengajuan reklame permanen dengan luas kurang dari 10 m², melalui verifikasi FO, BO, empat tim teknis, RPR, dan IPR.'],
            );
            ReklameLt10Config::firstOrCreate(['jenis_izin_id' => $jenis->id], [
                'assignments' => [], 'active' => false,
            ]);
        });
    }
}
