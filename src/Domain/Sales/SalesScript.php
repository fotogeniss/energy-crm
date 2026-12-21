<?php

/**
 * (331) «Τι λέω στον πελάτη»: 3-5 γραμμές για το πρόγραμμα που διάλεξε ο πωλητής.
 *
 * Τι πληρώνει, τι κερδίζει, τι να προσέξει. Βγαίνουν μόνο από τα στοιχεία
 * του προγράμματος (τιμή, πάγιο, κανόνας, ρήτρα αποχώρησης) και της αίτησης
 * (τρόπος πληρωμής, εγγύηση, εξοικονόμηση από την πρόταση). ΔΕΝ τα γράφει
 * AI τη στιγμή της πώλησης: ό,τι λέει ο πωλητής πρέπει να είναι πάντα το ίδιο
 * και πάντα αυτό που γράφει η αίτηση. Mockup: docs/UI-SALES-SCRIPT.html.
 *
 * Κείμενο με `**έντονα**`· το HTML το φτιάχνει η οθόνη αφού κάνει escape.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Sales;

use EnergyCRM\Domain\Forms\HeronPlans;
use EnergyCRM\Domain\Forms\ProgramTerm;
use EnergyCRM\Domain\Pricing\ProgramPricing;

final class SalesScript
{
    private const TYPE_LABEL = [
        'fixed'    => 'Σταθερό',
        'variable' => 'Κυμαινόμενο',
        'dynamic'  => 'Δυναμικό',
        'special'  => 'Ειδικό',
    ];

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $program
     * @param array{payment_method?: string, guarantee?: float|null, saving?: float|null} $context
     * @return array{label: string, lines: list<array{tone: string, text: string}>, missing_price: bool}
     */
    public static function for(array $program, array $context = []): array
    {
        $rule  = ProgramPricing::rule($program);
        $type  = (string) ($program['price_type'] ?? '');
        $lines = [];
        $fees  = self::fees($program['exit_fees'] ?? null);
        // (518) Ό,τι ορίζει ο πάροχος για το πρόγραμμα (ΗΡΩΝ: διάρκεια, κλίμακες,
        // κλιμακωτό πάγιο, τελική χρέωση, δυναμικό ανά ώρα).
        $facts = HeronPlans::facts((string) ($program['code'] ?? ''));
        $term  = ProgramTerm::months((string) ($program['code'] ?? '')) ?? 12;

        $label = self::TYPE_LABEL[$type] ?? '';

        if ($rule['kind'] === 'tiered') {
            $label = trim($label . ' κλιμακωτό');
        } elseif ($rule['kind'] === 'package') {
            $label = 'Πακέτο';
        }

        if ($fees !== [] || $type === 'fixed') {
            $label .= ' · ' . $term . ' μήνες';
        }

        foreach (self::priceLines($rule, $type, $facts, $term) as $line) {
            $lines[] = $line;
        }

        $fixed = $rule['fixed']
            ?? (is_numeric($program['fixed_charge'] ?? null) ? (float) $program['fixed_charge'] : null);

        if (isset($facts['fixed_steps'])) {
            [$upTo, $low, $high] = $facts['fixed_steps'];
            $lines[] = self::ok(
                '**Κλιμακωτό πάγιο**: ' . self::eur($low) . ' €/μήνα για κατανάλωση έως ' . $upTo
                . ' kWh τον μήνα, ' . self::eur($high) . ' €/μήνα από ' . ($upTo + 1) . ' kWh και άνω.'
            );
        } elseif ($rule['kind'] !== 'package' && $fixed !== null) {
            $lines[] = self::ok($fixed > 0 ? 'Πάγιο **' . self::eur($fixed) . ' €/μήνα**.' : '**Χωρίς πάγιο**.');
        }

        // (518) BLUE SMART MORE: η τιμή είναι με έκπτωση συνέπειας (σελ. 1 της αίτησης).
        if (isset($facts['no_discount'])) {
            $lines[] = self::warn(
                'Η τιμή ισχύει **με εμπρόθεσμη εξόφληση**· αν αργήσει, ο λογαριασμός βγαίνει με '
                . self::kwh((float) $facts['no_discount']) . ' €/kWh.'
            );
        } elseif (isset($rule['note']) && str_contains((string) $rule['note'], 'έκπτωση συνέπειας')) {
            $without = preg_match('/χωρίς: ([\d,]+)/u', (string) $rule['note'], $m) === 1 ? $m[1] : '';
            $lines[] = self::warn(
                'Η τιμή ισχύει **με εμπρόθεσμη εξόφληση**'
                . ($without !== '' ? '· αν αργήσει, ο λογαριασμός βγαίνει με ' . $without . ' €/kWh.' : '.')
            );
        }

        $saving = $context['saving'] ?? null;

        if ($saving !== null && $saving > 0) {
            $lines[] = self::ok(
                'Με τον λογαριασμό που μου έδειξες: **γλιτώνεις περίπου '
                . self::eur($saving, 0) . ' € τον χρόνο**.'
            );
        }

        if ($fees !== []) {
            $lines[] = self::warn(self::exitLine($fees));
        }

        $payment   = (string) ($context['payment_method'] ?? '');
        $guarantee = $context['guarantee'] ?? null;

        if ($payment === 'standing_order') {
            $lines[] = self::ok('Με πάγια εντολή η εγγύηση είναι **0 €**.');
        } elseif ($guarantee !== null && $guarantee > 0) {
            $lines[] = self::warn(
                'Εγγύηση **' . self::eur($guarantee, 0) . ' €** με τον πρώτο λογαριασμό· με πάγια εντολή 0 €.'
            );
        }

        return [
            'label'         => $label,
            'lines'         => $lines,
            // (518) Δυναμικό ανά ώρα: δεν έχει «τρέχουσα τιμή» να λείπει.
            'missing_price' => $rule['kind'] === 'none' && empty($facts['hourly'])
                && in_array($type, ['variable', 'dynamic', 'special'], true),
        ];
    }

    /**
     * Το ίδιο, ως απλό κείμενο για Viber / SMS.
     *
     * @param list<array{tone: string, text: string}> $lines
     */
    public static function plain(string $programName, array $lines): string
    {
        $out = [$programName];

        foreach ($lines as $line) {
            $out[] = '• ' . str_replace('**', '', $line['text']);
        }

        return implode("\n", $out);
    }

    /**
     * @param array<string, mixed> $rule
     * @param array<string, mixed> $facts
     * @return list<array{tone: string, text: string}>
     */
    private static function priceLines(array $rule, string $type, array $facts, int $term): array
    {
        // (518) Δυναμικό ΗΡΩΝ: η τιμή αλλάζει κάθε ώρα και κάθε μήνα.
        if (! empty($facts['hourly'])) {
            $lines = [self::warn(
                '**Η τιμή αλλάζει κάθε ώρα της ημέρας και κάθε μήνα.** '
                . 'Οι τιμές είναι αναρτημένες στην ιστοσελίδα του παρόχου.'
            )];

            if (! empty($facts['smart_meter'])) {
                $lines[] = self::warn('**Μόνο για έξυπνο (ευφυή) μετρητή.**');
            }

            return $lines;
        }

        // (518) Δύο κλίμακες ανά μήνα (BLUE ZONE). Η αίτηση του ΗΡΩΝ: «Αν > 200kWh,
        // η Χρέωση … εφαρμόζεται στο σύνολο της κατανάλωσης του μήνα».
        if (isset($facts['tiers'])) {
            [$upTo, $low, $high] = $facts['tiers'];

            return [self::ok(
                '**Σταθερή τιμή για ' . $term . ' μήνες: ' . self::kwh($low) . ' €/kWh έως ' . $upTo
                . ' kWh τον μήνα**, ' . self::kwh($high) . ' €/kWh πάνω από ' . $upTo . ' kWh τον μήνα'
                . ' (τότε για όλη την κατανάλωση του μήνα).'
            ), self::ok(
                'Με νυχτερινό μετρητή τα όρια είναι **150 kWh ημέρα και 50 kWh νύχτα** τον μήνα.'
            )];
        }

        // (518) Τελική χρέωση (BASIC).
        if (isset($facts['final'])) {
            return [
                self::warn(
                    '**Η τιμή αλλάζει κάθε μήνα** με την αγορά: πες το καθαρά, '
                    . 'για να μη γίνει παράπονο στον πρώτο λογαριασμό.'
                ),
                self::ok('Τελική χρέωση **' . self::kwh((float) $facts['final']) . ' €/kWh**.'),
            ];
        }

        if ($rule['kind'] === 'tiered') {
            /** @var list<array{0: float|null, 1: float}> $tiers */
            $tiers = $rule['tiers'];
            $first = $tiers[0];
            $rest  = $tiers[count($tiers) - 1];

            return [self::ok(
                '**Οι πρώτες ' . (int) $first[0] . ' kWh κάθε μήνα στα ' . self::kwh($first[1])
                . ' €/kWh**, οι υπόλοιπες στα '
                . self::kwh($rest[1]) . ': συμφέρει όποιον καταναλώνει λίγο.'
            )];
        }

        if ($rule['kind'] === 'package') {
            return [
                self::ok(
                    '**Σταθερό ποσό κάθε μήνα** για έως **' . number_format((float) $rule['package_kwh'], 0, ',', '.')
                    . ' kWh τον χρόνο**: ξέρει από πριν τι θα πληρώσει.'
                ),
                self::warn(
                    'Πάνω από το πακέτο, κάθε επιπλέον kWh χρεώνεται '
                    . self::kwh((float) $rule['excess_kwh']) . ' € (προμήθεια).'
                ),
            ];
        }

        if ($type === 'variable' || $type === 'dynamic' || $type === 'special') {
            $lines = [self::warn(
                '**Η τιμή αλλάζει κάθε μήνα** με την αγορά: πες το καθαρά, '
                . 'για να μη γίνει παράπονο στον πρώτο λογαριασμό.'
            )];

            if ($rule['kind'] === 'flat') {
                $lines[] = self::ok('Τρέχουσα τιμή περίπου **' . self::kwh((float) $rule['price_kwh']) . ' €/kWh**.');
            }

            return $lines;
        }

        if ($rule['kind'] === 'flat') {
            return [self::ok(
                '**Σταθερή τιμή ' . self::kwh((float) $rule['price_kwh']) . ' €/kWh για ' . $term . ' μήνες**: '
                . 'δεν αλλάζει όσο κι αν ανέβει η χονδρική.'
            )];
        }

        return [];
    }

    /**
     * @param list<int> $fees
     */
    private static function exitLine(array $fees): string
    {
        $first = $fees[0];
        $same  = 1;

        while ($same < count($fees) && $fees[$same] === $first) {
            $same++;
        }

        $months = $same === 1 ? 'τον 1ο μήνα' : 'τους ' . $same . ' πρώτους μήνες';

        return 'Αν φύγει νωρίτερα: **' . $first . ' € ' . $months . '**, λιγότερο μετά, '
            . end($fees) . ' € τον ' . count($fees) . 'ο.';
    }

    /**
     * @return list<int>
     */
    private static function fees(mixed $json): array
    {
        $list = is_string($json) && $json !== '' ? json_decode($json, true) : (is_array($json) ? $json : null);

        if (! is_array($list) || $list === []) {
            return [];
        }

        $out = [];

        foreach ($list as $fee) {
            if (! is_numeric($fee)) {
                return [];
            }

            $out[] = (int) round((float) $fee);
        }

        return max($out) > 0 ? $out : [];
    }

    /** @return array{tone: string, text: string} */
    private static function ok(string $text): array
    {
        return ['tone' => 'ok', 'text' => $text];
    }

    /** @return array{tone: string, text: string} */
    private static function warn(string $text): array
    {
        return ['tone' => 'warn', 'text' => $text];
    }

    /** 0,177 · 0,1999 · 0,29883 -- τρία δεκαδικά τουλάχιστον, ως πέντε όταν χρειάζονται. */
    private static function kwh(float $value): string
    {
        $text = number_format($value, 5, ',', '');

        while (str_ends_with($text, '0') && strlen($text) - (int) strpos($text, ',') > 4) {
            $text = substr($text, 0, -1);
        }

        return $text;
    }

    private static function eur(float $value, int $decimals = 2): string
    {
        return number_format($value, $decimals, ',', '.');
    }
}
