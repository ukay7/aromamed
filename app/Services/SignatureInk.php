<?php

namespace App\Services;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A drawn signature, kept as pen strokes instead of an image: {"w":4800,"h":1700,"strokes":[[x,y,x,y,...],...]}.
 * Every number is a whole tenth of a pixel inside the w × h box, so it stays sharp at any size and nothing is uploaded.
 */
class SignatureInk implements ValidationRule
{
    public const MAX_LENGTH = 60000;

    private const MAX_STROKES = 300;

    private const MIN_INK = 800;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ink = is_string($value) ? json_decode($value, true, 4) : null;
        if (! is_array($ink) || ! $this->isDrawing($ink)) {
            $fail('The signature could not be read. Clear the box and sign again.');
        } elseif ($this->inkLength($ink['strokes']) < self::MIN_INK) {
            $fail('That is too short for a signature. Please sign in full.');
        }
    }

    /** A saved signature as an SVG data URI, for PDFs. Null when the value is not a drawing. */
    public static function svgDataUri(?string $value): ?string
    {
        $ink = is_string($value) ? json_decode($value, true, 4) : null;
        if (! is_array($ink) || ! (new self)->isDrawing($ink)) {
            return null;
        }
        $lines = '';
        foreach ($ink['strokes'] as $stroke) {
            $points = [];
            for ($index = 0; $index < count($stroke); $index += 2) {
                $points[] = $stroke[$index].','.$stroke[$index + 1];
            }
            if (count($points) === 1) {
                $points[] = $points[0];
            }
            $lines .= '<polyline points="'.implode(' ', $points).'"/>';
        }
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$ink['w'].' '.$ink['h'].'"><g fill="none" stroke="#241a20" stroke-width="'.max(18, (int) ($ink['w'] / 180)).'" stroke-linecap="round" stroke-linejoin="round">'.$lines.'</g></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** @param array<mixed> $ink */
    private function isDrawing(array $ink): bool
    {
        if (array_keys($ink) !== ['w', 'h', 'strokes'] || ! $this->within($ink['w'], 1000, 20000) || ! $this->within($ink['h'], 500, 10000)) {
            return false;
        }
        if (! is_array($ink['strokes']) || ! array_is_list($ink['strokes']) || ! $ink['strokes'] || count($ink['strokes']) > self::MAX_STROKES) {
            return false;
        }
        foreach ($ink['strokes'] as $stroke) {
            if (! is_array($stroke) || ! array_is_list($stroke) || ! $stroke || count($stroke) % 2) {
                return false;
            }
            foreach ($stroke as $index => $number) {
                if (! $this->within($number, 0, $index % 2 ? $ink['h'] : $ink['w'])) {
                    return false;
                }
            }
        }

        return true;
    }

    private function within(mixed $number, int $min, int $max): bool
    {
        return is_int($number) && $number >= $min && $number <= $max;
    }

    /** @param list<list<int>> $strokes */
    private function inkLength(array $strokes): float
    {
        $length = 0.0;
        foreach ($strokes as $stroke) {
            for ($index = 2; $index < count($stroke); $index += 2) {
                $length += hypot($stroke[$index] - $stroke[$index - 2], $stroke[$index + 1] - $stroke[$index - 1]);
            }
        }

        return $length;
    }
}
