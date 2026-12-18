<?php

namespace App\Services;

/**
 * Picks a picture for a treatment, category or product. An image uploaded by the clinic always wins;
 * otherwise a photo from aromamedspa.ca that matches the name is used.
 */
final class BookingImagery
{
    private const PHOTO_PATTERNS = [
        'images/aroma/laser-legs.webp' => '/(legs?|arms?) (or|and)|lower legs|full legs/i',
        'images/aroma/laser.webp' => '/laser|epilation|hair removal|brazilian|underarm|bikini/i',
        'images/aroma/cosmelan.webp' => '/cosmelan|acmelan|pigment|dark spot|melasma/i',
        'images/aroma/relax.webp' => '/back facial|booty|back or/i',
        'images/aroma/body.webp' => '/body|contour|sculpt|cavitation|intimate/i',
        'images/aroma/device.webp' => '/hydra.?facial|microderm|led|device|rf |radio.?frequency/i',
        'images/aroma/facial.webp' => '/facial|mask|peel|dermapl|acne/i',
        'images/aroma/skin.webp' => '/skin|needling|lash|brow|aesthetic|complexion/i',
        'images/aroma/consultation.webp' => '/consult|assessment/i',
        'images/booking/products.webp' => '/exosome|serum|product|cream|cleanser|kit/i',
        'images/booking/massage.webp' => '/massage|reflexology/i',
        'images/booking/haircut.webp' => '/hair|barber|blowout|styling/i',
    ];

    public const HERO = 'images/aroma/hero.webp';

    public const PRODUCTS = 'images/booking/products.webp';

    public const GIFT = 'images/aroma/glow.webp';

    public static function forService(string $serviceName, ?string $categoryName = null, ?string $uploaded = null, ?string $categoryUploaded = null): string
    {
        foreach ([$uploaded, $categoryUploaded] as $path) {
            if ($path) {
                return $path;
            }
        }
        foreach ([$serviceName, $categoryName ?? ''] as $label) {
            foreach (self::PHOTO_PATTERNS as $photo => $pattern) {
                if (preg_match($pattern, $label) === 1) {
                    return $photo;
                }
            }
        }

        return 'images/aroma/glow.webp';
    }

    /** Public URL for a picture path from {@see forService()} or an uploaded image path. */
    public static function url(string $path): string
    {
        return str_starts_with($path, 'media/') ? url('/'.$path) : asset($path);
    }
}
