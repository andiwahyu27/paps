@props(['profiles'])

<style>
    #saran-lembaga-monev[hidden], #saran-lembaga-monev [hidden], #saran-kosong-monev[hidden] { display: none !important; }
</style>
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
                    <input type="search" id="cari-lembaga-monev" class="form-control" placeholder="Ketik nama lembaga" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="saran-lembaga-monev" value="{{ optional($profiles->firstWhere('id', old('profile_id')))->nama_lembaga }}">
                    <input name="profile_id" id="profil-lembaga-monev" type="hidden" value="{{ old('profile_id') }}">
                    <div id="saran-lembaga-monev" class="list-group mt-1 mb-3 overflow-auto" style="max-height: 220px" role="listbox" hidden>
                        @foreach ($profiles as $profile)
                            <button type="button" class="list-group-item list-group-item-action" role="option" data-profile-id="{{ $profile->id }}" data-pics="{{ $profile->pic->map(fn ($pic) => ['id' => $pic->id, 'name' => $pic->name, 'email' => $pic->email])->toJson() }}">{{ $profile->nama_lembaga }}</button>
                        @endforeach
                    </div>
                    <p id="saran-kosong-monev" class="text-muted small mb-3" hidden>Tidak ada lembaga yang cocok.</p>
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
    const suggestions = document.getElementById('saran-lembaga-monev');
    const noMatches = document.getElementById('saran-kosong-monev');
    const pic = document.getElementById('pic-lembaga-monev');
    const empty = document.getElementById('pic-kosong-monev');
    const submit = document.getElementById('masuk-sebagai-lembaga');
    const options = Array.from(suggestions.querySelectorAll('[data-profile-id]'));
    function refresh() {
        const selected = options.find(option => option.dataset.profileId === profile.value);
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
    function showSuggestions() {
        const query = search.value.trim().toLocaleLowerCase();
        let matches = 0;
        options.forEach(option => {
            option.hidden = !option.textContent.toLocaleLowerCase().includes(query);
            if (!option.hidden) matches++;
        });
        suggestions.hidden = !matches;
        noMatches.hidden = !!matches || !query;
        search.setAttribute('aria-expanded', String(!!matches));
    }
    search.addEventListener('input', () => {
        profile.value = '';
        refresh();
        showSuggestions();
    });
    search.addEventListener('focus', showSuggestions);
    search.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            suggestions.hidden = true;
            noMatches.hidden = true;
            search.setAttribute('aria-expanded', 'false');
        } else if (event.key === 'ArrowDown' && !suggestions.hidden) {
            event.preventDefault();
            options.find(option => !option.hidden)?.focus();
        }
    });
    suggestions.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const visible = options.filter(option => !option.hidden);
            const index = visible.indexOf(document.activeElement);
            visible[(index + (event.key === 'ArrowDown' ? 1 : -1) + visible.length) % visible.length]?.focus();
        } else if (event.key === 'Escape') {
            suggestions.hidden = true;
            search.focus();
        }
    });
    options.forEach(option => option.addEventListener('click', () => {
        profile.value = option.dataset.profileId;
        search.value = option.textContent.trim();
        suggestions.hidden = true;
        noMatches.hidden = true;
        search.setAttribute('aria-expanded', 'false');
        refresh();
        pic.focus();
    }));
    document.addEventListener('click', event => {
        if (!search.contains(event.target) && !suggestions.contains(event.target)) {
            suggestions.hidden = true;
            noMatches.hidden = true;
            search.setAttribute('aria-expanded', 'false');
        }
    });
    pic.addEventListener('change', () => { submit.disabled = !profile.value || !pic.value; });
    refresh();
});
</script>
