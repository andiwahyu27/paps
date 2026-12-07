<?php

namespace Tests\Feature;

use App\Models\MonitoringReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class MonevAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->withoutMiddleware(\App\Http\Middleware\SecurityHeaders::class);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->unsignedInteger('role');
            $table->unsignedBigInteger('id_profile')->nullable();
            $table->timestamps();
        });
        Schema::create('tb_profile_lembagas', function (Blueprint $table) {
            $table->id();
            $table->string('nama_lembaga');
            $table->string('alamat_lembaga')->nullable();
            $table->string('telepon')->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->timestamps();
        });
        Schema::create('monitoring_accreditations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('profile_id');
            $table->unsignedBigInteger('jenis_pengajuan_id');
            $table->date('valid_from');
            $table->date('valid_until');
            $table->string('certificate_number')->nullable();
            $table->string('predicate')->nullable();
            $table->timestamps();
        });
        Schema::create('monitoring_reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid');
            $table->unsignedBigInteger('profile_id');
            $table->unsignedBigInteger('jenis_pengajuan_id');
            $table->unsignedSmallInteger('report_year');
            $table->string('status')->default('draft');
            $table->unsignedInteger('edit_version')->default(1);
            $table->unsignedInteger('submitted_version')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
        Schema::create('monitoring_report_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('monitoring_report_id');
            $table->unsignedInteger('version');
            $table->json('answers');
            $table->string('submission_channel')->nullable();
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->json('identity_snapshot')->nullable();
            $table->json('accreditation_snapshot')->nullable();
            $table->timestamps();
        });
        Schema::create('mt_jenis_pengajuans', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
        });
        Schema::create('monitoring_report_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('monitoring_report_id')->nullable();
            $table->unsignedBigInteger('monev_id')->nullable();
            $table->string('token_hash')->unique();
            $table->text('token_encrypted');
            $table->unsignedBigInteger('created_by');
            $table->timestamp('expires_at');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('monitoring_report_link_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('monitoring_report_id')->nullable();
            $table->unsignedBigInteger('monev_id')->nullable();
            $table->unsignedBigInteger('monitoring_report_link_id');
            $table->unsignedBigInteger('actor_id');
            $table->string('action');
            $table->timestamp('expires_at_before')->nullable();
            $table->timestamp('expires_at_after')->nullable();
            $table->timestamp('created_at');
        });
        $migration = require database_path('migrations/2026_11_10_000001_create_monev_questionnaire_tables.php');
        $migration->up();
        $migration = require database_path('migrations/2026_11_11_000002_create_monev_submissions.php');
        $migration->up();
        $migration = require database_path('migrations/2026_11_11_000007_create_monitoring_reporting_periods.php');
        $migration->up();
        $migration = require database_path('migrations/2026_11_11_000008_track_monitoring_reporting_deadlines.php');
        $migration->up();
    }

    public function test_member_of_another_profile_cannot_view_or_edit_report(): void
    {
        $report = $this->report();
        $outsider = $this->member(2);

        $this->actingAs($outsider)->get(route('monitoring-akreditasi.view', $report))->assertForbidden();
        $this->actingAs($outsider)->get(route('monitoring-akreditasi.edit', $report))->assertForbidden();
        $this->actingAs($outsider)->putJson(route('monitoring-akreditasi.update', $report), [
            'jenis_pengajuan_id' => 1,
            'report_year' => 2026,
            'edit_version' => 1,
            'answers' => [24 => 'Tidak ada'],
        ])->assertForbidden();
    }

    public function test_only_secretariat_can_delete_a_report_and_its_related_records(): void
    {
        config(['monev.use_normalized_reports' => true]);
        $legacy = $this->report();
        $this->accreditProgram(1, 1, 'Program Lembaga Satu');
        $this->accreditProgram(2, 2, 'Program Lembaga Dua');
        $secretariat = User::create(['name' => 'Sekretariat', 'role' => 2]);
        $member = $this->member(1);
        $report = app(\App\Services\MonitoringReportService::class)->ensureMonevReport($legacy);
        $link = app(\App\Services\MonitoringReportLinkService::class)->issue($report, $secretariat->id);
        DB::table('monev_submissions')->insert([
            'monev_id' => $report->id, 'version' => 1, 'answers' => '{}',
            'identity_snapshot' => '{}', 'accreditation_snapshot' => '{}',
            'submitted_by' => $member->id, 'submitted_at' => now(), 'submission_channel' => 'account',
        ]);

        $url = route('monitoring-evaluasi.delete', $report);
        $this->actingAs($member)->delete($url)->assertForbidden();
        $this->assertDatabaseHas('tr_monev', ['id' => $report->id]);
        $dashboard = $this->actingAs($secretariat)->get(route('monitoring-evaluasi', ['year' => 2026]));
        $dashboard
            ->assertOk()->assertSeeText('Hapus Laporan')->assertSeeText('Lembaga Satu')
            ->assertSeeText('Apakah Anda yakin ingin menghapus laporan monitoring')
            ->assertSeeText('Batal');
        $document = new \DOMDocument();
        @$document->loadHTML($dashboard->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//table//div[starts-with(@id, "hapus-laporan-")]')->length);
        $this->assertSame(1, $xpath->query('//div[starts-with(@id, "hapus-laporan-")]')->length);
        $this->assertSame(0, $xpath->query('//table[thead/tr/th[contains(., "Status Link")]]//div[contains(@class, "modal")]')->length);
        $activeRow = $xpath->query('//table//tr[td[2][contains(., "Lembaga Satu")]]')->item(0);
        $emptyRow = $xpath->query('//table//tr[td[2][contains(., "Lembaga Dua")]]')->item(0);
        $this->assertNotNull($activeRow);
        $this->assertNotNull($emptyRow);
        $this->assertSame('Pelatihan Terselenggara', trim($xpath->query('//table[@id="monitoringReportsTable"]/thead/tr/th[6]')->item(0)->textContent));
        $this->assertSame('0', trim($xpath->query('./td[6]', $activeRow)->item(0)->textContent));
        $this->assertSame('—', trim($xpath->query('./td[6]', $emptyRow)->item(0)->textContent));
        $this->assertSame(1, $xpath->query('./td[7]//button[contains(., "Kelola Link")]', $activeRow)->length);
        $this->assertSame(1, $xpath->query('./td[7]//button[contains(., "Salin Link")]', $activeRow)->length);
        $this->assertSame(1, $xpath->query('./td[8]//button[contains(., "Ubah")]', $activeRow)->length);
        $this->assertSame(1, $xpath->query('//div[@id="expiry-' . $link['link']->id . '"]')->length);
        $this->assertSame(1, $xpath->query('./td[9]//button[contains(., "Lainnya")]', $activeRow)->length);
        $this->assertSame(0, $xpath->query('./td[9]//button[contains(., "Salin Link") or contains(., "Generate Ulang") or contains(., "Hapus Link")]', $activeRow)->length);
        $this->assertSame(1, $xpath->query('./td[7]//button[contains(., "3 hari")]', $emptyRow)->length);
        $this->assertSame(1, $xpath->query('./td[7]//button[contains(., "Tentukan tanggal")]', $emptyRow)->length);
        $this->assertSame(1, $xpath->query('//div[@id="generate-2-2"]')->length);
        $this->assertSame(0, $xpath->query('./td[9]//button', $emptyRow)->length);
        $this->delete($url)->assertRedirect(route('monitoring-evaluasi'));
        $this->assertDatabaseMissing('tr_monev', ['id' => $report->id]);
        $this->assertDatabaseMissing('monitoring_reports', ['id' => $legacy->id]);
        $this->assertDatabaseMissing('monev_submissions', ['monev_id' => $report->id]);
        $this->assertDatabaseMissing('monitoring_report_links', ['id' => $link['link']->id]);
        $this->assertDatabaseCount('monitoring_report_link_audits', 0);
    }

    public function test_secretariat_report_numbers_follow_visible_rows_after_filtering(): void
    {
        config(['monev.use_normalized_reports' => false]);
        $this->travelTo(\Carbon\Carbon::parse('2026-11-12 09:00:00', 'Asia/Jakarta'));
        $this->report();
        $this->accreditProgram(2, 2, 'Program Tanpa Laporan');
        $this->accreditProgram(1, 1, 'Program Lembaga Satu');
        MonitoringReport::create([
            'profile_id' => 1, 'jenis_pengajuan_id' => 1,
            'report_year' => 2025, 'status' => 'draft', 'edit_version' => 1,
        ]);
        $secretariat = User::create(['name' => 'Sekretariat', 'role' => 2]);

        $dashboard = $this->actingAs($secretariat)->get(route('monitoring-evaluasi', [
            'status' => 'draft',
        ]))->assertOk();
        $document = new \DOMDocument();
        @$document->loadHTML($dashboard->getContent());
        $xpath = new \DOMXPath($document);
        $numberCells = $xpath->query('//table[thead/tr/th[contains(., "Status Link")]]/tbody/tr/td[1]');

        $this->assertSame(['1', '2'], array_map(
            fn ($cell) => trim($cell->textContent), iterator_to_array($numberCells)
        ));
    }

    public function test_secretariat_can_schedule_and_switch_the_permanent_reporting_link(): void
    {
        $secretariat = User::create(['name' => 'Sekretariat', 'role' => 2]);
        $url = url('/monitoring-akreditasi-pstk/lapor');
        $schedule = [
            'report_year' => 2026, 'opens_at' => '2026-11-11T08:00',
            'closes_at' => '2026-11-11T16:00', 'activate' => '1',
        ];
        $this->actingAs($secretariat)->post('/monitoring-evaluasi/periode', array_replace($schedule, [
            'closes_at' => $schedule['opens_at'],
        ]))->assertSessionHasErrors('closes_at');
        $this->post('/monitoring-evaluasi/periode', $schedule)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('monitoring_reporting_periods', [
            'report_year' => 2026, 'opens_at' => '2026-11-11 01:00:00', 'closes_at' => '2026-11-11 09:00:00',
        ]);
        $this->get('/monitoring-evaluasi')->assertOk()->assertSee($url)->assertSeeText('Salin Link Pelaporan');
        $this->post('/monitoring-evaluasi/periode', array_replace($schedule, ['report_year' => 2025]))
            ->assertSessionHasNoErrors();
        $this->assertSame(2025, \App\Models\MonitoringReportingPeriod::global()->report_year);
        $this->assertSame($url, route('monitoring-akreditasi.global'));
        $this->actingAs($this->member(1))->post('/monitoring-evaluasi/periode', $schedule)
            ->assertForbidden();
        $this->assertSame(2025, \App\Models\MonitoringReportingPeriod::global()->report_year);
    }

    public function test_secretariat_can_filter_reports_by_a_scheduled_future_year(): void
    {
        $year = now()->year + 1;
        $this->setGlobalPeriod($year);
        $secretariat = User::create(['name' => 'Sekretariat', 'role' => 2]);

        $this->actingAs($secretariat)->get(route('monitoring-evaluasi', ['year' => $year]))
            ->assertOk()->assertSee('<option value="' . $year . '" selected>' . $year . '</option>', false);
    }

    public function test_google_resumes_the_global_link_with_the_period_selected_at_return(): void
    {
        config(['monev.use_normalized_reports' => true]);
        $this->travelTo(\Carbon\Carbon::parse('2026-11-11 09:00:00', 'Asia/Jakarta'));
        $this->report();
        $member = $this->member(1);
        $member->update(['email' => 'anggota@example.test']);
        $this->accreditProgram(1, 1, 'Program Lembaga Satu');
        $this->accreditProgram(2, 2, 'Program Lembaga Dua');
        $this->setGlobalPeriod(2025);
        $global = route('monitoring-akreditasi.global');
        $this->get($global)->assertRedirect(route('login'))->assertSessionHas('url.intended', $global);
        $this->setGlobalPeriod(2026);

        $this->mockGoogle($member);
        $this->get('/auth-callback')->assertRedirect($global);
        $this->get($global)->assertRedirect(route('monitoring-akreditasi.create', ['year' => 2026, 'program' => 1]));
        $this->get(route('monitoring-akreditasi.create', ['year' => 2026, 'program' => 2]))->assertForbidden();
        $this->assertDatabaseCount('tr_monev', 0);

        $this->accreditProgram(1, 3, 'Program Kedua');
        $this->get($global)->assertOk()->assertSeeText('Program Lembaga Satu')->assertSeeText('Program Kedua')
            ->assertDontSeeText('Program Lembaga Dua');
    }

    public function test_direct_google_login_uses_home_and_global_link_explains_a_missing_profile(): void
    {
        $member = $this->member(99);
        $member->update(['email' => 'anggota@example.test']);
        $this->mockGoogle($member);
        $this->get('/auth-callback')->assertRedirect(route('home'));
        $this->get(route('monitoring-akreditasi.global'))->assertOk()->assertSeeText('Profil lembaga belum terhubung');
    }

    public function test_gojags_resumes_global_link_and_shows_the_opening_notice(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-11 07:59:59', 'Asia/Jakarta'));
        $this->report();
        $member = $this->member(1);
        $member->update(['email' => 'anggota@example.test']);
        $this->setGlobalPeriod(2026);
        $global = route('monitoring-akreditasi.global');
        $this->get($global)->assertRedirect(route('login'));
        config(['services.gojags.jwt_secret' => 'kunci-sintetis-khusus-pengujian', 'services.gojags.issuer' => 'gojags.test']);
        $token = \Firebase\JWT\JWT::encode([
            'iss' => 'gojags.test', 'exp' => time() + 60, 'email' => $member->email, 'name' => $member->name,
        ], config('services.gojags.jwt_secret'), 'HS256');
        $this->withCookie('gojags_sso_state', 'state-uji')->get('/callback-gojags?' . http_build_query([
            'state' => 'state-uji', 'token' => $token,
        ]))->assertRedirect($global);
        $this->get($global)->assertForbidden()->assertSeeText('Di Luar Periode Pelaporan')
            ->assertSeeText('11/11/2026 08:00 WIB');
        $this->travelTo(\Carbon\Carbon::parse('2026-11-11 08:00:00', 'Asia/Jakarta'));
        $this->get($global)->assertOk()->assertSeeText('Belum ada program terakreditasi');
    }

    private function setGlobalPeriod(int $year): void
    {
        $period = \App\Models\MonitoringReportingPeriod::updateOrCreate(['report_year' => $year], [
            'opens_at' => '2026-11-11 01:00:00', 'closes_at' => '2026-11-11 09:00:00',
        ]);
        \App\Models\MonitoringReportingPeriod::settings()->update(['period_id' => $period->id]);
    }

    private function accreditProgram(int $profile, int $program, string $name): void
    {
        DB::table('mt_jenis_pengajuans')->insert(['id' => $program, 'nama' => $name]);
        DB::table('monitoring_accreditations')->insert([
            'profile_id' => $profile, 'jenis_pengajuan_id' => $program,
            'valid_from' => '2025-01-01', 'valid_until' => '2027-01-01',
            'certificate_number' => 'UJI', 'predicate' => 'A',
        ]);
    }

    private function mockGoogle(User $member): void
    {
        $google = (new \Laravel\Socialite\Two\User())->map(['email' => $member->email]);
        \Laravel\Socialite\Facades\Socialite::shouldReceive('driver->user')->once()->andReturn($google);
    }

    public function test_reporting_starts_in_the_year_after_accreditation(): void
    {
        DB::table('tb_profile_lembagas')->insert(['id' => 1, 'nama_lembaga' => 'Lembaga T+1']);
        DB::table('mt_jenis_pengajuans')->insert(['id' => 1, 'nama' => 'Program T+1']);
        DB::table('monitoring_accreditations')->insert([
            'profile_id' => 1, 'jenis_pengajuan_id' => 1,
            'valid_from' => '2025-04-01', 'valid_until' => '2028-04-01',
        ]);
        $profile = \App\Models\Profile::findOrFail(1);
        $service = app(\App\Services\MonitoringReportService::class);
        $this->assertCount(0, $service->programsFor($profile, 2025));
        $this->assertCount(1, $service->programsFor($profile, 2026));

        $secretariat = User::create(['name' => 'Sekretariat', 'role' => 2]);
        $this->actingAs($secretariat)->get(route('monitoring-evaluasi', ['year' => 2025]))
            ->assertOk()->assertDontSeeText('Program T+1');
        $this->get(route('monitoring-evaluasi', ['year' => 2026]))
            ->assertOk()->assertSeeText('Program T+1');
        $this->post(route('monitoring-evaluasi.link.generate', [1, 1, 2025]))->assertNotFound();
    }

    public function test_reporting_deadline_applies_to_old_tabs_and_individual_links(): void
    {
        config(['monev.use_normalized_reports' => true]);
        $this->report();
        $secretariat = User::create(['name' => 'Sekretariat', 'role' => 2]);
        $member = $this->member(1);
        $this->setGlobalPeriod(2026);
        $this->accreditProgram(1, 1, 'Program Draf');
        $this->accreditProgram(1, 2, 'Program Kosong');
        $this->accreditProgram(2, 3, 'Program Lembaga Lain');
        $this->travelTo(\Carbon\Carbon::parse('2026-11-11 07:59:59', 'Asia/Jakarta'));
        $global = route('monitoring-akreditasi.global');
        $this->actingAs($secretariat)->post(route('monitoring-evaluasi.link.generate', [1, 2, 2026]))
            ->assertSessionHas('generated_link');
        $tokenUrl = session('generated_link');
        $placeholder = \App\Models\Monev::where('jenis_pengajuan_id', 2)->firstOrFail();
        $draft = $this->draftPayload(1);

        $this->actingAs($member)->postJson(route('monitoring-akreditasi.store'), $draft)->assertUnprocessable()
            ->assertJsonFragment(['message' => 'Periode pelaporan belum dibuka.']);
        $this->get($tokenUrl)->assertForbidden()->assertSeeText('Di Luar Periode Pelaporan')->assertSeeText('Pelaporan dibuka pada');

        $this->travelTo(\Carbon\Carbon::parse('2026-11-11 08:00:00', 'Asia/Jakarta'));
        $this->postJson(route('monitoring-akreditasi.store'), $draft)->assertOk()->assertJsonPath('edit_version', 2);
        $saved = \App\Models\Monev::where('jenis_pengajuan_id', 1)->firstOrFail();
        $this->get(route('monitoring-akreditasi.edit', $saved))->assertOk();
        $this->get($tokenUrl)->assertOk();

        $this->travelTo(\Carbon\Carbon::parse('2026-11-11 16:00:00', 'Asia/Jakarta'));
        $this->get($global)->assertForbidden()->assertSeeText('Di Luar Periode Pelaporan')
            ->assertSeeText('11/11/2026 16:00 WIB');
        $this->get(route('monitoring-akreditasi.edit', $saved))->assertOk()->assertSeeText('segera kirim')
            ->assertSee('<option value="Tidak" selected>Tidak</option>', false);
        $this->get($tokenUrl)->assertForbidden()->assertSeeText('Di Luar Periode Pelaporan')->assertSeeText('Pelaporan ditutup pada');
        $this->postJson($tokenUrl . '/draft', $this->draftPayload(2))->assertUnprocessable();
        $this->postJson($tokenUrl . '/submit', $this->draftPayload(2))->assertUnprocessable();
        $this->postJson(route('monitoring-akreditasi.store'), $this->draftPayload(2))->assertUnprocessable();
        $this->postJson(route('monitoring-akreditasi.reset', $saved), ['edit_version' => 2])->assertUnprocessable();
        $this->get(route('monitoring-akreditasi.index', ['year' => 2026]))->assertOk()
            ->assertDontSeeText('Buat Laporan')->assertDontSeeText('Reset Jawaban');
        $this->actingAs($secretariat)->postJson(route('monitoring-evaluasi.link.generate', [2, 3, 2026]))
            ->assertUnprocessable();
        $this->actingAs($member);
        $this->assertSame(1, $placeholder->fresh()->edit_version);
        $this->assertSame(0, $placeholder->answers()->count());
        $this->assertSame(2, $saved->fresh()->edit_version);

        $draft['edit_version'] = 2;
        $this->putJson(route('monitoring-akreditasi.update', $saved), $draft)->assertOk()->assertJsonPath('edit_version', 3);
        $draft['edit_version'] = 3;
        $this->postJson(route('monitoring-akreditasi.submit', $saved), $draft)->assertOk()
            ->assertJsonPath('view_url', route('monitoring-akreditasi.view', $saved));
        $this->assertDatabaseHas('monev_submissions', [
            'monev_id' => $saved->id, 'submitted_at' => '2026-11-11 16:00:00',
            'period_closed_at' => '2026-11-11 09:00:00', 'is_late' => true,
        ]);
        $draft['edit_version'] = 4;
        $this->putJson(route('monitoring-akreditasi.update', $saved), $draft)->assertUnprocessable();
        $this->get(route('monitoring-akreditasi.edit', $saved))->assertRedirect(route('monitoring-akreditasi.view', $saved));
        $this->get(route('monitoring-akreditasi.view', $saved))->assertOk()->assertDontSee(route('monitoring-akreditasi.edit', $saved));
        $this->get($global)->assertForbidden()->assertSeeText('Di Luar Periode Pelaporan');
        $this->actingAs($secretariat)->post(route('monitoring-evaluasi.period.save'), [
            'report_year' => 2026, 'opens_at' => '2026-11-11T08:00', 'closes_at' => '2026-11-11T17:00',
        ])->assertSessionHasNoErrors();
        $this->get(route('monitoring-evaluasi.detail', $saved))->assertOk()
            ->assertSeeText('11/11/2026 16:00:00 WIB')->assertSeeText('Terlambat');
    }

    public function test_revision_draft_is_locked_after_the_deadline_and_member_sees_the_official_submission(): void
    {
        config(['monev.use_normalized_reports' => true]);
        $this->report();
        $this->setGlobalPeriod(2026);
        $this->accreditProgram(1, 1, 'Statistik');
        $this->travelTo(\Carbon\Carbon::parse('2026-11-11 09:00:00', 'Asia/Jakarta'));
        $draft = $this->draftPayload(1);
        $this->actingAs($this->member(1))->postJson(route('monitoring-akreditasi.store'), $draft)->assertOk();
        $report = \App\Models\Monev::firstOrFail();
        $draft['edit_version'] = 2;
        $this->postJson(route('monitoring-akreditasi.submit', $report), $draft)->assertOk();
        $this->get(route('monitoring-akreditasi.global'))->assertRedirect(route('monitoring-akreditasi.view', $report));
        $draft['edit_version'] = 3;
        $draft['answers'][24] = 'Jawaban revisi tersimpan';
        $this->putJson(route('monitoring-akreditasi.update', $report), $draft)->assertOk();
        $this->get(route('monitoring-akreditasi.global'))->assertRedirect(route('monitoring-akreditasi.edit', $report));

        $this->travelTo(\Carbon\Carbon::parse('2026-11-11 16:01:00', 'Asia/Jakarta'));
        $draft['edit_version'] = 4;
        $this->postJson(route('monitoring-akreditasi.reset', $report), $draft)->assertUnprocessable();
        $this->putJson(route('monitoring-akreditasi.update', $report), $draft)->assertUnprocessable();
        $this->postJson(route('monitoring-akreditasi.submit', $report), $draft)->assertUnprocessable();
        $this->get(route('monitoring-akreditasi.view', $report))->assertOk()
            ->assertSeeText('Jawaban kiriman resmi')->assertDontSeeText('Jawaban revisi tersimpan')
            ->assertDontSee(route('monitoring-akreditasi.edit', $report));
        $this->assertSame('revision_draft', $report->fresh()->status);
        $this->assertSame('Jawaban revisi tersimpan', app(\App\Services\MonitoringReportService::class)->answersForReport($report->fresh())[24]);
        $secretariat = User::create(['name' => 'Sekretariat', 'role' => 2]);
        $this->actingAs($secretariat)->get(route('monitoring-evaluasi.detail', $report))->assertOk()
            ->assertSeeText('Draf Revisi')->assertSeeText('11/11/2026 09:00:00 WIB')
            ->assertSeeText('Jawaban revisi tersimpan')->assertDontSeeText('Jawaban kiriman resmi')->assertDontSeeText('Terlambat');
        $csv = $this->get(route('monitoring-evaluasi.export', $report))->assertOk()->streamedContent();
        $this->assertStringContainsString('Jawaban revisi tersimpan', $csv);
        $this->assertStringNotContainsString('Jawaban kiriman resmi', $csv);
    }

    private function draftPayload(int $program): array
    {
        return [
            'jenis_pengajuan_id' => $program, 'report_year' => 2026, 'edit_version' => 1,
            'answers' => [
                1 => 'Lembaga Satu', 2 => 'Program', 3 => 'Alamat', 4 => '0800',
                5 => 'anggota@example.test', 7 => 'UJI', 8 => 'A', 9 => 2026,
                'has_training' => 'Tidak', 24 => 'Jawaban kiriman resmi', 25 => 'Lanjut', 26 => 'Nihil',
            ],
        ];
    }

    public function test_another_member_of_same_profile_can_view_a_draft(): void
    {
        $report = $this->report();
        $this->actingAs($this->member(1))->get(route('monitoring-akreditasi.view', $report))
            ->assertOk()->assertSeeText('24. Kendala atau permasalahan dalam penyelenggaraan pelatihan');
    }

    public function test_stale_revision_is_rejected_without_overwriting_answers(): void
    {
        $report = $this->report();
        $report->update(['edit_version' => 2]);
        $this->actingAs($this->member(1))->putJson(route('monitoring-akreditasi.update', $report), [
            'jenis_pengajuan_id' => 1,
            'report_year' => 2026,
            'edit_version' => 1,
            'answers' => [24 => 'Jawaban baru'],
        ])->assertStatus(409);

        $this->assertSame(2, $report->fresh()->edit_version);
        $this->assertSame('Jawaban awal', $report->versions()->first()->answers[24]);
    }

    public function test_period_edit_can_deactivate_without_changing_other_periods_and_preserves_invalid_input(): void
    {
        $secretariat = User::create(['name' => 'Sekretariat', 'role' => 2]);
        $this->actingAs($secretariat);
        $schedule = ['report_year' => 2026, 'opens_at' => '2026-11-11T08:00', 'closes_at' => '2026-11-11T16:00'];
        $this->post(route('monitoring-evaluasi.period.save'), $schedule + ['activate' => '1'])->assertSessionHasNoErrors();
        $period = \App\Models\MonitoringReportingPeriod::global();
        $this->get(route('monitoring-evaluasi', ['periode' => 2026]))->assertOk()
            ->assertSeeText('Mengedit periode 2026')->assertSeeText('Edit')
            ->assertSee('id="period-activate" value="1" checked', false);

        $this->post(route('monitoring-evaluasi.period.save'), array_replace($schedule, [
            'edit_period_id' => $period->id, 'activate' => '0', 'closes_at' => '2026-11-10T16:00',
        ]))->assertSessionHasErrors('closes_at');
        $this->get(route('monitoring-evaluasi', ['periode' => 2026]))->assertOk()
            ->assertSee('value="2026-11-10T16:00"', false)
            ->assertDontSee('id="period-activate" value="1" checked', false);

        $this->post(route('monitoring-evaluasi.period.save'), $schedule + [
            'edit_period_id' => $period->id, 'activate' => '0',
        ])->assertSessionHasNoErrors();
        $this->assertNull(\App\Models\MonitoringReportingPeriod::global());
        $this->actingAs(User::create(['name' => 'PIC', 'role' => 4]))
            ->get(route('monitoring-akreditasi.global'))->assertOk()->assertSeeText('Link pelaporan global sedang tidak aktif');

        $this->actingAs($secretariat);
        $this->post(route('monitoring-evaluasi.period.save'), array_replace($schedule, ['report_year' => 2025, 'activate' => '1']))->assertSessionHasNoErrors();
        $this->post(route('monitoring-evaluasi.period.save'), $schedule + ['edit_period_id' => $period->id, 'activate' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2025, \App\Models\MonitoringReportingPeriod::global()->report_year);
        $this->post(route('monitoring-evaluasi.period.save'), array_replace($schedule, [
            'report_year' => 2027, 'edit_period_id' => $period->id, 'activate' => '0',
        ]))->assertSessionHasErrors('report_year');
        $this->assertDatabaseMissing('monitoring_reporting_periods', ['report_year' => 2027]);
    }

    public function test_close_global_button_only_closes_the_selected_active_destination(): void
    {
        $secretariat = User::create(['name' => 'Sekretariat', 'role' => 2]);
        $member = User::create(['name' => 'PIC', 'role' => 4]);
        $this->actingAs($secretariat);
        $schedule = ['opens_at' => '2026-11-11T08:00', 'closes_at' => '2026-11-11T16:00', 'activate' => '1'];
        $this->post(route('monitoring-evaluasi.period.save'), $schedule + ['report_year' => 2026])->assertSessionHasNoErrors();
        $old = \App\Models\MonitoringReportingPeriod::global();
        $page = $this->get(route('monitoring-evaluasi'))->assertOk()
            ->assertSeeText('Lihat')->assertSeeText('Edit')->assertSeeText('Salin')->assertSeeText('Tutup Link Global')
            ->assertSeeText('Akses sebagai Lembaga')->assertSee('data-bs-target="#modalAksesLembaga"', false)
            ->assertSee('bx-copy', false)
            ->assertSee(route('monitoring-evaluasi.period.close-global', $old));
        $this->assertStringNotContainsString('id="lihat-periode-', $page->getContent());
        $this->assertSame(1, substr_count($page->getContent(), 'data-bs-target="#tutup-link-periode-'));

        $this->post(route('monitoring-evaluasi.period.save'), $schedule + ['report_year' => 2025])->assertSessionHasNoErrors();
        $this->post(route('monitoring-evaluasi.period.close-global', $old))->assertSessionHas('warning');
        $this->assertSame(2025, \App\Models\MonitoringReportingPeriod::global()->report_year);

        $active = \App\Models\MonitoringReportingPeriod::global();
        $this->actingAs($member)->post(route('monitoring-evaluasi.period.close-global', $active))->assertForbidden();
        $this->actingAs($secretariat)->post(route('monitoring-evaluasi.period.close-global', $active))
            ->assertRedirect(route('monitoring-evaluasi'))->assertSessionHas('success');
        $this->assertNull(\App\Models\MonitoringReportingPeriod::global());
        $this->assertDatabaseHas('monitoring_reporting_periods', ['id' => $active->id, 'report_year' => 2025]);
    }

    public function test_secretariat_selects_a_pic_only_after_post_and_returns_to_monitoring(): void
    {
        DB::table('tb_profile_lembagas')->insert([
            ['id' => 1, 'nama_lembaga' => 'Lembaga Satu'],
            ['id' => 2, 'nama_lembaga' => 'Tanpa PIC'],
        ]);
        $secretariat = User::create(['name' => 'Sekretariat', 'role' => 2]);
        $member = $this->member(1);
        $other = User::create(['name' => 'Admin', 'role' => 1, 'id_profile' => 1]);
        $url = route('monitoring-akreditasi.global');
        $post = route('monitoring-evaluasi.akses-lembaga');

        $this->get($url)->assertRedirect(route('login'))->assertSessionHas('url.intended', $url);
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($secretariat)->get($url)->assertOk()
            ->assertSeeText('Akses sebagai Lembaga')->assertSeeText('Belum ada akun PIC lembaga')
            ->assertSeeText('Pilih Akun Lembaga')
            ->assertSee('id="saran-lembaga-monev"', false)
            ->assertSee('data-profile-id="1"', false)
            ->assertSee('name="profile_id" id="profil-lembaga-monev" type="hidden"', false)
            ->assertDontSee('<select name="profile_id"', false);
        $this->assertAuthenticatedAs($secretariat);
        $this->assertFalse(session()->has('original_user_id'));

        $this->post($post, ['profile_id' => 2, 'user_id' => $member->id])->assertSessionHasErrors('user_id');
        $this->get($url)->assertOk()->assertSee('value="2"', false);
        $this->post($post, ['profile_id' => 1, 'user_id' => $other->id])->assertSessionHasErrors('user_id');
        $this->assertAuthenticatedAs($secretariat);
        $this->post($post, ['profile_id' => 1, 'user_id' => $member->id])->assertRedirect($url);
        $this->assertAuthenticatedAs($member);
        $this->assertSame($secretariat->id, session('original_user_id'));
        $this->get($url)->assertOk()->assertSeeText('Kembali ke Akun Sekretariat');
        $this->post(route('back.to.reality'))->assertRedirect(route('monitoring-evaluasi'));
        $this->assertAuthenticatedAs($secretariat);
        $this->assertFalse(session()->has('original_user_id'));
        $this->actingAs($member)->post($post, ['profile_id' => 1, 'user_id' => $member->id])->assertForbidden();
    }

    public function test_legacy_impersonation_still_returns_home_and_cannot_replace_an_existing_origin(): void
    {
        $secretariat = User::create(['name' => 'Sekretariat', 'role' => 2]);
        $member = $this->member(1);
        $this->actingAs($secretariat)->get(route('pengguna.login', $member->id))->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($member);
        $this->assertSame($secretariat->id, session('original_user_id'));
        $this->post(route('back.to.reality'))->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($secretariat);

        $this->withSession(['original_user_id' => $member->id]);
        $this->get(route('pengguna.login', $member->id))->assertForbidden();
        $this->assertAuthenticatedAs($secretariat);
    }

    private function report(): MonitoringReport
    {
        DB::table('tb_profile_lembagas')->insert([
            ['id' => 1, 'nama_lembaga' => 'Lembaga Satu'],
            ['id' => 2, 'nama_lembaga' => 'Lembaga Dua'],
        ]);
        $report = MonitoringReport::create([
            'profile_id' => 1,
            'jenis_pengajuan_id' => 1,
            'report_year' => 2026,
            'status' => 'draft',
            'edit_version' => 1,
        ]);
        $report->versions()->create(['version' => 1, 'answers' => [24 => 'Jawaban awal']]);

        return $report;
    }

    public function test_opening_edit_does_not_change_submitted_status(): void
    {
        $report = $this->report();
        $this->accreditProgram(1, 1, 'Statistik');
        $report->update(['status' => 'submitted', 'submitted_version' => 1, 'edit_version' => 2]);
        $monev = app(\App\Services\MonitoringReportService::class)->ensureMonevReport($report);
        $monev->update(['status' => 'submitted', 'edit_version' => 2]);

        $this->actingAs($this->member(1))->get(route('monitoring-akreditasi.edit', $report))->assertOk();
        $this->assertSame('submitted', $report->fresh()->status);
        $this->assertSame(2, $report->edit_version);
        $this->assertSame('submitted', $monev->fresh()->status);

        config(['monev.use_normalized_reports' => true]);
        $this->get(route('monitoring-akreditasi.edit', $monev))->assertOk();
        $this->assertSame('submitted', $monev->fresh()->status);
        $this->assertSame(2, $monev->edit_version);

        app(\App\Services\MonitoringReportService::class)->saveDraft($report, [24 => 'Revisi'], 1, 'account', 2);
        $this->assertSame('revision_draft', $report->fresh()->status);
        $this->assertSame('revision_draft', $monev->fresh()->status);

        $migration = require database_path('migrations/2026_12_07_000001_restore_monev_revision_status.php');
        $monev->update(['status' => 'draft', 'submitted_at' => null]);
        $migration->up();
        $this->assertSame('draft', $monev->fresh()->status);
        $monev->update(['submitted_at' => now()]);
        $migration->up();
        $this->assertSame('revision_draft', $monev->fresh()->status);
    }

    public function test_edit_keeps_submitted_choices_when_normalized_answers_are_incomplete(): void
    {
        $report = $this->report();
        $this->accreditProgram(1, 1, 'Statistik');
        $report->versions()->where('version', 1)->firstOrFail()->update([
            'answers' => [
                10 => 1, 13 => 'Sesuai', 14 => ['Daring'],
                15 => 'Memuaskan', 17 => ['Internal'], 18 => ['Widyaiswara'], 23 => 'Ada',
            ],
            'submitted_at' => now(),
        ]);
        $report->update(['status' => 'submitted', 'submitted_version' => 1, 'edit_version' => 2]);
        $monev = app(\App\Services\MonitoringReportService::class)->ensureMonevReport($report);
        $monev->update(['status' => 'submitted', 'edit_version' => 2]);
        $question = DB::table('mt_pertanyaan')->where('kuesioner_id', $monev->kuesioner_id)
            ->where('kode', '24')->value('id');
        DB::table('tr_monev_jawaban')->insert([
            'monev_id' => $monev->id, 'pertanyaan_id' => $question, 'text_value' => 'Jawaban lain',
        ]);
        foreach (['22' => 'Puas', '23a' => 'Tindak lanjut tetap tersimpan'] as $code => $value) {
            $question = DB::table('mt_pertanyaan')->where('kuesioner_id', $monev->kuesioner_id)
                ->where('kode', $code)->value('id');
            DB::table('tr_monev_jawaban')->insert([
                'monev_id' => $monev->id, 'pertanyaan_id' => $question, 'text_value' => $value,
            ]);
        }

        $response = $this->actingAs($this->member(1))->get(route('monitoring-akreditasi.edit', $report));
        $response->assertOk()->assertSee('name="answers[14][]"', false);
        $this->assertMatchesRegularExpression('/<option value="Sesuai"\s+selected>/', $response->getContent());
        $this->assertMatchesRegularExpression('/<option value="Memuaskan"\s+selected>/', $response->getContent());
        $this->assertMatchesRegularExpression('/<option value="Puas"\s+selected>/', $response->getContent());
        $this->assertMatchesRegularExpression('/value="Daring"\s+checked/', $response->getContent());
        $this->assertStringContainsString('Tindak lanjut tetap tersimpan</textarea>', $response->getContent());
        $this->assertStringContainsString('<option value="Ya" selected>', $response->getContent());
        $this->assertMatchesRegularExpression('/class="form-control answer-field mt-2 "\s+id="answer-23-detail"/', $response->getContent());

        config(['monev.use_normalized_reports' => true]);
        $normalizedResponse = $this->get(route('monitoring-akreditasi.edit', $monev));
        $normalizedResponse->assertOk();
        $this->assertMatchesRegularExpression('/<option value="Sesuai"\s+selected>/', $normalizedResponse->getContent());
        $this->assertMatchesRegularExpression('/value="Daring"\s+checked/', $normalizedResponse->getContent());

        $answers = app(\App\Services\MonitoringReportService::class)->currentAnswers($monev);
        $this->putJson(route('monitoring-akreditasi.update', $monev), [
            'jenis_pengajuan_id' => 1, 'report_year' => 2026, 'edit_version' => 2,
            'answers' => $answers,
        ])->assertOk();
        $saved = app(\App\Services\MonitoringReportService::class)->answersForReport($monev->fresh());
        $this->assertSame('Puas', $saved[22]);
        $this->assertSame('Tindak lanjut tetap tersimpan', $saved['23_keterangan']);

        Schema::drop('monitoring_reports');
        $this->assertSame('Jawaban lain', app(\App\Services\MonitoringReportService::class)->currentAnswers($monev)[24]);
    }

    public function test_link_submit_records_member_and_reopens_numeric_and_choice_answers(): void
    {
        config(['monev.use_normalized_reports' => true]);
        $report = $this->report();
        DB::table('mt_jenis_pengajuans')->insert(['id' => 1, 'nama' => 'Statistik']);
        DB::table('monitoring_accreditations')->insert([
            'profile_id' => 1, 'jenis_pengajuan_id' => 1, 'valid_from' => '2025-01-01',
            'valid_until' => '2027-01-01', 'certificate_number' => 'UJI', 'predicate' => 'A',
        ]);
        $this->member(1);
        $editor = $this->member(1);
        DB::table('tr_monev')->insert([
            'id' => 42, 'uuid' => $report->uuid, 'legacy_report_id' => $report->id,
            'profile_id' => 1, 'jenis_pengajuan_id' => 1, 'report_year' => 2026,
            'kuesioner_id' => DB::table('mt_kuesioner')->value('id'),
        ]);
        $monev = \App\Models\Monev::findOrFail(42);
        $link = app(\App\Services\MonitoringReportLinkService::class)->issue($report, $editor->id);
        $answers = [
            1 => 'Lembaga Satu', 2 => 'Statistik', 3 => 'Alamat', 4 => '0800',
            5 => 'uji@example.test', 7 => 'UJI', 8 => 'A', 9 => 2026, 'has_training' => 'Ya',
            10 => 1, 11 => 4, 12 => ['internal' => 0, 'external' => 4],
            13 => 'Sesuai', 14 => ['Tatap muka', 'Daring'], 15 => 'Memuaskan', 16 => 'Baik',
            17 => ['Internal'], 18 => ['Widyaiswara'], 19 => 'Lengkap', 20 => 'Sudah dilakukan',
            21 => 'Terpenuhi', 22 => 'Puas', 23 => 'Tidak ada', 24 => 'Nihil', 25 => 'Lanjut', 26 => 'Nihil',
        ];
        $payload = ['jenis_pengajuan_id' => 1, 'report_year' => 2026, 'edit_version' => 1, 'answers' => $answers];
        $this->actingAs($this->member(2))->getJson(route('monitoring-akreditasi.public.form', $link['token']))->assertForbidden();
        $this->actingAs($editor)->putJson(route('monitoring-akreditasi.update', $report), $payload)
            ->assertOk()->assertJsonPath('edit_version', 2);
        $this->putJson(route('monitoring-akreditasi.update', $monev), $payload)->assertStatus(409);
        $pinned = \App\Models\Monev::firstOrFail()->kuesioner_id;
        DB::table('mt_kuesioner')->where('id', $pinned)->update(['is_active' => false]);
        DB::table('mt_kuesioner')->insert([
            'kode' => 'monitoring-akreditasi-pstk', 'nama' => 'Versi baru',
            'jenis' => 'monitoring-akreditasi', 'versi' => 2, 'is_active' => true,
        ]);
        DB::table('mt_pertanyaan')->where('kuesioner_id', $pinned)->where('kode', '13')->update([
            'pertanyaan' => 'Kesesuaian menurut versi laporan',
            'opsi' => json_encode(['Sesuai instrumen lama']),
        ]);
        $payload['edit_version'] = 2;
        $payload['answers'][13] = 'Sesuai instrumen lama';
        $this->postJson(route('monitoring-akreditasi.public.submit', $link['token']), $payload)->assertOk();
        $this->assertDatabaseHas('tr_monev', ['legacy_report_id' => $report->id, 'submitted_by' => $editor->id]);
        $page = $this->get(route('monitoring-akreditasi.public.form', $link['token']))->assertOk();
        $reopened = $page->viewData('answers');
        $page->assertSeeText('Kesesuaian menurut versi laporan');
        $this->assertSame('Sesuai instrumen lama', $reopened[13]);
        $this->assertSame(['Tatap muka', 'Daring'], $reopened[14]);
        $this->assertSame(0, $reopened[12]['internal']);
        $this->assertSame(4, $reopened[12]['external']);
        $this->get(route('monitoring-akreditasi.edit', $monev))->assertOk();
        $this->post(route('monitoring-akreditasi.reset', $monev), ['edit_version' => 3])->assertRedirect();
        $this->assertDatabaseHas('monev_submissions', ['monev_id' => 42, 'submitted_by' => $editor->id, 'version' => 2]);
        $this->assertSame('revision_draft', $monev->fresh()->status);
        $remaining = app(\App\Services\MonitoringReportService::class)->answersForReport($monev->fresh());
        $this->assertSame('Lembaga Satu', $remaining[1]);
        $this->assertArrayNotHasKey(12, $remaining);
        $this->assertSame(1, $report->fresh()->edit_version);
        $this->assertSame(1, $report->versions()->count());
    }

    private function member(int $profileId): User
    {
        return User::create(['name' => 'Anggota '.$profileId, 'role' => 4, 'id_profile' => $profileId]);
    }

    public function test_backfill_preserves_latest_revision_and_last_submission(): void
    {
        $report = $this->report();
        $report->update(['status' => 'revision_draft', 'submitted_version' => 1, 'edit_version' => 3]);
        $report->versions()->where('version', 1)->update(['submitted_at' => now()]);
        $report->versions()->create(['version' => 2, 'answers' => [
            'has_training' => 'Ya', 10 => 1, 12 => ['internal' => 0, 'external' => 4],
            24 => 'Draf terbaru',
        ]]);

        $this->artisan('monev:backfill', ['--dry-run' => true])->assertExitCode(0);
        $this->assertDatabaseCount('tr_monev', 0);
        $this->artisan('monev:backfill')->assertExitCode(0);
        $this->artisan('monev:backfill')->assertExitCode(0);
        $this->assertDatabaseCount('tr_monev', 1);
        $monev = \App\Models\Monev::firstOrFail();
        $this->assertNull($monev->submitted_by);
        $this->assertNotNull($monev->submitted_at);
        $answers = app(\App\Services\MonitoringReportService::class)->answersForReport($report);
        $this->assertSame('Draf terbaru', $answers[24]);
        $this->assertSame(['internal' => 0, 'external' => 4], $answers[12]);

        $monev->answers()->whereHas('question', fn ($query) => $query->where('kode', '12a'))->delete();
        $this->artisan('monev:backfill', ['--repair-participants' => true, '--dry-run' => true])
            ->expectsOutput('1 nilai peserta siap dipulihkan.')->assertExitCode(0);
        $this->assertArrayNotHasKey('internal', app(\App\Services\MonitoringReportService::class)->answersForReport($report)[12]);
        $this->artisan('monev:backfill', ['--repair-participants' => true])->assertExitCode(0);
        $this->artisan('monev:backfill', ['--repair-participants' => true])
            ->expectsOutput('0 nilai peserta dipulihkan.')->assertExitCode(0);
        $restored = app(\App\Services\MonitoringReportService::class)->answersForReport($report)[12];
        $this->assertSame(0, $restored['internal']);
        $this->assertSame(4, $restored['external']);
    }

    public function test_expired_deleted_and_regenerated_links_follow_their_current_status(): void
    {
        $report = $this->report();
        $links = app(\App\Services\MonitoringReportLinkService::class);
        $member = $this->member(1);
        $this->actingAs($member);
        $report->versions()->delete();
        $original = $links->issue($report, $member->id);
        $monev = \App\Models\Monev::where('legacy_report_id', $report->id)->firstOrFail();
        $this->assertDatabaseHas('monitoring_report_links', ['id' => $original['link']->id, 'monev_id' => $monev->id]);
        $originalUrl = route('monitoring-akreditasi.public.form', $original['token']);
        $original['link']->update(['expires_at' => now()->subMinute()]);
        $this->getJson($originalUrl)->assertStatus(410);

        $replacement = $links->issue($report, $member->id);
        $this->getJson($originalUrl)->assertNotFound();
        $replacementUrl = route('monitoring-akreditasi.public.form', $replacement['token']);
        $this->get($replacementUrl)->assertOk();
        $links->delete($replacement['link'], $member->id);
        $this->assertDatabaseHas('monitoring_report_link_audits', [
            'monitoring_report_link_id' => $replacement['link']->id, 'action' => 'deleted', 'monev_id' => $monev->id,
        ]);
        $this->getJson($replacementUrl)->assertNotFound();
        $this->get(route('monitoring-akreditasi.edit', $report))->assertOk();
    }

    public function test_new_normalized_draft_uses_uuid_and_cannot_overwrite_an_existing_draft(): void
    {
        config(['monev.use_normalized_reports' => true]);
        $this->report();
        DB::table('mt_jenis_pengajuans')->insert(['id' => 2, 'nama' => 'Statistik']);
        DB::table('monitoring_accreditations')->insert([
            'profile_id' => 1, 'jenis_pengajuan_id' => 2, 'valid_from' => '2025-01-01',
            'valid_until' => '2027-01-01', 'certificate_number' => 'UJI', 'predicate' => 'A',
        ]);
        $payload = ['jenis_pengajuan_id' => 2, 'report_year' => 2026, 'answers' => [24 => 'Draf baru']];
        $response = $this->actingAs($this->member(1))->postJson(route('monitoring-akreditasi.store'), $payload);
        $report = \App\Models\Monev::firstOrFail();
        $response->assertOk()->assertJsonPath('edit_url', route('monitoring-akreditasi.edit', $report));
        $this->get($response->json('edit_url'))->assertOk()->assertSee('Draf baru');
        $payload['answers'][24] = 'Jawaban pengganti';
        $this->postJson(route('monitoring-akreditasi.store'), $payload)->assertStatus(409);
        $this->assertDatabaseCount('tr_monev', 1);
        $this->assertDatabaseCount('monitoring_reports', 1);
        $this->assertSame('Draf baru', app(\App\Services\MonitoringReportService::class)->answersForReport($report)[24]);
        $links = app(\App\Services\MonitoringReportLinkService::class);
        $issued = $links->issue($report, $this->app['auth']->id());
        $this->assertDatabaseHas('monitoring_report_links', ['id' => $issued['link']->id, 'monev_id' => $report->id, 'monitoring_report_id' => null]);
        $url = route('monitoring-akreditasi.public.form', $issued['token']);
        $this->get($url)->assertOk()->assertSee('Draf baru');
        $issued['link']->update(['expires_at' => now()->subMinute()]);
        $this->getJson($url)->assertStatus(410);
        $links->updateExpiry($issued['link'], $this->app['auth']->id(), now('Asia/Jakarta')->addDay()->format('Y-m-d H:i:s'));
        $this->get($url)->assertOk();
        $replacement = $links->issue($report, $this->app['auth']->id());
        $this->getJson($url)->assertNotFound();
        $links->delete($replacement['link'], $this->app['auth']->id());
        $this->getJson(route('monitoring-akreditasi.public.form', $replacement['token']))->assertNotFound();
    }
}
