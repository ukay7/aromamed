<?php

namespace App\Http\Controllers;

use App\Services\BookingDocuments;
use App\Services\BranchDB as DB;
use App\Services\ClinicAccess;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Orders placed on the website, for the front desk: see them, invoice them, hand over products, or cancel. */
class OrderController extends Controller
{
    public function __construct(private ClinicAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $this->access->authorize($request->user(), 'orders');
        $data = $request->validate(['status' => ['nullable', Rule::in(['open', 'placed', 'invoiced', 'paid', 'cancelled', 'all'])], 'search' => 'nullable|string|max:100']);
        $status = $data['status'] ?? 'open';
        $orders = DB::table('orders')->join('clients', 'clients.id', '=', 'orders.client_id')
            ->when($status === 'open', fn ($query) => $query->whereIn('orders.status', ['placed', 'invoiced']))
            ->when(! in_array($status, ['open', 'all'], true), fn ($query) => $query->where('orders.status', $status))
            ->when($data['search'] ?? null, fn ($query, string $search) => $query->where(fn ($inner) => $inner->where('orders.number', 'like', "%{$search}%")->orWhere('clients.name', 'like', "%{$search}%")->orWhere('clients.email', 'like', "%{$search}%")))
            ->orderByDesc('orders.id')->limit(200)
            ->get(['orders.id', 'orders.number', 'orders.source', 'orders.status', 'orders.discount_cents', 'orders.total_cents', 'orders.created_at', 'orders.invoice_id', 'orders.client_id', 'clients.name as client', 'clients.phone']);
        $items = DB::table('order_items')->whereIn('order_id', $orders->pluck('id'))->get()->groupBy('order_id');

        return response()->json(['data' => $orders->map(fn (object $order): array => (array) $order + [
            'items' => $items->get($order->id, collect())->pluck('description')->values(),
            'to_schedule' => $items->get($order->id, collect())->where('status', 'to_schedule')->count(),
            'to_collect' => $items->get($order->id, collect())->where('status', 'to_collect')->count(),
        ])->values(), 'counts' => DB::table('orders')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'orders');
        $order = DB::table('orders')->join('clients', 'clients.id', '=', 'orders.client_id')->where('orders.id', $id)
            ->first(['orders.*', 'clients.name as client', 'clients.email', 'clients.phone']);
        abort_unless($order, 404);
        $items = DB::table('order_items')->where('order_id', $id)->orderBy('id')->get()->map(function (object $item): array {
            $visit = $item->appointment_id ? DB::table('appointments')->find($item->appointment_id, ['id', 'starts_at', 'status']) : null;
            $card = $item->gift_card_id ? DB::table('gift_cards')->find($item->gift_card_id, ['id', 'code', 'status', 'recipient_name']) : null;
            $package = $item->client_package_id ? DB::table('client_packages')->find($item->client_package_id, ['id', 'sessions_used', 'sessions_total']) : null;

            $for = json_decode((string) $item->details, true) ?? [];

            return (array) $item + [
                'for' => isset($for['client_id']) ? ['client_id' => $for['client_id'], 'name' => $for['for'] ?? null] : null,
                'visit' => $visit ? ['id' => $visit->id, 'reference' => BookingDocuments::reference($visit->id), 'starts_at' => $visit->starts_at, 'status' => $visit->status] : null,
                'card' => $card ? ['id' => $card->id, 'code' => \App\Services\GiftCards::pretty($card->code), 'status' => $card->status, 'recipient' => $card->recipient_name] : null,
                'package' => $package,
            ];
        });
        $invoice = $order->invoice_id ? DB::table('invoices')->find($order->invoice_id, ['id', 'number', 'total_cents']) : null;
        $giftCard = $order->gift_card_id ? DB::table('gift_cards')->find($order->gift_card_id, ['id', 'code', 'status', 'balance_cents']) : null;
        $account = $order->customer_account_id ? DB::table('customer_accounts')->find($order->customer_account_id, ['name', 'email']) : null;
        if ($invoice) {
            $invoice->paid_cents = (int) DB::table('payments')->where('invoice_id', $invoice->id)->sum('amount_cents');
        }

        return response()->json(['data' => (array) $order + ['items' => $items, 'invoice' => $invoice, 'account' => $account,
            'gift_card' => $giftCard ? ['id' => $giftCard->id, 'code' => \App\Services\GiftCards::pretty($giftCard->code), 'status' => $giftCard->status, 'balance_cents' => (int) $giftCard->balance_cents] : null, 'can' => [
            'invoice' => $request->user()->allowed('invoices.create'), 'update' => $request->user()->allowed('orders.edit'),
        ]]]);
    }

    public function invoice(Request $request, int $id, OrderService $orders): JsonResponse
    {
        $this->access->authorize($request->user(), 'invoices', 'create');
        $invoiceId = $orders->invoice($id, $request->user());
        $this->access->audit($request->user(), 'invoiced', 'orders', $id);

        return response()->json(['message' => 'Invoice created. Take the payment from the invoice.', 'invoice_id' => $invoiceId]);
    }

    public function cancel(Request $request, int $id, OrderService $orders): JsonResponse
    {
        $this->access->authorize($request->user(), 'orders', 'edit');
        $orders->cancel($id);
        $this->access->audit($request->user(), 'cancelled', 'orders', $id);

        return response()->json(['message' => 'Order cancelled. Its booked times are free again.']);
    }

    public function collected(Request $request, int $item): JsonResponse
    {
        $this->access->authorize($request->user(), 'orders', 'edit');
        $row = DB::table('order_items')->find($item);
        abort_unless($row, 404);
        if ($row->item_type !== 'product' || $row->status !== 'to_collect') {
            throw ValidationException::withMessages(['item' => 'This item is not waiting to be picked up.']);
        }
        DB::table('order_items')->where('id', $item)->update(['status' => 'collected', 'updated_at' => now()]);

        return response()->json(['message' => 'Marked as picked up.']);
    }
}
