<?php

namespace App\Services;

use App\Models\CustomerAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Client accounts for the website. A new account gets a 6-digit code by email; once the code is
 * entered the email is verified and the account is linked to the client's records in every branch.
 */
class CustomerAccounts
{
    public const CODE_MINUTES = 20;

    /** SQL for the last ten digits of a client's phone, so "416-555-0142" and "4165550142" match. */
    public const PHONE_SQL = "right(regexp_replace(coalesce(phone, ''), '[^0-9]', ''), 10)";

    /** SQL for a client's first name in lower case. */
    public const FIRST_NAME_SQL = "lower(substring_index(trim(name), ' ', 1))";

    private const MAX_ATTEMPTS = 5;

    /**
     * @param  array{name: string, email: string, phone: string, password: string}  $data
     */
    public function register(int $organizationId, array $data): CustomerAccount
    {
        $email = Str::lower(trim($data['email']));
        $existing = CustomerAccount::where('organization_id', $organizationId)->where('email', $email)->first();
        if ($existing && $existing->isVerified()) {
            throw ValidationException::withMessages(['email' => 'There is already an account with this email. Sign in instead.']);
        }
        $account = $existing ?? new CustomerAccount;
        $account->fill(['organization_id' => $organizationId, 'name' => trim($data['name']), 'email' => $email, 'phone' => trim($data['phone']), 'password' => $data['password']])->save();

        return $account;
    }

    /**
     * Puts a new sign-up on the clinic's client list straight away, so staff can find the person and check
     * their email for them. When the clinic already has a client with this email, that record is left alone
     * until the email is verified; staff see the waiting sign-up on it.
     */
    public function addToClinic(CustomerAccount $account, ?string $branchSlug): void
    {
        $branches = DB::table('branches')->where('organization_id', $account->organization_id)->select('id');
        if (DB::table('clients')->whereIn('branch_id', $branches)->whereRaw('lower(email) = ?', [$account->email])->exists() || $this->bookedForThem($account)->exists()) {
            return;
        }
        $branch = DB::table('branches')->where('organization_id', $account->organization_id)->where('active', true)
            ->when($branchSlug, fn ($query, string $slug) => $query->orderByRaw('slug = ? desc', [$slug]))->orderBy('id')->value('id');
        if ($branch) {
            DB::table('clients')->insert([
                'branch_id' => $branch, 'client_number' => app(ClientNumbers::class)->take(), 'name' => $account->name, 'email' => $account->email,
                'phone' => $account->phone, 'status' => 'active', 'customer_account_id' => $account->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /**
     * The online account that goes with a client: the one it is linked to, or else a sign-up with the same
     * email that is not verified yet.
     */
    public static function accountForClient(object $client): ?object
    {
        if ($client->customer_account_id) {
            return DB::table('customer_accounts')->find($client->customer_account_id, ['id', 'name', 'email', 'email_verified_at', 'created_at']);
        }
        if (! $client->email) {
            return null;
        }
        $waiting = DB::table('customer_accounts')->where('organization_id', DB::table('branches')->where('id', $client->branch_id)->value('organization_id'))
            ->whereRaw('lower(email) = ?', [Str::lower(trim($client->email))])->whereNull('email_verified_at')->first(['id', 'name', 'email', 'email_verified_at', 'created_at']);
        if ($waiting) {
            $waiting->waiting = true;
        }

        return $waiting;
    }

    /** Emails a fresh code. Returns the code only where emails are not really sent (local testing), so it can be shown on screen. */
    public function sendCode(CustomerAccount $account, string $purpose): ?string
    {
        if ($account->verification_sent_at && $account->verification_sent_at->gt(now()->subSeconds(30))) {
            throw ValidationException::withMessages(['code' => 'A code was just sent. Please wait a moment before asking for another.']);
        }
        $code = (string) random_int(100000, 999999);
        $account->forceFill(['verification_code' => Hash::make($code), 'verification_sent_at' => now(), 'verification_attempts' => 0])->save();
        $brand = ClinicBrand::card();
        Mail::send('emails.code', ['code' => $code, 'name' => $account->name, 'purpose' => $purpose, 'brand' => $brand, 'minutes' => self::CODE_MINUTES], function ($message) use ($account, $brand, $purpose): void {
            $message->to($account->email, $account->name)->subject(($purpose === 'reset' ? 'Your password reset code' : 'Your verification code').' · '.$brand['name']);
        });

        return app()->environment('local', 'testing') && config('mail.default') === 'log' ? $code : null;
    }

    /** Checks a code. Too many wrong tries or an old code means a new code is needed. */
    public function checkCode(CustomerAccount $account, string $code): void
    {
        $expired = ! $account->verification_sent_at || $account->verification_sent_at->lt(now()->subMinutes(self::CODE_MINUTES));
        if (! $account->verification_code || $expired || $account->verification_attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => 'This code has expired. Ask for a new one.']);
        }
        if (! Hash::check(preg_replace('/\D/', '', $code), $account->verification_code)) {
            $account->forceFill(['verification_attempts' => $account->verification_attempts + 1])->save();
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the email and try again.']);
        }
        $account->forceFill(['verification_code' => null, 'verification_attempts' => 0])->save();
    }

    public function verify(CustomerAccount $account, string $code): void
    {
        $this->checkCode($account, $code);
        $account->forceFill(['email_verified_at' => now()])->save();
        $this->link($account);
    }

    /**
     * Links the client records that use this email in every branch, so earlier visits show in the account.
     * A person someone else booked for moves to their own account once they verify their own email. When
     * the booking had only a phone, the record moves when the phone and first name match. Records the clinic
     * made itself are linked by email only, as a phone is not checked.
     */
    public function link(CustomerAccount $account): void
    {
        $branches = DB::table('branches')->where('organization_id', $account->organization_id)->select('id');
        DB::table('clients')->where(fn ($query) => $query->whereNull('customer_account_id')->orWhere('customer_account_id', '!=', $account->id))->whereRaw('lower(email) = ?', [$account->email])
            ->whereIn('branch_id', $branches)
            ->update(['customer_account_id' => $account->id, 'updated_at' => now()]);
        foreach ($this->bookedForThem($account)->orderBy('id')->get(['id', 'branch_id']) as $client) {
            $taken = DB::table('clients')->where('branch_id', $client->branch_id)->whereRaw('lower(email) = ?', [$account->email])->exists();
            DB::table('clients')->where('id', $client->id)->update(['customer_account_id' => $account->id, 'email' => $taken ? null : $account->email, 'updated_at' => now()]);
        }
    }

    /**
     * Clients someone else booked for this person with only a phone: same phone and first name, no email, on
     * another account. Checking the email moves them to this account.
     */
    private function bookedForThem(CustomerAccount $account): \Illuminate\Database\Query\Builder
    {
        $phone = self::phoneKey($account->phone);

        return DB::table('clients')->whereNotNull('customer_account_id')->where('customer_account_id', '!=', $account->id)
            ->where(fn ($query) => $query->whereNull('email')->orWhere('email', ''))
            ->when($phone === null, fn ($query) => $query->whereRaw('1 = 0'), fn ($query) => $query->whereRaw(self::PHONE_SQL.' = ?', [$phone]))
            ->whereRaw(self::FIRST_NAME_SQL.' = ?', [self::firstName($account->name)])
            ->whereIn('branch_id', DB::table('branches')->where('organization_id', $account->organization_id)->select('id'));
    }

    /**
     * The visits an account holder can see: those of the client records on the account, and those they booked
     * for someone else in an order, even after that person moved to their own account. They are split into
     * the holder's own visits and the ones for other people.
     *
     * @return array{own: list<int>, others: list<int>}
     */
    public function visitIds(int $accountId, string $email): array
    {
        $clients = DB::table('clients')->where('customer_account_id', $accountId)->get(['id', 'email']);
        $own = $clients->filter(fn (object $client): bool => Str::lower((string) $client->email) === Str::lower($email))->pluck('id');
        $booked = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->whereIn('orders.client_id', $clients->pluck('id'))
            ->whereNotNull('order_items.appointment_id')->pluck('order_items.appointment_id');
        [$mine, $others] = DB::table('appointments')->where(fn ($query) => $query->whereIn('client_id', $clients->pluck('id'))->orWhereIn('id', $booked))
            ->get(['id', 'client_id'])->partition(fn (object $visit): bool => $own->contains($visit->client_id));

        return ['own' => $mine->pluck('id')->all(), 'others' => $others->pluck('id')->all()];
    }

    /**
     * How many visits, not counting cancelled ones, an account holder has for themselves and booked for others.
     *
     * @return array{own: int, others: int}
     */
    public function visitCounts(int $accountId, string $email): array
    {
        $ids = $this->visitIds($accountId, $email);
        $count = fn (array $visitIds): int => DB::table('appointments')->whereIn('id', $visitIds)->where('status', '!=', 'cancelled')->count();

        return ['own' => $count($ids['own']), 'others' => $count($ids['others'])];
    }

    /** The last ten digits of a phone number, or null when it is too short to match on. */
    public static function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) >= 7 ? substr($digits, -10) : null;
    }

    public static function firstName(string $name): string
    {
        return Str::lower(Str::before(trim($name).' ', ' '));
    }

    /** The organization a visitor is signing up with: the branch they were shopping at, or the first active one. */
    public function organizationFor(?string $branchSlug): int
    {
        $branch = $branchSlug ? DB::table('branches')->where('slug', $branchSlug)->where('active', true)->first() : null;

        return (int) ($branch?->organization_id ?? DB::table('branches')->where('active', true)->orderBy('id')->value('organization_id'));
    }
}
