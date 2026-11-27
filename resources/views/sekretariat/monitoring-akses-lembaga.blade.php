@extends('layouts.app-sekretariat')

@section('content')
<div class="container-xxl container-p-y">
    <div class="card">
        <div class="card-body">
            <h1 class="h4">Akses sebagai Lembaga</h1>
            <p>Pilih akun PIC untuk memeriksa pelaporan melalui link global.</p>
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalAksesLembaga">Pilih Akun Lembaga</button>
                <a href="{{ route('monitoring-evaluasi') }}" class="btn btn-outline-secondary">Kembali ke Monitoring &amp; Evaluasi</a>
            </div>
        </div>
    </div>
</div>
<x-modal-akses-lembaga :profiles="$profiles" />
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAksesLembaga')).show();
    });
</script>
@endpush
