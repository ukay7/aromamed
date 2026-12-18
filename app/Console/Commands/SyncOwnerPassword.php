<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SyncOwnerPassword extends Command
{
    protected $signature = 'clinic:sync-owner-password {email? : Owner email, needed only when there is more than one owner}';

    protected $description = 'Set the owner login password to CLINIC_OWNER_PASSWORD from .env';

    public function handle(): int
    {
        $password = (string) env('CLINIC_OWNER_PASSWORD');
        $minimum = app()->environment('local') ? 1 : 12;
        if (strlen($password) < $minimum) {
            $this->error("Set CLINIC_OWNER_PASSWORD in .env to at least {$minimum} characters, run config:clear, then try again. Nothing was changed.");

            return self::FAILURE;
        }

        $owners = DB::table('users')->where('is_org_owner', true)
            ->when($this->argument('email'), fn ($query, $email) => $query->where('email', mb_strtolower($email)))
            ->get(['id', 'email', 'password']);
        if ($owners->count() !== 1) {
            $this->error($owners->isEmpty() ? 'No matching owner account. Nothing was changed.' : 'More than one owner. Run again with an email: '.$owners->pluck('email')->implode(', '));

            return self::FAILURE;
        }

        $owner = $owners->first();
        if (Hash::check($password, $owner->password)) {
            $this->info("{$owner->email} already uses the password from .env.");

            return self::SUCCESS;
        }

        DB::table('users')->where('id', $owner->id)->update(['password' => Hash::make($password), 'remember_token' => null, 'updated_at' => now()]);
        DB::table('sessions')->where('user_id', $owner->id)->delete();
        $this->info("{$owner->email} now uses the password from .env. Earlier sessions were signed out.");

        return self::SUCCESS;
    }
}
