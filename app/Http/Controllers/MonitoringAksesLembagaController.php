<?php

namespace App\Http\Controllers;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class MonitoringAksesLembagaController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'is.sekretariat']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'profile_id' => ['required', 'integer', Rule::exists('tb_profile_lembagas', 'id')],
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 4)->where('id_profile', $request->input('profile_id'))],
        ]);

        abort_if($request->session()->has('original_user_id'), 403);
        $user = User::whereKey($data['user_id'])->where('role', 4)->where('id_profile', $data['profile_id'])->firstOrFail();
        abort_unless(Profile::whereKey($data['profile_id'])->exists(), 404);

        $request->session()->put('original_user_id', Auth::id());
        $request->session()->put('impersonation_return', 'monitoring-evaluasi');
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('monitoring-akreditasi.global');
    }
}
