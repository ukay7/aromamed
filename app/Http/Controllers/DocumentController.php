<?php

namespace App\Http\Controllers;

use App\Services\{BookingDocuments, ClinicAccess};
use Illuminate\Http\{JsonResponse, Request, Response};

class DocumentController extends Controller
{
    public function __construct(private BookingDocuments $documents, private ClinicAccess $access) {}

    public function appointmentSummary(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'appointments');
        $booking = $this->documents->appointment($id);
        abort_unless($booking, 404);

        return response()->json(['reference' => $booking['reference'], 'invoice' => $booking['invoice'], 'price_cents' => $booking['price_cents']]);
    }

    public function appointmentPdf(Request $request, int $id): Response
    {
        $this->access->authorize($request->user(), 'appointments');
        $booking = $this->documents->appointment($id);
        abort_unless($booking, 404);

        return $this->documents->pdf('pdf.booking-confirmation', ['booking' => $booking, 'clinic' => $this->documents->clinic()], 'aroma-booking-'.$booking['reference']);
    }

    public function invoicePdf(Request $request, int $id): Response
    {
        $this->access->authorize($request->user(), 'invoices');
        $data = $this->documents->invoice($id);
        abort_unless($data, 404);

        return $this->documents->pdf('pdf.invoice', $data + ['clinic' => $this->documents->clinic()], 'aroma-invoice-'.$data['invoice']->number);
    }
}
