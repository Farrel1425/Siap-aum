<?php

namespace App\Services;

class ReklameLt10Definition
{
    public const LT10 = 'REKLAME_PERMANEN_LT10';

    public const GE10 = 'REKLAME_PERMANEN_GE10';

    public const INSIDENTIL = 'REKLAME_INSIDENTIL';

    public const MATERIAL = 'REKLAME_PERUBAHAN_MATERI';

    public const TYPES = [self::LT10 => 'Reklame Permanen < 10 m²', self::GE10 => 'Reklame Permanen ≥ 10 m²',
        self::INSIDENTIL => 'Reklame Insidentil', self::MATERIAL => 'Perubahan dan Penggantian Materi Reklame'];

    public static function slots(string $code): array
    {
        return $code === self::MATERIAL ? ['fo' => 'Front Office', 'bo' => 'Back Office',
            'bakesbangpol' => 'Bakesbangpol', 'jf_rpr' => 'JF Persetujuan Materi', 'sign_rpr' => 'Penandatangan Persetujuan Materi'] : self::SLOTS;
    }

    public static function technicalSlots(string $code): array
    {
        return $code === self::MATERIAL ? ['bakesbangpol'] : ['pupr', 'bakeuda', 'bakesbangpol', 'dishub'];
    }

    public static function distinctGroups(string $code): array
    {
        return $code === self::MATERIAL ? [['jf_rpr', 'sign_rpr']] : [
            ['jf_rpr', 'sign_rpr', 'jf_ipr', 'sign_ipr'], ['pupr', 'bakeuda', 'bakesbangpol', 'dishub'],
        ];
    }

    public static function areaRule(string $code): string
    {
        return match ($code) {
            self::LT10 => 'required|numeric|gt:0|lt:10',
            self::GE10 => 'required|numeric|gte:10',
            self::INSIDENTIL, self::MATERIAL => 'required|numeric|gt:0',
            default => throw new \InvalidArgumentException('Kode alur reklame tidak dikenal.'),
        };
    }

    public static function areaLabel(string $code): string
    {
        return match ($code) {
            self::GE10 => '10 m² atau lebih', self::LT10 => 'kurang dari 10 m²', default => 'lebih dari 0 m²',
        };
    }

    public const SLOTS = [
        'fo' => 'Front Office', 'bo' => 'Back Office',
        'pupr' => 'DPUPR', 'bakeuda' => 'Bakeuda', 'bakesbangpol' => 'Bakesbangpol', 'dishub' => 'Dinas Perhubungan',
        'jf_rpr' => 'JF RPR', 'sign_rpr' => 'Penandatangan RPR',
        'jf_ipr' => 'JF IPR', 'sign_ipr' => 'Penandatangan IPR',
    ];

    public const INITIAL_FILES = [
        'identitas' => 'KTP / Paspor / KITAS', 'foto_lokasi' => 'Foto rencana lokasi dari empat sisi',
        'lahan' => 'Dokumen kepemilikan / sewa / kerja sama lahan', 'materi' => 'Gambar materi / isi reklame',
        'pernyataan' => 'Surat Pernyataan', 'pbg_slf' => 'PBG / SLF',
        'akta' => 'Akta Badan Usaha', 'bpjs' => 'BPJS Kesehatan',
    ];

    public const RENEWAL_FILES = [
        'ipr_sebelumnya' => 'IPR sebelumnya', 'polis_bongkar' => 'Polis Jaminan Biaya Bongkar',
    ];

    public const PAYMENT_FILES = [
        'skpd' => 'SKPD', 'bayar_pajak' => 'Bukti pembayaran pajak reklame',
        'bayar_bongkar' => 'Bukti pembayaran jaminan biaya bongkar',
    ];

    public const TECH_FIELDS = [
        'pupr' => ['lokasi' => 'Uraian lokasi reklame', 'kajian' => 'Hasil kajian lapangan'],
        'bakesbangpol' => ['materi' => 'Uraian materi / isi reklame', 'kajian' => 'Hasil kajian lapangan'],
        'dishub' => ['kajian' => 'Hasil kajian lapangan'],
        'bakeuda' => ['ukuran' => 'Ukuran reklame (m²)', 'sisi' => 'Jumlah sisi reklame',
            'kelas_jalan' => 'Kelas jalan', 'jenis_reklame' => 'Jenis reklame', 'kajian' => 'Hasil kajian lapangan'],
    ];

    public const AD_TYPES = [
        'Reklame Papan Bercahaya', 'Reklame Papan', 'Reklame Kain/ Layar/ Spanduk',
        'Reklame Melekat/ Tempel/ Stiker', 'Reklame Selebaran', 'Reklame Berjalan/ Berkendaraan',
        'Reklame Udara/ Layang', 'Reklame Film/ Slide', 'Reklame Peragaan',
    ];

    public static function renewalFiles(string $code = self::LT10): array
    {
        return self::RENEWAL_FILES + ($code === self::GE10 ? ['pbg_slf' => 'PBG / SLF'] : []);
    }

    public static function initialFiles(string $kind, string $code = self::LT10, int|string $memohonUntuk = 0): array
    {
        $files = $code === self::MATERIAL ? ['materi' => 'Gambar materi / isi baru', 'ipr_sebelumnya' => 'Izin Penyelenggaraan Reklame (IPR)',
            'identitas' => 'KTP / Paspor / KITAS', 'bayar_pajak' => 'Bukti pembayaran pajak'] : self::INITIAL_FILES;
        if (in_array($code, [self::GE10, self::INSIDENTIL], true)) {
            unset($files['pbg_slf']);
        }

        return $files + ($kind === 'perpanjangan' && in_array($code, [self::LT10, self::GE10], true) ? self::renewalFiles($code) : [])
            + ((int) $memohonUntuk === 1 ? ['surat_kuasa' => 'Surat Kuasa (Mewakili Orang Lain)'] : []);
    }

    public static function paymentFiles(string $code = self::LT10): array
    {
        if ($code === self::INSIDENTIL) {
            return array_intersect_key(self::PAYMENT_FILES, array_flip(['skpd', 'bayar_pajak']));
        }
        if ($code === self::MATERIAL) {
            return [];
        }
        return self::PAYMENT_FILES + ($code === self::GE10 ? [
            'persetujuan_lingkungan' => 'Persetujuan lingkungan', 'pbg_slf' => 'PBG / SLF',
        ] : []);
    }
}
