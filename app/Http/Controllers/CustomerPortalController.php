<?php

namespace App\Http\Controllers;

use App\Models\CustomerAccount;
use App\Services\BookingAvailability;
use App\Services\BookingDocuments;
use App\Services\BranchContext;
use App\Services\BranchDB;
use App\Services\ClinicBrand;
use App\Services\CustomerAccounts;
use App\Services\FollowUps;
use App\Services\FormSchema;
use App\Services\GiftCards;
use App\Services\OrderService;
use App\Services\PractitionerName;
use App\Services\SignatureInk;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The client's own account: visits (list and calendar), orders and what is left to book,
 * invoices, packages, forms to sign, and their details. Everything is limited to the client
 * records linked to the signed-in account, in whichever branch they are.
 */
class CustomerPortalController extends Controller
{
    public function __construct(private BranchContext $context) {}

    public function index(): View
    {
        $clients = $this->clients();
        $ids = $clients->pluck('id');
        $all = $this->visits();
        $visits = $all->filter(fn (object $visit): bool => in_array($visit->status, ['confirmed', 'checked_in'], true) && $visit->starts_at >= now()->toDateTimeString())->sortBy('starts_at')->values();

        return $this->page('account.home', [
            'upcoming' => $visits->take(4), 'counts' => $this->visitCounts($all), 'toSchedule' => $this->toSchedule($ids), 'pending' => $this->pendingForms($clients),
            'unpaid' => $this->invoices($ids)->where('balance_cents', '>', 0)->values(), 'packages' => $this->packages($ids)->filter(fn (object $p): bool => $p->left > 0)->values(),
        ]);
    }

    public function bookings(Request $request): View
    {
        $month = CarbonImmutable::createFromFormat('Y-m', (string) $request->query('month', now()->format('Y-m'))) ?: CarbonImmutable::now();
        $visits = $this->visits();
        $who = in_array($request->query('who'), ['mine', 'others'], true) ? $request->query('who') : 'all';

        return $this->page('account.bookings', [
            'visits' => $visits->filter(fn (object $visit): bool => $who === 'all' || ($who === 'mine') === ($visit->for === null))->values(),
            'who' => $who, 'counts' => $this->visitCounts($visits),
            'month' => $month->startOfMonth(), 'view' => $request->query('view') === 'calendar' ? 'calendar' : 'list',
            'cancelHours' => (int) (DB::table('settings')->whereIn('branch_id', $this->clients()->pluck('branch_id'))->where('key', 'cancellation_notice_hours')->value('value') ?? 12),
        ]);
    }

    public function cancel(int $appointment, OrderService $orders): RedirectResponse
    {
        $visit = DB::table('appointments')->whereIn('id', $this->visitIds())->find($appointment);
        abort_unless($visit, 404);
        $this->inBranch($visit->branch_id, fn () => $orders->cancelVisit($appointment, [(int) $visit->client_id]));

        return back()->with('account_success', 'Your visit is cancelled. The time is free for someone else now.');
    }

    public function orders(): View
    {
        $invoices = $this->invoices($this->clients()->pluck('id'))->keyBy('id');
        $orders = DB::table('orders')->whereIn('client_id', $this->clients()->pluck('id'))->orderByDesc('id')->get()
            ->map(fn (object $order): object => (object) ((array) $order + ['items' => DB::table('order_items')->where('order_id', $order->id)->get(), 'invoice' => $invoices[$order->invoice_id] ?? null]));

        return $this->page('account.orders', ['orders' => $orders]);
    }

    public function order(int $order): View
    {
        $row = DB::table('orders')->whereIn('client_id', $this->clients()->pluck('id'))->find($order);
        abort_unless($row, 404);
        $items = DB::table('order_items')->where('order_id', $order)->orderBy('id')->get()->map(function (object $item): object {
            $item->for = json_decode((string) $item->details, true)['for'] ?? null;
            $item->visit = $item->appointment_id ? DB::table('appointments')->find($item->appointment_id) : null;
            $item->card = $item->gift_card_id ? DB::table('gift_cards')->find($item->gift_card_id) : null;
            $item->package = $item->client_package_id ? DB::table('client_packages')->find($item->client_package_id) : null;

            return $item;
        });

        return $this->page('account.order', ['order' => $row, 'items' => $items, 'giftCard' => $row->gift_card_id ? DB::table('gift_cards')->find($row->gift_card_id) : null,
            'invoice' => $row->invoice_id ? $this->invoices(collect([$row->client_id]))->firstWhere('id', $row->invoice_id) : null]);
    }

    /** Choose a time for a treatment from an order or the next session of a package. */
    public function schedule(Request $request): View
    {
        $ids = $this->clients()->pluck('id');
        if ($request->filled('item')) {
            $item = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->whereIn('orders.client_id', $ids)
                ->where('order_items.id', $request->integer('item'))->where('order_items.status', 'to_schedule')->first(['order_items.*', 'orders.branch_id', 'orders.number']);
            abort_unless($item, 404);
            $serviceId = (int) $item->item_id;
            $branchId = (int) $item->branch_id;
            $what = ['order_item_id' => $item->id, 'label' => $item->description, 'from' => 'Order '.$item->number];
        } else {
            $package = DB::table('client_packages')->join('packages', 'packages.id', '=', 'client_packages.package_id')->whereIn('client_packages.client_id', $ids)
                ->where('client_packages.id', $request->integer('package'))->first(['client_packages.*', 'packages.name', 'packages.service_id']);
            abort_unless($package, 404);
            $serviceId = (int) $package->service_id;
            $branchId = (int) $package->branch_id;
            $booked = DB::table('appointments')->where('client_package_id', $package->id)->whereIn('status', ['confirmed', 'checked_in'])->count();
            if ($package->sessions_used + $booked >= $package->sessions_total) {
                return $this->page('account.message', ['title' => 'All sessions are booked', 'text' => 'Every session of '.$package->name.' is already used or booked.', 'link' => '/account/packages']);
            }
            $what = ['client_package_id' => $package->id, 'label' => $package->name, 'from' => 'Session '.($package->sessions_used + $booked + 1).' of '.$package->sessions_total];
        }
        $branch = DB::table('branches')->find($branchId);
        $service = DB::table('services')->where('branch_id', $branchId)->find($serviceId);
        $staff = DB::table('staff')->join('service_staff', 'service_staff.staff_id', '=', 'staff.id')->where('service_staff.service_id', $serviceId)
            ->where('staff.status', 'active')->orderBy('staff.name')->get(['staff.*'])
            ->map(fn (object $member): array => ['id' => $member->id, 'name' => PractitionerName::display($member)]);
        $notice = (int) (DB::table('settings')->where('branch_id', $branchId)->where('key', 'booking_notice_hours')->value('value') ?? 12);

        return $this->page('account.schedule', compact('what', 'branch', 'service', 'staff', 'notice'));
    }

    /** Free times for one week, for a treatment the client already bought. */
    public function slots(Request $request, BookingAvailability $availability): JsonResponse
    {
        $data = $request->validate([
            'order_item_id' => 'nullable|integer', 'client_package_id' => 'nullable|integer|required_without:order_item_id',
            'staff_id' => 'required|integer|min:1', 'date' => 'required|date_format:Y-m-d|after_or_equal:today',
        ]);
        $ids = $this->clients()->pluck('id');
        $target = ! empty($data['order_item_id'])
            ? DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->whereIn('orders.client_id', $ids)->where('order_items.id', $data['order_item_id'])->first(['orders.branch_id', 'order_items.item_id as service_id'])
            : DB::table('client_packages')->join('packages', 'packages.id', '=', 'client_packages.package_id')->whereIn('client_packages.client_id', $ids)->where('client_packages.id', $data['client_package_id'])->first(['client_packages.branch_id', 'packages.service_id']);
        abort_unless($target, 404);

        return response()->json(['days' => $this->inBranch((int) $target->branch_id, fn (): array => $availability->week(
            (int) $target->service_id, (int) $data['staff_id'], CarbonImmutable::parse($data['date'], config('app.timezone'))->startOfDay(), false,
        ))]);
    }

    public function book(Request $request, OrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'order_item_id' => 'nullable|integer', 'client_package_id' => 'nullable|integer|required_without:order_item_id',
            'staff_id' => 'required|integer', 'starts_at' => 'required|date_format:Y-m-d\TH:i',
        ]);
        $ids = $this->clients()->pluck('id')->all();
        $branch = ! empty($data['order_item_id'])
            ? DB::table('order_items')->where('id', $data['order_item_id'])->value('branch_id')
            : DB::table('client_packages')->where('id', $data['client_package_id'])->value('branch_id');
        abort_unless($branch, 404);
        $visit = $this->inBranch((int) $branch, fn (): int => $orders->schedule($data, $ids));

        return redirect('/account/bookings')->with('account_success', 'Booked. Your reference is '.BookingDocuments::reference($visit).'. We look forward to seeing you.');
    }

    public function invoiceList(): View
    {
        return $this->page('account.invoices', ['invoices' => $this->invoices($this->clients()->pluck('id'))]);
    }

    /** @return Collection<int, object> */
    private function invoices(Collection $ids): Collection
    {
        $invoiceIds = DB::table('invoices')->whereIn('client_id', $ids)->select('id');
        $paid = DB::table('payments')->whereIn('invoice_id', $invoiceIds)->selectRaw('invoice_id, sum(amount_cents) as paid, sum(case when amount_cents < 0 then 1 else 0 end) as refunds')->groupBy('invoice_id')->get()->keyBy('invoice_id');
        $orders = DB::table('orders')->whereIn('invoice_id', $invoiceIds)->get(['id', 'number', 'invoice_id'])->keyBy('invoice_id');
        $visits = DB::table('invoice_lines')->whereIn('invoice_id', $invoiceIds)->where('item_type', 'appointment')->get(['invoice_id', 'item_id'])->groupBy('invoice_id');
        $people = DB::table('clients')->whereIn('id', $ids)->pluck('name', 'id');

        return DB::table('invoices')->whereIn('client_id', $ids)->orderByDesc('id')->get()->map(function (object $invoice) use ($paid, $orders, $visits, $people): object {
            $invoice->paid_cents = (int) ($paid[$invoice->id]->paid ?? 0);
            $invoice->balance_cents = $invoice->total_cents - $invoice->paid_cents;
            $invoice->state = $this->invoiceState((int) $invoice->total_cents, $invoice->paid_cents, (int) ($paid[$invoice->id]->refunds ?? 0) > 0);
            $invoice->order = $orders[$invoice->id] ?? null;
            $invoice->visits = collect($visits[$invoice->id] ?? [])->pluck('item_id')->push($invoice->appointment_id)->filter()->unique()
                ->map(fn ($id): string => BookingDocuments::reference((int) $id))->values()->all();
            $client = $this->clients()->firstWhere('id', $invoice->client_id);
            $invoice->for = $client && Str::lower((string) $client->email) !== Str::lower($this->account()->email) ? $people[$invoice->client_id] : null;

            return $invoice;
        });
    }

    /**
     * Where an invoice stands, as a label and a pill style.
     *
     * @return array{0: string, 1: string}
     */
    private function invoiceState(int $total, int $paid, bool $refunded): array
    {
        return match (true) {
            $refunded && $paid <= 0 && $total > 0 => ['Refunded', 'is-off'],
            $total <= 0 || $paid >= $total => ['Paid', 'is-ok'],
            $paid > 0 => ['Part paid', 'is-warn'],
            default => ['To pay', 'is-warn'],
        };
    }

    /** One invoice: what it is for, its lines, the payments made, and what is left to pay at the clinic. */
    public function invoice(int $invoice, BookingDocuments $documents): View
    {
        $summary = $this->invoices($this->clients()->pluck('id'))->firstWhere('id', $invoice);
        abort_unless($summary, 404);
        $data = $this->inBranch($summary->branch_id, fn (): ?array => $documents->invoice($invoice));
        $visits = DB::table('appointments')->join('services', 'services.id', '=', 'appointments.service_id')
            ->whereIn('appointments.id', DB::table('invoice_lines')->where('invoice_id', $invoice)->where('item_type', 'appointment')->select('item_id'))
            ->orWhere('appointments.id', $summary->appointment_id ?? 0)->orderBy('appointments.starts_at')
            ->get(['appointments.id', 'appointments.starts_at', 'appointments.status', 'services.name as service']);

        return $this->page('account.invoice', ['invoice' => $summary, 'lines' => $data['lines'], 'payments' => $data['payments'], 'visits' => $visits]);
    }

    public function invoicePdf(int $invoice, BookingDocuments $documents): Response
    {
        $row = DB::table('invoices')->whereIn('client_id', $this->clients()->pluck('id'))->find($invoice);
        abort_unless($row, 404);

        return $this->inBranch($row->branch_id, function () use ($documents, $invoice): Response {
            $data = $documents->invoice($invoice);

            return $documents->pdf('pdf.invoice', $data + ['clinic' => $documents->clinic()], 'aroma-invoice-'.$data['invoice']->number);
        });
    }

    public function visitPdf(int $appointment, BookingDocuments $documents): Response
    {
        $row = DB::table('appointments')->whereIn('id', $this->visitIds())->find($appointment);
        abort_unless($row, 404);

        return $this->inBranch($row->branch_id, function () use ($documents, $appointment): Response {
            $booking = $documents->appointment($appointment);

            return $documents->pdf('pdf.booking-confirmation', ['booking' => $booking, 'clinic' => $documents->clinic()], 'aroma-booking-'.$booking['reference']);
        });
    }

    public function packageList(): View
    {
        return $this->page('account.packages', ['packages' => $this->packages($this->clients()->pluck('id'))]);
    }

    public function forms(): View
    {
        $clients = $this->clients();
        $signed = DB::table('consents')->join('form_templates', 'form_templates.id', '=', 'consents.form_template_id')->whereIn('consents.client_id', $clients->pluck('id'))
            ->orderByDesc('consents.signed_at')->get(['consents.id', 'consents.signed_at', 'consents.appointment_id', 'form_templates.name']);

        return $this->page('account.forms', ['pending' => $this->pendingForms($clients), 'signed' => $signed]);
    }

    public function fillForm(Request $request, int $template, FormSchema $forms): View
    {
        [$client, $form] = $this->formFor($template, $request->integer('client'));
        $visit = $request->integer('visit') ?: null;
        $prefill = $this->inBranch($client->branch_id, fn (): array => $forms->prefill($client->id, $visit));

        return $this->page('account.form', [
            'form' => ['id' => $form->id, 'name' => $form->name, 'kind' => $form->kind, 'version' => $form->version, 'content' => (string) $form->content, 'fields' => json_decode($form->fields ?? 'null', true) ?: ['sections' => []]],
            'brand' => ClinicBrand::card($client->branch_id), 'prefill' => $prefill, 'client' => $client, 'visit' => $visit,
        ]);
    }

    public function signForm(Request $request, int $template, FormSchema $forms): RedirectResponse
    {
        [$client, $form] = $this->formFor($template, $request->integer('client'));
        $data = $request->validate([
            'version' => 'required|integer', 'answers' => 'nullable|array', 'signed_name' => 'required|string|max:255', 'appointment_id' => 'nullable|integer',
            'signature' => ['bail', 'required', 'string', 'max:'.SignatureInk::MAX_LENGTH, new SignatureInk], 'acknowledged' => 'accepted',
        ], ['signature.required' => 'Please sign in the box.', 'acknowledged.accepted' => 'Please tick that your answers are true.']);
        if ((int) $data['version'] !== (int) $form->version) {
            throw ValidationException::withMessages(['version' => 'The clinic just updated this form. Please fill it again.']);
        }
        if (! empty($data['appointment_id']) && ! DB::table('appointments')->where('client_id', $client->id)->where('id', $data['appointment_id'])->exists()) {
            abort(404);
        }
        $this->inBranch($client->branch_id, fn (): int => $forms->submit($form, $client->id, $data, null));

        return redirect('/account/forms')->with('account_success', 'Thank you. Your form is signed and saved with the clinic.');
    }

    public function signed(int $consent): View
    {
        $row = DB::table('consents')->whereIn('client_id', $this->clients()->pluck('id'))->find($consent);
        abort_unless($row, 404);
        $template = DB::table('form_templates')->find($row->form_template_id);

        return $this->page('account.signed', [
            'consent' => $row, 'brand' => ClinicBrand::card($row->branch_id),
            'form' => ['name' => $template?->name ?? 'Signed form', 'content' => (string) $row->template_snapshot, 'fields' => json_decode($row->fields_snapshot ?? 'null', true) ?: ['sections' => []]],
            'answers' => json_decode($row->answers ?? 'null', true) ?: [],
        ]);
    }

    public function profile(): View
    {
        return $this->page('account.profile', ['client' => $this->ownClients()->first()]);
    }

    public function saveProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100', 'phone' => 'required|string|max:40', 'birth_date' => 'nullable|date|before:today', 'address' => 'nullable|string|max:255',
            'emergency_name' => 'nullable|string|max:100', 'emergency_phone' => 'nullable|string|max:40',
        ]);
        $account = $this->account();
        $account->forceFill(['name' => $data['name'], 'phone' => $data['phone']])->save();
        DB::table('clients')->whereIn('id', $this->ownClients()->pluck('id'))->update($data + ['updated_at' => now()]);

        return back()->with('account_success', 'Your details are saved.');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate(['current_password' => 'required|current_password:customer', 'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::min(8)]]);
        $this->account()->forceFill(['password' => $data['password']])->save();

        return back()->with('account_success', 'Your password is changed.');
    }

    /** @return array{0: object, 1: object} */
    private function formFor(int $template, int $clientId): array
    {
        $clients = $this->clients();
        $client = $clientId ? $clients->firstWhere('id', $clientId) : $clients->first();
        abort_unless($client, 404);
        $form = DB::table('form_templates')->where('branch_id', $client->branch_id)->where('status', 'active')->find($template);
        abort_unless($form, 404);

        return [$client, $form];
    }

    /** Gift cards the client bought, was sent to their email or phone, or added with a code. */
    public function giftCardList(): View
    {
        $ids = $this->clients()->pluck('id');
        $cards = $this->giftCards()->map(function (object $card) use ($ids): object {
            $card->bought = $ids->contains($card->purchaser_client_id);
            $card->received = ! $card->bought || $this->sentToMe($card) || $ids->contains($card->holder_client_id);
            $card->package = $card->package_id ? DB::table('packages')->where('id', $card->package_id)->value('name') : null;
            $card->from = $card->purchaser_client_id && ! $card->bought ? DB::table('clients')->where('id', $card->purchaser_client_id)->value('name') : null;
            $card->expired = $card->expires_on && $card->expires_on < today()->toDateString();

            return $card;
        });

        return $this->page('account.gift-cards', ['cards' => $cards]);
    }

    /** Adds a gift card someone gave the client by its code, so it shows in their account. */
    public function claimGiftCard(Request $request, GiftCards $giftCards): RedirectResponse
    {
        $data = $request->validate(['code' => 'required|string|max:30'], ['code.required' => 'Type the code from the gift card.']);
        $card = DB::table('gift_cards')->join('branches', 'branches.id', '=', 'gift_cards.branch_id')->where('branches.organization_id', $this->account()->organization_id)
            ->where('gift_cards.code', $giftCards->normalize($data['code']))->first(['gift_cards.*']);
        $ids = $this->clients()->pluck('id');
        if (! $card || $card->status === 'void') {
            throw ValidationException::withMessages(['code' => 'We could not find that gift card code.']);
        }
        if ($card->holder_client_id && ! $ids->contains($card->holder_client_id)) {
            throw ValidationException::withMessages(['code' => 'This gift card is already used by someone else.']);
        }
        $clientId = $this->inBranch($card->branch_id, fn (): int => app(OrderService::class)->clientFor($this->account()));
        DB::table('gift_cards')->where('id', $card->id)->update(['holder_client_id' => $card->holder_client_id ?? $clientId, 'updated_at' => now()]);
        request()->attributes->remove('account.clients');

        return redirect('/account/gift-cards')->with('account_success', 'Gift card '.GiftCards::pretty($card->code).' is now in your account.');
    }

    /** Turns a package gift card into the client's own package, ready to book. */
    public function redeemGiftCard(int $card, GiftCards $giftCards): RedirectResponse
    {
        $row = $this->giftCards()->firstWhere('id', $card);
        if (! $row || ! ($this->sentToMe($row) || $this->clients()->pluck('id')->contains($row->holder_client_id))) {
            abort(404);
        }
        $this->inBranch($row->branch_id, function () use ($row, $giftCards): void {
            BranchDB::transaction(fn (): int => $giftCards->redeemPackage($giftCards->usable($row->code), app(OrderService::class)->clientFor($this->account()), null));
        });

        return redirect('/account/packages')->with('account_success', 'The package is yours. Book your first session.');
    }

    /** @return Collection<int, object> */
    private function giftCards(): Collection
    {
        $account = $this->account();
        $ids = $this->clients()->pluck('id');
        $phone = preg_replace('/\D/', '', (string) $account->phone);

        return DB::table('gift_cards')->join('branches', 'branches.id', '=', 'gift_cards.branch_id')->where('branches.organization_id', $account->organization_id)
            ->where('gift_cards.status', '!=', 'void')
            ->where(function ($query) use ($ids, $account, $phone): void {
                $query->whereIn('gift_cards.purchaser_client_id', $ids)->orWhereIn('gift_cards.holder_client_id', $ids)->orWhereRaw('lower(gift_cards.recipient_email) = ?', [Str::lower($account->email)]);
                if (strlen($phone) >= 7) {
                    $query->orWhereRaw("regexp_replace(coalesce(gift_cards.recipient_phone, ''), '[^0-9]', '') = ?", [$phone]);
                }
            })->orderByDesc('gift_cards.id')->get(['gift_cards.*', 'branches.name as branch']);
    }

    private function sentToMe(object $card): bool
    {
        $phone = preg_replace('/\D/', '', (string) $this->account()->phone);

        return Str::lower((string) $card->recipient_email) === Str::lower($this->account()->email)
            || (strlen($phone) >= 7 && preg_replace('/\D/', '', (string) $card->recipient_phone) === $phone);
    }

    private function account(): CustomerAccount
    {
        return Auth::guard('customer')->user();
    }

    /**
     * The client records on the signed-in account, read once per request.
     *
     * @return Collection<int, object>
     */
    private function clients(): Collection
    {
        $attributes = request()->attributes;
        if (! $attributes->has('account.clients')) {
            $attributes->set('account.clients', DB::table('clients')->where('customer_account_id', $this->account()->id)->orderBy('id')->get());
        }

        return $attributes->get('account.clients');
    }

    /**
     * The account holder's own client records, one per branch, without the people they booked for.
     *
     * @return Collection<int, object>
     */
    private function ownClients(): Collection
    {
        return $this->clients()->filter(fn (object $client): bool => Str::lower((string) $client->email) === Str::lower($this->account()->email))->values();
    }

    /**
     * The ids of the visits this account can see: its own, and those it booked for other people.
     *
     * @return list<int>
     */
    private function visitIds(): array
    {
        $ids = app(CustomerAccounts::class)->visitIds($this->account()->id, $this->account()->email);

        return [...$ids['own'], ...$ids['others']];
    }

    /**
     * How many visits, not counting cancelled ones, are the account holder's own and how many are for others.
     *
     * @param  Collection<int, object>  $visits
     * @return array{own: int, others: int}
     */
    private function visitCounts(Collection $visits): array
    {
        $kept = $visits->where('status', '!=', 'cancelled');

        return ['own' => $kept->whereNull('for')->count(), 'others' => $kept->whereNotNull('for')->count()];
    }

    /**
     * The account's visits, newest first. "for" names the person when the visit is not the holder's own, and
     * "booked_by" names whoever booked it from another account.
     *
     * @return Collection<int, object>
     */
    private function visits(): Collection
    {
        $followUps = app(FollowUps::class);
        $ids = app(CustomerAccounts::class)->visitIds($this->account()->id, $this->account()->email);
        $bookers = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->join('clients', 'clients.id', '=', 'orders.client_id')
            ->whereIn('order_items.appointment_id', $ids['own'])->where(fn ($query) => $query->whereNull('clients.customer_account_id')->orWhere('clients.customer_account_id', '!=', $this->account()->id))
            ->pluck('clients.name', 'order_items.appointment_id');

        return DB::table('appointments')->join('services', 'services.id', '=', 'appointments.service_id')->leftJoin('staff', 'staff.id', '=', 'appointments.staff_id')
            ->join('branches', 'branches.id', '=', 'appointments.branch_id')->join('clients', 'clients.id', '=', 'appointments.client_id')
            ->whereIn('appointments.id', [...$ids['own'], ...$ids['others']])->orderByDesc('appointments.starts_at')
            ->get(['appointments.*', 'services.name as service', 'staff.id as staff_key', 'branches.name as branch', 'branches.slug', 'clients.name as person'])
            ->map(function (object $visit) use ($followUps, $ids, $bookers): object {
                $visit->for = in_array($visit->id, $ids['own'], true) ? null : $visit->person;
                $visit->booked_by = $bookers[$visit->id] ?? null;
                $visit->reference = BookingDocuments::reference($visit->id);
                $staff = $visit->staff_key ? DB::table('staff')->find($visit->staff_key, ['id', 'name', 'user_id', 'branch_id']) : null;
                $visit->practitioner = $staff ? PractitionerName::display($staff) : null;
                $visit->session = $visit->client_package_id ? $this->inBranch($visit->branch_id, fn (): ?array => $followUps->session($visit)) : null;

                return $visit;
            });
    }

    /** @return Collection<int, object> */
    private function toSchedule(Collection $ids): Collection
    {
        return DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->whereIn('orders.client_id', $ids)
            ->where('orders.status', '!=', 'cancelled')->where('order_items.status', 'to_schedule')->orderBy('order_items.id')
            ->get(['order_items.*', 'orders.number']);
    }

    /** @return Collection<int, object> */
    private function packages(Collection $ids): Collection
    {
        return DB::table('client_packages')->join('packages', 'packages.id', '=', 'client_packages.package_id')->whereIn('client_packages.client_id', $ids)
            ->orderByDesc('client_packages.id')->get(['client_packages.*', 'packages.name'])
            ->map(function (object $package): object {
                $package->booked = DB::table('appointments')->where('client_package_id', $package->id)->whereIn('status', ['confirmed', 'checked_in'])->count();
                $package->left = max(0, $package->sessions_total - $package->sessions_used - $package->booked);
                $package->expired = $package->expires_on && $package->expires_on < today()->toDateString();

                return $package;
            });
    }

    /** @return list<array<string, mixed>> */
    private function pendingForms(Collection $clients): array
    {
        $pending = [];
        foreach ($clients as $client) {
            foreach ($this->inBranch($client->branch_id, fn (): array => app(FormSchema::class)->pending($client->id)) as $form) {
                $pending[] = $form + ['client_id' => $client->id];
            }
        }

        return $pending;
    }

    /** Runs work as if the visitor were browsing that branch, then puts the request's branch back. */
    private function inBranch(int $branchId, callable $work): mixed
    {
        $before = [$this->context->organizationId, $this->context->branchId, $this->context->branchIds, $this->context->aggregate];
        $this->context->setBranch(DB::table('branches')->find($branchId));
        try {
            return $work();
        } finally {
            [$this->context->organizationId, $this->context->branchId, $this->context->branchIds, $this->context->aggregate] = $before;
        }
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, array $data): View
    {
        $client = $this->clients()->first();
        $branch = $client ? DB::table('branches')->find($client->branch_id) : DB::table('branches')->where('active', true)->orderBy('id')->first();

        return view($view, $data + [
            'account' => $this->account(), 'brand' => ClinicBrand::card($branch?->id), 'branch' => $branch,
            'money' => fn (int $cents): string => BookingDocuments::money($cents, (string) ($branch->currency ?? 'CAD')),
        ]);
    }
}
