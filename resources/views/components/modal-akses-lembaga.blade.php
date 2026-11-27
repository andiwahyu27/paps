@props(['profiles'])

<div class="modal fade" id="modalAksesLembaga" tabindex="-1" aria-labelledby="modalAksesLembagaTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalAksesLembagaTitle">Akses sebagai Lembaga</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form action="{{ route('monitoring-evaluasi.akses-lembaga') }}" method="POST" id="akses-lembaga-form">
                @csrf
                <div class="modal-body">
                    <p class="text-muted">Anda akan masuk sebagai akun PIC yang dipilih. Akun tersebut dapat menyimpan draf dan mengirim laporan sesuai hak aksesnya.</p>
                    <label for="cari-lembaga-monev" class="form-label">Cari lembaga</label>
                    <input type="search" id="cari-lembaga-monev" class="form-control mb-3" placeholder="Ketik nama lembaga">
                    <label for="profil-lembaga-monev" class="form-label">Lembaga</label>
                    <select name="profile_id" id="profil-lembaga-monev" class="form-select mb-2" required>
                        <option value="">Pilih lembaga</option>
                        @foreach ($profiles as $profile)
                            <option value="{{ $profile->id }}" data-pics="{{ $profile->pic->map(fn ($pic) => ['id' => $pic->id, 'name' => $pic->name, 'email' => $pic->email])->toJson() }}" {{ old('profile_id') == $profile->id ? 'selected' : '' }}>{{ $profile->nama_lembaga }}</option>
                        @endforeach
                    </select>
                    @error('profile_id')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                    <p id="pic-kosong-monev" class="text-muted small" hidden>Belum ada akun PIC lembaga</p>
                    <label for="pic-lembaga-monev" class="form-label">Akun PIC</label>
                    <select name="user_id" id="pic-lembaga-monev" class="form-select" required data-selected="{{ old('user_id') }}">
                        <option value="">Pilih akun PIC</option>
                    </select>
                    @error('user_id')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="masuk-sebagai-lembaga" disabled>Masuk sebagai Lembaga</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const search = document.getElementById('cari-lembaga-monev');
    const profile = document.getElementById('profil-lembaga-monev');
    const pic = document.getElementById('pic-lembaga-monev');
    const empty = document.getElementById('pic-kosong-monev');
    const submit = document.getElementById('masuk-sebagai-lembaga');
    const options = Array.from(profile.options).slice(1);
    function refresh() {
        const selected = profile.selectedOptions[0];
        const accounts = selected?.dataset.pics ? JSON.parse(selected.dataset.pics) : [];
        pic.replaceChildren(new Option('Pilih akun PIC', ''));
        accounts.forEach(account => pic.add(new Option(`${account.name} (${account.email || 'Tanpa email'})`, account.id)));
        if (pic.dataset.selected && accounts.some(account => String(account.id) === pic.dataset.selected)) {
            pic.value = pic.dataset.selected;
        }
        pic.dataset.selected = '';
        empty.hidden = !profile.value || accounts.length > 0;
        submit.disabled = !profile.value || !pic.value;
    }
    search.addEventListener('input', () => {
        const query = search.value.trim().toLocaleLowerCase();
        options.forEach(option => { option.hidden = !option.text.toLocaleLowerCase().includes(query) && !option.selected; });
    });
    profile.addEventListener('change', refresh);
    pic.addEventListener('change', () => { submit.disabled = !profile.value || !pic.value; });
    refresh();
});
</script>
