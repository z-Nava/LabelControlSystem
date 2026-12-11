<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\RatingSsoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RatingSsoController extends Controller
{
    public function __construct(private readonly RatingSsoService $sso) {}

    public function authorize(Request $request): RedirectResponse
    {
        $data = $request->validate(['state' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/']]);
        $url = $this->sso->authorize($request->user(), $request->session()->get('auth_access_mode'), $data['state']);

        return redirect()->away($url)->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function exchange(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'state' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
        ]);

        return response()->json($this->sso->exchange($data['code'], $data['state']))->header('Cache-Control', 'no-store');
    }

    public function status(Request $request): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'min:1'], 'mode' => ['required', 'in:admin,label_room']]);

        return response()->json($this->sso->identityFor((int) $data['user_id'], $data['mode']))->header('Cache-Control', 'no-store');
    }
}
