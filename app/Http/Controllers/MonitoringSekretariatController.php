<?php

namespace App\Http\Controllers;

use App\Models\MonitoringReport;
use App\Models\MonitoringAccreditation;
use App\Models\MonitoringReportLink;
use App\Models\MonitoringReportingPeriod;
use App\Models\Profile;
use App\Models\Monev;
use App\Services\MonitoringReportLinkService;
use App\Services\MonitoringReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MonitoringSekretariatController extends Controller
{
    private $monitoring;

    public function __construct(MonitoringReportService $monitoring)
    {
        $this->monitoring = $monitoring;
        $this->middleware(['auth', 'is.sekretariat']);
    }

    public function index(Request $request)
    {
        $year = (int) ($request->input('year') ?: now()->year);
        $normalized = config('monev.use_normalized_reports');
        $reports = $this->filteredReports($request)->with([
            'profile', 'jenisPengajuan', $normalized ? 'latestSubmission' : 'versions',
            'links' => fn ($query) => $query->latest('id'),
        ])->get();
        $trainingCounts = $reports->mapWithKeys(function ($report) {
            $submission = $this->monitoring->latestSubmission($report);
            return [$report->id => $submission ? (int) data_get($submission->answers, '10', 0) : null];
        });
        $stats = [
            'total' => $reports->count(),
            'submitted' => $reports->where('status', 'submitted')->count(),
            'draft' => $reports->whereIn('status', ['draft', 'revision_draft'])->count(),
            'training' => $trainingCounts->sum(),
        ];
        $accreditations = MonitoringAccreditation::with(['jenisPengajuan', 'profile'])
            ->whereDate('valid_from', '<=', ($year - 1) . '-12-31')->whereDate('valid_until', '>=', $year . '-01-01')
            ->when($request->program, fn ($query, $program) => $query->where('jenis_pengajuan_id', $program))
            ->when($request->search, fn ($query, $name) => $query->whereHas('profile', fn ($profile) => $profile->where('nama_lembaga', 'like', "%{$name}%")))
            ->get();
        foreach ($reports as $report) {
            $link = $report->links->first(fn ($item) => !$item->deleted_at);
            if ($link && $link->expires_at->gt(now())) $link->public_url = route('monitoring-akreditasi.public.form', app(\App\Services\MonitoringReportLinkService::class)->decrypt($link));
        }
        $periods = MonitoringReportingPeriod::orderByDesc('report_year')->get();
        $globalPeriod = MonitoringReportingPeriod::global();
        $editingPeriod = $request->old('edit_period_id')
            ? $periods->firstWhere('id', (int) $request->old('edit_period_id'))
            : $periods->firstWhere('report_year', $request->query('periode'));
        $reportYears = $periods->pluck('report_year')->merge(range(now()->year, 2020))->unique()->sortDesc();
        $profiles = Profile::with(['pic' => fn ($query) => $query->where('role', 4)->select('id', 'id_profile', 'name', 'email')])
            ->orderBy('nama_lembaga')->get(['id', 'nama_lembaga']);

        return view('sekretariat.monitoring-evaluasi', compact(
            'reports', 'stats', 'trainingCounts', 'accreditations', 'year', 'periods', 'globalPeriod', 'editingPeriod', 'reportYears', 'profiles',
        ));
    }

    public function savePeriod(Request $request)
    {
        $data = $request->validate([
            'report_year' => 'required|integer|min:2020|max:9999',
            'opens_at' => 'required|date_format:Y-m-d\TH:i',
            'closes_at' => 'required|date_format:Y-m-d\TH:i|after:opens_at',
            'activate' => 'sometimes|boolean',
            'edit_period_id' => 'nullable|integer|exists:monitoring_reporting_periods,id',
        ]);

        if (!empty($data['edit_period_id'])) {
            $editing = MonitoringReportingPeriod::findOrFail($data['edit_period_id']);
            if ($editing->report_year !== (int) $data['report_year']) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'report_year' => 'Tahun periode yang diedit tidak boleh diubah.',
                ]);
            }
        }

        $outcome = DB::transaction(function () use ($data) {
            $settings = MonitoringReportingPeriod::settings()->lockForUpdate()->first();
            $period = !empty($data['edit_period_id'])
                ? MonitoringReportingPeriod::findOrFail($data['edit_period_id'])
                : MonitoringReportingPeriod::firstOrNew(['report_year' => $data['report_year']]);
            $period->fill([
                'opens_at' => CarbonImmutable::parse($data['opens_at'], 'Asia/Jakarta')->utc()->toDateTimeString(),
                'closes_at' => CarbonImmutable::parse($data['closes_at'], 'Asia/Jakarta')->utc()->toDateTimeString(),
            ]);
            $period->save();
            if ($data['activate'] ?? false) {
                MonitoringReportingPeriod::settings()->update(['period_id' => $period->id]);
                return 'Tujuan link global berhasil diaktifkan untuk periode ' . $period->report_year . '.';
            }
            if ($settings?->period_id == $period->id) {
                MonitoringReportingPeriod::settings()->update(['period_id' => null]);
                return 'Periode berhasil disimpan dan tujuan link global dinonaktifkan.';
            }
            return 'Jadwal periode pelaporan berhasil disimpan.';
        }, 3);

        return redirect()->route('monitoring-evaluasi')->with('success', $outcome);
    }

    public function closeGlobalLink(MonitoringReportingPeriod $period)
    {
        $closed = DB::transaction(function () use ($period) {
            $settings = MonitoringReportingPeriod::settings()->lockForUpdate()->first();
            if ($settings?->period_id != $period->id) {
                return false;
            }

            MonitoringReportingPeriod::settings()->update(['period_id' => null]);
            return true;
        }, 3);

        return redirect()->route('monitoring-evaluasi')->with(
            $closed ? 'success' : 'warning',
            $closed
                ? 'Link global untuk periode ' . $period->report_year . ' ditutup. Jadwal dan laporan tetap tersimpan.'
                : 'Tujuan link global telah berubah. Muat ulang halaman sebelum menutupnya.'
        );
    }

    private function filteredReports(Request $request)
    {
        $model = config('monev.use_normalized_reports') ? Monev::class : MonitoringReport::class;
        return $model::query()
            ->when($request->year, fn ($q, $v) => $q->where('report_year', $v))
            ->when($request->program, fn ($q, $v) => $q->where('jenis_pengajuan_id', $v))
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->search, fn ($q, $v) => $q->whereHas('profile', fn ($p) => $p->where('nama_lembaga', 'like', "%{$v}%")))
            ->latest('report_year');
    }

    public function exportFiltered(Request $request)
    {
        $reports = $this->filteredReports($request)->with(['profile', 'jenisPengajuan'])->get();
        return $this->downloadReports($reports, 'monitoring-akreditasi-filter.csv');
    }

    public function generateLink(int $profile, int $program, int $year, Request $request, MonitoringReportLinkService $links)
    {
        $data = $request->validate(['expires_at' => 'nullable|date']);
        $this->authorizeAccreditation($profile, $program, $year);
        $issued = DB::transaction(function () use ($profile, $program, $year, $links, $data) {
            $report = $this->monitoring->reportForLink($profile, $program, $year);
            return $links->issue($report, auth()->id(), $data['expires_at'] ?? null);
        }, 3);
        return back()->with('generated_link', route('monitoring-akreditasi.public.form', $issued['token']))->with('success', 'Link monitoring berhasil dibuat.');
    }

    public function regenerateLink(string $report, Request $request, MonitoringReportLinkService $links)
    {
        $data = $request->validate(['expires_at' => 'nullable|date']);
        $issued = $links->issue($this->monitoring->resolveReport($report), auth()->id(), $data['expires_at'] ?? null);
        return back()->with('generated_link', route('monitoring-akreditasi.public.form', $issued['token']))->with('success', 'Link monitoring berhasil dibuat ulang.');
    }

    public function updateLinkExpiry(MonitoringReportLink $link, Request $request, MonitoringReportLinkService $links)
    {
        $data = $request->validate(['expires_at' => 'required|date|after:now']);
        $links->updateExpiry($link, auth()->id(), $data['expires_at']);
        return back()->with('success', 'Kedaluwarsa link berhasil diperbarui.');
    }

    public function deleteLink(MonitoringReportLink $link, MonitoringReportLinkService $links)
    {
        $links->delete($link, auth()->id());
        return back()->with('success', 'Link berhasil dihapus. Laporan tetap tersimpan.');
    }

    private function authorizeAccreditation(int $profileId, int $programId, int $year): void
    {
        abort_if($year < 2020 || $year > 9999 || ($year > now()->year && !$this->monitoring->periodForYear($year)), 422);
        abort_unless(MonitoringAccreditation::where('profile_id', $profileId)->where('jenis_pengajuan_id', $programId)
            ->whereDate('valid_from', '<=', ($year - 1) . '-12-31')->whereDate('valid_until', '>=', $year . '-01-01')->exists(), 404);
    }

    public function show(string $report)
    {
        $report = $this->monitoring->resolveReport($report);
        $report->load(['profile', 'jenisPengajuan']);
        $submission = $this->monitoring->latestSubmission($report);
        $submittedAt = $submission?->submitted_at ?? ($report instanceof Monev ? $report->submitted_at : null);
        $submitterId = $submission?->submitted_by ?? ($report instanceof Monev ? $report->submitted_by : null);
        $submitter = $submitterId ? \App\Models\User::find($submitterId) : null;
        $questionnaire = $this->monitoring->questionnaireForReport($report);
        $questions = $this->monitoring->reportQuestions($report);
        $answers = $this->reportAnswers($report);
        return view('sekretariat.monitoring-akreditasi-detail', compact('report', 'submission', 'submittedAt', 'submitter', 'questionnaire', 'questions', 'answers'));
    }

    public function destroy(string $report)
    {
        DB::transaction(function () use ($report) {
            $record = $this->monitoring->resolveReport($report);
            $record = $record->newQuery()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            $monev = $record instanceof Monev
                ? $record
                : Monev::where('legacy_report_id', $record->id)->lockForUpdate()->first();

            if ($monev) {
                DB::table('monitoring_report_link_audits')->where('monev_id', $monev->id)->delete();
                DB::table('monitoring_report_links')->where('monev_id', $monev->id)->delete();
                if (Schema::hasTable('monitoring_report_import_sources')) {
                    DB::table('monitoring_report_import_sources')->where('monev_id', $monev->id)->delete();
                }
                $monev->submissions()->delete();
                $monev->answers()->delete();
                $monev->delete();
            }

            if (Schema::hasTable('monitoring_reports')) {
                $legacyId = $record instanceof MonitoringReport ? $record->id : $record->legacy_report_id;
                if ($legacyId) {
                    MonitoringReport::whereKey($legacyId)->delete();
                }
            }
        }, 3);

        return redirect()->route('monitoring-evaluasi')->with('success', 'Laporan monitoring berhasil dihapus.');
    }

    public function export(string $report)
    {
        $report = $this->monitoring->resolveReport($report);
        $report->load(['profile', 'jenisPengajuan']);
        $name = trim(mb_strtolower(preg_replace('/[^\pL\pN]+/u', '-', $report->profile->nama_lembaga ?? 'lembaga')), '-');
        return $this->downloadReports([$report], 'monitoring-lapor-' . ($name ?: 'lembaga') . '-' . $report->report_year . '.csv');
    }

    private function reportAnswers(MonitoringReport|Monev $report): array
    {
        $answers = $this->monitoring->answersForReport($report);
        if ($report instanceof MonitoringReport) {
            return $answers ?? $report->versions()->latest('version')->first()?->answers ?? [];
        }

        $identity = $report->identity_snapshot;
        $accreditation = $report->accreditation_snapshot;
        return ($answers ?? []) + [
            1 => data_get($identity, 'nama_lembaga', $report->profile?->nama_lembaga),
            2 => data_get($identity, 'nama_program', $report->jenisPengajuan?->nama),
            3 => data_get($identity, 'alamat_lembaga', data_get($identity, 'alamat')),
            4 => data_get($identity, 'telepon'),
            5 => data_get($identity, 'email'),
            6 => data_get($identity, 'website'),
            7 => data_get($accreditation, 'certificate_number'),
            8 => data_get($accreditation, 'predicate'),
            9 => $report->report_year,
        ];
    }

    private function downloadReports(iterable $reports, string $filename)
    {
        return response()->streamDownload(function () use ($reports) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Nama Lembaga', 'Program', 'Tahun', 'Status Submit', 'No Pertanyaan', 'Pertanyaan', 'Jawaban']);
            foreach ($reports as $report) {
                $answers = $this->reportAnswers($report);
                foreach ($this->monitoring->reportQuestions($report) as $question) {
                    $value = data_get($answers, $this->monitoring->answerKey($question->kode));
                    if (in_array($question->kode, ['10', '11', '12a', '12b'], true) && is_numeric($value)) {
                        $value = (string) (int) $value;
                    }
                    fputcsv($handle, [
                        $this->safeCsvValue($report->profile->nama_lembaga ?? ''),
                        $this->safeCsvValue($report->jenisPengajuan->nama ?? ''),
                        $report->report_year, $report->status, $question->kode,
                        $this->safeCsvValue($question->pertanyaan ?? 'Pertanyaan ' . $question->kode),
                        $this->safeCsvValue(is_array($value) ? implode(', ', $value) : ($value ?? '')),
                    ]);
                }
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function safeCsvValue($value): string
    {
        $value = (string) $value;
        return preg_match('/^[=+\-@]/', $value) ? "'" . $value : $value;
    }
}
