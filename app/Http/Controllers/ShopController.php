<?php

namespace App\Http\Controllers;

use App\Services\BookingConsent;
use App\Services\BookingDocuments;
use App\Services\BookingImagery;
use App\Services\BranchContext;
use App\Services\BranchDB;
use App\Services\ClinicBrand;
use App\Services\GiftCards;
use App\Services\OrderService;
use App\Services\ShopCart;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The website cart and checkout of one branch. Nothing is paid online: the order is placed after the
 * client signs in with a verified email, and paid at the clinic.
 */
class ShopController extends Controller
{
    public function __construct(private ShopCart $cart) {}

    public function add(Request $request, string $branchSlug): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(ShopCart::TYPES)],
            'key' => ['nullable', 'regex:/^[a-z0-9]{10}$/'],
            'id' => 'nullable|integer|min:1',
            'quantity' => 'nullable|integer|between:1,20',
            'gift_kind' => 'required_if:type,gift_card|nullable|in:amount,package',
            'gift_amount' => 'required_if:gift_kind,amount|nullable|numeric|between:25,1000',
            'gift_package_id' => 'required_if:gift_kind,package|nullable|integer',
            'recipient_name' => 'required_if:type,gift_card|nullable|string|max:100',
            'recipient_email' => 'nullable|email|max:255',
            'recipient_phone' => 'nullable|string|max:40',
            'message' => 'nullable|string|max:300',
        ], ['gift_amount.between' => 'A gift card can be worth $25 to $1,000.', 'recipient_name.required_if' => 'Who is the gift card for?']);
        $gift = $data['type'] === 'gift_card' ? [
            'kind' => $data['gift_kind'], 'amount_cents' => $data['gift_kind'] === 'amount' ? (int) round($data['gift_amount'] * 100) : null,
            'package_id' => $data['gift_kind'] === 'package' ? (int) $data['gift_package_id'] : null, 'recipient_name' => $data['recipient_name'],
            'recipient_email' => $data['recipient_email'] ?? null, 'recipient_phone' => $data['recipient_phone'] ?? null, 'message' => $data['message'] ?? null,
        ] : [];
        $visit = $data['type'] === 'service' ? $this->visit($request) : [];
        $added = null;
        if ($data['type'] === 'gift_card' && ! empty($data['key'])) {
            $this->cart->replaceGift($data['key'], $gift);
            $message = 'Gift card updated.';
        } else {
            $id = match ($data['type']) {
                'gift_card' => null,
                'service' => (int) $request->input('service_id', $data['id'] ?? 0),
                default => (int) ($data['id'] ?? 0),
            };
            $this->cart->add($data['type'], $id, (int) ($data['quantity'] ?? 1), $gift, $visit);
            $message = match ($data['type']) {
                'gift_card' => 'Gift card added to your cart.',
                'service' => 'Your visit is in the cart.',
                default => 'Added to your cart.',
            };
            if ($visit) {
                $this->cart->rememberPerson($visit['person']);
                $added = collect($this->cart->priced()['lines'])->last();
            }
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'count' => $this->cart->count(), 'line' => $added ? ['name' => $added['name'], 'detail' => $added['detail'], 'for' => $added['for']] : null]);
        }

        return redirect("/book/{$branchSlug}/cart")->with('cart_message', $message);
    }

    /**
     * The booked time and the person a treatment is for, from the last steps of the booking page.
     * A signed-in client booking for themselves is taken from their account.
     *
     * @return array{staff_id: int, starts_at: string, package_id: int|null, person: array<string, string>, consent: array<string, mixed>|null}
     */
    private function visit(Request $request): array
    {
        $account = Auth::guard('customer')->user();
        $data = $request->validate([
            'service_id' => ['bail', 'required', 'integer', \App\Services\BranchValidation::exists('services')],
            'staff_id' => ['bail', 'required', 'integer', \App\Services\BranchValidation::exists('staff')],
            'package_id' => ['bail', 'nullable', 'integer', \App\Services\BranchValidation::exists('packages')],
            'starts_at' => 'required|date_format:Y-m-d\\TH:i',
            'for' => 'required|in:me,other',
            'name' => [Rule::requiredIf(fn (): bool => $request->input('for') === 'other' || ! $account), 'nullable', 'string', 'max:100'],
            'email' => [Rule::requiredIf(fn (): bool => $request->input('for') === 'me' && ! $account), 'nullable', 'email', 'max:255'],
            'phone' => [Rule::requiredIf(fn (): bool => $request->input('for') === 'other' || ! $account), 'nullable', 'string', 'max:40'],
            'acknowledged' => 'accepted',
        ], [
            'starts_at.required' => 'Choose a time first.',
            'name.required' => 'Add the full name of the person visiting.',
            'phone.required' => 'Add a phone number for the person visiting.',
            'email.required' => 'Add your email. Your account will use it.',
            'acknowledged.accepted' => 'Please tick the box to agree to be contacted about this booking.',
        ]);
        $person = $data['for'] === 'me' && $account
            ? ['for' => 'me', 'name' => $account->name, 'email' => $account->email, 'phone' => (string) $account->phone]
            : ['for' => $data['for'], 'name' => trim($data['name']), 'email' => Str::lower(trim($data['email'] ?? '')), 'phone' => trim($data['phone'])];
        $consent = app(BookingConsent::class)->fromRequest($request, BranchDB::table('services')->where('id', $data['service_id'])->value('booking_consent_template_id'));
        if ($consent) {
            unset($consent['created_at'], $consent['updated_at']);
            $consent['signed_at'] = (string) $consent['signed_at'];
        }

        return ['staff_id' => (int) $data['staff_id'], 'starts_at' => $data['starts_at'], 'package_id' => isset($data['package_id']) ? (int) $data['package_id'] : null, 'person' => $person, 'consent' => $consent];
    }

    public function show(Request $request, BranchContext $context, string $branchSlug): View
    {
        $branch = DB::table('branches')->find($context->requireBranch());
        $settings = BranchDB::table('settings')->pluck('value', 'key');
        $priced = $this->cart->priced();
        $products = BranchDB::table('products')->where('status', 'active')->where('online_sale', true)->where('stock', '>', 0)->orderBy('name')->get();
        $giftPackages = BranchDB::table('packages')->where('status', 'active')->where('online_sale', true)->orderBy('name')->get(['id', 'name', 'price_cents', 'sessions']);
        $account = Auth::guard('customer')->user();
        $giftCard = $this->giftCard($priced['total_cents']);

        return view('shop.cart', compact('branch', 'settings', 'priced', 'products', 'giftPackages', 'account', 'giftCard') + ['brand' => ClinicBrand::card($branch->id), 'cartCount' => $this->cart->count(), 'productImage' => fn (?string $path): string => BookingImagery::url($path ?: BookingImagery::PRODUCTS)]);
    }

    /** Keeps a gift card code with the cart, to pay towards the order at the clinic. */
    public function applyGiftCard(Request $request, GiftCards $giftCards, string $branchSlug): RedirectResponse
    {
        $data = $request->validate(['gift_card_code' => 'required|string|max:30'], ['gift_card_code.required' => 'Type the code from the gift card.']);
        $card = $giftCards->usable($data['gift_card_code']);
        if ($card->kind !== 'amount') {
            throw ValidationException::withMessages(['gift_card_code' => 'This card is for a package. After you order, add it to your packages from Gift cards in your account.']);
        }
        session([$this->giftKey() => $card->code]);

        return redirect("/book/{$branchSlug}/cart")->with('cart_message', 'Gift card added. It pays towards this order at the clinic.');
    }

    public function removeGiftCard(string $branchSlug): RedirectResponse
    {
        session()->forget($this->giftKey());

        return redirect("/book/{$branchSlug}/cart");
    }

    /**
     * The gift card kept with the cart and how much of the order it covers, or null.
     *
     * @return array{code: string, balance_cents: int, use_cents: int, pay_cents: int}|null
     */
    private function giftCard(int $totalCents): ?array
    {
        $code = session($this->giftKey());
        if (! $code) {
            return null;
        }
        try {
            $card = app(GiftCards::class)->usable($code);
        } catch (ValidationException) {
            session()->forget($this->giftKey());

            return null;
        }
        $use = min($totalCents, (int) $card->balance_cents);

        return ['code' => GiftCards::pretty($card->code), 'balance_cents' => (int) $card->balance_cents, 'use_cents' => $use, 'pay_cents' => $totalCents - $use];
    }

    private function giftKey(): string
    {
        return 'shop.gift_code.'.app(BranchContext::class)->requireBranch();
    }

    public function update(Request $request, string $branchSlug, string $key): RedirectResponse
    {
        $data = $request->validate(['quantity' => 'required|integer|between:0,20']);
        $data['quantity'] ? $this->cart->update($key, (int) $data['quantity']) : $this->cart->remove($key);

        return redirect("/book/{$branchSlug}/cart");
    }

    public function remove(string $branchSlug, string $key): RedirectResponse
    {
        $this->cart->remove($key);

        return redirect("/book/{$branchSlug}/cart")->with('cart_message', 'Removed from your cart.');
    }

    /** Places the order once the client is signed in with a verified email. */
    public function checkout(Request $request, OrderService $orders, BranchContext $context, string $branchSlug): RedirectResponse
    {
        $account = Auth::guard('customer')->user();
        if (! $account) {
            session(['account.intended' => "/book/{$branchSlug}/cart", 'account.branch' => $branchSlug]);

            return redirect('/account/register?branch='.urlencode($branchSlug))->with('account_note', 'Create your account or sign in to place your order. Your cart is saved.');
        }
        if (! $account->isVerified()) {
            session(['account.intended' => "/book/{$branchSlug}/cart"]);

            return redirect('/account/verify');
        }
        $data = $request->validate(['notes' => 'nullable|string|max:1000', 'agree' => 'accepted'], ['agree.accepted' => 'Please confirm you will pay at the clinic.']);
        if ((int) DB::table('branches')->where('id', $context->requireBranch())->value('organization_id') !== (int) $account->organization_id) {
            abort(403);
        }
        $orderId = $orders->place($account, $data['notes'] ?? null, session($this->giftKey()));
        session()->forget($this->giftKey());
        $this->confirm($orderId, $account);
        $items = BranchDB::table('order_items')->where('order_id', $orderId)->get(['appointment_id', 'status']);
        $message = $items->whereNotNull('appointment_id')->isNotEmpty() ? 'Your order is placed and your visits are booked. Pay at the clinic.' : 'Your order is placed. Pay at the clinic.';
        if ($items->contains('status', 'to_schedule')) {
            $message .= ' Choose a time for the treatments still to book.';
        }

        return redirect("/account/orders/{$orderId}")->with('account_success', $message);
    }

    private function confirm(int $orderId, object $account): void
    {
        $order = BranchDB::table('orders')->find($orderId);
        $items = BranchDB::table('order_items')->where('order_id', $orderId)->orderBy('id')->get();
        $currency = (string) (BranchDB::table('settings')->where('key', 'currency')->value('value') ?? 'CAD');
        $brand = ClinicBrand::card();
        Mail::send('emails.order', [
            'brand' => $brand, 'name' => $account->name, 'order' => $order, 'items' => $items, 'link' => url("/account/orders/{$orderId}"),
            'toSchedule' => $items->where('status', 'to_schedule')->count(), 'money' => fn (int $cents): string => BookingDocuments::money($cents, $currency),
        ], fn ($message) => $message->to($account->email, $account->name)->subject("Order {$order->number} · {$brand['name']}"));
    }
}
