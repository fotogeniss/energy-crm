<?php
/**
 * Seeds default providers and a few sample programs.
 * Idempotent: uses slug as the unique key, so re-running won't duplicate.
 *
 * @package EnergyCRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ECRM_Providers {

	/**
	 * Default providers seen in the energy-reseller space.
	 * energy_types: comma list of power|gas.
	 */
	private static function defaults(): array {
		return [
			[ 'slug' => 'dei',       'name' => 'ΔΕΗ',          'energy_types' => 'power,gas,internet', 'logo_url' => 'https://www.dei.gr/media/ik1eyjgg/deh-darkmode-80px.svg', 'brand_color' => '#2c56c4' ],
			[ 'slug' => 'protergia', 'name' => 'PROTERGIA',    'energy_types' => 'power,gas',        'logo_url' => 'https://www.protergia.gr/assets/images/icons/protergia_logo.png', 'brand_color' => '#e67e00' ],
			[ 'slug' => 'heron',     'name' => 'ΗΡΩΝ',         'energy_types' => 'power,gas',        'logo_url' => 'https://heron.gr/media/myeprd3l/heron-logo-header-bg.svg', 'brand_color' => '#22306b' ],
			[ 'slug' => 'nrg',       'name' => 'NRG',          'energy_types' => 'power,gas',        'logo_url' => 'https://www.nrg.gr/themes/custom/nrg/media/logo2021-vertical.svg', 'brand_color' => '#1786e8' ],
			[ 'slug' => 'enerwave',  'name' => 'Enerwave',     'energy_types' => 'power',            'logo_url' => 'https://www.enerwave.gr/uploads/sites/126315/siteimage-logonormal.png', 'brand_color' => '#0e9f6e' ],
			[ 'slug' => 'volton',    'name' => 'VOLTON',       'energy_types' => 'power,gas',        'logo_url' => '', 'brand_color' => '#1426d8' ],
			[ 'slug' => 'fysiko',    'name' => 'Φυσικό Αέριο Ελλάδος', 'energy_types' => 'gas',      'logo_url' => 'https://fysikoaerioellados.gr/sites/default/files/logo.svg', 'brand_color' => '#0c78b8' ],
			[ 'slug' => 'zenith',    'name' => 'Ζενίθ',        'energy_types' => 'gas,power',        'logo_url' => 'https://zenith.gr/media/x4bjo31r/logo-footer.svg?width=80', 'brand_color' => '#c4002f' ],
			// Η Orizon είναι αποκλειστικά κινητή τηλεφωνία· και τα τρία της
			// έντυπα (ενεργοποίηση, φορητότητα, συνδυαστική) περιγράφουν γραμμή.
			[ 'slug' => 'orizon',    'name' => 'Orizon',       'energy_types' => 'mobile',           'logo_url' => 'https://orizon.gr/wp-content/uploads/2025/04/logo-orizon.svg', 'brand_color' => '#1a2fe0' ],
		];
	}

	/** Backfill logos + add later providers on existing installs (idempotent). */
	public static function backfill(): void {
		global $wpdb;
		$providers = ECRM_DB::table( 'providers' );
		foreach ( self::defaults() as $row ) {
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$providers} WHERE slug = %s", $row['slug'] ) );
			if ( $id ) {
				$current = (string) $wpdb->get_var( $wpdb->prepare( "SELECT logo_url FROM {$providers} WHERE id = %d", $id ) );
				if ( $current === '' && $row['logo_url'] ) {
					$wpdb->update( $providers, [ 'logo_url' => $row['logo_url'] ], [ 'id' => $id ] );
				}
				// (370) Το χρώμα της κάρτας μπαίνει μόνο αν λείπει: ό,τι διάλεξε ο
				// διαχειριστής στη σελίδα του παρόχου δεν το πειράζουμε.
				$color = (string) $wpdb->get_var( $wpdb->prepare( "SELECT brand_color FROM {$providers} WHERE id = %d", $id ) );
				if ( $color === '' && $row['brand_color'] ) {
					$wpdb->update( $providers, [ 'brand_color' => $row['brand_color'] ], [ 'id' => $id ] );
				}
			} else {
				$wpdb->insert( $providers, [
					'slug' => $row['slug'], 'name' => $row['name'],
					'energy_types' => $row['energy_types'], 'logo_url' => $row['logo_url'],
					'brand_color' => $row['brand_color'], 'active' => 1, 'sort_order' => 50,
				] );
			}
		}
	}

	/**
	 * (525) Μόνο οι πάροχοι. Τα προγράμματα τα βάζουν τα migrations, που ξέρουν
	 * τιμές και αποσύρσεις· όσοι μείνουν χωρίς κανένα παίρνουν τα αρχικά τους
	 * από τη seedPrograms().
	 *
	 * @return array<int,array<string,mixed>> Οι γραμμές όσων μόλις προστέθηκαν, με κλειδί το id.
	 */
	public static function seed(): array {
		global $wpdb;
		$providers = ECRM_DB::table( 'providers' );
		$order     = 0;
		$created   = [];

		foreach ( self::defaults() as $row ) {
			$exists = $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$providers} WHERE slug = %s", $row['slug'] )
			);

			if ( ! $exists ) {
				$wpdb->insert(
					$providers,
					[
						'slug'         => $row['slug'],
						'name'         => $row['name'],
						'energy_types' => $row['energy_types'],
						'logo_url'     => $row['logo_url'] ?? '',
						'brand_color'  => $row['brand_color'] ?? '',
						'active'       => 1,
						'sort_order'   => $order,
					],
					[ '%s', '%s', '%s', '%s', '%s', '%d', '%d' ]
				);
				$created[ (int) $wpdb->insert_id ] = $row;
			}
			$order++;
		}

		return $created;
	}

	/**
	 * (525) Αρχικά προγράμματα, μετά τα migrations, μόνο σε νέο πάροχο χωρίς κανένα.
	 *
	 * @param array<int,array<string,mixed>> $created Ό,τι επέστρεψε η seed().
	 */
	public static function seedPrograms( array $created ): void {
		global $wpdb;
		$programs = ECRM_DB::table( 'programs' );

		foreach ( $created as $provider_id => $row ) {
			$has = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$programs} WHERE provider_id = %d", $provider_id ) );
			if ( $has === 0 ) {
				// One starter program per energy the provider sells, so the form
				// is usable out of the box. Without a program the dropdown
				// reads "—" and the agent has nothing to pick.
				$starters = [];

				if ( $row['slug'] === 'protergia' ) {
					// Η Protergia δίνει τέσσερα οικιακά έντυπα, ένα ανά τιμολόγιο.
					// Ένα γενικό «Σταθερό Οικιακό» χωρίς code δεν αντιστοιχεί σε
					// κανένα από αυτά, άρα δεν θα μπορούσε ποτέ να τυπωθεί σωστά.
					// (306) Όσα αποσύρθηκαν από τη λίστα της Protergia δεν μπαίνουν σε
					// νέα εγκατάσταση· μπαίνουν τα νέα του ProtergiaCatalogue.
					foreach ( \EnergyCRM\Domain\Forms\ProtergiaHomePlans::all() as $code => $plan ) {
						if ( \EnergyCRM\Domain\Forms\ProtergiaCatalogue::isRetired( $code ) ) {
							continue;
						}
						$starters[] = [ $plan['label'], $code, 'power', $plan['priceType'], $plan['fixedCharge'], $plan['priceKwh'] ];
					}
					// (283) Και τα τρία επαγγελματικά, ένα έντυπο το καθένα -- με
					// έβδομο στοιχείο την κατηγορία, όπως η Volton παρακάτω.
					foreach ( \EnergyCRM\Domain\Forms\ProtergiaBizPlans::all() as $code => $plan ) {
						// (319) Το Γ21 Value Sure 12 3.0 δεν πουλιέται πια.
						if ( \EnergyCRM\Domain\Forms\ProtergiaBizCatalogue::isRetired( $code ) ) {
							continue;
						}
						$starters[] = [ $plan['label'], $code, 'power', $plan['priceType'], $plan['fixedCharge'], $plan['priceKwh'], 'business' ];
					}
					// (285) Και τα δύο τιμολόγια φυσικού αερίου, ένα έντυπο το καθένα.
					foreach ( \EnergyCRM\Domain\Forms\ProtergiaGasPlans::all() as $code => $plan ) {
						if ( \EnergyCRM\Domain\Forms\ProtergiaCatalogue::isRetired( $code ) ) {
							continue;
						}
						$starters[] = [ $plan['label'], $code, 'gas', $plan['priceType'], $plan['fixedCharge'], $plan['priceKwh'] ];
					}
					foreach ( \EnergyCRM\Domain\Forms\ProtergiaCatalogue::added() as $code => $plan ) {
						// (371) Όσα αντικαταστάθηκαν από νέα έκδοση δεν μπαίνουν σε νέα εγκατάσταση.
						if ( \EnergyCRM\Domain\Forms\ProtergiaCatalogue::isRetired( $code ) ) {
							continue;
						}
						$starters[] = [ $plan['label'], $code, $plan['energy'], $plan['priceType'], null, null ];
					}
					// (309) Τα Picasso S/M/L, οικιακά και επαγγελματικά.
					foreach ( \EnergyCRM\Domain\Forms\ProtergiaPicassoPlans::all() as $code => $plan ) {
						$starters[] = [ $plan['label'], $code, 'power', '', null, null, $plan['category'] ];
					}
					// (319) Τα επαγγελματικά «1/2/3» της λίστας της Protergia.
					foreach ( \EnergyCRM\Domain\Forms\ProtergiaBizCatalogue::all() as $code => $plan ) {
						// (374) Όσα καταργήθηκαν ή αντικαταστάθηκαν δεν μπαίνουν σε νέα εγκατάσταση.
						if ( \EnergyCRM\Domain\Forms\ProtergiaBizCatalogue::isRetired( $code ) ) {
							continue;
						}
						$starters[] = [ $plan['label'], $code, $plan['energy'], $plan['priceType'], null, null, 'business' ];
					}
				} elseif ( $row['slug'] === \EnergyCRM\Domain\Forms\DeiCatalogue::SLUG ) {
					// (380) Τα 13 προγράμματα ρεύματος της ΔΕΗ, καθένα με το δικό
					// του έντυπο. Ένα γενικό «Σταθερό Οικιακό» δεν θα τύπωνε
					// Ειδικούς Όρους. Από τις τιμές των εντύπων 11.26 μπαίνει εδώ
					// η ενιαία· τις κλιμακωτές τις γράφει η 0062 στις υπάρχουσες
					// εγκαταστάσεις, και σε νέα ο διαχειριστής.
					// (405) Μόνο όσα προσφέρονται (όχι τα αποσυρμένα), και με το
					// είδος τους: τα GasControl είναι φυσικό αέριο.
					$dei_prices = \EnergyCRM\Domain\Pricing\DeiPrices2026::all();
					foreach ( \EnergyCRM\Domain\Forms\DeiCatalogue::offered() as $code => $plan ) {
						$starters[] = [
							$plan['label'], $code, \EnergyCRM\Domain\Forms\DeiCatalogue::energy( $code ), $plan['priceType'],
							$dei_prices[ $code ]['fixed_charge'] ?? null, $dei_prices[ $code ]['price_kwh'] ?? null,
							$plan['category'],
						];
					}
				} elseif ( $row['slug'] === 'volton' ) {
					// Η Volton δίνει 23 προγράμματα, σε ρεύμα ΚΑΙ σε αέριο, και σε
					// τρεις κατηγορίες. Το γενικό «Σταθερό Οικιακό» δεν αντιστοιχεί
					// σε κανένα τιμολόγιό της, και το γενικό μονοπάτι δεν φτιάχνει
					// ποτέ γραμμή αερίου — άρα η μισή δουλειά της έμενε χωρίς
					// επιλογή στο dropdown. Έβδομο στοιχείο η κατηγορία: μόνο αυτός
					// ο κατάλογος έχει προγράμματα εκτός «home».
					foreach ( \EnergyCRM\Domain\Forms\VoltonPlans::all() as $code => $plan ) {
						$starters[] = [
							$plan['label'], $code, $plan['energyType'], $plan['priceType'],
							$plan['fixedCharge'], $plan['priceKwh'], $plan['category'],
						];
					}
				} elseif ( $row['slug'] === \EnergyCRM\Domain\Forms\HeronPlans::SLUG ) {
					// (499) Τα 26 προγράμματα του ΗΡΩΝ (ρεύμα και αέριο), καθένα με το έντυπό του.
					foreach ( \EnergyCRM\Domain\Forms\HeronPlans::all() as $code => $plan ) {
						$starters[] = [
							$plan['label'], $code, $plan['energyType'], $plan['priceType'],
							$plan['fixedCharge'], $plan['priceKwh'], $plan['category'],
						];
					}
				} elseif ( str_contains( $row['energy_types'], 'power' ) ) {
					$starters[] = [ 'Σταθερό Οικιακό', '', 'power' ];
				}
				if ( $row['slug'] === \EnergyCRM\Domain\Forms\DeiCatalogue::SLUG ) {
					// (481) ΔΕΗ Fiber: τα έξι προγράμματα internet. Τιμές στο DeiFiber.
					foreach ( \EnergyCRM\Domain\Forms\DeiFiber::all() as $code => $plan ) {
						$starters[] = [ $plan['label'], $code, \EnergyCRM\Domain\Forms\DeiFiber::ENERGY, 'fixed' ];
					}
				}
				if ( str_contains( $row['energy_types'], 'mobile' ) ) {
					// Τα τέσσερα πραγματικά πλάνα, με το code που διαβάζει το
					// ECRM_FormFill για να τυπώσει τη σωστή τιμή — όχι τα δύο
					// γενικά placeholder που καμία τιμή δεν μπορεί ποτέ να
					// συνδεθεί μαζί τους. Μία πηγή αλήθειας: αν η Orizon
					// αλλάξει πλάνα, αλλάζει το MobilePlans και ακολουθεί εδώ.
					foreach ( \EnergyCRM\Domain\Forms\MobilePlans::options() as $code => $label ) {
						$starters[] = [ $label, $code, 'mobile' ];
					}
				}

				foreach ( $starters as $i => $starter ) {
					[ $name, $code, $energy ] = $starter;

					$wpdb->insert(
						$programs,
						[
							'provider_id'  => $provider_id,
							'name'         => $name,
							'code'         => $code !== '' ? $code : null,
							'energy_type'  => $energy,
							'category'     => $starter[6] ?? 'home',
							'price_type'   => $starter[3] ?? 'fixed',
							'fixed_charge' => $starter[4] ?? null,
							'price_kwh'    => $starter[5] ?? null,
							'active'       => 1,
							'sort_order'   => $i,
						]
					);
				}
			}
		}
	}
}
