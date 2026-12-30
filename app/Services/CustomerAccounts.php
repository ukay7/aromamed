<?php

namespace App\Services;

use App\Models\CustomerAccount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Client accounts for the website. A new account gets a 6-digit code by email; once the code is
 * entered the email is verified and the account is linked to the client's records in every branch.
 *
 * Where the server has no email service a code cannot arrive, so the clinic stands in for it. A person
 * who is new to the clinic uses their account straight away. A person the clinic already has records for
 * waits until staff confirm them, because their earlier visits would show in the account. A forgotten
 * password is replaced with a code that staff read out.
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
     * Signing up again over a sign-up that was never confirmed is allowed, as nobody has shown the email is
     * theirs yet. A sign-up that waits for the clinic is the exception: only the password it was made with
     * gets back in, so the sign-up staff look at is the one they confirm.
     *
     * @param  array{name: string, email: string, phone: string, password: string}  $data
     */
    public function register(int $organizationId, array $data): CustomerAccount
    {
        $email = Str::lower(trim($data['email']));
        $existing = CustomerAccount::where('organization_id', $organizationId)->where('email', $email)->first();
        if ($existing && $existing->isVerified()) {
            throw ValidationException::withMessages(['email' => 'There is already an account with this email. Sign in instead.']);
        }
        $samePassword = $existing && Hash::check($data['password'], $existing->password);
        if ($existing && ! $samePassword && $this->waitsForTheClinic($existing)) {
            throw ValidationException::withMessages(['email' => 'A sign-up with this email is waiting for the clinic to confirm it. Sign in with the password you chose, or call the clinic.']);
        }
        $account = $existing ?? new CustomerAccount;
        $account->fill(['organization_id' => $organizationId, 'name' => trim($data['name']), 'email' => $email, 'phone' => trim($data['phone'])]);
        if (! $samePassword) {
            $account->password = $data['password'];
        }
        $account->save();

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

    /** False where the server has no email service: a code cannot reach the client there, and the clinic stands in for it. */
    public function codesByEmail(): bool
    {
        return (bool) config('clinic.email_codes');
    }

    /**
     * The client records that confirming this account opens to it: records with its email that are not its
     * own yet, and records someone else booked for this person from another account.
     *
     * @return Collection<int, object>
     */
    public function earlierRecords(CustomerAccount $account): Collection
    {
        $columns = ['id', 'branch_id', 'name', 'phone'];
        $sameEmail = DB::table('clients')->whereIn('branch_id', DB::table('branches')->where('organization_id', $account->organization_id)->select('id'))
            ->whereRaw('lower(email) = ?', [$account->email])
            ->where(fn ($query) => $query->whereNull('customer_account_id')->orWhere('customer_account_id', '!=', $account->id))->orderBy('id')->get($columns);

        return $sameEmail->concat($this->bookedForThem($account)->orderBy('id')->get($columns))->values();
    }

    /** Whether confirming this account would show it nobody's earlier records. */
    public function isNewToTheClinic(CustomerAccount $account): bool
    {
        return $this->earlierRecords($account)->isEmpty();
    }

    /** A sign-up that only staff can switch on: no code can be emailed, and the clinic already has records for the person. */
    public function waitsForTheClinic(CustomerAccount $account): bool
    {
        return ! $account->isVerified() && ! $this->codesByEmail() && ! $this->isNewToTheClinic($account);
    }

    /**
     * Switches an account on without a code and links its client records. Staff do this for a client, and a
     * sign-up does it for itself where no code can be emailed and the person is new to the clinic.
     */
    public function confirm(CustomerAccount $account): void
    {
        $account->forceFill(['email_verified_at' => $account->email_verified_at ?? now(), 'verification_code' => null, 'verification_attempts' => 0])->save();
        $this->link($account);
    }

    /**
     * Takes away a sign-up that was never confirmed, for example one the client says was not theirs. The
     * person can sign up again. An account that is in use is never removed.
     */
    public function removeSignUp(CustomerAccount $account): void
    {
        if ($account->isVerified()) {
            throw ValidationException::withMessages(['account' => 'This account is in use, so it cannot be removed.']);
        }
        $account->delete();
    }

    /** A code for staff to read out to a client who cannot get one by email, to choose a new password. It is not emailed. */
    public function codeFromStaff(CustomerAccount $account): string
    {
        return $this->newCode($account);
    }

    private function newCode(CustomerAccount $account): string
    {
        $code = (string) random_int(100000, 999999);
        $account->forceFill(['verification_code' => Hash::make($code), 'verification_sent_at' => now(), 'verification_attempts' => 0])->save();

        return $code;
    }

    /** Emails a fresh code. Returns the code only where emails are not really sent (local testing), so it can be shown on screen. */
    public function sendCode(CustomerAccount $account, string $purpose): ?string
    {
        if ($account->verification_sent_at && $account->verification_sent_at->gt(now()->subSeconds(30))) {
            throw ValidationException::withMessages(['code' => 'A code was just sent. Please wait a moment before asking for another.']);
        }
        $code = $this->newCode($account);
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
            throw ValidationException::withMessages(['code' => 'That code is not right. Check it and try again.']);
        }
        $account->forceFill(['verification_code' => null, 'verification_attempts' => 0])->save();
    }

    public function verify(CustomerAccount $account, string $code): void
    {
        $this->checkCode($account, $code);
        $this->confirm($account);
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
