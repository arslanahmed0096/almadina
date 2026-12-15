<?php

namespace App\Services;

use App\Models\Brand;
use Illuminate\Support\Facades\DB;

class AltModelNumberGenerator
{
    /**
     * Build a salesman-identifiable Alternative Model Number with NO "AME" code digits.
     * Format: {BRAND3}-{ADJUSTED_MODEL}-{PRODUCT_INITIALS}
     * Examples:
     *   AIR CURTAIN-SIGNATURE-SAR621W -> SIG-S621W-AC
     *   AIR FRYER-AMPEX-MN-1000 DE    -> AMP-M1000-AF
     *   AIR FRYER-ANEX-AG-2015        -> ANE-A2015-AF
     *   AIR FRYER-ANEX-AG-2016        -> ANE-A2016-AF
     */
    public static function generate(
        string $productName,
        ?string $productCode = null,
        ?string $brandName = null,
        ?int $brandId = null,
        ?int $excludeProductId = null
    ): string {
        if (($brandName === null || trim($brandName) === '') && $brandId) {
            $brandName = (string) Brand::where('id', $brandId)->value('name');
        }

        $segments = array_values(array_filter(array_map('trim', explode('-', $productName))));

        // 1. Product / Category Initials (e.g. AIR FRYER -> AF, AIR CURTAIN -> AC, DRYER -> DR)
        $prodPrefixRaw = $segments[0] ?? $productName;
        $words = array_values(array_filter(
            preg_split('/[\s&\/]+/', strtoupper($prodPrefixRaw)) ?: [],
            fn ($w) => preg_replace('/[^A-Z]/', '', $w) !== ''
        ));
        if (count($words) >= 2) {
            $w1 = preg_replace('/[^A-Z]/', '', $words[0]);
            $w2 = preg_replace('/[^A-Z]/', '', $words[1]);
            $prodInitials = substr($w1, 0, 1) . substr($w2, 0, 1);
        } else {
            $single = preg_replace('/[^A-Z]/', '', $words[0] ?? 'PR');
            $prodInitials = str_pad(substr($single ?: 'PR', 0, 2), 2, 'X');
        }

        // 2. Brand 3-letter code (letters only)
        $brandLetters = preg_replace('/[^A-Z]/', '', strtoupper((string) $brandName));
        if (strlen($brandLetters) < 2) {
            $fallback = $segments[1] ?? $segments[0] ?? 'PRD';
            $brandLetters = preg_replace('/[^A-Z]/', '', strtoupper($fallback));
        }
        $brandShort = str_pad(substr($brandLetters ?: 'PRD', 0, 3), 3, 'X');

        // 3. Adjusted Model Token (keeps 1st char + key digits/tail so salesmen recognize it,
        //    while differing from the exact manufacturer model number)
        if (count($segments) >= 3) {
            $modelRaw = implode(' ', array_slice($segments, 2));
        } elseif (count($segments) === 2) {
            $modelRaw = $segments[1];
        } else {
            $modelRaw = $productName;
        }
        $modelUpper = strtoupper(trim($modelRaw));
        $modelClean = preg_replace('/[^A-Z0-9]/', '', $modelUpper);
        $firstChar = $modelClean !== '' ? substr($modelClean, 0, 1) : 'M';

        // Extract digits & trailing code characters from the model
        preg_match_all('/[0-9]+/', $modelUpper, $digitMatches);
        $allDigits = implode('', $digitMatches[0] ?? []);

        if ($allDigits !== '') {
            // Take up to 4 most-significant/last digits (distinguishes 2015 vs 2016 vs 1269)
            $numPart = strlen($allDigits) > 4 ? substr($allDigits, -4) : $allDigits;
            // If model ends with a short letter tag right after digits (e.g. 621W, 30AFS), keep 1 char
            $tailLetter = '';
            if (preg_match('/[0-9]([A-Z])/', $modelClean, $m)) {
                $tailLetter = $m[1];
            }
            $modelHint = $firstChar . $numPart . $tailLetter;
        } else {
            // Purely alphabetic model fallback
            $modelHint = substr($modelClean ?: 'MOD', 0, 5);
        }

        $base = "{$brandShort}-{$modelHint}-{$prodInitials}";

        if (! self::exists($base, $excludeProductId)) {
            return $base;
        }

        // Fallback 1: append extra distinguishing letter(s) from trailing word (e.g. "Digital" -> D, "GC" -> G)
        $modelWords = array_values(array_filter(preg_split('/\s+/', $modelUpper) ?: []));
        if (count($modelWords) > 1) {
            $lastWordLetters = preg_replace('/[^A-Z]/', '', end($modelWords));
            if ($lastWordLetters !== '') {
                for ($len = 1; $len <= min(2, strlen($lastWordLetters)); $len++) {
                    $candidate = "{$brandShort}-{$modelHint}" . substr($lastWordLetters, 0, $len) . "-{$prodInitials}";
                    if (! self::exists($candidate, $excludeProductId)) {
                        return $candidate;
                    }
                }
            }
        }

        // Fallback 2: append sequential number before initials (e.g. ANE-A2024-2-AF)
        for ($i = 2; $i <= 999; $i++) {
            $candidate = "{$brandShort}-{$modelHint}{$i}-{$prodInitials}";
            if (! self::exists($candidate, $excludeProductId)) {
                return $candidate;
            }
        }

        return "{$brandShort}-{$modelHint}-" . strtoupper(substr(uniqid(), -3)) . "-{$prodInitials}";
    }

    private static function exists(string $altModel, ?int $excludeProductId = null): bool
    {
        return DB::table('products')
            ->where('alt_model_number', $altModel)
            ->when($excludeProductId, fn ($q) => $q->where('id', '!=', $excludeProductId))
            ->exists();
    }
}
