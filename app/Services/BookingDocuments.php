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

        return [
            'name' => $settings['clinic_name'] ?? 'Aroma Med Spa', 'branch' => $branch?->name, 'location' => $settings['location'] ?? $branch?->location,
            'phone' => $settings['phone'] ?? '', 'email' => $settings['email'] ?? '', 'currency' => $settings['currency'] ?? 'CAD',
            'timezone' => $settings['timezone'] ?? config('app.timezone'), 'tax_percent' => (float) ($settings['tax_percent'] ?? 0),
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
        $invoice = BranchDB::table('invoices')->where('appointment_id', $id)->first(['id', 'number', 'total_cents']);
        $paid = $invoice ? (int) BranchDB::table('payments')->where('invoice_id', $invoice->id)->sum('amount_cents') : 0;
        $package = $row->client_package_id ? BranchDB::table('client_packages')->join('packages', 'packages.id', '=', 'client_packages.package_id')
            ->where('client_packages.id', $row->client_package_id)->value('packages.name') : null;

        return [
            'id' => $row->id, 'reference' => self::reference($row->id), 'status' => $row->status, 'notes' => $row->notes,
            'starts_at' => CarbonImmutable::parse($row->starts_at), 'ends_at' => CarbonImmutable::parse($row->ends_at),
            'duration' => (int) $row->duration, 'buffer' => (int) $row->buffer, 'price_cents' => (int) $row->price_cents,
            'service' => $service?->name, 'practitioner' => BranchDB::table('staff')->where('id', $row->staff_id)->value('name'),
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
            ->where('invoice_id', $id)->orderBy('payments.id')->get(['payments.id', 'payments.amount_cents', 'payments.reference', 'payments.created_at', 'payment_methods.name as method']);
        $paid = (int) $payments->sum('amount_cents');

        return [
            'invoice' => $invoice, 'client' => BranchDB::table('clients')->find($invoice->client_id),
            'lines' => BranchDB::table('invoice_lines')->where('invoice_id', $id)->get(), 'payments' => $payments,
            'paid_cents' => $paid, 'balance_cents' => (int) $invoice->total_cents - $paid,
            'booking_reference' => $invoice->appointment_id ? self::reference((int) $invoice->appointment_id) : null,
        ];
    }

    public static function money(int $cents, string $currency): string
    {
        return $currency.' '.number_format($cents / 100, 2);
    }

    /** @param array<string, mixed> $data */
    public function pdf(string $view, array $data, string $filename): \Illuminate\Http\Response
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->setChroot(public_path());
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view($view, $data)->render());
        $pdf->setPaper('A4');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug($filename).'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
