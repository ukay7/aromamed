<?php

namespace App\Services;

use App\Services\BranchDB as DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gift cards worth an amount of money or a package of sessions. A card is "pending" until it is paid,
 * then "active". An amount card is spent as a payment on invoices; a package card becomes the
 * holder's package in one step. Every use is kept in gift_card_uses.
 */
class GiftCards
{
    /** Letters and digits that cannot be mistaken for each other when read over the phone. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * @param  array{kind: string, amount_cents?: int, package_id?: int|null, recipient_name: string, recipient_email?: string|null, recipient_phone?: string|null, message?: string|null, purchaser_client_id?: int|null, expires_on?: string|null, status?: string, order_item_id?: int|null}  $data
     */
    public function issue(array $data, ?int $userId): int
    {
        $value = $data['kind'] === 'package' ? 0 : (int) $data['amount_cents'];
        if ($data['kind'] === 'package' && ! DB::table('packages')->where('status', 'active')->where('id', $data['package_id'] ?? 0)->exists()) {
            throw ValidationException::withMessages(['package_id' => 'Choose an active package.']);
        }
        if ($data['kind'] === 'amount' && ($value < 500 || $value > 500000)) {
            throw ValidationException::withMessages(['amount' => 'A gift card can be worth between $5 and $5,000.']);
        }

        return DB::table('gift_cards')->insertGetId([
            'code' => $this->code(), 'kind' => $data['kind'], 'initial_cents' => $value, 'balance_cents' => $value,
            'package_id' => $data['kind'] === 'package' ? $data['package_id'] : null,
            'recipient_name' => $data['recipient_name'], 'recipient_email' => $data['recipient_email'] ?? null, 'recipient_phone' => $data['recipient_phone'] ?? null,
            'message' => $data['message'] ?? null, 'purchaser_client_id' => $data['purchaser_client_id'] ?? null, 'order_item_id' => $data['order_item_id'] ?? null,
            'status' => $data['status'] ?? 'active', 'expires_on' => $data['expires_on'] ?? now()->addYear()->toDateString(), 'created_by' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A card for an amount or package, as shown on an order, invoice or gift card list. */
    public function describe(object $card): string
    {
        if ($card->kind === 'package') {
            return 'Gift card · '.(DB::table('packages')->where('id', $card->package_id)->value('name') ?? 'Package');
        }

        return 'Gift card · '.BookingDocuments::money((int) $card->initial_cents, (string) (DB::table('settings')->where('key', 'currency')->value('value') ?? 'CAD'));
    }

    /** The card a client typed in, ready to use, or a clear reason why it cannot be used. */
    public function usable(string $code): object
    {
        $card = DB::table('gift_cards')->where('code', $this->normalize($code))->lockForUpdate()->first();
        $problem = match (true) {
            ! $card => 'We could not find that gift card code.',
            $card->status === 'pending' => 'This gift card is not paid yet.',
            $card->status === 'void' => 'This gift card was cancelled.',
            $card->status === 'used' || ($card->kind === 'amount' && $card->balance_cents <= 0) => 'This gift card is fully used.',
            $card->expires_on && $card->expires_on < today()->toDateString() => 'This gift card expired on '.$card->expires_on.'.',
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['gift_card_code' => $problem]);
        }

        return $card;
    }

    /** Spends part of an amount card as a payment on an invoice. Returns the amount taken. */
    public function spend(object $card, int $invoiceId, int $clientId, int $cents, int $paymentId, ?int $userId): int
    {
        if ($card->kind !== 'amount') {
            throw ValidationException::withMessages(['gift_card_code' => 'This card is for a package. Redeem it from Gift cards instead.']);
        }
        $taken = min($cents, (int) $card->balance_cents);
        DB::table('gift_cards')->where('id', $card->id)->update([
            'balance_cents' => $card->balance_cents - $taken, 'status' => $card->balance_cents - $taken > 0 ? 'active' : 'used',
            'holder_client_id' => $card->holder_client_id ?? $clientId, 'updated_at' => now(),
        ]);
        DB::table('gift_card_uses')->insert([
            'gift_card_id' => $card->id, 'client_id' => $clientId, 'invoice_id' => $invoiceId, 'payment_id' => $paymentId, 'amount_cents' => -$taken,
            'note' => 'Paid towards invoice '.DB::table('invoices')->where('id', $invoiceId)->value('number'), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $taken;
    }

    /** Gives a package card's sessions to the client who brought it. */
    public function redeemPackage(object $card, int $clientId, ?int $userId): int
    {
        if ($card->kind !== 'package') {
            throw ValidationException::withMessages(['gift_card_code' => 'This card holds an amount. Use it as a payment on an invoice.']);
        }
        $package = DB::table('packages')->find($card->package_id);
        $clientPackage = DB::table('client_packages')->insertGetId([
            'client_id' => $clientId, 'package_id' => $package->id, 'starts_on' => today(), 'expires_on' => today()->addDays($package->valid_days),
            'sessions_total' => $package->sessions, 'sessions_used' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('gift_cards')->where('id', $card->id)->update(['status' => 'used', 'holder_client_id' => $clientId, 'client_package_id' => $clientPackage, 'updated_at' => now()]);
        DB::table('gift_card_uses')->insert([
            'gift_card_id' => $card->id, 'client_id' => $clientId, 'amount_cents' => 0, 'note' => 'Redeemed for '.$package->name,
            'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $clientPackage;
    }

    /** Turns on the cards bought on an invoice once that invoice is fully paid. */
    public function activatePaid(int $invoiceId): void
    {
        $invoice = DB::table('invoices')->find($invoiceId);
        if (! $invoice || (int) DB::table('payments')->where('invoice_id', $invoiceId)->sum('amount_cents') < $invoice->total_cents) {
            return;
        }
        $cards = DB::table('invoice_lines')->where('invoice_id', $invoiceId)->where('item_type', 'gift_card')->pluck('item_id');
        $turningOn = DB::table('gift_cards')->whereIn('id', $cards)->where('status', 'pending')->pluck('id');
        DB::table('gift_cards')->whereIn('id', $turningOn)->update(['status' => 'active', 'updated_at' => now()]);
        $turningOn->each(fn (int $cardId) => $this->notify($cardId));
        DB::table('order_items')->whereIn('gift_card_id', $cards)->where('status', 'pending')->update(['status' => 'active', 'updated_at' => now()]);
    }

    /** Emails the person a card is for, once it is ready to use, with its code and how to use it. A mail problem never stops the payment. */
    public function notify(int $cardId): void
    {
        $card = DB::table('gift_cards')->find($cardId);
        if (! $card || ! $card->recipient_email || $card->status !== 'active') {
            return;
        }
        $branch = \Illuminate\Support\Facades\DB::table('branches')->find($card->branch_id);
        $brand = ClinicBrand::card($card->branch_id);
        $value = $card->kind === 'package'
            ? (string) DB::table('packages')->where('id', $card->package_id)->value('name')
            : BookingDocuments::money((int) $card->initial_cents, (string) ($branch->currency ?? 'CAD'));
        try {
            Mail::send('emails.gift-card', [
                'brand' => $brand, 'branch' => $branch, 'card' => $card, 'value' => $value, 'code' => self::pretty($card->code),
                'from' => $card->purchaser_client_id ? DB::table('clients')->where('id', $card->purchaser_client_id)->value('name') : null,
                'link' => url('/book/'.$branch->slug),
            ], fn ($message) => $message->to($card->recipient_email, $card->recipient_name)->subject('You have a gift card · '.$brand['name']));
        } catch (\Throwable $error) {
            report($error);
        }
    }

    public function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    private function code(): string
    {
        do {
            $code = 'AROMA'.collect(range(1, 8))->map(fn (): string => self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)])->implode('');
        } while (DB::table('gift_cards')->where('code', $code)->exists());

        return $code;
    }

    /** A code split into groups, for printing: AROMA-ABCD-EFGH. */
    public static function pretty(string $code): string
    {
        return Str::substr($code, 0, 5).'-'.Str::substr($code, 5, 4).'-'.Str::substr($code, 9);
    }
}
