<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * The words on the website that the clinic can change: the About page and opening hours (Clinic settings →
 * Website), the map link (Clinic settings → Address & contact) and the questions and answers (Website FAQs).
 * Texts that were never saved, or are saved empty, fall back to config/site_content.php.
 */
class SiteContent
{
    /** Settings that hold the About page, in the order they are edited. */
    public const ABOUT_KEYS = [
        'about_intro', 'about_title', 'about_text', 'about_points', 'about_promises_title', 'about_promises',
        'about_team_title', 'about_team_text', 'about_team_points',
    ];

    /**
     * The About texts as the clinic wrote them, or the starting text where a setting is empty.
     * Placeholders such as {clinic} are kept, so this is what the settings form shows.
     *
     * @return array<string, string>
     */
    public static function aboutTexts(?int $branchId): array
    {
        $saved = $branchId ? DB::table('settings')->where('branch_id', $branchId)->whereIn('key', self::ABOUT_KEYS)->pluck('value', 'key')->all() : [];
        $texts = [];
        foreach (self::ABOUT_KEYS as $key) {
            $texts[$key] = trim((string) ($saved[$key] ?? '')) ?: (string) config('site_content.about.'.$key);
        }

        return $texts;
    }

    /**
     * The About page ready to show: paragraphs, points and "Title: sentence" pairs split up.
     *
     * @param  array<string, mixed>  $brand  the clinic card from ClinicBrand
     * @return array{intro: string, title: string, paragraphs: list<string>, points: list<string>, promises_title: string, promises: list<array{title: string, text: string}>, team_title: string, team_text: string, team_points: list<array{title: string, text: string}>}
     */
    public static function about(?int $branchId, array $brand, int $noticeHours = 0): array
    {
        $texts = array_map(fn (string $text): string => self::fill($text, $brand, $noticeHours), self::aboutTexts($branchId));

        return [
            'intro' => $texts['about_intro'],
            'title' => $texts['about_title'],
            'paragraphs' => array_values(array_filter(array_map('trim', preg_split('/\R\s*\R/', $texts['about_text']) ?: []))),
            'points' => self::lines($texts['about_points']),
            'promises_title' => $texts['about_promises_title'],
            'promises' => self::pairs($texts['about_promises']),
            'team_title' => $texts['about_team_title'],
            'team_text' => $texts['about_team_text'],
            'team_points' => self::pairs($texts['about_team_points']),
        ];
    }

    /**
     * The questions the website shows, in the clinic's order: the active ones in Website FAQs.
     * Before any clinic is set up the starting ones show. A question about the booking notice is left out
     * while the clinic needs no notice.
     *
     * @param  array<string, mixed>  $brand
     * @return list<array{question: string, answer: string}>
     */
    public static function faqs(?int $branchId, array $brand, int $noticeHours = 0): array
    {
        $faqs = $branchId
            ? DB::table('website_faqs')->where('branch_id', $branchId)->where('status', 'active')->orderBy('sort_order')->orderBy('id')->get(['question', 'answer'])->map(fn (object $faq): array => [$faq->question, $faq->answer])
            : collect(config('site_content.faqs'));

        return $faqs->reject(fn (array $faq): bool => $noticeHours < 1 && str_contains($faq[0].$faq[1], '{notice}'))
            ->map(fn (array $faq): array => ['question' => self::fill($faq[0], $brand, $noticeHours), 'answer' => self::fill($faq[1], $brand, $noticeHours)])
            ->values()->all();
    }

    /** Gives a branch its own copy of the starting questions, so they show in Website FAQs and can be edited. */
    public static function seedFaqs(int $branchId): void
    {
        if (DB::table('website_faqs')->where('branch_id', $branchId)->exists()) {
            return;
        }
        foreach (array_values(config('site_content.faqs')) as $index => [$question, $answer]) {
            DB::table('website_faqs')->insert([
                'branch_id' => $branchId, 'question' => $question, 'answer' => $answer, 'sort_order' => ($index + 1) * 10,
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /**
     * Opening hours the clinic typed for the website, one "Days: hours" line per row, or null to use the
     * team's working hours.
     *
     * @return list<array{days: string, hours: string, open: bool}>|null
     */
    public static function hours(?int $branchId): ?array
    {
        $rows = [];
        foreach (self::lines((string) self::setting($branchId, 'opening_hours')) as $line) {
            [$days, $hours] = preg_match('/^(.+?):\s+(.+)$/u', $line, $parts) ? [trim($parts[1]), trim($parts[2])] : [$line, ''];
            $rows[] = ['days' => $days, 'hours' => $hours, 'open' => ! preg_match('/\bclosed\b/i', $hours)];
        }

        return $rows ?: null;
    }

    /**
     * Where "Get directions" goes: the clinic's own Google Maps link, or a search for its address.
     *
     * @param  array<string, mixed>  $brand
     */
    public static function directions(?int $branchId, array $brand): ?string
    {
        $link = trim((string) self::setting($branchId, 'map_link'));
        if (preg_match('#^https?://#i', $link)) {
            return $link;
        }
        $address = implode(', ', $brand['address'] ?? []);

        return $address !== '' ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($address) : null;
    }

    private static function setting(?int $branchId, string $key): ?string
    {
        return $branchId ? DB::table('settings')->where('branch_id', $branchId)->where('key', $key)->value('value') : null;
    }

    /** Swaps {clinic}, {phone}, {email} and {notice} for the clinic's own details. @param array<string, mixed> $brand */
    private static function fill(string $text, array $brand, int $noticeHours): string
    {
        return strtr($text, [
            '{clinic}' => (string) ($brand['name'] ?? 'the clinic'),
            '{phone}' => (string) (($brand['phone'] ?? null) ?: 'the clinic'),
            '{email}' => (string) (($brand['email'] ?? null) ?: 'the clinic'),
            '{notice}' => $noticeHours === 1 ? '1 hour' : $noticeHours.' hours',
        ]);
    }

    /** @return list<string> */
    private static function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', $text) ?: []), fn (string $line): bool => $line !== ''));
    }

    /**
     * Lines written as "Title: sentence".
     *
     * @return list<array{title: string, text: string}>
     */
    private static function pairs(string $text): array
    {
        return array_map(function (string $line): array {
            $parts = array_map('trim', explode(':', $line, 2));

            return ['title' => $parts[0], 'text' => $parts[1] ?? ''];
        }, self::lines($text));
    }
}
