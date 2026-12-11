<?php

/**
 * GET /forms/fields — which inputs the selected provider's application needs.
 *
 * The first controller written the way the rest will be: one resource, an
 * explicit argument schema, and validation handled by WordPress before the
 * callback runs rather than by hand inside it.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Http;

use ECRM_FormFill;
use EnergyCRM\Domain\Forms\DeiCatalogue;
use EnergyCRM\Domain\Forms\DeiFiber;
use EnergyCRM\Domain\Forms\FormTemplates;
use EnergyCRM\Domain\Forms\PaperChoices;
use EnergyCRM\Domain\Forms\ProviderFormFields;
use EnergyCRM\Plugin;
use WP_REST_Request;
use WP_REST_Response;

final class ProviderFormController implements Controller
{
    public function routes(): void
    {
        register_rest_route(Router::NAMESPACE, '/forms/fields', [
            'methods'             => 'GET',
            'callback'            => [$this, 'fields'],
            'permission_callback' => Guards::crmUser(),
            'args'                => [
                'provider' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'energy' => [
                    'type'    => 'string',
                    'default' => 'power',
                    'enum'    => ['power', 'gas', 'mobile', 'internet'],
                ],
                'customer_type' => [
                    'type'    => 'string',
                    'default' => 'individual',
                    'enum'    => ['individual', 'sole_prop', 'company'],
                ],
                'program' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'activation_type' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_key',
                ],
                // (408) Η ισχύς παροχής: στη ΔΕΗ διαλέγει αίτηση μικρού (έως
                // 25 kVA) ή μεγάλου πελάτη. Ελεύθερο κείμενο, όπως στη φόρμα.
                'agreed_power' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);
    }

    public function fields(WP_REST_Request $request): WP_REST_Response
    {
        $template = ECRM_FormFill::template_key(
            (string) $request['provider'],
            (string) $request['energy'],
            (string) $request['customer_type'],
            (string) $request['program'],
            (string) $request['activation_type'],
            DeiCatalogue::kva((string) $request['agreed_power'])
        );

        // Άγνωστος συνδυασμός: ΚΑΝΕΝΑ φιλτράρισμα. Το κενό main_inputs σημαίνει
        // «δεν ξέρω τι τυπώνεται», και η οθόνη πρέπει να δείξει τα πάντα — ποτέ
        // «δεν χρειάζεται τίποτα». Ένας πάροχος χωρίς έντυπο δίνει τη σημερινή
        // φόρμα ολόκληρη, όχι μια φόρμα που δεν συμπληρώνεται.
        if ($template === '') {
            return new WP_REST_Response([
                'ok'          => true,
                'template'    => '',
                'requires_guarantee' => false,
                'fields'      => [],
                'main_inputs' => [],
                'positions'   => [],
            ], 200);
        }

        $dir = (Plugin::instance()?->dir() ?? '') . 'assets/forms';

        // (484) Όλα τα φύλλα της αίτησης, με τη σειρά της εκτύπωσης. Το πρώτο
        // είναι το $template· τα υπόλοιπα (Green Pass, σελ. 3-6 του ΔΕΗ Fiber,
        // συνημμένα Orizon…) δείχνονται κι αυτά «Πάνω στο έντυπο».
        $keys = $this->sheetsOf($request, $template);

        return new WP_REST_Response([
            'ok'       => true,
            'template' => $template,

            // (426) Η «Αίτηση/Σύμβαση» της ΔΕΗ γράφει την εγγύηση: η φόρμα
            // δεν οριστικοποιεί χωρίς αυτήν (DraftExitGate::MISSING_GUARANTEE).
            'requires_guarantee' => DeiCatalogue::isPackaged((string) $request['program']),

            // (284) Ο φάκελος του παρόχου μέσα στο assets/forms/, για την εικόνα
            // της σελ. 1 στο «Πάνω στο έντυπο». Από εδώ και όχι υπολογισμένος
            // στη JS: ο κανόνας ζει μόνο στο FormTemplates.
            'folder'   => FormTemplates::provider($template),

            // Τα ΕΞΤΡΑ του παρόχου, που δεν υπάρχουν στην κύρια φόρμα.
            'fields'   => ProviderFormFields::forTemplate($template, $dir),

            // Και ο καθρέφτης τους: ποια από τα πεδία της ΚΥΡΙΑΣ φόρμας
            // καταλήγουν στο χαρτί. Ταξιδεύει στο ίδιο αίτημα επίτηδες — η JS
            // το ζητάει ήδη σε κάθε αλλαγή παρόχου, προγράμματος ή τύπου
            // πελάτη, που είναι ακριβώς οι στιγμές που αλλάζει η απάντηση.
            // (482) ΔΕΗ Fiber: τα πεδία ΟΛΩΝ των φύλλων, όχι μόνο των σελ. 1-2·
            // αλλιώς η φορητότητα και οι συγκαταθέσεις θα κρύβονταν στο «Περισσότερα».
            // (484) Από ΟΛΑ τα φύλλα, για κάθε πάροχο (ως τώρα μόνο ΔΕΗ Fiber).
            'main_inputs' => ProviderFormFields::mainFormInputsForTemplates($keys, $dir),

            // «Πάνω στο έντυπο» (30/08): οι συντεταγμένες του ΙΔΙΟΥ template.json
            // που ήδη εμπιστεύεται η εκτύπωση (class-ecrm-formfill.php), ώστε η
            // JS να τοποθετήσει input πάνω στην εικόνα του εντύπου. Άδειο array
            // όταν δεν υπάρχει (ή δεν έχει ακόμα φτιαχτεί) template.json για
            // αυτόν τον συνδυασμό -- η JS το διαβάζει ως «καμία επικάλυψη
            // διαθέσιμη εδώ», ποτέ ως σφάλμα.
            'positions' => ProviderFormFields::positionsForTemplate($template, $dir),

            // (484) Τα τετραγωνάκια του φύλλου: ποιο πεδίο της φόρμας γράφει
            // το πάτημα (PaperChoices, ο καθρέφτης του ECRM_FormFill::values()).
            'choices' => $this->choicesFor($template, $dir, (string) $request['energy']),

            // (484) Τα επόμενα φύλλα, με τα δικά τους πεδία και κουτιά.
            'sheets' => $this->extraSheets(array_slice($keys, 1), $dir, (string) $request['energy']),

            // Ίδιο COLUMN_INPUTS που ήδη υπολογίζει το main_inputs παραπάνω,
            // αλλά εδώ σε πλήρη μορφή (fill key => ποια πεδία της ΚΥΡΙΑΣ φόρμας
            // το συμπληρώνουν) -- η JS το χρειάζεται για να ξέρει ΠΟΙΟ .ecrm-input
            // να γράψει όταν ο χρήστης πληκτρολογεί πάνω στο έντυπο. Ίδιος
            // πίνακας παντού, καμία δεύτερη αντιγραφή στη JS να ξεσυγχρονιστεί.
            'column_inputs' => ProviderFormFields::columnInputMap(),
        ], 200);
    }

    /**
     * (484) Τα φύλλα της αίτησης, όπως θα τυπωθούν, για τα στοιχεία που ξέρει
     * η φόρμα τώρα. Πάντα με πρώτο το $template.
     *
     * @return list<string>
     */
    private function sheetsOf(WP_REST_Request $request, string $template): array
    {
        if ($template === DeiFiber::SHEET_FRONT) {
            return DeiFiber::paperwork((string) $request['program'], false, false);
        }

        $keys = ECRM_FormFill::template_keys([
            'provider_name'   => (string) $request['provider'],
            'energy_type'     => (string) $request['energy'],
            'customer_type'   => (string) $request['customer_type'],
            'program_code'    => (string) $request['program'],
            'activation_type' => (string) $request['activation_type'],
            'extra_json'      => (string) wp_json_encode(['agreed_power' => (string) $request['agreed_power']]),
        ]);

        $keys = array_values(array_filter($keys, static fn (string $k): bool => $k !== $template));

        return array_merge([$template], $keys);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function choicesFor(string $key, string $dir, string $energy): array
    {
        $positions = ProviderFormFields::positionsForTemplate($key, $dir);

        return PaperChoices::forSheet(
            $key,
            is_array($positions['fields'] ?? null) ? $positions['fields'] : [],
            $energy
        );
    }

    /**
     * Φύλλα μόνο για εκτύπωση (Γενικοί Όροι) ή χωρίς χάρτη δεν στέλνονται.
     *
     * @param list<string> $keys
     *
     * @return list<array<string, mixed>>
     */
    private function extraSheets(array $keys, string $dir, string $energy): array
    {
        $out = [];

        foreach ($keys as $key) {
            $positions = ProviderFormFields::positionsForTemplate($key, $dir);

            if (! is_array($positions['fields'] ?? null) || $positions['fields'] === []) {
                continue;
            }

            $out[] = [
                'template'  => $key,
                'folder'    => FormTemplates::provider($key),
                'positions' => $positions,
                'choices'   => PaperChoices::forSheet($key, $positions['fields'], $energy),
                'fields'    => ProviderFormFields::forTemplate($key, $dir),
            ];
        }

        return $out;
    }
}
