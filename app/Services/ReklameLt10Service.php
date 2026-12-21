<?php

namespace App\Services;

use App\Enums\ReklameLt10Stage as Stage;
use App\Models\JenisIzin;
use App\Models\Permohonan;
use App\Models\ReklameLt10Config;
use App\Models\ReklameLt10Workflow;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReklameLt10Service
{
    private array $newFiles = [];

    public function validateApplicantData(Request $request, string $code): array
    {
        return $request->validate([
            'kind' => in_array($code, [ReklameLt10Definition::LT10, ReklameLt10Definition::GE10], true) ? 'required|in:baru,perpanjangan' : 'required|in:baru', 'nama' => 'required|string|max:255',
            'memohon_untuk' => 'required|in:0,1', 'tempat_lahir' => 'required|string|max:255',
            'nik' => 'required|string|max:50', 'npwp' => 'required|string|max:50',
            'telepon' => 'required|string|max:50', 'alamat' => 'required|string|max:2000',
            'lokasi' => 'required|string|max:2000', 'materi' => 'required|string|max:2000',
            'luas' => ReklameLt10Definition::areaRule($code), 'sisi' => 'required|integer|min:1|max:100',
            'nomor_ipr_sebelumnya' => $code === ReklameLt10Definition::MATERIAL ? 'required|string|max:255' : 'nullable|string|max:255',
        ]);
    }

    public function create(JenisIzin $jenis, User $user, Request $request, array $uploadedFiles = []): ReklameLt10Workflow
    {
        abort_unless($user->is_public, 403);
        $code = ReklameLt10Config::where('jenis_izin_id', $jenis->id)->firstOrFail()->code;
        $this->validateApplicantData($request, $code);
        $labels = ReklameLt10Definition::initialFiles($request->kind, $code, $request->memohon_untuk);
        $uploadedFiles = array_filter(array_intersect_key($uploadedFiles, $labels), fn ($file) => Storage::disk('local')->exists($file['path']));
        $this->validateFiles($request, $labels, $uploadedFiles);

        return $this->withFiles(function () use ($jenis, $user, $request, $code, $uploadedFiles) {
            $config = ReklameLt10Config::where('jenis_izin_id', $jenis->id)->lockForUpdate()->firstOrFail();
            abort_unless($config->active, 409, 'Alur ini belum diaktifkan admin.');
            abort_unless($config->code === $code, 409, 'Konfigurasi berubah. Muat ulang formulir.');
            $ids = array_values($config->assignments);
            foreach (array_keys(ReklameLt10Definition::slots($code)) as $slot) {
                abort_unless(! empty($config->assignments[$slot]), 409, 'Konfigurasi petugas belum lengkap.');
            }
            abort_unless(User::whereIn('id', $ids)->whereHas('role', fn ($q) => $q->where('nama', 'Verifikator'))->count() === count(array_unique($ids)), 409, 'Konfigurasi petugas perlu diperbarui admin.');
            $p = Permohonan::create([
                'user_id' => $user->id, 'jenis_izin_id' => $jenis->id, 'nama_jenis_izin' => $jenis->nama,
                'deskripsi_jenis_izin' => $jenis->deskripsi ?? '', 'nama' => $request->nama,
                'nik' => $request->nik, 'npwp' => $request->npwp, 'tempat_lahir' => $request->tempat_lahir,
                'status' => 'permohonan_baru', 'pengajuan_at' => now(),
            ]);
            $prefix = match ($code) {
                ReklameLt10Definition::GE10 => 'RPGE10', ReklameLt10Definition::INSIDENTIL => 'RINS',
                ReklameLt10Definition::MATERIAL => 'RPMAT', default => 'RPLT10',
            };
            $p->update(['nomor_registrasi' => $prefix.'/'.now()->format('Y').'/'.$p->id]);

            return ReklameLt10Workflow::create([
                'permohonan_id' => $p->id, 'code' => $code, 'version' => 1,
                'stage' => Stage::FO, 'assignments' => $config->assignments,
                'applicant_data' => $request->only(['kind', 'memohon_untuk', 'tempat_lahir', 'nama', 'nik', 'npwp', 'telepon', 'alamat', 'lokasi', 'materi', 'luas', 'sisi', 'nomor_ipr_sebelumnya']),
                'files' => $this->saveFiles($request, ReklameLt10Definition::initialFiles($request->kind, $code, $request->memohon_untuk), $uploadedFiles, $p->id),
                'technical' => [], 'documents' => [],
                'history' => [$this->event($user, 'pemohon', 'Pengajuan awal', 'fo')],
            ]);
        });
    }

    public function act(ReklameLt10Workflow $workflow, User $user, Request $request): ReklameLt10Workflow
    {
        $request->validate(['revision' => 'required|integer|min:0', 'action' => 'required|string|max:30',
            'slot' => ['nullable', Rule::in(array_keys(ReklameLt10Definition::SLOTS))], 'note' => 'nullable|string|max:4000']);

        return $this->withFiles(function () use ($workflow, $user, $request) {
            $w = ReklameLt10Workflow::whereKey($workflow->id)->lockForUpdate()->firstOrFail();
            abort_unless($w->canView($user), 403);
            abort_unless((int) $request->revision === (int) $w->revision, 409, 'Data telah berubah. Muat ulang halaman sebelum melanjutkan.');
            $action = $request->action;
            $stage = $w->stage;
            $ownerTurn = in_array($stage, [Stage::PAYMENT, Stage::REVISION_INITIAL, Stage::REVISION_PAYMENT], true);
            if ($ownerTurn) {
                abort_unless($user->is_public && $w->permohonan->user_id === $user->id && $action === 'submit', 403);
                $labels = $stage === Stage::REVISION_INITIAL
                    ? ReklameLt10Definition::initialFiles($w->applicant_data['kind'], $w->code, $w->applicant_data['memohon_untuk'] ?? 0) : ReklameLt10Definition::paymentFiles($w->code);
                $this->validateFiles($request, $labels, $w->files);
                $w->files = $this->saveFiles($request, $labels, $w->files, $w->permohonan_id);
                if ($stage !== Stage::REVISION_INITIAL) {
                    $data = $request->validate(['payment_note' => 'required|string|max:4000']);
                    $w->applicant_data = [...$w->applicant_data, ...$data];
                }
                $w->stage = $stage === Stage::REVISION_INITIAL ? Stage::from($w->resume_stage) : Stage::JF_IPR;
                $w->revision_note = null;
                $slot = 'pemohon';
            } else {
                $slot = $request->input('slot', $w->activeSlots($user)[0] ?? $stage->value);
                abort_unless(in_array($slot, $w->activeSlots($user), true), 403, 'Bukan penugasan atau giliran Anda.');
                match ($stage) {
                    Stage::FO, Stage::BO, Stage::SCHEDULE_VISIT => $this->reviewInitial($w, $request),
                    Stage::TECHNICAL, Stage::TECHNICAL_REVIEW, Stage::OPD_TECHNICAL => $this->technical($w, $slot, $request, $user),
                    Stage::JF_RPR, Stage::JF_IPR, Stage::JF_APPROVAL => $this->prepareDocument($w, $request),
                    Stage::SIGN_RPR, Stage::SIGN_IPR, Stage::SIGN_APPROVAL => $this->signDocument($w, $request, $user),
                    default => abort(409, 'Tahap ini tidak menerima perubahan.'),
                };
            }
            $history = $w->history;
            $event = $this->event($user, $slot, $action, $stage->value, $request->input('note'));
            // Retain document/file versions and submitted assessments without secrets.
            $event['files'] = $w->files;
            $event['documents'] = $w->documents;
            if (in_array($stage, [Stage::TECHNICAL, Stage::TECHNICAL_REVIEW, Stage::OPD_TECHNICAL], true)) {
                $event['assessment'] = $w->technical[$slot];
            }
            $history[] = $event;
            $w->history = $history;
            $w->revision++;
            $w->save();
            $p = $w->permohonan;
            $p->status = match ($w->stage) {
                Stage::REJECTED => 'ditolak',
                Stage::COMPLETED, Stage::COMPLETED_APPROVAL => 'selesai',
                Stage::REVISION_INITIAL, Stage::REVISION_PAYMENT => 'revisi',
                default => 'verifikasi',
            };
            if (in_array($w->stage, [Stage::COMPLETED, Stage::COMPLETED_APPROVAL], true)) {
                $kind = $w->stage === Stage::COMPLETED_APPROVAL ? 'approval' : 'ipr';
                $p->template_surat_filepath = $w->documents[$kind]['signed']['path'];
                $p->is_ttd = true;
            }
            $p->save();

            return $w;
        });
    }

    private function reviewInitial(ReklameLt10Workflow $w, Request $request): void
    {
        $request->validate(['action' => 'required|in:approve,revise', 'note' => 'nullable|string|max:4000']);
        if ($w->stage === Stage::SCHEDULE_VISIT) {
            $request->validate(['action' => 'required|in:approve']);
        }
        if ($request->action === 'revise') {
            $request->validate(['note' => 'required|string|max:4000']);
            $w->resume_stage = $w->stage->value;
            $w->revision_note = $request->note;
            $w->stage = Stage::REVISION_INITIAL;
        } elseif ($w->stage === Stage::BO && $w->code === ReklameLt10Definition::INSIDENTIL) {
            $w->stage = Stage::TECHNICAL_REVIEW;
        } elseif ($w->stage === Stage::BO && $w->code === ReklameLt10Definition::MATERIAL) {
            $w->stage = Stage::OPD_TECHNICAL;
        } elseif (in_array($w->stage, [Stage::BO, Stage::SCHEDULE_VISIT], true)) {
            $data = $request->validate(['visit_at' => 'required|date', 'visit_location' => 'required|string|max:255']);
            $visit = Carbon::parse($data['visit_at'], 'Asia/Makassar')->utc();
            if (! $visit->isFuture()) {
                throw ValidationException::withMessages(['visit_at' => 'Jadwal lapangan harus setelah waktu sekarang (WITA).']);
            }
            $data['visit_at'] = $visit;
            $w->fill($data);
            $w->stage = Stage::TECHNICAL;
        } else {
            $w->stage = Stage::BO;
        }
    }

    private function technical(ReklameLt10Workflow $w, string $slot, Request $request, User $user): void
    {
        $isReview = $w->stage === Stage::TECHNICAL_REVIEW;
        $rules = ['action' => 'required|in:draft,decide', 'decision' => 'required|in:approved,rejected',
            'note' => 'required|string|max:4000', 'evidence' => 'nullable|file|mimes:pdf|max:5120'];
        foreach (ReklameLt10Definition::TECH_FIELDS[$slot] as $key => $label) {
            $rules['assessment.'.$key] = 'required|string|max:4000';
        }
        if ($slot === 'bakeuda') {
            $rules['assessment.ukuran'] = ReklameLt10Definition::areaRule($w->code);
            $rules['assessment.sisi'] = 'required|integer|min:1|max:100';
            $rules['assessment.kelas_jalan'] = ['required', Rule::in(['Strategis', 'Non Strategis'])];
            $rules['assessment.jenis_reklame'] = ['required', Rule::in(ReklameLt10Definition::AD_TYPES)];
        }
        if ($isReview) {
            $rules['requires_visit'] = 'required|boolean';
        }
        $data = $request->validate($rules);
        if ($w->stage === Stage::TECHNICAL && $request->action === 'decide' && (! $w->visit_at || $w->visit_at->isFuture())) {
            throw ValidationException::withMessages(['decision' => 'Keputusan final diberikan setelah jadwal verifikasi lapangan.']);
        }
        $technical = $w->technical ?? [];
        $prior = $isReview ? ($technical[$slot]['review'] ?? []) : ($technical[$slot] ?? []);
        $entry = [
            'assessment' => $data['assessment'], 'decision' => $data['decision'], 'note' => $data['note'],
            'submitted' => $request->action === 'decide', 'user_id' => $user->id,
            'submitted_at' => $request->action === 'decide' ? now()->toIso8601String() : null,
            'evidence' => $request->hasFile('evidence') ? $this->saveUpload($request->file('evidence'), $w->permohonan_id) : ($prior['evidence'] ?? null),
        ];
        if ($isReview) {
            $entry['requires_visit'] = (bool) $data['requires_visit'];
            $technical[$slot]['review'] = $entry;
            $w->technical = $technical;
            $all = collect(ReklameLt10Definition::technicalSlots($w->code));
            if ($all->every(fn ($s) => $technical[$s]['review']['submitted'] ?? false)) {
                if ($all->contains(fn ($s) => $technical[$s]['review']['requires_visit'])) {
                    $w->stage = Stage::SCHEDULE_VISIT;
                    return;
                }
                foreach ($all as $s) {
                    $technical[$s] = [...$technical[$s]['review'], 'review' => $technical[$s]['review']];
                }
                $w->technical = $technical;
                $w->rpr_decision = $all->every(fn ($s) => $technical[$s]['decision'] === 'approved') ? 'approved' : 'rejected';
                $w->stage = Stage::JF_RPR;
            }
            return;
        }
        $technical[$slot] = [...$entry, ...(isset($technical[$slot]['review']) ? ['review' => $technical[$slot]['review']] : [])];
        $w->technical = $technical;
        $all = collect(ReklameLt10Definition::technicalSlots($w->code));
        if ($all->every(fn ($s) => $technical[$s]['submitted'] ?? false)) {
            $w->rpr_decision = $all->every(fn ($s) => $technical[$s]['decision'] === 'approved') ? 'approved' : 'rejected';
            $w->stage = $w->code === ReklameLt10Definition::MATERIAL ? Stage::JF_APPROVAL : Stage::JF_RPR;
        }
    }

    private function prepareDocument(ReklameLt10Workflow $w, Request $request): void
    {
        if ($w->stage === Stage::JF_IPR && $request->action === 'revise') {
            $request->validate(['note' => 'required|string|max:4000']);
            $w->stage = Stage::REVISION_PAYMENT;
            $w->revision_note = $request->note;

            return;
        }
        $request->validate(['action' => 'required|in:prepare', 'number' => 'required|string|max:255', 'document' => 'required|file|mimes:pdf|max:5120']);
        $kind = match ($w->stage) { Stage::JF_RPR => 'rpr', Stage::JF_APPROVAL => 'approval', default => 'ipr' };
        if ($kind === 'approval') {
            $request->validate(['decision' => 'required|in:approved,rejected', 'note' => 'required_if:decision,rejected|nullable|string|max:4000']);
            if ($w->rpr_decision === 'rejected' && $request->decision === 'approved') {
                throw ValidationException::withMessages(['decision' => 'Rekomendasi penolakan Bakesbangpol tidak dapat diterbitkan sebagai persetujuan.']);
            }
        }
        $documents = $w->documents ?? [];
        $documents[$kind] = [
            'number' => trim($request->number), 'decision' => $kind === 'approval' ? $request->decision : ($kind === 'rpr' ? $w->rpr_decision : 'approved'),
            'draft' => $this->saveUpload($request->file('document'), $w->permohonan_id),
            'prepared_by' => auth()->id(), 'prepared_at' => now()->toIso8601String(),
        ];
        $w->documents = $documents;
        $w->stage = match ($kind) { 'rpr' => Stage::SIGN_RPR, 'approval' => Stage::SIGN_APPROVAL, default => Stage::SIGN_IPR };
    }

    private function signDocument(ReklameLt10Workflow $w, Request $request, User $user): void
    {
        $request->validate(['action' => 'required|in:sign', 'passphrase' => 'required|string|max:255']);
        $kind = match ($w->stage) { Stage::SIGN_RPR => 'rpr', Stage::SIGN_APPROVAL => 'approval', default => 'ipr' };
        $documents = $w->documents;
        abort_unless(! empty($documents[$kind]['draft']['path']) && ! empty($documents[$kind]['number']), 409, 'Draft dan nomor surat belum lengkap.');
        abort_unless($user->nik, 422, 'Lengkapi NIK penandatangan terlebih dahulu.');
        $endpoint = rtrim((string) config('app.esign_url'), '/');
        abort_if(! $endpoint || $endpoint === 'http://localhost', 422, 'Admin belum mengonfigurasi layanan TTE.');
        try {
            $response = Http::withBasicAuth(config('app.esign_username'), config('app.esign_password'))
                ->timeout(30)->attach('file', Storage::disk('local')->get($documents[$kind]['draft']['path']), $kind.'.pdf')
                ->post($endpoint.'/api/sign/pdf', [
                    'nik' => $user->nik, 'passphrase' => $request->passphrase,
                    'tampilan' => 'visible', 'page' => '1', 'image' => 'false',
                    'linkQR' => route('reklame-lt10.show', $w), 'xAxis' => '20', 'yAxis' => '-10',
                    'width' => '150', 'height' => '75', 'tag' => '',
                ]);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['passphrase' => 'Layanan TTE tidak dapat dihubungi. Silakan coba lagi.']);
        }
        if (! $response->successful() || ! str_starts_with(ltrim($response->body()), '%PDF-')) {
            throw ValidationException::withMessages(['passphrase' => 'TTE gagal atau respons bukan PDF. Periksa passphrase dan layanan TTE.']);
        }
        $path = 'reklame-lt10/'.$w->permohonan_id.'/'.Str::uuid().'.pdf';
        $this->newFiles[] = $path;
        if (! Storage::disk('local')->put($path, $response->body())) {
            throw new \RuntimeException('Cannot save signed document');
        }
        $documents[$kind]['signed'] = ['path' => $path, 'name' => strtoupper($kind).'-'.$w->permohonan_id.'.pdf'];
        $documents[$kind]['signed_by'] = $user->id;
        $documents[$kind]['signed_at'] = now()->toIso8601String();
        $w->documents = $documents;
        $w->stage = match ($kind) {
            'ipr' => Stage::COMPLETED,
            'approval' => $documents[$kind]['decision'] === 'rejected' ? Stage::REJECTED : Stage::COMPLETED_APPROVAL,
            default => $w->rpr_decision === 'rejected' ? Stage::REJECTED : Stage::PAYMENT,
        };
    }

    private function validateFiles(Request $request, array $labels, array $existing): void
    {
        $rules = [];
        foreach ($labels as $key => $label) {
            $rules['files.'.$key] = (isset($existing[$key]) ? 'nullable' : 'required').'|file|mimes:pdf|max:5120';
        }
        $request->validate($rules);
    }

    private function saveFiles(Request $request, array $labels, array $existing, int $id): array
    {
        foreach ($labels as $key => $label) {
            if ($request->hasFile('files.'.$key)) {
                $existing[$key] = $this->saveUpload($request->file('files.'.$key), $id);
            }
        }

        return $existing;
    }

    private function saveUpload(UploadedFile $file, int $id): array
    {
        $path = $file->store('reklame-lt10/'.$id, 'local');
        if (! $path) {
            throw new \RuntimeException('Cannot store uploaded file');
        }
        $this->newFiles[] = $path;

        return ['path' => $path, 'name' => $file->getClientOriginalName()];
    }

    private function event(User $user, string $slot, string $action, string $stage, ?string $note = null): array
    {
        return ['user_id' => $user->id, 'slot' => $slot, 'action' => $action, 'stage' => $stage, 'note' => $note, 'at' => now()->toIso8601String()];
    }

    private function withFiles(\Closure $callback): mixed
    {
        $this->newFiles = [];
        try {
            return DB::transaction($callback);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($this->newFiles);
            throw $error;
        } finally {
            $this->newFiles = [];
        }
    }
}
