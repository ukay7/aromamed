<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A branch's name, contact details, social links and logos. Anything the branch has never saved
 * falls back to the clinic's own details in config/clinic_brand.php.
 */
final class ClinicBrand
{
    /** Settings keys that describe the clinic to clients. */
    public const KEYS = [
        'clinic_name', 'legal_name', 'tagline', 'address_line', 'city_line', 'phone', 'email', 'website', 'tax_number',
        'instagram', 'facebook', 'tiktok', 'youtube', 'whatsapp', 'google_reviews', 'form_footer', 'invoice_footer',
        'logo_path', 'invoice_logo_path',
    ];

    /** Social links in the order they are shown, with their names. */
    public const SOCIAL = [
        'instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok',
        'youtube' => 'YouTube', 'whatsapp' => 'WhatsApp', 'google_reviews' => 'Google reviews',
    ];

    /** Uploaded images: the website logo and the logo printed on invoices. */
    public const IMAGES = ['logo' => 'logo_path', 'invoice_logo' => 'invoice_logo_path'];

    public const DEFAULT_LOGO = 'images/brand/aroma-logo.png';

    /** @return array<string, string|null> */
    public static function details(?int $branchId = null): array
    {
        $branchId ??= self::branchId();
        $saved = $branchId ? DB::table('settings')->where('branch_id', $branchId)->whereIn('key', self::KEYS)->pluck('value', 'key')->all() : [];
        $details = [];
        foreach (self::KEYS as $key) {
            $details[$key] = array_key_exists($key, $saved) ? (trim((string) $saved[$key]) ?: null) : config('clinic_brand.'.$key);
        }

        return $details;
    }

    /**
     * Everything a page, form or document header needs, with links ready to use.
     *
     * @return array{name: string, legal_name: string, tagline: ?string, address: list<string>, phone: ?string, phone_link: ?string, email: ?string, website: ?string, website_label: ?string, tax_number: ?string, social: list<array{key: string, label: string, url: string, handle: string}>, form_footer: ?string, invoice_footer: ?string, logo_url: string, invoice_logo_url: string}
     */
    public static function card(?int $branchId = null): array
    {
        $details = self::details($branchId);
        $name = $details['clinic_name'] ?: 'Aroma Med Spa';
        $social = [];
        foreach (self::SOCIAL as $key => $label) {
            if ($url = self::socialUrl($key, $details[$key])) {
                $social[] = ['key' => $key, 'label' => $label, 'url' => $url, 'handle' => self::handle($key, $details[$key])];
            }
        }
        $website = self::link($details['website']);

        return [
            'name' => $name, 'legal_name' => $details['legal_name'] ?: $name, 'tagline' => $details['tagline'],
            'address' => array_values(array_filter([$details['address_line'], $details['city_line']])),
            'phone' => $details['phone'], 'phone_link' => $details['phone'] ? 'tel:'.preg_replace('/[^0-9+]/', '', $details['phone']) : null,
            'email' => $details['email'], 'website' => $website, 'website_label' => $website ? preg_replace('#^https?://(www\.)?|/$#', '', $website) : null,
            'tax_number' => $details['tax_number'], 'social' => $social,
            'form_footer' => $details['form_footer'], 'invoice_footer' => $details['invoice_footer'],
            'logo_url' => self::imageUrl($details['logo_path']),
            'invoice_logo_url' => self::imageUrl($details['invoice_logo_path'] ?: $details['logo_path']),
        ];
    }

    public static function imageUrl(?string $path): string
    {
        return $path && Storage::disk('local')->exists($path) ? url('/'.$path) : asset(self::DEFAULT_LOGO);
    }

    /** The logo as a data URI, so PDFs can print it without reading files outside the public folder. */
    public static function invoiceLogoData(?int $branchId = null): string
    {
        $details = self::details($branchId);
        foreach ([$details['invoice_logo_path'], $details['logo_path']] as $path) {
            if ($path && Storage::disk('local')->exists($path)) {
                return self::printSized((string) Storage::disk('local')->get($path), (string) Storage::disk('local')->mimeType($path));
            }
        }

        return self::printSized((string) file_get_contents(public_path(self::DEFAULT_LOGO)), 'image/png');
    }

    /**
     * A data URI of the image, scaled down to at most 240 pixels on its longest side: sharp in print at logo size,
     * while a full-size upload would make every PDF hundreds of kilobytes. Other formats, or no GD, keep the original.
     */
    private static function printSized(string $bytes, string $mime): string
    {
        $original = 'data:'.$mime.';base64,'.base64_encode($bytes);
        if (! function_exists('imagecreatefromstring') || ! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return $original;
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return $original;
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = 240 / max($width, $height, 1);
        if ($scale >= 1) {
            return $original;
        }
        $small = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagefill($small, 0, 0, (int) imagecolorallocatealpha($small, 255, 255, 255, 127));
        imagecopyresampled($small, $image, 0, 0, 0, 0, imagesx($small), imagesy($small), $width, $height);
        ob_start();
        imagepng($small, null, 9);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** Saves an uploaded image under the branch's public media folder and returns its path. */
    public static function storeImage(UploadedFile $file, int $branchId, string $folder, string $prefix): string
    {
        $extension = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$file->getMimeType()] ?? 'png';

        return $file->storeAs("media/branches/{$branchId}/{$folder}", Str::slug($prefix).'-'.Str::lower(Str::random(12)).'.'.$extension, 'local');
    }

    public static function socialUrl(string $key, ?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $value)) {
            return $value;
        }
        $handle = ltrim($value, '@');

        return match ($key) {
            'instagram' => 'https://www.instagram.com/'.$handle,
            'tiktok' => 'https://www.tiktok.com/@'.$handle,
            'facebook' => 'https://www.facebook.com/'.$handle,
            'youtube' => 'https://www.youtube.com/@'.$handle,
            'whatsapp' => 'https://wa.me/'.preg_replace('/\D/', '', $value),
            default => self::link($value),
        };
    }

    private static function handle(string $key, ?string $value): string
    {
        $value = rtrim(trim((string) $value), '/');
        if ($key === 'whatsapp') {
            return preg_replace('#^https?://wa\.me/#', '+', $value);
        }
        if (preg_match('#^https?://#i', $value)) {
            $tail = basename(parse_url($value, PHP_URL_PATH) ?: '');

            return $tail !== '' && $key !== 'google_reviews' ? '@'.ltrim($tail, '@') : self::SOCIAL[$key];
        }

        return '@'.ltrim($value, '@');
    }

    private static function link(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : (preg_match('#^https?://#i', $value) ? $value : 'https://'.$value);
    }

    private static function branchId(): ?int
    {
        $context = app(BranchContext::class);
        if ($context->branchId && ! $context->aggregate) {
            return $context->branchId;
        }
        $first = DB::table('branches')->where('active', true)->orderBy('id')->value('id');

        return $first ? (int) $first : null;
    }
}
