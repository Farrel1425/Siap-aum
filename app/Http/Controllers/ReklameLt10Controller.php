<?php

namespace App\Http\Controllers;

use App\Models\JenisIzin;
use App\Models\ReklameLt10Config;
use App\Models\ReklameLt10Workflow;
use App\Models\SektorIzin;
use App\Models\User;
use App\Services\ReklameLt10Definition as Definition;
use App\Services\ReklameLt10Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class ReklameLt10Controller extends Controller
{
    public function config(Request $request)
    {
        abort_unless(auth()->user()->is_admin, 403);

        $configs = ReklameLt10Config::with('jenisIzin')->get();
        $selectedId = $request->query('jenis', $request->old('jenis_izin_id', $configs->first()?->jenis_izin_id));
        $selected = $configs->firstWhere('jenis_izin_id', $selectedId);
        abort_if($selectedId && ! $selected, 404);

        if ($selected) {
            return app(JenisIzinController::class)->show($request, $selected->jenis_izin_id);
        }

        return view('pages.reklame-lt10.config', [
            'configs' => $configs, 'selected' => $selected,
            'users' => User::whereHas('role', fn ($q) => $q->where('nama', 'Verifikator'))->orderBy('name')->get(),
            'slots' => Definition::SLOTS,
            'sectors' => SektorIzin::with('kategoriIzin')->orderBy('nama')->get(),
        ]);
    }

    public function createType(Request $request)
    {
        abort_unless($request->user()->is_admin, 403);
        $data = $request->validate(['nama' => 'required|string|max:255|unique:jenis_izins,nama', 'sektor_izin_id' => 'required|integer|exists:sektor_izins,id',
            'code' => ['sometimes', Rule::in(array_keys(Definition::TYPES))]]);
        $jenis = DB::transaction(function () use ($data) {
            $sector = SektorIzin::findOrFail($data['sektor_izin_id']);
            $jenis = new JenisIzin;
            $code = $data['code'] ?? Definition::LT10;
            $jenis->forceFill(['nama' => $data['nama'], 'deskripsi' => Definition::TYPES[$code].'.',
                'sektor_izin_id' => $sector->id, 'kategori_izin_id' => $sector->kategori_izin_id, 'is_pas_foto_required' => false])->save();
            ReklameLt10Config::create(['jenis_izin_id' => $jenis->id, 'code' => $code, 'active' => false, 'assignments' => []]);

            return $jenis;
        });

        return redirect()->route('reklame-lt10.config', ['jenis' => $jenis->id])->with('success', 'Jenis izin khusus dibuat nonaktif. Tetapkan seluruh petugas sebelum mengaktifkannya.');
    }

    public function saveConfig(Request $request)
    {
        abort_unless(auth()->user()->is_admin, 403);
        $rules = ['jenis_izin_id' => 'required|integer|exists:reklame_lt10_configs,jenis_izin_id', 'active' => 'required|boolean',
            'sektor_izin_id' => 'required|integer|exists:sektor_izins,id',
            'nama' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('jenis_izins', 'nama')->ignore($request->input('jenis_izin_id'))],
            'deskripsi' => 'sometimes|required|string|max:20000'];
        $code = ReklameLt10Config::where('jenis_izin_id', $request->input('jenis_izin_id'))->value('code') ?? Definition::LT10;
        if ($request->has('alur_editor') || $request->has('alur_verifikator')) {
            $rows = $request->validate([
                'alur_verifikator' => 'required|array|max:30',
                'alur_verifikator.*.id' => ['required', 'integer', Rule::exists('users', 'id')->whereIn('role_id', DB::table('roles')->where('nama', 'Verifikator')->pluck('id'))],
                'alur_verifikator.*.jenis_verifikator' => ['required', 'distinct', Rule::in(array_keys(Definition::slots($code)))],
            ])['alur_verifikator'];
            $assignments = [];
            foreach ($rows as $row) {
                $assignments[$row['jenis_verifikator']] = (int) $row['id'];
            }
            $request->merge(['assignments' => $assignments]);
        }
        foreach (Definition::slots($code) as $slot => $label) {
            $rules['assignments.'.$slot] = ['required', 'integer', Rule::exists('users', 'id')->whereIn('role_id', DB::table('roles')->where('nama', 'Verifikator')->pluck('id'))];
        }
        $validated = $request->validate($rules);
        foreach (Definition::distinctGroups($code) as $distinct) {
            $ids = array_map(fn ($slot) => (int) $validated['assignments'][$slot], $distinct);
            if (count(array_unique($ids)) !== count($distinct)) {
                throw ValidationException::withMessages([
                    'assignments' => 'Petugas tim teknis harus berbeda. Akun JF dan penandatangan juga harus berbeda.',
                ]);
            }
        }
        $assignments = [];
        foreach (Definition::slots($code) as $slot => $label) {
            $assignments[$slot] = (int) $validated['assignments'][$slot];
        }
        DB::transaction(function () use ($validated, $assignments) {
            // Serialize updates against creation's snapshot read.
            $jenis = JenisIzin::whereKey($validated['jenis_izin_id'])->lockForUpdate()->firstOrFail();
            $sector = SektorIzin::findOrFail($validated['sektor_izin_id']);
            $jenis->forceFill(['sektor_izin_id' => $sector->id, 'kategori_izin_id' => $sector->kategori_izin_id,
                ...array_intersect_key($validated, array_flip(['nama', 'deskripsi']))])->save();
            ReklameLt10Config::where('jenis_izin_id', $validated['jenis_izin_id'])->firstOrFail()->update([
                'assignments' => $assignments, 'active' => (bool) $validated['active'],
            ]);
        });

        return redirect()->route('admin.master-data.jenis-izin.show', $validated['jenis_izin_id'])
            ->with('success', 'Pengaturan izin ini tersimpan. Status izin lain tetap. Penugasan baru berlaku untuk pengajuan berikutnya.');
    }

    public function index()
    {
        $user = auth()->user();
        abort_unless($user->is_admin || $user->is_verifikator || $user->is_public, 403);
        return redirect()->route($user->is_admin ? 'admin.permohonan.index' : ($user->is_verifikator ? 'verifikator.permohonan.index' : 'dashboard'));
    }

    public function create(Request $request, JenisIzin $jenis)
    {
        abort_unless(auth()->user()->is_public, 403);
        $config = ReklameLt10Config::where('jenis_izin_id', $jenis->id)->firstOrFail();
        abort_unless($config->active, 409, 'Alur khusus belum diaktifkan admin.');

        $draft = $request->query('draft');
        $data = $draft ? $this->getDraft($request, $jenis, $draft)['data'] : [];

        return view('pages.reklame-lt10.create', ['jenis' => $jenis, 'code' => $config->code, 'data' => $data, 'draft' => $draft]);
    }

    public function saveData(Request $request, JenisIzin $jenis, ReklameLt10Service $service)
    {
        abort_unless($request->user()->is_public, 403);
        $config = ReklameLt10Config::where('jenis_izin_id', $jenis->id)->firstOrFail();
        abort_unless($config->active, 409, 'Alur belum diaktifkan.');
        $request->validate(['draft' => 'nullable|uuid']);
        $draft = $request->input('draft');
        $files = [];
        if ($draft) {
            $files = $this->getDraft($request, $jenis, $draft)['files'] ?? [];
        }
        $data = $service->validateApplicantData($request, $config->code);
        $draft ??= (string) Str::uuid();
        $request->session()->put('reklame_drafts.'.$draft, [
            'user_id' => $request->user()->id, 'jenis_izin_id' => $jenis->id, 'code' => $config->code, 'data' => $data, 'files' => $files,
        ]);

        return redirect()->route('reklame-lt10.upload', [$jenis, $draft]);
    }

    public function upload(Request $request, JenisIzin $jenis, string $draft)
    {
        $saved = $this->getDraft($request, $jenis, $draft);

        return view('pages.reklame-lt10.upload', [
            'jenis' => $jenis, 'draft' => $draft, 'data' => $saved['data'],
            'files' => $saved['files'] ?? [],
            'labels' => Definition::initialFiles($saved['data']['kind'], $saved['code'], $saved['data']['memohon_untuk']),
        ]);
    }

    public function submitDraft(Request $request, JenisIzin $jenis, string $draft, ReklameLt10Service $service)
    {
        $saved = $this->getDraft($request, $jenis, $draft);
        $request->merge($saved['data']);
        $workflow = $service->create($jenis, $request->user(), $request, $saved['files'] ?? []);
        $request->session()->forget('reklame_drafts.'.$draft);

        return redirect()->route('reklame-lt10.show', $workflow)->with('success', 'Pengajuan diterima untuk verifikasi FO.');
    }

    private function getDraft(Request $request, JenisIzin $jenis, string $draft): array
    {
        abort_unless($request->user()->is_public, 403);
        abort_unless(Str::isUuid($draft), 404);
        $saved = $request->session()->get('reklame_drafts.'.$draft);
        abort_unless($saved && $saved['user_id'] === $request->user()->id && $saved['jenis_izin_id'] === $jenis->id, 404);
        $config = ReklameLt10Config::where('jenis_izin_id', $jenis->id)->firstOrFail();
        abort_unless($config->active && $config->code === $saved['code'], 409, 'Pengaturan izin berubah. Silakan mulai kembali pengajuan.');

        return $saved;
    }

    public function uploadDraftFile(Request $request, JenisIzin $jenis, string $draft)
    {
        $saved = $this->getDraft($request, $jenis, $draft);
        $labels = Definition::initialFiles($saved['data']['kind'], $saved['code'], $saved['data']['memohon_untuk']);
        $validated = $request->validate([
            'berkas_key' => ['required', Rule::in(array_map(fn ($key) => 'berkas_'.$key, array_keys($labels)))],
            'berkas' => 'required|file|mimes:pdf|max:5120',
        ]);
        $key = Str::after($validated['berkas_key'], 'berkas_');
        $upload = $request->file('berkas');
        $path = $upload->store('reklame-drafts/'.$request->user()->id.'/'.$draft, 'local');
        abort_unless($path, 500, 'Berkas gagal disimpan.');
        $oldPath = $saved['files'][$key]['path'] ?? null;
        $saved['files'][$key] = ['path' => $path, 'name' => $upload->getClientOriginalName()];
        $request->session()->put('reklame_drafts.'.$draft, $saved);
        if ($oldPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return response()->json(['success' => true, 'message' => 'Berkas berhasil diunggah.']);
    }

    public function draftFile(Request $request, JenisIzin $jenis, string $draft, string $key)
    {
        $saved = $this->getDraft($request, $jenis, $draft);
        $labels = Definition::initialFiles($saved['data']['kind'], $saved['code'], $saved['data']['memohon_untuk']);
        $file = $saved['files'][$key] ?? null;
        abort_unless(isset($labels[$key]) && $file && Storage::disk('local')->exists($file['path']), 404);

        return Storage::disk('local')->response($file['path'], $file['name'], ['Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request, JenisIzin $jenis, ReklameLt10Service $service)
    {
        $workflow = $service->create($jenis, $request->user(), $request);

        return redirect()->route('reklame-lt10.show', $workflow)->with('success', 'Pengajuan diterima untuk verifikasi FO.');
    }

    public function show(ReklameLt10Workflow $workflow)
    {
        abort_unless($workflow->permohonan && $workflow->canView(auth()->user()), 403);

        return view('pages.reklame-lt10.show', [
            'workflow' => $workflow, 'slots' => Definition::slots($workflow->code),
            'activeSlots' => $workflow->activeSlots(auth()->user()),
            'actors' => User::whereIn('id', array_values($workflow->assignments))->pluck('name', 'id'),
        ]);
    }

    public function act(Request $request, ReklameLt10Workflow $workflow, ReklameLt10Service $service)
    {
        $service->act($workflow, $request->user(), $request);

        return redirect()->route('reklame-lt10.show', $workflow)->with('success', 'Tahap pengajuan berhasil diperbarui.');
    }

    public function file(ReklameLt10Workflow $workflow, string $key)
    {
        $user = auth()->user();
        abort_unless($workflow->permohonan && $workflow->canView($user), 403);
        $file = $workflow->files[$key] ?? null;
        foreach (['rpr', 'ipr', 'approval'] as $kind) {
            if ($key === $kind.'_draft') {
                abort_if($user->is_public, 403);
                $file = $workflow->documents[$kind]['draft'] ?? null;
            }
            if ($key === $kind.'_signed') {
                $file = $workflow->documents[$kind]['signed'] ?? null;
            }
        }
        foreach (['pupr', 'bakeuda', 'bakesbangpol', 'dishub'] as $slot) {
            if ($key === $slot.'_review_evidence') {
                abort_if($user->is_public && ! ($workflow->technical[$slot]['review']['submitted'] ?? false), 403);
                $file = $workflow->technical[$slot]['review']['evidence'] ?? null;
            }
            if ($key === $slot.'_evidence') {
                abort_if($user->is_public && ! ($workflow->technical[$slot]['submitted'] ?? false), 403);
                $file = $workflow->technical[$slot]['evidence'] ?? null;
            }
        }
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);

        return Storage::disk('local')->download($file['path'], $file['name'], ['Cache-Control' => 'private, no-store']);
    }
}
