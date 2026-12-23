<?php
/**
 * ECRM_FormFill — fills the official provider application PDFs with the
 * contract/customer data by overlaying text at mapped coordinates.
 *
 * Why overlay (and not AcroForm fields): AcroForm + Greek renders as garbage
 * in most non-Acrobat viewers, because the field font lacks Greek glyphs.
 * Overlaying with the bundled DejaVu (Unicode) font renders Greek correctly
 * everywhere — exactly like ECRM_PDF already does.
 *
 * Templates live in assets/forms/{provider}/{key}-{n}.jpg (see FormTemplates;
 * they were once assets/forms/{key}.pdf, qpdf-normalised so the free FPDI
 * parser can read them on any host — no external tools needed in production).
 * Their coordinate maps live in assets/forms/{provider}/{key}.json (mm, origin top-left).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class ECRM_FormFill {

	/** Baseline offset (mm) added to a label's top-y so text sits on its line. */
	/**
	 * Distance from a field's stored y (the top of the line) down to the text
	 * baseline, in mm.
	 *
	 * Measured, not guessed: the labels Protergia prints are 7pt and every one
	 * of them puts its baseline 2.51 mm below the top of its box. Matching that
	 * makes a value sit *on* the dotted rule instead of hanging under it.
	 *
	 * It was 3.0, which put every value on every form half a millimetre low —
	 * individually invisible, collectively the reason the whole sheet read as
	 * slightly off.
	 */
	const BASELINE = 2.5;

	// Νεκρός κώδικας από τα παλιά έντυπα κινητής (πριν τον ξανασχεδιασμό Orizon):
	// υπήρχαν εδώ ένα MOBILE_CONNECTIONS const + choice_label() για το
	// 'eidos_syndesis'/'mobile_connection' και ένα 'ekptosi_pagiou' => $xg('subsidy_amount').
	// Κανένα από τα δύο δεν έχει πεδίο εισαγωγής στη φόρμα ούτε χρησιμοποιείται
	// από κανένα από τα τρέχοντα assets/forms/*.json (επιβεβαιωμένο με grep σε
	// όλα τα αρχεία) — αφαιρέθηκαν 2026-08-09, βλ. CHANGELOG.md.

	/**
	 * Resolve a provider name + energy type to a bundled template key.
	 * Returns '' when we don't have a template for that combination yet.
	 *
	 * This answers "which contract", never "which sheets". For energy that is
	 * the same question; for mobile it is not, and template_keys() is the one
	 * to ask.
	 *
	 * $program is the program's `code`, not its name: a name is free text an
	 * operator can edit, and Protergia now prints a different sheet per tariff,
	 * so the wrong match here means the customer signs a form naming a tariff
	 * they did not buy. $activation_type is kept because callers pass it and a
	 * provider may yet need it to pick between contracts.
	 *
	 * (408) $kva is the supply's power (DeiCatalogue::kva() of agreed_power).
	 * Only ΔΕΗ uses it: up to 25 kVA the small-customer application, above it
	 * the large-customer one. 0 = not typed yet, which is the small one.
	 */
	public static function template_key( string $provider_name, string $energy_type, string $customer_type = '', string $program = '', string $activation_type = '', float $kva = 0.0, string $signed_at = '' ): string {
		$p = self::norm( $provider_name );
		$e = $energy_type;
		$biz = in_array( $customer_type, [ 'company', 'sole_prop' ], true );

		$has = static function ( $needle ) use ( $p ) { return strpos( $p, $needle ) !== false; };

		// (499) ΗΡΩΝ: κάθε πρόγραμμα ρεύματος και αερίου έχει το δικό του έντυπο, με τους
		// Γενικούς Όρους της οικογένειας (BASIC / BLUE) ως `tail`. Πρόγραμμα
		// εκτός καταλόγου δεν τυπώνει τίποτα -- ποτέ λάθος τιμολόγιο.
		if ( ( $has( 'heron' ) || $has( 'ηρων' ) ) && in_array( $e, [ 'power', 'gas' ], true ) ) {
			return \EnergyCRM\Domain\Forms\HeronPlans::templateKey( $program );
		}
		if ( $has( 'volton' ) && $e === 'power' )                         { return 'volton_he'; }
		if ( $has( 'volton' ) && $e === 'gas' )                           { return 'volton_fa'; }
		// (283) Τα τρία επαγγελματικά τιμολόγια: το πρόγραμμα αποφασίζει το
		// έντυπο ΠΡΙΝ από τον τύπο πελάτη. Ενα «Επαγγελματικό» τιμολόγιο σε
		// πελάτη που καταχωρήθηκε κατά λάθος ως ιδιώτης θα έπεφτε αλλιώς στο
		// οικιακό φύλλο -- δηλαδή ο πελάτης θα υπέγραφε άλλο τιμολόγιο από
		// αυτό που του πουλήθηκε.
		if ( ( $has( 'protergia' ) || $has( 'metlen' ) ) && $e === 'power'
			&& \EnergyCRM\Domain\Forms\ProtergiaBizPlans::exists( $program ) ) {
			return \EnergyCRM\Domain\Forms\ProtergiaBizPlans::templateKey( $program );
		}
		// (322) Τα 13 επαγγελματικά του ProtergiaBizCatalogue και τα 9
		// επαγγελματικά Picasso έχουν πια το δικό τους φύλλο (έντυπα Protergia
		// 22/10), ΚΑΙ για πελάτη περασμένο ως ιδιώτη (κανόνας (283)).
		if ( ( $has( 'protergia' ) || $has( 'metlen' ) ) && $e === 'power'
			&& \EnergyCRM\Domain\Forms\ProtergiaBizSheets::templateKey( $program ) !== '' ) {
			return \EnergyCRM\Domain\Forms\ProtergiaBizSheets::templateKey( $program );
		}
		// (325) Τα οικιακά του καταλόγου: δικό τους φύλλο (έντυπα Protergia
		// 29/10), και για πελάτη περασμένο ως εταιρεία -- ίδιος κανόνας (283).
		// Αλλιώς έπεφταν στο protergia_he, την αίτηση του Picasso Small.
		if ( ( $has( 'protergia' ) || $has( 'metlen' ) ) && $e === 'power'
			&& \EnergyCRM\Domain\Forms\ProtergiaHomeSheets::templateKey( $program ) !== '' ) {
			return \EnergyCRM\Domain\Forms\ProtergiaHomeSheets::templateKey( $program );
		}
		// (319) Ό,τι άλλο του καταλόγου (κανένα σήμερα): γενικό επαγγελματικό.
		if ( ( $has( 'protergia' ) || $has( 'metlen' ) ) && $e === 'power'
			&& \EnergyCRM\Domain\Forms\ProtergiaBizCatalogue::isPower( $program ) ) {
			return \EnergyCRM\Domain\Forms\ProtergiaBizCatalogue::TEMPLATE;
		}
		if ( ( $has( 'protergia' ) || $has( 'metlen' ) ) && $e === 'power' && ! $biz ) {
			// Ένα τιμολόγιο, ένα έντυπο. Όταν η σύμβαση δεν κρατάει κάποιο από
			// τα τέσσερα (παλιές συμβάσεις, ή πρόγραμμα που έφτιαξε ο χρήστης),
			// τυπώνει το παλιό ενιαίο έντυπο — αυτό πάνω στο οποίο πουλήθηκε.
			$sheet = \EnergyCRM\Domain\Forms\ProtergiaHomePlans::templateKey( $program );

			return $sheet !== '' ? $sheet : 'protergia_he';
		}
		if ( ( $has( 'protergia' ) || $has( 'metlen' ) ) && $e === 'power' ) { return 'protergia_he_biz'; }
		// (285) Φυσικό αέριο: ίδιος κανόνας -- το τιμολόγιο διαλέγει το φύλλο.
		// Ό,τι δεν είναι ένα από τα δύο (παλιές συμβάσεις) μένει στο protergia_fa.
		if ( ( $has( 'protergia' ) || $has( 'metlen' ) ) && $e === 'gas'
			&& \EnergyCRM\Domain\Forms\ProtergiaGasPlans::exists( $program ) ) {
			return \EnergyCRM\Domain\Forms\ProtergiaGasPlans::templateKey( $program );
		}
		// (321) Τα τέσσερα κυμαινόμενα (οικιακά και επαγγελματικά Flex /
		// Standard) έχουν πια δικό τους φύλλο, από τα έντυπα που έστειλε η
		// Protergia 22/10. Ως τώρα έπεφταν στο protergia_fa, το οικιακό Value
		// Gas Sure με σταθερή τιμή.
		if ( ( $has( 'protergia' ) || $has( 'metlen' ) ) && $e === 'gas'
			&& \EnergyCRM\Domain\Forms\ProtergiaGasSheets::templateKey( $program ) !== '' ) {
			return \EnergyCRM\Domain\Forms\ProtergiaGasSheets::templateKey( $program );
		}
		if ( ( $has( 'protergia' ) || $has( 'metlen' ) ) && $e === 'gas' )   { return 'protergia_fa'; }
		if ( $has( 'nrg' ) && $e === 'power' )                            { return $biz ? 'nrg_he_biz' : 'nrg_he'; }
		if ( $has( 'nrg' ) && $e === 'gas' )                              { return 'nrg_fa'; }
		if ( $has( 'elpedison' ) && $e === 'power' )                      { return 'elpedison_he'; }
		if ( $has( 'enerwave' ) && $e === 'power' )                       { return 'enerwave_he'; }
		if ( $has( 'enerwave' ) && $e === 'gas' )                         { return 'enerwave_fa'; }
		if ( $has( 'zenith' ) || $has( 'ζενιθ' ) || $has( 'zeniθ' ) )      { return 'zenith_he'; }
		// (380) ΔΕΗ: η αίτηση εξαρτάται από το πρόγραμμα (δυναμικό ή όχι). Η
		// ισχύς (έως ή πάνω από 25 kVA) και τα υπόλοιπα φύλλα -- Ειδικοί
		// Όροι, Γενικοί Όροι, Προσυμβατική -- έρχονται από το template_keys().
		// Και για πρόγραμμα χωρίς κωδικό (φτιαγμένο με το χέρι): η αίτηση και
		// οι Γενικοί Όροι, χωρίς Ειδικούς.
		if ( ( $p === 'δεη' || $p === 'dei' || $has( 'δεη ' ) || $has( 'ppc' ) ) && $e === 'power' ) {
			// (424) Με την ώρα υπογραφής: ό,τι υπογράφηκε στο παλιό έντυπο, εκεί.
			return \EnergyCRM\Domain\Forms\DeiCatalogue::application( $program, $kva, $signed_at );
		}
		// (482) ΔΕΗ Fiber: πρώτο φύλλο οι σελ. 1-2· τα υπόλοιπα από το template_keys().
		if ( ( $p === 'δεη' || $p === 'dei' || $has( 'δεη ' ) || $has( 'ppc' ) ) && $e === \EnergyCRM\Domain\Forms\DeiFiber::ENERGY
			&& \EnergyCRM\Domain\Forms\DeiFiber::has( $program ) ) {
			return \EnergyCRM\Domain\Forms\DeiFiber::SHEET_FRONT;
		}
		// (405) ΔΕΗ φυσικό αέριο: η μία αίτηση αερίου, και οι Ειδικοί Όροι του
		// προγράμματος από το template_keys().
		if ( ( $p === 'δεη' || $p === 'dei' || $has( 'δεη ' ) || $has( 'ppc' ) ) && $e === 'gas' ) {
			// (492) Η νέα αίτηση, ή η παλιά για ό,τι υπογράφηκε πάνω της (K1).
			return \EnergyCRM\Domain\Forms\DeiCatalogue::gasApplication( $signed_at );
		}
		// Η Orizon είναι κινητή τηλεφωνία: ένα συμβόλαιο, πολλά έντυπα. Εδώ
		// επιστρέφεται μόνο η σύμβαση — ποια φύλλα τη συνοδεύουν το αποφασίζει
		// το MobilePaperwork, μέσω του template_keys().
		if ( $has( 'orizon' ) || $has( 'οριζον' ) ) {
			return \EnergyCRM\Domain\Forms\MobilePaperwork::CONTRACT;
		}

		return '';
	}

	/**
	 * Does the supply carry a night register?
	 *
	 * Read from the tariff code: Γ1 is a single register, Γ1Ν adds the night
	 * one. Accepts both the Greek Ν and the Latin N, because both get typed.
	 */
	private static function has_night( array $c ): bool {
		// (472) mb_*: το ελληνικό «Ν» είναι δύο bytes· το substr(-1) έβλεπε
		// μόνο το δεύτερο και δεν αναγνώριζε ποτέ το «Γ1Ν» με ελληνικό Ν.
		$code = mb_strtoupper( trim( (string) ( $c['invoice_code'] ?? '' ) ), 'UTF-8' );
		return $code !== '' && in_array( mb_substr( $code, -1, 1, 'UTF-8' ), [ 'Ν', 'N' ], true );
	}

	/**
	 * Reading type: day | day_night | telemetry.
	 *
	 * @param callable $xg Reader for the contract's extra bag.
	 */
	private static function reading_type( array $c, callable $xg ): string {
		$chosen = (string) $xg( 'meter_reading_type' );

		if ( in_array( $chosen, [ 'day', 'day_night', 'telemetry' ], true ) ) {
			return $chosen;
		}

		return self::has_night( $c ) ? 'day_night' : 'day';
	}

	/** Lowercase + strip Greek/Latin accents for robust provider matching. */
	private static function norm( string $s ): string {
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		$map = [ 'ά'=>'α','έ'=>'ε','ή'=>'η','ί'=>'ι','ό'=>'ο','ύ'=>'υ','ώ'=>'ω','ϊ'=>'ι','ϋ'=>'υ','ΐ'=>'ι','ΰ'=>'υ' ];
		return strtr( $s, $map );
	}

	/** True when a filled provider form is available for this contract row. */
	public static function available( array $c ): bool {
		return self::template_key( (string) ( $c['provider_name'] ?? $c['provider'] ?? '' ), (string) ( $c['energy_type'] ?? '' ), (string) ( $c['customer_type'] ?? '' ), (string) ( $c['program_code'] ?? '' ), (string) ( $c['activation_type'] ?? '' ) ) !== '';
	}

	/**
	 * Build the field-name => value dictionary from a joined contract row
	 * (same row shape that ECRM_PDF::build receives).
	 */
	public static function values( array $c ): array {
		// Expanded form fields (legal rep, communication contact, meter/billing) are
		// stored in the contract's extra_json bag — decode so they can be mapped too.
		$x = [];
		if ( ! empty( $c['extra_json'] ) ) {
			$d = json_decode( (string) $c['extra_json'], true );
			if ( is_array( $d ) ) { $x = $d; }
		}
		$xg = static function ( $k ) use ( $x ) { return isset( $x[ $k ] ) ? (string) $x[ $k ] : ''; };
		// (293) Ανώτατο όριο κινητής: «Όχι» στη χρήση της υπηρεσίας σημαίνει
		// ούτε κουτί στον πίνακα της σελ.4 ούτε ποσό στη σελ.3, ακόμα κι αν
		// έμεινε κάποια τιμή στο dropdown από πριν.
		$mobile_cap = $xg( 'mobile_bill_cap_use' ) === 'no' ? '' : $xg( 'mobile_bill_cap' );

		$contact_name = trim( $xg( 'contact_first_name' ) . ' ' . $xg( 'contact_last_name' ) );
		$rep_name     = trim( $xg( 'rep_first_name' ) . ' ' . $xg( 'rep_last_name' ) );

		$name = trim( (string) ( $c['first_name'] ?? '' ) . ' ' . (string) ( $c['last_name'] ?? '' ) );
		// (418) Επωνυμία μόνο για εταιρεία. Ιδιώτης με παλιά επωνυμία (ο τύπος
		// άλλαξε από Εταιρεία σε Ιδιώτη) τύπωνε την επωνυμία στο ονοματεπώνυμο.
		if ( ! empty( $c['company_name'] ) && ( $c['customer_type'] ?? '' ) !== 'individual' ) { $name = (string) $c['company_name']; }

		// The three addresses every provider form asks for. Usually identical,
		// which is why one used to be enough; different exactly when it matters
		// (a meter in a rented shop, bills going to the accountant).
		$addr = \EnergyCRM\Domain\Contract\ContractAddresses::from( $c );

		$street = trim( (string) ( $c['street'] ?? '' ) . ' ' . (string) ( $c['street_no'] ?? '' ) );

		// Full one-line address for forms that have a single "ΔΙΕΥΘΥΝΣΗ" field
		// (street + number, city, postal code) — used where there is no separate city/TK box.
		$addr_full = $addr->home->oneLine();

		$partner = '';
		if ( ! empty( $c['partner_user_id'] ) ) {
			$u = get_userdata( (int) $c['partner_user_id'] );
			$partner = $u ? $u->display_name : '';
		}
		$company = class_exists( 'ECRM_Admin' ) ? (string) ECRM_Admin::get( 'company_name', '' ) : '';

		$created = ! empty( $c['created_at'] ) ? strtotime( (string) $c['created_at'] ) : 0;
		$diarkeia = ! empty( $c['term_months'] ) ? ( (int) $c['term_months'] . ' μήνες' ) : '';

		// Combined "Τόπος, Ημερομηνία" value for forms that have a single line.
		$topos_imer = trim( (string) ( $c['city'] ?? '' ) );
		if ( $created ) { $topos_imer = trim( $topos_imer . ( $topos_imer ? ', ' : '' ) . gmdate( 'd/m/Y', $created ) ); }

		$tm = (int) ( $c['term_months'] ?? 0 );
		$ct = (string) ( $c['customer_type'] ?? '' );
		$at = (string) ( $c['activation_type'] ?? '' );

		// Κινητή: το πρόγραμμα δεν είναι ελεύθερη τιμή σαν το ρεύμα, είναι ένα
		// από τα τέσσερα σταθερά πλάνα της Orizon. Η αντιστοίχιση γίνεται πάνω
		// στο programs.code, όχι στο όνομα — άσχετο με το πώς το λένε στο
		// wp-admin, ώστε μια μετονομασία να μην αχρηστεύει σιωπηλά μια
		// τυπωμένη τιμή. Άγνωστος ή κενός κωδικός τυπώνει χωρίς πρόγραμμα αντί
		// να μαντέψει μία από τις τέσσερις τιμές.
		$mobile = [];
		if ( ( $c['energy_type'] ?? '' ) === 'mobile' ) {
			$combined = in_array( $xg( 'mobile_offer' ), [ 'family', 'combo' ], true );
			$mobile   = \EnergyCRM\Domain\Forms\MobilePlans::fillValues( (string) ( $c['program_code'] ?? '' ), $combined )
				+ \EnergyCRM\Domain\Forms\MobilePaperwork::connectionTicks( $xg( 'request_type' ) )
				+ \EnergyCRM\Domain\Forms\MobilePaperwork::comboUserTicks( $xg( 'combo_user_role' ) )
				// Σελ.1 του orizon_combo.json με τα ΔΙΚΑ ΤΗΣ κλειδιά
				// (onomateponymo_kinitou κ.λπ., όχι onomateponymo_pelati) --
				// Στάδιο 4, 05/09/2026. Εδώ ο πελάτης κινητής ΕΙΝΑΙ ο κύριος
				// πελάτης της σύμβασης, χωρίς διάκριση ίδιο/άλλο πρόσωπο --
				// αυτή η διάκριση αφορά μόνο τη σελ.3 (ενέργεια), από κάτω.
				+ [
					'onomateponymo_kinitou' => $name,
					'afm_kinitou'           => (string) ( $c['afm'] ?? '' ),
					'adt_kinitou'           => (string) ( $c['adt'] ?? '' ),
					'doy_kinitou'           => (string) ( $c['doy'] ?? '' ),
				];

			// Το μπλοκ «ΣΤΟΙΧΕΙΑ ΠΕΛΑΤΗ ΕΝΕΡΓΕΙΑΣ» του COMBO (σελίδα 3).
			//
			// Ώς τις 04/09/2026 τα onomateponymo/afm/adt/doy_pelati ήταν
			// χαρτογραφημένα ΚΑΙ στις δύο σελίδες του orizon_combo.json, οπότε
			// έπαιρναν αναγκαστικά την ίδια τιμή. Όταν η παροχή ρεύματος ήταν σε
			// άλλο όνομα -- περίπτωση που το άρθρο 4 του εντύπου προβλέπει ρητά
			// -- το έντυπο δεν έβγαινε με κενό μπλοκ ενέργειας: έβγαινε με το
			// ΛΑΘΟΣ ΑΦΜ, εκείνο του πελάτη κινητής. Το ανέφερε ο pilot της
			// Orizon ως «δεν εμφανίζει το ΑΦΜ του πελάτη».
			//
			// Τα δύο μπλοκ έχουν πια δικά τους κλειδιά. Όταν ο πωλητής δηλώνει
			// ότι είναι το ίδιο πρόσωπο (η προεπιλογή), αντιγράφονται εδώ τα
			// στοιχεία του πελάτη κινητής -- το έντυπο θέλει και τα δύο μπλοκ
			// συμπληρωμένα ακόμα κι όταν αφορούν τον ίδιο άνθρωπο.
			if ( $xg( 'mobile_offer' ) === \EnergyCRM\Domain\Forms\MobilePaperwork::OFFER_COMBO ) {
				// Απούσα τιμή σημαίνει «ίδιο πρόσωπο»: αιτήσεις γραμμένες πριν
				// υπάρξει το πεδίο δεν είχαν τρόπο να πουν το αντίθετο.
				$same_person = $xg( 'combo_energy_same' ) !== '0';

				$mobile += [
					'onomateponymo_energeias' => $same_person ? $name : $xg( 'combo_energy_name' ),
					'afm_energeias'           => $same_person ? (string) ( $c['afm'] ?? '' ) : $xg( 'combo_energy_afm' ),
					'adt_energeias'           => $same_person ? (string) ( $c['adt'] ?? '' ) : $xg( 'combo_energy_adt' ),
					'doy_energeias'           => $same_person ? (string) ( $c['doy'] ?? '' ) : $xg( 'combo_energy_doy' ),
				] + \EnergyCRM\Domain\Forms\MobilePaperwork::energyUserTicks( $xg( 'combo_user_role' ) );
			}
		} elseif ( $xg( 'combo_mobile_offer' ) === \EnergyCRM\Domain\Forms\MobilePaperwork::OFFER_COMBO ) {
			// COMBO από αίτηση Volton -- Στάδιο 4, 05/09/2026. Ανεστραμμένο
			// καθρέφτισμα του κλάδου από πάνω: εδώ ο πελάτης ΕΝΕΡΓΕΙΑΣ είναι ο
			// κύριος πελάτης της σύμβασης (σελ.3, χωρίς διάκριση ίδιο/άλλο
			// πρόσωπο -- είναι πάντα αυτός), και ο πελάτης ΚΙΝΗΤΗΣ (σελ.1)
			// είναι «ο άλλος», με δικά του νέα πεδία `combo_mobile_*` -- ΟΧΙ
			// `combo_energy_*` με αντεστραμμένη σημασία, ίδιο σχήμα με το bug
			// του (220) αν το ίδιο κλειδί σήμαινε δύο πράγματα.
			//
			// Ο αριθμός κινητού/το πρόγραμμα Orizon είναι πάντα τυπωμένα εδώ
			// -- ΔΕΝ διαβάζονται από τη σύμβαση (που είναι Volton) ούτε
			// κλαδεύονται σε ίδιο/άλλο πρόσωπο, ίδιο μοτίβο με το
			// `mobile_msisdn` του Orizon-origin κλάδου, που είναι επίσης πάντα
			// τυπωμένο ανεξάρτητα από το ποιος είναι ο πελάτης ενέργειας.
			$same_person = $xg( 'combo_mobile_same' ) !== '0';

			$mobile = [
				'onomateponymo_kinitou' => $same_person ? $name : $xg( 'combo_mobile_name' ),
				'afm_kinitou'           => $same_person ? (string) ( $c['afm'] ?? '' ) : $xg( 'combo_mobile_afm' ),
				'adt_kinitou'           => $same_person ? (string) ( $c['adt'] ?? '' ) : $xg( 'combo_mobile_adt' ),
				'doy_kinitou'           => $same_person ? (string) ( $c['doy'] ?? '' ) : $xg( 'combo_mobile_doy' ),
				'arithmos_kinitou'      => $xg( 'combo_mobile_msisdn' ),

				// Σελ.3: πάντα ο κύριος πελάτης της σύμβασης -- δεν υπάρχει
				// περίπτωση «άλλος πελάτης ενέργειας» εδώ, το ρεύμα ΕΙΝΑΙ αυτή
				// η σύμβαση.
				'onomateponymo_energeias' => $name,
				'afm_energeias'           => (string) ( $c['afm'] ?? '' ),
				'adt_energeias'           => (string) ( $c['adt'] ?? '' ),
				'doy_energeias'           => (string) ( $c['doy'] ?? '' ),

				// Δεν πληκτρολογούνται -- η ίδια η αίτηση τα έχει ήδη
				// («δεν ξαναγράφονται», UI-COMBO-FROM-VOLTON.html).
				'combo_arithmos_paroxis'   => (string) ( $c['supply_number'] ?? '' ),
				'combo_onoma_programmatos' => (string) ( $c['program_name'] ?? '' ),
			]
				+ \EnergyCRM\Domain\Forms\MobilePaperwork::comboUserTicks( $xg( 'combo_mobile_user_role' ) )
				+ \EnergyCRM\Domain\Forms\MobilePaperwork::energyUserTicks( $xg( 'combo_mobile_user_role' ) );

			$tick = \EnergyCRM\Domain\Forms\MobilePlans::tickField( $xg( 'combo_mobile_plan' ) );
			if ( $tick !== '' ) {
				$mobile[ $tick ] = 'X';
			}
		}

		// (482) ΔΕΗ Fiber: μόνο κλειδιά fiber_*, άρα δεν συγκρούονται με τα παρακάτω.
		$fiber = ( $c['energy_type'] ?? '' ) === \EnergyCRM\Domain\Forms\DeiFiber::ENERGY
			? \EnergyCRM\Domain\Forms\DeiFiberFill::values( $x, $c )
			: [];

		return $mobile + $fiber + [
			'onomateponymo_pelati'    => $name,
			'eponymo_pelati'          => (string) ( $c['last_name'] ?? '' ),
			'onoma_pelati'            => (string) ( $c['first_name'] ?? '' ),
			'patronymo_pelati'        => (string) ( $c['father_name'] ?? '' ),
			'eponymia_etaireias'      => ( $c['customer_type'] ?? '' ) === 'individual' ? '' : (string) ( $c['company_name'] ?? '' ),
			'afm_pelati'              => (string) ( $c['afm'] ?? '' ),
			'afm_etaireias'           => (string) ( $c['afm'] ?? '' ),
			'doy_pelati'              => (string) ( $c['doy'] ?? '' ),
			'adt_pelati'              => (string) ( $c['adt'] ?? '' ),
			'imerominia_gennisis'     => (string) ( $c['birth_date'] ?? '' ),
			'tilefono_pelati'         => (string) ( $c['phone'] ?? '' ),
			'kinito_pelati'           => (string) ( $c['mobile'] ?? '' ),
			'email_pelati'            => (string) ( $c['email'] ?? '' ),
			'odos_arithmos_katoikias' => $street,
			'dieuthynsi_katoikias'    => $addr_full,
			// Μόνο η οδός, χωρίς αριθμό/ΤΚ/πόλη — για έντυπα (orizon_mobile,
			// orizon_portability) που έχουν ΞΕΧΩΡΙΣΤΑ κουτιά ΑΡΙΘΜΟΣ/ΤΚ δίπλα
			// στο ΟΔΟΣ. Πριν το 2026-08-24 εκείνα γέμιζαν το ΟΔΟΣ με το
			// `dieuthynsi_katoikias` πλήρες (οδός+αριθμός+ΤΚ+πόλη σε ένα κουτί),
			// διπλασιάζοντας ό,τι έδειχναν ήδη τα δικά τους κουτιά — ίδιο σχήμα
			// με τα `odos_paroxis`/`odos_apostolis` παρακάτω, που ήδη το κάνουν
			// σωστά για τις άλλες δύο διευθύνσεις.
			'odos_katoikias'          => (string) ( $c['street'] ?? '' ),
			'arithmos_odou_katoikias' => (string) ( $c['street_no'] ?? '' ),
			'poli_katoikias'          => (string) ( $c['city'] ?? '' ),
			'tk_katoikias'            => (string) ( $c['postal_code'] ?? '' ),
			'nomos_katoikias'         => (string) ( $c['region'] ?? '' ),
			'arithmos_paroxis'        => (string) ( $c['supply_number'] ?? '' ),
			// (307) Το ΗΚΑΣΠ μόνο στο φυσικό αέριο. Στα έντυπα ρεύματος το κουτί
			// ΗΚΑΣΠ είναι για παροχή αερίου που ίσως έχει ήδη ο πελάτης, όχι για
			// τον αριθμό παροχής ρεύματος, που έχει δικό του κουτί.
			'hkasp'                   => ( $c['energy_type'] ?? '' ) === 'gas' ? (string) ( $c['supply_number'] ?? '' ) : '',
			'arithmos_metriti'        => (string) ( $c['meter_number'] ?? '' ),

			// --- Διεύθυνση παροχής: where the meter is ---------------------
			// Four keys because the forms disagree about how much goes in one
			// box: some print everything on one line, some split off the number,
			// some have Τ.Κ. and ΠΟΛΗ beside the street. Picking the wrong one
			// prints the town twice.
			'dieuthynsi_paroxis'    => $addr->supply->oneLine(),   // + ΤΚ + πόλη
			'odos_arithmos_paroxis' => trim( $addr->supply->street . ' ' . $addr->supply->streetNo ),
			'odos_paroxis'          => $addr->supply->street,
			'arithmos_odou_paroxis' => $addr->supply->streetNo,
			'poli_paroxis'          => $addr->supply->city,
			'tk_paroxis'            => $addr->supply->postalCode,
			'nomos_paroxis'         => $addr->supply->region,

			// --- Διεύθυνση αποστολής λογαριασμού --------------------------
			// The box every form labels "εφόσον είναι διαφορετική από τη
			// διεύθυνση κατοικίας". Until now it had no data behind it at all.
			'dieuthynsi_apostolis'     => $addr->billing->oneLine(),
			'odos_arithmos_apostolis'  => trim( $addr->billing->street . ' ' . $addr->billing->streetNo ),
			'odos_apostolis'           => $addr->billing->street,
			'arithmos_odou_apostolis'  => $addr->billing->streetNo,
			'poli_apostolis'           => $addr->billing->city,
			'tk_apostolis'             => $addr->billing->postalCode,
			'nomos_apostolis'          => $addr->billing->region,

			// 04/09 (δεύτερο εύρημα ίδιας μέρας): το 'dieuthynsi_apostolis_etiketa'
			// που ζούσε εδώ γεννήθηκε από λάθος υπόθεση -- ότι "κανένα από τα
			// τέσσερα έντυπα Ορίζον δεν έχει προτυπωμένο πεδίο" (το σχόλιο
			// έλεγχε μόνο το JSON, όχι το ίδιο το PDF). Το orizon_mobile.json
			// σελίδα 4 ΕΧΕΙ ήδη τυπωμένα κουτάκια «Ίδια/Διαφορετική» + κενή
			// γραμμή διεύθυνσης -- κανείς δεν τα είχε συνδέσει ποτέ, κι έτσι η
			// τιμή τυπωνόταν σκέτο κείμενο σε άδειο περιθώριο στην τελευταία
			// σελίδα. Το `ContractAddresses::billingIsHome()` υπήρχε ήδη
			// ακριβώς για αυτό το ζευγάρι κουτιών.
			'idia_diefthynsi_apostolis'        => ( $addr->billingIsHome() ? 'X' : '' ),
			'diaforetiki_diefthynsi_apostolis' => ( ! $addr->billingIsHome() ? 'X' : '' ),
			// Η γραμμή τυπώνεται ΜΟΝΟ όταν είναι πράγματι διαφορετική -- όταν
			// είναι ίδια, το κουτάκι από πάνω αρκεί, τυπόχαρτο κενό θα ήταν
			// απλώς θόρυβος δίπλα στο τσεκαρισμένο «Ίδια».
			'dieuthynsi_apostolis_diaforetiki' => ( $addr->billingIsHome() ? '' : $addr->billing->oneLine() ),
			'kodikos_timologiou'       => (string) ( $c['invoice_code'] ?? '' ),
			'onoma_programmatos'       => (string) ( $c['program_name'] ?? '' ),
			// (380) Το «Τιμολόγιο:» της αίτησης ΔΕΗ: όνομα με την έκδοση του
			// εντύπου («ΔΕΗ myHome Enter 11.26»). Αλλού το όνομα του προγράμματος.
			'onoma_timologiou'         => \EnergyCRM\Domain\Forms\DeiCatalogue::tariff( (string) ( $c['program_code'] ?? '' ), self::has_night( $c ) )
				?: (string) ( $c['program_name'] ?? '' ),
			// (380) «υπό τάση …» της αίτησης ΔΕΗ: οι παροχές του CRM είναι ΧΤ.
			'tasi_paroxis'             => 'Χαμηλή',
			'diarkeia_symvasis'        => $diarkeia,
			// «Κωδικός Αίτησης» στο επίσημο έντυπο του παρόχου είναι δικό ΤΟΥ
			// πεδίο, όχι δικό μας stamp: τύπωνε τον εσωτερικό κωδικό της CRM
			// (π.χ. APP-0035) εκεί, κάτι που δεν σημαίνει τίποτα για τον
			// πάροχο. Ο κωδικός παραμένει ως έχει στη βάση/CRM (λίστες,
			// αναζήτηση, δικό μας contract PDF) — απλώς δεν τυπώνεται πια στο
			// έντυπο του παρόχου. Αφορά 5 πρότυπα: orizon_mobile, protergia_he,
			// volton_fa, volton_he, zenith_he.
			// (349) Το ΔΙΚΟ ΤΟΥ πεδίο τώρα παίρνει τον δικό του αριθμό: την
			// αριθμοσειρά του εντύπου που γράφει ο agent στο βήμα 1.
			'arithmos_aitisis'         => (string) ( $c['provider_ref'] ?? '' ),
			'imerominia_aitisis'       => $created ? gmdate( 'd/m/Y', $created ) : '',
			'imerominia_liksis'        => ! empty( $c['end_date'] ) ? gmdate( 'd/m/Y', strtotime( (string) $c['end_date'] ) ) : '',
			'topos_aitisis'            => (string) ( $c['city'] ?? '' ),
			'topos_imerominia_aitisis' => $topos_imer,
			'eponymia_etaireias_mas'   => $company,
			'onomateponymo_politi'     => $partner,
			'kodikos_synergati'        => $xg( 'kod_synergati' ),

			// Legal representative (companies).
			'onomateponymo_ekprosopou' => $rep_name,

			// Fields the provider forms ask for that the CRM keeps in the
			// contract's extra bag rather than in a column of its own.
			// Fields the provider forms ask for. Where the CRM form already had
			// a field under a different name, that one is reused rather than
			// duplicated — company_type, activity, capacity_role and
			// payment_method all predate this.
			'kad'                     => $xg( 'kad' ),
			'gemi'                    => $xg( 'gemi' ),
			'nomiki_morfi'            => $xg( 'company_type' ),
			'antikeimeno_epixeirisis' => $xg( 'activity' ),
			'eidiki_katigoria'        => $xg( 'eidiki_katigoria' ),
			'anotato_orio'            => $xg( 'anotato_orio' ),
			'arithmos_koinoxristou'   => $xg( 'ar_koinoxristou' ),

			// (285) Το φύλλο Single Value της Protergia έχει δύο κουτιά τιμολογίου
			// (Αυτόνομο / Κοινόχρηστο) -- τα διαλέγει η κατηγορία της σύμβασης.
			// Οτιδήποτε εκτός «Κοινόχρηστο» είναι αυτόνομη θέρμανση.
			'fa_aftonomo'             => ( ( $c['category'] ?? '' ) !== 'communal' ? 'X' : '' ),
			'fa_koinoxristo'          => ( ( $c['category'] ?? '' ) === 'communal' ? 'X' : '' ),

			// Single-choice groups: every option is its own checkbox key, and
			// only the selected one carries an X.
			'idiotita_idioktitis'      => ( $xg( 'capacity_role' ) === 'owner'  ? 'X' : '' ),
			'idiotita_misthotis'       => ( $xg( 'capacity_role' ) === 'tenant' ? 'X' : '' ),
			'thesi_metriti_esoterikos' => ( $xg( 'meter_position' ) === 'inside'  ? 'X' : '' ),
			'thesi_metriti_exoterikos' => ( $xg( 'meter_position' ) === 'outside' ? 'X' : '' ),
			'pliromi_pagia_entoli'     => ( $xg( 'payment_method' ) === 'standing_order' ? 'X' : '' ),

			// Ίδιο μάθημα με το 'idia_diefthynsi_apostolis' λίγο πιο πάνω: το
			// orizon_mobile.json σελίδα 4 έχει ήδη τυπωμένα κουτάκια «Μέσω
			// e-mail» / «Έντυπος» -- 'both' τσεκάρει και τα δύο.
			'apostoli_logariasmou_email'  => ( in_array( $xg( 'bill_delivery' ), [ 'email', 'both' ], true ) ? 'X' : '' ),
			'apostoli_logariasmou_entypo' => ( in_array( $xg( 'bill_delivery' ), [ 'post', 'both' ], true ) ? 'X' : '' ),
			// (499) ΗΡΩΝ: δύο ξεχωριστά κουτάκια -- «μόνο έντυπα» και «και τα δύο».
			'heron_logariasmos_mono_entypo' => ( $xg( 'bill_delivery' ) === 'post' ? 'X' : '' ),
			'heron_logariasmos_kai_entypo'  => ( $xg( 'bill_delivery' ) === 'both' ? 'X' : '' ),

			// Communication contact (Υπεύθυνος Επικοινωνίας).
			'onomateponymo_epikoinonias' => $contact_name,
			'adt_epikoinonias'           => $xg( 'contact_adt' ),
			'afm_epikoinonias'           => $xg( 'contact_afm' ),
			'tilefono_epikoinonias'      => $xg( 'contact_phone' ),
			'kinito_epikoinonias'        => $xg( 'contact_mobile' ),
			'email_epikoinonias'         => $xg( 'contact_email' ),

			// Meter / billing extras.
			'ipistamenos_promitheftis'  => $xg( 'previous_provider' ),
			'poso_eggiisis'             => $xg( 'guarantee' ),
			// (405) «ΠΟΣΟ ΕΓΓΥΗΣΗΣ (ολογράφως)» της αίτησης αερίου ΔΕΗ: από τους
			// Ειδικούς Όρους του προγράμματος.
			'eggiisi_olografos'         => \EnergyCRM\Domain\Forms\DeiCatalogue::gasGuarantee( (string) ( $c['program_code'] ?? '' ) ),
			// (424) Η εγγύηση στην «Αίτηση/Σύμβαση» ρεύματος της ΔΕΗ: ολογράφως
			// και σε αριθμό (μικρός πελάτης), ή ευρώ και λεπτά χωριστά (μεγάλος).
			// Ό,τι δεν διαβάζεται ως ποσό μένει κενό, για το χέρι.
			'eggiisi_se_lexeis'         => \EnergyCRM\Domain\Forms\GreekAmount::words( $xg( 'guarantee' ), false ),
			'eggiisi_arithmos'          => \EnergyCRM\Domain\Forms\GreekAmount::figure( $xg( 'guarantee' ) ),
			'eggiisi_evro'              => \EnergyCRM\Domain\Forms\GreekAmount::euros( $xg( 'guarantee' ) ),
			'eggiisi_lepta'             => \EnergyCRM\Domain\Forms\GreekAmount::centsPart( $xg( 'guarantee' ) ),
			'teleftaia_endeixi_metriti' => $xg( 'day_indication' ),
			// (513) ΗΡΩΝ: η νυχτερινή ένδειξη στο δικό της κουτί.
			'endeixi_nyxterini'         => $xg( 'night_indication' ),
			'isxis_paroxis'             => $xg( 'agreed_power' ),
			// (319) «ΦΑΣΕΙΣ ΠΑΡΟΧΗΣ: Μονοφασική / Τριφασική».
			'fasi_monofasiki'           => ( $xg( 'supply_phases' ) === 'single' ? 'X' : '' ),
			'fasi_trifasiki'            => ( $xg( 'supply_phases' ) === 'three'  ? 'X' : '' ),
			'epaggelma_pelati'          => $xg( 'activity' ),

			// Checkboxes (engine stamps 'X' when the value is non-empty).
			'typos_pelati_idiotis'  => ( $ct === 'individual' ? 'X' : '' ),
			'typos_pelati_atomiki'  => ( $ct === 'sole_prop' ? 'X' : '' ),
			'typos_pelati_etaireia' => ( $ct === 'company' ? 'X' : '' ),
			// Supply category: home vs business (derived from customer type).
			// Μέτρηση: επιλογή του συνεργάτη στη φόρμα. Όταν δεν έχει δηλωθεί,
			// συμπεραίνεται από τον κωδικό τιμολογίου (Γ1 απλή, Γ1Ν με
			// νυχτερινό) ώστε οι παλιές συμβάσεις να μη βγαίνουν κενές.
			'metrisi_imerisia'           => ( self::reading_type( $c, $xg ) === 'day'       ? 'X' : '' ),
			'metrisi_imerisia_nyxterini' => ( self::reading_type( $c, $xg ) === 'day_night' ? 'X' : '' ),
			'metrisi_tilemetroumeni'     => ( self::reading_type( $c, $xg ) === 'telemetry' ? 'X' : '' ),

			'katigoria_paroxis_oikiaki'       => ( $ct === 'individual' ? 'X' : '' ),
			'katigoria_paroxis_epaggelmatiki' => ( in_array( $ct, [ 'company', 'sole_prop' ], true ) ? 'X' : '' ),
			// Activation / connection type.
			'energopoiisi_allagi_paroxou'      => ( $at === 'change_provider' ? 'X' : '' ),
			'energopoiisi_diadoxi'             => ( $at === 'succession' ? 'X' : '' ),
			'energopoiisi_epanasyndesi'        => ( $at === 'reconnection' ? 'X' : '' ),
			'energopoiisi_ananeosi'            => ( $at === 'renewal' ? 'X' : '' ),
			'energopoiisi_nea_syndesi'         => ( $at === 'new_connection' ? 'X' : '' ),
			'energopoiisi_allagi_programmatos' => ( $at === 'program_change' ? 'X' : '' ),
			// Generic "activation required" (new connection or reconnection).
			'energopoiisi_apaiteitai' => ( in_array( $at, [ 'new_connection', 'reconnection' ], true ) ? 'X' : '' ),
			'diarkeia_aoristou'       => ( $tm === 0 ? 'X' : '' ),
			'diarkeia_6_mines'        => ( $tm === 6 ? 'X' : '' ),
			'diarkeia_12_mines'       => ( $tm === 12 ? 'X' : '' ),
			'diarkeia_18_mines'       => ( $tm === 18 ? 'X' : '' ),
			'diarkeia_24_mines'       => ( $tm === 24 ? 'X' : '' ),
			'diarkeia_36_mines'       => ( $tm === 36 ? 'X' : '' ),

			// --- Κινητή τηλεφωνία -------------------------------------------
			// A mobile application describes a line, not a meter: the number
			// being activated, the SIM it goes on, and the tariff over time.
			'arithmos_kinitou'        => $xg( 'mobile_msisdn' ),
			// Η Συνδυαστική (family) δένει 2 γραμμές κινητής κάτω από το ίδιο
			// ΑΦΜ. Ώς τις 11/09/2026 η 2η γραμμή τυπωνόταν σε ξεχωριστή
			// σημείωση στη σελίδα 3 («ΓΙΑ ΤΟΝ ΣΥΝΕΡΓΑΤΗ»), μακριά από το
			// κουτί ΑΡΙΘΜΟΣ ΚΙΝΗΤΟΥ της σελίδας 1 που κοιτάζει ο πάροχος --
			// ζητήθηκε (264) να τυπώνονται και οι δύο αριθμοί μαζί ΕΚΕΙ.
			//
			// Δικό της κλειδί ('arithmoi_kinitou_synduastikou'), όχι ξανά
			// 'arithmos_kinitou': το κλειδί αυτό το μοιράζονται ΟΛΑ τα
			// πρότυπα κινητής (π.χ. orizon_mobile.json, η ίδια η σύμβαση) --
			// αν γραφόταν εδώ ο συνδυασμός, θα τυπωνόταν σιωπηλά και στο
			// κουτί της σύμβασης, όχι μόνο στο φύλλο της Συνδυαστικής. Το
			// νέο κλειδί υπάρχει ΜΟΝΟ στο orizon_family.json.
			//
			// Χωρίς 2η γραμμή, μένει μόνο ο πρώτος αριθμός -- ίδια
			// συμπεριφορά με πριν για το ίδιο κουτί. Ο έλεγχος mobile_offer
			// εδώ είναι δεύτερη γραμμή άμυνας, όχι εμπιστοσύνη στο frontend
			// (η JS καθαρίζει το mobile_msisdn_2 εκτός Συνδυαστικής).
			'arithmoi_kinitou_synduastikou' => (
				$xg( 'mobile_offer' ) === 'family' && $xg( 'mobile_msisdn_2' ) !== ''
					? $xg( 'mobile_msisdn' ) . ' / ' . $xg( 'mobile_msisdn_2' )
					: $xg( 'mobile_msisdn' )
			),
			'arithmos_sim'            => $xg( 'sim_number' ),
			'typos_epidotisis'        => $xg( 'subsidy_type' ),
			// Three prices because the offer changes twice: what the plan
			// normally costs, what the customer pays during the offer, and what
			// it reverts to afterwards. Printing one of them for all three is
			// how a customer is told the wrong price for month 25.
			'arxiki_timi_pagiou'      => $xg( 'base_price' ),
			'timi_prosforas'          => $xg( 'offer_price' ),
			'pagio_meta_ti_prosfora'  => $xg( 'price_after' ),

			// --- Ανώτατο Όριο Λογαριασμού (κινητή) --------------------------
			// (265): πίνακας 15 τιμών στη σελ.4 του orizon_mobile.json --
			// ΔΕΝ είναι το ίδιο πράγμα με το 'anotato_orio' (ελεύθερο κείμενο)
			// λίγο πιο πάνω στα Στοιχεία Τιμολόγησης -- εκείνο είναι για
			// ρεύμα/αέριο (`data-when-energy="power,gas"`), δεν τυπώνεται
			// πουθενά. Το `mobile_bill_cap` είναι ΔΙΚΟ ΤΟΥ πεδίο, dropdown με
			// ΑΚΡΙΒΩΣ τις 15 τιμές του χαρτιού -- ελεύθερο κείμενο δεν θα
			// ταίριαζε ποτέ σε συγκεκριμένο κουτί. Μία τιμή, ένα κουτί: όλα
			// τα άλλα μένουν κενά, όχι μόνο το επιλεγμένο τυπωμένο σωστά.
			'mobile_cap_0'     => ( $mobile_cap === '0'    ? 'X' : '' ),
			'mobile_cap_10'    => ( $mobile_cap === '10'   ? 'X' : '' ),
			'mobile_cap_25'    => ( $mobile_cap === '25'   ? 'X' : '' ),
			'mobile_cap_50'    => ( $mobile_cap === '50'   ? 'X' : '' ),
			'mobile_cap_100'   => ( $mobile_cap === '100'  ? 'X' : '' ),
			'mobile_cap_150'   => ( $mobile_cap === '150'  ? 'X' : '' ),
			'mobile_cap_200'   => ( $mobile_cap === '200'  ? 'X' : '' ),
			'mobile_cap_250'   => ( $mobile_cap === '250'  ? 'X' : '' ),
			'mobile_cap_300'   => ( $mobile_cap === '300'  ? 'X' : '' ),
			'mobile_cap_350'   => ( $mobile_cap === '350'  ? 'X' : '' ),
			'mobile_cap_400'   => ( $mobile_cap === '400'  ? 'X' : '' ),
			'mobile_cap_450'   => ( $mobile_cap === '450'  ? 'X' : '' ),
			'mobile_cap_500'   => ( $mobile_cap === '500'  ? 'X' : '' ),
			'mobile_cap_1000'  => ( $mobile_cap === '1000' ? 'X' : '' ),
			'mobile_cap_2000'  => ( $mobile_cap === '2000' ? 'X' : '' ),

			// (293) Σελ.3 του ίδιου εντύπου: «ΧΡΗΣΗ ΥΠΗΡΕΣΙΑΣ ΑΝΩΤΑΤΟ ΟΡΙΟ
			// ΛΟΓΑΡΙΑΣΜΟΥ ΑΝΑ ΑΡΙΘΜΟ ΣΥΝΔΕΣΗΣ» ΝΑΙ/ΟΧΙ και «ΑΝΩΤΑΤΟ ΟΡΙΟ:».
			// Αναπάντητο = κανένα κουτί (ίδιος κανόνας με το 'bill_cap').
			'mobile_cap_nai'      => ( $xg( 'mobile_bill_cap_use' ) === 'yes' ? 'X' : '' ),
			'mobile_cap_oxi'      => ( $xg( 'mobile_bill_cap_use' ) === 'no'  ? 'X' : '' ),
			'mobile_anotato_orio' => ( $mobile_cap !== '' ? $mobile_cap . ' €' : '' ),

			// --- Σελ.5: Χρήση προσωπικών δεδομένων για προωθητικές ενέργειες --
			// (268): τέσσερις δηλώσεις ΝΑΙ/ΟΧΙ στη σελ.5 του orizon_mobile.json.
			// Η πρώτη είναι το ήδη υπάρχον 'no_marketing_calls' (μητρώο άρθρου
			// 11) -- ίδιο input με τα Protergia έντυπα, απλά τώρα τυπώνεται και
			// εδώ (η ερώτηση έγινε ορατή και για mobile, βλ.
			// class-ecrm-shortcodes.php). Οι άλλες τρεις είναι νέες, ειδικές
			// συναινέσεις Orizon/Volton που δεν υπήρχαν πουθενά αλλού.
			'mitroo_11_nai'            => ( $xg( 'no_marketing_calls' ) === 'yes' ? 'X' : '' ),
			'mitroo_11_oxi'            => ( $xg( 'no_marketing_calls' ) === 'no'  ? 'X' : '' ),
			'synainesi_prowthisis_nai' => ( $xg( 'orizon_marketing_consent' ) === 'yes' ? 'X' : '' ),
			'synainesi_prowthisis_oxi' => ( $xg( 'orizon_marketing_consent' ) === 'no'  ? 'X' : '' ),
			'synainesi_volton_nai'     => ( $xg( 'volton_marketing_consent' ) === 'yes' ? 'X' : '' ),
			'synainesi_volton_oxi'     => ( $xg( 'volton_marketing_consent' ) === 'no'  ? 'X' : '' ),
			'synainesi_meta_lysi_nai'  => ( $xg( 'promo_after_termination' ) === 'yes' ? 'X' : '' ),
			'synainesi_meta_lysi_oxi'  => ( $xg( 'promo_after_termination' ) === 'no'  ? 'X' : '' ),

			// (269): μονό κουτί στην κορυφή της σελ.6 -- συνέχεια της ίδιας
			// ενότητας, όχι νέα δήλωση Ναι/Όχι. Επιβεβαιώνει ότι ο πελάτης
			// ενημερώθηκε για το δικαίωμα ανάκλησης συναίνεσης και καταγγελίας
			// στην Αρχή Προστασίας Δεδομένων (dpa.gr).
			'gdpr_rights_ack'          => ( $xg( 'gdpr_rights_ack' ) === 'yes' ? 'X' : '' ),

			// --- COMBO: το ηλεκτρικό σκέλος -----------------------------------
			// Το έντυπο COMBO ζητά, σε δικές του θέσεις, την παροχή και το
			// πρόγραμμα ρεύματος του ίδιου πελάτη — ξεχωριστά κλειδιά από τα
			// 'arithmos_paroxis'/'onoma_programmatos' που ήδη χρησιμοποιεί η
			// σύμβαση ρεύματος (και, τώρα, το ίδιο το πρόγραμμα κινητής): αν
			// μοιράζονταν όνομα, το COMBO θα τύπωνε το πρόγραμμα κινητής στο
			// κουτί του ρεύματος στη σελίδα 3.
			'combo_arithmos_paroxis'   => $xg( 'combo_supply_number' ),
			'combo_onoma_programmatos' => $xg( 'combo_energy_program' ),

			// --- Επιλογές που δηλώνει ο πελάτης ------------------------------
			// Answers, not settings. Each is a Ναι/Όχι the agent asks and the
			// customer decides, so an unanswered one prints neither box rather
			// than guessing — a provider form with a default opinion on the
			// customer's consent is worse than one with a gap.
			'orio_logariasmou_nai'    => ( $xg( 'bill_cap' ) === 'yes' ? 'X' : '' ),
			'orio_logariasmou_oxi'    => ( $xg( 'bill_cap' ) === 'no'  ? 'X' : '' ),
			'mitroo_11_nai'           => ( $xg( 'no_marketing_calls' ) === 'yes' ? 'X' : '' ),
			'mitroo_11_oxi'           => ( $xg( 'no_marketing_calls' ) === 'no'  ? 'X' : '' ),
			'synainesi_omilou_nai'    => ( $xg( 'group_data_consent' ) === 'yes' ? 'X' : '' ),
			'synainesi_omilou_oxi'    => ( $xg( 'group_data_consent' ) === 'no'  ? 'X' : '' ),
			'synainesi_erevnas_nai'   => ( $xg( 'survey_consent' ) === 'yes' ? 'X' : '' ),
			'synainesi_erevnas_oxi'   => ( $xg( 'survey_consent' ) === 'no'  ? 'X' : '' ),
			'enarksi_stin_ypanaxorisi' => ( $xg( 'waive_withdrawal' ) === 'yes' ? 'X' : '' ),
			// (319) Protergia οικιακά, όρος Θ (έναρξη μέσα στην περίοδο
			// υπαναχώρησης): ρητή εντολή ιδιοκτήτη να τσεκάρεται ΠΑΝΤΑ, όποιες
			// κι αν είναι οι άλλες επιλογές. Μόνο τα οικιακά φύλλα Protergia
			// έχουν θέση γι' αυτό το κλειδί.
			'protergia_oros_th'       => 'X',
			// (321) Φύλλα αερίου Protergia 2026 -- κανόνες της ίδιας (21-22/10),
			// βλ. ProtergiaGasSheets. Τα σταθερά (διάρκεια, «Εμπορικό», όροι
			// που τικάρονται πάντα) υπάρχουν ΜΟΝΟ στους χάρτες αυτών των φύλλων.
			'fa_typos_metriti'             => \EnergyCRM\Domain\Forms\ProtergiaGasSheets::meterType( $xg( 'gas_meter_type' ) ),
			'fa_arithmos_paroxis_revmatos' => trim( $xg( 'gas_power_supply_number' ) ),
			'fa_diarkeia'                  => \EnergyCRM\Domain\Forms\ProtergiaGasSheets::DURATION,
			'fa_paratiriseis'              => \EnergyCRM\Domain\Forms\ProtergiaGasSheets::remarks(
				(string) ( $c['program_code'] ?? '' ),
				(string) ( $c['program_name'] ?? '' ),
				$xg( 'promotion' )
			),
			'fa_eggiisi_1os_logariasmos'   => ( $xg( 'payment_method' ) === 'manual' ? 'X' : '' ),
			'fa_logariasmos_email'         => ( $xg( 'bill_delivery' ) === 'email' ? 'X' : '' ),
			'fa_emporiko'                  => 'X',
			'fa_oros_panta'                => 'X',
			// (526) Χωρίς ταυτότητα εκπροσώπου, ο ιδιώτης και η ατομική υπογράφουν
			// οι ίδιοι: η δική τους. Η εταιρεία δεν έχει ταυτότητα.
			'adt_ekprosopou'               => $xg( 'rep_id' ) !== '' || ( $c['customer_type'] ?? '' ) === 'company'
				? $xg( 'rep_id' )
				: (string) ( $c['adt'] ?? '' ),
			'nomimos_ekprosopos_ypografi'  => \EnergyCRM\Domain\Forms\ProtergiaGasSheets::legalRepCaption(
				(string) ( $c['customer_type'] ?? '' ),
				$rep_name
			),
			// (319) «Ενημέρωση σε περίπτωση τροποποίησης των όρων» (Β1/Β2 της
			// σελίδας «Αποδοχή όρων» Protergia): ένα dropdown, έξι κουτιά.
			'enimerosi_oron_taxydromika' => ( $xg( 'terms_notice' ) === 'post'       ? 'X' : '' ),
			'enimerosi_oron_email'       => ( $xg( 'terms_notice' ) === 'email'      ? 'X' : '' ),
			'enimerosi_oron_logariasmos' => ( $xg( 'terms_notice' ) === 'with_bill'  ? 'X' : '' ),
			'enimerosi_oron_systimeni'   => ( $xg( 'terms_notice' ) === 'registered' ? 'X' : '' ),
			'enimerosi_oron_tilefonika'  => ( $xg( 'terms_notice' ) === 'phone'      ? 'X' : '' ),
			'enimerosi_oron_eidopoiisi'  => ( $xg( 'terms_notice' ) === 'bill_note'  ? 'X' : '' ),
			// (319) Παρατηρήσεις: ΚΟΤ/ειδική κατηγορία και Promotion, μία γραμμή
			// το καθένα (επιλογή ιδιοκτήτη). Η ΚΟΤ ΔΕΝ γράφεται πια δίπλα στην
			// «Κατηγορία Παροχής».
			'paratiriseis'            => \EnergyCRM\Domain\Forms\Remarks::lines( $xg( 'eidiki_katigoria' ), $xg( 'promotion' ) ),
			// Μονό κουτί, όχι Ναι/Όχι: το έντυπο γράφει «Δηλώνω ότι ΔΕΝ
			// επιθυμώ», οπότε το X σημαίνει άρνηση καταχώρησης.
			'mi_katachorisi_katalogous' => ( $xg( 'no_directory_listing' ) === 'yes' ? 'X' : '' ),
			// (483) Volton: «Συναινώ στη διαβίβαση … στις συνεργαζόμενες εταιρείες».
			// Ένα κουτί: ΝΑΙ τυπώνει X, ΟΧΙ το αφήνει κενό.
			'synainesi_synergaton' => ( $xg( 'partner_consent' ) === 'yes' ? 'X' : '' ),

			// Το ίδιο flag που κρατά η σύμβαση για τη διεύθυνση αποστολής,
			// ως δύο κουτιά όπως το ζητά το έντυπο.
			'apostoli_idia_me_katoikias' => ( $addr->billingIsHome() ? 'X' : '' ),
			'apostoli_diaforetiki'       => ( $addr->billingIsHome() ? '' : 'X' ),

			// «Τρόπος υποβολής αίτησης: Ηλεκτρονικά / Ταχυδρομικά». Constant,
			// not a field: the CRM produces the application as a PDF and it is
			// submitted electronically. If that ever stops being true it needs a
			// setting, not a blank box.
			'ypovoli_ilektronika' => 'X',
			'ypovoli_taxydromika' => '',
		];
	}

	/**
	 * Fill every sheet the application needs, as one document.
	 *
	 * Electricity and gas are one form, so this used to mean "render the
	 * first (only) template". Mobile is not: a porting request or a combined-
	 * offer form rides along with the contract (ORIZON-TODO.md #5), and a
	 * partner who prints "the application" and gets only the contract has an
	 * application the provider will reject as incomplete. Merged into one
	 * PDF rather than a list of files, so the download button keeps its
	 * existing one-click behaviour.
	 *
	 * @param array       $c        Joined contract+customer row.
	 * @param string|null $sig_path Optional absolute path to a signature PNG.
	 * @return array{ok:bool,error?:string,bytes?:string,filename?:string}
	 */
	public static function fill( array $c, ?string $sig_path = null, array $sig_roles = [] ): array {
		$keys = self::template_keys( $c );
		if ( ! $keys ) {
			return [ 'ok' => false, 'error' => 'Δεν υπάρχει ακόμη πρότυπο εντύπου για αυτόν τον πάροχο/τύπο παροχής.' ];
		}

		return self::render_merged( $keys, $c, $sig_path, $sig_roles );
	}

	/**
	 * Every template this application needs, not just the first.
	 *
	 * Electricity and gas are one application, one form. Mobile is not: the
	 * contract is always printed, and the customer's choices add sheets of
	 * their own — a porting request, or one of the two combined-offer forms.
	 * Handing the provider the contract alone gets the application rejected.
	 *
	 * @param array<string, mixed> $c Joined contract+customer row.
	 *
	 * @return list<string>
	 */
	public static function template_keys( array $c ): array {
		$key = self::template_key(
			(string) ( $c['provider_name'] ?? $c['provider'] ?? '' ),
			(string) ( $c['energy_type'] ?? '' ),
			(string) ( $c['customer_type'] ?? '' ),
			(string) ( $c['program_code'] ?? '' ),
			(string) ( $c['activation_type'] ?? '' ),
			\EnergyCRM\Domain\Forms\DeiCatalogue::kva( (string) ( self::extras( $c )['agreed_power'] ?? '' ) ),
			(string) ( $c['signed_at'] ?? '' )
		);

		if ( $key === '' ) {
			return [];
		}

		// (380) ΔΕΗ: αίτηση (έως / πάνω από 25 kVA), Ειδικοί Όροι του
		// προγράμματος, Γενικοί Όροι, και στα δυναμικά η Προσυμβατική.
		// (482) ΔΕΗ Fiber: ένα από τα 24 έντυπα, από πρόγραμμα, Στατική IP και Repeater.
		if ( $key === \EnergyCRM\Domain\Forms\DeiFiber::SHEET_FRONT ) {
			$x = self::extras( $c );

			return \EnergyCRM\Domain\Forms\DeiFiber::paperwork(
				(string) ( $c['program_code'] ?? '' ),
				( $x['fiber_static'] ?? '' ) === 'yes',
				( $x['fiber_repeater'] ?? '' ) === 'yes'
			);
		}

		if ( \EnergyCRM\Domain\Forms\FormTemplates::provider( $key ) === \EnergyCRM\Domain\Forms\DeiCatalogue::SLUG ) {
			$x = self::extras( $c );

			// (405) Αέριο ΔΕΗ με πρόγραμμα εκτός καταλόγου: μόνο η αίτηση, ποτέ
			// οι Γενικοί Όροι ρεύματος.
			if ( \EnergyCRM\Domain\Forms\DeiCatalogue::isGasApplication( $key )
				&& ! \EnergyCRM\Domain\Forms\DeiCatalogue::isGas( (string) ( $c['program_code'] ?? '' ) ) ) {
				return [ $key ];
			}

			return \EnergyCRM\Domain\Forms\DeiCatalogue::paperwork(
				(string) ( $c['program_code'] ?? '' ),
				\EnergyCRM\Domain\Forms\DeiCatalogue::kva( (string) ( $x['agreed_power'] ?? '' ) ),
				(string) ( $c['signed_at'] ?? '' )
			);
		}

		// (483) Αέριο Volton: η νέα αίτηση, ή η παλιά για ό,τι υπογράφηκε πάνω της.
		if ( $key === \EnergyCRM\Domain\Forms\VoltonPaperwork::GAS_APPLICATION ) {
			return [ \EnergyCRM\Domain\Forms\VoltonPaperwork::gasApplication( (string) ( $c['signed_at'] ?? '' ) ) ];
		}

		if ( $key !== \EnergyCRM\Domain\Forms\MobilePaperwork::CONTRACT ) {
			// Στάδιο 4 (05/09/2026): το COMBO Volton+Orizon μπορεί να ξεκινήσει
			// και από εδώ -- ρητά μόνο volton_he (ρεύμα), όχι volton_fa ή
			// κανένας άλλος πάροχος, γιατί το combo είναι Volton ρεύμα +
			// Orizon κινητή και τίποτα άλλο (ίδιος κανόνας με το class-ecrm-
			// shortcodes.php, κάρτα «6γ»). Ποτέ δεν προσθέτει το πραγματικό
			// orizon_mobile -- ρητή απόφαση του ιδιοκτήτη, η σύμβαση κινητής
			// Orizon ανοίγει ως ξεχωριστή αίτηση.
			if ( $key === 'volton_he' ) {
				$x = self::extras( $c );

				// (456) Η αίτηση, οι Ειδικοί Όροι του προγράμματος και η
				// Προωθητική όπου υπάρχει (απόφαση ιδιοκτήτη 26/11). Το combo
				// κινητής μένει στο τέλος, όπως πριν.
				return array_merge(
					\EnergyCRM\Domain\Forms\VoltonPaperwork::forProgram(
						(string) ( $c['program_code'] ?? '' ),
						(string) ( $c['signed_at'] ?? '' )
					),
					\EnergyCRM\Domain\Forms\MobilePaperwork::comboAttachmentFor( (string) ( $x['combo_mobile_offer'] ?? '' ) )
				);
			}

			// (515) Protergia Xmas Energy Deal: το έντυπό της, υπογεγραμμένο,
			// μαζί με την αίτηση στα τιμολόγια της προσφοράς (όχι διαδοχή).
			$promo = \EnergyCRM\Domain\Forms\ProtergiaPromo::sheetFor(
				(string) ( $c['program_code'] ?? '' ),
				(string) ( $c['activation_type'] ?? '' ),
				trim( (string) ( $c['signed_at'] ?? '' ) ) !== '' ? (string) $c['signed_at'] : current_time( 'mysql' )
			);
			if ( $promo !== '' ) {
				return [ $key, $promo ];
			}

			return [ $key ];
		}

		$x = self::extras( $c );

		return \EnergyCRM\Domain\Forms\MobilePaperwork::forApplication(
			(string) ( $x['request_type'] ?? '' ),
			(string) ( $x['mobile_offer'] ?? '' )
		);
	}

	/**
	 * Render every sheet the application needs.
	 *
	 * One failure does not cancel the rest: an agent who can print three of
	 * four forms is better off than one who gets an error page, and the
	 * failure is reported alongside so it cannot pass unnoticed.
	 *
	 * @param array<string, mixed> $c
	 *
	 * @return list<array{key:string, ok:bool, error?:string, bytes?:string, filename?:string}>
	 */
	public static function fill_all( array $c, ?string $sig_path = null, array $sig_roles = [] ): array {
		$out = [];

		foreach ( self::template_keys( $c ) as $key ) {
			$out[] = [ 'key' => $key ] + self::render( $key, $c, $sig_path, $sig_roles );
		}

		return $out;
	}

	/**
	 * The contract's extras bag, decoded.
	 *
	 * @param array<string, mixed> $c
	 *
	 * @return array<string, mixed>
	 */
	private static function extras( array $c ): array {
		if ( empty( $c['extra_json'] ) ) {
			return [];
		}

		$d = json_decode( (string) $c['extra_json'], true );

		return is_array( $d ) ? $d : [];
	}

	/**
	 * Normalise a field entry into a list of placements.
	 *
	 * A field is usually printed once, so the map writes one object. But the
	 * same value legitimately appears in several boxes — the application code
	 * and signature date repeat on every page of a nine-page contract, and an
	 * e-mail can be asked for twice on one page. Those write a list instead.
	 *
	 * @param array<string, mixed>|list<array<string, mixed>> $entry
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function placements( $entry ): array {
		if ( ! is_array( $entry ) ) {
			return [];
		}

		// A list of placements, rather than one placement: a numeric first key.
		return isset( $entry[0] ) && is_array( $entry[0] ) ? array_values( $entry ) : [ $entry ];
	}

	/**
	 * Draw every page of one template into an already-open document.
	 *
	 * Shared by render() (one file per template, used when each Orizon sheet
	 * is stored separately) and renderMerged() (one file per application,
	 * used for the download button) so the two paths cannot silently drift
	 * apart on how a page gets drawn.
	 *
	 * @param array<string, mixed> $map
	 * @param array<string, mixed> $values
	 */
	/**
	 * @param array<string, mixed>  $map
	 * @param array<string, mixed>  $values
	 * @param array<string, string> $sig_roles ρόλος => διαδρομή εικόνας
	 */
	private static function draw_pages( $pdf, string $dir, string $key, array $map, array $values, ?string $sig_path, array $sig_roles = [] ): void {
		$ink_tmp = [];
		// (284) Ο $dir είναι η βάση assets/forms/· κάθε πάροχος έχει τον
		// φάκελό του, και τη διαδρομή τη λέει μόνο το FormTemplates.
		// (322) Μαζί με τις κοινές σελίδες του `tail` (ΓΟΣ), αριθμημένες συνέχεια.
		// (323) Κάθε σελίδα με το δικό της χαρτί: ΓΟΣ A4 πίσω από αίτηση 210×330.
		foreach ( \EnergyCRM\Domain\Forms\FormTemplates::pages( $dir, $key, $map ) as $i => $page ) {
			$p = $i + 1;
			$w = $page['w'];
			$h = $page['h'];
			$pdf->AddPage( ( $w > $h ) ? 'L' : 'P', [ $w, $h ] );
			$pdf->Image( $page['path'], 0, 0, $w, $h );

			$pdf->SetTextColor( 0, 0, 0 );
			foreach ( $map['fields'] as $field => $placements ) {
				$val = $values[ $field ] ?? '';
				if ( $val === '' ) { continue; }

				foreach ( self::placements( $placements ) as $pos ) {
					if ( (int) ( $pos['page'] ?? 1 ) !== $p ) { continue; }
					if ( ! \EnergyCRM\Domain\Forms\PlacementCondition::applies( $pos, $values ) ) { continue; }
					if ( ! empty( $pos['check'] ) ) {
						// Size/bold are per-field opt-ins (default: 10, regular —
						// unchanged from before this existed) so that turning one
						// checkbox bold on one template cannot shift how every
						// other provider's forms have already been printed.
						$style = ! empty( $pos['bold'] ) ? 'B' : '';
						$pdf->SetFont( 'DejaVu', $style, (float) ( $pos['size'] ?? 10 ) );
						$pdf->Text( (float) $pos['x'], (float) $pos['y'] + self::BASELINE, 'X' );
						continue;
					}
					// (319) Πολλές γραμμές μόνο όπου η θέση δηλώνει διάστιχο
					// (`lh`, mm)· αλλού μια τιμή με αλλαγή γραμμής τυπώνεται
					// σε μία γραμμή, όπως πριν.
					$line_h = (float) ( $pos['lh'] ?? 0 );
					$lines  = \EnergyCRM\Domain\Forms\Remarks::split( (string) $val, $line_h > 0 );
					foreach ( $lines as $n => $line ) {
						$size = \EnergyCRM\Domain\Forms\TextFit::size(
							$pos,
							(float) ( $pos['size'] ?? 8.5 ),
							static function ( float $pt ) use ( $pdf, $line ): float {
								$pdf->SetFont( 'DejaVu', '', $pt );
								return (float) $pdf->GetStringWidth( $line );
							}
						);
						$pdf->SetFont( 'DejaVu', '', $size );
						$pdf->Text( (float) $pos['x'], (float) $pos['y'] + self::BASELINE + $n * $line_h, $line );
					}
				}
			}

			// Support multiple signature stamps per template (e.g. a customer
			// signs in two places). Falls back to the single legacy "sig" key.
			$sigs = ( ! empty( $map['sigs'] ) && is_array( $map['sigs'] ) )
				? $map['sigs']
				: ( ! empty( $map['sig'] ) ? [ $map['sig'] ] : [] );

			foreach ( $sigs as $s ) {
				if ( ! is_array( $s ) || (int) ( $s['page'] ?? 0 ) !== $p ) { continue; }

				// Μια θέση ΧΩΡΙΣ ρόλο παίρνει τη μία υπογραφή της σύμβασης --
				// η συμπεριφορά που είχαν πάντα όλα τα έντυπα, και είναι σωστή
				// όταν ο ίδιος άνθρωπος υπογράφει σε τρία σημεία του ίδιου
				// χαρτιού.
				//
				// Μια θέση ΜΕ ρόλο δέχεται μόνο τη δική της. Το COMBO έχει δύο
				// γραμμές -- «ΥΠΟΓΡΑΦΗ ΠΕΛΑΤΗ ΚΙΝΗΤΗΣ» και «ΥΠΟΓΡΑΦΗ ΠΕΛΑΤΗΣ
				// ΕΝΕΡΓΕΙΑΣ» -- και ώς τις 04/09/2026 η ίδια εικόνα στάμπαρε και
				// τις δύο: όταν ήταν δύο διαφορετικά πρόσωπα, το χαρτί έδειχνε
				// τον έναν να έχει υπογράψει στη θέση του άλλου. Αν λείπει η
				// υπογραφή του ρόλου, η θέση μένει **κενή** -- κενό το βλέπει ο
				// πωλητής και το κυνηγά, ψεύτικη υπογραφή δεν τη βλέπει κανείς.
				$role = isset( $s['role'] ) ? (string) $s['role'] : '';
				$img  = $role === '' ? $sig_path : ( $sig_roles[ $role ] ?? null );

				if ( ! $img || ! file_exists( $img ) ) { continue; }

				// (288) Θέση με `fit_h` = κουτί: η υπογραφή χωράει μέσα του και
				// ακουμπά στη γραμμή, όποια κι αν είναι η αναλογία του pad
				// (υπολογιστής ~3,3:1, κινητό ~1,8:1). Χωρίς `fit_h`, όπως πάντα.
				$size  = getimagesize( $img );
				$place = \EnergyCRM\Domain\Forms\SignatureBox::place(
					$s,
					is_array( $size ) ? (int) $size[0] : 0,
					is_array( $size ) ? (int) $size[1] : 0
				);

				// (293) Πιο χοντρή πινελιά: το pad γράφει ~0,15mm στο χαρτί,
				// σχεδόν αόρατο σε φωτοτυπία. Αν δεν γίνεται (χωρίς GD, αδιαφανές
				// φόντο), τυπώνεται το πρωτότυπο όπως πριν.
				$radius = \EnergyCRM\Infrastructure\SignatureInk::radiusPx(
					is_array( $size ) ? (int) $size[0] : 0,
					$place['w']
				);
				// (521) Μία φορά ανά υπογραφή και πάχος, όχι σε κάθε θέση: με
				// 3-5 θέσεις το έντυπο αργούσε δευτερόλεπτα, και το PDF έβαζε
				// την ίδια εικόνα άλλες τόσες φορές.
				$ink_key = $img . '|' . $radius;
				if ( ! array_key_exists( $ink_key, $ink_tmp ) ) {
					$ink_tmp[ $ink_key ] = \EnergyCRM\Infrastructure\SignatureInk::thicken( $img, $radius );
				}
				$ink = $ink_tmp[ $ink_key ];
				$pdf->Image( $ink ?? $img, $place['x'], $place['y'], $place['w'], $place['h'] );

				// Το tFPDF έχει ήδη διαβάσει την εικόνα στη μνήμη. Σβήνεται πιο
				// κάτω, μετά το τέλος όλων των σελίδων, ώστε κανένα νέο προσωρινό
				// αρχείο να μην πάρει το ίδιο όνομα όσο ζει η cache του tFPDF.
			}
		}

		foreach ( array_filter( $ink_tmp ) as $t ) { @unlink( $t ); }
	}

	/**
	 * Load one template's field map, or throw if it's missing/broken.
	 *
	 * @return array<string, mixed>
	 */
	private static function load_map( string $dir, string $key ): array {
		$mapf = \EnergyCRM\Domain\Forms\FormTemplates::mapPath( $dir, $key );
		if ( ! file_exists( \EnergyCRM\Domain\Forms\FormTemplates::pagePath( $dir, $key, 1 ) ) || ! file_exists( $mapf ) ) {
			throw new \RuntimeException( 'Λείπει το αρχείο προτύπου για ' . $key . '.' );
		}
		$map = json_decode( (string) file_get_contents( $mapf ), true );
		// (380) Φύλλο μόνο για εκτύπωση (Γενικοί Όροι ΔΕΗ): χωρίς πεδία.
		$print_only = is_array( $map ) && ! empty( $map['print_only'] ) && is_array( $map['fields'] ?? null );
		if ( ! is_array( $map ) || ( empty( $map['fields'] ) && ! $print_only ) ) {
			throw new \RuntimeException( 'Άκυρος χάρτης πεδίων για ' . $key . '.' );
		}
		return $map;
	}

	/**
	 * Draw one template into its own document.
	 *
	 * @param array<string, mixed> $c
	 *
	 * @return array{ok:bool,error?:string,bytes?:string,filename?:string}
	 */
	private static function render( string $key, array $c, ?string $sig_path, array $sig_roles = [] ): array {
		$dir = ECRM_DIR . 'assets/forms/';

		// Each template page is bundled as a background image (assets/forms/{provider}/{key}-{n}.jpg);
		// we overlay the Greek values with tFPDF (DejaVu Unicode). No PDF-import library is
		// used, so this works identically on any host regardless of PDF parser support.
		require_once ECRM_DIR . 'includes/lib/tfpdf/tfpdf.php';

		@ini_set( 'memory_limit', '256M' );
		\EnergyCRM\Infrastructure\TimeLimit::atLeast( 60 );
		$er = error_reporting();
		error_reporting( 0 );
		try {
			$map = self::load_map( $dir, $key );
			ob_start();

			$w = (float) ( $map['page_w'] ?? 210 );
			$h = (float) ( $map['page_h'] ?? 297 );
			$orient = ( $w > $h ) ? 'L' : 'P';

			$pdf = new tFPDF( $orient, 'mm', [ $w, $h ] );
			$pdf->fontpath = __DIR__ . '/lib/tfpdf/font/';
			$pdf->SetAutoPageBreak( false );
			$pdf->AddFont( 'DejaVu', '', 'DejaVuSans.ttf', true );
			$pdf->AddFont( 'DejaVu', 'B', 'DejaVuSans-Bold.ttf', true );

			self::draw_pages( $pdf, $dir, $key, $map, self::values( $c ), $sig_path, $sig_roles );

			$bytes = $pdf->Output( '', 'S' );
			ob_end_clean();
		} catch ( \Throwable $e ) {
			if ( ob_get_level() > 0 ) { ob_end_clean(); }
			error_reporting( $er );
			return [ 'ok' => false, 'error' => self::failure( $e ) ];
		}
		error_reporting( $er );

		$at = strpos( (string) $bytes, '%PDF-' );
		if ( $at === false ) {
			return [ 'ok' => false, 'error' => 'Το έντυπο δεν δημιουργήθηκε σωστά. Πρώτα bytes: ' . substr( (string) $bytes, 0, 300 ) ];
		}
		if ( $at > 0 ) { $bytes = substr( $bytes, $at ); }

		$fname = 'entypo-' . $key . '-' . ( $c['code'] ?? '' ) . '.pdf';
		return [ 'ok' => true, 'bytes' => $bytes, 'filename' => $fname ];
	}

	/**
	 * Draw every template an application needs into one document.
	 *
	 * tFPDF draws pages, it does not import existing PDFs — so "merge" here
	 * means keeping a single document open across every template, exactly
	 * like a multi-page contract already spans several pages of one file.
	 * Each AddPage() states its own size, so templates are free to differ in
	 * page dimensions without the earlier ones being affected.
	 *
	 * @param list<string>          $keys
	 * @param array<string, mixed>  $c
	 *
	 * @return array{ok:bool,error?:string,bytes?:string,filename?:string}
	 */
	private static function render_merged( array $keys, array $c, ?string $sig_path, array $sig_roles = [] ): array {
		$dir    = ECRM_DIR . 'assets/forms/';
		$values = self::values( $c );

		require_once ECRM_DIR . 'includes/lib/tfpdf/tfpdf.php';

		@ini_set( 'memory_limit', '256M' );
		\EnergyCRM\Infrastructure\TimeLimit::atLeast( 60 );
		$er = error_reporting();
		error_reporting( 0 );
		try {
			ob_start();

			// The constructor's size is only a default: every AddPage() below
			// states its own, so this never has to match any real template.
			$pdf = new tFPDF( 'P', 'mm', [ 210, 297 ] );
			$pdf->fontpath = __DIR__ . '/lib/tfpdf/font/';
			$pdf->SetAutoPageBreak( false );
			$pdf->AddFont( 'DejaVu', '', 'DejaVuSans.ttf', true );
			$pdf->AddFont( 'DejaVu', 'B', 'DejaVuSans-Bold.ttf', true );

			foreach ( $keys as $key ) {
				$map = self::load_map( $dir, $key );
				self::draw_pages( $pdf, $dir, $key, $map, $values, $sig_path, $sig_roles );
			}

			$bytes = $pdf->Output( '', 'S' );
			ob_end_clean();
		} catch ( \Throwable $e ) {
			if ( ob_get_level() > 0 ) { ob_end_clean(); }
			error_reporting( $er );
			return [ 'ok' => false, 'error' => self::failure( $e ) ];
		}
		error_reporting( $er );

		$at = strpos( (string) $bytes, '%PDF-' );
		if ( $at === false ) {
			return [ 'ok' => false, 'error' => 'Το έντυπο δεν δημιουργήθηκε σωστά. Πρώτα bytes: ' . substr( (string) $bytes, 0, 300 ) ];
		}
		if ( $at > 0 ) { $bytes = substr( $bytes, $at ); }

		$fname = 'aitisi-' . ( $c['code'] ?? '' ) . '.pdf';
		return [ 'ok' => true, 'bytes' => $bytes, 'filename' => $fname ];
	}

	/**
	 * (393) Το σφάλμα στο ημερολόγιο, στον χρήστη ένα μήνυμα με κωδικό. Το
	 * `getMessage()` μιας εξαίρεσης μπορεί να κουβαλά διαδρομές αρχείων του
	 * server ή κομμάτια δεδομένων· δεν είναι για την οθόνη.
	 */
	private static function failure( \Throwable $e ): string {
		$ref = substr( md5( uniqid( '', true ) ), 0, 8 );
		error_log( '[Energy CRM] Έντυπο ' . $ref . ': ' . get_class( $e ) . ': ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		return 'Το έντυπο δεν δημιουργήθηκε (κωδικός ' . $ref . '). Δοκίμασε ξανά ή στείλε τον κωδικό στον διαχειριστή.';
	}
}
