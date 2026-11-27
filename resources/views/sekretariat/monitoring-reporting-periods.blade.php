<div class="card mb-4">
    <div class="card-body">
        <h5>Periode Pelaporan</h5>
        <div class="input-group mb-3">
            <input type="url" id="global-report-url" class="form-control" aria-label="URL pelaporan" readonly
                value="{{ route('monitoring-akreditasi.global') }}">
            <button type="button" class="btn btn-outline-primary" id="copy-global-report-url">Salin Link Pelaporan</button>
        </div>
        <p id="global-report-url-status" role="status" class="small mb-2" hidden></p>
        @if (!$globalPeriod)
            <p class="text-warning">Status: link pelaporan global tidak aktif. URL tetap dapat disalin.</p>
        @else
            <p class="text-success">Status: link global menuju periode {{ $globalPeriod->report_year }}.</p>
        @endif
        @if ($editingPeriod)
            <div class="alert alert-info d-flex justify-content-between align-items-center" id="period-edit-heading" tabindex="-1">
                <span>Mengedit periode {{ $editingPeriod->report_year }}</span>
                <a href="{{ route('monitoring-evaluasi') }}" class="btn btn-sm btn-outline-secondary">Batal Edit</a>
            </div>
        @endif
        <form method="POST" action="{{ route('monitoring-evaluasi.period.save') }}" class="row g-3 align-items-end" id="period-form">
            @csrf
            @if ($editingPeriod)<input type="hidden" name="edit_period_id" value="{{ $editingPeriod->id }}">@endif
            <div class="col-md-2">
                <label for="period-year" class="form-label">Tahun</label>
                <input type="number" id="period-year" name="report_year" min="2020" max="9999" class="form-control"
                    value="{{ old('report_year', $editingPeriod?->report_year ?? $year) }}" {{ $editingPeriod ? 'readonly' : '' }} required>
                @error('report_year')<div class="text-danger small">{{ $message }}</div>@enderror
                @error('edit_period_id')<div class="text-danger small">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label for="period-opens" class="form-label">Buka (WIB)</label>
                <input type="datetime-local" id="period-opens" name="opens_at" class="form-control"
                    value="{{ old('opens_at', $editingPeriod?->opens_at->timezone('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" required>
                @error('opens_at')<div class="text-danger small">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label for="period-closes" class="form-label">Tutup (WIB)</label>
                <input type="datetime-local" id="period-closes" name="closes_at" class="form-control"
                    value="{{ old('closes_at', $editingPeriod?->closes_at->timezone('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" required>
                @error('closes_at')<div class="text-danger small">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-auto">
                <div class="form-check mb-2">
                    <input type="hidden" name="activate" value="0">
                    <input type="checkbox" class="form-check-input" name="activate" id="period-activate" value="1" {{ old('activate', $editingPeriod && $editingPeriod->id === $globalPeriod?->id ? '1' : '0') == '1' ? 'checked' : '' }}>
                    <label class="form-check-label" for="period-activate">Jadikan tujuan link global</label>
                </div>
                @error('activate')<div class="text-danger small">{{ $message }}</div>@enderror
            </div>
            <div class="col-12"><small class="text-muted">Lepas centang lalu simpan untuk menonaktifkan link global pada periode ini. Jadwal dan laporan tetap tersimpan.</small></div>
            <div class="col-md-auto">
                <button class="btn btn-primary">Simpan Periode</button>
            </div>
        </form>
        @if ($periods->isNotEmpty())
            <div class="table-responsive mt-3">
                <table class="table">
                    <thead><tr><th>Tahun</th><th>Buka (WIB)</th><th>Tutup (WIB)</th><th>Status Jadwal</th><th>Aksi</th></tr></thead>
                    <tbody>
                        @foreach ($periods as $period)
                            <tr>
                                <td>{{ $period->report_year }}
                                    @if ($globalPeriod?->id === $period->id)<span class="badge bg-primary">Tujuan link global</span>@endif
                                </td>
                                <td>{{ $period->opens_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                                <td>{{ $period->closes_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                                <td>{{ ['upcoming' => 'Belum buka', 'open' => 'Terbuka', 'closed' => 'Ditutup'][$period->stateAt(now())] }}</td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-info" data-bs-toggle="modal" data-bs-target="#lihat-periode-{{ $period->id }}" aria-label="Lihat periode {{ $period->report_year }}">
                                            <i class="bx bx-show" aria-hidden="true"></i> Lihat
                                        </button>
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('monitoring-evaluasi', ['periode' => $period->report_year]) }}#period-form" aria-label="Edit periode {{ $period->report_year }}">
                                            <i class="bx bx-edit" aria-hidden="true"></i> Edit
                                        </a>
                                        @if ($globalPeriod?->id === $period->id)
                                            <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#tutup-link-periode-{{ $period->id }}" aria-label="Tutup link global periode {{ $period->report_year }}">
                                                <i class="bx bx-link-alt" aria-hidden="true"></i> Tutup Link Global
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @foreach ($periods as $period)
                <div class="modal fade" id="lihat-periode-{{ $period->id }}" tabindex="-1" aria-labelledby="lihat-periode-title-{{ $period->id }}" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered" role="document">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="lihat-periode-title-{{ $period->id }}">Periode {{ $period->report_year }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                            </div>
                            <div class="modal-body">
                                <dl class="row mb-0">
                                    <dt class="col-sm-5">Buka</dt><dd class="col-sm-7">{{ $period->opens_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</dd>
                                    <dt class="col-sm-5">Tutup</dt><dd class="col-sm-7">{{ $period->closes_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</dd>
                                    <dt class="col-sm-5">Status jadwal</dt><dd class="col-sm-7">{{ ['upcoming' => 'Belum buka', 'open' => 'Terbuka', 'closed' => 'Ditutup'][$period->stateAt(now())] }}</dd>
                                    <dt class="col-sm-5">Link global</dt><dd class="col-sm-7">{{ $globalPeriod?->id === $period->id ? 'Aktif menuju periode ini' : 'Tidak menuju periode ini' }}</dd>
                                </dl>
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button></div>
                        </div>
                    </div>
                </div>
                @if ($globalPeriod?->id === $period->id)
                    <div class="modal fade" id="tutup-link-periode-{{ $period->id }}" tabindex="-1" aria-labelledby="tutup-link-title-{{ $period->id }}" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered" role="document">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="tutup-link-title-{{ $period->id }}">Tutup Link Global Periode {{ $period->report_year }}?</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                                </div>
                                <div class="modal-body">URL tetap tersedia, tetapi tidak mengarah ke periode pelaporan sampai tujuan baru diaktifkan. Jadwal dan laporan tetap tersimpan.</div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                                    <form method="POST" action="{{ route('monitoring-evaluasi.period.close-global', $period) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-warning"><i class="bx bx-link-alt" aria-hidden="true"></i> Tutup Link Global</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            @endforeach
        @endif
    </div>
</div>
<script>
    @if ($editingPeriod)
    document.getElementById('period-edit-heading').focus({preventScroll: true});
    @endif
    document.getElementById('copy-global-report-url').addEventListener('click', async () => {
        const input = document.getElementById('global-report-url');
        const status = document.getElementById('global-report-url-status');
        status.hidden = false;
        try {
            await navigator.clipboard.writeText(input.value);
            status.textContent = 'Link pelaporan disalin.';
        } catch {
            input.focus();
            input.select();
            status.textContent = 'Salin URL dari kolom di atas.';
        }
    });
</script>
