<?php

namespace App\Http\Controllers;

use App\Services\BillingService;
use App\Services\BranchDB as DB;
use App\Services\BranchValidation;
use App\Services\ClinicAccess;
use App\Services\GiftCards;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gift cards at the front desk. A card sold to a client is billed on an invoice and turns on once paid;
 * a free card (a gift from the clinic) is on at once. Amount cards are spent as a payment on invoices,
 * package cards are redeemed here into the client's packages.
 */
class GiftCardController extends Controller
{
    public function __construct(private ClinicAccess $access, private GiftCards $cards) {}

    public function index(Request $request): JsonResponse
    {
        $this->access->authorize($request->user(), 'gift_cards');
        $data = $request->validate(['status' => ['nullable', Rule::in(['active', 'pending', 'used', 'void', 'all'])], 'search' => 'nullable|string|max:100']);
        $search = $data['search'] ?? null;
        $cards = DB::table('gift_cards')->leftJoin('clients as buyer', 'buyer.id', '=', 'gift_cards.purchaser_client_id')
            ->leftJoin('clients as holder', 'holder.id', '=', 'gift_cards.holder_client_id')->leftJoin('packages', 'packages.id', '=', 'gift_cards.package_id')
            ->when(($data['status'] ?? 'all') !== 'all', fn ($query) => $query->where('gift_cards.status', $data['status']))
            ->when($search, fn ($query) => $query->where(fn ($inner) => $inner->where('gift_cards.code', 'like', '%'.$this->cards->normalize($search).'%')
                ->orWhere('gift_cards.recipient_name', 'like', "%{$search}%")->orWhere('gift_cards.recipient_email', 'like', "%{$search}%")->orWhere('buyer.name', 'like', "%{$search}%")->orWhere('holder.name', 'like', "%{$search}%")))
            ->orderByDesc('gift_cards.id')->limit(300)
            ->get(['gift_cards.*', 'buyer.name as buyer', 'holder.name as holder', 'packages.name as package']);

        return response()->json(['data' => $cards->map(fn (object $card): array => $this->row($card))->values()]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'gift_cards');
        $card = DB::table('gift_cards')->leftJoin('clients as buyer', 'buyer.id', '=', 'gift_cards.purchaser_client_id')
            ->leftJoin('clients as holder', 'holder.id', '=', 'gift_cards.holder_client_id')->leftJoin('packages', 'packages.id', '=', 'gift_cards.package_id')
            ->where('gift_cards.id', $id)->first(['gift_cards.*', 'buyer.name as buyer', 'holder.name as holder', 'packages.name as package']);
        abort_unless($card, 404);
        $uses = DB::table('gift_card_uses')->leftJoin('clients', 'clients.id', '=', 'gift_card_uses.client_id')->leftJoin('users', 'users.id', '=', 'gift_card_uses.created_by')
            ->where('gift_card_uses.gift_card_id', $id)->orderBy('gift_card_uses.id')
            ->get(['gift_card_uses.*', 'clients.name as client', 'users.name as by']);
        $invoice = DB::table('invoice_lines')->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')->where('invoice_lines.item_type', 'gift_card')
            ->where('invoice_lines.item_id', $id)->first(['invoices.id', 'invoices.number']);

        return response()->json(['data' => $this->row($card) + ['uses' => $uses, 'invoice' => $invoice, 'message' => $card->message]]);
    }

    /** Lets the front desk check a code a client reads out before using it. */
    public function lookup(Request $request): JsonResponse
    {
        $this->access->authorize($request->user(), 'gift_cards');
        $code = $this->cards->normalize((string) $request->validate(['code' => 'required|string|max:40'])['code']);
        $card = DB::table('gift_cards')->where('code', $code)->first();
        if (! $card) {
            throw ValidationException::withMessages(['code' => 'We could not find that gift card code.']);
        }

        return $this->show($request, $card->id);
    }

    public function store(Request $request, BillingService $billing): JsonResponse
    {
        $this->access->authorize($request->user(), 'gift_cards', 'create');
        $data = $request->validate([
            'kind' => 'required|in:amount,package', 'amount' => 'required_if:kind,amount|nullable|numeric|between:5,5000',
            'package_id' => ['required_if:kind,package', 'nullable', 'integer', BranchValidation::exists('packages')],
            'recipient_name' => 'required|string|max:100', 'recipient_email' => 'nullable|email|max:255', 'recipient_phone' => 'nullable|string|max:40',
            'message' => 'nullable|string|max:300', 'expires_on' => 'nullable|date|after:today',
            'how' => 'required|in:sell,free', 'purchaser_client_id' => ['required_if:how,sell', 'nullable', 'integer', BranchValidation::exists('clients')],
        ], ['purchaser_client_id.required_if' => 'Choose the client who is buying the card.']);
        if ($data['how'] === 'sell') {
            $this->access->authorize($request->user(), 'invoices', 'create');
        }
        $result = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $request, $billing): array {
            $cardId = $this->cards->issue([
                'kind' => $data['kind'], 'amount_cents' => isset($data['amount']) ? (int) round($data['amount'] * 100) : 0, 'package_id' => $data['package_id'] ?? null,
                'recipient_name' => $data['recipient_name'], 'recipient_email' => $data['recipient_email'] ?? null, 'recipient_phone' => $data['recipient_phone'] ?? null,
                'message' => $data['message'] ?? null, 'purchaser_client_id' => $data['purchaser_client_id'] ?? null, 'expires_on' => $data['expires_on'] ?? null,
                'status' => $data['how'] === 'sell' ? 'pending' : 'active',
            ], $request->user()->id);
            if ($data['how'] !== 'sell') {
                return ['id' => $cardId, 'invoice_id' => null];
            }
            $card = DB::table('gift_cards')->find($cardId);
            $price = $card->kind === 'package' ? (int) DB::table('packages')->where('id', $card->package_id)->value('price_cents') : (int) $card->initial_cents;
            $invoiceId = $billing->invoice([
                'client_id' => $data['purchaser_client_id'], 'due_on' => today()->toDateString(), 'discount' => 0, 'request_id' => (string) Str::uuid(),
                'notes' => 'Gift card for '.$data['recipient_name'],
                'prepared_lines' => [['description' => $this->cards->describe($card).' · for '.$data['recipient_name'], 'item_type' => 'gift_card', 'item_id' => $cardId, 'quantity' => 1, 'unit_price_cents' => $price, 'total_cents' => $price]],
            ], $request->user());
            app(\App\Services\OrderService::class)->fromInvoice($invoiceId);

            return ['id' => $cardId, 'invoice_id' => $invoiceId];
        });
        $this->access->audit($request->user(), 'created', 'gift_cards', $result['id']);
        if (! $result['invoice_id']) {
            $this->cards->notify($result['id']);
        }

        return response()->json($result + ['message' => $result['invoice_id'] ? 'Gift card made. It turns on once the invoice is paid.' : 'Gift card made and ready to use.'], 201);
    }

    /** Gives a package card's sessions to a client. */
    public function redeem(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'gift_cards', 'edit');
        $data = $request->validate(['client_id' => ['required', 'integer', BranchValidation::exists('clients')]]);
        $packageId = \Illuminate\Support\Facades\DB::transaction(function () use ($id, $data, $request): int {
            $card = $this->cards->usable((string) DB::table('gift_cards')->where('id', $id)->value('code'));

            return $this->cards->redeemPackage($card, (int) $data['client_id'], $request->user()->id);
        });
        $this->access->audit($request->user(), 'redeemed', 'gift_cards', $id);

        return response()->json(['message' => 'Package added to the client. They can book their sessions now.', 'client_package_id' => $packageId]);
    }

    public function void(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'gift_cards', 'edit');
        $card = DB::table('gift_cards')->find($id);
        abort_unless($card, 404);
        if (in_array($card->status, ['used', 'void'], true) || DB::table('gift_card_uses')->where('gift_card_id', $id)->exists()) {
            throw ValidationException::withMessages(['card' => 'A card that was already used cannot be cancelled.']);
        }
        DB::table('gift_cards')->where('id', $id)->update(['status' => 'void', 'updated_at' => now()]);
        $this->access->audit($request->user(), 'voided', 'gift_cards', $id);

        return response()->json(['message' => 'Gift card cancelled.']);
    }

    /** @return array<string, mixed> */
    private function row(object $card): array
    {
        return [
            'id' => $card->id, 'code' => GiftCards::pretty($card->code), 'kind' => $card->kind, 'package' => $card->package, 'initial_cents' => (int) $card->initial_cents,
            'balance_cents' => (int) $card->balance_cents, 'recipient_name' => $card->recipient_name, 'recipient_email' => $card->recipient_email, 'recipient_phone' => $card->recipient_phone,
            'buyer' => $card->buyer, 'holder' => $card->holder, 'status' => $card->status, 'expires_on' => $card->expires_on, 'created_at' => $card->created_at,
            'expired' => $card->expires_on && $card->expires_on < today()->toDateString(),
        ];
    }
}
