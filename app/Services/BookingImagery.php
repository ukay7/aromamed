<?php

namespace App\Services;

final class BookingImagery
{
    private const PHOTO_PATTERNS = [
        'laser' => '/laser|epilation|hair removal/i',
        'body' => '/body contour|body sculpt|cavitation/i',
        'colour' => '/colou?r|balayage|highlights|hair dye/i',
        'haircut' => '/hair|barber|blowout|styling/i',
        'massage' => '/massage|reflexology/i',
        'products' => '/exosome|serum|product|cosmetic kit/i',
        'consultation' => '/consult|assessment/i',
        'hydration' => '/hydra.?facial/i',
        'facial' => '/microdermabrasion|exfoliat/i',
        'skincare' => '/facial|skin|peel|complexion|aesthetic/i',
    ];

    public static function forService(string $serviceName, ?string $categoryName = null): string
    {
        foreach ([$serviceName, $categoryName ?? ''] as $label) {
            foreach (self::PHOTO_PATTERNS as $photo => $pattern) {
                if (preg_match($pattern, $label) === 1) {
                    return 'images/booking/'.$photo.'.webp';
                }
            }
        }

        return 'images/booking/wellness.webp';
    }
}
