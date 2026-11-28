<?php

namespace App\Http\Controllers;

use App\Models\MonitoringReport;
use App\Models\MonitoringReportingPeriod;
use App\Models\Monev;
use App\Models\Profile;
use App\Services\MonitoringReportService;
use App\Services\MonitoringReportLinkService;
use Illuminate\Http\Request;

class MonitoringAkreditasiController extends Controller
{
    private $service;

    public function __construct(MonitoringReportService $service)
    {
        $this->service = $service;
        $this->middleware('auth');
        $this->middleware('is.lembaga')->except('global');
    }

    public function global()
    {
        abort_unless(in_array((int) auth()->user()->role, [2, 4], true), 403);
        if ((int) auth()->user()->role === 2) {
            $profiles = Profile::with(['pic' => fn ($query) => $query->where('role', 4)->select('id', 'id_profile', 'name', 'email')])
                ->orderBy('nama_lembaga')->get(['id', 'nama_lembaga']);
            return response()->view('sekretariat.monitoring-akses-lembaga', compact('profiles'))
                ->header('Cache-Control', 'no-store, private');
        }
        $period = MonitoringReportingPeriod::global();
        $at = now();
        $state = $period?->stateAt($at);
        if (in_array($state, ['upcoming', 'closed'], true)) {
            return $this->outsidePeriod($period, $state);
        }
        $profile = $this->service->profileForUser(auth()->id());
        $programs = collect();
        $notice = null;

        if (!$profile) {
            $notice = 'Profil lembaga belum terhubung. Hubungi sekretariat untuk memperbarui akun Anda.';
        } elseif ($period && $state !== 'upcoming') {
            $reports = $this->service->reportQuery()
                ->where('profile_id', $profile->id)->where('report_year', $period->report_year)
                ->get()->keyBy('jenis_pengajuan_id');
            $programs = $this->service->programsFor($profile, $period->report_year)
                ->unique('jenis_pengajuan_id')->map(function ($accreditation) use ($reports, $period, $at) {
                    $programId = $accreditation->jenis_pengajuan_id;
                    $report = $reports->get($programId);
                    $access = $this->service->reportAccess($period, $report, $at);
                    if ($access === 'closed') {
                        [$status, $label, $url] = ['Belum dibuat', null, null];
                    } elseif ($access === 'closed_submitted' || $report?->status === 'submitted') {
                        [$status, $label, $url] = ['Terkirim', 'Lihat Laporan', route('monitoring-akreditasi.view', $report)];
                    } elseif ($report) {
                        $status = $report->status === 'revision_draft' ? 'Draf Revisi' : ($report->edit_version > 1 ? 'Draf' : 'Belum dibuat');
                        $label = $status === 'Belum dibuat' ? 'Buat Laporan' : 'Lanjutkan Draf';
                        $url = route('monitoring-akreditasi.edit', $report);
                    } else {
                        [$status, $label, $url] = ['Belum dibuat', 'Buat Laporan', route('monitoring-akreditasi.create', [
                            'year' => $period->report_year, 'program' => $programId,
                        ])];
                    }

                    return ['name' => $accreditation->jenisPengajuan?->nama, 'status' => $status, 'label' => $label, 'url' => $url];
                });

            if ($programs->isEmpty()) {
                $notice = 'Belum ada program terakreditasi untuk lembaga Anda pada tahun ini.';
            } elseif ($state === 'open' && $programs->count() === 1) {
                return redirect()->to($programs->first()['url'])->header('Cache-Control', 'no-store, private');
            }
        }

        return response()->view('lembaga.monitoring-akreditasi.period', compact('period', 'state', 'notice', 'programs'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function publicForm(string $token, MonitoringReportLinkService $links)
    {
        $link = $links->findActive($token);
        $report = $links->linkedReport($link);
        $this->authorizeReport($report);
        $period = $this->service->periodForYear($report->report_year);
        $access = $this->service->reportAccess($period, $report, now());
        if ($response = $this->unavailableForm($period, $access, $report)) {
            return $response;
        }
        $accreditation = $this->service->programsFor($report->profile, $report->report_year)->firstWhere('jenis_pengajuan_id', $report->jenis_pengajuan_id);
        $answers = array_replace($this->identityAnswers($report->profile, $accreditation, $report->report_year), $this->editableAnswers($report));
        return response()->view('lembaga.monitoring-akreditasi.public-form', [
            'profile' => $report->profile, 'report' => $report, 'accreditations' => $this->service->programsFor($report->profile, $report->report_year),
            'answers' => $answers, 'year' => $report->report_year, 'token' => $token, 'link' => $link, 'accreditation' => $accreditation,
            'lateDeadline' => $access === 'late_draft' ? $period->closes_at : null,
            'questionnaireQuestions' => $this->service->questionnaireQuestions($report),
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function publicDraft(Request $request, string $token, MonitoringReportLinkService $links)
    {
        $link = $links->findActive($token);
        $report = $links->linkedReport($link);
        $this->authorizeReport($report);
        $data = $this->validateReport($request, $report->report_year, $report->jenis_pengajuan_id);
        $answers = $this->lockIdentityAnswers($data['answers'] ?? [], $report->profile, $report->jenis_pengajuan_id, $report->report_year);
        $report = $this->saveDraft($request, $report, $answers, 'secretariat_link');
        return response()->json(['ok' => true, 'edit_version' => $report->edit_version])->header('Cache-Control', 'no-store, private');
    }

    public function publicSubmit(Request $request, string $token, MonitoringReportLinkService $links)
    {
        $link = $links->findActive($token);
        $report = $links->linkedReport($link);
        $this->authorizeReport($report);
        $data = $this->validateReport($request, $report->report_year, $report->jenis_pengajuan_id, true, $report);
        $answers = $this->lockIdentityAnswers($data['answers'], $report->profile, $report->jenis_pengajuan_id, $report->report_year);
        $report = $this->submitReport($request, $report, $answers, 'secretariat_link');
        return response()->json($this->submittedPayload($report))
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    private function profile(): Profile
    {
        return $this->service->profileForUser(auth()->id()) ?? abort(403, 'Profil lembaga belum terhubung.');
    }

    public function index(Request $request)
    {
        $profile = $this->profile();
        $year = (int) $request->input('year', now()->year);
        $reports = $this->service->reportQuery()->with('jenisPengajuan')
            ->where('profile_id', $profile->id)->when($request->program, fn ($q, $v) => $q->where('jenis_pengajuan_id', $v))
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))->orderByDesc('report_year')->get();
        $periods = MonitoringReportingPeriod::whereIn('report_year', $reports->pluck('report_year')->push($year)->unique())
            ->get()->keyBy('report_year');
        $at = now();
        $accessByReport = $reports->mapWithKeys(fn ($report) => [
            $report->getKey() => $this->service->reportAccess($periods->get($report->report_year), $report, $at),
        ]);
        $canCreate = $this->service->reportAccess($periods->get($year), null, $at) === 'open';
        return view('lembaga.monitoring-akreditasi.index', compact('profile', 'reports', 'year', 'accessByReport', 'canCreate'));
    }

    public function create(Request $request)
    {
        $profile = $this->profile(); $year = (int) $request->input('year', now()->year);
        $period = $this->service->periodForYear($year);
        $accreditations = $this->service->programsFor($profile, $year);
        $accreditation = null;
        $data = $request->validate(['program' => 'sometimes|required|integer']);
        $report = null;
        if (isset($data['program'])) {
            $accreditation = $accreditations->firstWhere('jenis_pengajuan_id', $data['program']) ?? abort(403);
            $report = $this->service->reportQuery()->where([
                'profile_id' => $profile->id, 'report_year' => $year, 'jenis_pengajuan_id' => $accreditation->jenis_pengajuan_id,
            ])->first();
        }
        $access = $this->service->reportAccess($period, $report, now());
        if ($response = $this->unavailableForm($period, $access, $report)) {
            return $response;
        }
        if ($report) {
            return redirect()->route($report->status === 'submitted' ? 'monitoring-akreditasi.view' : 'monitoring-akreditasi.edit', $report);
        }

        return view('lembaga.monitoring-akreditasi.form', [
            'profile' => $profile, 'report' => null, 'accreditations' => $accreditations, 'accreditation' => $accreditation,
            'answers' => $this->identityAnswers($profile, $accreditation, $year), 'year' => $year,
            'questionnaireQuestions' => $this->service->questionnaireQuestions(),
        ]);
    }

    private function identityAnswers(Profile $profile, $accreditation, int $year): array
    {
        return [1 => $profile->nama_lembaga, 2 => $accreditation?->jenisPengajuan?->nama, 3 => $profile->alamat_lembaga,
            4 => $profile->telepon, 5 => $profile->email, 6 => $profile->website, 7 => $accreditation?->certificate_number,
            8 => $accreditation?->predicate, 9 => $year];
    }

    private function lockIdentityAnswers(array $answers, Profile $profile, int $programId, int $year): array
    {
        $accreditation = $this->service->programsFor($profile, $year)->firstWhere('jenis_pengajuan_id', $programId);
        foreach ([1, 2, 7, 8, 9] as $number) $answers[$number] = $this->identityAnswers($profile, $accreditation, $year)[$number] ?? null;
        return $answers;
    }

    public function store(Request $request)
    {
        $profile = $this->profile();
        $data = $this->validateReport($request);
        abort_unless($this->service->programsFor($profile, (int) $data['report_year'])->contains('jenis_pengajuan_id', (int) $data['jenis_pengajuan_id']), 403);
        $data['answers'] = $this->lockIdentityAnswers($data['answers'] ?? [], $profile, (int) $data['jenis_pengajuan_id'], (int) $data['report_year']);
        if (config('monev.use_normalized_reports')) {
            $report = $this->service->startMonevDraft($profile, $data['jenis_pengajuan_id'], $data['report_year'], $data['answers']);
        } else {
            $report = $this->service->startLegacyDraft($profile, $data['jenis_pengajuan_id'], $data['report_year'], $data['answers'], auth()->id());
        }
        if ($request->expectsJson()) return response()->json(['ok' => true, 'edit_version' => $report->edit_version, 'edit_url' => route('monitoring-akreditasi.edit', $report)]);
        return redirect()->route('monitoring-akreditasi.edit', $report)->with('success', 'Draf monitoring berhasil disimpan.');
    }

    public function edit(string $report)
    {
        $report = $this->service->resolveReport($report);
        $this->authorizeReport($report); $profile = $this->profile();
        $period = $this->service->periodForYear($report->report_year);
        $access = $this->service->reportAccess($period, $report, now());
        if ($response = $this->unavailableForm($period, $access, $report)) {
            return $response;
        }
        $accreditation = $this->service->programsFor($profile, $report->report_year)->firstWhere('jenis_pengajuan_id', $report->jenis_pengajuan_id);
        return view('lembaga.monitoring-akreditasi.form', [
            'profile' => $profile, 'report' => $report, 'accreditation' => $accreditation,
            'answers' => array_replace($this->identityAnswers($profile, $accreditation, $report->report_year), $this->editableAnswers($report)),
            'year' => $report->report_year, 'questionnaireQuestions' => $this->service->questionnaireQuestions($report),
            'lateDeadline' => $access === 'late_draft' ? $period->closes_at : null,
        ]);
    }

    public function view(string $report)
    {
        $report = $this->service->resolveReport($report);
        $this->authorizeReport($report);
        $profile = $this->profile();
        $period = $this->service->periodForYear($report->report_year);
        $access = $this->service->reportAccess($period, $report, now());
        if ($access === 'closed') {
            return $this->unavailableForm($period, $access, $report);
        }
        $accreditation = $this->service->programsFor($profile, $report->report_year)->firstWhere('jenis_pengajuan_id', $report->jenis_pengajuan_id);
        $reportAnswers = $access === 'closed_submitted'
            ? $this->service->latestSubmission($report)?->answers
            : $this->editableAnswers($report);
        $answers = array_replace($this->identityAnswers($profile, $accreditation, $report->report_year), $reportAnswers ?? []);
        $canEdit = in_array($access, ['open', 'late_draft'], true);
        $displayStatus = $access === 'closed_submitted' ? 'submitted' : $report->status;
        $questionnaire = $this->service->questionnaireForReport($report);
        $questions = $this->service->reportQuestions($report);
        return view('lembaga.monitoring-akreditasi.view', compact(
            'report', 'profile', 'accreditation', 'answers', 'canEdit', 'displayStatus', 'questionnaire', 'questions',
        ));
    }

    public function reset(Request $request, string $report)
    {
        $report = $this->service->resolveReport($report);
        $this->authorizeReport($report);
        if ($report instanceof Monev) {
            $data = $request->validate(['edit_version' => 'required|integer|min:1']);
            $this->service->resetMonev($report, (int) $data['edit_version']);
        } else {
            $this->service->resetAnswers($report, auth()->id());
        }
        return redirect()->route('monitoring-akreditasi.view', $report)->with('success', 'Jawaban berhasil direset. Laporan kembali menjadi draf.');
    }

    public function update(Request $request, string $report)
    {
        $report = $this->service->resolveReport($report);
        $this->authorizeReport($report); $data = $this->validateReport($request, $report->report_year, $report->jenis_pengajuan_id);
        $data['answers'] = $this->lockIdentityAnswers($data['answers'] ?? [], $this->profile(), $report->jenis_pengajuan_id, $report->report_year);
        $report = $this->saveDraft($request, $report, $data['answers'], 'account');
        if ($request->expectsJson()) return response()->json(['ok' => true, 'edit_version' => $report->edit_version]);
        return back()->with('success', 'Draf monitoring berhasil disimpan.');
    }

    public function submit(Request $request, string $report)
    {
        $report = $this->service->resolveReport($report);
        $this->authorizeReport($report); $data = $this->validateReport($request, $report->report_year, $report->jenis_pengajuan_id, true, $report);
        $data['answers'] = $this->lockIdentityAnswers($data['answers'] ?? [], $this->profile(), $report->jenis_pengajuan_id, $report->report_year);
        $report = $this->submitReport($request, $report, $data['answers'], 'account');
        if ($request->expectsJson()) return response()->json($this->submittedPayload($report));
        return redirect()->route('monitoring-akreditasi.index')->with('success', 'Laporan monitoring berhasil dikirim.');
    }

    private function unavailableForm(?MonitoringReportingPeriod $period, string $access, MonitoringReport|Monev|null $report)
    {
        if ($access === 'closed_submitted') {
            return redirect()->route('monitoring-akreditasi.view', $report)->header('Cache-Control', 'no-store, private');
        }
        if (in_array($access, ['upcoming', 'closed'], true)) {
            return $this->outsidePeriod($period, $access);
        }

        return null;
    }

    private function outsidePeriod(MonitoringReportingPeriod $period, string $state)
    {
        $schedule = $state === 'upcoming' ? $period->opens_at : $period->closes_at;
        $message = ($state === 'upcoming' ? 'Pelaporan dibuka pada ' : 'Pelaporan ditutup pada ')
            . $schedule->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB.';

        return response()->view('errors.error', [
            'code' => 403,
            'title' => 'Di Luar Periode Pelaporan',
            'message' => $message,
        ], 403)->header('Cache-Control', 'no-store, private');
    }

    private function submittedPayload(MonitoringReport|Monev $report): array
    {
        $payload = ['ok' => true, 'message' => 'Laporan berhasil dikirim.', 'edit_version' => $report->edit_version];
        $period = $this->service->periodForYear($report->report_year);
        if ($this->service->reportAccess($period, $report, now()) === 'closed_submitted') {
            $payload['view_url'] = route('monitoring-akreditasi.view', $report);
        }

        return $payload;
    }

    private function editableAnswers(MonitoringReport|Monev $report): array
    {
        $answers = $this->service->answersForReport($report);
        if ($answers !== null || $report instanceof Monev) {
            return $answers ?? [];
        }
        $version = $report->versions()->when($report->submitted_version, fn ($q) => $q->where('version', $report->submitted_version), fn ($q) => $q->latest('version'))->first()
            ?: $report->versions()->latest('version')->first();
        return $version?->answers ?? [];
    }

    private function saveDraft(Request $request, MonitoringReport|Monev $report, array $answers, string $channel): MonitoringReport|Monev
    {
        $revision = (int) $request->input('edit_version');
        return $report instanceof Monev
            ? $this->service->writeMonevDraft($report, $answers, $revision)
            : $this->service->saveDraft($report, $answers, $request->user()->id, $channel, $revision);
    }

    private function submitReport(Request $request, MonitoringReport|Monev $report, array $answers, string $channel): MonitoringReport|Monev
    {
        $revision = (int) $request->input('edit_version');
        return $report instanceof Monev
            ? $this->service->submitMonev($report, $answers, $report->profile, $request->user()->id, $channel, $revision)
            : $this->service->submit($report, $answers, $report->profile, $request->user()->id, $channel, $revision);
    }

    private function authorizeReport(MonitoringReport|Monev $report): void
    { if ($report->profile_id !== $this->profile()->id) abort(403); }

    private function validateReport(Request $request, ?int $fixedYear = null, ?int $fixedProgram = null, bool $submit = false, MonitoringReport|Monev|null $report = null): array
    {
        $rules = ['jenis_pengajuan_id' => 'required|integer', 'report_year' => 'required|integer|min:2020|max:9999', 'answers' => 'sometimes|array', 'answers.*' => 'nullable', 'edit_version' => 'nullable|integer|min:1'];
        $data = $request->validate($rules); $data['jenis_pengajuan_id'] = $fixedProgram ?? $data['jenis_pengajuan_id']; $data['report_year'] = $fixedYear ?? $data['report_year'];
        if ($data['report_year'] > now()->year && !$this->service->periodForYear($data['report_year'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['report_year' => 'Periode untuk tahun ini belum dijadwalkan.']);
        }
        if ($submit) {
            $questions = $this->service->questionnaireQuestions($report);
            $answers = $data['answers'] ?? [];
            $rules = [];
            foreach (range(1, 26) as $question) $rules[$question] = 'required';
            $rules[6] = 'nullable|string|max:5000';
            $rules['has_training'] = 'required|in:Ya,Tidak';
            foreach ([10, 11] as $question) $rules[$question] = 'required|integer|min:0';
            $rules[12] = ['required', 'array'];
            $rules['12.internal'] = 'required|integer|min:0';
            $rules['12.external'] = 'required|integer|min:0';
            $singleChoice = [
                13 => ['Sesuai', 'Ada modifikasi minor', 'Tidak sesuai'],
                15 => ['Sangat memuaskan', 'Memuaskan', 'Cukup memuaskan', 'Tidak lulus'],
                16 => ['Sangat baik', 'Baik', 'Kurang baik', 'Tidak baik'],
                19 => ['Lengkap', 'Sebagian', 'Tidak ada'],
                20 => ['Sudah dilakukan', 'Belum dilakukan'],
                21 => ['Terpenuhi', 'Sebagian', 'Tidak terpenuhi'],
                22 => ['Sangat puas', 'Puas', 'Cukup', 'Kurang'],
                23 => ['Ada', 'Tidak ada'],
            ];
            foreach ($singleChoice as $question => $choices) {
                $rules[$question] = ['required', \Illuminate\Validation\Rule::in($questions->get($question)?->opsi ?? $choices)];
            }
            $multipleChoice = [
                14 => ['Tatap muka', 'Daring', 'Blended learning'],
                17 => ['Internal', 'Eksternal'],
                18 => ['Widyaiswara', 'Pejabat Struktural', 'Fungsional Lainnya'],
            ];
            foreach ($multipleChoice as $question => $choices) {
                $rules[$question] = 'required|array|min:1';
                $rules[$question . '.*'] = ['required', 'string', \Illuminate\Validation\Rule::in($questions->get($question)?->opsi ?? $choices)];
            }
            foreach ([24, 25, 26] as $question) $rules[$question] = 'required|string|max:5000';
            $rules['23_keterangan'] = 'nullable|required_if:23,Ada|string|max:5000';
            if (($answers['has_training'] ?? null) === 'Ya') {
                $rules[10] = 'required|integer|min:1';
            } else {
                foreach (range(10, 23) as $question) $rules[$question] = 'nullable';
                $rules['12.internal'] = 'nullable';
                $rules['12.external'] = 'nullable';
                foreach ([14, 17, 18] as $question) $rules[$question . '.*'] = 'nullable';
                $rules['23_keterangan'] = 'nullable';
            }
            $answerRules = [];
            foreach ($rules as $key => $rule) {
                $answerRules['answers.' . $key] = $rule;
            }
            validator(['answers' => $answers], $answerRules)->validate();
            if (($answers['has_training'] ?? null) === 'Ya' && (int) $answers[12]['internal'] + (int) $answers[12]['external'] !== (int) $answers[11]) {
                throw \Illuminate\Validation\ValidationException::withMessages(['answers.12' => 'Jumlah peserta internal dan eksternal jika dijumlahkan harus sama dengan jumlah peserta pada pertanyaan nomor 11.']);
            }
            $data['answers'] = $answers;
        }
        return $data;
    }
}
