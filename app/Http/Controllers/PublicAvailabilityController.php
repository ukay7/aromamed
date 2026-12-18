<?php

namespace App\Http\Controllers;

use App\Services\BookingAvailability;
use App\Services\ShopCart;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicAvailabilityController extends Controller
{
    public function __invoke(Request $request, BookingAvailability $availability, ShopCart $cart): JsonResponse
    {
        $data = $request->validate([
            'service_id' => ['required', 'integer', 'min:1'],
            'staff_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $days = $availability->week((int) $data['service_id'], (int) $data['staff_id'], CarbonImmutable::parse($data['date'], config('app.timezone'))->startOfDay());

        return response()->json(['days' => $cart->withoutHeld($days, (int) $data['service_id'], (int) $data['staff_id'])]);
    }
}
