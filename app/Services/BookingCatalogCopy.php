<?php

namespace App\Services;

final class BookingCatalogCopy
{
    private const SAMPLE_DESCRIPTIONS = [
        'Personalized care with our specialist team.',
        'Sample consultation at the second branch',
    ];

    private const DESCRIPTIONS = [
        'hydrafacial' => 'A device-assisted facial that combines cleansing, exfoliation and hydration in one visit.',
        'skin consultation' => 'Meet a practitioner to discuss your skin, current routine and the treatments you would like to explore.',
        'exosome consultation' => 'Discuss exosome treatments with a practitioner and ask about the procedure, suitability and aftercare.',
        'microdermabrasion' => 'A practitioner uses a handheld tool to exfoliate the surface of your skin.',
        'signature haircut' => 'Talk through your preferred length and shape with your stylist before your cut.',
        'hair color & finish' => 'Choose a shade with your stylist, then settle in for your colour application and finish.',
        'relaxation massage' => 'A hands-on massage with time to discuss pressure preferences and the areas you would like to focus on.',
        'signature facial' => 'A facial care session with your practitioner. Discuss your skin preferences before the treatment begins.',
    ];

    public static function description(string $serviceName, ?string $storedDescription): string
    {
        $description = trim($storedDescription ?? '');
        if ($description !== '' && ! in_array($description, self::SAMPLE_DESCRIPTIONS, true)) {
            return $description;
        }

        return self::DESCRIPTIONS[strtolower(trim($serviceName))] ?? 'Contact the branch for procedure details before booking.';
    }
}
