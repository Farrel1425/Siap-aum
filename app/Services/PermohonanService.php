<?php

namespace App\Services;

use App\Enums\RoleEnum;
use Dompdf\Dompdf;
use Dompdf\Options;
use setasign\Fpdi\Fpdi;
use App\Models\Permohonan;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use PhpOffice\PhpWord\IOFactory;
use Illuminate\Support\Collection;
use App\Enums\StatusPermohonanEnum;
use Illuminate\Support\Facades\Log;
use App\Exceptions\ServiceException;
use App\Models\LogTte;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\TemplateProcessor;
use Illuminate\Http\Client\ConnectionException;
use Symfony\Component\Process\Process;

class PermohonanService
{
    public function getListFormPermohonan(Permohonan $permohonan): Collection
    {
        // check if permohonan load form permohonan relation
        if (!$permohonan->relationLoaded('formPermohonan')) {
            $permohonan->load('formPermohonan');
        }

        return $permohonan->formPermohonan->map(function ($formPermohonan) {
            return collect([
                'id' => $formPermohonan->id,
                'label' => $formPermohonan->label,
                'tipe' => $formPermohonan->tipe,
                'kode_isian' => $formPermohonan->kode_isian,
                'value' => $formPermohonan->value,
            ]);
        });
    }

    public function getListBerkasPermohonan(Permohonan $permohonan): Collection
    {
        // check if permohonan load berkas permohonan relation
        if (!$permohonan->relationLoaded('berkasPermohonan')) {
            $permohonan->load('berkasPermohonan');
        }

        return $permohonan->berkasPermohonan->map(function ($berkasPermohonan) {
            return collect([
                'id' => $berkasPermohonan->id,
                'nama' => $berkasPermohonan->nama,
                'is_required' => $berkasPermohonan->is_required,
                'urutan' => $berkasPermohonan->urutan,
                'filepath' => $berkasPermohonan->filepath,
                'is_valid' => $berkasPermohonan->is_valid,
            ]);
        });
    }

    public function getListKelengkapanPermohonan(Permohonan $permohonan): Collection
    {
        if (!$permohonan->relationLoaded('kelengkapanPermohonan')) {
            $permohonan->load('kelengkapanPermohonan');
        }

        return $permohonan->kelengkapanPermohonan->map(function ($kelengkapanPermohonan) {
            return collect([
                'id' => $kelengkapanPermohonan->id,
                'label' => $kelengkapanPermohonan->label,
                'tipe' => $kelengkapanPermohonan->tipe,
                'kode_isian' => $kelengkapanPermohonan->kode_isian,
                'value' => $kelengkapanPermohonan->value,
            ]);
        });
    }

    public function getStepAlurPermohonan(Permohonan $permohonan, $is_include_pemohon = false): Collection
    {
        if ($workflow = $permohonan->lt10Workflow) {
            return collect([collect([
                'id' => $workflow->id, 'nama' => $workflow->stage->label(), 'urutan' => 1,
                'is_done' => in_array($workflow->stage, [\App\Enums\ReklameLt10Stage::COMPLETED, \App\Enums\ReklameLt10Stage::COMPLETED_APPROVAL, \App\Enums\ReklameLt10Stage::REJECTED], true),
                'done_at' => $workflow->updated_at->format('d-m-Y H:i:s'),
            ])]);
        }
        // check if permohonan load alur permohonan relation
        if (!$permohonan->relationLoaded('alurPermohonan')) {
            $permohonan->load('alurPermohonan');
        }

        // check if alur permohonan not empty, check load relation verifikator
        if ($permohonan->alurPermohonan->isNotEmpty() && !$permohonan->alurPermohonan->first()->relationLoaded('verifikator')) {
            $permohonan->alurPermohonan->load('verifikator');
        }



        $alur_verifikator =  $permohonan->alurPermohonan->map(function ($alurPermohonan) {
            return collect([
                'id' => $alurPermohonan->id,
                'nama' => $alurPermohonan->verifikator->name,
                'urutan' => $alurPermohonan->urutan,
                'is_done' => $alurPermohonan->is_done,
                'done_at' => $alurPermohonan->is_done ? $alurPermohonan->updated_at->setTimezone('GMT+8')->format('d-m-Y H:i:s') : '-',
            ]);
        });

        if (!$is_include_pemohon) {
            return $alur_verifikator;
        } else {
            // add pemohon to first step
            $pemohon = collect([
                'id' => 0,
                'nama' => 'Pemohon',
                'urutan' => 0,
                'is_done' => $permohonan->status == StatusPermohonanEnum::REVISI->value ? false : ($permohonan->pengajuan_at ? true : false),
                'done_at' => $permohonan->pengajuan_at ? $permohonan->pengajuan_at->setTimezone('GMT+8')->format('d-m-Y H:i:s') : '-',
            ]);

            return $alur_verifikator->prepend($pemohon);
        }
    }

    public function isPermohonanCanVerified(Permohonan $permohonan): bool
    {
        if ($permohonan->lt10Workflow) return false;
        return in_array($permohonan->status, [
            StatusPermohonanEnum::PERMOHONAN_BARU->value,
            StatusPermohonanEnum::VERIFIKASI->value,
            StatusPermohonanEnum::VERIFIKASI_ULANG->value
        ]);
    }

    public function ttdIzinTerbit(Permohonan $permohonan, $user, $passphrase)
    {
        if (!$permohonan->template_surat_filepath) {
            throw new ServiceException('Template surat izin terbit belum diupload');
        }

        if ($permohonan->is_ttd) {
            throw new ServiceException('Izin sudah ditandatangani');
        }

        if (!Storage::exists($permohonan->template_surat_filepath)) {
            throw new ServiceException('File template surat izin terbit tidak ditemukan');
        }

        try {
            $file = file_get_contents(storage_path('app/' . $permohonan->template_surat_filepath));
            $response = Http::withBasicAuth(config('app.esign_username'), config('app.esign_password'))
                ->attach('file', $file, 'test.pdf')
                ->timeout(30)
                ->withoutVerifying()
                ->post(config('app.esign_url') . '/api/sign/pdf', [
                    'nik' => $user->nik,
                    'passphrase' => $passphrase,
                    'tampilan' => 'visible',
                    'page' => '1',
                    'image' => 'false',
                    'linkQR' => route('public.permohonan.show', $permohonan->id),
                    'xAxis' => '20',
                    'yAxis' => '-10',
                    'width' => '150',
                    'height' => '75',
                    'tag' => ''
                ]);
            $response_object = $response->object();

            if ($response->status() != 200) {
                LogTte::create([
                    'permohonan_id' => $permohonan->id,
                    'verifikator_id' => $user->id,
                    'code' => $response->status(),
                    'body' => $response->body()
                ]);
                throw new ServiceException('Gagal menandatangani izin terbit. Passphrase e-sign tidak valid');
            }else{
                LogTte::create([
                    'permohonan_id' => $permohonan->id,
                    'verifikator_id' => $user->id,
                    'code' => $response->status(),
                    'body' => '-'
                ]);
            }

            if ($response->status() != 200) {
                throw new ServiceException($response_object->error);
            }
            // save signed file
            Storage::put($permohonan->template_surat_filepath, $response->body());
            $permohonan->update([
                'is_ttd' => true
            ]);

            return $permohonan;
        } catch (ConnectionException $e) {
            throw new ServiceException('Gagal menandatangani izin terbit. Server e-sign tidak merespon');
        }
    }

    public function generateIzinTerbit(Permohonan $permohonan)
    {
        $permohonan->load([
            'jenisIzin',
            'formPermohonan',
            'kelengkapanPermohonan',
        ]);
        try {
            if ($permohonan->is_ttd) {
                throw new ServiceException('Izin sudah ditandatangani. Tidak bisa generate izin terbit');
            }

            // check if template surat izin terbit is exists in storage
            if (!Storage::exists($permohonan->jenisIzin->template_surat)) {
                throw new ServiceException('Template surat izin terbit tidak ditemukan. Silahkan upload template surat izin terbit pada admin');
            }

            // Convert $permohonan->jenisIzin->template_surat and assign template processing using PHPWord
            $templateProcessor = new TemplateProcessor(storage_path('app/' . $permohonan->jenisIzin->template_surat));

            $array_kode = array(
                'NAMA' => $permohonan->nama,
                'NIK' => $permohonan->nik,
                'NPWP' => $permohonan->npwp,
                'TEMPAT_LAHIR' => $permohonan->tempat_lahir,
                'NAMA_JNS_IZIN' => $permohonan->nama_jenis_izin,
                'DESKRIPSI_JNS_IZIN' => $permohonan->deskripsi_jenis_izin,
                'NO_REGISTRASI' => $permohonan->nomor_registrasi
            );

            // Pas foto
            if ($permohonan->is_pas_foto_required) {
                $templateProcessor->setImageValue('PAS_FOTO', [
                    'path' => storage_path('app/' . $permohonan->pas_foto_filepath),
                ]);
            }

            foreach ($permohonan->formPermohonan as $formPermohonan) {
                if ($formPermohonan->tipe == 'date') {
                    $array_kode[$formPermohonan->kode_isian] = Carbon::parse($formPermohonan->value)->locale('id')->isoFormat('LL');
                } else {
                    $array_kode[$formPermohonan->kode_isian] = $formPermohonan->value;
                }
            }

            foreach ($permohonan->kelengkapanPermohonan as $kelengkapanPermohonan) {
                if ($kelengkapanPermohonan->tipe == 'date') {
                    $array_kode[$kelengkapanPermohonan->kode_isian] = Carbon::parse($kelengkapanPermohonan->value)->locale('id')->isoFormat('LL');
                } else {
                    $array_kode[$kelengkapanPermohonan->kode_isian] = $kelengkapanPermohonan->value;
                }
            }

            // is array_kode['PAJAK_REKLAME'] set number_format
            if (isset($array_kode['PAJAK_REKLAME'])) {
                $array_kode['PAJAK_REKLAME'] = number_format($array_kode['PAJAK_REKLAME'], 0, ',', '.');
            }

            foreach ($array_kode as $key => $value) {
                $templateProcessor->setValue($key, $value);
            }

            // Replace all variables in the template with values from $permohonan
            $templateProcessor->setValue('NO_SK', 123);

            // Save the Word document to a temporary file
            $filename_encrypt = Str::random(32);
            $temporaryDirectory = storage_path('app/temp');
            $izinTerbitDirectory = storage_path('app/izin_terbit');

            File::ensureDirectoryExists($temporaryDirectory);
            File::ensureDirectoryExists($izinTerbitDirectory);

            $tempWordPath = $temporaryDirectory . DIRECTORY_SEPARATOR . $filename_encrypt . '.docx';
            $templateProcessor->saveAs($tempWordPath);

            $pdfPath = 'izin_terbit/' . $filename_encrypt . '.pdf';
            $pdfPathStorage = $izinTerbitDirectory . DIRECTORY_SEPARATOR . $filename_encrypt . '.pdf';

            $this->convertWordToPdf($tempWordPath, $pdfPathStorage, $temporaryDirectory, $filename_encrypt);

            if ($permohonan->lampiran_sk_filepath) {
                $lampiranPdfPath = storage_path('app/' . $permohonan->lampiran_sk_filepath);
                $normalizedLampiranPdfPath = $temporaryDirectory . DIRECTORY_SEPARATOR . $filename_encrypt . '_lampiran.pdf';

                $this->normalizePdfForFpdi($lampiranPdfPath, $normalizedLampiranPdfPath);

                // Path to the merged PDF file
                $mergedPdfPath = 'izin_terbit/' . $filename_encrypt . '_merged.pdf';
                $mergedPdfAbsolutePath = storage_path('app/izin_terbit/' . $filename_encrypt . '_merged.pdf');

                try {
                    // Merge the generated PDF with the normalized attachment.
                    $this->mergePdfs($pdfPathStorage, $normalizedLampiranPdfPath, $mergedPdfAbsolutePath);
                } finally {
                    File::delete($normalizedLampiranPdfPath);
                }

                return $mergedPdfPath;
            }

            return $pdfPath;
        } catch (\Exception $e) {
            // Log the error for debugging
            Log::error('Error generating Izin Terbit: ' . $e->getMessage());
            throw $e;
        }
    }

    private function convertWordToPdf(string $wordPath, string $pdfPath, string $tempDirectory, string $fileId): void
    {
        $isWindows = config('app.os_server') === 'windows';
        $soffice = $isWindows
            ? 'C:\Program Files\LibreOffice\program\soffice.exe'
            : '/usr/bin/soffice';
        $profile = $tempDirectory . DIRECTORY_SEPARATOR . $fileId . '-libreoffice';
        $uriPath = str_replace(['%2F', '%3A'], ['/', ':'], rawurlencode(str_replace('\\', '/', $profile)));
        $profileUri = ($isWindows ? 'file:///' : 'file://') . $uriPath;

        try {
            File::makeDirectory($profile, 0700);
            $conversion = new Process([
                $soffice,
                '-env:UserInstallation=' . $profileUri,
                '--headless',
                '--convert-to',
                'pdf',
                '--outdir',
                dirname($pdfPath),
                $wordPath,
            ], null, $isWindows ? null : [
                'HOME' => $profile,
                'XDG_CONFIG_HOME' => $profile . '/config',
                'XDG_CACHE_HOME' => $profile . '/cache',
            ]);
            $conversion->mustRun();

            if (!File::exists($pdfPath)) {
                throw new \RuntimeException('LibreOffice tidak menghasilkan file PDF izin.');
            }
        } finally {
            File::delete($wordPath);
            File::deleteDirectory($profile);
        }
    }

    public function downloadIzinTerbit(Permohonan $permohonan, $user)
    {
        abort_if($permohonan->lt10Workflow, 409, 'Unduh dokumen melalui halaman alur khusus reklame.');
        $permohonan->load([
            'kuesioner',
            'alurPermohonan',
        ]);

        $filepath = $permohonan->template_surat_filepath;
        if (!$filepath) {
            throw new ServiceException('Template surat izin terbit belum diupload oleh verifikator');
        }

        if ($user->role_id != RoleEnum::ADMIN->value) {
            if ($permohonan->user_id == $user->id) {
                if (!$permohonan->is_ttd) {
                    throw new ServiceException('Izin belum ditandatangani');
                }
                if (!$permohonan->kuesioner()->exists()) {
                    throw new ServiceException('Anda harus mengisi kuesioner terlebih dahulu sebelum dapat mengunduh ijin terbit');
                }
            } elseif (!$permohonan->alurPermohonan->contains('verifikator_id', $user->id)) {
                throw new ServiceException('Anda tidak memiliki akses untuk mengunduh ijin terbit');
            }
        }

        // Generation keeps the standalone draft alongside the combined signing file.
        $mergedSuffix = '_merged.pdf';
        if (!$permohonan->is_ttd && str_ends_with($filepath, $mergedSuffix)) {
            $filepath = substr($filepath, 0, -strlen($mergedSuffix)) . '.pdf';
            if (!is_file(storage_path('app/' . $filepath))) {
                throw new ServiceException('File draf izin tanpa lampiran tidak ditemukan. Silakan generate ulang izin terbit.');
            }
        }

        return response()->download(
            storage_path('app/' . $filepath),
            'izin_terbit_' . str_replace('/', '-', $permohonan->nomor_registrasi) . '.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function mergePdfs(string $pdfPath1, string $pdfPath2, string $outputPath)
    {
        $pdf = new Fpdi();

        // Add the first PDF
        $pageCount = $pdf->setSourceFile($pdfPath1);
        for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
            $templateId = $pdf->importPage($pageNo);
            $size = $pdf->getTemplateSize($templateId);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($templateId);
        }

        // Add the second PDF
        $pageCount = $pdf->setSourceFile($pdfPath2);
        for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
            $templateId = $pdf->importPage($pageNo);
            $size = $pdf->getTemplateSize($templateId);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($templateId);
        }

        // Output the merged PDF
        $pdf->Output($outputPath, 'F');
    }

    /**
     * Rewrites a PDF to version 1.4 so it can be read by the FPDI free parser.
     * External PDFs often use compressed cross-reference streams unsupported by FPDI.
     */
    private function normalizePdfForFpdi(string $sourcePath, string $outputPath): void
    {
        if (!File::exists($sourcePath)) {
            throw new ServiceException('File lampiran SK tidak ditemukan. Silakan unggah ulang lampiran.');
        }

        File::ensureDirectoryExists(dirname($outputPath));

        $ghostscript = config('app.ghostscript_path');
        $command = escapeshellarg($ghostscript)
            . ' -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dNOPAUSE -dBATCH -dSAFER'
            . ' -sOutputFile=' . escapeshellarg($outputPath)
            . ' ' . escapeshellarg($sourcePath)
            . ' 2>&1';

        exec($command, $output, $returnVar);

        if ($returnVar !== 0 || !File::exists($outputPath)) {
            Log::error('PDF attachment normalization failed', [
                'source' => $sourcePath,
                'exit_code' => $returnVar,
                'output' => $output,
            ]);

            throw new ServiceException('Lampiran SK tidak dapat diproses. Mohon unggah ulang PDF yang valid.');
        }
    }
}
