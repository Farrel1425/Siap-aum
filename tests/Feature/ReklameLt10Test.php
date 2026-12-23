<?php

namespace Tests\Feature;

use App\Enums\ReklameLt10Stage as Stage;
use App\Models\JenisIzin;
use App\Models\Permohonan;
use App\Models\ReklameLt10Config;
use App\Models\ReklameLt10Workflow;
use App\Models\Role;
use App\Models\User;
use App\Services\ReklameLt10Definition as Definition;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReklameLt10Test extends TestCase
{
    private User $owner;

    private User $admin;

    private JenisIzin $jenis;

    private array $staff = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Explicit in-memory database: migrate:fresh must never touch dev/production data.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'telescope.storage.database.connection' => 'sqlite',
            'app.force_https' => false, 'recaptcha.enabled' => false, 'app.esign_url' => 'https://tte.test']);
        DB::purge('sqlite');
        $this->artisan('migrate:fresh', ['--database' => 'sqlite', '--force' => true])->assertExitCode(0);
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->owner = $this->makeUser('Public');
        $this->admin = $this->makeUser('Admin');
        foreach (Definition::SLOTS as $slot => $label) {
            $this->staff[$slot] = $this->makeUser('Verifikator');
        }
        $this->jenis = JenisIzin::create(['nama' => 'Reklame Permanen < 10 m²', 'deskripsi' => 'Pengujian alur khusus']);
        ReklameLt10Config::create(['jenis_izin_id' => $this->jenis->id, 'active' => true,
            'assignments' => array_map(fn ($u) => $u->id, $this->staff)]);
    }

    private function makeUser(string $role): User
    {
        $r = Role::firstOrCreate(['nama' => $role]);

        return User::factory()->create(['role_id' => $r->id, 'nik' => '1234567890123456', 'is_filled_data_register' => true]);
    }

    private function upload(string $name = 'berkas.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 1, 'application/pdf');
    }

    private function application(string $kind = 'baru', string $area = '9.5'): array
    {
        $files = [];
        foreach (Definition::initialFiles($kind, $this->jenis->lt10Config()->first()->code) as $key => $label) {
            $files[$key] = $this->upload();
        }

        return ['kind' => $kind, 'nomor_ipr_sebelumnya' => 'IPR/2026/001', 'memohon_untuk' => '0', 'tempat_lahir' => 'Tabanan', 'nama' => 'Pemohon', 'nik' => '12345', 'npwp' => '12345', 'telepon' => '0812345',
            'alamat' => 'Tabanan', 'lokasi' => 'Tabanan', 'materi' => 'Materi', 'luas' => $area, 'sisi' => '1', 'files' => $files];
    }

    private function start(string $kind = 'baru'): ReklameLt10Workflow
    {
        $area = $this->jenis->lt10Config()->first()->code === Definition::GE10 ? '10' : '9.5';
        $this->actingAs($this->owner)->post(route('reklame-lt10.store', $this->jenis), $this->application($kind, $area))->assertRedirect();

        return ReklameLt10Workflow::sole();
    }

    private function action(ReklameLt10Workflow $w, User $user, array $data)
    {
        $w->refresh();

        return $this->actingAs($user)->post(route('reklame-lt10.act', $w), array_merge(['revision' => $w->revision], $data), ['Accept' => 'application/json']);
    }

    private function technicalStage(string $kind = 'baru'): ReklameLt10Workflow
    {
        $w = $this->start($kind);
        $this->action($w, $this->staff['fo'], ['action' => 'approve'])->assertRedirect();
        $this->action($w, $this->staff['bo'], ['action' => 'approve',
            'visit_at' => now()->addHour()->timezone('Asia/Makassar')->format('Y-m-d\TH:i'), 'visit_location' => 'Lokasi lapangan'])->assertRedirect();
        $this->travel(2)->hours();

        return $w->refresh();
    }

    private function decision(string $slot, string $decision = 'approved'): array
    {
        $assessment = array_fill_keys(array_keys(Definition::TECH_FIELDS[$slot]), 'Hasil kajian');
        if ($slot === 'bakeuda') {
            $area = $this->jenis->lt10Config()->first()->code === Definition::GE10 ? '10' : '9.5';
            $assessment = ['ukuran' => $area, 'sisi' => '1', 'kelas_jalan' => 'Strategis', 'jenis_reklame' => Definition::AD_TYPES[0], 'kajian' => 'Layak'];
        }

        return ['slot' => $slot, 'action' => 'decide', 'decision' => $decision, 'note' => 'Alasan keputusan', 'assessment' => $assessment];
    }

    private function completeTechnical(ReklameLt10Workflow $w, bool $reject = false): void
    {
        foreach (['pupr', 'bakeuda', 'bakesbangpol', 'dishub'] as $slot) {
            $this->action($w, $this->staff[$slot], $this->decision($slot, $reject && $slot === 'pupr' ? 'rejected' : 'approved'))->assertRedirect();
        }
        $w->refresh();
    }

    private function prepare(ReklameLt10Workflow $w, string $kind): void
    {
        $this->action($w, $this->staff['jf_'.$kind], ['action' => 'prepare', 'number' => strtoupper($kind).'/2026/001', 'document' => $this->upload('draft.pdf')])->assertRedirect();
    }

    private function sign(ReklameLt10Workflow $w, string $kind): void
    {
        Http::fake(['https://tte.test/*' => Http::response("%PDF-1.4\nSigned document", 200, ['Content-Type' => 'application/pdf'])]);
        $this->action($w, $this->staff['sign_'.$kind], ['action' => 'sign', 'passphrase' => 'not-a-real-secret'])->assertRedirect();
    }

    private function useType(string $code): void
    {
        $this->jenis->lt10Config()->update(['code' => $code, 'assignments' => array_intersect_key(
            array_map(fn ($user) => $user->id, $this->staff), Definition::slots($code)
        )]);
    }

    private function incidentalReview(bool $visit = false, bool $reject = false): ReklameLt10Workflow
    {
        $this->useType(Definition::INSIDENTIL);
        $w = $this->technicalStage();
        $this->assertSame(Stage::TECHNICAL_REVIEW, $w->stage);
        foreach (Definition::technicalSlots($w->code) as $slot) {
            $this->action($w, $this->staff[$slot], [...$this->decision($slot, $reject && $slot === 'pupr' ? 'rejected' : 'approved'),
                'requires_visit' => $visit && $slot === 'pupr'])->assertRedirect();
        }
        return $w->refresh();
    }

    public function test_incidental_without_visit_uses_only_tax_documents_and_completes(): void
    {
        $w = $this->incidentalReview();
        $this->assertSame(Stage::JF_RPR, $w->stage);
        $this->assertNull($w->visit_at);
        $this->assertCount(7, $w->files);
        $this->prepare($w, 'rpr');
        $this->sign($w, 'rpr');
        $this->actingAs($this->owner)->get(route('reklame-lt10.show', $w))->assertOk()->assertDontSee('Bukti pembayaran jaminan biaya bongkar');
        $this->action($w, $this->owner, ['action' => 'submit', 'payment_note' => 'Lengkap', 'files' => [
            'skpd' => $this->upload(), 'bayar_pajak' => $this->upload(),
        ]])->assertRedirect();
        $this->prepare($w, 'ipr');
        $this->sign($w, 'ipr');
        $this->assertSame(Stage::COMPLETED, $w->refresh()->stage);
    }

    public function test_incidental_visit_waits_for_review_then_bo_schedules_and_four_officers_decide(): void
    {
        $w = $this->incidentalReview(true);
        $this->assertSame(Stage::SCHEDULE_VISIT, $w->stage);
        $this->actingAs($this->staff['bo'])->get(route('reklame-lt10.show', $w))->assertOk()->assertSee('Jadwal verifikasi');
        $this->action($w, $this->staff['pupr'], $this->decision('pupr'))->assertForbidden();
        $this->action($w, $this->staff['bo'], ['action' => 'approve'])->assertUnprocessable();
        $this->action($w, $this->staff['bo'], ['action' => 'approve', 'visit_at' => now()->addHour()->timezone('Asia/Makassar')->format('Y-m-d\TH:i'), 'visit_location' => 'Tabanan'])->assertRedirect();
        $this->action($w, $this->staff['pupr'], $this->decision('pupr'))->assertUnprocessable();
        $this->travel(2)->hours();
        foreach (Definition::technicalSlots($w->code) as $slot) {
            $this->assertSame([$slot], $w->refresh()->activeSlots($this->staff[$slot]));
        }
        $this->completeTechnical($w);
        $this->assertSame(Stage::JF_RPR, $w->stage);
        $this->assertTrue($w->technical['pupr']['review']['requires_visit']);
        $this->assertTrue($w->technical['pupr']['submitted']);
    }

    public function test_incidental_rejection_ends_after_signed_rpr_and_review_needs_visit_choice(): void
    {
        $this->useType(Definition::INSIDENTIL);
        $w = $this->technicalStage();
        $this->actingAs($this->staff['pupr'])->get(route('reklame-lt10.show', $w))->assertOk()->assertSee('Perlu verifikasi lapangan?');
        $this->action($w, $this->staff['pupr'], $this->decision('pupr'))->assertUnprocessable()->assertJsonValidationErrors('requires_visit');
        foreach (Definition::technicalSlots($w->code) as $slot) {
            $this->action($w, $this->staff[$slot], [...$this->decision($slot, $slot === 'pupr' ? 'rejected' : 'approved'), 'requires_visit' => false])->assertRedirect();
        }
        $this->assertSame('rejected', $w->refresh()->rpr_decision);
        $this->prepare($w, 'rpr');
        $this->sign($w, 'rpr');
        $this->assertSame(Stage::REJECTED, $w->refresh()->stage);
        $this->assertArrayNotHasKey('ipr', $w->documents);
    }

    public function test_material_change_only_bakesbangpol_reviews_and_issues_one_signed_document(): void
    {
        $this->useType(Definition::MATERIAL);
        $w = $this->technicalStage();
        $this->assertSame(Stage::OPD_TECHNICAL, $w->stage);
        $this->assertCount(4, $w->files);
        $this->actingAs($this->staff['pupr'])->get(route('reklame-lt10.show', $w))->assertForbidden();
        $this->actingAs($this->staff['bakesbangpol'])->get(route('reklame-lt10.show', $w))->assertOk()->assertDontSee('Proses menunggu keempat');
        $this->action($w, $this->staff['bakesbangpol'], $this->decision('bakesbangpol'))->assertRedirect();
        $this->assertSame(Stage::JF_APPROVAL, $w->refresh()->stage);
        $this->actingAs($this->staff['jf_rpr'])->get(route('reklame-lt10.show', $w))->assertOk()->assertSee('Konfirmasi keputusan JF');
        $this->action($w, $this->staff['jf_rpr'], ['action' => 'prepare', 'decision' => 'approved', 'number' => 'MAT/001', 'document' => $this->upload()])->assertRedirect();
        $this->actingAs($this->owner)->get(route('reklame-lt10.file', [$w, 'approval_draft']))->assertForbidden();
        $this->sign($w, 'rpr');
        $this->assertSame(Stage::COMPLETED_APPROVAL, $w->refresh()->stage);
        $this->assertSame(['approval'], array_keys($w->documents));
        $this->actingAs($this->owner)->get(route('reklame-lt10.file', [$w, 'approval_signed']))->assertOk();
        $this->get(route('reklame-lt10.show', $w))->assertOk()->assertSee('Persetujuan Materi Terbit');
    }

    public function test_material_rejection_cannot_be_overridden_as_approval(): void
    {
        $this->useType(Definition::MATERIAL);
        $w = $this->technicalStage();
        $this->action($w, $this->staff['bakesbangpol'], $this->decision('bakesbangpol', 'rejected'))->assertRedirect();
        $this->action($w, $this->staff['jf_rpr'], ['action' => 'prepare', 'decision' => 'approved', 'number' => 'MAT/001', 'document' => $this->upload()])->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->action($w, $this->staff['jf_rpr'], ['action' => 'prepare', 'decision' => 'rejected', 'note' => 'Materi tidak sesuai', 'number' => 'MAT/001', 'document' => $this->upload()])->assertRedirect();
        $this->sign($w, 'rpr');
        $this->assertSame(Stage::REJECTED, $w->refresh()->stage);
        $this->assertSame('ditolak', $w->permohonan->fresh()->status);
    }

    public function test_new_type_seeders_preserve_existing_configs_and_material_has_only_five_officers(): void
    {
        $before = $this->jenis->lt10Config()->first()->toArray();
        $this->seed(\Database\Seeders\ReklameInsidentilMateriSeeder::class);
        $material = ReklameLt10Config::where('code', Definition::MATERIAL)->sole();
        $incidental = ReklameLt10Config::where('code', Definition::INSIDENTIL)->sole();
        $this->assertCount(5, $material->assignments);
        $this->assertCount(10, $incidental->assignments);
        $this->assertFalse($material->active);
        $this->assertSame($before, $this->jenis->lt10Config()->first()->toArray());
        $material->update(['active' => true]);
        $this->seed(\Database\Seeders\ReklameInsidentilMateriSeeder::class);
        $this->assertTrue($material->fresh()->active);
        $this->assertSame(3, ReklameLt10Config::count());
    }

    public function test_material_config_needs_only_its_five_officers_and_only_they_get_tasks(): void
    {
        $this->useType(Definition::MATERIAL);
        $category = DB::table('kategori_izins')->insertGetId(['nama' => 'Test', 'created_at' => now(), 'updated_at' => now()]);
        $sector = DB::table('sektor_izins')->insertGetId(['nama' => 'Test', 'kategori_izin_id' => $category, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->admin)->get(route('reklame-lt10.config', ['jenis' => $this->jenis->id]))->assertOk()->assertSee('JF Persetujuan Materi');
        $mapping = array_intersect_key(array_map(fn ($user) => $user->id, $this->staff), Definition::slots(Definition::MATERIAL));
        $this->postJson(route('reklame-lt10.config.save'), ['jenis_izin_id' => $this->jenis->id, 'sektor_izin_id' => $sector,
            'active' => 1, 'assignments' => $mapping])->assertRedirect();
        $this->assertCount(5, $this->jenis->lt10Config()->first()->assignments);
        $w = $this->technicalStage();
        foreach (['bakesbangpol' => 1, 'pupr' => 0, 'jf_rpr' => 0] as $slot => $count) {
            $this->actingAs($this->staff[$slot])->getJson(route('verifikator.verifikasi.table', ['draw' => 1, 'start' => 0, 'length' => 10]),
                ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonPath('recordsFiltered', $count);
        }
    }

    public function test_applicant_fills_data_before_uploading_for_both_permit_types(): void
    {
        foreach (array_keys(Definition::TYPES) as $code) {
            $this->jenis->lt10Config()->update(['code' => $code]);
            $application = $this->application('baru', $code === Definition::GE10 ? '10' : '9.5');
            $files = $application['files'];
            unset($application['files']);
            $this->actingAs($this->owner)->get(route('reklame-lt10.create', $this->jenis))->assertOk()
                ->assertSee('Data Diri Pemohon')->assertSee('Data Detail Permohonan')->assertDontSee('type="file"', false);
            $before = Permohonan::count();
            $response = $this->post(route('reklame-lt10.data.save', $this->jenis), $application)->assertRedirect();
            $url = $response->headers->get('Location');
            $draft = basename($url);
            $this->assertSame($before, Permohonan::count());
            $this->get($url)->assertOk()->assertSee('Upload Berkas Permohonan')->assertSee('Pemohon');
            $this->get(route('reklame-lt10.create', ['jenis' => $this->jenis, 'draft' => $draft]))->assertOk()->assertSee('value="Pemohon"', false);
            $this->postJson(route('reklame-lt10.upload.submit', [$this->jenis, $draft]), [])->assertUnprocessable();
            $this->assertSame($before, Permohonan::count());
            $this->post(route('reklame-lt10.upload.submit', [$this->jenis, $draft]), ['files' => $files, 'nama' => 'Tidak boleh mengganti data'])
                ->assertRedirect()->assertSessionMissing('reklame_drafts.'.$draft);
            $w = ReklameLt10Workflow::latest('id')->first();
            $this->assertSame(Stage::FO, $w->stage);
            $this->assertSame('Pemohon', $w->permohonan->nama);
            $this->assertSame('Tabanan', $w->permohonan->tempat_lahir);
            $this->get($url)->assertNotFound();
        }
    }

    public function test_special_permits_can_be_enabled_together_and_do_not_convert_ordinary_permits(): void
    {
        $this->seed(\Database\Seeders\ReklameGe10Seeder::class);
        $second = ReklameLt10Config::where('code', Definition::GE10)->sole();
        $ordinary = JenisIzin::create(['nama' => 'IZIN TOKO OBAT', 'deskripsi' => 'Izin biasa']);
        $category = DB::table('kategori_izins')->insertGetId(['nama' => 'Test', 'created_at' => now(), 'updated_at' => now()]);
        $sector = DB::table('sektor_izins')->insertGetId(['nama' => 'Test', 'kategori_izin_id' => $category, 'created_at' => now(), 'updated_at' => now()]);
        $mapping = array_map(fn ($user) => $user->id, $this->staff);
        foreach ([$this->jenis->id, $second->jenis_izin_id] as $id) {
            $this->actingAs($this->admin)->postJson(route('reklame-lt10.config.save'), ['jenis_izin_id' => $id,
                'sektor_izin_id' => $sector, 'active' => 1, 'assignments' => $mapping])->assertRedirect(route('admin.master-data.jenis-izin.show', $id));
        }
        $this->assertTrue($this->jenis->lt10Config()->first()->active);
        $this->assertTrue($second->fresh()->active);
        $this->postJson(route('reklame-lt10.config.save'), ['jenis_izin_id' => $this->jenis->id,
            'sektor_izin_id' => $sector, 'active' => 0, 'assignments' => $mapping])->assertRedirect();
        $this->assertTrue($second->fresh()->active);
        $this->postJson(route('reklame-lt10.config.save'), ['jenis_izin_id' => $ordinary->id,
            'sektor_izin_id' => $sector, 'active' => 1, 'assignments' => $mapping])->assertUnprocessable()->assertJsonValidationErrors('jenis_izin_id');
        $this->assertNull($ordinary->fresh()->lt10Config);
        $this->get(route('reklame-lt10.config', ['jenis' => $ordinary->id]))->assertNotFound();
        $this->withSession(['_old_input' => ['jenis_izin_id' => $this->jenis->id, 'active' => '0', 'nama' => 'STALE INPUT']])
            ->get(route('reklame-lt10.config', ['jenis' => $second->jenis_izin_id]))->assertOk()
            ->assertViewHas('reklameConfig', fn ($selected) => $selected->id === $second->id)
            ->assertSee('value="'.$second->jenisIzin->nama.'"', false)->assertDontSee('value="STALE INPUT"', false)
            ->assertViewIs('pages.admin.master-data.jenis-izin.show')->assertSee('Syarat Form Detail Pemohon');
    }

    public function test_four_special_types_use_the_standard_master_page_and_update_route(): void
    {
        $this->seed(\Database\Seeders\ReklameGe10Seeder::class);
        $this->seed(\Database\Seeders\ReklameInsidentilMateriSeeder::class);
        $category = DB::table('kategori_izins')->insertGetId(['nama' => 'Test', 'created_at' => now(), 'updated_at' => now()]);
        $sector = DB::table('sektor_izins')->insertGetId(['nama' => 'Test', 'kategori_izin_id' => $category, 'created_at' => now(), 'updated_at' => now()]);
        foreach (ReklameLt10Config::with('jenisIzin')->get() as $config) {
            $this->actingAs($this->admin)->get(route('admin.master-data.jenis-izin.show', $config->jenis_izin_id))
                ->assertOk()->assertViewIs('pages.admin.master-data.jenis-izin.show')
                ->assertSee('Masukkan deskripsi syarat ijin')->assertSee('Syarat Form Detail Pemohon')
                ->assertSee('Syarat Upload Berkas Pemohon')->assertSee('Alur Verifikator')
                ->assertSee('+ Tambah Verifikator')->assertSee('id="alur-verifikator-table"', false)
                ->assertSee('name="alur_editor"', false)
                ->assertDontSee('Buat Jenis Izin Khusus Baru');
            $rows = [];
            foreach ($config->assignments as $slot => $id) {
                $rows[] = ['id' => $id, 'jenis_verifikator' => $slot];
            }
            $this->put(route('admin.master-data.jenis-izin.update', $config->jenis_izin_id), [
                'nama' => $config->jenisIzin->nama, 'deskripsi' => 'Deskripsi diperbarui',
                'sektor_izin_id' => $sector, 'active' => 1, 'alur_editor' => 1, 'alur_verifikator' => $rows,
            ])->assertRedirect(route('admin.master-data.jenis-izin.show', $config->jenis_izin_id));
            $this->assertSame('Deskripsi diperbarui', $config->jenisIzin->fresh()->deskripsi);
        }
        $this->assertSame(4, ReklameLt10Config::where('active', true)->count());
        $ordinary = JenisIzin::create(['nama' => 'IZIN TOKO OBAT', 'deskripsi' => 'Izin biasa']);
        $this->get(route('admin.master-data.jenis-izin.show', $ordinary))->assertOk()->assertViewIs('pages.admin.master-data.jenis-izin.show')
            ->assertSee('+ Tambah Verifikator');
    }

    public function test_reklame_flow_editor_can_replace_an_officer_and_rejects_missing_or_duplicate_tasks(): void
    {
        $category = DB::table('kategori_izins')->insertGetId(['nama' => 'Test', 'created_at' => now(), 'updated_at' => now()]);
        $sector = DB::table('sektor_izins')->insertGetId(['nama' => 'Test', 'kategori_izin_id' => $category, 'created_at' => now(), 'updated_at' => now()]);
        $newOfficer = $this->makeUser('Verifikator');
        $rows = [];
        foreach ($this->staff as $slot => $user) {
            $rows[] = ['id' => $slot === 'bo' ? $newOfficer->id : $user->id, 'jenis_verifikator' => $slot];
        }
        $payload = ['alur_editor' => 1, 'alur_verifikator' => $rows, 'active' => 1, 'sektor_izin_id' => $sector];
        $url = route('admin.master-data.jenis-izin.update', $this->jenis);
        $this->actingAs($this->admin)->putJson($url, $payload)->assertRedirect();
        $this->assertSame($newOfficer->id, $this->jenis->lt10Config()->first()->assignments['bo']);
        $before = $this->jenis->lt10Config()->first()->assignments;
        $missing = $rows;
        array_shift($missing);
        $this->putJson($url, [...$payload, 'alur_verifikator' => $missing])->assertUnprocessable()->assertJsonValidationErrors('assignments.fo');
        $this->putJson($url, [...$payload, 'alur_verifikator' => [...$rows, $rows[0]]])->assertUnprocessable();
        $this->putJson($url, [...$payload, 'alur_verifikator' => []])->assertUnprocessable();
        $this->assertSame($before, $this->jenis->lt10Config()->first()->assignments);
    }

    public function test_each_permit_uploads_files_individually_and_submits_saved_files(): void
    {
        foreach (array_keys(Definition::TYPES) as $code) {
            $this->useType($code);
            $data = $this->application('baru', $code === Definition::GE10 ? '10' : '9.5');
            unset($data['files']);
            $response = $this->actingAs($this->owner)->post(route('reklame-lt10.data.save', $this->jenis), $data)->assertRedirect();
            $draft = basename($response->headers->get('Location'));
            $uploadUrl = route('reklame-lt10.upload.file', [$this->jenis, $draft]);
            $this->get(route('reklame-lt10.upload', [$this->jenis, $draft]))->assertOk()->assertSee('Unggah File');
            foreach (Definition::initialFiles('baru', $code) as $key => $label) {
                $this->postJson($uploadUrl, ['berkas_key' => 'berkas_'.$key, 'berkas' => $this->upload($key.'.pdf')])->assertOk()->assertJsonPath('success', true);
            }
            $this->get(route('reklame-lt10.upload', [$this->jenis, $draft]))->assertOk()->assertSee('identitas.pdf')->assertSee('Lihat File');
            $this->get(route('reklame-lt10.upload.preview', [$this->jenis, $draft, 'identitas']))->assertOk();
            $saved = session('reklame_drafts.'.$draft.'.files');
            $this->post(route('reklame-lt10.upload.submit', [$this->jenis, $draft]))->assertRedirect();
            $w = ReklameLt10Workflow::latest('id')->first();
            $this->assertSame($saved, $w->files);
            foreach ($saved as $file) {
                Storage::disk('local')->assertExists($file['path']);
            }
            $this->get(route('reklame-lt10.file', [$w, 'identitas']))->assertOk();
        }
    }

    public function test_uploaded_draft_file_can_be_replaced_and_survives_editing_applicant_data(): void
    {
        $data = $this->application();
        unset($data['files']);
        $response = $this->actingAs($this->owner)->post(route('reklame-lt10.data.save', $this->jenis), $data)->assertRedirect();
        $draft = basename($response->headers->get('Location'));
        $url = route('reklame-lt10.upload.file', [$this->jenis, $draft]);
        $this->postJson($url, ['berkas_key' => 'berkas_identitas', 'berkas' => $this->upload('lama.pdf')])->assertOk();
        $oldPath = session('reklame_drafts.'.$draft.'.files.identitas.path');
        $this->postJson($url, ['berkas_key' => 'berkas_identitas', 'berkas' => UploadedFile::fake()->create('salah.txt', 1, 'text/plain')])->assertUnprocessable();
        $this->assertSame('lama.pdf', session('reklame_drafts.'.$draft.'.files.identitas.name'));
        $this->postJson($url, ['berkas_key' => 'berkas_identitas', 'berkas' => $this->upload('baru.pdf')])->assertOk();
        Storage::disk('local')->assertMissing($oldPath);
        $this->post(route('reklame-lt10.data.save', $this->jenis), [...$data, 'draft' => $draft, 'nama' => 'Nama diubah'])->assertRedirect();
        $this->assertSame('baru.pdf', session('reklame_drafts.'.$draft.'.files.identitas.name'));
        $other = $this->makeUser('Public');
        $this->actingAs($other)->get(route('reklame-lt10.upload.preview', [$this->jenis, $draft, 'identitas']))->assertNotFound();
        $this->postJson($url, ['berkas_key' => 'berkas_identitas', 'berkas' => $this->upload()])->assertNotFound();
    }

    public function test_draft_is_private_and_representatives_must_upload_power_of_attorney(): void
    {
        $data = $this->application();
        $files = $data['files'];
        unset($data['files']);
        $data['memohon_untuk'] = '1';
        $response = $this->actingAs($this->owner)->post(route('reklame-lt10.data.save', $this->jenis), $data)->assertRedirect();
        $url = $response->headers->get('Location');
        $draft = basename($url);
        $other = $this->makeUser('Public');
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->post(route('reklame-lt10.upload.submit', [$this->jenis, $draft]), ['files' => $files])->assertNotFound();
        $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('Surat Kuasa');
        $this->postJson(route('reklame-lt10.upload.submit', [$this->jenis, $draft]), ['files' => $files])
            ->assertUnprocessable()->assertJsonValidationErrors('files.surat_kuasa');
        $files['surat_kuasa'] = $this->upload('kuasa.pdf');
        $this->post(route('reklame-lt10.upload.submit', [$this->jenis, $draft]), ['files' => $files])->assertRedirect();
        $w = ReklameLt10Workflow::sole();
        $this->assertSame('kuasa.pdf', $w->files['surat_kuasa']['name']);
        $this->actingAs($other)->get(route('reklame-lt10.file', [$w, 'surat_kuasa']))->assertForbidden();
    }

    public function test_four_technical_officers_share_the_existing_verification_queue(): void
    {
        $w = $this->technicalStage();
        $queue = fn (User $user) => $this->actingAs($user)->getJson(route('verifikator.verifikasi.table', [
            'draw' => 1, 'start' => 0, 'length' => 10,
        ]), ['X-Requested-With' => 'XMLHttpRequest']);
        foreach (['pupr', 'bakeuda', 'bakesbangpol', 'dishub'] as $slot) {
            $queue($this->staff[$slot])->assertOk()->assertJsonPath('recordsFiltered', 1)
                ->assertJsonPath('data.0.nomor_registrasi', $w->permohonan->nomor_registrasi);
        }
        $queue($this->staff['jf_rpr'])->assertOk()->assertJsonPath('recordsFiltered', 0);
        $this->action($w, $this->staff['pupr'], $this->decision('pupr'))->assertRedirect();
        $queue($this->staff['pupr'])->assertJsonPath('recordsFiltered', 0);
        $queue($this->staff['dishub'])->assertJsonPath('recordsFiltered', 1);
        $this->assertSame(Stage::TECHNICAL, $w->refresh()->stage);
        $this->actingAs($this->staff['pupr'])->getJson(route('verifikator.permohonan.table', [
            'draw' => 1, 'start' => 0, 'length' => 10,
        ]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->get(route('verifikator.verifikasi.show', $w->permohonan))->assertRedirect(route('reklame-lt10.show', $w));
        $this->actingAs($this->admin)->get(route('admin.master-data.jenis-izin.show', $this->jenis))
            ->assertOk()->assertViewIs('pages.admin.master-data.jenis-izin.show');
        $this->get(route('reklame-lt10.config', ['jenis' => $this->jenis->id]))->assertOk()
            ->assertDontSee('Pengaturan Alur Reklame')->assertSee('Simpan Jenis Ijin');
    }

    public function test_dedicated_officer_seeder_is_repeatable_without_resetting_passwords(): void
    {
        $this->jenis->update(['nama' => 'Izin Reklame Permanen Ukuran < 10 m²']);
        $this->jenis->lt10Config->update(['assignments' => [], 'active' => false]);
        $this->seed(\Database\Seeders\ReklameLt10VerifikatorSeeder::class);
        $accounts = User::where('email', 'like', 'reklame.%@example.test')->get();
        $this->assertCount(10, $accounts);
        $this->assertCount(10, array_unique($this->jenis->lt10Config->fresh()->assignments));
        $this->assertFalse($this->jenis->lt10Config->fresh()->active);
        foreach ($accounts as $account) {
            $this->assertTrue($account->is_verifikator);
        }
        $hashes = $accounts->pluck('password', 'id')->all();
        $this->seed(\Database\Seeders\ReklameLt10VerifikatorSeeder::class);
        $this->assertSame($hashes, User::whereIn('id', $accounts->modelKeys())->get()->pluck('password', 'id')->all());
    }

    public function test_second_type_accepts_ten_and_requires_pbg_upfront_only_on_renewal(): void
    {
        $this->jenis->lt10Config()->update(['code' => Definition::GE10]);
        $this->actingAs($this->owner)->postJson(route('reklame-lt10.store', $this->jenis), $this->application('baru', '9.99'))
            ->assertUnprocessable()->assertJsonValidationErrors('luas');
        $renewal = $this->application('perpanjangan', '20');
        unset($renewal['files']['pbg_slf']);
        $this->postJson(route('reklame-lt10.store', $this->jenis), $renewal)
            ->assertUnprocessable()->assertJsonValidationErrors('files.pbg_slf');
        $this->get(route('reklame-lt10.create', $this->jenis))->assertOk()->assertSee('10 m² atau lebih')->assertSee('min="10"', false);
        $w = $this->start();
        $this->assertSame(Definition::GE10, $w->code);
        $this->assertStringStartsWith('RPGE10/', $w->permohonan->nomor_registrasi);
        $this->assertArrayNotHasKey('pbg_slf', $w->files);
        $this->assertCount(7, $w->files);
    }

    public function test_second_type_requires_environmental_approval_and_pbg_after_rpr(): void
    {
        $this->jenis->lt10Config()->update(['code' => Definition::GE10]);
        $w = $this->technicalStage();
        $this->action($w, $this->staff['bakeuda'], array_replace_recursive($this->decision('bakeuda'), ['assessment' => ['ukuran' => '9.99']]))
            ->assertUnprocessable()->assertJsonValidationErrors('assessment.ukuran');
        $this->completeTechnical($w);
        $this->prepare($w, 'rpr');
        $this->sign($w, 'rpr');
        $this->actingAs($this->owner)->get(route('reklame-lt10.show', $w))->assertOk()->assertSee('Persetujuan lingkungan')->assertSee('PBG / SLF');
        $files = [];
        foreach (Definition::PAYMENT_FILES as $key => $label) {
            $files[$key] = $this->upload();
        }
        // Changing the master later must not change requirements of this application.
        $this->jenis->lt10Config()->update(['code' => Definition::LT10]);
        $this->action($w, $this->owner, ['action' => 'submit', 'payment_note' => 'Lengkap', 'files' => $files])
            ->assertUnprocessable()->assertJsonValidationErrors(['files.persetujuan_lingkungan', 'files.pbg_slf']);
        $this->assertSame(Stage::PAYMENT, $w->refresh()->stage);
        foreach (Definition::paymentFiles(Definition::GE10) as $key => $label) {
            $files[$key] = $this->upload();
        }
        $this->action($w, $this->owner, ['action' => 'submit', 'payment_note' => 'Lengkap', 'files' => $files])->assertRedirect();
        $this->prepare($w, 'ipr');
        $this->sign($w, 'ipr');
        $this->assertSame(Stage::COMPLETED, $w->refresh()->stage);
        $this->actingAs($this->owner)->get(route('reklame-lt10.file', [$w, 'ipr_signed']))->assertOk();
    }

    public function test_second_type_rejection_still_waits_for_all_four_technical_decisions(): void
    {
        $this->jenis->lt10Config()->update(['code' => Definition::GE10]);
        $this->test_one_rejection_waits_for_all_four_and_ends_after_signed_rejection();
    }

    public function test_second_type_seeder_preserves_first_configuration_and_is_repeatable(): void
    {
        $category = DB::table('kategori_izins')->insertGetId(['nama' => 'Reklame test', 'created_at' => now(), 'updated_at' => now()]);
        $sector = DB::table('sektor_izins')->insertGetId(['nama' => 'Reklame test', 'kategori_izin_id' => $category, 'created_at' => now(), 'updated_at' => now()]);
        $this->jenis->forceFill(['kategori_izin_id' => $category, 'sektor_izin_id' => $sector])->save();
        $firstConfig = $this->jenis->lt10Config()->first()->toArray();
        $this->seed(\Database\Seeders\ReklameGe10Seeder::class);
        $second = ReklameLt10Config::where('code', Definition::GE10)->sole();
        $this->assertFalse($second->active);
        $this->assertSame($category, $second->jenisIzin->kategori_izin_id);
        $this->assertSame($sector, $second->jenisIzin->sektor_izin_id);
        $this->assertSame($firstConfig['assignments'], $second->assignments);
        $this->assertSame($firstConfig, $this->jenis->lt10Config()->first()->toArray());
        $second->update(['active' => true]);
        $this->seed(\Database\Seeders\ReklameGe10Seeder::class);
        $this->assertTrue($second->fresh()->active);
        $this->assertSame(2, ReklameLt10Config::count());
        $this->actingAs($this->owner)->getJson(route('public.permohonan.jenis-izin-table', ['draw' => 1, 'start' => 0, 'length' => 100]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonFragment(['nama' => $second->jenisIzin->nama, 'can_apply' => true]);
    }

    public function test_second_type_renewal_keeps_the_initial_pbg_for_the_payment_stage(): void
    {
        $this->jenis->lt10Config()->update(['code' => Definition::GE10]);
        $w = $this->technicalStage('perpanjangan');
        $this->assertCount(10, $w->files);
        $pbg = $w->files['pbg_slf'];
        $this->completeTechnical($w);
        $this->prepare($w, 'rpr');
        $this->sign($w, 'rpr');
        $files = [];
        foreach (Definition::paymentFiles(Definition::GE10) as $key => $label) {
            if ($key !== 'pbg_slf') {
                $files[$key] = $this->upload();
            }
        }
        $this->action($w, $this->owner, ['action' => 'submit', 'files' => $files, 'payment_note' => 'Dokumen perpanjangan lengkap'])->assertRedirect();
        $this->assertSame(Stage::JF_IPR, $w->refresh()->stage);
        $this->assertSame($pbg, $w->files['pbg_slf']);
    }

    public function test_happy_path_has_two_signed_documents_and_private_downloads(): void
    {
        $w = $this->technicalStage();
        $this->completeTechnical($w);
        $this->assertSame('approved', $w->rpr_decision);
        $this->prepare($w, 'rpr');
        $this->actingAs($this->owner)->get(route('reklame-lt10.file', [$w, 'rpr_draft']))->assertForbidden();
        $this->sign($w, 'rpr');
        $this->assertSame(Stage::PAYMENT, $w->refresh()->stage);
        $this->actingAs($this->owner)->get(route('reklame-lt10.file', [$w, 'rpr_signed']))->assertOk();
        $files = [];
        foreach (Definition::PAYMENT_FILES as $key => $label) {
            $files[$key] = $this->upload();
        }
        $this->action($w, $this->owner, ['action' => 'submit', 'files' => $files, 'payment_note' => 'Pembayaran lengkap'])->assertRedirect();
        $this->prepare($w, 'ipr');
        $this->sign($w, 'ipr');
        $this->assertSame(Stage::COMPLETED, $w->refresh()->stage);
        $this->assertSame('selesai', $w->permohonan->fresh()->status);
        $this->assertNotSame($w->documents['rpr']['signed']['path'], $w->documents['ipr']['signed']['path']);
        $other = $this->makeUser('Public');
        $this->actingAs($other)->get(route('reklame-lt10.file', [$w, 'ipr_signed']))->assertForbidden();
        $this->actingAs($this->owner)->get(route('reklame-lt10.show', $w))->assertOk()->assertSee('IPR Terbit');
    }

    public function test_one_rejection_waits_for_all_four_and_ends_after_signed_rejection(): void
    {
        $w = $this->technicalStage();
        $this->action($w, $this->staff['pupr'], $this->decision('pupr', 'rejected'))->assertRedirect();
        $this->assertSame(Stage::TECHNICAL, $w->refresh()->stage);
        $this->assertNull($w->rpr_decision);
        $this->action($w, $this->staff['pupr'], $this->decision('pupr'))->assertForbidden();
        foreach (['bakeuda', 'bakesbangpol', 'dishub'] as $slot) {
            $this->action($w, $this->staff[$slot], $this->decision($slot))->assertRedirect();
        }
        $this->assertSame('rejected', $w->refresh()->rpr_decision);
        $this->prepare($w, 'rpr');
        $this->sign($w, 'rpr');
        $this->assertSame(Stage::REJECTED, $w->refresh()->stage);
        $this->assertSame('ditolak', $w->permohonan->fresh()->status);
        $this->assertSame(0, Permohonan::where('status', 'selesai')->count());
        $this->action($w, $this->owner, ['action' => 'submit'])->assertForbidden();
        $this->assertArrayNotHasKey('ipr', $w->documents);
    }

    public function test_ten_square_metres_and_missing_renewal_files_are_rejected(): void
    {
        $this->actingAs($this->owner)->post(route('reklame-lt10.store', $this->jenis), $this->application('baru', '10'), ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('luas');
        $data = $this->application('perpanjangan');
        unset($data['files']['ipr_sebelumnya']);
        $this->post(route('reklame-lt10.store', $this->jenis), $data, ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('files.ipr_sebelumnya');
        $this->assertSame(0, Permohonan::count());
    }

    public function test_auth_turns_snapshot_and_legacy_bypass_are_enforced(): void
    {
        $this->get(route('reklame-lt10.index'))->assertRedirect(route('login.index'));
        $w = $this->start();
        $this->action($w, $this->staff['bo'], ['action' => 'approve'])->assertForbidden();
        $this->action($w, $this->admin, ['action' => 'approve'])->assertForbidden();
        $other = $this->makeUser('Public');
        $this->actingAs($other)->get(route('reklame-lt10.show', $w))->assertForbidden();
        $this->actingAs($other)->get(route('reklame-lt10.index'))->assertDontSee($w->permohonan->nomor_registrasi);
        $this->actingAs($this->owner)->post(route('public.permohonan.submit-berkas', $w->permohonan), [], ['Accept' => 'application/json'])->assertStatus(409);
        ReklameLt10Config::where('jenis_izin_id', $this->jenis->id)->update(['active' => false, 'assignments' => array_map(fn ($u) => $u->id, array_fill_keys(array_keys(Definition::SLOTS), $this->staff['bo']))]);
        $this->assertSame($this->staff['fo']->id, $w->refresh()->assignments['fo']);
        $this->action($w, $this->staff['fo'], ['action' => 'approve'])->assertRedirect();
    }

    public function test_revision_returns_to_the_same_reviewer_without_recreating_application(): void
    {
        $w = $this->start();
        $this->action($w, $this->staff['fo'], ['action' => 'revise', 'note' => 'Gambar kurang jelas'])->assertRedirect();
        $this->assertSame(Stage::REVISION_INITIAL, $w->refresh()->stage);
        $oldFile = $w->files['identitas'];
        $this->action($w, $this->owner, ['action' => 'submit', 'files' => ['materi' => $this->upload('materi-baru.pdf')]])->assertRedirect();
        $this->assertSame(Stage::FO, $w->refresh()->stage);
        $this->assertSame($oldFile, $w->files['identitas']);
        $this->assertSame('materi-baru.pdf', $w->files['materi']['name']);
        $this->assertSame(1, Permohonan::count());
    }

    public function test_stale_submission_cannot_repeat_an_action(): void
    {
        $w = $this->technicalStage();
        $stale = $w->revision;
        $this->action($w, $this->staff['pupr'], $this->decision('pupr'))->assertRedirect();
        $this->actingAs($this->staff['bakeuda'])->post(route('reklame-lt10.act', $w), ['revision' => $stale] + $this->decision('bakeuda'), ['Accept' => 'application/json'])->assertStatus(409);
        $this->assertCount(1, $w->refresh()->technical);
    }

    public function test_tte_failure_keeps_stage_and_does_not_leak_passphrase_to_history(): void
    {
        $w = $this->technicalStage();
        $this->completeTechnical($w);
        $this->prepare($w, 'rpr');
        Http::fake(['https://tte.test/*' => Http::response(['error' => 'invalid'], 400)]);
        $this->action($w, $this->staff['sign_rpr'], ['action' => 'sign', 'passphrase' => 'secret-test'])->assertUnprocessable();
        $this->assertSame(Stage::SIGN_RPR, $w->refresh()->stage);
        $this->assertStringNotContainsString('secret-test', json_encode($w->history));
        $this->assertArrayNotHasKey('signed', $w->documents['rpr']);
    }

    public function test_config_needs_separate_document_officers_and_special_selection_redirects(): void
    {
        $category = DB::table('kategori_izins')->insertGetId(['nama' => 'Kategori', 'created_at' => now(), 'updated_at' => now()]);
        $sector = DB::table('sektor_izins')->insertGetId(['nama' => 'Sektor', 'kategori_izin_id' => $category, 'created_at' => now(), 'updated_at' => now()]);
        $mapping = array_map(fn ($u) => $u->id, $this->staff);
        $mapping['jf_ipr'] = $mapping['jf_rpr'];
        $this->actingAs($this->admin)->postJson(route('reklame-lt10.config.save'), ['jenis_izin_id' => $this->jenis->id, 'sektor_izin_id' => $sector, 'active' => 1, 'assignments' => $mapping])->assertUnprocessable()->assertJsonValidationErrors('assignments');
        $mapping['jf_ipr'] = $this->staff['jf_ipr']->id;
        $this->postJson(route('reklame-lt10.config.save'), ['jenis_izin_id' => $this->jenis->id, 'sektor_izin_id' => $sector, 'active' => 1, 'assignments' => $mapping])->assertRedirect();
        $this->assertSame($category, $this->jenis->fresh()->kategori_izin_id);
        $this->actingAs($this->owner)->get(route('public.permohonan.create-permohonan', $this->jenis))->assertRedirect(route('reklame-lt10.create', $this->jenis));
        $this->get(route('reklame-lt10.create', $this->jenis))->assertOk()->assertSee('Data Diri Pemohon')->assertSee('Simpan dan Lanjut Upload Berkas');
        $this->actingAs($this->admin)->get(route('reklame-lt10.config'))->assertOk();
        $this->actingAs($this->owner)->get(route('reklame-lt10.config'))->assertRedirect();
    }

    public function test_payment_revision_keeps_rpr_and_incomplete_payment_cannot_advance(): void
    {
        $w = $this->technicalStage();
        $this->completeTechnical($w);
        $this->prepare($w, 'rpr');
        $this->sign($w, 'rpr');
        $rpr = $w->refresh()->documents['rpr'];
        $this->action($w, $this->owner, ['action' => 'submit', 'payment_note' => 'Belum lengkap'])->assertUnprocessable();
        $files = [];
        foreach (Definition::PAYMENT_FILES as $key => $label) {
            $files[$key] = $this->upload();
        }
        $this->action($w, $this->owner, ['action' => 'submit', 'files' => $files, 'payment_note' => 'Lengkap'])->assertRedirect();
        $this->action($w, $this->staff['jf_ipr'], ['action' => 'revise', 'note' => 'SKPD salah'])->assertRedirect();
        $this->action($w, $this->owner, ['action' => 'submit', 'files' => ['skpd' => $this->upload('skpd-benar.pdf')], 'payment_note' => 'Diperbaiki'])->assertRedirect();
        $this->assertSame(Stage::JF_IPR, $w->refresh()->stage);
        $this->assertSame($rpr, $w->documents['rpr']);
        $this->assertSame('skpd-benar.pdf', $w->files['skpd']['name']);
    }

    public function test_new_special_type_is_listed_but_cannot_be_requested_until_active(): void
    {
        $category = DB::table('kategori_izins')->insertGetId(['nama' => 'Kategori test', 'created_at' => now(), 'updated_at' => now()]);
        $sector = DB::table('sektor_izins')->insertGetId(['nama' => 'Sektor test', 'kategori_izin_id' => $category, 'created_at' => now(), 'updated_at' => now()]);
        $legacy = JenisIzin::create(['nama' => 'Izin Reklame Umum', 'deskripsi' => 'Alur lama']);
        $this->actingAs($this->admin)->post(route('reklame-lt10.config.create-type'), ['nama' => 'Izin Khusus Baru', 'sektor_izin_id' => $sector])->assertRedirect();
        $new = JenisIzin::where('nama', 'Izin Khusus Baru')->sole();
        $this->assertFalse($new->lt10Config->active);
        $this->assertSame($category, $new->kategori_izin_id);
        $this->assertSame($legacy->id, JenisIzin::reklame()->sole()->id);
        $this->actingAs($this->owner)->getJson(route('public.permohonan.jenis-izin-table', ['draw' => 1, 'start' => 0, 'length' => 100]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonFragment([
            'id' => $new->id, 'nama' => $new->nama, 'can_apply' => false, 'is_special' => true,
            'deskripsi' => $new->deskripsi, 'apply_url' => route('reklame-lt10.create', $new),
        ]);
        $this->get(route('reklame-lt10.create', $new))->assertStatus(409);
    }

    public function test_technical_drafts_are_not_final_and_applicant_cannot_submit_a_decision(): void
    {
        $w = $this->technicalStage();
        $data = $this->decision('pupr');
        $data['action'] = 'draft';
        $data['note'] = 'DRAFT-SECRET-REASON';
        $this->action($w, $this->staff['pupr'], $data)->assertRedirect();
        $this->assertFalse($w->refresh()->technical['pupr']['submitted']);
        $this->actingAs($this->owner)->get(route('reklame-lt10.show', $w))->assertOk()->assertDontSee('DRAFT-SECRET-REASON');
        $this->action($w, $this->owner, $this->decision('pupr'))->assertForbidden();
        $this->action($w, $this->staff['pupr'], $this->decision('pupr'))->assertRedirect();
    }

    public function test_legacy_expiry_does_not_change_special_workflows(): void
    {
        $w = $this->start();
        $this->action($w, $this->staff['fo'], ['action' => 'revise', 'note' => 'Perbaikan'])->assertRedirect();
        DB::table('permohonans')->where('id', $w->permohonan_id)->update(['updated_at' => now()->subMonths(4)]);
        $legacy = Permohonan::create(['user_id' => $this->owner->id, 'jenis_izin_id' => $this->jenis->id,
            'nama_jenis_izin' => 'Pengajuan lama', 'deskripsi_jenis_izin' => '', 'status' => 'revisi']);
        DB::table('permohonans')->where('id', $legacy->id)->update(['updated_at' => now()->subMonths(4)]);
        app(\App\Jobs\UpdatePermohonanRevisiToExpiredJob::class)->handle();
        $this->assertSame('revisi', $w->permohonan->fresh()->status);
        $this->assertSame('expired', $legacy->fresh()->status);
    }

    public function test_each_assigned_officer_can_render_their_stage_form(): void
    {
        $w = $this->start();
        $this->actingAs($this->staff['fo'])->get(route('reklame-lt10.show', $w))->assertOk()->assertSee('Teruskan ke Back Office');
        $this->action($w, $this->staff['fo'], ['action' => 'approve'])->assertRedirect();
        $this->actingAs($this->staff['bo'])->get(route('reklame-lt10.show', $w))->assertOk()->assertSee('visit_at');
        $this->action($w, $this->staff['bo'], ['action' => 'approve', 'visit_at' => now()->addHour()->timezone('Asia/Makassar')->format('Y-m-d\TH:i'), 'visit_location' => 'Lapangan'])->assertRedirect();
        $this->travel(2)->hours();
        foreach (['pupr', 'bakeuda', 'bakesbangpol', 'dishub'] as $slot) {
            $this->actingAs($this->staff[$slot])->get(route('reklame-lt10.show', $w))->assertOk()->assertSee('Kirim Keputusan Final');
        }
        $this->completeTechnical($w);
        $this->actingAs($this->staff['jf_rpr'])->get(route('reklame-lt10.show', $w))->assertOk()->assertSee('Nomor Surat');
        $this->prepare($w, 'rpr');
        $this->actingAs($this->staff['sign_rpr'])->get(route('reklame-lt10.show', $w))->assertOk()->assertSee('Passphrase TTE');
        $this->sign($w, 'rpr');
        $this->actingAs($this->owner)->get(route('reklame-lt10.show', $w))->assertOk()->assertSee('Lengkapi Dokumen Lanjutan');
    }

    public function test_document_number_and_draft_are_required_and_failures_preserve_state(): void
    {
        $w = $this->technicalStage();
        $this->completeTechnical($w);
        $this->action($w, $this->staff['jf_rpr'], ['action' => 'prepare'])->assertUnprocessable()->assertJsonValidationErrors(['number', 'document']);
        $this->assertSame(Stage::JF_RPR,$w->refresh()->stage);
        $this->assertEmpty($w->documents);
    }
}
