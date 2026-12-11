<?php

/**
 * (482) ΔΕΗ Fiber: οι τιμές που τυπώνει η Συνοπτική Σύμβαση, πέρα από τα κοινά
 * στοιχεία πελάτη που βγάζει ήδη το ECRM_FormFill::values().
 *
 * Τα κουτιά τυπώνουν «X» όταν η τιμή δεν είναι κενή (ECRM_FormFill), άρα κάθε
 * κουτί εδώ είναι 'X' ή ''. Οι απαντήσεις ΝΑΙ/ΟΧΙ της φόρμας ζουν στο extra
 * (`yes`/`no`/''): κενό σημαίνει «δεν απαντήθηκε» και δεν τσεκάρει τίποτα.
 *
 * Laravel-ready: καθαρή PHP, δέχεται πίνακες, δεν διαβάζει τίποτα μόνη της.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Forms;

final class DeiFiberFill
{
    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $x Το extra της αίτησης.
     * @param array<string, mixed> $c Η αίτηση με τον πελάτη (birth_date, mobile, phone, created_at).
     *
     * @return array<string, string>
     */
    public static function values(array $x, array $c): array
    {
        $g = static fn (string $k): string => isset($x[$k]) && is_scalar($x[$k]) ? trim((string) $x[$k]) : '';
        $c_ = static fn (string $k): string => isset($c[$k]) && is_scalar($c[$k]) ? trim((string) $c[$k]) : '';
        $tick = static fn (bool $on): string => $on ? 'X' : '';

        $code  = $c_('program_code');
        $voice = DeiFiber::hasVoice($code);
        $port  = $voice && $g('fiber_port') === 'yes';
        $cap   = $g('fiber_cap');

        [$bd, $bm, $by] = self::dateParts($c_('birth_date'));
        [$rd, $rm, $ry] = self::dateParts($g('rep_birth_date'));
        [$d, $m, $y]    = self::dateParts($c_('created_at'));

        $out = [
            'fiber_tilefono'    => $c_('mobile') !== '' ? $c_('mobile') : $c_('phone'),
            'fiber_gen_d'       => $bd,
            'fiber_gen_m'       => $bm,
            'fiber_gen_y'       => $by,
            'fiber_rep_first'   => $g('rep_first_name'),
            'fiber_rep_last'    => $g('rep_last_name'),
            'fiber_rep_phone'   => $g('rep_mobile') !== '' ? $g('rep_mobile') : $g('rep_phone'),
            'fiber_rep_adt'     => $g('rep_id'),
            'fiber_rep_gen_d'   => $rd,
            'fiber_rep_gen_m'   => $rm,
            'fiber_rep_gen_y'   => $ry,

            'fiber_street'        => $g('fiber_street'),
            'fiber_street_no'     => $g('fiber_street_no'),
            'fiber_settlement'    => $g('fiber_settlement'),
            'fiber_floor'         => $g('fiber_floor'),
            'fiber_apartment'     => $g('fiber_apartment'),
            'fiber_postal_code'   => $g('fiber_postal_code'),
            'fiber_city'          => $g('fiber_city'),
            'fiber_region'        => $g('fiber_region'),
            'fiber_geo'           => $g('fiber_geo'),
            'fiber_manager_name'  => $g('fiber_manager_name'),
            'fiber_manager_phone' => $g('fiber_manager_phone'),

            // Σελ. 2: ανάλυση κλήσεων μόνο με τηλεφωνία. Χωρίς απάντηση: συνοπτική.
            'fiber_analysi_synoptiki' => $tick($voice && $g('fiber_call_detail') !== 'yes'),
            'fiber_analysi_pliris'    => $tick($voice && $g('fiber_call_detail') === 'yes'),

            // Σελ. 3: όριο δαπάνης.
            'fiber_cap_80'   => $tick($cap === '80'),
            'fiber_cap_120'  => $tick($cap === '120'),
            'fiber_cap_150'  => $tick($cap === '150'),
            'fiber_cap_none' => $tick($cap === 'none'),

            // Σελ. 4: router και φορητότητα.
            'fiber_own_router'    => $tick($g('fiber_own_router') === 'yes'),
            'fiber_port'          => $tick($port),
            'fiber_port_number'   => $port ? $g('fiber_port_number') : '',
            'fiber_port_provider' => $port ? $g('fiber_port_provider') : '',
            'fiber_owner_nai'     => $tick($port && $g('fiber_port_owner') === 'yes'),
            'fiber_owner_oxi'     => $tick($port && $g('fiber_port_owner') === 'no'),
        ];

        $other = $port && $g('fiber_port_owner') === 'no';
        foreach (['first', 'last', 'adt', 'afm'] as $k) {
            $out['fiber_owner_' . $k] = $other ? $g('fiber_owner_' . $k) : '';
        }

        return $out + [
            // Σελ. 5: ειδική συγκατάθεση Ομίλου (το κουτί και τα τέσσερα κανάλια),
            // μητρώο άρθρου 11, κατάλογοι (τα δύο «Δεν επιθυμώ»).
            'fiber_group'        => $tick($g('fiber_group_consent') === 'yes'),
            'fiber_art11_nai'    => $tick($g('fiber_art11') === 'yes'),
            'fiber_art11_oxi'    => $tick($g('fiber_art11') === 'no'),
            'fiber_no_directory' => $tick($g('fiber_directories') === 'no'),

            // Σελ. 6: άμεση παροχή (υπαναχώρηση), ημερομηνία σε τρία κουτιά.
            'fiber_ypanaxorisi' => 'X',
            'fiber_imera'       => $d,
            'fiber_minas'       => $m,
            'fiber_etos'        => $y,
        ];
    }

    /**
     * «1985-03-07», «1985-03-07 10:00:00» ή «07/03/1985» → ['07', '03', '1985'].
     *
     * @return array{0: string, 1: string, 2: string}
     */
    public static function dateParts(string $date): array
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m) === 1) {
            return [$m[3], $m[2], $m[1]];
        }

        if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/', $date, $m) === 1) {
            return [str_pad($m[1], 2, '0', STR_PAD_LEFT), str_pad($m[2], 2, '0', STR_PAD_LEFT), $m[3]];
        }

        return ['', '', ''];
    }
}
