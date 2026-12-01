<?php

namespace Tests\Feature;

use App\Http\Controllers\UserPermohonanController;
use App\Models\JenisIzin;
use App\Models\Permohonan;
use Illuminate\Http\Request;
use Tests\TestCase;

class PemilihanJenisIzinTest extends TestCase
{
    public function test_psikolog_klinis_dengan_id_sembilan_membuka_form_izin(): void
    {
        $jenisIzin = new JenisIzin(['nama' => 'SURAT IZIN PRAKTIK PSIKOLOG KLINIS']);
        $jenisIzin->id = 9;

        $response = app(UserPermohonanController::class)->createPermohonan(new Request(), $jenisIzin);

        $this->assertSame('pages.public.permohonan.submit-form', $response->name());
        $this->assertSame($jenisIzin, $response->getData()['jenis_izin']);

        $permohonan = new Permohonan([
            'jenis_izin_id' => 9,
            'nama_jenis_izin' => $jenisIzin->nama,
        ]);
        $permohonan->setRelation('reklame', null);
        $this->assertFalse($permohonan->isReklame());
    }

    public function test_izin_reklame_dengan_id_lain_tetap_membuka_halaman_reklame(): void
    {
        $jenisIzin = new JenisIzin(['nama' => 'Izin Penyelenggaraan Reklame']);
        $jenisIzin->id = 42;

        $response = app(UserPermohonanController::class)->createPermohonan(new Request(), $jenisIzin);

        $this->assertSame(route('public.reklame.index'), $response->getTargetUrl());
    }
}
