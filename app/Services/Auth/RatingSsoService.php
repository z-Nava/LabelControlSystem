<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class RatingSsoService
{
    public function ensureConfigured(): void
    {
        $url = (string) config('services.rating_sso.url');
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $validScheme = $scheme === 'https' || ($scheme === 'http' && app()->environment(['local', 'testing']));
        abort_unless(config('services.rating_sso.enabled') && filter_var($url, FILTER_VALIDATE_URL) && $validScheme && strlen((string) config('services.rating_sso.secret')) >= 32, 503);
    }

    public function authorize(User $user, mixed $mode, string $state): string
    {
        $this->ensureConfigured();
        abort_unless($this->allowed($user, $mode), 403);

        $code = bin2hex(random_bytes(32));
        DB::table('rating_sso_codes')->where('expires_at', '<', now())->delete();
        DB::table('rating_sso_codes')->insert([
            'code_hash' => hash('sha256', $code),
            'state_hash' => hash('sha256', $state),
            'user_id' => $user->id,
            'access_mode' => $mode,
            'expires_at' => now()->addSeconds(60),
        ]);

        return rtrim(config('services.rating_sso.url'), '/').'/sso/callback?'.http_build_query([
            'code' => $code,
            'state' => $state,
        ]);
    }

    public function exchange(string $code, string $state): array
    {
        $record = DB::transaction(function () use ($code, $state) {
            $row = DB::table('rating_sso_codes')->where('code_hash', hash('sha256', $code))->lockForUpdate()->first();
            if (! $row || ! hash_equals($row->state_hash, hash('sha256', $state))) {
                return null;
            }
            DB::table('rating_sso_codes')->where('id', $row->id)->delete();

            return $row;
        });
        abort_unless($record && now()->lt($record->expires_at), 401);

        return $this->identityFor($record->user_id, $record->access_mode);
    }

    public function identityFor(int $userId, string $mode): array
    {
        $user = User::with('roles')->find($userId);
        abort_unless($this->allowed($user, $mode), 403);

        return ['id' => $user->id, 'employee_no' => $user->employee_no, 'name' => $user->name, 'mode' => $mode];
    }

    private function allowed(?User $user, mixed $mode): bool
    {
        if (! $user || ! $user->is_active) {
            return false;
        }

        return match ($mode) {
            'admin' => $user->hasRole('admin'),
            'label_room' => $user->hasLabelRoomModuleAccess('labels'),
            default => false,
        };
    }
}
