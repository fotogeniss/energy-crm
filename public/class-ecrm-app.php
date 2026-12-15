<?php
/**
 * Front-end app shell: [energy_crm_app]
 * Renders the full CRM layout — navy sidebar nav, topbar, and the view
 * containers. Client-side routing + data fetching live in ecrm-app.js.
 *
 * Views: dashboard, new-contract (embeds the shared form partial),
 * contracts (list), network, team. The last two are scaffolded with empty
 * states, ready to wire in upcoming modules.
 *
 * @package EnergyCRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ECRM_App {

	/**
	 * (494) Η «Προσφορά» (σύγκριση με τους άλλους παρόχους) κρύβεται για όλους
	 * (πελάτης D-One, email 15/12/2026· ιδιοκτήτης: «βγάλε προς το παρόν το tab
	 * Προσφορά, θα το χρειαστούμε αργότερα»). Τίποτα δεν σβήνεται: με `true`
	 * ξαναγυρίζει όπως ήταν.
	 */
	public const OFFER_TAB = false;

	public static function init(): void {
		add_shortcode( 'energy_crm_app', [ __CLASS__, 'render' ] );
	}

	public static function render(): string {
		if ( ! is_user_logged_in() ) {
			return '<div class="ecrm-gate">Συνδέσου για να μπεις στο CRM.</div>';
		}

		// Form assets (also defines window.ECRMForm) + shell assets.
		ECRM_Shortcodes::enqueue_form_assets();
		wp_enqueue_style( 'ecrm-app', ECRM_URL . 'public/assets/ecrm-app.css', [ 'ecrm-form' ], ECRM_Shortcodes::asset_version( 'ecrm-app.css' ) );

		// Enqueued after the form module, and module tags execute in document
		// order, so window.ECRMForm exists before the shell asks for it. The
		// shell only reads it inside handlers anyway, with one exception: a
		// page opened straight at #new-contract calls it during startup.
		wp_enqueue_script_module( '@energy-crm/app' );
		wp_enqueue_script_module( '@energy-crm/litsa' );

		self::pwa_assets();

		global $wpdb;
		$user   = wp_get_current_user();
		$accent = class_exists( 'ECRM_Admin' ) ? (string) ECRM_Admin::get( 'accent_color' ) : '';
		$style  = $accent ? ' style="--amber:' . esc_attr( $accent ) . ';--amber-bright:' . esc_attr( $accent ) . ';"' : '';

		// Topbar org + avatar initials.
		$company = class_exists( 'ECRM_Admin' ) ? (string) ECRM_Admin::get( 'company_name' ) : '';
		// Ο Καταχωρητής συγχωνεύτηκε στον Πωλητή (Roles::matrix() v6, 25/08) --
		// δεν υπάρχει πια σαν ρόλος, οπότε δεν χρειάζεται πια κλάδος εδώ.
		$role_label = 'ΣΥΝΕΡΓΑΤΗΣ';
		if ( in_array( 'ecrm_seller', (array) $user->roles, true ) ) { $role_label = 'ΠΩΛΗΤΗΣ'; }
		elseif ( user_can( $user, 'manage_options' ) ) { $role_label = 'ADMIN'; }
		elseif ( in_array( \EnergyCRM\Access\Roles::BACKOFFICE, (array) $user->roles, true ) ) { $role_label = 'BACK OFFICE'; }

		$parts = preg_split( '/\s+/', trim( (string) $user->display_name ) );
		$initials = '';
		foreach ( array_slice( $parts, 0, 2 ) as $w ) { $initials .= mb_substr( $w, 0, 1, 'UTF-8' ); }
		$initials = mb_strtoupper( $initials ?: mb_substr( $user->display_name, 0, 1, 'UTF-8' ), 'UTF-8' );
		// (382) Η φωτογραφία προφίλ στη θέση των αρχικών, όπου υπάρχει.
		$photo_url = \EnergyCRM\Infrastructure\ProfilePhoto::url( (int) $user->ID );
		$avatar    = $photo_url !== ''
			? '<img src="' . esc_url( $photo_url ) . '" alt="">'
			: esc_html( $initials );

		// Το σήμα δίπλα στις «Εκκρεμότητες» (δικό μου scope).
		//
		// 07/09/2026: μετρούσε `status = 'pending'` -- κατάσταση που έγινε
		// **εμπόδιο** και ζει πλέον σε δικό της πίνακα. Ως τότε μετράει τα
		// presale, δηλαδή τις αιτήσεις που περιμένουν χαρτιά από τον ίδιο τον
		// συνεργάτη· είναι η πιο κοντινή «δουλειά δική σου» που υπάρχει σήμερα
		// στη στήλη `status`, και θα ξαναδείξει στα ανοιχτά εμπόδια όταν
		// υπάρχουν (commit 255).
		$pending_ct = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM " . ECRM_DB::table( 'contracts' ) . " WHERE partner_user_id = %d AND status = 'presale'",
			$user->ID
		) );
		$tasks_ct = class_exists( 'ECRM_Tasks' ) ? ECRM_Tasks::due_count( (int) $user->ID ) : 0;

		// Η εμφάνιση διαβάζεται ΕΔΩ, πριν τυπωθεί το πρώτο byte HTML, ώστε το
		// data-theme να βρίσκεται ήδη στο markup. Αν το έγραφε JS μετά το load,
		// η σελίδα θα άναβε λευκή και μετά θα σκούραινε — ορατό τρεμόπαιγμα σε
		// κάθε πλοήγηση. Το κλειδί του user meta το ξέρει ΜΟΝΟ το ThemePreference.
		$theme = \EnergyCRM\Infrastructure\ThemePreference::forUser( (int) $user->ID );

		// (353) Νέα εμφάνιση «Signature». (470) Για όλους· την παλιά τη διαλέγει μόνο ο διαχειριστής.
		// Το φύλλο της φορτώνεται μόνο όταν είναι ανοιχτή, ώστε οι άλλοι να μην
		// κατεβάζουν τίποτα παραπάνω. docs/UI-REDESIGN-WOW.html.
		$ui     = \EnergyCRM\Infrastructure\UiPreference::forUser( (int) $user->ID );
		// (379) «Μέγεθος γραμμάτων» από «Το προφίλ μου», πριν τυπωθεί το HTML.
		$font   = \EnergyCRM\Infrastructure\UserProfile::prefs( (int) $user->ID )['font'];
		$ui_try = \EnergyCRM\Infrastructure\UiPreference::mayTry( (int) $user->ID );
		if ( 'signature' === $ui ) {
			wp_enqueue_style( 'ecrm-signature', ECRM_URL . 'public/assets/ecrm-signature.css', [ 'ecrm-app' ], ECRM_Shortcodes::asset_version( 'ecrm-signature.css' ) );
		}

		// Leads with a callback due today or overdue, still open (own scope).
		$leads_due = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM " . ECRM_DB::table( 'leads' ) . "
			 WHERE partner_user_id = %d AND stage NOT IN ('won','lost')
			   AND callback_at IS NOT NULL AND callback_at <= %s",
			$user->ID, current_time( 'mysql' )
		) );

		/*
		 * Δύο ομάδες αντί για μία επίπεδη λίστα έντεκα-έως-δεκαέξι στοιχείων.
		 *
		 * Η «Καθημερινά» αντιγράφει επίτηδες το ίδιο σύνολο πέντε διαδρομών
		 * που έχει ήδη η κάτω μπάρα κινητού ($botnav πιο κάτω) — μια απόφαση
		 * που υπάρχει ήδη, όχι νέα εικασία δική μου: αν το «με το ένα χέρι
		 * στο κινητό» θεωρήθηκε αυτή η πεντάδα, το ίδιο σύνολο είναι λογικό
		 * να πρωτοστατεί και στο desktop. Ό,τι δεν είναι εκεί πάει στην
		 * «Περισσότερα» — δεν αλλάζει καμία διαδρομή, μόνο πού πέφτει το
		 * μάτι πρώτο. Οι πίνακες μένουν επίπεδοι (`$navDaily`/`$navMore`),
		 * το markup απλώς τους τυπώνει σε σειρά με μια ενδιάμεση ετικέτα.
		 */
		$navDaily = [
			[ 'view' => 'dashboard',    'label' => 'Αρχική',         'icon' => 'dashboard' ],
			[ 'view' => 'new-contract', 'label' => 'Νέα αίτηση',     'icon' => 'new' ],
			[ 'view' => 'contracts',    'label' => 'Συμβάσεις',      'icon' => 'contracts' ],
			[ 'view' => 'tasks', 'label' => 'Εργασίες', 'icon' => 'tasks', 'badge' => $tasks_ct ],
			[ 'view' => 'customers',    'label' => 'Πελάτες',        'icon' => 'customers' ],
		];
		$navMore = [
			[ 'view' => 'pending', 'label' => 'Εκκρεμότητες', 'icon' => 'pending', 'badge' => $pending_ct ],
			[ 'view' => 'documents', 'label' => 'Έγγραφα', 'icon' => 'documents' ],
			[ 'view' => 'renewals',     'label' => 'Λήξεις',         'icon' => 'renew' ],
			[ 'view' => 'network',      'label' => 'Συνεργάτες',     'icon' => 'network' ],
			[ 'view' => 'team',         'label' => 'Η ομάδα μου',    'icon' => 'team' ],
			[ 'view' => 'kb',           'label' => 'Βάση Γνώσης',     'icon' => 'book' ],
			[ 'view' => 'training',     'label' => 'Εκπαίδευση',     'icon' => 'cap' ],
			// (347) Οδηγός εγκατάστασης στο κινητό, για όλους τους ρόλους.
			[ 'view' => 'install',      'label' => 'Εφαρμογή στο κινητό', 'icon' => 'phone' ],
		];

		// The menu mirrors the capability matrix rather than guessing from the
		// role, so a change in EnergyCRM\Access\Roles is reflected here for free.
		if ( current_user_can( \EnergyCRM\Access\Capability::MANAGE_LEADS ) ) {
			array_splice( $navDaily, 2, 0, [
				// Ήταν 'Leads' — αγγλικό σε ελληνική οθόνη (κανόνας 4).
				[ 'view' => 'leads', 'label' => 'Υποψήφιοι', 'icon' => 'funnel', 'badge' => $leads_due ],
			] );
		}
		if ( current_user_can( \EnergyCRM\Access\Capability::VIEW_COMMISSIONS ) ) {
			$navMore[] = [ 'view' => 'commissions', 'label' => 'Προμήθειες', 'icon' => 'euro' ];
		}
		// (495) Ομάδες Supervisor: τις φτιάχνει και τις βλέπει μόνο ο διαχειριστής.
		if ( current_user_can( 'manage_options' ) ) {
			$navMore[] = [ 'view' => 'groups', 'label' => 'Ομάδες', 'icon' => 'team' ];
		}
		if ( current_user_can( \EnergyCRM\Access\Capability::MANAGE_TEAM ) ) {
			// Ήταν 'Ομάδα Live' — «live» έμεινε αμετάφραστο (κανόνας 4).
			$navMore[] = [ 'view' => 'teamlive', 'label' => 'Ομάδα τώρα', 'icon' => 'pulse' ];
		}
		// (338) Ήταν «Καθυστερήσεις ομάδας», μόνο για υπεύθυνους (31/08). Τώρα
		// «Κολλημένες αιτήσεις» για όλους, ο καθένας στο scope του, με τον
		// κανόνα της κάρτας «Γιατί κάθεται» (docs/UI-STUCK-LIST.html).
		$stuck_ct = count( ( new \EnergyCRM\Http\StuckController(
			\EnergyCRM\Services::scopeResolver(),
			\EnergyCRM\Services::statusDwell(),
			\EnergyCRM\Services::team()
		) )->find( \EnergyCRM\Services::scopeResolver()->forCurrentUser() ) );
		$navMore[] = [ 'view' => 'escalations', 'label' => 'Κολλημένες αιτήσεις', 'icon' => 'flag', 'badge' => $stuck_ct ];

		// (339) Αναφορές προβλημάτων. Αριθμός μόνο για τον διαχειριστή: οι νέες
		// που περιμένουν να τις δει. Οι άλλοι μαθαίνουν τις απαντήσεις στο καμπανάκι.
		$is_admin   = current_user_can( 'manage_options' );
		$tickets_ct = $is_admin ? (int) ( \EnergyCRM\Services::tickets()->counts( null )['new'] ?? 0 ) : 0;
		$navMore[]  = [
			'view'  => 'tickets',
			'label' => $is_admin || current_user_can( \EnergyCRM\Access\Capability::MANAGE_TEAM ) ? 'Αναφορές' : 'Οι αναφορές μου',
			'icon'  => 'report',
			'badge' => $tickets_ct,
		];
		if ( self::OFFER_TAB ) {
			$navMore[] = [ 'view' => 'calc', 'label' => 'Προσφορά', 'icon' => 'calc' ];
		}
		if ( current_user_can( \EnergyCRM\Access\Capability::VIEW_ANALYTICS ) ) {
			$navMore[] = [ 'view' => 'analytics', 'label' => 'Στατιστικά', 'icon' => 'analytics' ];
		}
		if ( current_user_can( \EnergyCRM\Access\Capability::IMPORT_DATA ) ) {
			$navMore[] = [ 'view' => 'import', 'label' => 'Εισαγωγή Excel', 'icon' => 'import' ];
		}


		/*
		 * (369) Η νέα εμφάνιση δείχνει όλες τις οθόνες σε πλαϊνή στήλη, σε
		 * ομάδες, αντί για πέντε πάνω και τα υπόλοιπα στο «Περισσότερα».
		 * Ίδια στοιχεία με το $navMore (ίδιοι ρόλοι), απλώς μοιρασμένα.
		 * Ό,τι δεν αναφέρεται εδώ πέφτει στην πρώτη ομάδα, να μη χαθεί.
		 * docs/UI-NAV-FRESH.html (Β), εγκρίθηκε 12/11.
		 */
		$railGroups = [
			'daily' => [ 'Καθημερινά', [ 'pending' => 'r', 'escalations' => 'a', 'calc' => 'g', 'renewals' => 'a' ] ],
			'docs'  => [ 'Πελάτες και έγγραφα', [ 'documents' => 'n', 'import' => 'b', 'tickets' => 'v' ] ],
			'team'  => [ 'Ομάδα', [ 'teamlive' => 'g', 'network' => 'g', 'team' => 'g', 'groups' => 'v', 'commissions' => 'a', 'analytics' => 'b' ] ],
			'help'  => [ 'Βοήθεια', [ 'kb' => 'v', 'training' => 'g', 'install' => 'n' ] ],
		];
		$railTop  = [ 'dashboard' => 'g', 'leads' => 'a', 'contracts' => 'n', 'tasks' => 'b', 'customers' => 'v' ];
		$railRows = [];
		$placed   = [];
		foreach ( $railGroups as $key => $grp ) {
			$railRows[ $key ] = [];
			foreach ( $grp[1] as $view => $tone ) {
				foreach ( $navMore as $item ) {
					if ( $item['view'] === $view ) {
						$railRows[ $key ][] = [ $item, $tone ];
						$placed[ $view ]    = true;
					}
				}
			}
		}
		foreach ( $navMore as $item ) {
			if ( ! isset( $placed[ $item['view'] ] ) ) {
				$railRows['daily'][] = [ $item, 'n' ];
			}
		}

		ob_start();
		?>
		<?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $style is a whole attribute fragment, ' style="…"', whose only variable part went through esc_attr() where it was built. Escaping it here would escape the attribute syntax itself. ?>
		<div class="ecrm ecrm-app" id="ecrm-app" lang="el" data-view="dashboard" data-collapsed="0" data-theme="<?php echo esc_attr( $theme ); ?>" data-ui="<?php echo esc_attr( $ui ); ?>" data-fs="<?php echo esc_attr( $font ); ?>"<?php echo $style; ?>>

			<div class="ecrm-backdrop" data-mobnav-close></div>

			<aside class="ecrm-sidebar">
				<div class="ecrm-brand">
					<?php // (410) Το σύμβολο: κεραυνός σε μαύρο πλακίδιο. docs/UI-LOGO.html. ?>
					<span class="ecrm-brand__mark" aria-hidden="true"><svg viewBox="0 0 64 64" focusable="false"><defs><radialGradient id="ecrm-mark-tile" cx="0.3" cy="0.15" r="1.05"><stop offset="0" stop-color="#2c2e29"/><stop offset="0.6" stop-color="#141512"/><stop offset="1" stop-color="#090a08"/></radialGradient></defs><rect width="64" height="64" rx="15" fill="url(#ecrm-mark-tile)"/><rect x="0.6" y="0.6" width="62.8" height="62.8" rx="14.4" fill="none" stroke="#ffffff" stroke-opacity="0.2" stroke-width="1.2"/><path d="M35.5 12 L21.5 34.5 H31.5 L28.5 52 L42.5 29 H32.5 Z" fill="#16c217" fill-opacity="0.2" stroke="#16c217" stroke-width="3.8" stroke-linejoin="round"/></svg></span>
					<span class="ecrm-brand__txt">Energy <strong>CRM</strong></span>
					<?php // (396g) Στο κινητό το ίδιο κουμπί γίνεται ✕ και κλείνει το συρτάρι (ecrm-app.js). ?>
					<button type="button" class="ecrm-collapse" data-collapse aria-label="Σύμπτυξη μενού"><span class="ecrm-collapse__menu"><?php echo self::icon( 'menu' ); // phpcs:ignore ?></span><span class="ecrm-collapse__x"><?php echo self::icon( 'close' ); // phpcs:ignore ?></span></button>
				</div>
				<?php if ( 'signature' === $ui ) : ?>
				<nav class="ecrm-nav sig-rail" aria-label="Κύρια πλοήγηση">
					<button type="button" class="ecrm-nav__item sig-rail__new" data-go="new-contract" title="Νέα αίτηση"><span class="ecrm-nav__icon"><?php echo self::icon( 'new' ); // phpcs:ignore ?></span><span class="ecrm-nav__txt">Νέα αίτηση</span></button>
					<?php foreach ( $navDaily as $item ) :
						if ( 'new-contract' === $item['view'] ) { continue; }
						echo self::rail_item( $item, $railTop[ $item['view'] ] ?? 'n' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside rail_item().
					endforeach; ?>
					<?php foreach ( $railRows as $key => $rows ) :
						if ( ! $rows ) { continue; }
						?>
						<div class="sig-rail__grp" data-rail-grp="<?php echo esc_attr( $key ); ?>">
							<button type="button" class="sig-rail__gh" data-rail-toggle aria-expanded="true"><span><?php echo esc_html( $railGroups[ $key ][0] ); ?></span><span class="sig-rail__chev" aria-hidden="true"><?php echo self::icon( 'chevron-down' ); // phpcs:ignore ?></span></button>
							<?php foreach ( $rows as $row ) {
								echo self::rail_item( $row[0], $row[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside rail_item().
							} ?>
						</div>
					<?php endforeach; ?>
				</nav>
				<?php else : ?>
				<nav class="ecrm-nav">
					<div class="ecrm-nav__label">Καθημερινά</div>
					<?php foreach ( $navDaily as $item ) :
						$go = $item['go'] ?? $item['view'];
						$badge = $item['badge'] ?? 0;
						?>
						<button type="button" class="ecrm-nav__item<?php echo $go === 'dashboard' ? ' is-active' : ''; ?>" data-go="<?php echo esc_attr( $go ); ?>" title="<?php echo esc_attr( $item['label'] ); ?>">
							<span class="ecrm-nav__icon"><?php echo self::icon( $item['icon'] ); // phpcs:ignore ?><?php if ( $badge > 0 ) : ?><span class="ecrm-nav__badge"><?php echo (int) $badge; ?></span><?php endif; ?></span>
							<span class="ecrm-nav__txt"><?php echo esc_html( $item['label'] ); ?></span>
						</button>
					<?php endforeach; ?>
					<?php
					/*
					 * Το «Περισσότερα» ξεκινά ΔΙΠΛΩΜΕΝΟ (πρόταση #2 του χαμηλής-
					 * εξοικείωσης πάσου, docs/UI-NAV-MORE-COLLAPSE.html, εγκρίθηκε
					 * 23/08) — ίδιο πνεύμα με την κάτω μπάρα κινητού: 5 βασικές
					 * διαδρομές μπροστά, τα υπόλοιπα πίσω από ένα κλικ. Ανοίγει
					 * μόνο του στο ΠΡΩΤΟ login κάποιου (καμία διαδρομή δεν χάνεται
					 * αναξήτητα), μετά θυμάται με localStorage — δες ecrm-app.js. */
					//
					// (346b) Χωρίς σήμα-άθροισμα στο ίδιο το «Περισσότερα»: απόφαση
					// ιδιοκτήτη 02/11. Κάθε γραμμή από κάτω κρατά το δικό της σήμα.
					?>
					<button type="button" class="ecrm-nav__more-toggle" data-nav-more-toggle aria-expanded="false">
						<span>Περισσότερα</span>
						<span class="ecrm-nav__more-chev" aria-hidden="true"><?php echo self::icon( 'chevron-down' ); // phpcs:ignore ?></span>
					</button>
					<div class="ecrm-nav__more-body" data-nav-more-body>
						<?php foreach ( $navMore as $item ) :
							$go = $item['go'] ?? $item['view'];
							$badge = $item['badge'] ?? 0;
							?>
							<button type="button" class="ecrm-nav__item" data-go="<?php echo esc_attr( $go ); ?>" title="<?php echo esc_attr( $item['label'] ); ?>">
								<span class="ecrm-nav__icon"><?php echo self::icon( $item['icon'] ); // phpcs:ignore ?><?php if ( $badge > 0 ) : ?><span class="ecrm-nav__badge"><?php echo (int) $badge; ?></span><?php endif; ?></span>
								<span class="ecrm-nav__txt"><?php echo esc_html( $item['label'] ); ?></span>
							</button>
						<?php endforeach; ?>
					</div>
				</nav>
				<?php endif; ?>
				<div class="ecrm-sidebar__foot">
					<?php
					/*
					 * Ο διακόπτης εμφάνισης ΕΦΥΓΕ από εδώ (23/08, ιδιοκτήτης): «αφού
					 * πήγε πάνω, πρέπει να φύγει από το πλάι» — μετακόμισε ολόκληρος
					 * στο topbar (`.ecrm-themesw`, πάνω στο `<header>`), ορατός και σε
					 * desktop και σε mobile πλέον, βλ. CHANGELOG. Δεν μένει διπλό
					 * σημείο ελέγχου.
					 */
					?>
					<?php
					/*
					 * (312) Στο κινητό ο διακόπτης του topbar κρύβεται για να χωρέσει
					 * ο AlfrAId· η εναλλαγή εμφάνισης ζει εδώ, μόνο σε κινητό. Ίδιο
					 * data-theme-toggle, το πιάνει το querySelectorAll του ecrm-app.js.
					 */
					?>
					<button type="button" class="ecrm-nav__item ecrm-nav__theme" data-theme-toggle>
						<span class="ecrm-nav__icon"><?php echo self::icon( 'moon' ); // phpcs:ignore ?></span>
						<span class="ecrm-nav__txt">Φωτεινή / σκούρα εμφάνιση</span>
					</button>
					<?php if ( $ui_try ) : ?>
					<button type="button" class="ecrm-nav__item ecrm-nav__ui" data-ui-toggle data-next="<?php echo esc_attr( 'signature' === $ui ? 'classic' : 'signature' ); ?>">
						<span class="ecrm-nav__icon"><?php echo self::icon( 'spark' ); // phpcs:ignore ?></span>
						<span class="ecrm-nav__txt"><?php echo esc_html( 'signature' === $ui ? 'Παλιά εμφάνιση' : 'Νέα εμφάνιση' ); ?></span>
					</button>
					<?php endif; ?>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a class="ecrm-nav__item" href="<?php echo esc_url( admin_url( 'admin.php?page=energy-crm' ) ); ?>" title="Ρυθμίσεις (WP Admin)">
						<span class="ecrm-nav__icon"><?php echo self::icon( 'gear' ); // phpcs:ignore ?></span>
						<span class="ecrm-nav__txt">Ρυθμίσεις</span>
					</a>
					<?php endif; ?>
					<a class="ecrm-nav__item" href="<?php echo esc_url( wp_logout_url() ); ?>" title="Έξοδος">
						<span class="ecrm-nav__icon"><?php echo self::icon( 'logout' ); // phpcs:ignore ?></span>
						<span class="ecrm-nav__txt">Έξοδος</span>
					</a>
				</div>
			</aside>

			<main class="ecrm-main">
				<?php
				/*
				 * Offline banner (docs/OFFLINE-MODEL.md §2Β, commit Β) — άδειο
				 * markup εδώ, η ecrm-app.js αποφασίζει πότε φαίνεται
				 * (`navigator.onLine` + events `online`/`offline`). Ζει ΜΕΣΑ στο
				 * `.ecrm-main`, πριν το topbar, ώστε να το σπρώχνει προς τα κάτω
				 * σε κανονική ροή αντί για `position: fixed` πάνω από αυτό --
				 * απλούστερο από το να συγχρονίζονται δύο sticky στοιχεία με
				 * μεταβλητό ύψος. Σκόπιμα ΔΕΝ είναι sticky: σε scroll χάνεται
				 * μαζί με το περιεχόμενο, όπως και το topbar παραμένει κολλημένο
				 * -- αποδεκτός συμβιβασμός για πρώτη γραφή, όχι ξεχασμένο bug.
				 */
				?>
				<div class="ecrm-offline" id="ecrm-offline" role="status" aria-live="polite" hidden>
					Εκτός σύνδεσης — ό,τι κάνεις τώρα μπαίνει σε ουρά και θα σταλεί μόλις γυρίσει η σύνδεση.
				</div>
				<?php
				/*
				 * (347) Υπενθύμιση «Βάλε το CRM στην αρχική οθόνη» -- άδειο markup,
				 * η ecrm-view-install.js αποφασίζει αν φαίνεται (μόνο κινητό, μόνο
				 * όταν δεν τρέχει ήδη ως εφαρμογή, όχι αν έγινε «×» τις τελευταίες
				 * 30 μέρες). Το CSS το δείχνει μόνο στην Αρχική.
				 */
				?>
				<div class="ecrm-install" data-install-banner hidden>
					<div class="ecrm-install__txt"><b>Βάλε το CRM στην αρχική οθόνη</b>Ανοίγει σαν εφαρμογή, πιο γρήγορα.</div>
					<button type="button" class="ecrm-btn ecrm-btn--primary ecrm-btn--sm" data-go="install">Πώς</button>
					<button type="button" class="ecrm-install__x" data-install-dismiss aria-label="Κλείσιμο">&times;</button>
				</div>
				<?php
				/*
				 * Η ουρά εκτός σύνδεσης (260, docs/OFFLINE-MODEL.md §2Δ).
				 *
				 * Ξεχωριστή λωρίδα από το banner από πάνω, και όχι δεύτερο
				 * μήνυμα μέσα σε εκείνο: λένε διαφορετικά πράγματα και
				 * εμφανίζονται σε διαφορετικές στιγμές. Το πρώτο είναι «δεν
				 * έχεις δίκτυο τώρα». Αυτό είναι «κάτι δικό σου δεν έχει
				 * φύγει ακόμα» -- και μένει ορατό ΚΑΙ όταν η σύνδεση έχει
				 * επανέλθει, όσο υπάρχει έστω μία αίτηση σε αναμονή. Ακριβώς
				 * τότε χρειάζεται περισσότερο: ο συνεργάτης βλέπει «online»
				 * και θα υπέθετε ότι όλα στάλθηκαν.
				 */
				?>
				<?php
				/*
				 * Το πάνελ από κάτω (Επίπεδο Ε, μακέτα docs/UI-QUEUE-PANEL.html,
				 * εγκεκριμένη 09/09) -- ίδιο σχήμα με το .ecrm-bellpanel του
				 * καμπανακιού ειδοποιήσεων, όχι νέο component. Η λωρίδα γίνεται
				 * κλικαριστή (data-queue-toggle) εκτός από το ρητό κουμπί
				 * «Στείλε τώρα», που σταματά τη διάδοση για να μην ανοιγοκλείνει
				 * το πάνελ κάθε φορά που πατιέται.
				 */
				?>
				<div class="ecrm-queuewrap" id="ecrm-queue" hidden>
					<div class="ecrm-queuebar" role="status" aria-live="polite">
						<button type="button" class="ecrm-queuebar__toggle" data-queue-toggle aria-expanded="false">
							<span data-queue-text></span>
						</button>
						<button type="button" class="ecrm-queuebar__btn" data-queue-retry>Στείλε τώρα</button>
					</div>
					<div class="ecrm-queuepanel" data-queue-panel hidden>
						<div class="ecrm-queuepanel__head">
							<b>Ουρά εκτός σύνδεσης</b>
							<span data-queue-panel-count></span>
						</div>
						<div class="ecrm-queuepanel__list" data-queue-panel-list></div>
					</div>
				</div>
				<header class="ecrm-topbar">
					<button type="button" class="ecrm-burger" data-mobnav-toggle aria-label="Μενού"><?php echo self::icon( 'menu' ); // phpcs:ignore ?></button>
					<span class="ecrm-topbar__brand">Energy <strong>CRM</strong></span>
					<div class="ecrm-topbar__hello">Καλώς ήρθες, <strong><?php echo esc_html( $user->display_name ); ?></strong></div>
					<div class="ecrm-gsearch">
						<input type="search" data-gsearch placeholder="Αναζήτηση σύμβασης ή πελάτη — ΑΦΜ, όνομα, ΗΚΑΣΠ, κωδικός…" autocomplete="off">
						<div class="ecrm-gsearch__results" data-gsearch-results hidden></div>
					</div>
					<div class="ecrm-topbar__right">
						<?php
						/*
						 * Δεύτερο σημείο εναλλαγής εμφάνισης — ρητό αίτημα ιδιοκτήτη
						 * (23/08): «στο πάνω desktop, σαν κουμπί on/off», γιατί το
						 * υπάρχον στο footer του μενού μοιάζει με απλή γραμμή κειμένου
						 * και δεν ξεχωρίζει σαν διακόπτης. Το ίδιο attribute
						 * `data-theme-toggle` σε ΔΥΟ στοιχεία — το ecrm-app.js πλέον
						 * τα πιάνει και τα δύο με querySelectorAll, ό,τι πατηθεί
						 * ενημερώνει άμεσα και τα δύο (ίδιο data-theme στο .ecrm). */
						?>
						<button type="button" class="ecrm-themesw" data-theme-toggle role="switch" aria-checked="<?php echo 'dark' === $theme ? 'true' : 'false'; ?>" aria-label="Σκούρα εμφάνιση" title="Εναλλαγή ανοιχτής/σκούρας εμφάνισης">
							<span class="ecrm-themesw__ico ecrm-themesw__ico--sun"><?php echo self::icon( 'sun' ); // phpcs:ignore ?></span>
							<span class="ecrm-themesw__ico ecrm-themesw__ico--moon"><?php echo self::icon( 'moon' ); // phpcs:ignore ?></span>
							<span class="ecrm-themesw__knob"></span>
						</button>
						<span class="ecrm-live"><span class="ecrm-live__dot"></span> Live</span>
						<?php
						/*
						 * (312) Ο βοηθός (AIde, πρώην AlfrAId) στην πάνω μπάρα, μόνο σε κινητό: το στρογγυλό
						 * κουμπί που αιωρούνταν κάτω δεξιά κάλυπτε κουμπιά και πεδία.
						 * Ανοίγει το ίδιο πάνελ (ecrm-litsa.js, data-litsa-open).
						 * Μακέτα: εγκρίθηκε από τον ιδιοκτήτη 14/10.
						 */
						?>
						<button type="button" class="ecrm-topai" data-litsa-open aria-label="Άνοιγμα βοηθού AIde" title="AIde"><?php echo self::aide_icon(); // phpcs:ignore ?></button>
						<?php
						/*
						 * (339) Αναφορά προβλήματος από όποια οθόνη (ecrm-tickets.js,
						 * data-report-open). docs/UI-TICKETS.html, εγκρίθηκε 30/10.
						 */
						?>
						<button type="button" class="ecrm-bell" data-report-open aria-label="Αναφορά προβλήματος" title="Αναφορά προβλήματος (Ctrl+Shift+B)"><?php echo self::icon( 'report' ); // phpcs:ignore ?></button>
						<div class="ecrm-bellwrap">
							<button type="button" class="ecrm-bell" data-bell aria-label="Ειδοποιήσεις">
								<?php echo self::icon( 'bell' ); // phpcs:ignore ?>
								<span class="ecrm-bell__badge" data-bell-badge hidden>0</span>
							</button>
							<div class="ecrm-bellpanel" data-bellpanel hidden></div>
						</div>
						<?php if ( $company ) : ?>
						<div class="ecrm-org"><strong><?php echo esc_html( $company ); ?></strong><span><?php echo esc_html( $role_label ); ?></span></div>
						<?php endif; ?>
						<?php
						/*
						 * (379) Το avatar ανοίγει το μενού του χρήστη: «Το προφίλ μου»,
						 * εμφάνιση, ο σύνδεσμός του, έξοδος. docs/UI-PROFILE.html.
						 */
						?>
						<div class="ecrm-mewrap">
							<button type="button" class="ecrm-avatar" data-me-toggle data-me-av data-initials="<?php echo esc_attr( $initials ); ?>" aria-haspopup="true" aria-expanded="false" title="<?php echo esc_attr( $user->display_name ); ?>"><?php echo $avatar; // phpcs:ignore -- esc_url/esc_html πιο πάνω. ?></button>
							<div class="ecrm-memenu" data-me-menu hidden>
								<div class="ecrm-memenu__who"><span class="ecrm-avatar" data-me-av data-initials="<?php echo esc_attr( $initials ); ?>" aria-hidden="true"><?php echo $avatar; // phpcs:ignore -- esc_url/esc_html πιο πάνω. ?></span><span><b><?php echo esc_html( $user->display_name ); ?></b><small><?php echo esc_html( $user->user_email ); ?></small></span></div>
								<button type="button" class="ecrm-memenu__i" data-me-go="profile">Το προφίλ μου</button>
								<button type="button" class="ecrm-memenu__i" data-me-go="profile/notifications">Ειδοποιήσεις</button>
								<button type="button" class="ecrm-memenu__i" data-me-go="profile/work">Ο σύνδεσμός μου</button>
								<a class="ecrm-memenu__i is-out" href="<?php echo esc_url( wp_logout_url() ); ?>">Έξοδος</a>
							</div>
						</div>
					</div>
				</header>

				<div class="ecrm-content">
					<?php
					// (495) Ο Supervisor βλέπει σε ποια ομάδα δουλεύει (μόνο νέα εμφάνιση).
					$sup_groups = 'signature' === $ui && in_array( \EnergyCRM\Access\Roles::SUPERVISOR, (array) $user->roles, true )
						? \EnergyCRM\Domain\Team\Groups::ledBy( \EnergyCRM\Services::groups()->all(), (int) $user->ID )
						: null;
					if ( null !== $sup_groups ) :
						$sup_count = count( \EnergyCRM\Domain\Team\Groups::visibleTo( \EnergyCRM\Services::groups()->all(), (int) $user->ID ) ) - 1;
						?>
					<div class="sig-groupbar">
						<?php if ( $sup_groups ) : ?>
							<?php foreach ( $sup_groups as $sg ) : ?>
								<span class="sig-groupbar__pill">Ομάδα: <?php echo esc_html( $sg['name'] ); ?></span>
							<?php endforeach; ?>
							<span>Βλέπετε μόνο τις αιτήσεις των <?php echo (int) $sup_count; ?> μελών της ομάδας σας.</span>
						<?php else : ?>
							<span>Δεν σας έχει οριστεί ομάδα ακόμα· βλέπετε μόνο τις δικές σας αιτήσεις.</span>
						<?php endif; ?>
					</div>
					<?php endif; ?>
					<!-- Dashboard -->
					<section class="ecrm-view is-active" data-view="dashboard">
						<div class="ecrm-loading">Φόρτωση…</div>
					</section>

					<!-- New contract (shared form partial) -->
					<section class="ecrm-view" data-view="new-contract">
						<?php if ( 'signature' === $ui ) : ?>
						<?php // (353g) Λειτουργία εστίασης: χωρίς μενού, ✕ για έξοδο. docs/UI-REDESIGN-NEW-SKELETON.html ?>
						<div class="sig-focus"><button type="button" class="sig-focus__x" data-go="dashboard" aria-label="Έξοδος από την αίτηση">✕</button></div>
						<?php // (488) Κινητό: αντί για την κάτω μπάρα, «‹ · Βήμα Ν από 4 · Επόμενο ›». Γεμίζει το ecrm-form.js paintFoot(). ?>
						<div class="sig-wbar" data-sig-wbar>
							<button type="button" class="sig-wbar__back" data-sig-wbar-back aria-label="Πίσω"><svg class="ecrm-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></button>
							<span class="sig-wbar__step" data-sig-wbar-step></span>
							<button type="button" class="sig-wbar__next" data-sig-wbar-next><span data-sig-wbar-label>Επόμενο</span> <svg class="ecrm-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg></button>
						</div>
						<?php endif; ?>
						<?php echo ECRM_Shortcodes::form_inner_html(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					</section>

					<!-- Contracts list -->
					<section class="ecrm-view" data-view="contracts">
						<div class="ecrm-loading">Φόρτωση…</div>
					</section>

					<!-- Contract detail -->
					<section class="ecrm-view" data-view="contract-detail">
						<div class="ecrm-loading">Φόρτωση…</div>
					</section>

					<!-- Network -->
					<section class="ecrm-view" data-view="network"><div class="ecrm-loading">Φόρτωση…</div></section>

					<!-- Team -->
					<section class="ecrm-view" data-view="team"><div class="ecrm-loading">Φόρτωση…</div></section>
					<?php // Καρτέλα ενός μέλους. Όπως το contract-detail, δεν είναι
					// στοιχείο του μενού: ανοίγει από τη λίστα της ομάδας και
					// γυρίζει πίσω σε αυτήν, οπότε δεν έχει δικό του κουμπί. ?>
					<section class="ecrm-view" data-view="partner"></section>

					<!-- Import provider Excel -->
					<section class="ecrm-view" data-view="import"></section>

					<!-- Εκκρεμότητες -->
					<section class="ecrm-view" data-view="pending"><div class="ecrm-loading">Φόρτωση…</div></section>

					<!-- Έγγραφα -->
					<section class="ecrm-view" data-view="documents"><div class="ecrm-loading">Φόρτωση…</div></section>

					<!-- Εργασίες -->
					<section class="ecrm-view" data-view="tasks"><div class="ecrm-loading">Φόρτωση…</div></section>

					<!-- Customers -->
					<section class="ecrm-view" data-view="customers"><div class="ecrm-loading">Φόρτωση…</div></section>
					<?php // Καρτέλα ενός πελάτη (247). Οπως το partner/contract-detail,
					// δεν είναι στοιχείο του μενού: ανοίγει από τη λίστα «Πελάτες»
					// και γυρίζει πίσω σε αυτήν. ?>
					<section class="ecrm-view" data-view="customer-detail"></section>

					<!-- Λήξεις -->
					<section class="ecrm-view" data-view="renewals"><div class="ecrm-loading">Φόρτωση…</div></section>

					<!-- Commissions -->
					<section class="ecrm-view" data-view="commissions"><div class="ecrm-loading">Φόρτωση…</div></section>

					<!-- Analytics (managers) -->
					<section class="ecrm-view" data-view="analytics"><div class="ecrm-loading">Φόρτωση…</div></section>
					<section class="ecrm-view" data-view="teamlive"><div class="ecrm-loading">Φόρτωση…</div></section>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<?php // (495) Ομάδες Supervisor -- ecrm-view-groups.js. ?>
					<section class="ecrm-view" data-view="groups"><div class="ecrm-loading">Φόρτωση…</div></section>
					<?php endif; ?>
					<section class="ecrm-view" data-view="escalations"><div class="ecrm-loading">Φόρτωση…</div></section>
					<section class="ecrm-view" data-view="tickets"><div class="ecrm-loading">Φόρτωση…</div></section>

					<!-- Προσφορά / Calculator -->
					<?php if ( self::OFFER_TAB ) : ?>
					<section class="ecrm-view" data-view="calc"><div class="ecrm-loading">Φόρτωση…</div></section>
					<?php endif; ?>

					<!-- Βάση Γνώσης -->
					<section class="ecrm-view" data-view="kb"><div class="ecrm-loading">Φόρτωση…</div></section>
					<?php // (379) «Το προφίλ μου» -- ecrm-view-profile.js. ?>
					<section class="ecrm-view" data-view="profile"><div class="ecrm-loading">Φόρτωση…</div></section>

					<!-- Εκπαίδευση -->
					<section class="ecrm-view" data-view="training"><div class="ecrm-loading">Φόρτωση…</div></section>

					<!-- Εφαρμογή στο κινητό (347) -->
					<section class="ecrm-view" data-view="install"><div class="ecrm-loading">Φόρτωση…</div></section>

					<!-- Leads / χωνί -->
					<section class="ecrm-view" data-view="leads"><div class="ecrm-loading">Φόρτωση…</div></section>
				</div>
			</main>

			<?php
			/*
			 * Κάτω μπάρα, μόνο σε κινητό (το CSS την κρύβει από τα 768 και πάνω).
			 *
			 * Δεν χρειάζεται ούτε γραμμή JS: τα κουμπιά φοράνε την ίδια κλάση
			 * .ecrm-nav__item και το ίδιο data-go με το πλαϊνό, οπότε ο
			 * delegated handler του ecrm-app.js τα πιάνει για την πλοήγηση και
			 * η go() τους βάζει is-active μαζί με τα αντίστοιχα του πλαϊνού.
			 *
			 * Πέντε θέσεις, όχι έντεκα: η μπάρα είναι για τις διαδρομές που
			 * τρέχει κανείς με το ένα χέρι. Τα υπόλοιπα μένουν στο συρτάρι,
			 * που δεν καταργείται.
			 */
			$botnav = [
				[ 'view' => 'dashboard',    'label' => 'Αρχική',   'icon' => 'dashboard' ],
				[ 'view' => 'contracts',    'label' => 'Συμβάσεις', 'icon' => 'contracts', 'badge' => $pending_ct ],
				[ 'view' => 'new-contract', 'label' => 'Νέα αίτηση', 'icon' => 'new' ],
				[ 'view' => 'tasks',        'label' => 'Εργασίες',  'icon' => 'tasks', 'badge' => $tasks_ct ],
				[ 'view' => 'customers',    'label' => 'Πελάτες',   'icon' => 'customers' ],
			];
			?>
			<nav class="ecrm-botnav" aria-label="Κύρια πλοήγηση">
				<?php foreach ( $botnav as $item ) : ?>
					<button type="button" class="ecrm-nav__item ecrm-botnav__item<?php echo $item['view'] === 'dashboard' ? ' is-active' : ''; ?>" data-go="<?php echo esc_attr( $item['view'] ); ?>">
						<?php
						// (488) Στη νέα εμφάνιση το εικονίδιο δείχνει πόσα περιμένουν
						// (εκκρεμότητες, εργασίες) — οι ίδιοι μετρητές με το πλαϊνό.
						$badge = 'signature' === $ui ? (int) ( $item['badge'] ?? 0 ) : 0;
						?>
						<span class="ecrm-nav__icon"><?php echo self::icon( $item['icon'] ); // phpcs:ignore ?><?php if ( $badge > 0 ) : ?><span class="ecrm-nav__badge ecrm-botnav__badge"><?php echo (int) $badge; ?></span><?php endif; ?></span>
						<span class="ecrm-botnav__txt"><?php echo esc_html( $item['label'] ); ?></span>
					</button>
				<?php endforeach; ?>
			</nav>

			<!-- (320) AIde, ο βοηθός (πρώην Λίτσα / AlfrAId). Οι κλάσεις και τα
			     data-litsa-* μένουν: τα χρησιμοποιούν το ecrm-litsa.js και το
			     «Ρώτα τον AIde» της καρτέλας αίτησης. Μακέτα: docs/UI-ALFRAID.html. -->
			<div class="ecrm-litsa" id="ecrm-litsa" data-open="0">
				<button type="button" class="ecrm-litsa__fab" data-litsa-toggle aria-label="Άνοιγμα βοηθού AIde">
					<span class="ecrm-litsa__fab-ico"><?php echo self::aide_icon(); // phpcs:ignore ?></span>
				</button>
				<div class="ecrm-litsa__panel" role="dialog" aria-label="Βοηθός AIde">
					<div class="ecrm-litsa__head">
						<span class="ecrm-litsa__avatar"><?php echo self::aide_icon(); // phpcs:ignore ?></span>
						<div class="ecrm-litsa__id">
							<strong>AIde</strong>
						</div>
						<div class="ecrm-litsa__headbtns">
							<button type="button" class="ecrm-litsa__hbtn" data-litsa-clear aria-label="Διαγραφή συνομιλίας" title="Διαγραφή συνομιλίας"><svg class="ecrm-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V5a1 1 0 011-1h4a1 1 0 011 1v2M6 7l1 13a1 1 0 001 1h8a1 1 0 001-1l1-13"/></svg></button>
							<button type="button" class="ecrm-litsa__hbtn" data-litsa-toggle aria-label="Κλείσιμο" title="Κλείσιμο"><svg class="ecrm-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
						</div>
					</div>
					<div class="ecrm-litsa__body" data-litsa-body></div>
					<div class="ecrm-litsa__foot">
						<div class="ecrm-litsa__field">
							<input type="text" class="ecrm-litsa__input" data-litsa-input placeholder="Ρώτα για αιτήσεις, καταστάσεις, χαρτιά…" autocomplete="off" aria-label="Ερώτηση προς τον AIde">
							<button type="button" class="ecrm-litsa__send" data-litsa-send aria-label="Αποστολή"><svg class="ecrm-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button>
						</div>
					</div>
				</div>
			</div>

			<div class="ecrm-toast" id="ecrm-toast" aria-live="assertive"></div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Το manifest link στο <head> + η εγγραφή του service worker.
	 *
	 * Ζει ΕΔΩ και όχι μέσα στο κοινό `ECRM_Shortcodes::print_config()` -- το
	 * «εγκατέστησέ το σαν app» έχει νόημα μόνο για το `[energy_crm_app]`, όχι
	 * για το αυτόνομο `[energy_crm_new_contract]` (ο πελάτης/πωλητής που
	 * ανοίγει μόνο τη φόρμα δεν χρειάζεται εικονίδιο CRM στην αρχική οθόνη
	 * του). Το πλήρες σκεπτικό είναι στο `docs/OFFLINE-MODEL.md` §2Α.
	 *
	 * ## AUDIT 08/09: γιατί ΔΕΝ περνά από `wp_head`
	 *
	 * Πρώτη γραφή έβαζε το `<link rel="manifest">` σε `add_action('wp_head', ...)`
	 * μέσα από ΕΔΩ -- λάθος, και το έπιασε ζωντανή δοκιμή πριν το commit, όχι
	 * κάποιο test. Το `wp_head` εκτελείται ΠΡΙΝ από το `<body>` -- δηλαδή πριν
	 * καν τρέξει το ίδιο το shortcode που καλεί αυτή τη μέθοδο. Ένα
	 * `add_action('wp_head', ...)` που καταχωρείται ΜΕΣΑ σε shortcode callback
	 * φτάνει πάντα αργά: το hook έχει ήδη πυροδοτηθεί, τίποτα δεν τυπώνεται,
	 * και το manifest link απουσιάζει ολοκληρωτικά -- επιβεβαιώθηκε με πλήρη
	 * αναζήτηση στο `document.documentElement.outerHTML`, όχι μόνο σε ένα
	 * κομμάτι του `<head>`. Το `wp_footer` δουλεύει (γι' αυτό η εγγραφή SW,
	 * ίδιο μοτίβο με το `print_config()`, ΠΕΡΝΟΥΣΕ κανονικά): εκτελείται ΜΕΤΑ
	 * το `<body>`, άρα μετά και το ίδιο το shortcode.
	 *
	 * Διόρθωση: το link element φτιάχνεται και μπαίνει στο `<head>` με JS,
	 * μέσα στο ίδιο inline script του `wp_footer` που κάνει την εγγραφή SW.
	 * Δουλεύει ανεξάρτητα από τη σειρά hooks -- `document.head` υπάρχει ήδη
	 * πολύ πριν φτάσει το script στο footer -- και είναι το ίδιο μοτίβο που
	 * χρησιμοποιούν browsers/frameworks για δυναμικά manifest links.
	 */
	private static function pwa_assets(): void {
		static $done = false;

		if ( $done || ! class_exists( 'ECRM_Pwa' ) ) {
			return;
		}

		$done = true;

		add_action( 'wp_footer', static function (): void {
			$manifest_url = wp_json_encode( ECRM_Pwa::manifest_url() );
			$sw_url       = wp_json_encode( ECRM_Pwa::sw_url() );

			wp_print_inline_script_tag(
				'(function () {'
					. ' var l = document.createElement("link"); l.rel = "manifest"; l.href = ' . $manifest_url . ';'
					. ' document.head.appendChild(l);'
					. ' if ("serviceWorker" in navigator) {'
					. ' window.addEventListener("load", function () {'
					. ' navigator.serviceWorker.register(' . $sw_url . ').catch(function () {});'
					. ' }); }'
					. ' })();',
				[ 'id' => 'ecrm-pwa-register' ]
			);
		} );
	}

	/**
	 * (369) Ένα στοιχείο της πλαϊνής στήλης της νέας εμφάνισης: εικονίδιο σε
	 * χρωματιστό πλακίδιο, όνομα, και σήμα δεξιά. Ίδιο data-go με το παλιό
	 * μενού, οπότε δρομολόγηση και ενεργό στοιχείο δουλεύουν όπως πριν.
	 *
	 * @param array<string, mixed> $item Στοιχείο του $navDaily / $navMore.
	 * @param string               $tone g, a, b, v, r ή n.
	 */
	private static function rail_item( array $item, string $tone ): string {
		$go    = (string) ( $item['go'] ?? $item['view'] );
		$label = (string) $item['label'];
		$badge = (int) ( $item['badge'] ?? 0 );
		$html  = '<button type="button" class="ecrm-nav__item sig-rail__item' . ( 'dashboard' === $go ? ' is-active' : '' ) . '" data-go="' . esc_attr( $go ) . '" title="' . esc_attr( $label ) . '">';
		$html .= '<span class="ecrm-nav__icon sig-tone-' . esc_attr( $tone ) . '">' . self::icon( (string) $item['icon'] ) . '</span>';
		$html .= '<span class="ecrm-nav__txt">' . esc_html( $label ) . '</span>';
		if ( $badge > 0 ) {
			$html .= '<em class="sig-rail__badge">' . $badge . '</em>';
		}
		return $html . '</button>';
	}

	/**
	 * (320) Το σήμα του AIde: κεραυνός (ενέργεια) με σπίθα (AI). Επιλογή Β του
	 * docs/UI-AIDE-SIMA.html, εγκεκριμένη από τον ιδιοκτήτη 17/10. Αντικαθιστά
	 * το καπέλο του AlfrAId. Χωριστό από το icon() γιατί είναι γεμάτο σχήμα,
	 * όχι γραμμή· το χρώμα (currentColor) το δίνει το CSS (.ecrm-aide*).
	 */
	public static function aide_icon(): string {
		return '<svg class="ecrm-aide" viewBox="0 0 24 24" aria-hidden="true"><path d="M13.4 2.2 4.6 13.3c-.3.4 0 .9.5.9h5.6l-1.6 7.1c-.1.6.6.9 1 .5l8.8-11.1c.3-.4 0-.9-.5-.9h-5.6l1.6-7.1c.1-.6-.6-.9-1-.5z"/><path class="ecrm-aide__spark" d="M19.6 1.6l.7 1.8 1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7z"/></svg>';
	}

	/** Inline SVG icon set (stroke, currentColor). */
	public static function icon( string $name ): string {
		$p = [
			'dashboard' => '<path d="M3 13a9 9 0 0 1 18 0"/><path d="M12 13l4-3"/><circle cx="12" cy="13" r="1.4"/>',
			'new'       => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M12 12v5"/><path d="M9.5 14.5h5"/>',
			'contracts' => '<path d="M8 4H6a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2"/><rect x="8" y="2.5" width="8" height="4" rx="1.2"/><path d="M8.5 11h7"/><path d="M8.5 15h5"/>',
			'documents' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>',
			'network'   => '<circle cx="6" cy="12" r="2.4"/><circle cx="18" cy="6" r="2.4"/><circle cx="18" cy="18" r="2.4"/><path d="M8.2 10.8 15.8 7.2"/><path d="M8.2 13.2 15.8 16.8"/>',
			'pending'   => '<path d="M12 8v5"/><circle cx="12" cy="16.5" r=".4"/><path d="M10.3 3.8 2.6 17.5A2 2 0 0 0 4.3 20.5h15.4a2 2 0 0 0 1.7-3L13.7 3.8a2 2 0 0 0-3.4 0z"/>',
			'renew'     => '<path d="M3 12a9 9 0 0 1 15-6.7L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-15 6.7L3 16"/><path d="M3 21v-5h5"/>',
			'customers' => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8" cy="11" r="2"/><path d="M5 16.5a3.5 3.5 0 0 1 6 0"/><path d="M14 9h4"/><path d="M14 13h4"/>',
			'team'      => '<circle cx="9" cy="8" r="3"/><path d="M3 20a6 6 0 0 1 12 0"/><path d="M16 6.2a3 3 0 0 1 0 5.6"/><path d="M18.5 20a6 6 0 0 0-3-5.1"/>',
			'import'    => '<path d="M12 14V3"/><path d="M8 9l4 4 4-4"/><path d="M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/>',
			'euro'      => '<circle cx="12" cy="12" r="9"/><path d="M15.5 8.6a4 4 0 1 0 0 6.8"/><path d="M7.5 10.8h6"/><path d="M7.5 13.2h6"/>',
			'analytics' => '<path d="M4 20V4"/><path d="M4 20h16"/><rect x="7" y="12" width="3" height="5"/><rect x="12" y="8" width="3" height="9"/><rect x="17" y="5" width="3" height="12"/>',
			'pulse'     => '<path d="M3 12h4l2 6 4-14 2 8h6"/>',
			'flag'      => '<path d="M5 21V4"/><path d="M5 4h13l-3 4.5L18 13H5"/>',
			'report'    => '<path d="M4 4h16v12H9l-5 4z"/><path d="M12 7.5v4"/><path d="M12 14v.01"/>',
			'tasks'     => '<path d="M9 11l2 2 4-4"/><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M8 4V2.5"/><path d="M16 4V2.5"/>',
			'calc'      => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8"/><path d="M8 12h.01"/><path d="M12 12h.01"/><path d="M16 12h.01"/><path d="M8 16h.01"/><path d="M12 16h.01"/><path d="M16 16h.01"/>',
			'book'      => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
			'cap'       => '<path d="M12 4 2 9l10 5 10-5-10-5z"/><path d="M6 11.5V16c0 1.7 2.7 3 6 3s6-1.3 6-3v-4.5"/>',
			'funnel'    => '<path d="M3 4h18l-7 8v6l-4 2v-8z"/>',
			'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
			'gear'      => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
			'phone'     => '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>',
			'menu'      => '<path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/>',
			'close'     => '<path d="M6 6l12 12"/><path d="M18 6 6 18"/>',
			'bell'      => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
			'chat'      => '<path d="M21 11.5a8.5 8.5 0 0 1-12.3 7.6L3 21l1.9-5.7A8.5 8.5 0 1 1 21 11.5z"/>',
			'moon'      => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
			'sun'       => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="M4.9 4.9l1.4 1.4"/><path d="M17.7 17.7l1.4 1.4"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="M4.9 19.1l1.4-1.4"/><path d="M17.7 6.3l1.4-1.4"/>',
			'chevron-down' => '<path d="M6 9l6 6 6-6"/>',
			'spark'     => '<path d="M12 3c.6 4.6 2.4 6.4 7 7-4.6.6-6.4 2.4-7 7-.6-4.6-2.4-6.4-7-7 4.6-.6 6.4-2.4 7-7z"/>',
		];
		$d = $p[ $name ] ?? '';
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
	}

}
