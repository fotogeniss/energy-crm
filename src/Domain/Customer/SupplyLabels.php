<?php

/**
 * (475) Οι παροχές ενός πελάτη με τον πάροχο: «Volton · Ρεύμα» αντί για
 * σκέτο «Ρεύμα» στη λίστα πελατών.
 *
 * Το ερώτημα της λίστας δίνει μία συμβολοσειρά `είδος:πάροχος|…` (μόνο από
 * αιτήσεις που δεν ακυρώθηκαν). Εδώ γίνεται λίστα, χωρίς διπλά.
 *
 * Καθαρή λογική, χωρίς WordPress.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Customer;

final class SupplyLabels
{
    private function __construct()
    {
    }

    /**
     * @return list<array{kind: string, provider: string}>
     */
    public static function parse(?string $packed): array
    {
        $out  = [];
        $seen = [];

        foreach (explode('|', (string) $packed) as $part) {
            $part = trim($part);

            if (! str_contains($part, ':')) {
                continue;
            }

            [$kind, $provider] = array_map('trim', explode(':', $part, 2));

            $key = $kind . ':' . $provider;

            if (! in_array($kind, ['power', 'gas', 'internet'], true) || $provider === '' || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $out[] = ['kind' => $kind, 'provider' => $provider];
        }

        return $out;
    }
}
