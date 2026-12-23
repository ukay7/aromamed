<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Dompdf\{Dompdf, Options};
use Illuminate\Support\Str;

/**
 * Booking references and the PDF documents (booking confirmation, invoice) for the current branch.
 */
class BookingDocuments
{
    public static function reference(int $appointmentId): string
    {
        return 'AM-'.str_pad((string) $appointmentId, 6, '0', STR_PAD_LEFT);
    }

    /** @return array<string, mixed> */
    public function clinic(): array
    {
        $settings = BranchDB::table('settings')->pluck('value', 'key');
        $branch = \Illuminate\Support\Facades\DB::table('branches')->find(app(BranchContext::class)->branchId);

        $brand = ClinicBrand::card($branch?->id);
        $theme = app(BranchTheme::class)->forBranch($branch?->id);

        return [
            'name' => $brand['name'], 'branch' => $branch?->name, 'location' => $settings['location'] ?? $branch?->location,
            'phone' => $brand['phone'] ?? '', 'email' => $brand['email'] ?? '', 'currency' => $settings['currency'] ?? 'CAD',
            'timezone' => $settings['timezone'] ?? config('app.timezone'), 'tax_percent' => (float) ($settings['tax_percent'] ?? 0),
            'legal_name' => $brand['legal_name'], 'tagline' => $brand['tagline'], 'address' => $brand['address'], 'website' => $brand['website_label'],
            'tax_number' => $brand['tax_number'], 'footer' => $brand['invoice_footer'], 'logo' => ClinicBrand::invoiceLogoData($branch?->id),
            'accent' => $theme['primary'], 'deep' => $theme['sidebar'],
        ];
    }

    /** @return array<string, mixed>|null */
    public function appointment(int $id): ?array
    {
        $row = BranchDB::table('appointments')->find($id);
        if (! $row) {
            return null;
        }
        $client = BranchDB::table('clients')->find($row->client_id);
        $service = BranchDB::table('services')->find($row->service_id);
        $invoice = BranchDB::table('invoices')->where(fn ($query) => $query->where('appointment_id', $id)
            ->orWhereIn('id', BranchDB::table('invoice_lines')->where('item_type', 'appointment')->where('item_id', $id)->select('invoice_id')))
            ->orderBy('id')->first(['id', 'number', 'total_cents']);
        $paid = $invoice ? (int) BranchDB::table('payments')->where('invoice_id', $invoice->id)->sum('amount_cents') : 0;
        $package = $row->client_package_id ? BranchDB::table('client_packages')->join('packages', 'packages.id', '=', 'client_packages.package_id')
            ->where('client_packages.id', $row->client_package_id)->value('packages.name') : null;

        return [
            'id' => $row->id, 'reference' => self::reference($row->id), 'status' => $row->status, 'notes' => $row->notes,
            'starts_at' => CarbonImmutable::parse($row->starts_at), 'ends_at' => CarbonImmutable::parse($row->ends_at),
            'duration' => (int) $row->duration, 'buffer' => (int) $row->buffer, 'price_cents' => (int) $row->price_cents,
            'service' => $service?->name, 'practitioner' => PractitionerName::displayById((int) $row->staff_id),
            'client' => ['name' => $client?->name, 'email' => $client?->email, 'phone' => $client?->phone],
            'package' => $package,
            'invoice' => $invoice ? ['id' => $invoice->id, 'number' => $invoice->number, 'total_cents' => (int) $invoice->total_cents, 'balance_cents' => (int) $invoice->total_cents - $paid] : null,
            'created_at' => CarbonImmutable::parse($row->created_at),
        ];
    }

    /** @return array<string, mixed>|null */
    public function invoice(int $id): ?array
    {
        $invoice = BranchDB::table('invoices')->find($id);
        if (! $invoice) {
            return null;
        }
        $payments = BranchDB::table('payments')->join('payment_methods', 'payments.payment_method_id', '=', 'payment_methods.id')
            ->where('invoice_id', $id)->orderBy('payments.id')->get(['payments.id', 'payments.amount_cents', 'payments.reference', 'payments.refund_of', 'payments.created_at', 'payment_methods.name as method']);
        $paid = (int) $payments->sum('amount_cents');
        $lines = BranchDB::table('invoice_lines')->where('invoice_id', $id)->orderBy('id')->get();
        $visitIds = $lines->where('item_type', 'appointment')->pluck('item_id')->push($invoice->appointment_id)->filter()->map(fn ($visit): int => (int) $visit)->unique()->sort()->values();
        $visits = BranchDB::table('appointments')->leftJoin('clients', 'clients.id', '=', 'appointments.client_id')->whereIn('appointments.id', $visitIds)
            ->get(['appointments.id', 'appointments.starts_at', 'appointments.staff_id', 'appointments.client_id', 'clients.name as client'])->keyBy('id');
        $lines = $lines->map(function (object $line) use ($visits, $invoice): object {
            $visit = $line->item_type === 'appointment' ? $visits->get($line->item_id) : null;
            $line->detail = $visit ? implode(' · ', array_filter([
                CarbonImmutable::parse($visit->starts_at)->format('D, M j, Y · g:i A'),
                PractitionerName::displayById((int) $visit->staff_id),
                (int) $visit->client_id !== (int) $invoice->client_id ? 'for '.$visit->client : null,
            ])) : null;

            return $line;
        });

        return [
            'invoice' => $invoice, 'client' => BranchDB::table('clients')->find($invoice->client_id),
            'lines' => $lines, 'payments' => $payments,
            'paid_cents' => $paid, 'balance_cents' => (int) $invoice->total_cents - $paid,
            'booking_reference' => $invoice->appointment_id ? self::reference((int) $invoice->appointment_id) : null,
            'order' => BranchDB::table('orders')->where('invoice_id', $id)->first(['id', 'number', 'source']),
            'visit_references' => $visitIds->map(fn (int $visit): string => self::reference($visit))->all(),
        ];
    }

    public static function money(int $cents, string $currency): string
    {
        return $currency.' '.number_format($cents / 100, 2);
    }

    /** A price as the booking page shows it: "$70", or "$70.50" when there are cents. */
    public static function shortMoney(int $cents, string $currency): string
    {
        $symbol = ['CAD' => '$', 'USD' => '$', 'GBP' => '£', 'EUR' => '€'][$currency] ?? $currency.' ';

        return $symbol.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    /**
     * The document as a PDF response. A document longer than a page is drawn a second time with its page count,
     * so its footer can say "Page 1 of 2".
     *
     * @param  array<string, mixed>  $data
     */
    public function pdf(string $view, array $data, string $filename): \Illuminate\Http\Response
    {
        $pdf = $this->render($view, $data);
        $pages = $pdf->getCanvas()->get_page_count();
        if ($pages > 1) {
            $pdf = $this->render($view, $data + ['page_count' => $pages]);
        }

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug($filename).'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function render(string $view, array $data): Dompdf
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Helvetica');
        $options->setChroot(public_path());
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view($view, $data)->render());
        $pdf->setPaper('letter');
        $pdf->render();

        return $pdf;
    }
}
