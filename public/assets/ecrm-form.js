import { api, esc, rejectedNote, requestId, toast } from '@energy-crm/util';
import { enqueueContract, enqueueFiles, forget } from '@energy-crm/queue';
import { energyLabel, tint } from '@energy-crm/format';
import { openCustomerContracts } from '@energy-crm/navigate';
import { firstPages, storedForAi } from '@energy-crm/ai-docs';
import { checkPhoto } from '@energy-crm/photo-check';
import { openDialog } from '@energy-crm/dialog';

/* Energy CRM — New Contract form behaviour.
 * Exposes window.ECRMForm.init(rootEl) so it can run standalone OR inside the
 * app shell. Scoped to a root element via data-* hooks (no global ids). */
(function () {
	'use strict';

	var _editFn = null, _resetFn = null, _isDirtyFn = null, _attachFn = null, _adviceFn = null;

	// Force fresh data: never serve our API calls from cache.
	var _origFetch = window.fetch.bind(window);
	function fetch(url, opts) {
		opts = opts || {};
		var ours = false;
		try {
			var base = ECRM.rest.replace(/\/$/, '');
			if (typeof url === 'string' && url.indexOf(base) === 0) {
				ours = true;
				opts.cache = 'no-store';
				opts.headers = Object.assign({ 'Cache-Control': 'no-cache', 'Pragma': 'no-cache' }, opts.headers || {});
			}
		} catch (e) {}
		if (!ours) return _origFetch(url, opts);
		/* Ανανέωση nonce από την κεφαλίδα που ήδη στέλνει το WordPress -- δες
		 * refreshNonce() στο ecrm-util.js για το πλήρες σκεπτικό. Εδώ ΔΕΝ
		 * αντικαθίσταται το τοπικό fetch με εκείνο του util (αυτό είναι αλλαγή
		 * συμπεριφοράς και θέλει δικό της commit, βλ. σχόλιο εκεί) -- μπαίνει
		 * μόνο η ανανέωση, γιατί η αυτόνομη φόρμα [ecrm_new_contract] δεν περνά
		 * ΠΟΤΕ από το fetch του util και θα ήταν το ένα σημείο όπου το nonce δεν
		 * φρεσκάρεται ποτέ -- ακριβώς η οθόνη που μένει ανοιχτή ώρες. */
		return _origFetch(url, opts).then(function (r) {
			try {
				var fresh = r && r.headers && r.headers.get('X-WP-Nonce');
				if (fresh) { ECRM.nonce = fresh; }
			} catch (e) {}
			return r;
		});
	}
	function headers(json) {
		var h = { 'X-WP-Nonce': ECRM.nonce };
		if (json) h['Content-Type'] = 'application/json';
		return h;
	}

	function initForm(root) {
		if (!root || root.__ecrmInit) return;
		root.__ecrmInit = true;

		var state = {
			provider_id: null, program_id: null, energy_type: 'power', category: 'home',
			price_type: 'fixed', customer_type: 'individual', activation_type: null, invoice_code: null,
			contract_id: 0, customer_id: 0, extracted_json: null, files: [],
			// Το κλειδί idempotency αυτής της «πρόθεσης δημιουργίας» (Επίπεδο Γ).
			// Παράγεται μία φορά και ΔΕΝ αλλάζει σε αποτυχία: αν η αποθήκευση κοπεί
			// για λάθος ΑΦΜ και ο συνεργάτης το διορθώσει, είναι ακόμα η ίδια
			// αίτηση. Ανανεώνεται μόνο στο resetForm(), που είναι το μόνο σημείο
			// όπου αρχίζει πραγματικά καινούργια αίτηση.
			request_id: requestId(),
			// wizard: πού είμαστε, και ως πού έχει φτάσει ο agent. Το δεύτερο
			// ξεκλειδώνει τα κουμπιά της μπάρας — πίσω πάντα, μπροστά ως εκεί.
			wstep: 1, wmax: 1,
			// 3β-Γ, 04/09/2026: ποιον από τους δύο στοχεύει η αποστολή/σύνδεσμος
			// υπογραφής του Βήματος 4. Άσχετο εκτός COMBO δύο προσώπων --
			// renderSignWho() το κρατά 'mobile' και κρυφό στην πράξη.
			signatures: null, sendComms: null, sendNames: null, sendRole: 'mobile'
		};
		var programsCache = [];
		// (380) Προϋποθέσεις ανά κωδικό προγράμματος (CatalogueController).
		var programNotes = {};
		// (516) ΗΡΩΝ: κωδικός => διάρκεια σε μήνες, και κωδικός => τιμολόγια (Γ21/Γ22/Γ23).
		var programTerms = {};
		var programTariffs = {};
		var programAlso = {};
		var providersCache = [];
		var mobilePricing = {};
		// (481) ΔΕΗ Fiber: κωδικός => {label, speed, variant, offer, after} σε λεπτά (DeiFiber).
		var fiberPricing = {};
		var fiberSpeed = '500';
		var providersLoaded = false;
		var pendingProvider = null;
		// (279) η αρχική λίστα του /providers μπορεί να «φαρδύνει» προσωρινά
		// (βλ. ensureProviderVisible()) όταν ανοίγει σε επεξεργασία μια παλιά
		// αίτηση με πάροχο που ο χρήστης έχασε στο μεταξύ. Το resetForm() το
		// ξαναστενεύει, ώστε μια ΝΕΑ αίτηση να μη δείχνει ξανά αυτόν τον πάροχο.
		var providersWidened = false;
		var q = function (sel) { return root.querySelector(sel); };
		var qa = function (sel) { return root.querySelectorAll(sel); };

		/*
		 * Καμία προειδοποίηση δεν υπήρχε πριν από refresh/κλείσιμο -- ο
		 * συνεργάτης μπορούσε να χάσει ολόκληρη τη δουλειά ενός βήματος
		 * χωρίς κανένα σημάδι, αναφέρθηκε 06/09. Το `dirty` ανεβαίνει ΜΟΝΟ
		 * από πραγματικό πληκτρολόγημα/επιλογή του χρήστη (native input/
		 * change events) -- ΟΧΙ από γέμισμα πεδίων μέσω κώδικα (setField(),
		 * applyEdit(), η αυτόματη εξαγωγή AI), αφού το `.value = ...` δεν
		 * πυροδοτεί τέτοιο event από μόνο του. Κατεβαίνει μετά από κάθε
		 * επιτυχή αποθήκευση (doSave()) και σε κάθε νέο ξεκίνημα
		 * (resetForm()/applyEdit()) -- αλλιώς θα προειδοποιούσε ΚΑΙ μετά από
		 * ένα ήδη αποθηκευμένο "Προσωρινή Αποθήκευση".
		 */
		var dirty = false;
		root.addEventListener('input', function () { dirty = true; });
		root.addEventListener('change', function () { dirty = true; });
		window.addEventListener('beforeunload', function (e) {
			if (!dirty) { return; }
			e.preventDefault();
			e.returnValue = '';
		});

		function applyCustomerType() {
			var t = state.customer_type || 'individual';
			qa('[data-when]').forEach(function (el) {
				var ok = el.getAttribute('data-when').split(',').indexOf(t) !== -1;
				el.style.display = ok ? '' : 'none';
			});
			applyEnergyType();
			applyComboMobileOffer();
			// Μαζί με το είδος παροχής, ώστε κάθε σημείο που ήδη καλεί
			// applyCustomerType() (αρχικοποίηση, επεξεργασία αίτησης, reset)
			// να συγχρονίζει και τα τιμολόγια χωρίς νέα κλήση σε τρία σημεία.
			applyCategory();
			applyMobileOffer();
		}

		// The electricity half of a COMBO offer: asked for only when that offer
		// is the one chosen. Hidden rather than always-present because a supply
		// number has no business on an ordinary mobile application, and a value
		// left behind in a hidden field is a value that reaches the printed form.
		function applyMobileOffer() {
			var sel = root.querySelector('[name="mobile_offer"]');
			var offer = sel ? sel.value : '';

			qa('[data-when-offer]').forEach(function (el) {
				var ok = el.getAttribute('data-when-offer').split(',').indexOf(offer) !== -1;
				el.hidden = !ok;
				if (!ok) {
					// Τα checkbox επιστρέφουν στην ΠΡΟΕΠΙΛΟΓΗ τους αντί να
					// αδειάζουν. Το «Ίδιο πρόσωπο» είναι τσεκαρισμένο εξαρχής και
					// στέλνεται από το .checked -- ένα f.value='' θα του έσβηνε
					// μόνο το value="1" αφήνοντας το checked ανέπαφο, δηλαδή θα
					// άλλαζε τι φαίνεται χωρίς να αλλάξει τι στέλνεται.
					el.querySelectorAll('input, select, textarea').forEach(function (f) {
						if (f.type === 'checkbox') { f.checked = f.defaultChecked; return; }
						f.value = '';
					});
					el.querySelectorAll('[data-energy-same]').forEach(function (cb) { toggleEnergyPerson(cb); });
				}
			});

			updateMobilePricing();
		}

		// Η λίστα προγραμμάτων ρεύματος/αερίου του COMBO.
		//
		// Το programsCache κρατά ΟΛΩΝ των παρόχων τα προγράμματα (το /providers
		// τα στέλνει αφιλτράριστα και το renderPrograms φιλτράρει τοπικά), οπότε
		// δεν χρειάζεται δεύτερη κλήση: φιλτράρουμε εδώ για Volton. Η Volton
		// βρίσκεται από slug και όχι από id, γιατί το id διαφέρει ανά εγκατάσταση.
		//
		// Η τιμή κάθε option είναι το ΟΝΟΜΑ, όχι το id: το combo_energy_program
		// ταξιδεύει στο extra_json και τυπώνεται αυτούσιο πάνω στο έντυπο. Με id
		// θα τυπωνόταν «24». Έτσι μένουν και διαβάσιμες οι παλιές αιτήσεις, που
		// το πεδίο ήταν ελεύθερο κείμενο.
		function renderVoltonPrograms() {
			var sel = root.querySelector('[data-volton-programs]');
			if (!sel) return;

			var volton = providersCache.filter(function (p) { return p.slug === 'volton'; })[0];
			var keep = sel.value;

			sel.innerHTML = '<option value="">—</option>';
			if (!volton) return;

			programsCache.filter(function (pr) {
				return parseInt(pr.provider_id, 10) === parseInt(volton.id, 10);
			}).forEach(function (pr) {
				var o = document.createElement('option');
				o.value = pr.name;
				o.textContent = pr.name;
				sel.appendChild(o);
			});

			// Επεξεργασία αίτησης: ό,τι είχε επιλεγεί πρέπει να επιβιώσει του
			// ξαναχτισίματος. Αν το αποθηκευμένο κείμενο δεν είναι πια στη λίστα
			// (παλιά αίτηση με ελεύθερο κείμενο), το select μένει στο «—» αντί
			// να δείξει σιωπηλά λάθος πρόγραμμα.
			if (keep) sel.value = keep;
		}

		// «Ίδιο πρόσωπο με τον πελάτη κινητής»: τσεκαρισμένο σημαίνει ότι ο
		// πελάτης ενέργειας είναι ο ίδιος, και τα τέσσερα πεδία μαζεύονται.
		// Ίδιο ακριβώς σχήμα με το toggleAddr() των διευθύνσεων.
		function toggleEnergyPerson(cb) {
			// Δύο πιθανά κουτιά -- `data-energy-fields` (αίτηση Orizon: «ο
			// άλλος» είναι ο πελάτης ενέργειας) ή `data-mobile-fields`
			// (αίτηση Volton: «ο άλλος» είναι ο πελάτης κινητής). Ζουν σε
			// δύο ξεχωριστές κάρτες «2β», ποτέ ταυτόχρονα ορατές -- γι' αυτό
			// και το `closest('.ecrm-card')`. `cb` είναι το checkbox που
			// πάτησε ο χρήστης, όποιο κι αν είναι.
			var box = cb.closest('.ecrm-card').querySelector('[data-energy-fields], [data-mobile-fields]');
			if (box) box.hidden = cb.checked;
		}

		// Στοιχεία Κινητής shows the plan's price as read-only text, not an
		// editable box: MobilePlans::fillValues() always wins over whatever an
		// agent typed there, so an editable field just invited a number that
		// would never print. Runs off the same code the print pipeline reads
		// (programsCache[].code -> mobilePricing), so the screen cannot drift
		// from the paper.
		var pricingKeptFor = 0; // (429) το πρόγραμμα με το οποίο φορτώθηκε η αίτηση
		function updateMobilePricing() {
			var base = root.querySelector('[name="base_price"]');
			var offer = root.querySelector('[name="offer_price"]');
			var after = root.querySelector('[name="price_after"]');
			if (!base || !offer || !after) return;

			var program = programsCache.filter(function (p) { return parseInt(p.id, 10) === state.program_id; })[0];
			var pricing = program && program.code ? mobilePricing[program.code] : null;

			if (!pricing) {
				// (429) Πρόγραμμα χωρίς τιμοκατάλογο (π.χ. αποσυρμένο): οι τιμές
				// της αίτησης όπως αποθηκεύτηκαν μένουν. Πριν, σβήνονταν στην
				// οθόνη και η επόμενη αποθήκευση τις έσβηνε και από το έντυπο
				// (K7)· μετά το 428, σε υπογεγραμμένη, η αποθήκευση κολλούσε.
				if (pricingKeptFor && state.program_id === pricingKeptFor && base.getAttribute('data-loaded')) return;
				base.value = ''; offer.value = ''; after.value = ''; return;
			}

			var offerSel = root.querySelector('[name="mobile_offer"]');
			var combined = offerSel && (offerSel.value === 'family' || offerSel.value === 'combo');

			base.value = pricing.list;
			offer.value = combined ? pricing.offerCombined : pricing.offer;
			after.value = combined ? pricing.afterCombined : pricing.after;
		}

		// Το ιδιο ακριβως που κανει η applyMobileOffer() για την καρτα «6β»,
		// για την καρτα «6γ» (COMBO απο αιτηση Volton, Σταδιο 4, 05/09/2026).
		// ΔΕΝ ειναι η ιδια συναρτηση με αλλο selector: οι δυο καρτες ζουν
		// ΤΑΥΤΟΧΡΟΝΑ στο DOM (η μια απλως κρυμμενη) και καθε πεδιο τους εχει
		// δικο του ονομα -- κοινο ονομα θα σημαινε οτι το setField() και το
		// collect() πιανουν παντα το πρωτο στη σειρα DOM, δηλαδη λαθος καρτα.
		// Γι' αυτο και δικο της attribute (`data-when-combo-offer`).
		function applyComboMobileOffer() {
			var sel = root.querySelector('[name="combo_mobile_offer"]');
			var offer = sel ? sel.value : '';

			qa('[data-when-combo-offer]').forEach(function (el) {
				var ok = el.getAttribute('data-when-combo-offer').split(',').indexOf(offer) !== -1;
				el.hidden = !ok;
				if (!ok) {
					// Ιδιο σκεπτικο με την applyMobileOffer(): το checkbox
					// επιστρεφει στην ΠΡΟΕΠΙΛΟΓΗ του, οχι σε κενο.
					el.querySelectorAll('input, select, textarea').forEach(function (f) {
						if (f.type === 'checkbox') { f.checked = f.defaultChecked; return; }
						f.value = '';
					});
					el.querySelectorAll('[data-energy-same]').forEach(function (cb) { toggleEnergyPerson(cb); });
				}
			});
		}

		root.addEventListener('change', function (ev) {
			if (!ev.target) return;
			if (ev.target.name === 'mobile_offer') applyMobileOffer();
			if (ev.target.name === 'combo_mobile_offer') applyComboMobileOffer();
		});

		// Anything that only makes sense for one kind of supply: whole sections
		// (the mobile block asks about a line and a SIM), whole rows (Γ-tariff
		// codes are electricity), and single options (Κοινόχρηστο is a meter in
		// a stairwell; Φορητότητα only exists on a phone number).
		function applyEnergyType() {
			applyChipScope('data-when-energy', state.energy_type || 'power');
			renderFiber();
			applyComboFromVolton();
			applyCompanionAvailability();
		}

		// (334) «Πρόσθεσε και αέριο / ρεύμα» μόνο όταν ο πάροχος της αίτησης
		// έχει ενεργό πρόγραμμα της άλλης ενέργειας. Ως τώρα το κουμπί φαινόταν
		// πάντα και ο server απαντούσε 422 -- επιλογή που δεν οδηγεί πουθενά.
		// `hidden`, όχι style.display: το style.display το κρατά το
		// data-when-energy (ίδιο σκεπτικό με το applyComboFromVolton()).
		function applyCompanionAvailability() {
			var energy = state.energy_type || 'power';
			var other = energy === 'power' ? 'gas' : (energy === 'gas' ? 'power' : '');
			var pid = +state.provider_id || 0;
			var offers = !!other && pid > 0 && (programsCache || []).some(function (g) {
				return +g.provider_id === pid && g.energy_type === other;
			});
			qa('[data-act="companion"]').forEach(function (el) { el.hidden = !offers; });
		}

		// Η κάρτα «6γ» (COMBO Volton+Orizon από αίτηση ρεύματος, Στάδιο 4,
		// 05/09/2026) χρειάζεται ΔΥΟ συνθήκες μαζί -- energy_type==='power'
		// ΚΑΙ πάροχος Volton -- και το data-when-energy/applyChipScope ξέρει
		// μόνο τη μία. Δύο ανεξάρτητα scope σε ΤΟ ΙΔΙΟ στοιχείο θα
		// συγκρούονταν (όποιο τρέξει τελευταίο θα κέρδιζε το style.display,
		// αγνοώντας το άλλο) -- γι' αυτό δικό της attribute
		// (`data-when-combo-volton`) και δική της συνάρτηση, καλείται και από
		// τις δύο πλευρές της απόφασης: εδώ (αλλαγή είδους παροχής) και από
		// το refreshProviderFields() (αλλαγή παρόχου).
		function applyComboFromVolton() {
			var isVoltonPower = (state.energy_type || 'power') === 'power' && isVoltonProvider();

			// `hidden` και οχι style.display: η καρτα γεννιεται hidden στο
			// markup ωστε να μη «σκαει» για ενα καρε πριν τρεξει η JS, και ενα
			// style.display='' ΔΕΝ θα νικουσε το [hidden]{display:none} του
			// browser -- η καρτα δεν θα εμφανιζοταν ΠΟΤΕ. Κανενας αλλος
			// μηχανισμος δεν αγγιζει αυτο το στοιχειο, οποτε δεν συγκρουεται.
			qa('[data-when-combo-volton]').forEach(function (el) {
				el.hidden = !isVoltonPower;
			});

			// (483) Η ερώτηση συναίνεσης συνεργατών: κάθε αίτηση Volton (ρεύμα
			// ή αέριο). Το είδος το φιλτράρει ήδη το data-when-energy.
			var isVolton = isVoltonProvider();
			qa('[data-when-volton]').forEach(function (el) {
				el.hidden = !isVolton;
			});
		}

		function isDeiProvider() {
			var dei = providersCache.filter(function (p) { return p.slug === 'dei'; })[0];
			return !!dei && parseInt(dei.id, 10) === state.provider_id;
		}

		// (523) ΔΕΗ: εταιρεία και κοινόχρηστα τυπώνονται στο «ή της εταιρείας με
		// στοιχεία» μόνο με τύπο πελάτη «Εταιρεία». Στα κοινόχρηστα μπαίνει μόνο
		// του· στα επαγγελματικά το θυμίζει, γιατί μπορεί να είναι και ατομική.
		var autoCompany = false;
		function syncCompanyHint(categoryChanged) {
			var on = isDeiProvider() && (state.energy_type === 'power' || state.energy_type === 'gas');
			if (on && categoryChanged && state.category === 'communal' && state.customer_type === 'individual') {
				setChip('customer_type', 'company');
				autoCompany = true;
				applyCustomerType();
			} else if (categoryChanged && autoCompany && state.category === 'home') {
				// Πάτησε «Κοινόχρηστα» και γύρισε σε οικιακό: γυρίζει και ο τύπος.
				autoCompany = false;
				if (state.customer_type === 'company' && !readField('company_name')) { setChip('customer_type', 'individual'); applyCustomerType(); }
			}
			var hint = q('[data-company-hint]');
			if (hint) hint.hidden = !(on && state.category !== 'home' && state.customer_type === 'individual');
		}

		// (523) Ο τύπος που διάβασε το AI. Ποτέ από Εταιρεία/Ατομική σε Ιδιώτη: το
		// «Ιδιώτης» είναι η απάντησή του όταν αμφιβάλλει, και έσβηνε την επιλογή
		// του συνεργάτη μαζί με την επωνυμία.
		function setReadCustomerType(val) {
			if (['individual', 'sole_prop', 'company'].indexOf(val) === -1) return;
			if (val === 'individual' && state.customer_type && state.customer_type !== 'individual') return;
			setChip('customer_type', val);
			applyCustomerType();
			syncCompanyHint(false);
		}

		// (426)/(523) Ποσό εγγύησης: αριθμός, ή «μηδέν» με γράμματα.
		function isAmount(v) { return /\d/.test(v || '') || /^\s*μηδ[εέ]ν/i.test(v || ''); }

		function isVoltonProvider() {
			return providerName().toLowerCase().indexOf('volton') !== -1;
		}

		// (289) Η σειρά «Τιμολόγιο» (Γ1/Γ21/Γ22/Γ23) δεν αφορά την Protergia:
		// κανένα έντυπό της δεν έχει θέση για κωδικό τιμολογίου, και το
		// έντυπο το διαλέγει το πρόγραμμα, όχι ο κωδικός. Ίδιο κριτήριο
		// ονόματος με το template_key() του ECRM_FormFill (protergia/metlen).
		//
		// `hidden` στη σειρά, όχι style.display: το style.display το ελέγχει
		// ήδη το applyEnergyType() (data-when-energy) και όποιο έτρεχε
		// τελευταίο θα κέρδιζε. Με το [hidden] οι δύο συνθήκες ισχύουν μαζί
		// (βλ. .ecrm-row[hidden] στο ecrm-form.css).
		function isProtergiaProvider() {
			var n = providerName().toLowerCase();
			return n.indexOf('protergia') !== -1 || n.indexOf('metlen') !== -1;
		}

		function applyInvoiceCodeRow() {
			var group = root.querySelector('.ecrm-chips[data-field="invoice_code"]');
			var row = group ? group.closest('.ecrm-row') : null;
			if (!row) return;

			var off = isProtergiaProvider();
			row.hidden = off;

			if (off && state.invoice_code) {
				group.querySelectorAll('.ecrm-chip').forEach(function (c) { c.classList.remove('is-on'); });
				state.invoice_code = null;
			}
		}

		// Η κατηγορία κρύβει ό,τι δεν της ανήκει, με τον ΙΔΙΟ μηχανισμό που
		// χρησιμοποιεί από πάντα το είδος παροχής. Σήμερα αφορά μόνο τα
		// Γ-τιμολόγια (Γ1 οικιακό, Γ21-23 επαγγελματικά), αλλά ο μηχανισμός
		// είναι γενικός: ένα `data-when-category` σε οποιοδήποτε chip αρκεί.
		function applyCategory() {
			applyChipScope('data-when-category', state.category || 'home');
		}

		// Ό,τι έκανε το applyEnergyType(), για οποιοδήποτε πεδίο. Ένα δεύτερο
		// αντίγραφο της ίδιας λογικής θα ήταν ένα δεύτερο σημείο να ξεχαστεί το
		// «κρυμμένο αλλά ακόμα επιλεγμένο».
		function applyChipScope(attr, value) {
			var groups = [];

			qa('[' + attr + ']').forEach(function (el) {
				var ok = el.getAttribute(attr).split(',').indexOf(value) !== -1;
				el.style.display = ok ? '' : 'none';

				// A hidden option that stays selected is the dangerous case: it
				// is invisible and still decides which form gets printed.
				if (el.classList.contains('ecrm-chip')) {
					el.disabled = !ok;
					var group = el.closest('.ecrm-chips');
					if (group && groups.indexOf(group) === -1) groups.push(group);
				}
			});

			groups.forEach(function (group) {
				var on = group.querySelector('.ecrm-chip.is-on');
				if (on && on.style.display !== 'none') return;

				var first = Array.prototype.filter.call(
					group.querySelectorAll('.ecrm-chip'),
					function (c) { return c.style.display !== 'none'; }
				)[0];

				group.querySelectorAll('.ecrm-chip').forEach(function (c) { c.classList.remove('is-on'); });

				var field = group.getAttribute('data-field');
				if (first) {
					first.classList.add('is-on');
					state[field] = first.getAttribute('data-val');
				} else if (on) {
					// Nothing on offer at all — better empty than a leftover
					// answer nobody can see.
					state[field] = null;
				}
			});
		}

		// keepExisting is set when the extraction started on its own. The agent
		// is typing while it runs, and an answer that arrives late must not
		// overwrite what they entered in the meantime. Pressing the button is
		// an explicit "use what you found", so that path still overwrites.
		//
		// skipAiMark (270): setField() also does double duty as the plain
		// "put this value in and show it" helper for REOPENING an existing
		// application -- CUST_FIELDS/ADDR_FIELDS/extra below. Those are
		// values a human already saved, not a fresh AI guess, but without
		// this flag they got the exact same green "AI" pill as a live
		// extraction result, forever (nothing ever clears it, since the
		// agent never "touches" a field that already shows their own
		// earlier answer). Bug reported by the customer: μη σχετικά πεδία
		// (bill_cap, τα Ναι/Όχι του (268)) έδειχναν "AI" σε ΚΑΘΕ άνοιγμα
		// μιας αποθηκευμένης αίτησης, χωρίς να έχει τρέξει ποτέ εξαγωγή.
		function setField(name, val, keepExisting, skipAiMark) {
			var input = root.querySelector('.ecrm-input[name="' + name + '"]');
			if (!input || val == null || val === '') return;
			if (keepExisting && input.value.trim() !== '') return;
			input.value = val;
			var field = input.closest('.ecrm-field');
			if (field && !skipAiMark) {
				field.classList.add('is-ai');
				setTimeout(function () { field.classList.remove('is-ai'); }, 1800);
				// Το is-ai είναι η στιγμιαία αναλαμπή· αυτή μένει ώσπου ο
				// συνεργάτης αγγίξει το ίδιο πεδίο (βλ. τον 'input' listener
				// πιο κάτω) — ώστε στο Βήμα 4 να ξεχωρίζει τι γέμισε το AI
				// από ό,τι έγραψε ο ίδιος, ακόμα κι αν έχει περάσει ώρα.
				field.classList.add('ai-mark');
			}

			// Το φίλτρο του εντύπου έτρεξε όταν διαλέχτηκε ο πάροχος, δηλαδή
			// ΠΡΙΝ γεμίσει το AI. Ένα πεδίο που μόλις απέκτησε τιμή δεν
			// επιτρέπεται να μείνει κρυμμένο: θα αποθηκευόταν κάτι που ο
			// συνεργάτης δεν βλέπει πουθενά, και δεν θα μπορούσε να το
			// διορθώσει χωρίς να ψάξει πίσω από το «Περισσότερα».
			if (field && field.classList.contains('is-offform')) {
				field.classList.remove('is-offform');
				paintMoreToggles();
			}
		}

		/*
		 * Σάρωση barcode -- πρώτα η κάμερα του συστήματος διαβάζει το
		 * barcode τοπικά, δωρεάν, ακαριαία. Αν αποτύχει (browser χωρίς
		 * BarcodeDetector, ή θολό/γρατζουνισμένο barcode), η ΙΔΙΑ φωτογραφία
		 * πάει στο AI -- το ίδιο prompt που ήδη διαβάζει κάρτα SIM (backend
		 * CHANGELOG 173). Μία λήψη, δύο προσπάθειες. docs/UI-SIM-SCAN.html.
		 *
		 * Γενικό επίτηδες: `data-scan="<πεδίο>"` δουλεύει σε οποιοδήποτε
		 * κουμπί, όχι μόνο στο sim_number -- §1.13, μη κλείσεις δρόμο για
		 * αύριο (π.χ. μετρητή, αν αποδειχθεί ότι έχει barcode).
		 */
		var scanCamera = q('[data-scan-camera]');
		var scanTarget = null;

		// Ένα ICCID είναι 19-20 ψηφία και ξεκινά με 89 (πρόθεμα
		// τηλεπικοινωνιών, ITU E.118). Αυτό δεν είναι μαντεψιά -- είναι ο
		// έλεγχος σχήματος που αντικαθιστά την επιβεβαίωση που δεν έγινε
		// ακόμα (βλ. σημείωση §1.15 στο UI-SIM-SCAN.html): αν το barcode
		// αποκωδικοποιηθεί σε κάτι εκτός αυτού του σχήματος, ΔΕΝ γεμίζει το
		// πεδίο -- πέφτει σιωπηλά στο AI, με την ίδια φωτογραφία. Ό,τι δεν
		// περνά ποτέ αυτόν τον έλεγχο θα ήταν έτσι κι αλλιώς λάθος πεδίο.
		var ICCID_RE = /^89\d{17,18}$/;

		function iccidFrom(raw) {
			var digits = String(raw == null ? '' : raw).replace(/\D/g, '');
			return ICCID_RE.test(digits) ? digits : null;
		}

		/* Επιστρέφει Promise<string|null>. Ποτέ δεν απορρίπτει -- κάθε
		 * αποτυχία (χωρίς υποστήριξη, χωρίς barcode στην εικόνα, σφάλμα
		 * αποκωδικοποίησης) είναι απλώς "δεν βρέθηκε", όχι σφάλμα προς τον
		 * χρήστη. Η απόφαση για το τι γίνεται μετά ανήκει στον καλούντα. */
		function detectBarcode(file) {
			if (typeof window.BarcodeDetector === 'undefined') { return Promise.resolve(null); }

			var detector;
			try {
				// Code 128 είναι ο τυπικός τύπος barcode σε βάση κάρτας SIM.
				// Code 39 μπαίνει δίπλα του σχεδόν δωρεάν και καλύπτει
				// παλαιότερες εκτυπώσεις. Ο περιορισμός τύπων αποτρέπει να
				// διαβαστεί κατά λάθος κάποιο άσχετο barcode συσκευασίας.
				detector = new window.BarcodeDetector({ formats: ['code_128', 'code_39'] });
			} catch (e) {
				return Promise.resolve(null);
			}

			return Promise.resolve()
				.then(function () { return createImageBitmap(file); })
				.then(function (bitmap) { return detector.detect(bitmap); })
				.then(function (codes) {
					for (var i = 0; i < codes.length; i++) {
						var v = iccidFrom(codes[i].rawValue);
						if (v) { return v; }
					}
					return null;
				})
				.catch(function () { return null; });
		}

		/* Ίδιο κέλυφος με το setField(), ΞΕΧΩΡΙΣΤΗ σήμανση: 'scan-mark' αντί
		 * για 'ai-mark' -- η μπλε ετικέτα SCAN λέει "ανάγνωση μηχανής",
		 * διαφορετικό βαθμό εμπιστοσύνης από το πράσινο AI. Πάντα
		 * αντικαθιστά: το κουμπί πατήθηκε ρητά, όπως το κουμπί εξαγωγής. */
		function setFieldFromScan(name, val) {
			var input = root.querySelector('.ecrm-input[name="' + name + '"]');
			if (!input || val == null || val === '') { return; }
			input.value = val;
			var field = input.closest('.ecrm-field');
			if (field) {
				field.classList.remove('ai-mark');
				field.classList.add('is-scan');
				setTimeout(function () { field.classList.remove('is-scan'); }, 1800);
				field.classList.add('scan-mark');
				if (field.classList.contains('is-offform')) {
					field.classList.remove('is-offform');
					paintMoreToggles();
				}
			}
		}

		/* Το δίχτυ: η ΙΔΙΑ φωτογραφία στον εξαγωγέα, με το είδος sim_card. Δεν
		 * περνά από το state.files/addFiles() -- αυτό το κανάλι δεν αποθηκεύει
		 * τη φωτογραφία στην αίτηση, μόνο τη διαβάζει μία φορά και την ξεχνά,
		 * ίδια λογική με "τα ανεβάσματα δεν αγγίζουν ποτέ δίσκο" στην κορυφή
		 * του ExtractionController. */
		function scanWithAi(fieldName, file) {
			var statusEl = q('[data-ai-status]');
			if (statusEl) { statusEl.textContent = 'Ανάλυση κάρτας SIM με AI…'; }

			var fd = new FormData();
			fd.append('files[]', file);
			fd.append('kinds[]', 'sim_card');

			fetch(api('/extract'), { method: 'POST', headers: headers(false), body: fd })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (statusEl) { statusEl.textContent = ''; }
					if (!d || !d.ok || !d.data) {
						toast('Δεν διαβάστηκε ούτε το barcode ούτε το AI. Πληκτρολόγησέ το.', false);
						return;
					}
					var filled = 0;
					['sim_number', 'mobile_msisdn'].forEach(function (k) {
						if (d.data[k]) { setField(k, d.data[k], false); filled++; }
					});
					if (filled) {
						toast('Το barcode δεν διαβάστηκε -- συμπληρώθηκε με AI. Έλεγξέ το.');
					} else {
						toast('Δεν βρέθηκαν στοιχεία SIM στη φωτογραφία. Πληκτρολόγησέ το.', false);
					}
				})
				.catch(function () {
					if (statusEl) { statusEl.textContent = ''; }
					toast('Σφάλμα δικτύου στη σάρωση.', false);
				});
		}

		root.querySelectorAll('[data-scan]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				if (!scanCamera) { return; }
				scanTarget = btn.getAttribute('data-scan');
				scanCamera.click();
			});
		});

		if (scanCamera) {
			scanCamera.addEventListener('change', function () {
				var file = this.files && this.files[0];
				var field = scanTarget;
				this.value = '';
				scanTarget = null;
				if (!file || !field) { return; }

				detectBarcode(file).then(function (value) {
					if (value) { setFieldFromScan(field, value); return; }
					scanWithAi(field, file);
				});
			});
		}

		// chips
		qa('.ecrm-chips').forEach(function (group) {
			var field = group.getAttribute('data-field');
			group.addEventListener('click', function (e) {
				var btn = e.target.closest('.ecrm-chip');
				if (!btn) return;
				group.querySelectorAll('.ecrm-chip').forEach(function (b) { b.classList.remove('is-on'); });
				btn.classList.add('is-on');
				state[field] = btn.getAttribute('data-val');
				if (field === 'energy_type') { applyEnergyType(); applyMobileOffer(); }
				// Κατηγορία: πρώτα κρύβονται τα τιμολόγια που δεν της ανήκουν
				// (μπορεί να αλλάξει το state.invoice_code), και ΜΕΤΑ χτίζεται
				// η λίστα -- η ανάποδη σειρά θα την έχτιζε με το τιμολόγιο που
				// μόλις έπαψε να ισχύει.
				if (field === 'category') { applyCategory(); }
				// (516) Άλλο τιμολόγιο: ένα πρόγραμμα που δεν το δέχεται φεύγει.
				if (field === 'invoice_code' || field === 'category') dropUnfitProgram();
				if (field === 'energy_type' || field === 'category' || field === 'price_type' || field === 'invoice_code') { renderPrograms(); }
				if (field === 'energy_type' || field === 'category') refreshKbDocs();
				syncCompanyHint(field === 'category' || field === 'energy_type');
				refreshProviderFields();
				refreshGuaranteeSuggestion();
			});
		});

		// ---- provider-specific fields -----------------------------------
		// Each application asks for a different subset under its own wording.
		// The section below is filled from the provider's own PDF, so what the
		// agent reads on screen matches what is printed on the paper.
		var provFieldsCache = {};

		function providerName() {
			var b = root.querySelector('.ecrm-provider.is-on');
			return b ? (b.getAttribute('data-pname') || '').trim() : '';
		}

		// Ίδιο σκεπτικό με το programCode() ακριβώς από κάτω, αλλά όνομα αντί
		// για κωδικό -- η «Γρήγορη σύνοψη» δείχνει ό,τι διαβάζει άνθρωπος.
		function programName() {
			var pr = programsCache.filter(function (p) { return parseInt(p.id, 10) === state.program_id; })[0];
			return pr ? String(pr.name || '') : '';
		}

		// The programme's code, not the name shown in the dropdown: the server
		// picks which provider sheet to print from it, and a name is free text
		// somebody can rename in the admin without meaning to change the form.
		function programCode() {
			var pr = programsCache.filter(function (p) { return parseInt(p.id, 10) === state.program_id; })[0];
			return pr && pr.code ? String(pr.code) : '';
		}

		function refreshProviderFields() {
			applyComboFromVolton();
			applyCompanionAvailability();
			applyInvoiceCodeRow();

			var card = root.querySelector('[data-provider-fields]');
			if (!card) return;

			var name = providerName();
			if (!name) { card.hidden = true; setPrinted(null); applyTemplateFilter([]); refreshDocOverlay(null); return; }

			var qs = '?provider=' + encodeURIComponent(name) +
				'&energy=' + encodeURIComponent(state.energy_type || 'power') +
				'&customer_type=' + encodeURIComponent(state.customer_type || 'individual') +
				'&program=' + encodeURIComponent(programCode()) +
				'&activation_type=' + encodeURIComponent(state.activation_type || '') +
				// (408) ΔΕΗ: η ισχύς διαλέγει αίτηση μικρού (έως 25 kVA) ή
				// μεγάλου πελάτη. Ο κανόνας ζει στο DeiCatalogue, όχι εδώ.
				'&agreed_power=' + encodeURIComponent(fieldVal('agreed_power'));

			if (provFieldsCache[qs]) {
				paintProviderFields(card, provFieldsCache[qs]);
				applyTemplateFilter(provFieldsCache[qs].main_inputs);
				refreshDocOverlay(provFieldsCache[qs]);
				return;
			}

			fetch(api('/forms/fields') + qs, { headers: { 'X-WP-Nonce': ECRM.nonce } })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (!d || !d.ok) return;
					provFieldsCache[qs] = d;
					paintProviderFields(card, d);
					applyTemplateFilter(d.main_inputs);
					refreshDocOverlay(d);
				})
				.catch(function () { card.hidden = true; });
		}

		// Fields borrowed by the provider card, so they can be put back exactly
		// where they came from when the provider changes. Without this, switching
		// provider leaves the previous set stranded under the wrong captions.
		var borrowed = [];

		function returnBorrowedFields() {
			borrowed.forEach(function (b) {
				var label = b.el.querySelector('.ecrm-field__label');
				if (label) label.textContent = b.label;
				b.el.removeAttribute('title');
				if (b.next && b.next.parentNode === b.parent) b.parent.insertBefore(b.el, b.next);
				else b.parent.appendChild(b.el);
			});
			borrowed = [];
		}

		// ── Το φίλτρο του εντύπου ────────────────────────────────────────
		// Η φόρμα ρωτάει 85 πεδία. Το χειρότερο έντυπο τυπώνει 23, το μικρότερο
		// 5. Ό,τι δεν τυπώνεται πάει πίσω από «Περισσότερα» ανά κάρτα — ΠΟΤΕ
		// δεν φεύγει από το DOM: το collect() διαβάζει κάθε .ecrm-input με τιμή,
		// κρυμμένο ή όχι, οπότε τίποτα δεν χάνεται στην αποθήκευση.
		//
		// Πέντε κανόνες, και οι τέσσερις τελευταίοι είναι εκεί για να μη
		// κρυφτεί ποτέ κάτι που έχει σημασία:
		//
		//   1. Κενή λίστα σημαίνει «δεν ξέρω ποιο έντυπο» → δείξε τα πάντα.
		//   2. Πεδίο ΜΕ ΤΙΜΗ δεν κρύβεται ποτέ. Αν το γέμισε το AI ή ο χρήστης,
		//      το κρύψιμο θα έκρυβε δεδομένα που θα αποθηκευτούν.
		//   3. Δανεισμένο πεδίο (είναι στην ★ ενότητα) δεν κρύβεται ποτέ.
		//   4. Το φίλτρο δεν ΔΕΙΧΝΕΙ τίποτα — μόνο κρύβει. Ό,τι έχει ήδη κρύψει
		//      το data-when μένει κρυφό.
		//   5. Κάρτα με `data-no-template-filter` εξαιρείται ολόκληρη.
		var offFormActive = false;

		function fieldName(el) { return el.getAttribute('data-for') || ''; }

		function applyTemplateFilter(mainInputs) {
			var wanted = {};
			var have = mainInputs && mainInputs.length;
			(mainInputs || []).forEach(function (n) { wanted[n] = true; });

			offFormActive = !!have;

			qa('.ecrm-field[data-for]').forEach(function (f) {
				var input = f.querySelector('.ecrm-input');
				var filled = !!(input && String(input.value || '').trim());
				var borrowedNow = !!f.closest('[data-provider-fields]');
				// 5. Η καρτα της προσφορας δεν περναει ΠΟΤΕ απο το φιλτρο.
				//    Το φιλτρο απανταει «τυπωνεται αυτο το πεδιο στο εντυπο;»
				//    -- ερωτηση χωρις νοημα εδω: η επιλογη προσφορας δεν ειναι
				//    πεδιο του εντυπου, ειναι η αποφαση που κρινει ΠΟΙΑ εντυπα
				//    θα τυπωθουν (MobilePaperwork::forApplication /
				//    comboAttachmentFor). Κρυμμενη πισω απο «Περισσοτερα», ο
				//    συνεργατης δεν εβλεπε καν οτι υπαρχει προσφορα να
				//    προτεινει -- ρητο αιτημα ιδιοκτητη, 05/09/2026. Τα πεδια
				//    που ανοιγει η προσφορα εχουν ηδη καλυτερο φραχτη απο το
				//    φιλτρο: το `data-when-offer`.
				var exempt = !!f.closest('[data-no-template-filter]');
				var off = have && !wanted[fieldName(f)] && !filled && !borrowedNow && !exempt;
				f.classList.toggle('is-offform', off);
			});

			paintMoreToggles();
		}

		// Ορατότητα ΜΕΣΑ στην κάρτα, όχι στη σελίδα.
		//
		// Η πρώτη γραφή χρησιμοποιούσε offsetParent !== null, που είναι λάθος με
		// τον χειρότερο τρόπο: όταν το φίλτρο τρέξει ενώ ο χρήστης βρίσκεται σε
		// άλλη οθόνη, η .ecrm-view της φόρμας είναι display:none και ΚΑΘΕ πεδίο
		// μετριέται αόρατο — οπότε κάθε κάρτα έπαιρνε is-emptyfortemplate και η
		// φόρμα εξαφανιζόταν ολόκληρη μόλις ο χρήστης γύριζε σε αυτήν. Το
		// refreshProviderFields() τρέχει σε κάθε κλικ chip και στη φόρτωση.
		//
		// Η ερώτηση που πρέπει να απαντηθεί είναι στενότερη: «το έκρυψε το
		// data-when;» — δηλαδή υπάρχει inline display:none ΑΝΑΜΕΣΑ στο πεδίο
		// και στην κάρτα του. Ό,τι είναι πιο πάνω αφορά την πλοήγηση, όχι εμάς.
		function hiddenByWhen(field, card) {
			for (var el = field; el && el !== card; el = el.parentElement) {
				if (el.style && el.style.display === 'none') return true;
			}
			return false;
		}

		// Ένα «Περισσότερα (N)» ανά κάρτα, και η κάρτα φεύγει ολόκληρη όταν δεν
		// της μένει τίποτα ορατό. Χωρίς αυτό ο συνεργάτης βλέπει τίτλους
		// ενοτήτων πάνω από το κενό — δες CHANGELOG 2026-08-17 (7), το ίδιο
		// λάθος με την τερματική κατάσταση.
		function paintMoreToggles() {
			root.querySelectorAll('.ecrm-card').forEach(function (card) {
				var fields = card.querySelectorAll('.ecrm-field[data-for]');
				if (!fields.length) return;

				// Εξαιρεμενη καρτα: ουτε κουμπι, ουτε «αδεια για αυτο το
				// εντυπο». Βλ. applyTemplateFilter() -- κανενα πεδιο της δεν
				// γινεται ποτε is-offform, οποτε ενα «Περισσοτερα (0)» θα ηταν
				// κουμπι που δεν αποκαλυπτει τιποτα.
				if (card.hasAttribute('data-no-template-filter')) return;

				var hidden = card.querySelectorAll('.ecrm-field.is-offform').length;
				var visible = 0;
				fields.forEach(function (f) {
					if (!f.classList.contains('is-offform') && !hiddenByWhen(f, card)) visible++;
				});

				var btn = card.querySelector('[data-more]');
				if (!btn) {
					btn = document.createElement('button');
					btn.type = 'button';
					btn.className = 'ecrm-more';
					btn.setAttribute('data-more', '1');
					btn.addEventListener('click', function () {
						card.classList.toggle('is-showall');
						btn.textContent = card.classList.contains('is-showall')
							? 'Λιγότερα' : 'Περισσότερα (' + hidden + ')';
					});
					card.appendChild(btn);
				}

				btn.hidden = hidden === 0;
				if (!card.classList.contains('is-showall')) {
					btn.textContent = 'Περισσότερα (' + hidden + ')';
				}

				// Καμία ορατή γραμμή και τίποτα κρυμμένο να αποκαλυφθεί → η
				// κάρτα δεν έχει λόγο ύπαρξης σε αυτό το έντυπο.
				card.classList.toggle('is-emptyfortemplate', offFormActive && visible === 0 && hidden === 0);
			});
		}

		// (341) Τι τυπώνει το έντυπο του παρόχου, για τον «Έλεγχο πριν την
		// αποστολή»: τα πεδία της κύριας φόρμας (main_inputs) και τα έξτρα του.
		var printed = { names: [], labels: {} };
		function setPrinted(d) {
			var names = (d && d.main_inputs) ? d.main_inputs.slice() : [];
			var labels = {};
			Object.keys((d && d.fields) || {}).forEach(function (n) {
				if (names.indexOf(n) < 0) names.push(n);
				labels[n] = d.fields[n].label || '';
			});
			// (426) Το έντυπο ΔΕΗ ζητά εγγύηση: ο κανόνας ζει στο DeiCatalogue
			// (DraftExitGate), η απάντηση έρχεται με τα πεδία του εντύπου.
			printed = { names: names, labels: labels, requiresGuarantee: !!(d && d.requires_guarantee) };
		}

		function paintProviderFields(card, d) {
			setPrinted(d);
			var grid = card.querySelector('[data-provform-grid]');
			var names = Object.keys(d.fields || {});

			returnBorrowedFields();

			if (!d.template || !names.length) { card.hidden = true; return; }

			// The inputs already exist further down the form; borrow them rather
			// than creating copies, or two inputs would share a name and the save
			// would keep whichever the browser serialised last.
			grid.innerHTML = '';
			names.forEach(function (n) {
				var field = root.querySelector('[data-for="' + n + '"]');
				if (!field) return;

				var label = field.querySelector('.ecrm-field__label');
				borrowed.push({
					el: field,
					parent: field.parentNode,
					next: field.nextElementSibling,
					label: label ? label.textContent : ''
				});

				if (label) label.textContent = d.fields[n].label;
				// The provider's own wording, for when ours and theirs differ.
				if (d.fields[n].onForm) field.title = 'Στο έντυπο: ' + d.fields[n].onForm;

				grid.appendChild(field);
			});

			card.hidden = false;
		}

		// ── «Πάνω στο έντυπο» ─────────────────────────────────────────────
		// Ζητήθηκε ρητά 30/08: «να εμφανίζεται το έγγραφο της αίτησης και ο
		// υπάλληλος να συμπληρώνει κατευθείαν πάνω στην αίτηση». Το ίδιο
		// assets/forms/{template}.json+jpg που ήδη εμπιστεύεται η εκτύπωση
		// (class-ecrm-formfill.php) τοποθετεί ΖΩΝΤΑΝΑ input πάνω στην εικόνα
		// του εντύπου, αντί μόνο στο τελικό PDF.
		//
		// Καμία δεύτερη πηγή αλήθειας: τα overlay input ΔΕΝ κρατάνε δική τους
		// τιμή -- γράφουν κατευθείαν στο πραγματικό .ecrm-input και πυροδοτούν
		// το ίδιο 'input'/'change' event, οπότε dup-check, το «ai-mark» του
		// AI, η Γρήγορη σύνοψη και το collect() συνεχίζουν να δουλεύουν
		// ΑΝΑΛΛΟΙΩΤΑ, ό,τι όψη κι αν βλέπει ο συνεργάτης.
		//
		// Ρητά περιορισμένο σε Protergia για αυτόν τον πρώτο γύρο (ζητήθηκε
		// έτσι: «δεν θέλω να χαλάσει το υπάρχον») -- ο μηχανισμός θα δούλευε
		// γενικά (κάθε πάροχος έχει ήδη JSON+JPG), αλλά η ΕΜΦΑΝΙΣΗ κλειδώνεται
		// εδώ (docOverlaySupported), όχι στο backend, ώστε να ανοίγει σε
		// επόμενους παρόχους χωρίς αλλαγή στο REST.
		//
		// (317) Άνοιξε και σε Volton/Orizon, και δείχνει ΟΛΕΣ τις σελίδες που
		// έχουν πεδία, όχι μόνο την 1η. Το παρακάτω «μόνο σελίδα 1» ίσχυε ως τότε.
		//
		// Μόνο σελίδα 1 προς το παρόν, και μόνο πεδία με ΑΚΡΙΒΩΣ ένα .ecrm-input
		// από πίσω -- ένα πεδίο εντύπου όπως το «Ονοματεπώνυμο» που αντιστοιχεί
		// σε ΔΥΟ inputs (Όνομα+Επίθετο) δεν έχει ξεκάθαρο ένα κουτί να πάει,
		// οπότε μένει εκτός mockup, όχι μαντεψιά.
		var docOverlayBuilt = null; // template key που είναι ήδη χτισμένο, ή null
		var docSlots = []; // [{ input, target }]
		// (423) Τα σημεία του εντύπου με σειρά ανάγνωσης (σελίδα, ύψος, θέση),
		// για το «Επόμενο» του κινητού: [{ wrap, names, targets, label }].
		var docSpots = [];

		// (317) Ανοίγει και σε Volton και Orizon (ζητήθηκε 15/10: «είναι πολύ
		// χρήσιμο, μου λένε οι χρήστες»).
		// (423) Σε ΟΛΑ τα έντυπα (ιδιοκτήτης 19/11: «όλες οι αιτήσεις πάνω στη
		// φόρμα, όχι μόνο αυτά που έχεις κάνει»): ΔΕΗ, NRG, Enerwave, Elpedison,
		// Zenith. Οι θέσεις είναι οι ίδιες με της εκτύπωσης (ECRM_FormFill), που
		// ήδη τυπώνει σωστά σε αυτά. Έντυπο χωρίς ούτε ένα κουτί που να γράφει
		// κείμενο δεν δείχνει τον διακόπτη (refreshDocOverlay).
		function docOverlaySupported(d) {
			return !!(d && d.template && d.positions
				&& d.positions.fields && Object.keys(d.positions.fields).length && d.positions.pageSize);
		}

		// (317) Μια θέση στο template.json είναι ΕΙΤΕ ένα {page,x,y} ΕΙΤΕ λίστα
		// από αυτά, όταν το ίδιο στοιχείο τυπώνεται σε πολλά σημεία (π.χ. το
		// ονοματεπώνυμο στη σελ. 1, 10 και 11 της Orizon). Η πρώτη γραφή
		// διάβαζε το `pos.x` πάνω στη λίστα → undefined → NaN%, και το κουτί
		// κατέληγε πάνω-αριστερά. Εδώ: το ΠΡΩΤΟ σημείο κειμένου (όχι «check»
		// -- εκείνα είναι κουκκίδες επιλογής, όχι κουτιά για γράψιμο), με τη
		// μικρότερη σελίδα. Ένα κουτί ανά στοιχείο, όσες σελίδες κι αν το
		// ξανατυπώνουν: η τιμή είναι μία.
		// `when` (317): «company» / «not_company» -- ίδιος κανόνας με το
		// ECRM_FormFill::placement_applies(), ώστε το κουτί να είναι εκεί που
		// θα τυπωθεί η τιμή ΓΙΑ ΑΥΤΟΝ τον τύπο πελάτη.
		function docWhenOk(p) {
			if (!p.when) return true;
			var company = state.customer_type === 'company';
			if (p.when === 'company') return company;
			if (p.when === 'not_company') return !company;
			return false;
		}

		function docFirstSpot(pos) {
			var list = Array.isArray(pos) ? pos : [pos];
			var best = null;
			list.forEach(function (p) {
				if (!p || p.check || typeof p.x !== 'number' || typeof p.y !== 'number') return;
				if (!docWhenOk(p)) return;
				var page = parseInt(p.page, 10) || 1;
				// Ίδια σελίδα: το ψηλότερο σημείο (το κύριο τμήμα του εντύπου είναι
				// πάνω, οι επαναλήψεις -- π.χ. ΚΑΔ εγκατάστασης -- πιο κάτω).
				if (!best || page < best.page || (page === best.page && p.y < best.y)) best = { page: page, x: p.x, y: p.y };
			});
			return best;
		}

		// Κλειδιά που υπάρχουν στο template.json αλλά η εκτύπωση ΔΕΝ γεμίζει
		// (ECRM_FormFill, σχόλιο 04/09 για το «_etiketa»). Κουτί εδώ θα έλεγε
		// ψέματα: ό,τι γραφτεί δεν θα βγει στο χαρτί.
		var DOC_NOT_PRINTED = { dieuthynsi_apostolis_etiketa: 1 };

		// Μόνο πεδία όπου γράφει κανείς κείμενο. Ένα checkbox (π.χ. η
		// συναίνεση) ή ένα file πίσω από κουτί κειμένου θα έπαιρνε τιμή που
		// δεν καταλαβαίνει.
		var DOC_TEXT_TYPES = { text: 1, email: 1, tel: 1, number: 1, date: 1, search: 1, url: 1, '': 1 };
		function docWritable(t) {
			return !!(t && t.tagName === 'INPUT' && DOC_TEXT_TYPES[(t.getAttribute('type') || '').toLowerCase()]);
		}

		// ΔΙΟΡΘΩΘΗΚΕ 30/08 (screenshot ιδιοκτήτη μέσα στο πραγματικό έντυπο --
		// «να συμπληρώνονται και αυτά τα σημεία», έλειπαν Τηλέφωνο/Κινητό/
		// E-Mail επικοινωνίας, Τ.Κ/Πόλη αποστολής, Υφιστάμενος Προμηθευτής).
		//
		// Η πρώτη γραφή υπέθετε ότι το `d.fields` είναι keyed by fill key
		// (`d.fields[fillKey]`) -- λάθος. Το `ProviderFormFields::forTemplate()`
		// γυρίζει `$out[$input] = [...]`: το κλειδί είναι το όνομα του ΔΙΚΟΥ ΜΑΣ
		// input (π.χ. "contact_phone"), όχι το fill key του εντύπου
		// ("tilefono_epikoinonias") -- ίδιο σκεπτικό με το paintProviderFields
		// παραπάνω, που γι' αυτό δουλεύει σωστά ήδη (διαβάζει Object.keys(d.fields)
		// σαν ονόματα input, όχι fill keys). Κάθε είσοδος όμως κρατάει
		// `.source` = το fill key που απαντάει -- αρκεί να αντιστραφεί το
		// mapping για να βρεθεί ποιο input αντιστοιχεί σε ποιο fill key.
		//
		// Ένα fill key με ΔΥΟ inputs πίσω (π.χ. onomateponymo_epikoinonias =
		// contact_first_name + contact_last_name) σκόπιμα ΔΕΝ λύνεται εδώ --
		// ίδιος κανόνας με το column_inputs.length===1 παρακάτω, τεκμηριωμένος
		// ήδη ως v1 όριο.
		// ΕΠΕΚΤΑΘΗΚΕ 30/08 (ζητήθηκε ρητά: «βάλε και διεύθυνση αποστολής
		// λογαριασμού και διεύθυνση παροχής»): και οι δύο είναι σύνθετα πεδία
		// -- ΔΥΟ inputs πίσω από ΕΝΑ σημείο του χαρτιού (Οδός + Αριθμός), ίδιο
		// σχήμα με τη διεύθυνση κατοικίας. Αντί να μείνουν εκτός σαν πριν,
		// παίρνουν ΔΥΟ μικρά input δίπλα-δίπλα στο ΙΔΙΟ σημείο -- κάθε ένα
		// bound στο δικό του πραγματικό .ecrm-input, όχι μάντεμα/split ενός
		// string (μια οδός σαν «28ης Οκτωβρίου 55» δεν κόβεται αξιόπιστα σε
		// «δρόμος» + «αριθμός» με regex). Τρία ή περισσότερα inputs πίσω από
		// ένα fill key (π.χ. πλήρης διεύθυνση = οδός+αριθμός+πόλη+Τ.Κ) μένουν
		// εκτός v1 -- τα Τ.Κ/Πόλη ήδη καλύπτονται σαν ξεχωριστά σημεία του
		// εντύπου, οπότε δεν χάνεται τίποτα.
		function docOverlayInputNames(fillKey, d) {
			var matches = [];
			if (d.fields) {
				Object.keys(d.fields).forEach(function (name) {
					if (d.fields[name].source === fillKey) matches.push(name);
				});
			}
			if (matches.length) return matches;

			return (d.column_inputs || {})[fillKey] || [];
		}

		function docOverlayInputLabel(name, d) {
			if (d.fields && d.fields[name]) return d.fields[name].label;
			var field = root.querySelector('[data-for="' + name + '"]');
			var lbl = field && field.querySelector('.ecrm-field__label');
			return lbl ? lbl.textContent.replace(/\*$/, '').trim() : name;
		}

		function docOverlayField(fillKey, d) {
			var names = docOverlayInputNames(fillKey, d);
			if (names.length !== 1) return null;
			return root.querySelector('[data-for="' + names[0] + '"]');
		}

		function docFieldLabel(fillKey, d) {
			var names = docOverlayInputNames(fillKey, d);
			if (names.length === 1) return docOverlayInputLabel(names[0], d);
			return fillKey;
		}

		function docShowView(view) {
			var classic = root.querySelector('[data-classic-view]');
			var docSec  = root.querySelector('[data-doc-overlay]');
			if (classic) classic.hidden = (view === 'doc');
			if (docSec) docSec.hidden = (view !== 'doc');
			root.querySelectorAll('.ecrm-docsw__tab').forEach(function (t) {
				t.classList.toggle('is-on', t.getAttribute('data-docview') === view);
			});
			if (view === 'doc') { syncDocOverlayValues(); docFit(); } else { docSheetClose(); }
		}

		root.querySelectorAll('.ecrm-docsw__tab').forEach(function (tab) {
			tab.addEventListener('click', function () { docShowView(tab.getAttribute('data-docview')); });
		});

		// (484) Όλα τα φύλλα της αίτησης, όχι μόνο το πρώτο: το πρώτο έρχεται
		// στα template/positions/choices, τα επόμενα στο `sheets` (Green Pass,
		// σελ. 3-6 του ΔΕΗ Fiber, συνημμένα Orizon). Ένα στοιχείο που έχει ήδη
		// κουτί σε προηγούμενο φύλλο δεν ξαναμπαίνει: η τιμή είναι μία.
		function docSheetsOf(d) {
			var first = { template: d.template, folder: d.folder, positions: d.positions, choices: d.choices || {}, fields: d.fields || {} };
			return [first].concat((d.sheets || []).filter(function (s) {
				return s && s.positions && s.positions.fields && s.positions.pageSize;
			}));
		}

		// (484) Τα τετραγωνάκια του χαρτιού: [{ el, spec }], για να ξαναζωγραφίζονται.
		var docChecks = [];

		function docInputEl(name) { return root.querySelector('.ecrm-input[name="' + name + '"]'); }

		function docProgramCode() {
			var pr = programsCache.filter(function (p) { return parseInt(p.id, 10) === state.program_id; })[0];
			return pr && pr.code ? String(pr.code) : '';
		}

		// Είναι τσεκαρισμένο τώρα; Ίδιος κανόνας με το ECRM_FormFill::values().
		function docChoiceOn(spec) {
			if (spec.fixed) return true;
			if (spec.chip) {
				var cur = state[spec.chip] || '';
				if (spec.unless) return cur !== spec.unless;
				return (spec.values || [spec.value]).indexOf(cur) !== -1;
			}
			if (spec.program) return docProgramCode() === spec.program;
			if (spec.addr) {
				var cb = root.querySelector('[data-addr-same="' + spec.addr + '"]');
				return !!cb && cb.checked === !!spec.same;
			}
			var el = docInputEl(spec.input);
			var v = el ? String(el.value || '') : '';
			if (spec.flag) return v === spec.flag || v === 'both';
			return v === String(spec.value) || (!!spec.empty && v === '');
		}

		function docSetInput(el, v) {
			if (!el) return;
			if (el.tagName === 'SELECT' && !Array.prototype.some.call(el.options, function (o) { return o.value === v; })) return;
			el.value = v;
			el.dispatchEvent(new Event('input', { bubbles: true }));
			el.dispatchEvent(new Event('change', { bubbles: true }));
		}

		// Πάτημα σε κουτί: γράφει στο ΙΔΙΟ πεδίο της φόρμας που θα γέμιζε κι η
		// «Κλασική φόρμα». Τίποτα δεν κρατά δική του τιμή.
		function docChoiceClick(spec) {
			if (spec.fixed) return;
			var on = docChoiceOn(spec);
			if (spec.chip) {
				var want = spec.value || (spec.values || [])[0];
				if (on && !spec.unless) return;
				var chip = root.querySelector('.ecrm-chips[data-field="' + spec.chip + '"] .ecrm-chip[data-val="' + want + '"]');
				if (chip && !chip.disabled && chip.style.display !== 'none') chip.click();
			} else if (spec.program) {
				if (on) return;
				var pr = programsMatching().filter(function (p) { return String(p.code || '') === spec.program; })[0];
				var sel = q('[data-program]');
				if (pr && sel) { sel.value = String(pr.id); if (sel.onchange) sel.onchange.call(sel); }
			} else if (spec.addr) {
				var cb = root.querySelector('[data-addr-same="' + spec.addr + '"]');
				if (cb && cb.checked !== !!spec.same) cb.click();
			} else if (spec.flag) {
				var el = docInputEl(spec.input);
				var v = el ? String(el.value || '') : '';
				var email = v === 'email' || v === 'both', post = v === 'post' || v === 'both';
				if (spec.flag === 'email') email = !email; else post = !post;
				docSetInput(el, email && post ? 'both' : (email ? 'email' : (post ? 'post' : '')));
			} else {
				var t = docInputEl(spec.input);
				docSetInput(t, on && String(t ? t.value : '') === String(spec.value) ? '' : String(spec.value));
			}
			renderFiber();
			docPaintChecks();
			syncDocOverlayValues();
		}

		function docPaintChecks() {
			docChecks.forEach(function (c) {
				var on = docChoiceOn(c.spec);
				c.el.classList.toggle('is-on', on);
				c.el.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
		}

		// Αλλαγή στην «Κλασική φόρμα» (λίστα, κουμπί, διεύθυνση): τα κουτιά
		// ακολουθούν. Μετά το δικό της χειριστή, γι' αυτό σε επόμενο tick.
		['change', 'click'].forEach(function (ev) {
			root.addEventListener(ev, function () {
				if (docChecks.length) setTimeout(docPaintChecks, 0);
			});
		});

		function buildDocOverlay(d) {
			var pagesEl = root.querySelector('[data-doc-overlay] [data-docoverlay-pages]');
			var hint = root.querySelector('[data-doc-overlay] [data-docoverlay-hint]');
			if (!pagesEl) return;

			pagesEl.innerHTML = '';
			docSlots = [];
			docSpots = [];
			docChecks = [];
			docSheetClose();
			if (hint) {
				if (!hint.getAttribute('data-def')) hint.setAttribute('data-def', hint.textContent);
				hint.textContent = hint.getAttribute('data-def');
			}

			var seenInputs = {}; // ονόματα πεδίων που έχουν ήδη κουτί κειμένου
			var seenChecks = {}; // κουτιά επιλογής που έχουν ήδη μπει
			var pageNo = 0;      // αρίθμηση σελίδων συνεχόμενη σε όλα τα φύλλα

			docSheetsOf(d).forEach(function (sheet) {
				var pw = sheet.positions.pageSize.w, ph = sheet.positions.pageSize.h;
				var fields = sheet.positions.fields;
				var choices = sheet.choices || {};
				var sd = { fields: sheet.fields || {}, column_inputs: d.column_inputs };
				var boxes = {}; // σελίδα -> .ecrm-docbox, χτίζεται μόνο αν έχει πεδίο
				var placed = []; // { page, x, y, wrap, names } για τον υπολογισμό πλάτους
				var base = pageNo;
				var maxPage = 0;

				function pageBox(page) {
					if (boxes[page]) return boxes[page];
					var wrap = document.createElement('div');
					wrap.className = 'ecrm-docpage';
					var n = document.createElement('span');
					n.className = 'ecrm-docpage__n';
					n.textContent = 'Σελίδα ' + (base + page);
					// (317) Το έντυπο στήνεται ΠΑΝΤΑ σε πλάτος DOC_W και μετά
					// κλιμακώνεται ολόκληρο (docFit).
					var scale = document.createElement('div');
					scale.className = 'ecrm-docscale';
					var box = document.createElement('div');
					box.className = 'ecrm-docbox';
					box.style.width = DOC_W + 'px';
					var img = document.createElement('img');
					img.alt = 'Έντυπο αίτησης, σελίδα ' + (base + page);
					img.loading = base + page === 1 ? 'eager' : 'lazy';
					img.addEventListener('load', docFit);
					img.addEventListener('error', function () {
						wrap.hidden = true;
						var anyLeft = Array.prototype.some.call(pagesEl.children, function (c) { return !c.hidden; });
						if (!anyLeft && hint) hint.textContent = 'Δεν φόρτωσε το έντυπο — συμπλήρωσε από την «Κλασική φόρμα».';
					});
					// (284) Κάθε πάροχος έχει δικό του φάκελο· το `folder` το στέλνει ο server.
					img.src = (ECRM.formsUrl || '') + (sheet.folder ? sheet.folder + '/' : '') + sheet.template + '-' + page + '.jpg';
					box.appendChild(img);
					scale.appendChild(box);
					wrap.appendChild(n);
					wrap.appendChild(scale);
					wrap.setAttribute('data-docorder', String(base + page));
					boxes[page] = box;
					return box;
				}

				Object.keys(fields).forEach(function (fillKey) {
					(Array.isArray(fields[fillKey]) ? fields[fillKey] : [fields[fillKey]]).forEach(function (p) {
						if (p && p.page) maxPage = Math.max(maxPage, parseInt(p.page, 10) || 1);
					});

					if (DOC_NOT_PRINTED[fillKey]) return;

					// (484) Τετραγωνάκι: κουμπί πάνω σε κάθε θέση του, όσες κι αν
					// είναι (π.χ. το «Ναι» της συγκατάθεσης Ομίλου και τα τέσσερα
					// κανάλια της). Το ΙΔΙΟ στοιχείο σε δεύτερο φύλλο δεν ξαναμπαίνει.
					if (choices[fillKey]) {
						if (seenChecks[fillKey]) return;
						var spec = choices[fillKey];
						var any = false;
						(Array.isArray(fields[fillKey]) ? fields[fillKey] : [fields[fillKey]]).forEach(function (p) {
							if (!p || !p.check || typeof p.x !== 'number' || typeof p.y !== 'number' || !docWhenOk(p)) return;
							var btn = document.createElement('button');
							btn.type = 'button';
							btn.className = 'ecrm-doccheck' + (spec.fixed ? ' is-fixed' : '');
							btn.style.left = ((p.x + 1.2) / pw * 100) + '%';
							btn.style.top = ((p.y + 1.25) / ph * 100) + '%';
							btn.setAttribute('aria-label', spec.fixed ? 'Τσεκάρεται πάντα' : 'Επιλογή στο έντυπο');
							if (spec.fixed) btn.disabled = true;
							btn.addEventListener('click', function (e) { e.preventDefault(); docChoiceClick(spec); });
							pageBox(parseInt(p.page, 10) || 1).appendChild(btn);
							docChecks.push({ el: btn, spec: spec });
							any = true;
						});
						if (any) seenChecks[fillKey] = true;
						return;
					}

					var spot = docFirstSpot(fields[fillKey]);
					if (!spot) return;

					var names = docOverlayInputNames(fillKey, sd);
					// (317) Ως 4 κουτιά δίπλα-δίπλα: μια ολόκληρη διεύθυνση σε μία
					// γραμμή του χαρτιού δεν έχει άλλο σημείο να γραφτεί.
					if (!names.length || names.length > 4) return;
					var key = names.join('|');
					if (seenInputs[key]) return;

					var targets = names.map(function (n) {
						var field = root.querySelector('[data-for="' + n + '"]');
						return field ? field.querySelector('.ecrm-input') : null;
					});
					// Κάθε input πρέπει να υπάρχει ΚΑΙ να δέχεται κείμενο. (484) Μία
					// λίστα μόνη της (τύπος μετρητή, ανώτατο όριο) γίνεται λίστα στο χαρτί.
					var isSelect = names.length === 1 && targets[0] && targets[0].tagName === 'SELECT';
					if (!isSelect && !targets.every(docWritable)) return;
					seenInputs[key] = true;

					var multi = names.length > 1;
					var wrap = document.createElement('div');
					wrap.className = 'ecrm-docfld' + (multi ? ' ecrm-docfld--multi' : '');
					wrap.style.left = (spot.x / pw * 100) + '%';
					// Η εκτύπωση γράφει με baseline στο y + 2,5 mm (ECRM_FormFill::
					// BASELINE)· το μέσο του τυπωμένου κειμένου πέφτει περίπου στο
					// y + 1,2 mm. Εκεί κεντράρεται το κουτί.
					wrap.style.top  = ((spot.y + 1.2) / ph * 100) + '%';

					var tag = document.createElement('span');
					tag.className = 'ecrm-docfld__tag';
					tag.textContent = multi ? names.map(function (n) { return docOverlayInputLabel(n, sd); }).join(' / ') : docFieldLabel(fillKey, sd);
					wrap.appendChild(tag);

					targets.forEach(function (target, i) {
						var placeholder = multi ? docOverlayInputLabel(names[i], sd) : docFieldLabel(fillKey, sd);
						var input;

						if (isSelect) {
							input = document.createElement('select');
							Array.prototype.forEach.call(target.options, function (o) {
								var opt = document.createElement('option');
								opt.value = o.value;
								opt.textContent = o.textContent;
								input.appendChild(opt);
							});
						} else {
							input = document.createElement('input');
							// Ίδιος τύπος με το πραγματικό πεδίο: μια ημερομηνία γραμμένη
							// «12/03/1980» σε <input type=date> σβήνεται σιωπηλά.
							var ttype = (target.getAttribute('type') || 'text').toLowerCase();
							input.type = (ttype === 'date' || ttype === 'number' || ttype === 'email' || ttype === 'tel') ? ttype : 'text';
							input.placeholder = placeholder;
						}
						input.className = 'ecrm-docfld__i';
						input.value = target.value || '';
						input.setAttribute('aria-label', placeholder);

						input.addEventListener('input', function () {
							target.value = input.value;
							target.dispatchEvent(new Event('input', { bubbles: true }));
						});
						input.addEventListener('change', function () {
							target.value = input.value;
							target.dispatchEvent(new Event('change', { bubbles: true }));
						});

						wrap.appendChild(input);
						docSlots.push({ input: input, target: target });
					});

					pageBox(spot.page).appendChild(wrap);
					placed.push({ page: spot.page, x: spot.x, y: spot.y, wrap: wrap, names: names });

					// (423) Στο κινητό το κουτί δεν γράφεται επί τόπου (θα ήταν 5 px):
					// το πάτημα ανοίγει το πάνελ στο κάτω μέρος.
					var entry = {
						page: base + spot.page, x: spot.x, y: spot.y, wrap: wrap, names: names, targets: targets,
						label: tag.textContent,
						labels: names.map(function (n) { return docOverlayInputLabel(n, sd); }),
						onForm: names.length === 1 && sd.fields && sd.fields[names[0]] ? (sd.fields[names[0]].onForm || '') : ''
					};
					docSpots.push(entry);
					wrap.addEventListener('click', function () {
						if (docCompact) docSheetOpen(docSpots.indexOf(entry));
					});
				});

				// Πλάτος κάθε κουτιού: ως το επόμενο κουτί της ίδιας γραμμής του
				// χαρτιού, ή ως το δεξί περιθώριο, χωρίς να σκεπάζει την τυπωμένη
				// ετικέτα του επόμενου (DOC_CAPTION mm).
				var DOC_CAPTION = 9;
				function docMaxMm(nms) {
					if (nms.every(function (n) { return /postal_code$/.test(n); })) return 17;
					if (nms.every(function (n) { return /date$/.test(n); })) return 30;
					if (nms.every(function (n) { return n === 'guarantee'; })) return 26;
					return nms.length > 2 ? 96 : 58;
				}
				var obstacles = [];
				Object.keys(fields).forEach(function (k) {
					(Array.isArray(fields[k]) ? fields[k] : [fields[k]]).forEach(function (p) {
						if (p && typeof p.x === 'number' && typeof p.y === 'number') {
							obstacles.push({ page: parseInt(p.page, 10) || 1, x: p.x, y: p.y });
						}
					});
				});
				placed.forEach(function (a) {
					var limit = pw - 8, next = false;
					obstacles.forEach(function (b) {
						if (b.page !== a.page || b.x <= a.x + 2) return;
						if (Math.abs(b.y - a.y) < 2.6 && b.x < limit) { limit = b.x; next = true; }
					});
					var gap = limit - a.x;
					var room = next ? Math.min(gap - DOC_CAPTION, gap * 0.45) : gap - 1.2;
					var max = docMaxMm(a.names);
					var min = max === 30 ? 28 : (next ? 8 : 14);
					var w = Math.max(min, Math.min(max, room));
					a.wrap.style.width = (w / pw * 100) + '%';
				});

				Object.keys(boxes).map(Number).sort(function (a, b) { return a - b; }).forEach(function (p) {
					pagesEl.appendChild(boxes[p].parentNode.parentNode);
				});
				pageNo = base + Math.max(maxPage, 1);
			});

			docSpots.sort(function (a, b) {
				return (a.page - b.page) || (Math.abs(a.y - b.y) < 1.5 ? a.x - b.x : a.y - b.y);
			});

			docPaintChecks();
			docFit();
		}

		// Η κλίμακα του εντύπου: όσο χωράει η στήλη, ποτέ πάνω από 1.
		// (423) Κάτω από DOC_MIN (κινητό) η σελίδα ΔΕΝ κυλά πια οριζόντια: χωράει
		// ολόκληρη στην οθόνη και τα κουτιά γίνονται πλαίσια που ανοίγουν το
		// πάνελ στο κάτω μέρος (docCompact). Ως τότε σταματούσε στο 70%, ξεπερνούσε
		// την οθόνη και τα κουτιά έμεναν έξω δεξιά (screenshot ιδιοκτήτη 19/11,
		// Orizon κινητής). Από DOC_MIN και πάνω όλα όπως πριν.
		var DOC_W = 760, DOC_MIN = 0.7;
		var docCompact = false;
		function docFit() {
			var pagesEl = root.querySelector('[data-docoverlay-pages]');
			var sec = root.querySelector('[data-doc-overlay]');
			if (!pagesEl || !sec || sec.hidden) return;
			// (423) Το διαθέσιμο πλάτος μετριέται με τις σελίδες ΜΑΖΕΜΕΝΕΣ. Αλλιώς
			// η στήλη (flex, min-width:auto) φούσκωνε στο πλάτος του ίδιου του
			// χαρτιού (760 px), η μέτρηση έβγαζε 760 και η κλίμακα έμενε 1: στο
			// κινητό το έντυπο έβγαινε σε πλήρες μέγεθος έξω από την οθόνη.
			var scales = pagesEl.querySelectorAll('.ecrm-docscale');
			var before = [];
			scales.forEach(function (sc) { before.push(sc.style.width); sc.style.width = '0px'; });
			var avail = pagesEl.clientWidth;
			if (!avail) {
				scales.forEach(function (sc, i) { sc.style.width = before[i]; });
				return;
			}
			var k = Math.min(1, avail / DOC_W);
			var compact = k < DOC_MIN;
			if (compact !== docCompact) {
				docCompact = compact;
				sec.classList.toggle('is-compact', compact);
				docSlots.forEach(function (sl) {
					sl.input.readOnly = compact;
					sl.input.tabIndex = compact ? -1 : 0;
				});
				if (!compact) docSheetClose();
			}
			docProgress();
			pagesEl.querySelectorAll('.ecrm-docscale').forEach(function (sc) {
				var box = sc.firstChild;
				var ratio = 297 / 210;
				var img = box && box.querySelector('img');
				if (img && img.naturalWidth) ratio = img.naturalHeight / img.naturalWidth;
				box.style.transform = k === 1 ? '' : 'scale(' + k + ')';
				sc.style.width = (DOC_W * k) + 'px';
				sc.style.height = (DOC_W * ratio * k) + 'px';
			});
		}
		window.addEventListener('resize', docFit);

		function syncDocOverlayValues() {
			docSlots.forEach(function (s) {
				if (document.activeElement !== s.input) s.input.value = s.target.value || '';
			});
			docProgress();
		}

		// ── (423) «Πάνω στο έντυπο» στο κινητό ───────────────────────────
		// Εγκρίθηκε πάνω σε μακέτα 19/11 (NRG, 390 px). Ολόκληρη η σελίδα στην
		// οθόνη, κάθε σημείο ένα πλαίσιο, πάτημα → πάνελ κάτω με μεγάλο πεδίο,
		// «‹», «Επόμενο › …», «Τέλος». Το πάνελ γράφει στο ΠΡΑΓΜΑΤΙΚΟ
		// .ecrm-input (ίδιο event 'input'), όπως και τα κουτιά: τίποτα δεν
		// κρατά δική του τιμή.
		function docSpotFilled(sp) {
			return sp.targets.every(function (t) { return (t.value || '').trim() !== ''; });
		}

		function docProgress() {
			var sec = root.querySelector('[data-doc-overlay]');
			if (!sec) return;
			var bar = sec.querySelector('[data-docprog]');
			if (!bar) {
				bar = document.createElement('div');
				bar.className = 'ecrm-docprog';
				bar.setAttribute('data-docprog', '');
				bar.innerHTML = '<div class="ecrm-docprog__row"><span class="ecrm-docprog__t"></span>'
					+ '<span class="ecrm-docprog__n"></span></div><div class="ecrm-docprog__bar"><i></i></div>';
				var pagesEl = sec.querySelector('[data-docoverlay-pages]');
				if (pagesEl) sec.insertBefore(bar, pagesEl);
			}
			var done = 0;
			docSpots.forEach(function (sp) {
				var f = docSpotFilled(sp);
				sp.wrap.classList.toggle('is-filled', f);
				if (f) done++;
			});
			var name = providerName();
			bar.querySelector('.ecrm-docprog__t').textContent = (name ? name + ' · ' : '') + 'πατήστε ένα πλαίσιο';
			bar.querySelector('.ecrm-docprog__n').textContent = done + ' από ' + docSpots.length + ' συμπληρωμένα';
			bar.querySelector('.ecrm-docprog__bar i').style.width = (docSpots.length ? Math.round(done / docSpots.length * 100) : 0) + '%';
		}

		var docSheet = null, docSheetAt = -1;

		function docSheetEl() {
			if (docSheet) return docSheet;
			docSheet = document.createElement('div');
			docSheet.className = 'ecrm-docsheet';
			docSheet.hidden = true;
			docSheet.setAttribute('role', 'dialog');
			docSheet.setAttribute('aria-label', 'Συμπλήρωση σημείου του εντύπου');
			docSheet.innerHTML = '<div class="ecrm-docsheet__h"><span class="ecrm-docsheet__l"></span>'
				+ '<span class="ecrm-docsheet__c"></span></div><div class="ecrm-docsheet__s"></div>'
				+ '<div class="ecrm-docsheet__ins"></div><div class="ecrm-docsheet__btns">'
				+ '<button type="button" class="ecrm-docsheet__prev" aria-label="Προηγούμενο">‹</button>'
				+ '<button type="button" class="ecrm-docsheet__next"></button>'
				+ '<button type="button" class="ecrm-docsheet__done">Τέλος</button></div>';
			root.appendChild(docSheet);
			docSheet.querySelector('.ecrm-docsheet__prev').addEventListener('click', function () { docSheetOpen(docSheetAt - 1); });
			docSheet.querySelector('.ecrm-docsheet__next').addEventListener('click', function () { docSheetOpen(docSheetAt + 1); });
			docSheet.querySelector('.ecrm-docsheet__done').addEventListener('click', docSheetClose);
			// Το πληκτρολόγιο του κινητού μικραίνει το ορατό κομμάτι της σελίδας:
			// το πάνελ μένει πάνω του, όχι από κάτω του.
			if (window.visualViewport) {
				var lift = function () {
					var vv = window.visualViewport;
					docSheet.style.bottom = Math.max(0, window.innerHeight - vv.height - vv.offsetTop) + 'px';
				};
				window.visualViewport.addEventListener('resize', lift);
				window.visualViewport.addEventListener('scroll', lift);
			}
			return docSheet;
		}

		function docSheetOpen(i) {
			if (i < 0 || i >= docSpots.length) return;
			var sp = docSpots[i], el = docSheetEl();
			if (docSheetAt >= 0 && docSpots[docSheetAt]) docSpots[docSheetAt].wrap.classList.remove('is-active');
			docSheetAt = i;
			sp.wrap.classList.add('is-active');

			el.querySelector('.ecrm-docsheet__l').textContent = sp.label;
			el.querySelector('.ecrm-docsheet__c').textContent = (i + 1) + ' / ' + docSpots.length;
			var sub = el.querySelector('.ecrm-docsheet__s');
			sub.textContent = sp.onForm ? 'Στο έντυπο: «' + sp.onForm + '»' : '';
			sub.hidden = !sp.onForm;

			var ins = el.querySelector('.ecrm-docsheet__ins');
			ins.innerHTML = '';
			sp.targets.forEach(function (target, k) {
				var input;
				var label = sp.names.length > 1 ? sp.labels[k] : sp.label;
				if (target.tagName === 'SELECT') {
					// (484) Λίστα στο χαρτί (τύπος μετρητή, ανώτατο όριο): λίστα και εδώ.
					input = document.createElement('select');
					Array.prototype.forEach.call(target.options, function (o) {
						var opt = document.createElement('option');
						opt.value = o.value;
						opt.textContent = o.textContent;
						input.appendChild(opt);
					});
				} else {
					input = document.createElement('input');
					var ttype = (target.getAttribute('type') || 'text').toLowerCase();
					input.type = (ttype === 'date' || ttype === 'number' || ttype === 'email' || ttype === 'tel') ? ttype : 'text';
					var im = target.getAttribute('inputmode');
					if (im) input.setAttribute('inputmode', im);
					input.placeholder = label;
				}
				input.className = 'ecrm-docsheet__i';
				input.value = target.value || '';
				input.setAttribute('aria-label', label);
				input.setAttribute('enterkeyhint', i + 1 < docSpots.length ? 'next' : 'done');
				input.addEventListener('input', function () {
					target.value = input.value;
					target.dispatchEvent(new Event('input', { bubbles: true }));
					docProgress();
				});
				input.addEventListener('change', function () {
					target.dispatchEvent(new Event('change', { bubbles: true }));
				});
				input.addEventListener('keydown', function (e) {
					if (e.key !== 'Enter') return;
					e.preventDefault();
					if (k + 1 < sp.targets.length) { ins.children[k + 1].focus(); return; }
					if (i + 1 < docSpots.length) docSheetOpen(i + 1); else docSheetClose();
				});
				ins.appendChild(input);
			});

			el.querySelector('.ecrm-docsheet__prev').disabled = i === 0;
			var next = el.querySelector('.ecrm-docsheet__next');
			next.hidden = i + 1 >= docSpots.length;
			next.textContent = next.hidden ? '' : 'Επόμενο › ' + docSpots[i + 1].label;

			el.hidden = false;
			// Το πλαίσιο στο πάνω τρίτο της οθόνης, πάνω από το πάνελ.
			var r = sp.wrap.getBoundingClientRect();
			window.scrollTo({ top: window.pageYOffset + r.top - window.innerHeight * 0.3, behavior: 'smooth' });
			var first = ins.querySelector('input');
			if (first) first.focus({ preventScroll: true });
		}

		function docSheetClose() {
			if (docSheetAt >= 0 && docSpots[docSheetAt]) docSpots[docSheetAt].wrap.classList.remove('is-active');
			docSheetAt = -1;
			if (!docSheet || docSheet.hidden) return;
			var a = document.activeElement;
			if (a && docSheet.contains(a)) a.blur();
			docSheet.hidden = true;
		}

		// Ζωντανή αλλαγή οπουδήποτε (πληκτρολόγηση στην κλασική φόρμα,
		// autofill από αναζήτηση ΑΦΜ, autofill από το AI του Βήματος 2)
		// κρατάει τα overlay input συγχρονισμένα ΚΑΙ όσο δεν είναι ορατά --
		// αλλιώς η εναλλαγή tab θα έδειχνε παλιά δεδομένα.
		root.addEventListener('input', function (e) {
			if (!docSlots.length) return;
			docSlots.forEach(function (s) {
				if (s.target === e.target && document.activeElement !== s.input) s.input.value = s.target.value || '';
			});
		});

		function refreshDocOverlay(d) {
			var sw  = root.querySelector('[data-docsw]');
			var sec = root.querySelector('[data-doc-overlay]');
			if (!sw || !sec) return;

			if (!docOverlaySupported(d)) {
				sw.hidden = true;
				docShowView('classic');
				docOverlayBuilt = null;
				docSlots = [];
				return;
			}

			sw.hidden = false;

			// Ο τύπος πελάτη μπαίνει στο κλειδί: εταιρεία και ιδιώτης γράφουν
			// σε ΔΙΑΦΟΡΕΤΙΚΑ τμήματα του ίδιου εντύπου (volton_fa, «when»).
			// (484) Και τα επόμενα φύλλα: άλλο πρόγραμμα, άλλη σελ. 3 (ΔΕΗ Fiber).
			var builtKey = d.template + '|' + (d.sheets || []).map(function (s) { return s.template; }).join(',')
				+ '|' + (state.customer_type === 'company' ? 'c' : 'p');
			if (docOverlayBuilt !== builtKey) {
				buildDocOverlay(d);
				docOverlayBuilt = builtKey;
			} else {
				syncDocOverlayValues();
			}

			// (423) Κανένα κουτί δεν μπήκε (π.χ. έντυπο μόνο με κουκκίδες
			// επιλογής): ο διακόπτης θα άνοιγε άδειο χαρτί.
			if (!docSpots.length && !docChecks.length) {
				sw.hidden = true;
				docShowView('classic');
			}
		}

		// duplicate check on ΑΦΜ / supply number
		['afm', 'supply_number'].forEach(function (nm) {
			var el = root.querySelector('[name="' + nm + '"]');
			if (el) { el.addEventListener('input', checkDup); el.addEventListener('change', checkDup); }
		});

		// η κλίμακα εγγύησης εξαρτάται και από το agreed_power -- ξαναρωτά
		// ΜΟΝΟ αυτό το πεδίο, ίδιο μοτίβο debounce με το checkDup παραπάνω.
		(function () {
			var el = root.querySelector('[name="agreed_power"]');
			if (el) { el.addEventListener('input', refreshGuaranteeSuggestion); el.addEventListener('change', refreshGuaranteeSuggestion); }
			// (408) Και το έντυπο: στη ΔΕΗ, 35 kVA και πάνω = αίτηση μεγάλου
			// πελάτη. Στο 'change' (όταν φύγει από το πεδίο), όχι σε κάθε
			// πλήκτρο: η κάρτα του παρόχου δανείζεται πεδία και θα έκλεβε
			// την εστίαση από όποιον γράφει.
			if (el) { el.addEventListener('change', refreshProviderFields); }
			// (329) Ο πίνακας ΦΑ αλλάζει με τον μετρητή και την πάγια εντολή.
			// (431) Και ο πίνακας ΗΕ με την ειδική κατηγορία (ΚΟΤ / ευάλωτος).
			['gas_meter_type', 'payment_method', 'eidiki_katigoria'].forEach(function (n) {
				var sel = root.querySelector('[name="' + n + '"]');
				if (sel) { sel.addEventListener('change', refreshGuaranteeSuggestion); }
			});
		})();

		// (332) Κατανάλωση και «Αλλαγή σε …» του σωστού μεγέθους Picasso.
		(function () {
			var kwhEl = q('[data-package-fit-kwh]'), btn = q('[data-package-fit-switch]');
			var t = null;
			if (kwhEl) {
				kwhEl.addEventListener('input', function () {
					// (335) Ό,τι γράφεται εδώ είναι η ετήσια κατανάλωση της αίτησης.
					var f = root.querySelector('[name="annual_kwh"]');
					if (f) { f.value = kwhEl.value; }
					clearTimeout(t); t = setTimeout(refreshPackageFit, 350);
				});
			}
			if (!btn) return;
			btn.addEventListener('click', function () {
				var sel = q('[data-program]');
				if (!packageFitTarget || !sel) return;
				sel.value = String(packageFitTarget);
				sel.dispatchEvent(new Event('change', { bubbles: true }));
			});
		})();

		// (331) Αντιγραφή του «Τι λέω» -- δεν στέλνει τίποτα μόνη της.
		(function () {
			var btn = q('[data-sales-script-copy]');
			if (!btn) return;
			btn.addEventListener('click', function () {
				if (!salesScriptPlain) return;
				if (navigator.clipboard) {
					navigator.clipboard.writeText(salesScriptPlain).then(function () { toast('Αντιγράφηκε.'); }, function () { prompt('Αντιγραφή:', salesScriptPlain); });
				} else { prompt('Αντιγραφή:', salesScriptPlain); }
			});
		})();

		// «Χρήση»: η ΜΟΝΗ πράξη που γράφει στο πεδίο. Δένεται μία φορά -- το
		// κουμπί είναι στατικό στο DOM, μόνο hidden/ορατό αλλάζει.
		(function () {
			var btn = q('[data-guarantee-suggest-use]');
			if (!btn) return;
			btn.addEventListener('click', function () {
				if (guaranteeSuggestAmount === null) return;
				var input = root.querySelector('[name="guarantee"]');
				var box = q('[data-guarantee-suggest]');
				var text = q('[data-guarantee-suggest-text]');
				if (input) input.value = fmtEuro(guaranteeSuggestAmount);
				if (box && text) {
					box.classList.add('is-used');
					text.textContent = '✓ Χρησιμοποιήθηκε η πρόταση (' + fmtEuro(guaranteeSuggestAmount) +
						' €) — μπορείς να την αλλάξεις';
				}
				btn.hidden = true;
			});
		})();

		// providers + programs
		fetch(api('/providers'), { headers: headers() })
			.then(function (r) { return r.json(); })
			.then(function (d) {
				programsCache = d.programs || []; providersCache = d.providers || []; mobilePricing = d.mobile_pricing || {}; fiberPricing = d.fiber_pricing || {}; programNotes = d.program_notes || {}; programTerms = d.program_terms || {}; programTariffs = d.program_tariffs || {}; programAlso = d.program_also || {}; renderProviders(d.providers || []); providersLoaded = true; renderVoltonPrograms();
				// Επεξεργασία υπάρχουσας αίτησης: το applyEdit() καλεί selectProviderForEdit(c.provider_id)
				// ΠΡΙΝ προλάβει να απαντήσει αυτό εδώ το fetch -- selectProvider() το βλέπει και
				// απλώς αποθηκεύει pendingProvider, χωρίς state.provider_id/κλάση is-on ακόμα.
				// Το applyEdit() τότε καλεί refreshProviderFields() σε άδειο state -- κάνει early
				// return, καμία αίτηση /forms/fields. Χωρίς αυτή τη δεύτερη κλήση ΕΔΩ, το «Πάνω στο
				// έντυπο» ανοίγει σε άδειο κουτί κάθε φορά που η επεξεργασία ανοίγει πιο γρήγορα απ'
				// όσο προλαβαίνει να απαντήσει το /providers -- ό,τι είδαμε ζωντανά 31/08.
				//
				// (279) Ο πάροχος μπορεί να μην είναι καν στη λίστα -- ο χρήστης να τον έχασε
				// στο μεταξύ (ProviderVisibility). ensureProviderVisible() το καλύπτει με
				// GET /providers?contract=<id>, που κρατά ρητά τον πάροχο της ΣΥΓΚΕΚΡΙΜΕΝΗΣ
				// αίτησης (CatalogueController::keptProvider()).
				if (pendingProvider) {
					var pp = pendingProvider; pendingProvider = null;
					ensureProviderVisible(pp, function () { selectProvider(pp); });
				}
				renderPrograms(); renderUsual(d.usual);
				refreshProviderFields();
				refreshGuaranteeSuggestion();
			})
			.catch(function () { q('[data-providers]').innerHTML = '<div class="ecrm-empty">Δεν φόρτωσαν οι πάροχοι.</div>'; });

		function isSignature() {
			var app = document.getElementById('ecrm-app');
			return !!app && app.getAttribute('data-ui') === 'signature';
		}

		function renderProviders(list) {
			var wrap = q('[data-providers]');
			// (279) «Δεν υπάρχουν πάροχοι» ήταν σωστό όσο ο κατάλογος ήταν ίδιος
			// για όλους -- τώρα μια άδεια λίστα σχεδόν πάντα σημαίνει «δεν σου
			// έχει δοθεί κανένας ακόμα», όχι ότι ο κατάλογος είναι κενός.
			if (!list.length) {
				wrap.innerHTML = '<div class="ecrm-empty">Δεν σου έχει δοθεί κανένας πάροχος ακόμη.<br>' +
					'Ζήτα από τον υπεύθυνό σου να σου ανοίξει πρόσβαση.</div>';
				return;
			}
			wrap.innerHTML = '';
			// (379) Οι «αγαπημένοι πάροχοι» από «Το προφίλ μου» πρώτοι, με τη σειρά τους·
			// οι υπόλοιποι όπως ήρθαν.
			var favs = (window.ECRM && window.ECRM.prefs && window.ECRM.prefs.fav_providers) || [];
			if (favs.length) {
				list = list.map(function (p, i) { return { p: p, i: i, f: favs.indexOf(+p.id) }; })
					.sort(function (a, b) {
						var fa = a.f < 0 ? 1e6 : a.f, fb = b.f < 0 ? 1e6 : b.f;
						return fa - fb || a.i - b.i;
					})
					.map(function (x) { return x.p; });
			}
			list.forEach(function (p) {
				var b = document.createElement('button');
				b.type = 'button'; b.className = 'ecrm-provider'; b.setAttribute('data-pid', p.id);
				b.setAttribute('data-pname', p.name);
				b.setAttribute('data-energy', p.energy_types || '');
				// Providers are admin-only (manage_options) and logo_url already
				// passes esc_url_raw() on save, so this is defence in depth rather
				// than a hole being closed. It also keeps the file's own rule
				// intact: nothing reaches innerHTML without esc().
				b.innerHTML = p.logo_url ? '<img src="' + esc(p.logo_url) + '" alt="' + esc(p.name) + '">' : '<span>' + esc(p.name) + '</span>';
				// (353d) Νέα εμφάνιση: ο πάροχος γίνεται κάρτα, σαν στο Wallet --
				// όνομα, τι παροχές έχει, πόσα προγράμματα. Χρώμα από το όνομα,
				// ίδιο κάθε φορά. Μόνο όταν το κέλυφος έχει data-ui="signature".
				if (isSignature()) {
					var nProg = programsCache.filter(function (pr) { return parseInt(pr.provider_id, 10) === parseInt(p.id, 10); }).length;
					var kinds = String(p.energy_types || '').split(',').filter(Boolean).map(energyLabel).join(' · ');
					b.classList.add('is-card');
					if (p.logo_url) { b.classList.add('has-logo'); }
					if (!nProg) { b.classList.add('is-empty'); }
					b.style.setProperty('--h', String(tint(p.name || '')));
					// (370) Το χρώμα του ίδιου του παρόχου (σελίδα παρόχου στο admin)·
					// χωρίς αυτό μένει το χρώμα από το όνομα.
					var brand = String(p.brand_color || '');
					if (/^#[0-9a-f]{6}$/i.test(brand)) { b.style.setProperty('--b', brand); }
					b.innerHTML = '<span class="sig-pv__name">' + esc(p.name) + '</span>' +
						(kinds ? '<span class="sig-pv__kinds">' + esc(kinds) + '</span>' : '') +
						'<span class="sig-pv__n">' + (nProg === 0 ? 'Χωρίς προγράμματα' : nProg + (nProg === 1 ? ' πρόγραμμα' : ' προγράμματα')) + '</span>' +
						// (358) Το λογότυπο του παρόχου, κάτω δεξιά σε λευκό πλαίσιο
						// (αίτημα ιδιοκτήτη 11/11). Πάνω δεξιά μένει το ✓ της επιλογής.
						(p.logo_url ? '<span class="sig-pv__logo"><img src="' + esc(p.logo_url) + '" alt=""></span>' : '');
				}
				b.addEventListener('click', function () {
					wrap.querySelectorAll('.ecrm-provider').forEach(function (x) { x.classList.remove('is-on'); });
					b.classList.add('is-on'); state.provider_id = parseInt(p.id, 10);
					hideUsual();
					var lab = q('[data-selprov]'); if (lab) lab.textContent = 'Επιλεγμένος πάροχος: ' + p.name;
					limitEnergyToProvider();
					syncCompanyHint(true);
					renderPrograms();
					refreshKbDocs();
					refreshProviderFields();
					refreshGuaranteeSuggestion();
				});
				wrap.appendChild(b);
			});
		}

		/* --- «Συνήθως βάζεις...» (Λιγότερο πληκτρολόγιο 4, 28/08/2026) ---------
		 *
		 * Ο πωλητής που δουλεύει καθημερινά με τον ίδιο πάροχο ξανακάνει τα ίδια
		 * δύο κλικ σε κάθε αίτηση. Ο server μετράει τις τελευταίες συμβάσεις του
		 * (UsualChoiceRepository) και στέλνει τον επικρατέστερο συνδυασμό μαζί με
		 * τον κατάλογο -- εδώ απλώς ζωγραφίζεται.
		 *
		 * ΠΡΟΤΑΣΗ, όχι σιωπηλή προεπιλογή: απόφαση ιδιοκτήτη, 28/08, και ο λόγος
		 * είναι ότι το λάθος κοστίζει πολύ περισσότερο από το κλικ. Αίτηση που
		 * φεύγει σε λάθος πάροχο επειδή κανείς δεν κοίταξε μια προ-διαλεγμένη
		 * τιμή είναι χειρότερη από δύο κλικ. Τίποτα δεν επιλέγεται μόνο του.
		 *
		 * Ονόματα δεν έρχονται από τον server: energyLabel() του @energy-crm/format
		 * ήδη τα ξέρει -- τρίτο τοπικό αντίγραφο ήταν περιττό (AUDIT §2.7). */
		function hideUsual() {
			var box = q('[data-usual]');
			if (box) { box.hidden = true; box.innerHTML = ''; }
		}

		function renderUsual(u) {
			var box = q('[data-usual]');
			if (!box) return;
			if (!u || !u.provider_id) { hideUsual(); return; }

			/* Σε ΕΠΕΞΕΡΓΑΣΙΑ δεν εμφανίζεται ποτέ: ο πάροχος είναι ήδη γραμμένος
			 * στη σύμβαση, και πρόταση να αλλάξει θα ήταν επικίνδυνη, όχι
			 * βοηθητική. Ίδιος έλεγχος και για φόρμα όπου έχει ήδη διαλεγεί
			 * πάροχος με το χέρι -- η πρόταση έχει ήδη απαντηθεί. */
			if (state.contract_id || state.provider_id) { hideUsual(); return; }

			var pbtn = root.querySelector('.ecrm-provider[data-pid="' + parseInt(u.provider_id, 10) + '"]');
			if (!pbtn) { hideUsual(); return; }

			var pname = pbtn.getAttribute('data-pname') || '';
			var prog = null;
			if (u.program_id) {
				programsCache.forEach(function (pr) {
					if (parseInt(pr.id, 10) === parseInt(u.program_id, 10)) prog = pr.name;
				});
			}

			var kind = u.energy_type ? energyLabel(u.energy_type) : '';
			var what = esc(kind) + (prog ? ' · <strong>' + esc(prog) + '</strong>' : '');

			box.innerHTML =
				'<div class="ecrm-usual__hd">Συνήθως βάζεις <strong>' + esc(pname) + '</strong></div>' +
				'<div class="ecrm-usual__meta">' + what + ' — σε ' + parseInt(u.times, 10) +
				' από τις τελευταίες ' + parseInt(u.of, 10) + ' αιτήσεις σου</div>' +
				'<button type="button" class="ecrm-btn ecrm-btn--primary ecrm-btn--sm" data-useusual>Βάλ\u2019 το</button>';
			box.hidden = false;

			var btn = box.querySelector('[data-useusual]');
			if (btn) btn.addEventListener('click', function () { applyUsual(u); });
		}

		function applyUsual(u) {
			/* Η σειρά μετράει. Πάροχος πρώτα: το limitEnergyToProvider() κρύβει
			 * τα είδη που δεν πουλά, οπότε το chip πρέπει να πατηθεί ΑΦΟΥ ξέρουμε
			 * ότι είναι ορατό. Είδος δεύτερο: η λίστα προγραμμάτων φιλτράρεται
			 * από αυτό, και ξεκινά πάντα στο «Ηλεκτρισμός» -- πρόγραμμα αερίου
			 * δεν θα υπήρχε καν στη λίστα αν έμπαινε πρώτο. Πρόγραμμα τελευταίο. */
			var pbtn = root.querySelector('.ecrm-provider[data-pid="' + parseInt(u.provider_id, 10) + '"]');
			if (pbtn) pbtn.click();

			var chip = root.querySelector('.ecrm-chips[data-field="energy_type"] .ecrm-chip[data-val="' + u.energy_type + '"]');
			if (chip && chip.style.display !== 'none') chip.click();

			if (u.program_id) {
				var sel = q('[data-program]');
				if (sel) {
					sel.value = String(u.program_id);
					// Μόνο αν το πρόγραμμα υπάρχει όντως στη φιλτραρισμένη λίστα:
					// απενεργοποιημένο πρόγραμμα δεν πρέπει να ξαναζωντανέψει εδώ.
					if (sel.value === String(u.program_id)) sel.dispatchEvent(new Event('change'));
				}
			}

			hideUsual();
		}

		// Ώς τις 04/09/2026 η λίστα φιλτραριζόταν ΜΟΝΟ με πάροχο και είδος
		// παροχής: ο πωλητής διάλεγε «Οικιακό» και συνέχιζε να βλέπει
		// κοινόχρηστα και επαγγελματικά προγράμματα δίπλα-δίπλα. Οι στήλες
		// `category` και `price_type` υπήρχαν από πάντα στα προγράμματα και
		// ταξίδευαν ήδη ώς εδώ -- απλώς κανείς δεν τις κοίταζε.
		//
		// Το `price_type` («Χρώμα») φιλτράρει ΜΟΝΟ σε ρεύμα/αέριο, όπως και το
		// ίδιο το chip: στην κινητή δεν σημαίνει τίποτα, και τα τέσσερα πλάνα
		// της Orizon είναι όλα «fixed» από το seed. Χωρίς αυτή τη συνθήκη, μια
		// αίτηση κινητής θα φιλτραριζόταν από μια επιλογή που δεν βλέπει καν.
		//
		// (291) Το αέριο της Protergia ΔΕΝ έχει πραγματικά προγράμματα ανά
		// κατηγορία -- τα δύο τιμολόγιά της (Sure/Single) ισχύουν είτε ο
		// πελάτης είναι Οικιακός είτε Επαγγελματικός είτε Κοινόχρηστος. Η
		// στήλη category είναι `NOT NULL DEFAULT 'home'` (η βάση δεν δέχεται
		// κενό), άρα τα δύο προγράμματα κουβαλούν 'home' χωρίς αυτό να
		// σημαίνει τίποτα εμπορικά. Χωρίς αυτή την εξαίρεση, «Επαγγελματικό» +
		// «Φυσικό Αέριο» δεν έβρισκε ΚΑΝΕΝΑ πρόγραμμα Protergia -- η λίστα
		// έδειχνε «δεν υπάρχει» και το φίλτρο χρωμάτων έσβηνε (βλ.
		// applyPriceTypeChips), δείχνοντας πάλι και τα τέσσερα χρώματα.
		function categoryMatches(pr) {
			if (state.energy_type === 'gas' && isProtergiaProvider()) return true;
			// (481) Τα έντυπα ΔΕΗ Fiber είναι ίδια για οικιακό και επαγγελματικό.
			if (state.energy_type === 'internet') return true;
			// (523) ΔΕΗ Γ21: επαγγελματικό που είναι και το τιμολόγιο των κοινόχρηστων.
			if ((programAlso[pr.code] || []).indexOf(state.category) !== -1) return true;
			return !(state.category && pr.category && pr.category !== state.category);
		}

		function programsMatching() {
			var scoped = state.energy_type === 'power' || state.energy_type === 'gas';

			return programsCache.filter(function (pr) {
				if (state.provider_id && parseInt(pr.provider_id, 10) !== state.provider_id) return false;
				if (state.energy_type && pr.energy_type !== state.energy_type) return false;
				if (!categoryMatches(pr)) return false;
				if (scoped && state.price_type && pr.price_type && pr.price_type !== state.price_type) return false;
				// (516) Το πρόγραμμα που ήδη έχει η αίτηση μένει, για να μη χαθεί σε επεξεργασία.
				if (!tariffFits(pr) && parseInt(pr.id, 10) !== state.program_id) return false;
				return true;
			});
		}

		// (516) ΗΡΩΝ: ένα επαγγελματικό πρόγραμμα φαίνεται μόνο στα τιμολόγια
		// που το δέχονται (BASIC BUSINESS L σε Γ22/Γ23, τα BLUE σε Γ21/Γ23).
		// Χωρίς τιμολόγιο επιλεγμένο, ή πρόγραμμα χωρίς περιορισμό: φαίνεται.
		function tariffFits(pr) {
			var list = pr && pr.code ? programTariffs[pr.code] : null;
			return !list || !state.invoice_code || list.indexOf(state.invoice_code) !== -1;
		}

		function programById(id) {
			return programsCache.filter(function (p) { return parseInt(p.id, 10) === id; })[0];
		}

		// (516) Η διάρκεια του προγράμματος στο «Διάρκεια Σύμβασης», μόνο όταν
		// το πεδίο είναι κενό ή το είχε γεμίσει προηγούμενο πρόγραμμα: ό,τι
		// διάλεξε ο πωλητής με το χέρι μένει.
		function applyProgramTerm() {
			var el = root.querySelector('select[name="term_months"]');
			var pr = programById(state.program_id);
			var months = pr && pr.code ? programTerms[pr.code] : null;
			if (!el || !months) return;
			var auto = el.getAttribute('data-auto-term');
			if (el.value !== '' && el.value !== auto) return;
			el.value = String(months);
			el.setAttribute('data-auto-term', String(months));
			el.dispatchEvent(new Event('change', { bubbles: true }));
		}

		// (289) «Χρώμα»: μόνο όσα χρώματα έχει ΠΡΑΓΜΑΤΙΚΑ ο πάροχος για αυτό το
		// είδος παροχής και αυτή την κατηγορία. Η Protergia έχει μόνο Σταθερό
		// (μπλε) και Κυμαινόμενο (κίτρινο)· το «Ειδικό» και το «Δυναμικό»
		// οδηγούσαν απλώς στο «δεν υπάρχει πρόγραμμα για αυτόν τον συνδυασμό».
		// Βγαίνει από τα ίδια τα προγράμματα, όχι από λίστα ανά πάροχο: νέο
		// πρόγραμμα με άλλο χρώμα εμφανίζει μόνο του το chip του.
		//
		// Χωρίς πάροχο, ή με έστω ένα πρόγραμμα χωρίς χρώμα (ταιριάζει με όλα),
		// φαίνονται και τα τέσσερα -- να δείχνει περισσότερα είναι ανεκτό, να
		// κρύψει το σωστό δεν είναι. style.display και όχι hidden: το CSS του
		// chip ορίζει display, που θα νικούσε το [hidden].
		function applyPriceTypeChips() {
			var group = root.querySelector('.ecrm-chips[data-field="price_type"]');
			if (!group) return;

			var scoped = !!state.provider_id && (state.energy_type === 'power' || state.energy_type === 'gas');
			var avail = {};
			var any = false;
			var untyped = false;

			if (scoped) {
				programsCache.forEach(function (pr) {
					if (parseInt(pr.provider_id, 10) !== state.provider_id) return;
					if (pr.energy_type !== state.energy_type) return;
					if (!categoryMatches(pr)) return;
					if (!pr.price_type) { untyped = true; return; }
					avail[pr.price_type] = true;
					any = true;
				});
			}

			var filter = any && !untyped;
			var chips = Array.prototype.slice.call(group.querySelectorAll('.ecrm-chip'));

			chips.forEach(function (c) {
				var off = filter && !avail[c.getAttribute('data-val')];
				c.style.display = off ? 'none' : '';
				c.disabled = off;
			});

			// Κρυμμένο αλλά επιλεγμένο = αόρατη επιλογή που φιλτράρει τη λίστα.
			if (filter && !avail[state.price_type]) {
				var first = chips.filter(function (c) { return c.style.display !== 'none'; })[0];
				if (first) setChip('price_type', first.getAttribute('data-val'));
			}
		}

		function dropUnfitProgram() {
			var pr = programById(state.program_id);
			if (pr && !tariffFits(pr)) state.program_id = null;
		}

		function renderPrograms() {
			applyPriceTypeChips();
			var sel = q('[data-program]');
			var opts = programsMatching();

			// Άδεια λίστα σημαίνει «αυτός ο συνδυασμός δεν υπάρχει», και πρέπει
			// να το λέει. Ένα σκέτο «—» διαβάζεται ως «δεν φόρτωσε ακόμα» και
			// στέλνει τον πωλητή να περιμένει κάτι που δεν έρχεται.
			sel.innerHTML = opts.length
				? '<option value="">—</option>'
				: '<option value="">— δεν υπάρχει πρόγραμμα για αυτόν τον συνδυασμό —</option>';
			opts.forEach(function (pr) { var o = document.createElement('option'); o.value = pr.id; o.textContent = pr.name; sel.appendChild(o); });
			// (516) Ξαναχτισμένη λίστα (π.χ. άλλο τιμολόγιο): κρατά το πρόγραμμα που μένει διαθέσιμο.
			if (state.program_id) sel.value = String(state.program_id);
			sel.onchange = function () {
				state.program_id = this.value ? parseInt(this.value, 10) : null;
				applyProgramTerm();
				// Orizon splits its forms by programme, so the field list can
				// change without the provider changing.
				refreshProviderFields();
				refreshGuaranteeSuggestion();
				updateMobilePricing();
				showProgramNote();
				renderFiber();
			};
			showProgramNote();
			renderFiber();
		}

		// ---- (481) ΔΕΗ Fiber: ταχύτητα → κάρτα → επιλογές → τελική τιμή ----
		// Οι κάρτες γράφουν στο ίδιο data-program select (ένας φορέας για το
		// program_id). Οι επιλογές ζουν σε hidden .ecrm-input με data-extra,
		// ώστε το collect()/applyEdit() να τις κρατούν χωρίς ειδικό κώδικα.
		// Κεφαλαία χωρίς τόνους, γραμμένα έτοιμα (όχι text-transform, που κρατά τους τόνους).
		var FIBER_VARIANT = { only: 'ΜΟΝΟ INTERNET', voice: '+ ΤΗΛΕΦΩΝΙΑ', bundle: '+ ΤΗΛΕΦΩΝΙΑ + BUNDLE' };
		var FIBER_EXTRAS = ['fiber_static', 'fiber_repeater', 'fiber_cap', 'fiber_price', 'fiber_price_after'];

		function fiberEl(name) { return root.querySelector('.ecrm-input[name="' + name + '"]'); }
		function fiberEuro(cents) { return (cents / 100).toFixed(2).replace('.', ',') + ' €'; }

		function fiberCode() {
			var pr = programsCache.filter(function (p) { return parseInt(p.id, 10) === state.program_id; })[0];
			return pr && pr.code && fiberPricing[pr.code] ? pr.code : '';
		}

		function fiberPlans(speed) {
			return programsMatching().filter(function (pr) {
				return pr.code && fiberPricing[pr.code] && (!speed || fiberPricing[pr.code].speed === speed);
			});
		}

		function pickFiberProgram(id) {
			var sel = q('[data-program]');
			if (!sel) return;
			sel.value = String(id);
			if (sel.onchange) sel.onchange.call(sel);
		}

		function renderFiber() {
			var box = q('[data-fiber]');
			if (!box) return;
			var on = state.energy_type === 'internet';
			var voice = q('[data-fiber-voice]');

			if (!on) {
				if (voice) voice.hidden = true;
				// Μια επιλογή fiber που έμεινε από πριν δεν ταξιδεύει σε αίτηση ρεύματος.
				(FIBER_EXTRAS || []).forEach(function (n) { var el = fiberEl(n); if (el && !el.getAttribute('data-loaded')) el.value = ''; });
				return;
			}

			var code = fiberCode();
			if (code) fiberSpeed = fiberPricing[code].speed;
			qa('[data-fiber-speed]').forEach(function (b) {
				var is = b.getAttribute('data-fiber-speed') === fiberSpeed;
				b.classList.toggle('is-on', is);
				b.setAttribute('aria-selected', is ? 'true' : 'false');
			});

			var staticOn = (fiberEl('fiber_static') || {}).value === 'yes';
			var list = q('[data-fiber-plans]');
			if (list) {
				var plans = fiberPlans(fiberSpeed);
				list.innerHTML = plans.length ? plans.map(function (pr) {
					var f = fiberPricing[pr.code];
					var picked = parseInt(pr.id, 10) === state.program_id;
					return '<button type="button" class="ecrm-fiber__plan' + (picked ? ' is-on' : '') + '" data-fiber-plan="' + esc(String(pr.id)) + '" aria-pressed="' + (picked ? 'true' : 'false') + '">' +
						'<small>' + esc((FIBER_VARIANT || {})[f.variant] || '') + '</small>' +
						'<b>' + esc(pr.name) + '</b>' +
						'<span class="ecrm-fiber__p">' + esc(fiberEuro(f.offer)) + '<span> /μήνα</span></span>' +
						'<span class="ecrm-fiber__after">24 μήνες · μετά ' + esc(fiberEuro(f.after)) + '</span>' +
					'</button>';
				}).join('') : '<p class="ecrm-hint">Δεν υπάρχουν ενεργά προγράμματα ΔΕΗ Fiber.</p>';
			}

			qa('[data-fiber-toggle]').forEach(function (b) {
				var el = fiberEl(b.getAttribute('data-fiber-toggle'));
				var is = !!el && el.value === 'yes';
				b.classList.toggle('is-on', is);
				b.setAttribute('aria-pressed', is ? 'true' : 'false');
			});
			var cap = (fiberEl('fiber_cap') || {}).value || '';
			qa('[data-fiber-cap]').forEach(function (b) { b.classList.toggle('is-on', b.getAttribute('data-fiber-cap') === cap); });

			// Τελική τιμή: ίδιος κανόνας με το DeiFiber::offer()/after() (+3 € η Στατική IP).
			var total = q('[data-fiber-total]');
			var price = fiberEl('fiber_price'), after = fiberEl('fiber_price_after');
			if (code) {
				var add = staticOn ? 300 : 0;
				var f = fiberPricing[code];
				if (price) price.value = fiberEuro(f.offer + add);
				if (after) after.value = fiberEuro(f.after + add);
				if (total) {
					total.hidden = false;
					q('[data-fiber-total-price]').textContent = fiberEuro(f.offer + add) + '/μήνα';
					q('[data-fiber-total-after]').textContent = 'μετά τη λήξη ' + fiberEuro(f.after + add);
				}
			} else if (total) {
				total.hidden = true;
			}

			if (voice) voice.hidden = !code || fiberPricing[code].variant === 'only';
			applyFiberPort();
		}

		function applyFiberPort() {
			var port = q('[data-fiber-port]'), owner = q('[data-fiber-owner]');
			var porting = (fiberEl('fiber_port') || {}).value === 'yes';
			if (port) port.hidden = !porting;
			if (owner) owner.hidden = !(porting && (fiberEl('fiber_port_owner') || {}).value === 'no');
		}

		(function wireFiber() {
			var box = q('[data-fiber]');
			if (!box) return;
			box.addEventListener('click', function (e) {
				var t = e.target.closest('button');
				if (!t || !box.contains(t)) return;
				if (t.hasAttribute('data-fiber-speed')) {
					var was = fiberCode();
					fiberSpeed = t.getAttribute('data-fiber-speed');
					// Ίδιο είδος (μόνο / Voice / Bundle) στη νέα ταχύτητα.
					if (was && fiberPricing[was].speed !== fiberSpeed) {
						var same = fiberPlans(fiberSpeed).filter(function (pr) { return fiberPricing[pr.code].variant === fiberPricing[was].variant; })[0];
						if (same) { pickFiberProgram(same.id); return; }
					}
					renderFiber();
				} else if (t.hasAttribute('data-fiber-plan')) {
					pickFiberProgram(t.getAttribute('data-fiber-plan'));
				} else if (t.hasAttribute('data-fiber-toggle')) {
					var el = fiberEl(t.getAttribute('data-fiber-toggle'));
					if (el) el.value = el.value === 'yes' ? 'no' : 'yes';
					dirty = true;
					renderFiber();
				} else if (t.hasAttribute('data-fiber-cap')) {
					var c = fiberEl('fiber_cap');
					if (c) c.value = t.getAttribute('data-fiber-cap');
					dirty = true;
					renderFiber();
				}
			});
			['fiber_port', 'fiber_port_owner'].forEach(function (n) {
				var el = root.querySelector('[name="' + n + '"]');
				if (el) el.addEventListener('change', applyFiberPort);
			});
			var same = q('[data-fiber-same]');
			if (same) same.addEventListener('click', function () {
				[['street', 'fiber_street'], ['street_no', 'fiber_street_no'], ['postal_code', 'fiber_postal_code'],
					['city', 'fiber_city'], ['region', 'fiber_region']].forEach(function (pair) {
					var from = root.querySelector('.ecrm-input[name="' + pair[0] + '"]');
					var to = root.querySelector('.ecrm-input[name="' + pair[1] + '"]');
					if (from && to && from.value) { to.value = from.value; dirty = true; }
				});
			});
		})();

		// (380) Η προϋπόθεση του παρόχου για το επιλεγμένο πρόγραμμα («Μόνο με
		// τηλεμετρούμενο μετρητή»), ή τίποτα. Κείμενο, όχι HTML.
		function showProgramNote() {
			var el = q('[data-program-note]');
			if (!el) return;
			var pr = programsCache.filter(function (p) { return parseInt(p.id, 10) === state.program_id; })[0];
			var note = pr && pr.code ? (programNotes[pr.code] || '') : '';
			el.textContent = note;
			el.hidden = note === '';
		}

		function selectProvider(pid) {
			pid = parseInt(pid, 10);
			hideUsual();
			if (!providersLoaded) { pendingProvider = pid; return; }
			var btn = root.querySelector('.ecrm-provider[data-pid="' + pid + '"]');
			qa('.ecrm-provider').forEach(function (x) { x.classList.remove('is-on'); });
			if (btn) {
				btn.classList.add('is-on'); state.provider_id = pid;
				var lab = q('[data-selprov]'); if (lab) lab.textContent = 'Επιλεγμένος πάροχος: ' + (btn.getAttribute('data-pname') || '');
			}
			limitEnergyToProvider();
			refreshKbDocs();
		}

		/**
		 * Επεξεργασία υπάρχουσας αίτησης (279): ο πάροχός της μπορεί να μην
		 * είναι πια στη λίστα -- ο χρήστης τον έχασε στο μεταξύ. Χωρίς αυτό,
		 * η selectProvider() δεν έβρισκε κουμπί, δεν έγραφε state.provider_id,
		 * και η φόρμα άνοιγε με άδειο πάροχο (ζωντανή αναφορά, 21/09).
		 *
		 * Το GET /providers?contract=<id> κρατά ρητά τον πάροχο ΑΥΤΗΣ της
		 * αίτησης (CatalogueController::keptProvider(), μόνο για αίτηση μέσα
		 * στο scope του χρήστη) -- όχι όλους, ένας μόνο κρίκος παραπάνω.
		 */
		function ensureProviderVisible(pid, done) {
			pid = parseInt(pid, 10);
			if (!pid) { done(); return; }
			var known = providersCache.some(function (p) { return parseInt(p.id, 10) === pid; });
			if (known) { done(); return; }
			var qs = state.contract_id ? ('?contract=' + state.contract_id) : '';
			fetch(api('/providers') + qs, { headers: headers() })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					programsCache = d.programs || programsCache;
					providersCache = d.providers || providersCache;
					providersWidened = true;
					renderProviders(providersCache);
					renderVoltonPrograms();
					done();
				})
				.catch(function () { done(); });
		}

		/** Ο,τι κάνει η applyEdit() για τον πάροχο -- selectProvider() με το φάρδεμα από πάνω. */
		function selectProviderForEdit(pid) {
			pid = parseInt(pid, 10) || 0;
			if (!pid || !providersLoaded) { selectProvider(pid); return; }
			ensureProviderVisible(pid, function () { selectProvider(pid); });
		}

		// Only offer what the provider actually sells. Orizon is a mobile
		// operator; the energy suppliers do not do mobile. Leaving all three
		// chips available meant an agent could pick Orizon with the default
		// "Ηλεκτρισμός" still selected and get a mobile application filled in
		// from a meter — or no form at all, with no explanation.
		function limitEnergyToProvider() {
			var chips = root.querySelectorAll('.ecrm-chips[data-field="energy_type"] .ecrm-chip');
			var btn = root.querySelector('.ecrm-provider.is-on');
			var offered = btn ? (btn.getAttribute('data-energy') || '').split(',').filter(Boolean) : [];

			// No provider chosen yet, or one with nothing declared: show all
			// rather than an empty row the agent cannot get past.
			var all = offered.length === 0;
			var allowed = [];

			// style.display rather than the hidden attribute, to match how every
			// other conditional part of this form is shown and hidden.
			chips.forEach(function (c) {
				var v = c.getAttribute('data-val');
				var ok = all || offered.indexOf(v) !== -1;
				c.style.display = ok ? '' : 'none';
				c.disabled = !ok;
				if (ok) allowed.push(c);
			});

			// If what was selected is no longer on offer, move to the first
			// thing that is. Silently leaving an impossible choice selected is
			// how the wrong form gets printed.
			var current = root.querySelector('.ecrm-chips[data-field="energy_type"] .ecrm-chip.is-on');
			if (allowed.length && (!current || current.style.display === 'none')) {
				chips.forEach(function (c) { c.classList.remove('is-on'); });
				allowed[0].classList.add('is-on');
				state.energy_type = allowed[0].getAttribute('data-val');
				renderPrograms();
			}

			// Always, not only when the choice moved: the rows and options that
			// depend on the energy have to match whatever is selected now.
			applyEnergyType();
		}

		function setChip(field, val) {
			if (val == null || val === '') return;
			var group = root.querySelector('.ecrm-chips[data-field="' + field + '"]');
			if (!group) { state[field] = val; return; }
			group.querySelectorAll('.ecrm-chip').forEach(function (b) {
				var on = b.getAttribute('data-val') === String(val);
				b.classList.toggle('is-on', on);
			});
			state[field] = val;
		}

		// ---- Knowledge Base: required documents for the chosen provider/case ----
		var kbDocsT;
		function refreshKbDocs() {
			var panel = q('[data-kbdocs]'), body = q('[data-kbdocs-body]');
			if (!panel || !body) return;
			if (!state.provider_id || state.energy_type === 'mobile') { panel.hidden = true; return; }
			clearTimeout(kbDocsT);
			kbDocsT = setTimeout(function () {
				var type = (state.category === 'home' || state.category === 'business') ? state.category : '';
				var url = api('/kb') + '?section=docs&provider=' + state.provider_id +
					'&energy=' + encodeURIComponent(state.energy_type) + (type ? '&type=' + type : '');
				fetch(url, { headers: headers() }).then(function (r) { return r.json(); }).then(function (d) {
					var entries = [];
					((d && d.groups) || []).forEach(function (g) { (g.entries || []).forEach(function (e) { entries.push(e); }); });
					if (!entries.length) { panel.hidden = true; body.innerHTML = ''; return; }
					body.innerHTML = entries.map(function (e) {
						return '<details class="ecrm-kbdoc" open><summary>' + esc(e.title) + '</summary>' +
							'<div class="ecrm-kbdoc__b">' + (e.body || '') + '</div></details>';
					}).join('');
					panel.hidden = false;
				}).catch(function () { panel.hidden = true; });
			}, 200);
		}

		// ---- Guarantee: proposed amount next to the field, "Χρήση" button
		// only -- ΠΟΤΕ αυτόματο γέμισμα. Ρητή απόφαση ιδιοκτήτη 01/09,
		// μακέτα docs/UI-GUARANTEE-SUGGESTION.html, στάδιο 3 (CHANGELOG (212)).
		// amount:null (καμία πρόταση) vs amount:0 (πρόταση μηδέν) είναι δύο
		// διαφορετικές απαντήσεις σκόπιμα -- δες GuaranteeMatch (210) για γιατί.
		var guaranteeSuggestT;
		var guaranteeSuggestAmount = null;
		function fieldVal(name) {
			var el = root.querySelector('[name="' + name + '"]');
			return el ? el.value : '';
		}

		function refreshGuaranteeSuggestion() {
			var box = q('[data-guarantee-suggest]');
			var text = q('[data-guarantee-suggest-text]');
			var btn = q('[data-guarantee-suggest-use]');
			if (!box || !text || !btn) return;

			// Πριν διαλεγεί πάροχος δεν υπάρχει τι να προτείνεται -- ίδιο
			// gate με το refreshProviderFields()/providerName().
			if (!state.provider_id) {
				box.hidden = true; box.classList.remove('is-used');
				guaranteeSuggestAmount = null;
				refreshSalesScript();
				return;
			}

			clearTimeout(guaranteeSuggestT);
			guaranteeSuggestT = setTimeout(function () {
				var powerEl = root.querySelector('[name="agreed_power"]');
				var qs = '?provider_id=' + state.provider_id +
					'&program_id=' + (state.program_id || 0) +
					'&energy_type=' + encodeURIComponent(state.energy_type || 'power') +
					'&category=' + encodeURIComponent(state.category || 'home') +
					'&agreed_power=' + encodeURIComponent(powerEl ? powerEl.value : '') +
					// (329) Αέριο: ο πίνακας ΦΑ θέλει μετρητή, πληρωμή και είδος αίτησης.
					'&meter_type=' + encodeURIComponent(fieldVal('gas_meter_type')) +
					'&payment_method=' + encodeURIComponent(fieldVal('payment_method')) +
					'&activation_type=' + encodeURIComponent(state.activation_type || '') +
					// (431) Ρεύμα Protergia: ΚΟΤ / ευάλωτος έχει δική του εγγύηση.
					'&special_category=' + encodeURIComponent(fieldVal('eidiki_katigoria'));

				fetch(api('/guarantee/suggest') + qs, { headers: headers() })
					.then(function (r) { return r.json(); })
					.then(function (d) {
						box.classList.remove('is-used');
						// (329) Ο πίνακας ΦΑ μπορεί να πει «δεν προβλέπεται»: χωρίς
						// ποσό αλλά με λόγο -- φαίνεται, χωρίς κουμπί «Χρήση».
						var why = d && d.reason ? ' <span class="ecrm-guarantee-suggest__why">' + esc(d.reason) + '</span>' : '';
						if (d && d.ok && (d.amount === null || d.amount === undefined) && d.reason) {
							guaranteeSuggestAmount = null;
							text.innerHTML = why; btn.hidden = true; box.hidden = false; return;
						}
						if (!d || !d.ok || d.amount === null || d.amount === undefined) {
							box.hidden = true; guaranteeSuggestAmount = null; return;
						}
						guaranteeSuggestAmount = d.amount;
						text.innerHTML = 'Πρόταση: <span class="ecrm-guarantee-suggest__amt">' +
							fmtEuro(d.amount) + ' €</span>' + why;
						btn.hidden = false;
						box.hidden = false;
					})
					.catch(function () { box.hidden = true; guaranteeSuggestAmount = null; })
					// (331) Η εγγύηση μπαίνει στο «Τι λέω στον πελάτη».
					.then(refreshSalesScript, refreshSalesScript);
			}, 400);
		}

		// (332) Σωστό μέγεθος Picasso. Ο server ξέρει ποιο είναι το Πακέτο
		// Αναφοράς (Domain\Pricing\PackageFit)· εδώ μόνο το μήνυμα και η αλλαγή.
		var packageFitSeq = 0, packageFitTarget = null;
		function refreshPackageFit() {
			var box = q('[data-package-fit]');
			if (!box) return;
			var pid = state.program_id, kwhEl = q('[data-package-fit-kwh]');
			if (!pid || state.energy_type !== 'power') { box.hidden = true; return; }
			if (state.advice && state.advice.kwh && !kwhEl.value) { kwhEl.value = Math.round(state.advice.kwh); }
			if (!kwhEl.value && fieldVal('annual_kwh')) { kwhEl.value = fieldVal('annual_kwh'); }
			var kwh = +kwhEl.value || 0, seq = ++packageFitSeq;

			fetch(api('/programs/' + pid + '/package-fit') + '?kwh=' + encodeURIComponent(kwh), { headers: headers() })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (seq !== packageFitSeq) return;
					if (!d || !d.ok || !d.applies) { box.hidden = true; return; }
					box.hidden = false;
					var msg = q('[data-package-fit-msg]'), btn = q('[data-package-fit-switch]');
					packageFitTarget = null; btn.hidden = true;
					if (!kwh) { msg.textContent = 'Γράψε την κατανάλωση του χρόνου για να δεις αν ταιριάζει το μέγεθος.'; return; }
					if (d.fits) {
						msg.innerHTML = 'Για ' + Math.round(kwh).toLocaleString('el-GR') + ' kWh το <b>' + esc(d.chosen) + ' €</b> είναι το σωστό πακέτο.';
						box.classList.add('is-ok'); return;
					}
					box.classList.remove('is-ok');
					var s = d.settlement;
					msg.innerHTML = 'Για ' + Math.round(kwh).toLocaleString('el-GR') + ' kWh το σωστό πακέτο είναι <b>' + esc(d.reference.label) + ' €</b>. ' +
						'Με το ' + esc(d.chosen) + ' € ' + (s >= 0
							? 'θα πληρώνει λιγότερο τον μήνα, αλλά στην εκκαθάριση θα του έρθουν περίπου <b>+' + fmtEuro(s) + ' €</b> τον χρόνο.'
							: 'θα πληρώνει περισσότερο τον μήνα και θα του επιστρέφονται περίπου <b>' + fmtEuro(-s) + ' €</b> τον χρόνο.');
					if (d.reference.program_id) {
						packageFitTarget = d.reference.program_id;
						btn.textContent = 'Αλλαγή σε ' + d.reference.label + ' €';
						btn.hidden = false;
					} else {
						msg.innerHTML += ' <span class="ecrm-fit__na">Το ' + esc(d.reference.label) + ' € δεν έχει ακόμα έντυπο.</span>';
					}
				})
				.catch(function () { if (seq === packageFitSeq) box.hidden = true; });
		}

		// (331) «Τι λέω στον πελάτη». Οι γραμμές έρχονται από τον server
		// (Domain\Sales\SalesScript) για να λέγονται πάντα ίδια· εδώ μόνο
		// escape και **έντονα** → <b>.
		var salesScriptSeq = 0, salesScriptPlain = '';
		function refreshSalesScript() {
			refreshPackageFit();
			var box = q('[data-sales-script]');
			if (!box) return;
			var pid = state.program_id;
			if (!pid || ['power', 'gas'].indexOf(state.energy_type) < 0) { box.hidden = true; return; }

			var advice = state.advice && +state.advice.program_id === +pid ? state.advice.saving : '';
			var qs = '?payment_method=' + encodeURIComponent(fieldVal('payment_method')) +
				'&guarantee=' + encodeURIComponent(guaranteeSuggestAmount == null ? '' : guaranteeSuggestAmount) +
				'&saving=' + encodeURIComponent(advice == null ? '' : advice);
			var seq = ++salesScriptSeq;

			fetch(api('/programs/' + pid + '/script') + qs, { headers: headers() })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (seq !== salesScriptSeq) return;
					if (!d || !d.ok || !d.lines || !d.lines.length) { box.hidden = true; return; }
					q('[data-sales-script-label]').textContent = d.label || '';
					q('[data-sales-script-lines]').innerHTML = d.lines.map(function (l) {
						var html = esc(l.text).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>');
						return '<li class="is-' + (l.tone === 'warn' ? 'warn' : 'ok') + '"><span aria-hidden="true">' +
							(l.tone === 'warn' ? '!' : '✓') + '</span><span>' + html + '</span></li>';
					}).join('');
					q('[data-sales-script-note]').hidden = !d.missing_price;
					salesScriptPlain = d.plain || '';
					box.hidden = false;
				})
				.catch(function () { if (seq === salesScriptSeq) box.hidden = true; });
		}

		function fmtEuro(n) {
			return (Math.round(n * 100) / 100).toFixed(2).replace('.', ',');
		}

		// ---- ΤΚ→πόλη/νομός: πρόταση δίπλα στο πεδίο, «Χρήση» μόνο -- ΠΟΤΕ
		// αυτόματο γέμισμα. Μακέτα docs/UI-POSTAL-SUGGESTION.html, εγκεκριμένη
		// 03/09/2026 (CHANGELOG (216)). Τρία ανεξάρτητα μπλοκ (κατοικία/παροχή/
		// χρέωση) -- ίδιο keyed πρότυπο με το ADDR_PARTS/toggleAddr, γιατί το
		// q()/qa() είναι scoped στο ΟΛΟ root, όχι σε υπο-container.
		// nomos βρίσκεται σχεδόν πάντα (πλήρης πίνακας ΕΛ.ΤΑ., CHANGELOG (216))·
		// city είναι best-effort (grpostcodes, μερική κάλυψη) -- μπορεί να λείπει
		// χωρίς να λείπει ο νομός. «Χρήση» γεμίζει ό,τι βρέθηκε, ποτέ δεν μαντεύει.
		var TK_PARTS = ['cust', 'supply', 'billing'];
		var tkSuggestT = {};
		var tkSuggestData = {};

		function tkFieldPrefix(which) {
			return which === 'cust' ? '' : which + '_';
		}

		function refreshPostalSuggestion(which) {
			var box = root.querySelector('[data-tk-suggest="' + which + '"]');
			var text = root.querySelector('[data-tk-suggest-text="' + which + '"]');
			var btn = root.querySelector('[data-tk-suggest-use="' + which + '"]');
			if (!box || !text || !btn) return;

			var prefix = tkFieldPrefix(which);
			var postalEl = root.querySelector('[name="' + prefix + 'postal_code"]');
			var digits = (postalEl ? postalEl.value : '').replace(/\D+/g, '');

			if (digits.length !== 5) {
				box.hidden = true; box.classList.remove('is-used');
				tkSuggestData[which] = null;
				return;
			}

			clearTimeout(tkSuggestT[which]);
			tkSuggestT[which] = setTimeout(function () {
				fetch(api('/postal/suggest') + '?postal_code=' + encodeURIComponent(digits), { headers: headers() })
					.then(function (r) { return r.json(); })
					.then(function (d) {
						box.classList.remove('is-used');
						if (!d || !d.ok || (!d.city && !d.nomos)) {
							box.hidden = true; tkSuggestData[which] = null; return;
						}
						tkSuggestData[which] = { city: d.city || null, nomos: d.nomos || null };
						text.innerHTML = d.city
							? 'Πρόταση: <span class="ecrm-postal-suggest__city">' + esc(d.city) + '</span>' + (d.nomos ? ', ' + esc(d.nomos) : '')
							: 'Πρόταση: Νομός <span class="ecrm-postal-suggest__city">' + esc(d.nomos) + '</span>';
						btn.hidden = false;
						box.hidden = false;
					})
					.catch(function () { box.hidden = true; tkSuggestData[which] = null; });
			}, 400);
		}

		// «Χρήση»: η ΜΟΝΗ πράξη που γράφει στα πεδία, ξεχωριστά ανά μπλοκ -- το
		// ένα instance δεν αγγίζει ποτέ τα πεδία των άλλων δύο.
		TK_PARTS.forEach(function (which) {
			var btn = root.querySelector('[data-tk-suggest-use="' + which + '"]');
			if (!btn) return;
			btn.addEventListener('click', function () {
				var d = tkSuggestData[which];
				if (!d) return;
				var prefix = tkFieldPrefix(which);
				var box = root.querySelector('[data-tk-suggest="' + which + '"]');
				var text = root.querySelector('[data-tk-suggest-text="' + which + '"]');
				if (d.city) setField(prefix + 'city', d.city);
				if (d.nomos) setField(prefix + 'region', d.nomos);
				if (box && text) {
					box.classList.add('is-used');
					text.textContent = '✓ Χρησιμοποιήθηκε η πρόταση — μπορείς να την αλλάξεις';
				}
				btn.hidden = true;
			});
		});

		// Wiring: κάθε ΤΚ πεδίο ξεχωριστά, δεμένο μία φορά στο initForm -- σε
		// αντίθεση με την εγγύηση, η πρόταση ΤΚ δεν εξαρτάται από πάροχο/
		// πρόγραμμα, άρα δεν χρειάζεται κλήσεις σε 7 σημεία.
		TK_PARTS.forEach(function (which) {
			var prefix = tkFieldPrefix(which);
			var el = root.querySelector('[name="' + prefix + 'postal_code"]');
			if (el) {
				el.addEventListener('input', function () { refreshPostalSuggestion(which); });
				el.addEventListener('change', function () { refreshPostalSuggestion(which); });
			}
		});

		// ---- Duplicate check on ΑΦΜ / supply number ----
		var dupT;
		function checkDup() {
			var warn = q('[data-dupwarn]');
			if (!warn) return;
			var afmEl = root.querySelector('[name="afm"]'), supEl = root.querySelector('[name="supply_number"]');
			var afm = (afmEl ? afmEl.value : '').replace(/\D+/g, '');
			var supply = (supEl ? supEl.value : '').trim();
			if (afm.length < 9 && !supply) { warn.hidden = true; warn.innerHTML = ''; return; }
			clearTimeout(dupT);
			dupT = setTimeout(function () {
				var url = api('/contracts/duplicate') + '?afm=' + encodeURIComponent(afm) +
					'&supply=' + encodeURIComponent(supply) + (state.contract_id ? '&exclude=' + state.contract_id : '');
				fetch(url, { headers: headers() }).then(function (r) { return r.json(); }).then(function (d) {
					var m = (d && d.matches) || [];
					if (!m.length) { warn.hidden = true; warn.innerHTML = ''; return; }
					var rows = m.map(function (x) {
						// AUDIT 29/08: code and status_label are withheld by the API
						// (empty string) when !x.in_scope, but render defensively too --
						// an empty <strong></strong>/pill would still look like a bug.
						var code = x.in_scope ? ('<strong>' + esc(x.code) + '</strong> — ') : '';
						var status = x.in_scope
							? ' <span class="ecrm-pillstat">' + esc(x.status_label) + '</span>'
							: '';
						var who = x.in_scope ? (x.owner ? ' · ' + esc(x.owner) : '') : ' · άλλος συνεργάτης δικτύου';
						return '<li>' + code + esc(x.customer) + status + who +
							' <span class="ecrm-muted">(' + (x.match_on === 'afm' ? 'ίδιο ΑΦΜ' : 'ίδια παροχή') + ')</span></li>';
					}).join('');
					warn.innerHTML = '<div class="ecrm-dupwarn__head">⚠️ Πιθανή διπλοεγγραφή — βρέθηκαν ' + m.length +
						' υπάρχουσες συμβάσεις:</div><ul class="ecrm-dupwarn__list">' + rows + '</ul>' +
						'<div class="ecrm-dupwarn__note">Έλεγξέ το πριν συνεχίσεις — μπορεί να είναι ήδη καταχωρημένη.</div>';
					warn.hidden = false;
				// Best-effort: αν αποτύχει, απλά δεν εμφανίζεται η προειδοποίηση --
				// η ίδια η αποθήκευση θα ξανακάνει τον έλεγχο στον server.
				}).catch(function () {});
			}, 400);
		}

		var ADDR_PARTS = ['supply', 'billing'];
		var ADDR_FIELDS = ['street', 'street_no', 'postal_code', 'city', 'region'];

		var CUST_FIELDS = ['provider_ref','afm','doy','postal_code','first_name','last_name','father_name','company_name','adt','birth_date','region','city','street','street_no','phone','mobile','email','supply_number','meter_number','term_months','end_date','combo_energy_mobile','combo_energy_email','combo_mobile_mobile','combo_mobile_email'];

		function applyEdit(c) {
			if (!c) return;
			dirty = false;
			pricingKeptFor = parseInt(c.program_id, 10) || 0;
			state.contract_id = parseInt(c.id, 10) || 0;
			state.customer_id = parseInt(c.customer_id, 10) || 0;
			/* Το «Εξαγωγή με AI» γεννιέται disabled στο markup και το ξεκλειδώνει
			 * ΜΟΝΟ η renderFiles(), που ως τώρα έτρεχε μόνο όταν άλλαζαν αρχεία.
			 * Σε επεξεργασία υπάρχουσας αίτησης δεν έτρεχε ποτέ, οπότε το κουμπί
			 * έμενε κλειδωμένο και η εξαγωγή από ΑΠΟΘΗΚΕΥΜΕΝΑ έγγραφα -- ολόκληρο
			 * το νόημα του «συνδέσμου μου» -- ήταν απρόσιτη. */
			renderFiles();
			setStage(c.status);
			setChip('energy_type', c.energy_type); state.energy_type = c.energy_type || 'power';
			setChip('category', c.category); state.category = c.category || 'home';
			setChip('price_type', c.price_type); if (c.price_type) state.price_type = c.price_type;
			setChip('customer_type', c.customer_type); state.customer_type = c.customer_type || 'individual';
			setChip('activation_type', c.activation_type); if (c.activation_type) state.activation_type = c.activation_type;
			setChip('invoice_code', c.invoice_code); if (c.invoice_code) state.invoice_code = c.invoice_code;
			applyCustomerType();
			selectProviderForEdit(c.provider_id);
			state.program_id = c.program_id ? parseInt(c.program_id, 10) : null;
			renderPrograms();
			var sel = q('[data-program]'); if (sel && c.program_id) sel.value = c.program_id; showProgramNote();
			CUST_FIELDS.forEach(function (k) { setField(k, c[k], false, true); });
			ADDR_PARTS.forEach(function (which) {
				var cb = root.querySelector('[data-addr-same="' + which + '"]');
				if (!cb) return;
				// Contracts saved before these columns existed have no value;
				// they meant "the same", which is what the column defaults to.
				cb.checked = c[which + '_addr_same'] == null || !!Number(c[which + '_addr_same']);
				ADDR_FIELDS.forEach(function (p) { setField(which + '_' + p, c[which + '_' + p], false, true); });
				toggleAddr(cb);
			});
			// Editing shows what was actually recorded, not the default. A
			// contract saved before consent was captured must not look as
			// though it had been.
			var consentEl = q('[data-consent]');
			if (consentEl) consentEl.checked = !!c.consent_at;
			// (420) Οι σημειώσεις της αίτησης. Το collect() τις στέλνει ΠΑΝΤΑ, αλλά
			// εδώ δεν φορτώνονταν: κάθε επεξεργασία από τη φόρμα τις έσβηνε (και το
			// «Από lead: …», «Ανανέωση από …»). Βρέθηκε στους ελέγχους στο live, 18/11.
			var notesEl = q('[data-notes]');
			if (notesEl) notesEl.value = c.notes || '';
			if (c.extra) { Object.keys(c.extra).forEach(function (k) { setField(k, c.extra[k], false, true); }); }
			// (418) Ποια πεδία ήρθαν γεμάτα από τη βάση. Αν ο συνεργάτης τα αδειάσει,
			// το collect() τα στέλνει κενά, ώστε να σβηστούν. Πριν, ένα άδειο πεδίο
			// δεν στελνόταν καθόλου και η παλιά τιμή (λάθος email, επωνυμία)
			// ξαναεμφανιζόταν μετά την αποθήκευση.
			qa('.ecrm-input').forEach(function (i) {
				// (421) Και τα πεδία του σάκου `extra`: ο server πλέον συγχωνεύει.
				if (i.value) { i.setAttribute('data-loaded', '1'); } else { i.removeAttribute('data-loaded'); }
			});
			// «Πάνω στο έντυπο» (31/08): selectProvider()/sel.value= παραπάνω ΔΕΝ
			// στέλνουν 'change' -- τα μόνα σημεία που καλούν refreshProviderFields()
			// είναι το κλικ σε κάρτα παρόχου, το chip και το onchange του
			// dropdown προγράμματος, και applyEdit() δεν περνάει από κανένα τους.
			// Αποτέλεσμα: σε ΝΕΑ αίτηση δούλευε (ο χρήστης διαλέγει με το χέρι,
			// άρα κάποιο από τα τρία τρέχει πάντα), σε ΕΠΕΞΕΡΓΑΣΙΑ όχι -- ο
			// διακόπτης «Πάνω στο έντυπο» άνοιγε σε άδειο κουτί χωρίς ΚΑΝΕΝΑ
			// πεδίο, γιατί κανείς δεν είχε ζητήσει ποτέ positions/column_inputs
			// από το /forms/fields. Ίδιο σχήμα λάθους με το CHANGELOG (189)
			// docOverlayField() bug, διαφορετικό σημείο. Τρέχει ΕΔΩ, μετά τα
			// CUST_FIELDS/ADDR_FIELDS/extra, ώστε τα overlay input να γεμίσουν
			// με τις ΠΡΑΓΜΑΤΙΚΕΣ τιμές της αίτησης αντί για κενά.
			refreshProviderFields();
			refreshGuaranteeSuggestion();
			// mobile_offer lives in the extras bag and is only restored above —
			// applyCustomerType() ran earlier against whatever the select's
			// default was, so a saved Family/COMBO contract would reopen with
			// its own combo fields hidden. Re-run now that the real value is in
			// place; this also recomputes the read-only price boxes.
			applyMobileOffer();
			applyComboMobileOffer();
			renderFiber(); // (481) οι επιλογές fiber ήρθαν μόλις από το extra
			// Το setField() ψάχνει .ecrm-input και γράφει .value -- ένα checkbox
			// δεν έχει ούτε το ένα ούτε νόημα το άλλο, οπότε χωρίς αυτό εδώ μια
			// αίτηση με δεύτερο πρόσωπο θα ξανάνοιγε δηλώνοντας «ίδιο πρόσωπο»
			// και με τα τέσσερα πεδία κρυμμένα, ενώ οι τιμές τους θα ήταν μέσα.
			// Απούσα τιμή σημαίνει «ίδιο» -- ό,τι ίσχυε πριν υπάρξει το πεδίο.
			// Στάδιο 4 (05/09/2026): υπάρχουν πλέον ΔΥΟ τέτοια checkbox
			// (combo_energy_same στην κάρτα 6β, combo_mobile_same στην 6γ) --
			// διάβασε το καθένα από το ΔΙΚΟ ΤΟΥ όνομα, όχι καρφωμένο
			// 'combo_energy_same', ώστε και τα δύο να επαναφέρονται σωστά.
			root.querySelectorAll('[data-energy-same]').forEach(function (sameEl) {
				var savedSame = c.extra ? c.extra[sameEl.name] : null;
				sameEl.checked = savedSame == null || savedSame === '' || !!Number(savedSame);
				toggleEnergyPerson(sameEl);
			});
			renderVoltonPrograms();
			var titleEl = q('[data-form-title]'); if (titleEl) titleEl.textContent = 'Επεξεργασία Αίτησης';
			/* Σε ΕΠΕΞΕΡΓΑΣΙΑ ξεκλειδώνουν και τα τέσσερα βήματα αμέσως: η αίτηση
			 * υπάρχει ήδη, και το να ξαναπερπατήσει ο συνεργάτης έναν wizard για
			 * να αλλάξει ένα πεδίο είναι τιμωρία, όχι καθοδήγηση.
			 *
			 * ΠΟΥ ανοίγει το κρίνει το ΑΦΜ -- ο ΙΔΙΟΣ φύλακας που λίγο πιο κάτω
			 * αποφασίζει αν θα τρέξει η αυτόματη εξαγωγή, και σκόπιμα ο ίδιος:
			 * δύο κριτήρια για την ίδια ερώτηση («διαβάστηκαν τα έγγραφα;») θα
			 * διαφωνούσαν κάποια στιγμή χωρίς να το πει κανείς.
			 *
			 * - ΑΦΜ κενό -> βήμα 1. Τίποτα δεν έχει διαβαστεί· η εξαγωγή ξεκινά
			 *   σε λίγο και το status της ζει στο βήμα 2, ένα κλικ μακριά.
			 * - ΑΦΜ γεμάτο -> βήμα 3, τα στοιχεία του πελάτη. Το βήμα 2 δεν έχει
			 *   τι να προσφέρει: τα έγγραφα ανέβηκαν και διαβάστηκαν ήδη. Αίτηση
			 *   από τον «σύνδεσμό μου» φτάνει εδώ ακριβώς έτσι.
			 *
			 * Το βήμα 2 ΜΕΝΕΙ στη μπάρα και ξεκλείδωτο, και δεν είναι συμβιβασμός:
			 * είναι το ΜΟΝΑΔΙΚΟ σημείο σε όλη την εφαρμογή όπου ανεβαίνει
			 * έγγραφο -- η καρτέλα της αίτησης μόνο τα δείχνει. Αίτηση που
			 * ξεκινά από το μηδέν το χρειάζεται ολόκληρο.
			 *
			 * Το ΑΦΜ και όχι «έχει αρχεία»: το `c` έρχεται από ΔΥΟ δρόμους -- την
			 * καρτέλα (που φέρνει `files`) και τη λίστα (που δεν φέρνει). Σήμα
			 * που υπάρχει στον έναν δρόμο και λείπει στον άλλο παράγει αίτηση
			 * που ανοίγει αλλού ανάλογα με το πού πάτησες Επεξεργασία. */
			state.wmax = WSTEPS; goStep(readField('afm') ? 3 : 1, false);
			root.scrollIntoView ? root.scrollIntoView({ behavior: 'smooth', block: 'start' }) : window.scrollTo(0, 0);

			// 3β-Γ, 04/09/2026, δεύτερο σημείο: το ίδιο `c` που φέρνει η
			// καρτέλα/λίστα (ContractsReadController::show()/index()) κουβαλάει
			// πια signatures/comms_energy όταν χρειάζεται -- εδώ μόνο τα
			// κρατάμε και δείχνουμε τον επιλογέα, ίδιο μοτίβο με το dialog της
			// καρτέλας (ecrm-view-detail.js).
			state.signatures = c.signatures || null;
			state.sendComms = {
				mobile: c.comms || { sms: { ok: false }, email: { ok: false }, link: { ok: true } },
				energy: c.comms_energy || { sms: { ok: false, why: 'sms_energy_unsupported' }, email: { ok: false }, link: { ok: true } }
			};
			state.sendNames = {
				mobile: c.company_name || ((c.first_name || '') + ' ' + (c.last_name || '')).trim() || 'Πελάτης κινητής',
				energy: (c.extra && c.extra.combo_energy_name) || 'Πελάτης ενέργειας'
			};
			renderSignWho();

			/* Αυτόματη ανάγνωση των εγγράφων που έστειλε ο ΠΕΛΑΤΗΣ.
			 *
			 * Στη δημόσια υποβολή το AI δεν τρέχει ποτέ -- ανώνυμος δεν ξοδεύει
			 * credits. Εδώ όμως είμαστε στο άλλο άκρο: συνδεδεμένος πωλητής που
			 * μόλις άνοιξε την αίτηση. Το να πατάει κουμπί για κάτι που θα
			 * πατούσε ούτως ή άλλως είναι χαμένος χρόνος, και ο χρόνος ήταν
			 * όλος ο λόγος που φτιάχτηκε ο «σύνδεσμός μου».
			 *
			 * ΔΥΟ φύλακες κόστους, γιατί η κλήση πληρώνεται:
			 *
			 * - Τρέχει μόνο αν το ΑΦΜ είναι ΚΕΝΟ. Γεμάτη αίτηση δεν έχει τίποτα
			 *   να κερδίσει από δεύτερη ανάγνωση.
			 * - Αν η αίτηση δεν έχει έγγραφα πελάτη, ο server απαντά 404 πριν
			 *   φτάσει σε μοντέλο: ένα ταξίδι δικτύου, μηδέν κόστος.
			 *
			 * ΜΟΝΟ το ΑΦΜ, και όχι «ΑΦΜ ΚΑΙ Επώνυμο» όπως ήταν στην πρώτη
			 * γραφή: η μετατροπή υποψηφίου γράφει ΠΑΝΤΑ όνομα/επώνυμο από το
			 * lead, οπότε το Επώνυμο δεν είναι ποτέ κενό -- και ο φύλακας
			 * έκοβε την αυτόματη εξαγωγή ακριβώς στην περίπτωση για την οποία
			 * φτιάχτηκε. Το ΑΦΜ αντίθετα δεν το γράφει καμία διαδρομή πλην της
			 * εξαγωγής ή του χεριού, άρα «κενό ΑΦΜ» σημαίνει πράγματι «δεν έχει
			 * διαβαστεί τίποτα ακόμα».
			 *
			 * Με auto=true, ώστε η setField() να μην πατάει ό,τι υπάρχει ήδη. */
			if (state.contract_id && !readField('afm')) {
				setTimeout(function () { runExtraction(true); }, 400);
			}
		}

		function resetForm() {
			pricingKeptFor = 0;
			dirty = false;
			state.contract_id = 0; state.customer_id = 0; state.extracted_json = null;
			state.advice = null;
			var fitKwh = q('[data-package-fit-kwh]'); if (fitKwh) fitKwh.value = '';
			state.request_id = requestId();
			// (279) Αν το άνοιγμα μιας επεξεργασίας φάρδυνε προσωρινά τη λίστα
			// (ensureProviderVisible()) για να δείξει έναν πάροχο που ο χρήστης
			// έχει πλέον χάσει, μια ΝΕΑ αίτηση δεν πρέπει να τον ξαναδείχνει --
			// η αποθήκευση θα την απέρριπτε ούτως ή άλλως, αλλά το κουμπί δεν
			// έχει λόγο να υπάρχει καν. providersLoaded ξαναγίνεται true αμέσως
			// μόλις απαντήσει το fetch· ώσπου τότε η λίστα μένει όπως ήταν.
			if (providersWidened) {
				providersWidened = false;
				fetch(api('/providers'), { headers: headers() })
					.then(function (r) { return r.json(); })
					.then(function (d) {
						programsCache = d.programs || []; providersCache = d.providers || [];
						renderProviders(providersCache); renderVoltonPrograms(); renderPrograms();
					})
					.catch(function () {});
			}
			state.provider_id = null; state.program_id = null; state.invoice_code = null; state.activation_type = null;
			state.energy_type = 'power'; state.category = 'home'; state.price_type = 'fixed'; state.customer_type = 'individual';
			state.files = []; state.filesUploaded = false;
			// A new application must read its own documents, even if they
			// happen to be named like the previous customer's.
			extractedFor = ''; clearTimeout(autoTimer);
			qa('.ecrm-input').forEach(function (i) { i.value = ''; i.removeAttribute('data-loaded'); });
			// A new application starts with both addresses assumed identical,
			// which is the common case and matches the column defaults.
			root.querySelectorAll('[data-addr-same]').forEach(function (cb) {
				cb.checked = true; toggleAddr(cb);
			});
			TK_PARTS.forEach(function (which) {
				var box = root.querySelector('[data-tk-suggest="' + which + '"]');
				if (box) { box.hidden = true; box.classList.remove('is-used'); }
				tkSuggestData[which] = null;
			});
			// Back to ticked for the next application, matching the markup —
			// otherwise an agent who unticked it once carries that across every
			// contract they enter for the rest of the session.
			var consentReset = q('[data-consent]'); if (consentReset) consentReset.checked = true;
			qa('.ecrm-provider').forEach(function (x) { x.classList.remove('is-on'); });
			var lab = q('[data-selprov]'); if (lab) lab.textContent = '';
			// reset chips to defaults (first chip of each group except where default known)
			var defs = { energy_type: 'power', category: 'home', price_type: 'fixed', customer_type: 'individual' };
			qa('.ecrm-chips').forEach(function (group) {
				var f = group.getAttribute('data-field');
				group.querySelectorAll('.ecrm-chip').forEach(function (b) {
					b.classList.toggle('is-on', defs[f] != null && b.getAttribute('data-val') === defs[f]);
				});
			});
			applyCustomerType(); renderPrograms();
			var titleEl = q('[data-form-title]'); if (titleEl) titleEl.textContent = 'Δημιουργία Αίτησης';
			var notes = q('[data-notes]'); if (notes) notes.value = '';
			var fl = q('[data-filelist]'); if (fl) fl.innerHTML = '';
			// Last, because it reads state.contract_id, which the first line
			// of this function has just cleared.
			setStage('');
			// Νέα αίτηση: καμία υπογραφή ακόμα, ο επιλογέας ρόλου κρύβεται.
			state.signatures = null; state.sendComms = null; state.sendNames = null; state.sendRole = 'mobile';
			renderSignWho();
			// Νέα αίτηση: πίσω στο πρώτο βήμα, και τα υπόλοιπα ξανακλειδώνουν.
			state.wmax = 1; goStep(1, false);
		}

		_adviceFn = function (a) {
			state.advice = a || null;
			// (335) Η κατανάλωση της πρότασης μένει στην αίτηση (annual_kwh).
			var kwhField = root.querySelector('[name="annual_kwh"]');
			if (kwhField && a && a.kwh && !kwhField.value) { kwhField.value = Math.round(a.kwh); }
			refreshSalesScript();
		};
		_editFn = applyEdit; _resetFn = resetForm; _isDirtyFn = function () { return dirty; };

		// dropzone
		var drop = q('[data-drop]'), input = q('[data-files]'), pick = q('[data-pick]'), extractBtn = q('[data-extract]');
		var camera = q('[data-camera]'), cameraBtn = q('[data-camera-pick]');

		function guessKind(name) {
			var n = name.toLowerCase();
			if (/(λογαριασμ|bill|invoice|παροχ)/.test(n)) return 'provider_bill';
			if (/(ταυτοτητ|id|adt|passport|διαβατ)/.test(n)) return 'id_card';
			return 'other';
		}
		// A photo of an ID card off a phone is 4000×3000 and several megabytes.
		// All of it is uploaded, base64-encoded, and sent — and then scaled
		// down anyway, because the model caps images at 1568px on its longest
		// edge. Everything above that costs upload time and nothing else,
		// which on a phone in someone's living room is most of the wait.
		//
		// 1600 leaves the cap intact while making a five-megabyte photo about
		// three hundred kilobytes. PDFs are left alone: a canvas cannot read
		// them, and they are already small.
		var MAX_EDGE = 1600;

		// How many files are still being scaled. The automatic reading waits
		// for zero: firing at 1.2s while a large photo is still shrinking
		// would upload the original and undo the whole point.
		var shrinking = 0;

		function shrink(file) {
			if (!/^image\/(jpeg|png)$/.test(file.type) || file.size < 400 * 1024) {
				return Promise.resolve(file);
			}

			return new Promise(function (resolve) {
				var url = URL.createObjectURL(file);
				var img = new Image();

				// Any failure hands back the original: a document that uploads
				// slowly beats a document that never arrives.
				img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
				img.onload = function () {
					URL.revokeObjectURL(url);
					var scale = Math.min(1, MAX_EDGE / Math.max(img.width, img.height));
					if (scale === 1) { resolve(file); return; }

					var canvas = document.createElement('canvas');
					canvas.width = Math.round(img.width * scale);
					canvas.height = Math.round(img.height * scale);
					canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);

					canvas.toBlob(function (blob) {
						if (!blob || blob.size >= file.size) { resolve(file); return; }
						resolve(new File([blob], file.name, { type: 'image/jpeg' }));
					}, 'image/jpeg', 0.85);
				};
				img.src = url;
			});
		}

		// firstPages() / storedForAi(): στο AI πάνε μόνο οι πρώτες σελίδες
		// των PDF. Ζουν στο ecrm-ai-docs.js, κοινά με την καρτέλα και τα leads.

		// (340) Έλεγχος φωτογραφίας: «θολή / σκοτεινή / μικρή» με «Ξαναβγάλε
		// την» ή «Κράτα την». `retakeAt`: ποια γραμμή αντικαθιστά η επόμενη
		// λήψη. `fromCamera`: η τελευταία προσθήκη ήρθε από την κάμερα, άρα
		// δείχνεται το «Επόμενη σελίδα». docs/UI-SCAN-QUALITY.html.
		var retakeAt = -1;
		var fromCamera = false;

		function addFiles(fileList, camera) {
			fromCamera = !!camera;
			var accepted = Array.prototype.filter.call(fileList, function (f) {
				return /\.(pdf|jpe?g|png)$/i.test(f.name)
					|| ['application/pdf', 'image/jpeg', 'image/png'].indexOf(f.type) > -1;
			}).slice(0, Math.max(0, 10 - state.files.length));

			if (!accepted.length) return;

			// Shrinking is asynchronous, so the list is drawn twice: once with
			// the originals so the agent sees them land, once when they are
			// ready. Without the first pass the drop zone looks broken.
			accepted.forEach(function (f, n) {
				var item = { file: f, kind: guessKind(f.name) };
				// «Ξαναβγάλε την»: η νέα λήψη μπαίνει στη θέση της παλιάς, με το
				// είδος που είχε ήδη διαλέξει ο πωλητής.
				if (camera && n === 0 && retakeAt > -1 && state.files[retakeAt]) {
					item.kind = state.files[retakeAt].kind;
					state.files.splice(retakeAt, 1, item);
				} else {
					state.files.push(item);
				}
			});
			retakeAt = -1;
			shrinking += accepted.length;
			renderFiles();

			Promise.all(accepted.map(function (f) {
				// Ο έλεγχος στο ΑΡΧΙΚΟ αρχείο: το «μικρή» αφορά τη λήψη, όχι το
				// αντίγραφο που μίκρυνε το shrink().
				return Promise.all([shrink(f), firstPages(f), checkPhoto(f)]).then(function (r) {
					var entry = state.files.filter(function (i) { return i.file === f; })[0];
					if (entry) { entry.file = r[0]; entry.forAi = r[1]; entry.check = r[2]; }
					shrinking--;
				});
			})).then(renderFiles);
		}
		function renderFiles() {
			var ul = q('[data-filelist]'); ul.innerHTML = '';
			state.files.forEach(function (item, i) {
				var li = document.createElement('li'); li.className = 'ecrm-fileitem';
				var kindOpts = [
					['id_card', 'Ταυτότητα/Διαβατήριο'],
					['provider_bill', 'Λογαριασμός παρόχου'],
					['telecom_bill', 'Λογαριασμός τηλεφωνίας'],
					['authorization', 'Εξουσιοδότηση'],
					['residence', 'Αποδεικτικό κατοικίας'],
					['e9', 'Ε9 / ακινήτου'],
					['death_cert', 'Πιστοποιητικό θανάτου'],
					['heir_cert', 'Εγγυτέρων συγγενών'],
					['gemi', 'ΓΕΜΗ / Καταστατικό'],
					['iban', 'IBAN'],
					// (432) Όσα ζητά η Protergia.
					['meter_photo', 'Φωτογραφία μετρητή'],
					['lease', 'Μισθωτήριο'],
					['connection_contract', 'Σύμβαση σύνδεσης ΔΕΔΔΗΕ/ΕΔΑ'],
					['kad', 'Έναρξη / ΚΑΔ'],
					['fek', 'ΦΕΚ εκπροσώπησης'],
					['payment_proof', 'Απόδειξη εξόφλησης'],
					['installments', 'Δοσολόγιο'],
					['manager_decl', 'ΥΔ διαχειριστή'],
					['signed_form', 'Υπογεγραμμένη αίτηση'],
					['other', 'Άλλο']
				];
				var kindSel = '<select class="ecrm-kind" data-i="' + i + '">' +
					kindOpts.map(function (o) { return '<option value="' + o[0] + '"' + (item.kind === o[0] ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') +
					'</select>';
				// The name of a file the user just picked themselves, so this was
				// only ever self-inflicted — but an unescaped name is an unescaped
				// name, and the guard test does not grant exceptions for intent.
				var qa = '';
				var problems = item.check && item.check.problems ? item.check.problems : [];
				if (problems.length && !item.kept) {
					li.classList.add('has-qa');
					qa = '<div class="ecrm-fileitem__qa" role="status">' +
						problems.map(function (p) { return '<b>' + esc(p.text) + '</b>'; }).join(' ') +
						'<span class="ecrm-fileitem__qabar">' +
						(camera ? '<button type="button" class="ecrm-btn ecrm-btn--primary ecrm-btn--sm" data-qa-retake="' + i + '">Ξαναβγάλε την</button>' : '') +
						'<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-qa-keep="' + i + '">Κράτα την όπως είναι</button>' +
						'</span></div>';
				} else if (item.check && item.check.checked && !problems.length) {
					li.classList.add('has-ok');
					qa = '<span class="ecrm-fileitem__ok">✓ Ευανάγνωστη</span>';
				}
				li.innerHTML = '<span class="ecrm-fileitem__name">' + esc(item.file.name) + '</span>' + kindSel +
					'<button type="button" class="ecrm-fileitem__rm" data-i="' + i + '">✕</button>' + qa;
				ul.appendChild(li);
			});
			// «Επόμενη σελίδα»: μετά από λήψη, η κάμερα ξανά με ένα πάτημα (πίσω
			// όψη ταυτότητας, δεύτερη σελίδα λογαριασμού).
			if (camera && fromCamera && state.files.length && state.files.length < 10) {
				var next = document.createElement('li');
				next.className = 'ecrm-fileitem ecrm-fileitem--next';
				next.innerHTML = '<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-next-page>Επόμενη σελίδα</button>';
				ul.appendChild(next);
				next.querySelector('[data-next-page]').addEventListener('click', function () { retakeAt = -1; camera.click(); });
			}
			ul.querySelectorAll('[data-qa-retake]').forEach(function (b) {
				b.addEventListener('click', function () { retakeAt = parseInt(this.getAttribute('data-qa-retake'), 10); camera.click(); });
			});
			ul.querySelectorAll('[data-qa-keep]').forEach(function (b) {
				b.addEventListener('click', function () { state.files[this.getAttribute('data-qa-keep')].kept = true; renderFiles(); });
			});
			// Changing what a document *is* changes how it should be read, so
			// it re-arms the automatic pass exactly like adding a file does.
			ul.querySelectorAll('.ecrm-kind').forEach(function (s) { s.addEventListener('change', function () { state.files[this.getAttribute('data-i')].kind = this.value; scheduleExtraction(); }); });
			ul.querySelectorAll('.ecrm-fileitem__rm').forEach(function (b) { b.addEventListener('click', function () { state.files.splice(parseInt(this.getAttribute('data-i'), 10), 1); renderFiles(); }); });
			// Ενεργό και χωρίς νεοδιαλεγμένα αρχεία, όταν η αίτηση υπάρχει ήδη:
			// τα έγγραφα μπορεί να τα έστειλε ο ΠΕΛΑΤΗΣ από τον δημόσιο σύνδεσμο.
			extractBtn.disabled = state.files.length === 0 && !state.contract_id;
			scheduleExtraction();
		}

		pick.addEventListener('click', function () { input.click(); });
		drop.addEventListener('click', function (e) { if (e.target === drop || e.target.classList.contains('ecrm-drop__title') || e.target.classList.contains('ecrm-drop__icon')) input.click(); });
		drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
		input.addEventListener('change', function () { addFiles(this.files); this.value = ''; });
		// Ίδιο addFiles() με το κανονικό input — η φωτογραφία περνά από το ίδιο
		// shrink() πριν ανέβει, όπως κάθε άλλο αρχείο.
		if (camera && cameraBtn) {
			cameraBtn.addEventListener('click', function () { retakeAt = -1; camera.click(); });
			camera.addEventListener('change', function () {
				// Ακύρωση της κάμερας: καμία αντικατάσταση δεν εκκρεμεί πια.
				if (!this.files || !this.files.length) { retakeAt = -1; return; }
				addFiles(this.files, true); this.value = '';
			});
		}
		['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-drag'); }); });
		['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-drag'); }); });
		drop.addEventListener('drop', function (e) { if (e.dataTransfer && e.dataTransfer.files) addFiles(e.dataTransfer.files); });

		// extraction
		//
		// It starts by itself as soon as the documents settle, instead of
		// waiting for the button. The reading takes seconds no matter what we
		// do; what we can decide is whether the agent spends them watching a
		// spinner or choosing the provider and typing the customer's name. By
		// the time they reach the fields, these are usually already filled.
		//
		// The button stays: it is how you re-read after swapping a document,
		// and how you insist when the automatic pass left something out.
		var extractionRunning = false;
		var extractedFor = '';
		var autoTimer = null;
		var skipAutoOnce = false;

		// (328) «Νέα αίτηση με αυτό» από την πρόταση: ο λογαριασμός μπαίνει
		// στα έγγραφα με το σωστό είδος, χωρίς να ξαναδιαβαστεί.
		_attachFn = function (files, kind) {
			var list = Array.prototype.slice.call(files || []);
			if (!list.length) return;
			skipAutoOnce = true;
			addFiles(list);
			state.files.forEach(function (item) { if (kind && list.indexOf(item.file) > -1) { item.kind = kind; } });
			renderFiles();
		};

		// Identity of the current document set, so an automatic pass never
		// repeats over files it has already read.
		function filesSignature() {
			// Χωρίς νεοδιαλεγμένα αρχεία, ταυτότητα του συνόλου είναι η ίδια η
			// αίτηση: τα έγγραφα κάθονται ήδη στον διακομιστή.
			if (!state.files.length) { return state.contract_id ? 'contract:' + state.contract_id : ''; }
			return state.files.map(function (i) {
				return i.file.name + ':' + i.file.size + ':' + i.kind;
			}).join('|');
		}

		function scheduleExtraction() {
			clearTimeout(autoTimer);
			if (!state.files.length || shrinking > 0) return;
			// (328) Λογαριασμός που ήρθε από την πρόταση: τον έχει ήδη διαβάσει
			// το AI και τα πεδία είναι γεμάτα. Δεύτερη αυτόματη ανάγνωση θα
			// πλήρωνε ξανά για τα ίδια· το κουμπί μένει για όποιον τη θέλει.
			if (skipAutoOnce) { skipAutoOnce = false; extractedFor = filesSignature(); return; }
			if (filesSignature() === extractedFor) return;
			// Long enough for someone dropping three files in a row to end up
			// with one reading rather than three.
			autoTimer = setTimeout(function () { runExtraction(true); }, 1200);
		}

		function runExtraction(auto) {
			if ((!state.files.length && !state.contract_id) || extractionRunning) return;
			var signature = filesSignature();
			if (auto && signature === extractedFor) return;
			extractionRunning = true;
			extractedFor = signature;

			var statusEl = q('[data-ai-status]');
			extractBtn.disabled = true; extractBtn.classList.add('is-loading');
			statusEl.textContent = auto ? 'Διαβάζονται τα έγγραφα…' : 'Ανάλυση εγγράφων με AI…';
			// The queue lives here rather than on the server: the browser is
			// already holding the files, so waiting for a free slot costs
			// nothing and keeps identity documents off the server's disk.
			// A 503 with retry_after means "not now", not "failed".
			var waited = 0;
			// Έγγραφα που έστειλε ο πελάτης: ο browser τα κατεβάζει και κόβει τα
			// PDF πριν τα στείλει (storedForAi). Αν δεν γίνει, null, και ο server
			// τα διαβάζει ολόκληρα όπως πριν.
			var stored = null;
			function send() {
				var fd = new FormData();
				if (state.files.length) {
					state.files.forEach(function (item) { fd.append('files[]', item.forAi || item.file); fd.append('kinds[]', item.kind); });
				} else if (stored && stored.length) {
					stored.forEach(function (item) { fd.append('files[]', item.file); fd.append('kinds[]', item.kind); });
					fd.append('contract_id', String(state.contract_id));
				} else {
					/* Καμία επιλογή αρχείων: τα έγγραφα είναι ήδη στον διακομιστή
					 * -- τα έστειλε ο πελάτης από τον «σύνδεσμό μου» και
					 * ακολούθησαν στη μετατροπή. Στέλνεται μόνο το id· ο server
					 * ελέγχει την εμβέλεια και διαβάζει από τον δίσκο. */
					fd.append('contract_id', String(state.contract_id));
				}
				return fetch(api('/extract'), { method: 'POST', headers: headers(false), body: fd })
					.then(function (r) { return r.json(); })
					.then(function (d) {
						if (d && d.queued) {
							var wait = Math.max(2, parseInt(d.retry_after, 10) || 8);
							waited += wait;
							// Give up rather than retry forever; four minutes is
							// past the point where something is actually wrong.
							if (waited > 240) { return { ok: false, error: 'Η εξαγωγή αργεί υπερβολικά. Δοκίμασε ξανά σε λίγο.' }; }
							statusEl.textContent = 'Στη σειρά… (' + waited + 's)';
							return new Promise(function (resolve) {
								setTimeout(function () { resolve(send()); }, wait * 1000);
							});
						}
						return d;
					});
			}

			var prepared = (!state.files.length && state.contract_id)
				? storedForAi({ contract_id: state.contract_id }).then(function (list) { stored = list; })
				: Promise.resolve();

			prepared.then(send)
				.then(function (d) {
					if (!d || !d.ok) {
						statusEl.textContent = '';
						// A failed automatic pass may be retried by the button.
						if (auto) { extractedFor = ''; }
						// Σιωπηλά ΜΟΝΟ όταν δεν έδωσε κανείς αρχεία: τότε η
						// αυτόματη διαδρομή ψάχνει έγγραφα στην αίτηση, και «δεν
						// υπάρχουν» είναι το κανονικό. Όταν ο συνεργάτης έριξε
						// αρχείο και δεν διαβάστηκε, πρέπει να το μάθει — μέχρι
						// τις 29/09 έβλεπε το «Διαβάζονται…» να σβήνει και τίποτα.
						if (auto && !state.files.length) { return; }
						toast(((d && d.error) || 'Η ανάγνωση απέτυχε.') + ' Συμπλήρωσε με το χέρι ή ξαναδοκίμασε.', false);
						return;
					}
					var filled = 0;
					Object.keys(d.data || {}).forEach(function (k) {
						if (d.data[k]) { setField(k, d.data[k], auto); filled++; }
						if (k === 'invoice_code' && d.data[k]) {
							var gi = root.querySelector('.ecrm-chips[data-field="invoice_code"]');
							if (gi) gi.querySelectorAll('.ecrm-chip').forEach(function (b) {
								var on = b.getAttribute('data-val') === d.data[k];
								b.classList.toggle('is-on', on); if (on) state.invoice_code = d.data[k];
							});
							dropUnfitProgram(); renderPrograms();
						}
						if (k === 'customer_type' && d.data[k]) { setReadCustomerType(d.data[k]); }
					});
					state.extracted_json = JSON.stringify(d.data);
					statusEl.textContent = '';
					toast('Συμπληρώθηκαν ' + filled + ' πεδία. Έλεγξέ τα πριν την οριστικοποίηση.');
					checkDup();
					refreshKbDocs();
				})
				.catch(function () {
					statusEl.textContent = '';
					if (auto) { extractedFor = ''; return; }
					// Σιωπηλά στην αυτόματη διαδρομή: τρέχει χωρίς να τη ζητήσει
					// κανείς, και «αίτηση χωρίς έγγραφα» δεν είναι σφάλμα του
					// χρήστη -- είναι η κανονική περίπτωση.
					toast('Σφάλμα δικτύου στην εξαγωγή.', false);
				})
				.finally(function () {
					extractionRunning = false;
					extractBtn.disabled = state.files.length === 0 && !state.contract_id;
					extractBtn.classList.remove('is-loading');
				});
		}

		// The button re-reads what is there, overwriting: it is a deliberate
		// "use what you find", unlike the automatic pass.
		extractBtn.addEventListener('click', function () { runExtraction(false); });

		// save
		function uploadFiles() {
			if (!state.contract_id || !state.files.length || state.filesUploaded) return;
			var fd = new FormData();
			state.files.forEach(function (item) { fd.append('files[]', item.file); fd.append('kinds[]', item.kind); });
			fetch(api('/contracts/' + state.contract_id + '/files'), { method: 'POST', headers: headers(false), body: fd })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (!d || !d.ok) { return; }
					var note = rejectedNote(d.rejected);
					if (d.saved) {
						state.filesUploaded = true;
						toast('Αποθηκεύτηκαν ' + d.saved + ' έγγραφα στη σύμβαση.' + (note ? ' ' + note : ''), !note);
					} else if (note) {
						toast(note, false);
					}
				})
				.catch(function () {
					/* Η μισή αποτυχία που έτρωγε ταυτότητες: η σύμβαση ΕΧΕΙ
					 * γραφτεί, τα έγγραφα όχι. Πριν από την ουρά (260) εδώ
					 * υπήρχε μόνο ένα toast -- και επειδή το `dirty` είχε ήδη
					 * μηδενιστεί από την επιτυχή αποθήκευση, ούτε το
					 * beforeunload προειδοποιούσε. Η φωτογραφία της
					 * ταυτότητας χανόταν οριστικά, online, χωρίς κανένα
					 * offline σενάριο. */
					enqueueFiles(state.contract_id, state.files, state.request_id).then(function (r) {
						toast(r && r.ok
							? 'Τα έγγραφα μπήκαν σε ουρά — θα σταλούν μόλις γυρίσει το δίκτυο.'
							: ((r && r.reason) || 'Τα έγγραφα δεν ανέβηκαν — σφάλμα δικτύου.'), !!(r && r.ok));
					});
				});
		}

		/*
		 * Which save actions this stage allows, and the status the form is on.
		 *
		 * ContractStatus lets nothing move TO draft, and only draft move to
		 * new. So "Προσωρινή Αποθήκευση" and "Οριστικοποίηση" are legal in
		 * exactly one case — unsaved, or still a draft — and past that the only
		 * honest action is saving fields without touching the stage. The server
		 * refuses the rest with 409 since 2026-08-16; this is so the agent is
		 * never offered a button that will be refused.
		 */
		/* --- Ο wizard: τέσσερα βήματα, όπως B1-B4 του UX kit -------------------
		 *
		 * Η ΙΔΙΟΤΗΤΑ ΠΟΥ ΤΟΝ ΚΑΝΕΙ ΑΣΦΑΛΗ, και γιατί δεν χρειάστηκε ούτε μία
		 * γραμμή backend: το collect() διαβάζει ΟΛΑ τα `.ecrm-input` του root,
		 * ανεξάρτητα από το αν φαίνονται. Τα βήματα κρύβονται με `hidden` πάνω
		 * σε wrapper· καμία τιμή δεν σβήνεται, κανένα πεδίο δεν φεύγει από το
		 * DOM. Το payload είναι ΤΟ ΙΔΙΟ είτε ο agent στέκεται στο βήμα 1 είτε
		 * στο 4 — άρα ο server, τα 864 unit και τα 297 integration tests
		 * βλέπουν ακριβώς ό,τι έβλεπαν πριν.
		 *
		 * Και ο δεύτερος μηχανισμός απόκρυψης δεν πειράζεται: τα
		 * applyCustomerType() / applyEnergyType() παίζουν με `style.display`
		 * ΜΕΣΑ στα βήματα. Γονιός κρυμμένος -> αόρατα τα παιδιά· γονιός ορατός
		 * -> κάθε παιδί υπακούει στο δικό του display. Συνθέτονται, δεν
		 * ανταγωνίζονται.
		 */
		var WSTEPS = 4;

		function paintWizard() {
			qa('[data-wstep]').forEach(function (p) {
				p.hidden = parseInt(p.getAttribute('data-wstep'), 10) !== state.wstep;
			});
			qa('[data-wgo]').forEach(function (b) {
				var n = parseInt(b.getAttribute('data-wgo'), 10);
				b.classList.toggle('is-on', n === state.wstep);
				b.classList.toggle('is-done', n < state.wstep);
				b.disabled = n > state.wmax;
				if (n === state.wstep) b.setAttribute('aria-current', 'step');
				else b.removeAttribute('aria-current');
			});
			paintFoot();
			updateSummary();
		}

		/* «Γρήγορη σύνοψη» -- πλαϊνή κάρτα, ζητήθηκε ρητά 30/08. Καθαρή ανάγνωση
		 * του state/DOM, καμία δική της κλήση στο δίκτυο: ό,τι ήδη υπάρχει στη
		 * φόρμα, ξαναδιαβασμένο. Καλείται από το paintWizard() (κάθε αλλαγή
		 * βήματος + το αρχικό render) και από τους delegated listeners πιο κάτω
		 * (κάθε πληκτρολόγηση/επιλογή/κλικ σε chip), ώστε το "ενημερώνεται
		 * αυτόματα" της υποτιτλοποίησης να είναι κυριολεκτικό.
		 *
		 * Τα πέντε checks αντιγράφουν το ΙΔΙΟ κριτήριο με το .ecrm-rcheck της
		 * κάρτας σύμβασης (ecrm-view-detail.js) όπου συμπίπτουν τα πεδία --
		 * ΑΦΜ/ΑΔΤ, στοιχεία ταυτότητας -- ώστε ο συνεργάτης να μη μαθαίνει δύο
		 * διαφορετικά «τι σημαίνει έτοιμο» στο ίδιο ταξίδι. */
		function summaryCustomerName() {
			if (state.customer_type === 'company') return readField('company_name');
			return (readField('first_name') + ' ' + readField('last_name')).trim();
		}

		function updateSummary() {
			// (524) ΔΕΗ: υπογραφή μόνο σε χαρτί. Ο server αρνείται το ίδιο (PaperSignature).
			var onPaper = isDeiProvider();
			qa('[data-act="email"], [data-act="livelink"]').forEach(function (b) { b.hidden = onPaper; });
			var box = root.querySelector('[data-summary]');
			if (!box) return;

			var rows = {
				customer: summaryCustomerName(),
				region: readField('region') || readField('city'),
				provider: providerName(),
				program: programName()
			};
			Object.keys(rows).forEach(function (key) {
				var el = box.querySelector('[data-sum="' + key + '"]');
				if (!el) return;
				var val = rows[key];
				el.textContent = val || '\u2014';
				el.classList.toggle('is-empty', !val);
			});

			var isCompany = state.customer_type === 'company';
			var checks = [
				{ key: 'providerProgram', ok: !!(state.provider_id && state.program_id) },
				{ key: 'identity', ok: isCompany ? !!readField('company_name') : !!(readField('first_name') && readField('last_name')) },
				{ key: 'afmAdt', ok: isCompany ? !!readField('afm') : !!(readField('afm') && readField('adt')) },
				{ key: 'address', ok: !!(readField('region') && readField('city') && readField('street')) },
				{ key: 'contact', ok: !!(readField('phone') || readField('mobile')) }
			];
			checks.forEach(function (c) {
				var li = box.querySelector('[data-sumcheck="' + c.key + '"]');
				if (!li) return;
				li.classList.toggle('is-ok', c.ok);
				var mark = li.querySelector('.ecrm-rcheck__m');
				if (mark) mark.textContent = c.ok ? '\u2713' : '\u25cb';
			});

			var done = checks.filter(function (c) { return c.ok; }).length;
			var pct = Math.round(done / checks.length * 100);
			var fill = box.querySelector('[data-sum-fill]');
			if (fill) fill.style.width = pct + '%';
			var pctEl = box.querySelector('[data-sum-pct]');
			if (pctEl) pctEl.textContent = pct + '%';

			var foot = box.querySelector('[data-sum-step]');
			if (foot) foot.textContent = '\u0392\u03ae\u03bc\u03b1 ' + state.wstep + ' \u03b1\u03c0\u03cc ' + WSTEPS;

			if (isSignature()) paintSigReview(rows, checks);
		}

		/* (358c) Νέα εμφάνιση, Βήμα 4 «Έλεγχος και υπογραφή». Mockup:
		 * docs/UI-STEP4-FRESH.html, κατεύθυνση Α «Το έγγραφο» (εγκρίθηκε 11/11,
		 * «τα icons κάν' τα premium»).
		 *
		 * Αριστερά η αίτηση σαν χαρτί, με τα στοιχεία γραμμένα πάνω της· ό,τι
		 * λείπει είναι κενή γραμμή «Συμπλήρωσε …» που πάει στο βήμα του. Τα
		 * κριτήρια είναι τα ΙΔΙΑ πέντε με τη «Γρήγορη σύνοψη» (καμία δεύτερη
		 * εκδοχή του «τι σημαίνει έτοιμο»), και η σύνοψη κρύβεται σε αυτό το
		 * βήμα για να μη λέγεται το ίδιο δύο φορές. Δεξιά οι τρεις τρόποι
		 * υπογραφής· κάθε κουμπί τους πατάει το ΥΠΑΡΧΟΝ [data-act], οπότε η
		 * αποστολή, ο σύνδεσμος και η εκτύπωση μένουν ακριβώς ίδια. Μπαίνει
		 * μόνο με data-ui="signature". */
		var sigWay = 'send';

		var SIG_ICON = {
			send: '<path d="M8.5 2.75h7a2 2 0 0 1 2 2v14.5a2 2 0 0 1-2 2h-7a2 2 0 0 1-2-2V4.75a2 2 0 0 1 2-2Z"/><path d="M10.5 18.25h3"/><path d="M9.25 12.6c.9-1.6 1.7-2.4 2.2-2.1.6.4-.6 2.6 0 2.9.5.3 1.2-.9 1.8-.7.5.2.2 1 .7 1.1.3 0 .7-.3 1-.6"/>',
			here: '<path d="M14.6 4.6 19.4 9.4"/><path d="M4.5 19.5l1.2-4.6L15.9 4.7a1.7 1.7 0 0 1 2.4 0l1 1a1.7 1.7 0 0 1 0 2.4L9.1 18.3Z"/><path d="M3.75 21.25h8.5"/>',
			paper: '<path d="M7 8.25V3.75h10v4.5"/><path d="M7 17.25H5.25a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h13.5a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2H17"/><path d="M7 14.25h10v6H7z"/><path d="M17.25 11.25h.01"/>'
		};

		function sigIcon(name) {
			return '<span class="sig-way__ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">' + SIG_ICON[name] + '</svg></span>';
		}

		function sigPaperLine(label, value, ok, fix, step) {
			if (ok) return '<div class="sig-pl"><span>' + esc(label) + '</span><b>' + esc(value || '—') + '</b></div>';
			return '<div class="sig-pl is-miss"><span>' + esc(label) + '</span><button type="button" data-sig-go="' + esc(String(step)) + '">' + esc(fix) + '</button></div>';
		}

		function paintSigReview(rows, checks) {
			var step = root.querySelector('[data-wstep="4"]');
			if (!step) return;
			var wrap = step.querySelector('[data-sig-s4]');
			if (!wrap) {
				wrap = document.createElement('div');
				wrap.className = 'sig-s4';
				wrap.setAttribute('data-sig-s4', '');
				wrap.innerHTML = '<div class="sig-s4__doc"><div class="sig-paper" data-sig-paper></div></div>' +
					'<div class="sig-s4__ways"><h3>Πώς θα υπογράψει;</h3><p>Διάλεξε έναν τρόπο. Αλλάζεις όποτε θες.</p>' +
					'<div data-sig-ways></div></div>';
				step.insertBefore(wrap, step.firstChild);
				// Ο επιλογέας «σε ποιον από τους δύο» και το «+ αέριο / ρεύμα»
				// μετακομίζουν στη δεξιά στήλη· ίδια στοιχεία, ίδιοι listeners.
				var ways = wrap.querySelector('.sig-s4__ways');
				var who = step.querySelector('[data-signwho]');
				if (who) ways.insertBefore(who, ways.querySelector('[data-sig-ways]'));
				var comp = step.querySelector('[data-act="companion"]');
				if (comp) ways.appendChild(comp);
				wrap.addEventListener('click', function (e) {
					var go = e.target.closest ? e.target.closest('[data-sig-go]') : null;
					if (go) { goStep(parseInt(go.getAttribute('data-sig-go'), 10), false); return; }
					var run = e.target.closest ? e.target.closest('[data-sig-run]') : null;
					if (run) {
						var real = step.querySelector('.ecrm-actbanners [data-act="' + run.getAttribute('data-sig-run') + '"]');
						if (real) real.click();
						return;
					}
					var pick = e.target.closest ? e.target.closest('[data-sig-way]') : null;
					if (pick) { sigWay = pick.getAttribute('data-sig-way'); updateSummary(); }
				});
			}

			var ok = {};
			checks.forEach(function (c) { ok[c.key] = c.ok; });
			var missing = checks.filter(function (c) { return !c.ok; }).length;
			var isCompany = state.customer_type === 'company';
			var prov = providersCache.filter(function (p) { return parseInt(p.id, 10) === state.provider_id; })[0];
			var head = prov && prov.logo_url
				? '<span class="sig-paper__logo"><img src="' + esc(prov.logo_url) + '" alt="' + esc(rows.provider) + '"></span>'
				: '<span class="sig-paper__pname">' + esc(rows.provider || 'Πάροχος') + '</span>';
			var afm = [readField('afm') ? 'ΑΦΜ ' + readField('afm') : '', !isCompany && readField('adt') ? 'ΑΔΤ ' + readField('adt') : ''].filter(Boolean).join(' · ');
			var addr = [[readField('street'), readField('street_no')].filter(Boolean).join(' '), readField('city')].filter(Boolean).join(', ');
			// (525) Μόνο ο νομός λείπει: το λέμε, αντί για ολόκληρη τη διεύθυνση.
			var addrFix = readField('street') && readField('city') ? 'Συμπλήρωσε νομό' : 'Συμπλήρωσε διεύθυνση';
			var badge = missing
				? '<span class="sig-paper__badge is-warn">' + esc(missing === 1 ? 'Λείπει 1 στοιχείο' : 'Λείπουν ' + missing + ' στοιχεία') + '</span>'
				: '<span class="sig-paper__badge is-ok">Έτοιμη για υπογραφή</span>';

			wrap.querySelector('[data-sig-paper]').innerHTML = badge +
				'<div class="sig-paper__head">' + head + '<small>Αίτηση' + (state.contract_id ? '<br>#' + esc(String(state.contract_id)) : '') + '</small></div>' +
				'<h4>Στοιχεία πελάτη</h4>' +
				sigPaperLine(isCompany ? 'Επωνυμία' : 'Ονοματεπώνυμο', rows.customer, ok.identity, isCompany ? 'Συμπλήρωσε επωνυμία' : 'Συμπλήρωσε όνομα', 3) +
				sigPaperLine(isCompany ? 'ΑΦΜ' : 'ΑΦΜ / ΑΔΤ', afm, ok.afmAdt, isCompany ? 'Συμπλήρωσε ΑΦΜ' : 'Συμπλήρωσε ΑΦΜ και ΑΔΤ', 3) +
				sigPaperLine('Διεύθυνση', addr, ok.address, addrFix, 3) +
				sigPaperLine('Επικοινωνία', readField('mobile') || readField('phone'), ok.contact, 'Συμπλήρωσε τηλέφωνο', 3) +
				sigPaperLine('Πρόγραμμα', rows.program, ok.providerProgram, 'Διάλεξε πρόγραμμα', 1) +
				'<div class="sig-paper__sign"><span>Υπογραφή πελάτη</span><em><i></i>Περιμένει υπογραφή</em></div>';

			var email = readField('email');
			var WAYS = [
				{ key: 'send', title: 'Στο κινητό ή στο email του', sub: 'Του στέλνεις σύνδεσμο· ανοίγει με το ΑΦΜ του',
					body: (email
						? '<p>Ο σύνδεσμος πάει στο <b>' + esc(email) + '</b>. Θα δεις στην καρτέλα της αίτησης πότε τον άνοιξε και πότε υπέγραψε.</p>'
						: '<p>Δεν έχει email ακόμα. <button type="button" class="sig-way__link" data-sig-go="3">Συμπλήρωσε email</button>, ή φτιάξε σύνδεσμο από το «Εδώ, τώρα» και στείλ’ τον όπως θες.</p>') +
						'<button type="button" class="ecrm-btn ecrm-btn--primary" data-sig-run="email">Στείλε για υπογραφή</button>' },
				{ key: 'here', title: 'Εδώ, τώρα', sub: 'Είναι μπροστά σου: υπογράφει στη συσκευή σου ή στο κινητό του',
					body: '<p>Φτιάχνεται σύνδεσμος υπογραφής. Τον ανοίγεις εδώ, ή του τον δίνεις να τον ανοίξει στο κινητό του.</p>' +
						'<button type="button" class="ecrm-btn ecrm-btn--primary" data-sig-run="livelink">Φτιάξε σύνδεσμο υπογραφής</button>' },
				{ key: 'paper', title: 'Σε χαρτί', sub: 'Τυπώνεις την αίτηση και υπογράφει με στυλό',
					body: '<p>Μετά ανέβασε τη σκαναρισμένη στην καρτέλα της αίτησης' + (isDeiProvider() ? ', ως «Υπογεγραμμένη αίτηση». Χωρίς αυτήν η αίτηση δεν προχωρά' : '') + '.</p>' +
						'<button type="button" class="ecrm-btn ecrm-btn--primary" data-sig-run="pdf">Τύπωσε την αίτηση</button>' }
			];
			var paperOnly = isDeiProvider();
			if (paperOnly) WAYS = WAYS.filter(function (w) { return w.key === 'paper'; });
			wrap.querySelector('.sig-s4__ways > p').textContent = paperOnly
				? 'Στη ΔΕΗ η υπογραφή γίνεται μόνο σε χαρτί.' : 'Διάλεξε έναν τρόπο. Αλλάζεις όποτε θες.';
			wrap.querySelector('[data-sig-ways]').innerHTML = WAYS.map(function (w) {
				var on = paperOnly || w.key === sigWay;
				var bodyHtml = w.body; // χτισμένο πιο πάνω, με esc() σε ό,τι ήρθε από τη φόρμα
				return '<div class="sig-way' + (on ? ' is-on' : '') + '">' +
					'<button type="button" class="sig-way__row" data-sig-way="' + esc(w.key) + '" aria-expanded="' + (on ? 'true' : 'false') + '">' +
						sigIcon(w.key) + '<span class="sig-way__t"><b>' + esc(w.title) + '</b><small>' + esc(w.sub) + '</small></span><span class="sig-way__radio"></span>' +
					'</button>' +
					(on ? '<div class="sig-way__body">' + bodyHtml + '</div>' : '') +
				'</div>';
			}).join('');
		}

		// Τα chips (πάροχος, energy_type, category) δεν πυροδοτούν φυσικό
		// 'input'/'change' -- είναι κουμπιά με click. Τρία delegated listeners
		// αντί για ένα ανά πεδίο -- τα πεδία που η σύνοψη διαβάζει αλλάζουν όλα
		// μαζί, και το ready-όνομα state.provider_id/program_id αλλάζει πριν
		// προλάβει το click να ανέβει (bubble) στο root -- η σειρά των handlers
		// (το δικό του κουμπιού πρώτα, μετά αυτό του root στο bubbling) το εγγυάται.
		root.addEventListener('input', updateSummary);
		root.addEventListener('change', updateSummary);
		root.addEventListener('click', function (e) {
			if (e.target.closest && e.target.closest('.ecrm-chip, .ecrm-provider, [data-wgo], [data-wprev], [data-wnext]')) updateSummary();
		});

		/* Ο ΜΟΝΑΔΙΚΟΣ φράχτης που προσθέτει ο wizard — και δεν είναι καινούριος:
		 * το save('presale') αρνείται ήδη χωρίς πάροχο, και χωρίς πάροχο δεν έχουν
		 * τι να φορτώσουν ούτε τα προγράμματα, ούτε τα δικαιολογητικά, ούτε τα
		 * πεδία του παρόχου. Τα βήματα 2 και 3 ΔΕΝ έχουν φράχτη: ο έλεγχος για
		 * ΑΦΜ και συναίνεση μένει ακριβώς εκεί που ήταν, στην οριστικοποίηση.
		 * Κάθε νέα άρνηση είναι ένας νέος τρόπος να κολλήσει ο συνεργάτης. */
		function canLeave(step) {
			if (step === 1 && !state.provider_id) {
				toast('Διάλεξε πάροχο πρώτα.', false);
				return false;
			}
			return true;
		}

		function goStep(n, gated) {
			n = Math.min(WSTEPS, Math.max(1, n));
			if (gated && n > state.wstep) {
				for (var s = state.wstep; s < n; s++) { if (!canLeave(s)) return; }
			}
			state.wstep = n;
			if (n > state.wmax) state.wmax = n;
			paintWizard();
			var top = root.querySelector('[data-wsteps]');
			if (top && top.scrollIntoView) top.scrollIntoView({ block: 'start' });
		}

		/* Ένα σημείο αποφασίζει τι δείχνει το υποσέλιδο, γιατί δύο κριτήρια
		 * κρίνουν τα ίδια κουμπιά: το ΣΤΑΔΙΟ (πρόχειρο ή όχι) και το ΒΗΜΑ. Με
		 * δύο συναρτήσεις που γράφουν στα ίδια `hidden`, όποια τρέξει δεύτερη
		 * θα κέρδιζε — δηλαδή σφάλμα που εμφανίζεται μόνο σε μια σειρά. */
		function paintFoot() {
			var stageable = !state.contract_id || state.status === 'draft';
			var last = state.wstep === WSTEPS;
			var draftBtn = q('[data-save-draft]');
			var finalBtn = q('[data-finalize]');
			var saveBtn = q('[data-save-changes]');
			var prevBtn = q('[data-wprev]');
			var nextBtn = q('[data-wnext]');
			// Η προσωρινή αποθήκευση μένει διαθέσιμη σε ΚΑΘΕ βήμα: ο συνεργάτης
			// που τον διακόπτει ο πελάτης στη μέση δεν πρέπει να χάσει τίποτα.
			if (draftBtn) draftBtn.hidden = !stageable;
			if (finalBtn) finalBtn.hidden = !(stageable && last);
			if (saveBtn) saveBtn.hidden = !(!stageable && last);
			if (prevBtn) prevBtn.hidden = state.wstep === 1;
			if (nextBtn) nextBtn.hidden = last;
			paintWbar();
		}

		/* (488) Κάτω λωρίδα κινητού στη νέα εμφάνιση: «‹ · Βήμα Ν από 4 ·
		 * Επόμενο ›». Δεν έχει δικούς της κανόνες: δείχνει και πατάει τα ΙΔΙΑ
		 * κουμπιά του υποσέλιδου, άρα ό,τι ελέγχει το υποσέλιδο ισχύει κι εδώ.
		 * Στο τελευταίο βήμα γίνεται το κουμπί που φαίνεται (Οριστικοποίηση
		 * ή Αποθήκευση Αλλαγών). */
		function wbarTarget() {
			var ids = ['[data-wnext]', '[data-finalize]', '[data-save-changes]'];
			for (var i = 0; i < ids.length; i++) {
				var b = q(ids[i]);
				if (b && !b.hidden) return b;
			}
			return null;
		}
		function paintWbar() {
			var view = root.closest ? root.closest('[data-view="new-contract"]') : null;
			var bar = view ? view.querySelector('[data-sig-wbar]') : null;
			if (!bar) return;
			var step = bar.querySelector('[data-sig-wbar-step]');
			if (step) step.textContent = '\u0392\u03ae\u03bc\u03b1 ' + state.wstep + ' \u03b1\u03c0\u03cc ' + WSTEPS;
			var back = bar.querySelector('[data-sig-wbar-back]');
			if (back) back.disabled = state.wstep === 1;
			var next = bar.querySelector('[data-sig-wbar-next]');
			var target = wbarTarget();
			if (next) {
				next.hidden = !target;
				var label = next.querySelector('[data-sig-wbar-label]');
				if (label && target) label.textContent = target.hasAttribute('data-wnext') ? '\u0395\u03c0\u03cc\u03bc\u03b5\u03bd\u03bf' : target.textContent.trim();
			}
			if (!bar.hasAttribute('data-bound')) {
				bar.setAttribute('data-bound', '1');
				if (back) back.addEventListener('click', function () { goStep(state.wstep - 1, false); });
				if (next) next.addEventListener('click', function () { var t = wbarTarget(); if (t) t.click(); });
			}
		}

		function setStage(status) {
			state.status = status || '';
			paintFoot();
		}

		function collect(status) {
			var payload = {
				status: status, provider_id: state.provider_id, program_id: state.program_id,
				energy_type: state.energy_type, category: state.category, price_type: state.price_type,
				customer_type: state.customer_type, activation_type: state.activation_type, invoice_code: state.invoice_code || undefined,
				contract_id: state.contract_id || undefined, customer_id: state.customer_id || undefined,
				// Μόνο σε δημιουργία: σε ενημέρωση ο server το αγνοεί ούτως ή άλλως,
				// και το να το στέλναμε θα υπονοούσε ότι κάνει κάτι.
				client_request_id: state.contract_id ? undefined : (state.request_id || undefined),
				extracted_json: state.extracted_json || undefined, notes: q('[data-notes]').value || ''
			};
			payload.extra = {};
			qa('.ecrm-input').forEach(function (i) {
				if (!i.value) {
					// (418) Ήταν γεμάτο και το άδειασε: «σβήσ' το», όχι «άσ' το όπως ήταν».
					if (state.contract_id && i.name && i.getAttribute('data-loaded')) {
						if (i.getAttribute('data-extra')) { if (!(i.name in payload.extra)) payload.extra[i.name] = ''; }
						else if (!(i.name in payload)) { payload[i.name] = ''; }
					}
					return;
				}
				if (i.getAttribute('data-extra')) payload.extra[i.name] = i.value;
				else payload[i.name] = i.value;
			});
			// Checkboxes carry no .ecrm-input class, and an unticked one must be
			// sent as 0 rather than omitted: "not the same" is a real answer.
			root.querySelectorAll('[data-addr-same]').forEach(function (cb) {
				payload[cb.name] = cb.checked ? 1 : 0;
			});
			// Στο extra και όχι σε στήλη: ο πελάτης ενέργειας δεν είναι
			// δεύτερη εγγραφή πελάτη, είναι στοιχεία που τυπώνονται. Και εδώ το
			// άτσεκάριστο στέλνεται ως '0' αντί να παραλείπεται -- «δεν είναι ο
			// ίδιος» είναι απάντηση, όχι κενό.
			root.querySelectorAll('[data-energy-same]').forEach(function (cb) {
				payload.extra[cb.name] = cb.checked ? '1' : '0';
			});
			var consentEl = q('[data-consent]');
			payload.consent = consentEl && consentEl.checked ? 1 : 0;
			// (349) Πάντα, και κενός: έτσι σβήνεται κιόλας σε επεξεργασία.
			payload.provider_ref = readField('provider_ref');
			return payload;
		}
		function readField(name) { var el = root.querySelector('[name="' + name + '"]'); return el ? el.value.trim() : ''; }

		/* (443) Μετά από επιτυχημένη αποθήκευση, ό,τι είναι γεμάτο είναι πλέον
		 * αποθηκευμένο, όπως όταν ανοίγει υπάρχουσα αίτηση (applyEdit). Χωρίς
		 * αυτό, ένα πεδίο που ο συνεργάτης άδειαζε μετά την πρώτη «Αποθήκευση
		 * προσωρινά» δεν στελνόταν, και το έντυπο τύπωνε την παλιά τιμή (K7). */
		function markLoaded() {
			qa('.ecrm-input').forEach(function (i) {
				if (i.value) { i.setAttribute('data-loaded', '1'); } else { i.removeAttribute('data-loaded'); }
			});
		}

		// React to customer-type chip changes for conditional sections.
		root.querySelectorAll('.ecrm-chips[data-field="customer_type"] .ecrm-chip').forEach(function (c) {
			c.addEventListener('click', function () { setTimeout(applyCustomerType, 0); });
		});
		applyCustomerType();

		// wizard: η μπάρα και τα δύο κουμπιά πλοήγησης.
		// Τα κουμπιά της μπάρας περνούν gated=false επίτηδες: όσα δεν έχουν
		// ξεκλειδώσει είναι ΗΔΗ disabled, οπότε δεν υπάρχει δρόμος να πηδήξεις
		// μπροστά από εκεί — και το «πίσω» δεν πρέπει ποτέ να ζητά άδεια.
		root.querySelectorAll('[data-wgo]').forEach(function (b) {
			b.addEventListener('click', function () { goStep(parseInt(this.getAttribute('data-wgo'), 10), false); });
		});
		var wprevBtn = q('[data-wprev]');
		if (wprevBtn) wprevBtn.addEventListener('click', function () { goStep(state.wstep - 1, false); });
		var wnextBtn = q('[data-wnext]');
		if (wnextBtn) wnextBtn.addEventListener('click', function () { goStep(state.wstep + 1, true); });
		paintWizard();

		// sync checkbox: copy customer/rep data into the contact person
		function setVal(name, val) { var el = root.querySelector('[name="' + name + '"]'); if (el && val != null) el.value = val; }
		function getVal(name) { var el = root.querySelector('[name="' + name + '"]'); return el ? el.value : ''; }
		root.querySelectorAll('[data-sync]').forEach(function (cb) {
			cb.addEventListener('change', function () {
				if (!this.checked) return;
				var what = this.getAttribute('data-sync');
				if (what === 'contact') {
					setVal('contact_first_name', getVal('rep_first_name') || getVal('first_name'));
					setVal('contact_last_name', getVal('rep_last_name') || getVal('last_name'));
					setVal('contact_father_name', getVal('rep_father_name') || getVal('father_name'));
					setVal('contact_mobile', getVal('rep_mobile') || getVal('mobile'));
					setVal('contact_email', getVal('rep_email') || getVal('email'));
					setVal('contact_phone', getVal('rep_phone') || getVal('phone'));
					setVal('contact_afm', getVal('rep_afm') || getVal('afm'));
				} else if (what === 'rep') {
					// Ατομική επιχείρηση: ο εκπρόσωπος είναι ο ίδιος ο πελάτης.
					setVal('rep_first_name', getVal('first_name'));
					setVal('rep_last_name', getVal('last_name'));
					setVal('rep_father_name', getVal('father_name'));
					setVal('rep_id', getVal('adt'));
					setVal('rep_afm', getVal('afm'));
					setVal('rep_birth_date', getVal('birth_date'));
					setVal('rep_phone', getVal('phone'));
					setVal('rep_mobile', getVal('mobile'));
					setVal('rep_email', getVal('email'));
				}
			});
		});

		// Η ετικέτα AI (ai-mark) μένει μέχρι ο συνεργάτης αγγίξει το ΙΔΙΟ πεδίο —
		// τη στιγμή που το επεξεργάζεται με το χέρι έχει ήδη το ξαναδεί, οπότε η
		// ετικέτα δεν προσθέτει τίποτα πια. Ένας delegated listener στη ρίζα,
		// όχι ένας ανά πεδίο, γιατί τα πεδία που γεμίζει το AI αλλάζουν κάθε φορά.
		root.addEventListener('input', function (e) {
			var field = e.target.closest && e.target.closest('.ecrm-field.ai-mark, .ecrm-field.scan-mark, .ecrm-field.aade-mark');
			if (field) { field.classList.remove('ai-mark'); field.classList.remove('scan-mark'); field.classList.remove('aade-mark'); }
		});

		// Supply / billing address: ticked means "same as the customer's", and
		// the fields collapse. The flag is what gets saved — an empty address
		// the agent deliberately marked as identical must stay distinguishable
		// from one they simply never filled in.
		function toggleAddr(cb) {
			var which = cb.getAttribute('data-addr-same');
			var box = root.querySelector('[data-addr-fields="' + which + '"]');
			if (box) box.hidden = cb.checked;
		}
		root.querySelectorAll('[data-addr-same]').forEach(function (cb) {
			cb.addEventListener('change', function () { toggleAddr(this); });
			toggleAddr(cb);
		});

		root.querySelectorAll('[data-energy-same]').forEach(function (cb) {
			cb.addEventListener('change', function () { toggleEnergyPerson(this); });
			toggleEnergyPerson(cb);
		});

		// Το «Ημ. Έναρξης» έφυγε 2026-08-24 (κανένα έντυπο δεν το τυπώνει) —
		// το auto-compute της Ημ. Λήξης από Έναρξη+Διάρκεια δεν έχει πια από πού
		// να ξεκινήσει, οπότε έφυγε μαζί του. Η Ημ. Λήξης γράφεται πλέον πάντα
		// με το χέρι.

		// ΑΦΜ lookup via EU VIES (auto-fills επωνυμία + διεύθυνση).
		/*
		 * (327) Αναζήτηση ΑΦΜ: ΑΑΔΕ πρώτα (Δ.Ο.Υ., νομική μορφή, Κ.Α.Δ.,
		 * δραστηριότητα, διεύθυνση, αν είναι ενεργή), VIES αν λείπουν οι
		 * κωδικοί ή η ΑΑΔΕ δεν απαντά -- αποφασίζει ο server. Mockup:
		 * docs/UI-AFM-AADE.html. Γεμίζει ΜΟΝΟ άδεια πεδία (ως τις 30/10 η
		 * επωνυμία σβηνόταν πάντα) και τα σημαδεύει «ΑΑΔΕ» ώσπου να τα αγγίξει
		 * ο πωλητής. Ό,τι είχε γράψει και διαφέρει μένει, με σημείωση.
		 */
		var afmBtn = root.querySelector('[data-afm-search]');
		var afmResult = q('[data-afm-result]');
		function showAfmResult(kind, head, sub) {
			if (!afmResult) return;
			afmResult.hidden = false;
			afmResult.className = 'ecrm-afmres is-' + kind;
			afmResult.innerHTML = '<div class="ecrm-afmres__h">' + esc(head) + '</div>' + (sub ? '<div class="ecrm-afmres__s">' + esc(sub) + '</div>' : '');
		}
		if (afmBtn) afmBtn.addEventListener('click', function () {
			var afm = readField('afm');
			if (!afm || !validAfm(afm)) {
				fieldNote(afmEl, 'Μη έγκυρο ΑΦΜ.', 'err');
				showAfmResult('warn', 'Μη έγκυρο ΑΦΜ', 'Το ψηφίο ελέγχου δεν ταιριάζει — μάλλον λάθος πληκτρολόγηση. Δεν έγινε αναζήτηση.');
				return;
			}
			var b = this; b.disabled = true;
			fetch(api('/lookup/afm') + '?afm=' + encodeURIComponent(afm), { headers: headers(false) })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (!d || !d.ok) { showAfmResult('warn', 'Η αναζήτηση απέτυχε', (d && d.error) || 'Συμπλήρωσε τα στοιχεία με το χέρι.'); return; }
					if (!d.valid) {
						showAfmResult('warn', 'Το ΑΦΜ δεν βρέθηκε', d.source === 'aade' ? 'Η ΑΑΔΕ δεν έχει επιχείρηση με αυτό το ΑΦΜ.' : 'Δεν βρέθηκε ενεργό στο μητρώο VIES.');
						return;
					}
					var fields = d.fields || {};
					// Φυσικό πρόσωπο → εταιρεία, ώστε να φανούν τα πεδία της. Η
					// ατομική επιχείρηση μένει ατομική: έχει ήδη τα ίδια πεδία.
					if (fields.company_name) {
						var on = root.querySelector('.ecrm-chips[data-field="customer_type"] .ecrm-chip.is-on');
						if (!on || on.getAttribute('data-val') === 'individual') {
							var chip = root.querySelector('.ecrm-chips[data-field="customer_type"] .ecrm-chip[data-val="company"]');
							if (chip) chip.click();
						}
					}
					var filled = 0, kept = [];
					Object.keys(fields).forEach(function (name) {
						var input = root.querySelector('.ecrm-input[name="' + name + '"]');
						if (!input || !fields[name]) return;
						var field = input.closest('.ecrm-field');
						var cur = input.value.trim();
						if (cur !== '') {
							if (cur.toUpperCase() !== String(fields[name]).toUpperCase()) {
								kept.push((field && field.querySelector('.ecrm-field__label') ? field.querySelector('.ecrm-field__label').textContent.replace('*', '').trim() : name));
								fieldNote(input, 'Το είχες γράψει — δεν άλλαξε (' + (d.source === 'aade' ? 'ΑΑΔΕ' : 'VIES') + ': ' + fields[name] + ')', 'warn');
							}
							return;
						}
						input.value = fields[name];
						input.dispatchEvent(new Event('input', { bubbles: true }));
						if (field) {
							field.classList.remove('ai-mark', 'scan-mark');
							field.classList.add(d.source === 'aade' ? 'aade-mark' : 'ai-mark');
						}
						filled++;
					});
					var src = d.source === 'aade' ? 'την ΑΑΔΕ' : 'το VIES';
					var sub = filled ? 'Συμπληρώθηκαν ' + filled + ' πεδία από ' + src : 'Κανένα άδειο πεδίο για συμπλήρωση';
					if (kept.length) sub += ' · κρατήθηκε όπως το έγραψες: ' + kept.join(', ');
					if (d.note) sub = d.note + ' ' + sub;
					var warnings = d.warnings || [];
					if (warnings.length) {
						showAfmResult('warn', '⚠ ' + warnings[0], (d.name ? d.name + ' · ' : '') + sub);
					} else {
						showAfmResult(d.source === 'aade' ? 'ok' : 'plain', (d.source === 'aade' ? '✓ Ενεργή επιχείρηση · ' : 'Από VIES · ') + (d.name || afm), sub);
					}
				})
				.catch(function () { showAfmResult('warn', 'Σφάλμα δικτύου', 'Συμπλήρωσε τα στοιχεία με το χέρι ή δοκίμασε ξανά.'); })
				.finally(function () { b.disabled = false; });
		});

		// --- Live validation: ΑΦΜ check digit + soft supply check ---
		// Ο ΙΔΙΟΣ αλγόριθμος με ECRM_Validate::afm() (includes/class-ecrm-validate.php)
		// -- εδώ ξαναγράφεται σε JS μόνο για στιγμιαίο feedback στο πεδίο, πριν
		// φύγει καν το αίτημα. Ο server ξαναελέγχει στο save (ContractSaveController)
		// και είναι ο τελικός κριτής -- αυτό εδώ δεν εμποδίζει τίποτα μόνο του.
		// Αλλαγή στο ένα αντίγραφο σημαίνει έλεγχο και του άλλου.
		function validAfm(s) {
			var d = (s || '').replace(/\D+/g, '');
			if (d.length !== 9 || d === '000000000') return false;
			var sum = 0;
			for (var i = 0; i < 8; i++) { sum += parseInt(d[i], 10) * (1 << (8 - i)); }
			return ((sum % 11) % 10) === parseInt(d[8], 10);
		}
		function fieldNote(el, msg, kind) {
			if (!el) return;
			var note = el.parentNode.querySelector('.ecrm-fieldnote');
			if (!msg) { if (note) note.remove(); el.classList.remove('is-invalid', 'is-warn'); return; }
			if (!note) { note = document.createElement('small'); note.className = 'ecrm-fieldnote'; el.parentNode.appendChild(note); }
			note.textContent = msg;
			note.className = 'ecrm-fieldnote is-' + (kind || 'err');
			el.classList.toggle('is-invalid', kind === 'err');
			el.classList.toggle('is-warn', kind === 'warn');
		}
		// --- Επαναχρησιμοποίηση πελάτη (build queue 08, 25/08) ---
		// Πριν, το ίδιο ΑΦΜ σε νέα αίτηση δεν έλεγε τίποτα μέχρι το τέλος της
		// φόρμας (native confirm() στο save()) — ο συνεργάτης είχε ήδη
		// ξαναγράψει όνομα/διεύθυνση/τηλέφωνο μέχρι τότε. Εδώ ο έλεγχος
		// μετακομίζει στο blur του ΑΦΜ, με κάρτα μέσα στη φόρμα αντί για
		// browser dialog. Scoped όπως κάθε άλλο lookup πελάτη (CustomerRepository)
		// — ΑΦΜ άλλου συνεργάτη δεν εμφανίζεται εδώ καθόλου.
		var custMatchT;
		function checkCustomerMatch() {
			var box = q('[data-custmatch]');
			if (!box) return;
			/* Ο αριθμός παροχής μετράει όσο και το ΑΦΜ.
			 *
			 * Ήταν η μόνη διαφορά με τον server: το /customers/check δεχόταν
			 * `supply` από την πρώτη μέρα και το duplicatesOf() έψαχνε ήδη
			 * c.supply_number -- απλώς κανείς δεν του το έστελνε ποτέ. Οπότε
			 * όποιος ξεκινούσε από τον λογαριασμό που κρατούσε στο χέρι του,
			 * δηλαδή ολόκληρη η ροή των Λήξεων, δεν έβλεπε ποτέ την πρόταση
			 * επαναχρησιμοποίησης και ξαναπληκτρολογούσε 15 πεδία.
			 *
			 * Άκυρο ΑΦΜ δεν στέλνεται (θα έβγαζε θόρυβο σε κάθε πάτημα
			 * πλήκτρου), αλλά ΔΕΝ μπλοκάρει την αναζήτηση με παροχή. */
			var afm = readField('afm');
			var supply = readField('supply_number');
			if (!afm || !validAfm(afm)) { afm = ''; }
			if (!afm && !supply) { box.hidden = true; box.innerHTML = ''; return; }
			clearTimeout(custMatchT);
			custMatchT = setTimeout(function () {
				fetch(api('/customers/check') + '?afm=' + encodeURIComponent(afm) + '&supply=' + encodeURIComponent(supply), { headers: headers(false) })
					.then(function (r) { return r.json(); })
					.then(function (d) {
						var m = (d && d.matches) || [];
						// Ήδη συνδεδεμένος με ΑΥΤΗ την αίτηση: καμία πρόταση
						// «χρησιμοποίησε τα στοιχεία του» για τον εαυτό του.
						var already = state.customer_id && m.length && parseInt(m[0].id, 10) === parseInt(state.customer_id, 10);
						if (!m.length || !m[0].id || already) { box.hidden = true; box.innerHTML = ''; return; }
						var name = m[0].company_name || (((m[0].first_name || '') + ' ' + (m[0].last_name || '')).trim()) || 'πελάτη';
						var n = m.length;
						// Να λέει την αλήθεια για το ΤΙ ταίριαξε: «Αυτό το ΑΦΜ»
						// πάνω από ταίριασμα παροχής θα ήταν λάθος μήνυμα, και
						// ο πωλητής θα έψαχνε ΑΦΜ που δεν έχει γράψει ακόμα.
						var byAfm = !!(afm && m[0].afm && String(m[0].afm) === String(afm));
						box.innerHTML =
							'<div class="ecrm-custmatch__hd">' +
							(byAfm ? 'Αυτό το ΑΦΜ υπάρχει ήδη στο CRM' : 'Αυτή η παροχή υπάρχει ήδη στο CRM') +
							'</div>' +
							'<div class="ecrm-custmatch__meta"><strong>' + esc(name) + '</strong> — ' + n + (n === 1 ? ' σύμβαση' : ' συμβάσεις') + ' στο όνομά του</div>' +
							'<div class="ecrm-custmatch__btns">' +
							'<button type="button" class="ecrm-btn ecrm-btn--primary ecrm-btn--sm" data-usecust="' + parseInt(m[0].id, 10) + '">Χρησιμοποίησε τα στοιχεία του</button>' +
							'<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-opencust>Άνοιξε τον υπάρχοντα φάκελο</button>' +
							'</div>';
						box.hidden = false;
						var useBtn = box.querySelector('[data-usecust]');
						if (useBtn) useBtn.addEventListener('click', function () { fillFromCustomer(parseInt(this.getAttribute('data-usecust'), 10), this); });
						var openBtn = box.querySelector('[data-opencust]');
						if (openBtn) openBtn.addEventListener('click', function () { openCustomerContracts(m[0].afm || afm || supply); });
					})
					// Best-effort: αν αποτύχει, απλά δεν εμφανίζεται η κάρτα υπάρχοντος
					// πελάτη -- η φόρμα παραμένει χρησιμοποιήσιμη κανονικά.
					.catch(function () {});
			}, 300);
		}

		// Γεμίζει τα πεδία από πλήρη φάκελο πελάτη (GET /customers/{id}, scoped).
		// Επεξεργάσιμα, όχι κλειδωμένα — απόφαση ιδιοκτήτη 25/08 (docs/UI-CUSTOMER-REUSE.html):
		// πιο γρήγορο, ο συνεργάτης διορθώνει ό,τι χρειάζεται με το χέρι.
		// keepExisting=false στο setField(): ρητό αίτημα υπερισχύει ό,τι
		// τυχόν είχε ήδη γραφτεί, ίδια σημασιολογία με το κουμπί "AI".
		function fillFromCustomer(id, btn) {
			if (!id) return;
			if (btn) btn.disabled = true;
			fetch(api('/customers/' + id), { headers: headers(false) })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (!d || !d.ok || !d.customer) { toast('Δεν βρέθηκαν στοιχεία πελάτη.', false); return; }
					var c = d.customer;
					if (c.company_name) {
						var chip = root.querySelector('.ecrm-chips[data-field="customer_type"] .ecrm-chip[data-val="company"]');
						if (chip) chip.click();
					}
					[
						'first_name', 'last_name', 'father_name', 'company_name', 'doy', 'adt', 'birth_date',
						'region', 'city', 'street', 'street_no', 'postal_code', 'phone', 'mobile', 'email',
					].forEach(function (k) { setField(k, c[k], false); });
					toast('Συμπληρώθηκαν τα στοιχεία του πελάτη.');
				})
				.catch(function () { toast('Σφάλμα δικτύου.', false); })
				.finally(function () { if (btn) btn.disabled = false; });
		}

		var afmEl = root.querySelector('[name="afm"]');
		if (afmEl) afmEl.addEventListener('blur', function () {
			var v = this.value.trim();
			fieldNote(this, v && !validAfm(v) ? 'Μη έγκυρο ΑΦΜ (έλεγχος ψηφίου).' : '', 'err');
			checkCustomerMatch();
		});
		// (426) Το μήνυμα «γράψε το ποσό» φεύγει μόλις γραφτεί ποσό.
		var guaranteeInput = root.querySelector('[name="guarantee"]');
		if (guaranteeInput) guaranteeInput.addEventListener('input', function () {
			if (isAmount(this.value)) fieldNote(this, '', 'err');
		});
		var supEl = root.querySelector('[name="supply_number"]');
		if (supEl) supEl.addEventListener('blur', function () {
			var d = this.value.replace(/\D+/g, '');
			var warn = d && (state.energy_type === 'power' ? (d.length < 9 || d.length > 13) : (d.length < 6 || d.length > 16));
			fieldNote(this, warn ? 'Ελέγξτε τον αριθμό παροχής.' : '', 'warn');
			checkCustomerMatch();
		});

		/* ---- (341) Έλεγχος πριν την αποστολή -- docs/UI-PRESEND-CHECK.html ----
		 *
		 * Μετά τα τέσσερα σημερινά σταματήματα (πάροχος, GDPR, ΑΦΜ) και πριν τη
		 * διπλοεγγραφή: δικαιολογητικά, κενά πεδία του εντύπου, θολές
		 * φωτογραφίες που κρατήθηκαν. ΔΕΝ μπλοκάρει -- «Οριστικοποίηση έτσι».
		 * Όταν δεν λείπει τίποτα, δεν φαίνεται καθόλου. */
		function shownInForm(el) {
			for (var n = el; n && n !== root && !n.hasAttribute('data-wstep'); n = n.parentElement) {
				if (n.hidden || n.style.display === 'none' || n.classList.contains('is-offform')) return false;
			}
			return true;
		}

		// Από όσα τυπώνει το έντυπο, μόνο όσα ο πάροχος ΠΑΝΤΑ χρειάζεται.
		// Μετρημένο 31/10: το έντυπο Gas Sure 2.0 τυπώνει 40 πεδία, ανάμεσά τους
		// σταθερό τηλέφωνο, διεύθυνση αλληλογραφίας «αν διαφέρει», πρόσωπο
		// επικοινωνίας -- κενά εκεί είναι φυσιολογικά και θα έκαναν τη λίστα
		// θόρυβο. Τα στοιχεία εταιρείας/εκπροσώπου μετράνε μόνο όταν φαίνονται.
		var ESSENTIAL = ['first_name', 'last_name', 'company_name', 'afm', 'doy', 'adt', 'street', 'street_no',
			'postal_code', 'city', 'mobile', 'supply_number', 'gas_meter_type', 'rep_first_name', 'rep_last_name'];

		function emptyPrinted() {
			var out = [];
			var wanted = ESSENTIAL.slice();
			// Λογαριασμός με email: χωρίς email ο πελάτης δεν θα τον πάρει ποτέ.
			if (/^(email|both)$/.test(readField('bill_delivery'))) wanted.push('email');
			printed.names.filter(function (n) { return wanted.indexOf(n) > -1; }).forEach(function (n) {
				var f = root.querySelector('.ecrm-field[data-for="' + n + '"]');
				if (!f || !shownInForm(f)) return;
				var input = f.querySelector('[name="' + n + '"]');
				// Chips, checkboxes: δεν έχουν «κενό» που να κρίνεται εδώ.
				if (!input || input.type === 'checkbox' || input.type === 'radio' || input.type === 'hidden') return;
				if (String(input.value || '').trim()) return;
				var lab = f.querySelector('.ecrm-field__label');
				out.push({ label: (lab && lab.textContent.trim()) || printed.labels[n] || n, el: f });
			});
			return out;
		}

		function requiredDocs() {
			var qs = '?activation_type=' + encodeURIComponent(state.activation_type || '') +
				'&energy_type=' + encodeURIComponent(state.energy_type || '') +
				'&contract_id=' + (state.contract_id || 0) +
				// (432) Protergia: ο πίνακάς της θέλει πάροχο, κατηγορία, πελάτη, ισχύ.
				'&provider_id=' + (state.provider_id || 0) +
				'&category=' + encodeURIComponent(state.category || '') +
				'&customer_type=' + encodeURIComponent(state.customer_type || '') +
				'&company_type=' + encodeURIComponent(fieldVal('company_type')) +
				'&agreed_power=' + encodeURIComponent(fieldVal('agreed_power'));
			return fetch(api('/docs/required') + qs, { headers: headers() })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (!d || !d.ok) return [];
					var have = (d.present || []).slice();
					state.files.forEach(function (f) { have.push(f.kind); });
					// Σε κινητή, «λογαριασμός παρόχου» είναι ο λογαριασμός τηλεφωνίας (ECRM_Docs::checklist).
					if (state.energy_type === 'mobile' && have.indexOf('telecom_bill') > -1) have.push('provider_bill');
					// (432) Γραμμή «ένα από»: αρκεί ένα είδος, ή το πεδίο της (ενδείξεις).
					var rows = (d.required || []).map(function (r) {
						var kinds = r.kinds || [r.kind];
						var ok = kinds.some(function (k) { return have.indexOf(k) > -1; }) || !!(r.field && fieldVal(r.field).trim())
							|| (r.unless || []).some(function (k) { return have.indexOf(k) > -1; });
						return { label: r.label, ok: ok };
					});
					// (489) ΔΕΗ Fiber επαγγελματικό: υπενθύμιση. Φαίνεται με «!» και
					// φεύγει μόλις ανέβει έγγραφο του είδους της.
					(d.remind || []).forEach(function (r) {
						// (516) ΗΡΩΝ: οι ενδείξεις περνούν και γραμμένες στη φόρμα.
						var ok = (r.kinds || []).some(function (k) { return have.indexOf(k) > -1; })
							|| !!(r.field && fieldVal(r.field).trim());
						rows.push({ label: r.label, ok: ok, remind: true });
					});
					return rows;
				})
				// Χωρίς σύνδεση η λίστα δεν ξέρει τι απαιτείται: δεν λέει τίποτα.
				.catch(function () { return []; });
		}

		function goToField(el) {
			var step = el.closest('[data-wstep]');
			if (step) goStep(parseInt(step.getAttribute('data-wstep'), 10), false);
			setTimeout(function () {
				if (el.scrollIntoView) el.scrollIntoView({ block: 'center' });
				var i = el.querySelector('input:not([type=hidden]), select, textarea, button') || el;
				if (i.focus) i.focus();
			}, 60);
		}

		function preflight(proceed) {
			var drop = q('[data-drop]');
			var fields = emptyPrinted();
			var photos = state.files.filter(function (f) {
				return f.kept && f.check && f.check.problems && f.check.problems.length;
			});

			requiredDocs().then(function (docs) {
				var missingDocs = docs.filter(function (d) { return !d.ok; });
				var count = missingDocs.length + fields.length + photos.length;
				if (!count) { proceed(); return; }

				var targets = [];
				function row(mark, cls, text, target, action) {
					var go = '';
					if (target) { targets.push(target); go = '<button type="button" class="ecrm-pf__go" data-pf-go="' + (targets.length - 1) + '">' + esc(action) + '</button>'; }
					return '<li><span class="ecrm-pf__m ' + cls + '">' + mark + '</span><span>' + esc(text) + '</span>' + go + '</li>';
				}

				var body = '';
				if (missingDocs.length) {
					body += '<div class="ecrm-pf__grp"><b>Δικαιολογητικά</b><ul>' + docs.map(function (d) {
						if (d.ok) return row('✓', 'is-ok', d.label);
						return d.remind ? row('!', 'is-warn', d.label, drop, 'Πρόσθεσε') : row('✕', 'is-bad', d.label, drop, 'Πρόσθεσε');
					}).join('') + '</ul></div>';
				}
				if (fields.length) {
					body += '<div class="ecrm-pf__grp"><b>Κενά στο έντυπο του παρόχου</b><ul>' + fields.map(function (f) {
						return row('!', 'is-warn', f.label, f.el, 'Συμπλήρωσε');
					}).join('') + '</ul></div>';
				}
				if (photos.length) {
					body += '<div class="ecrm-pf__grp"><b>Φωτογραφίες</b><ul>' + photos.map(function (f) {
						return row('!', 'is-warn', f.file.name + ': ' + f.check.problems[0].text.split('.')[0].toLowerCase(), q('[data-filelist]'), 'Δες');
					}).join('') + '</ul></div>';
				}

				// Σελίδα χωρίς το κέλυφος (shortcode φόρμας μόνο): ο διάλογος θέλει
				// το #ecrm-app. Εκεί αρκεί ένα confirm με την ίδια λίστα.
				if (!document.getElementById('ecrm-app')) {
					var lines = missingDocs.map(function (d) { return '• ' + d.label; })
						.concat(fields.map(function (f) { return '• ' + f.label; }))
						.concat(photos.map(function (f) { return '• ' + f.file.name; }));
					if (confirm('Λείπουν:\n' + lines.join('\n') + '\n\nΟριστικοποίηση έτσι;')) proceed();
					return;
				}

				var dlg = openDialog({
					eyebrow: 'Πριν την αποστολή',
					title: count === 1 ? 'Λείπει 1 πράγμα' : 'Λείπουν ' + count + ' πράγματα',
					lead: 'Η αίτηση μπορεί να φύγει και έτσι, αλλά ο πάροχος μάλλον θα τη γυρίσει πίσω.',
					body: '<div class="ecrm-pf">' + body + '</div>',
					cancel: 'Οριστικοποίηση έτσι',
					confirm: 'Διόρθωσε',
					onConfirm: function (ov, close) { close(); if (targets[0]) goToField(targets[0]); },
				});
				var anyway = dlg.el.querySelector('.ecrm-modal__bar [data-x]');
				if (anyway) anyway.addEventListener('click', proceed);
				dlg.el.querySelectorAll('[data-pf-go]').forEach(function (b) {
					b.addEventListener('click', function () {
						var t = targets[parseInt(b.getAttribute('data-pf-go'), 10)];
						dlg.close();
						if (t) goToField(t);
					});
				});
			});
		}

		/* (354) Η «Οριστικοποίηση» βάζει την αίτηση κατευθείαν σε Καταχώρηση
		 * (11/11/2026, αίτημα ιδιοκτήτη), ώστε να μπορεί να σταλεί αμέσως για
		 * υπογραφή. Ως τότε έγραφε Presale. */
		var FINAL = 'registration';

		function save(status, btn, checked) {
			if (status === FINAL && !state.provider_id) { toast('Διάλεξε πάροχο πρώτα.', false); return; }
			// GDPR: consent required to finalize.
			var consentEl = q('[data-consent]');
			if (status === FINAL && consentEl && !consentEl.checked) {
				toast('Απαιτείται η συναίνεση του πελάτη (GDPR) για οριστικοποίηση.', false);
				consentEl.focus();
				return;
			}
			// Hard-block finalize on a missing or invalid ΑΦΜ. Missing is the
			// newer of the two: duplicate detection and search by full ΑΦΜ both
			// run on afm_hash and nothing else, so a customer saved without one
			// can never be flagged as a duplicate. The server refuses this too
			// — DraftExitGate, from both endpoints — and this is here so the
			// agent is told before the round trip, next to the field.
			var afmv = readField('afm');
			if (status === FINAL && !afmv) {
				toast('Χρειάζεται ΑΦΜ πελάτη για την οριστικοποίηση.', false);
				fieldNote(afmEl, 'Συμπλήρωσε το ΑΦΜ του πελάτη.', 'err');
				// (427) Το ΑΦΜ είναι στο βήμα 3, η «Οριστικοποίηση» στο 4:
				// σκέτο focus() σε κρυμμένο βήμα δεν δείχνει τίποτα.
				if (afmEl) goToField(afmEl);
				return;
			}
			if (status === FINAL && afmv && !validAfm(afmv)) {
				toast('Μη έγκυρο ΑΦΜ — διόρθωσέ το πριν την οριστικοποίηση.', false);
				fieldNote(afmEl, 'Μη έγκυρο ΑΦΜ (έλεγχος ψηφίου).', 'err');
				if (afmEl) goToField(afmEl);
				return;
			}
			// (426) Εγγύηση ΔΕΗ: υποχρεωτική, το 0 μετράει ως ποσό. Ο server
			// αρνείται το ίδιο (DraftExitGate::MISSING_GUARANTEE).
			if (status === FINAL && printed.requiresGuarantee && !isAmount(readField('guarantee'))) {
				var guaranteeEl = root.querySelector('[name="guarantee"]');
				toast('Η ΔΕΗ ζητά ποσό εγγύησης στην αίτηση.', false);
				fieldNote(guaranteeEl, 'Γράψε το ποσό της εγγύησης (0 αν δεν υπάρχει).', 'err');
				if (guaranteeEl) goToField(guaranteeEl);
				return;
			}
			// (483) Volton: η απάντηση ΝΑΙ/ΟΧΙ στη συναίνεση συνεργατών. Ο server
			// αρνείται το ίδιο (DraftExitGate::MISSING_PARTNER_CONSENT).
			if (status === FINAL && isVoltonProvider() && (state.energy_type === 'power' || state.energy_type === 'gas') && !readField('partner_consent')) {
				var consentEl = root.querySelector('[name="partner_consent"]');
				toast('Η Volton ζητά απάντηση ΝΑΙ/ΟΧΙ στη συναίνεση για προωθητικές επικοινωνίες συνεργατών.', false);
				fieldNote(consentEl, 'Διάλεξε Ναι ή Όχι (ό,τι απαντήσει ο πελάτης).', 'err');
				if (consentEl) goToField(consentEl);
				return;
			}
			// (341) Έλεγχος πριν την αποστολή, μία φορά ανά πάτημα.
			if (status === FINAL && !checked) {
				preflight(function () { save(status, btn, true); });
				return;
			}
			// Duplicate check on finalize: warn if same ΑΦΜ or παροχή already exists.
			if (status === FINAL) {
				var afm = readField('afm'), supply = readField('supply_number');
				if (afm || supply) {
					btn.disabled = true;
					fetch(api('/customers/check') + '?afm=' + encodeURIComponent(afm) + '&supply=' + encodeURIComponent(supply), { headers: headers(false) })
						.then(function (r) { return r.json(); })
						.then(function (d) {
							btn.disabled = false;
							if (d && d.ok && d.matches && d.matches.length) {
								var m = d.matches[0];
								var msg = 'Υπάρχει ήδη σύμβαση (' + (m.code || '') + ') για ' + (m.name || 'πελάτη') +
									(m.afm && m.afm === afm ? ' με ίδιο ΑΦΜ' : '') + (m.supply && m.supply === supply ? ' με ίδια παροχή' : '') +
									'.\\n\\nΘες να συνεχίσεις την καταχώρηση;';
								if (confirm(msg)) doSave(status, btn);
							} else { doSave(status, btn); }
						})
						.catch(function () { doSave(status, btn); });
					return;
				}
			}
			doSave(status, btn);
		}

		/**
		 * Η αποθήκευση δεν έφυγε ποτέ από τη συσκευή — κράτησέ την.
		 *
		 * ΜΟΝΟ δημιουργία μπαίνει σε ουρά, όπως ορίζει το §2Δ. Η ενημέρωση
		 * υπάρχουσας σύμβασης μένει έξω επίτηδες: δεν έχει κλειδί
		 * ιδεμποτέντσιας (το (259) το στέλνει μόνο σε δημιουργία), οπότε δύο
		 * καθυστερημένες ενημερώσεις θα μπορούσαν να εφαρμοστούν ανάποδα και
		 * να επαναφέρουν παλιά τιμή πάνω σε νεότερη. Μια ουρά που χαλάει
		 * σιωπηλά δεδομένα είναι χειρότερη από καθόλου ουρά.
		 */
		function queueSave(payload) {
			if (payload.contract_id) {
				toast('Σφάλμα δικτύου — οι αλλαγές δεν αποθηκεύτηκαν.', false);

				return;
			}

			return enqueueContract(payload, state.files).then(function (r) {
				if (!r || !r.ok) { toast((r && r.reason) || 'Σφάλμα δικτύου.', false); return; }

				/* Το `dirty` πέφτει επειδή η δουλειά ΕΙΝΑΙ αποθηκευμένη -- σε
				 * IndexedDB, όχι στον server, αλλά αποθηκευμένη. Το
				 * beforeunload θα ήταν ψέμα: το κλείσιμο της καρτέλας δεν
				 * χάνει πια τίποτα. */
				dirty = false;

				/* (316) Οριστικοποίηση χωρίς σύνδεση: η αίτηση ΠΑΡΑΔΟΘΗΚΕ, οπότε
				 * η οθόνη το δείχνει -- καθαρή φόρμα, βήμα 1, νέο κλειδί
				 * ιδεμποτέντσιας. Αν έμενε η ίδια φόρμα, ο συνεργάτης θα πατούσε
				 * ξανά και ξανά νομίζοντας ότι δεν έγινε τίποτα (screenshot
				 * ιδιοκτήτη, 15/10). Το «Αποθήκευση προσωρινά» μένει στη φόρμα
				 * επίτηδες: εκεί ο συνεργάτης συνεχίζει, και η επόμενη αποθήκευση
				 * με το ΙΔΙΟ κλειδί αντικαθιστά την εγγραφή της ουράς. */
				if (payload.status === FINAL) {
					resetForm();
					try { window.scrollTo(0, 0); } catch (e) {}
					toast('✓ Η αίτηση κρατήθηκε στο κινητό και θα σταλεί αυτόματα μόλις υπάρξει σύνδεση. Ξεκίνα νέα αίτηση.');

					return;
				}

				toast('Εκτός σύνδεσης — η αίτηση μπήκε σε ουρά και θα σταλεί μόλις γυρίσει το δίκτυο.');
			});
		}

		function doSave(status, btn) {
			btn.disabled = true;
			var payload = collect(status);
			fetch(api('/contracts'), { method: 'POST', headers: headers(true), body: JSON.stringify(payload) })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (d && d.ok) {
						state.contract_id = d.contract_id; state.customer_id = d.customer_id;
						markLoaded();
						dirty = false;
						/* Επιτυχής απευθείας αποθήκευση παίρνει πίσω την
						 * κυριότητα από την ουρά. Χωρίς αυτό, μια αίτηση που
						 * είχε μπει σε ουρά offline και μετά αποθηκεύτηκε
						 * χειροκίνητα online θα ανέβαζε τα ίδια έγγραφα δύο
						 * φορές -- μία από την uploadFiles() παρακάτω και μία
						 * από την ουρά. Ενα σημείο κυριότητας, πάντα. */
						forget(payload.client_request_id);
						// An undefined status means "fields only, no transition".
						// `replayed` σημαίνει ότι ο server αναγνώρισε επανάληψη του ίδιου
						// αιτήματος και επέστρεψε την ΑΡΧΙΚΗ σύμβαση αντί να φτιάξει δεύτερη.
						// «Αποθηκεύτηκε» θα ήταν ψέμα με καλή πρόθεση: ο συνεργάτης πρέπει να
						// ξέρει ότι δεν έγινε τώρα.
						toast(d.replayed
							? 'Η αίτηση είχε ήδη καταχωρηθεί -- δεν δημιουργήθηκε δεύτερη.'
							: (!status
								? 'Οι αλλαγές αποθηκεύτηκαν.'
								: (status === 'draft' ? 'Αποθηκεύτηκε προσωρινά.' : 'Η αίτηση καταχωρήθηκε. Μπορείς να τη στείλεις για υπογραφή.')));
						// Finalising moves the form off draft, so the pair of
						// buttons on screen has to move with it.
						setStage(status || state.status);
						uploadFiles();
					} else {
						toast((d && d.error) || 'Η αποθήκευση απέτυχε.', false);
						// (427) Ο server λέει ποιο πεδίο φταίει (ΑΦΜ, email,
						// εγγύηση ΔΕΗ): το μήνυμα πάει κάτω από αυτό, και η φόρμα
						// πηγαίνει στο βήμα του.
						var badEl = d && d.field ? root.querySelector('[name="' + d.field + '"]') : null;
						if (badEl && badEl.type !== 'hidden' && d.error) { fieldNote(badEl, d.error, 'err'); goToField(badEl); }
					}
				})
				.catch(function () { return queueSave(payload); })
				.finally(function () { btn.disabled = false; });
		}
		q('[data-save-draft]').addEventListener('click', function () { save('draft', this); });
		q('[data-finalize]').addEventListener('click', function () { save(FINAL, this); });
		// No status in the payload: collect() puts `status: undefined`, which
		// JSON.stringify drops, and contractFrom() then omits the column
		// entirely — the same no-op path an ordinary field edit already takes.
		q('[data-save-changes]').addEventListener('click', function () { save(undefined, this); });

		// ---- action banners (PDF / email sign / live link) ----------------
		function ensureSaved(cb) {
			if (state.contract_id) { cb(); return; }
			// auto-save a draft first so the actions have a contract to work on
			toast('Αποθήκευση πρόχειρου…');
			var draft = collect('draft');
			fetch(api('/contracts'), { method: 'POST', headers: headers(true), body: JSON.stringify(draft) })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					// Ιδια κυριότητα με το doSave(): πέτυχε απευθείας, άρα η
					// ουρά δεν κρατά πια τίποτα γι' αυτή την αίτηση.
					if (d && d.ok) { forget(draft.client_request_id); state.contract_id = d.contract_id; state.customer_id = d.customer_id; markLoaded(); uploadFiles(); cb(); }
					else { toast('Αποτυχία αποθήκευσης.', false); }
				})
				.catch(function () { toast('Σφάλμα δικτύου.', false); });
		}

		function openPdf(btn, win) {
			var id = state.contract_id; btn.style.opacity = '.6';
			fetch(api('/contracts/' + id + '/provider-form'), { headers: headers(false) })
				.then(function (r) { return r.text(); })
				.then(function (x) {
					var d = JSON.parse(x);
					if (!d || !d.ok) throw new Error((d && d.error) || 'fail');
					var bin = atob(d.b64), len = bin.length, arr = new Uint8Array(len);
					for (var i = 0; i < len; i++) { arr[i] = bin.charCodeAt(i); }
					var url = URL.createObjectURL(new Blob([arr], { type: 'application/pdf' }));
					if (win) { win.location.href = url; } else { window.open(url, '_blank'); }
					btn.style.opacity = '';
				})
				.catch(function (e) { if (win) { try { win.close(); } catch (er) {} } toast((e && e.message) || 'Αποτυχία δημιουργίας εντύπου.', false); btn.style.opacity = ''; });
		}

		// 3β-Γ, 04/09/2026: εμφανίζει/κρύβει τον επιλογέα ρόλου πάνω από τα
		// κουμπιά αποστολής του Βήματος 4, ίδιο μοτίβο με το dialog της
		// καρτέλας σύμβασης. Byte-for-byte χωρίς αλλαγή για κάθε άλλη αίτηση:
		// state.signatures μένει null, twoRoles false, το block μένει hidden
		// και το payload δεν αποκτά ποτέ `role`.
		function renderSignWho() {
			var wrap = q('[data-signwho]'), btnsEl = q('[data-signwho-btns]');
			if (!wrap || !btnsEl) return;

			var sig = state.signatures;
			var twoRoles = !!(sig && sig.required && sig.required.length > 1);
			wrap.hidden = !twoRoles;
			if (!twoRoles) { state.sendRole = 'mobile'; return; }

			var collected = sig.collected || [];
			var ROLES = [
				{ role: 'mobile', label: 'Πελάτης κινητής' },
				{ role: 'energy', label: 'Πελάτης ενέργειας' }
			];
			// Προεπιλογή: αυτός που λείπει. Αν λείπουν και οι δύο ή υπέγραψαν
			// και οι δύο, ο πελάτης κινητής -- ίδια απόφαση 04/09 με το dialog.
			var missing = ROLES.filter(function (r) { return collected.indexOf(r.role) === -1; });
			state.sendRole = missing.length === 1 ? missing[0].role : 'mobile';

			btnsEl.innerHTML = ROLES.map(function (r) {
				var signed = collected.indexOf(r.role) !== -1;
				return '<button type="button" class="ecrm-whopick__b' + (state.sendRole === r.role ? ' is-on' : '') + '" data-signwho-role="' + esc(r.role) + '">' +
					'<span class="ecrm-whopick__t">' + esc(r.label) + '</span>' +
					'<span class="ecrm-whopick__s ' + (signed ? 'ecrm-whopick__s--ok' : 'ecrm-whopick__s--wait') + '">' + (signed ? '✓ υπέγραψε' : 'λείπει') + '</span>' +
					'</button>';
			}).join('');

			btnsEl.querySelectorAll('[data-signwho-role]').forEach(function (b) {
				b.addEventListener('click', function () {
					state.sendRole = this.getAttribute('data-signwho-role');
					btnsEl.querySelectorAll('[data-signwho-role]').forEach(function (x) { x.classList.remove('is-on'); });
					this.classList.add('is-on');
				});
			});
		}

		function sendSignEmail(btn) {
			var id = state.contract_id;
			var twoRoles = !!(state.signatures && state.signatures.required && state.signatures.required.length > 1);
			var payload = { email: true };
			if (twoRoles) { payload.role = state.sendRole; }
			btn.style.opacity = '.6';
			fetch(api('/contracts/' + id + '/sign-link'), { method: 'POST', headers: headers(true), body: JSON.stringify(payload) })
				.then(function (r) { return r.json(); })
				.then(function (d) { btn.style.opacity = ''; if (d && d.ok && d.emailed) toast('Στάλθηκε email υπογραφής στον πελάτη.'); else if (d && d.ok) toast('Ο πελάτης δεν έχει καταχωρημένο email.', false); else toast((d && d.error) || 'Αποτυχία αποστολής.', false); })
				.catch(function () { btn.style.opacity = ''; toast('Σφάλμα δικτύου.', false); });
		}

		function makeLiveLink(btn) {
			var id = state.contract_id;
			var twoRoles = !!(state.signatures && state.signatures.required && state.signatures.required.length > 1);
			var payload = { email: false };
			if (twoRoles) { payload.role = state.sendRole; }
			btn.style.opacity = '.6';
			fetch(api('/contracts/' + id + '/sign-link'), { method: 'POST', headers: headers(true), body: JSON.stringify(payload) })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					btn.style.opacity = '';
					if (d && d.ok && d.url) {
						if (navigator.clipboard) { navigator.clipboard.writeText(d.url).then(function () { toast('Ο σύνδεσμος αντιγράφηκε.'); }, function () { prompt('Σύνδεσμος υπογραφής:', d.url); }); }
						else { prompt('Σύνδεσμος υπογραφής:', d.url); }
					} else { toast((d && d.error) || 'Αποτυχία.', false); }
				})
				.catch(function () { btn.style.opacity = ''; toast('Σφάλμα δικτύου.', false); });
		}

		// (326) Η δίδυμη αίτηση (αέριο από ρεύμα, ρεύμα από αέριο): ο server
		// τη φτιάχνει -- ή επιστρέφει την υπάρχουσα -- και ανοίγει εδώ, στη
		// θέση της τρέχουσας, που μόλις αποθηκεύτηκε από το ensureSaved().
		function addCompanion(btn) {
			var id = state.contract_id;
			btn.disabled = true;
			fetch(api('/contracts/' + id + '/companion'), { method: 'POST', headers: headers(true) })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (!d || !d.ok || !d.contract_id) { throw new Error((d && d.error) || 'Αποτυχία.'); }
					toast(d.existing
						? 'Υπάρχει ήδη: ' + (d.code || '') + ' -- άνοιξε για επεξεργασία.'
						: 'Δημιουργήθηκε ' + (d.code || '') + ' -- συμπλήρωσε πρόγραμμα και μετρητή.');
					return fetch(api('/contracts/' + d.contract_id), { headers: headers(false) })
						.then(function (r) { return r.json(); })
						.then(function (dd) { applyEdit(dd.contract || dd); });
				})
				.catch(function (e) { toast((e && e.message) || 'Σφάλμα δικτύου.', false); })
				.finally(function () { btn.disabled = false; });
		}

		qa('[data-act]').forEach(function (b) {
			b.addEventListener('click', function () {
				var act = this.getAttribute('data-act'); var btn = this;
				var win = (act === 'pdf') ? window.open('', '_blank') : null;
				ensureSaved(function () {
					if (act === 'pdf') openPdf(btn, win);
					else if (act === 'email') sendSignEmail(btn);
					else if (act === 'livelink') makeLiveLink(btn);
					else if (act === 'companion') addCompanion(btn);
				});
			});
		});
	}

	window.ECRMForm = {
		init: initForm,
		edit: function (c) { if (_editFn) _editFn(c); },
		reset: function () { if (_resetFn) _resetFn(); },
		attach: function (files, kind) { if (_attachFn) _attachFn(files, kind); },
		// (331) Η εξοικονόμηση από την «Πρόταση από λογαριασμό», για το «Τι λέω».
		advice: function (a) { if (_adviceFn) _adviceFn(a); },
		// Το κλείσιμο/άνοιγμα άλλης σύμβασης ενώ η φόρμα έχει αχρωμάτιστες
		// αλλαγές (dirty) περνάει από εδώ πριν καλέσει reset()/edit() πάνω
		// της -- βλ. ecrm-app.js, τα δύο σημεία που καλούν reset() για να
		// ξεκινήσουν αλλού (νέα αίτηση από το πλαϊνό μενού, επεξεργασία
		// άλλης σύμβασης). Το ίδιο dirty flag με το beforeunload.
		isDirty: function () { return _isDirtyFn ? _isDirtyFn() : false; }
	};

	// Standalone auto-init
	document.addEventListener('DOMContentLoaded', function () {
		var standalone = document.querySelector('.ecrm[data-standalone] .ecrm-form');
		if (standalone) initForm(standalone);
	});
})();
