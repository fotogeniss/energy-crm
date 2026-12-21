import { api, esc, fetch, H, toast } from '@energy-crm/util';
import { wire } from '@energy-crm/navigate';
import { count as queueCount, flush as queueFlush, forget as queueForget, onChange as onQueueChange, pending as queuePending, purgeExpired, retryNow } from '@energy-crm/queue';
import { openDetail } from '@energy-crm/view-detail';
import { loadContracts, setContractsFilter, setContractsFromHash, setContractsReason } from '@energy-crm/view-contracts';
import { loadPending } from '@energy-crm/view-pending';
import { loadDocuments, setDocumentsFilter } from '@energy-crm/view-documents';
import { loadCommissions } from '@energy-crm/view-commissions';
import { loadAnalytics } from '@energy-crm/view-analytics';
import { loadLeads } from '@energy-crm/view-leads';
import { loadRenewals, renewContract, setRenewalsScope } from '@energy-crm/view-renewals';
import { setScope } from '@energy-crm/scope';
import { loadTasks } from '@energy-crm/view-tasks';
import { loadCalc } from '@energy-crm/view-calc';
import { loadCustomers } from '@energy-crm/view-customers';
import { loadDashboard, openStoreMonth } from '@energy-crm/view-dashboard';
import { initImport } from '@energy-crm/view-import';
import { loadKB } from '@energy-crm/view-kb';
import { loadTraining } from '@energy-crm/view-training';
import { initInstallBanner, loadInstall } from '@energy-crm/view-install';
import { initDatePick } from '@energy-crm/datepick';
import { initSelectSheet } from '@energy-crm/select-sheet';
import { loadNetwork } from '@energy-crm/view-network';
import { loadTeam } from '@energy-crm/view-team';
import { openPartner } from '@energy-crm/view-partner';
import { openCustomerCard } from '@energy-crm/view-customer-card';
import { loadTeamLive } from '@energy-crm/view-team-live';
import { loadGroups } from '@energy-crm/view-groups';
import { loadEscalations } from '@energy-crm/view-escalations';
import { initTickets, loadTickets, openTicket } from '@energy-crm/tickets';
import { loadProfile } from '@energy-crm/view-profile';

/* Energy CRM — το κέλυφος, και μόνο αυτό.
 *
 * Ό,τι απέμεινε αφού το Βήμα 9 έβγαλε τις δεκαπέντε οθόνες σε δικά τους
 * modules: η δρομολόγηση (hash ↔ όψη), το συρτάρι του κινητού, η καθολική
 * αναζήτηση της μπάρας, το καμπανάκι ειδοποιήσεων, και το boot.
 *
 * Το go() είναι ο ένας πίνακας που ξέρει ποια συνάρτηση φορτώνει ποια οθόνη.
 * Είναι σκόπιμα βαρετός: κάθε γραμμή του είναι ένα import, οπότε το γράφημα
 * εξαρτήσεων διαβάζεται από την κορυφή του αρχείου χωρίς να ψάξει κανείς.
 *
 * Οι τρεις συναρτήσεις που έχουν ανάγκη οι όψεις — go, openDetail, openEdit —
 * δίνονται μία φορά στο @energy-crm/navigate με wire(). Καμία όψη δεν εισάγει
 * το κέλυφος· έτσι δεν κλείνει κύκλος.
 *
 * Εξαρτάται από το ECRM (rest, nonce) και το window.ECRMForm (init της φόρμας). */
(function () {
	'use strict';

	var app = document.getElementById('ecrm-app');
	if (!app || typeof ECRM === 'undefined') return;

	// ---- routing ----------------------------------------------------------
	var loaded = {};
	var VIEWS = ['dashboard','new-contract','leads','contracts','pending','documents','tasks','customers','renewals','network','team','commissions','calc','kb','teamlive','groups','escalations','tickets','analytics','import','profile','training','install'];
	var suppressHash = false;
	// (379) «Το προφίλ μου»: ποια ενότητα ανοίγει (#profile/notifications).
	var profileSection = '';
	// ---- (407) Χωρίς σήμα: ποιες οθόνες ανοίγουν -------------------------
	// docs/UI-OFFLINE.html. Ανοίγουν μόνο όσες δεν δείχνουν στοιχεία πελατών:
	// η αίτηση (μπαίνει στην ουρά), η Βάση Γνώσης και η Εκπαίδευση (αντίγραφο
	// του service worker) και ο οδηγός εγκατάστασης. Όλες οι άλλες δείχνουν
	// μία κάρτα «θέλει σύνδεση» και ανοίγουν μόνες τους μόλις γυρίσει το σήμα.
	var OFFLINE_OK = ['new-contract', 'kb', 'training', 'install'];
	var NEED_NET_TITLE = {
		dashboard: 'Η Αρχική θέλει σύνδεση',
		leads: 'Οι Υποψήφιοι θέλουν σύνδεση',
		contracts: 'Οι Συμβάσεις θέλουν σύνδεση',
		pending: 'Οι Εκκρεμότητες θέλουν σύνδεση',
		documents: 'Τα Έγγραφα θέλουν σύνδεση',
		tasks: 'Οι Εργασίες θέλουν σύνδεση',
		customers: 'Οι Πελάτες θέλουν σύνδεση',
		renewals: 'Οι Λήξεις θέλουν σύνδεση',
		network: 'Οι Συνεργάτες θέλουν σύνδεση',
		team: 'Η ομάδα μου θέλει σύνδεση',
		teamlive: 'Η «Ομάδα τώρα» θέλει σύνδεση',
		groups: 'Οι «Ομάδες» θέλουν σύνδεση',
		escalations: 'Οι Κολλημένες αιτήσεις θέλουν σύνδεση',
		tickets: 'Οι Αναφορές θέλουν σύνδεση',
		import: 'Η Εισαγωγή Excel θέλει σύνδεση',
		commissions: 'Οι Προμήθειες θέλουν σύνδεση',
		calc: 'Η Προσφορά θέλει σύνδεση',
		analytics: 'Τα Στατιστικά θέλουν σύνδεση',
		profile: 'Το προφίλ μου θέλει σύνδεση',
		contract: 'Η σύμβαση θέλει σύνδεση',
		customer: 'Η καρτέλα του πελάτη θέλει σύνδεση',
		partner: 'Η καρτέλα του συνεργάτη θέλει σύνδεση',
		edit: 'Η επεξεργασία της αίτησης θέλει σύνδεση'
	};
	var NEED_NET_CAN = [
		['new-contract', 'Νέα αίτηση', 'Μπαίνει σε ουρά και φεύγει μόνη της'],
		['kb', 'Βάση Γνώσης', 'Δικαιολογητικά, εγγυήσεις, χρεώσεις'],
		['training', 'Εκπαίδευση', 'Τα μαθήματά σου']
	];
	// Το hash που περιμένει σύνδεση. Κενό = καμία οθόνη δεν περιμένει.
	var waitingFor = '';
	var needNetEl = null;

	app.querySelectorAll('[data-go]').forEach(function (b) {
		if (OFFLINE_OK.indexOf(b.getAttribute('data-go')) >= 0) { b.setAttribute('data-offline-ok', ''); }
	});

	function needsNet(view) {
		return !navigator.onLine && OFFLINE_OK.indexOf(view) < 0;
	}

	function hideNeedNet() {
		waitingFor = '';
		if (needNetEl) { needNetEl.hidden = true; }
	}

	/* «key» είναι η όψη (contracts) ή το είδος της καρτέλας (contract). Η
	 * κάρτα μπαίνει μία φορά δίπλα στις όψεις και απλώς ξαναγράφεται. */
	function showNeedNet(key, hash, navView) {
		var first = app.querySelector('.ecrm-view');
		if (!first) { return; }
		if (!needNetEl) {
			needNetEl = document.createElement('section');
			needNetEl.className = 'ecrm-card ecrm-neednet';
			needNetEl.setAttribute('role', 'status');
			first.parentNode.insertBefore(needNetEl, first);
			needNetEl.addEventListener('click', function (e) {
				var b = e.target.closest('[data-neednet-go]');
				if (b) { go(b.getAttribute('data-neednet-go')); }
			});
		}
		var can = NEED_NET_CAN.filter(function (c) {
			return !!app.querySelector('.ecrm-view[data-view="' + c[0] + '"]');
		}).map(function (c) {
			return '<button type="button" class="ecrm-neednet__go' + (c[0] === 'new-contract' ? ' is-main' : '') + '" data-neednet-go="' + esc(c[0]) + '">' +
				'<b>' + esc(c[1]) + '</b><span>' + esc(c[2]) + '</span></button>';
		}).join('');
		needNetEl.innerHTML =
			'<span class="ecrm-neednet__icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M7 18h10a4 4 0 0 0 .6-7.95A6 6 0 0 0 6.3 9.2 4.5 4.5 0 0 0 7 18z"/><path d="M4 4l16 16"/></svg></span>' +
			'<div class="ecrm-neednet__main">' +
				'<h2>' + esc(NEED_NET_TITLE[key] || 'Αυτή η οθόνη θέλει σύνδεση') + '</h2>' +
				'<p>Τα στοιχεία των πελατών δεν κρατιούνται στο κινητό. Η οθόνη θα ανοίξει μόνη της μόλις γυρίσει το σήμα.</p>' +
				'<div class="ecrm-neednet__can">' + can + '</div>' +
				'<div class="ecrm-neednet__wait"><i></i>Περιμένει σύνδεση…</div>' +
			'</div>';
		needNetEl.hidden = false;
		waitingFor = hash;

		app.setAttribute('data-view', navView || key);
		app.querySelectorAll('.ecrm-view').forEach(function (v) { v.classList.remove('is-active'); });
		app.querySelectorAll('.ecrm-nav__item[data-go]').forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-go') === (navView || key)); });
		window.scrollTo({ top: 0, behavior: 'smooth' });
	}

	function go(view) {
		// (494) Η «Προσφορά» μπορεί να είναι κρυφή (ECRM_App::OFFER_TAB): ένα
		// παλιό #calc πάει στην Αρχική αντί για άδεια σελίδα.
		if (view === 'calc' && !app.querySelector('.ecrm-view[data-view="calc"]')) view = 'dashboard';
		if (needsNet(view)) {
			if (!suppressHash && VIEWS.indexOf(view) >= 0) {
				try { if (location.hash.slice(1) !== view) history.pushState({ v: view }, '', '#' + view); } catch (e) {}
			}
			showNeedNet(view, view, view);
			return;
		}
		hideNeedNet();
		app.setAttribute('data-view', view);
		app.querySelectorAll('.ecrm-view').forEach(function (v) { v.classList.toggle('is-active', v.getAttribute('data-view') === view); });
		app.querySelectorAll('.ecrm-nav__item[data-go]').forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-go') === view); });
		window.scrollTo({ top: 0, behavior: 'smooth' });
		if (!suppressHash && VIEWS.indexOf(view) >= 0) {
			try { if (location.hash.slice(1) !== view) history.pushState({ v: view }, '', '#' + view); } catch (e) {}
		}

		if (view === 'dashboard') loadDashboard();
		if (view === 'contracts') loadContracts();
		if (view === 'team') loadTeam();
		if (view === 'network') loadNetwork();
		if (view === 'import') initImport();
		if (view === 'commissions') loadCommissions();
		if (view === 'analytics') loadAnalytics();
		if (view === 'teamlive') loadTeamLive();
		if (view === 'groups') loadGroups();
		if (view === 'escalations') loadEscalations();
		if (view === 'tickets') loadTickets();
		if (view === 'calc') loadCalc();
		if (view === 'kb') loadKB();
		if (view === 'training') loadTraining();
		if (view === 'install') loadInstall();
		if (view === 'leads') loadLeads();
		if (view === 'customers') loadCustomers();
		if (view === 'pending') loadPending();
		if (view === 'documents') loadDocuments();
		if (view === 'tasks') loadTasks();
		if (view === 'renewals') loadRenewals();
		if (view === 'profile') loadProfile(profileSection);
		if (view === 'new-contract' && !loaded.form) {
			var formRoot = app.querySelector('.ecrm-view[data-view="new-contract"] .ecrm-form');
			if (formRoot && window.ECRMForm) { window.ECRMForm.init(formRoot); loaded.form = true; }
		}
	}
	// ---- offline banner (docs/OFFLINE-MODEL.md §2Β) ------------------------
	// Ρητό αίτημα ιδιοκτήτη (08/09): σήμερα μια αποτυχία δικτύου δείχνει απλά
	// «Σφάλμα δικτύου» -- ο συνεργάτης το διαβάζει σαν «κάτι χάλασε», όχι σαν
	// «είσαι offline, θα φύγει μόλις γυρίσει». Το banner μένει ΟΣΟ διαρκεί η
	// αποσύνδεση -- δεν είναι toast (4 δευτερόλεπτα, ένα συμβάν που πέρασε),
	// είναι κατάσταση που συνεχίζεται μέχρι να αλλάξει.
	//
	// navigator.onLine + events online/offline, τίποτα παραπάνω -- ρητή
	// επιλογή του OFFLINE-MODEL.md, όχι δικό μου heartbeat/ping. Είναι γνωστό
	// αναξιόπιστο (π.χ. συνδεδεμένος σε LAN χωρίς πραγματικό internet δείχνει
	// online) αλλά φθηνό και σωστό στη μεγάλη πλειοψηφία -- «σήκωσε/έπεσε το
	// wifi/δεδομένα», που είναι το πραγματικό σενάριο εδώ.
	// (313) Η σελίδα ανοίχτηκε από το αντίγραφο του service worker (χωρίς
	// σύνδεση). Το nonce της μπορεί να είναι παλιό, οπότε η ουρά ΔΕΝ αδειάζει
	// από εδώ: μόλις υπάρξει σύνδεση η σελίδα ξαναφορτώνει από το δίκτυο και
	// αδειάζει εκείνη, με φρέσκο nonce. Δες ecrm-sw.js (313).
	var fromShell = document.documentElement.hasAttribute('data-ecrm-offline-shell');
	function reloadFresh() {
		try {
			var last = Number(sessionStorage.getItem('ecrm-shell-reload') || 0);
			if (Date.now() - last < 30000) { return false; }
			sessionStorage.setItem('ecrm-shell-reload', String(Date.now()));
		} catch (e) {}
		location.reload();
		return true;
	}
	// (316) Ποτέ ξαναφόρτωση πάνω σε φόρμα που γράφεται: θα χανόταν ό,τι δεν
	// έχει αποθηκευτεί ακόμα.
	function formBusy() {
		try { return !!(window.ECRMForm && window.ECRMForm.isDirty()); } catch (e) { return false; }
	}

	var offlineEl = app.querySelector('#ecrm-offline');
	var wasOffline = !navigator.onLine;
	function paintOnline() {
		// (407) Το μενού αχνίζει τις οθόνες που θέλουν σύνδεση (ecrm-app.css).
		app.setAttribute('data-net', navigator.onLine ? 'on' : 'off');
		if (!offlineEl) return;
		offlineEl.hidden = navigator.onLine;
	}
	window.addEventListener('online', function () {
		paintOnline();
		// Toast μόνο αν πράγματι ήμασταν offline -- ένα «Η σύνδεση επανήλθε»
		// σε κάθε φόρτωση σελίδας (ήδη online) θα ήταν θόρυβος χωρίς νόημα.
		if (wasOffline) { toast('Η σύνδεση επανήλθε.'); }
		wasOffline = false;
		// (407) Η οθόνη που περίμενε ανοίγει μόνη της, με φρέσκα στοιχεία.
		if (waitingFor) { var back = waitingFor; hideNeedNet(); route(back, false); }
		// Η Βάση Γνώσης / Εκπαίδευση από αντίγραφο ξαναφορτώνει ζωντανή.
		else if (app.querySelector('.ecrm-view.is-active .ecrm-savedcopy')) { go(app.getAttribute('data-view')); }
		autoSend(true);
	});
	window.addEventListener('offline', function () {
		wasOffline = true;
		paintOnline();
	});
	paintOnline();

	// ---- ουρά εκτός σύνδεσης (docs/OFFLINE-MODEL.md §2Δ) -------------------
	// Το κέλυφος είναι το ΜΟΝΟ σημείο που ξέρει για την ουρά συνολικά: η φόρμα
	// βάζει μέσα, εδώ αδειάζει. Ο λόγος είναι ότι η φόρμα ζει μόνο όσο ο
	// συνεργάτης βρίσκεται στην οθόνη «Νέα Σύμβαση», ενώ οι αιτήσεις πρέπει να
	// φεύγουν όποια οθόνη κι αν κοιτά -- και ιδίως όταν δεν κοιτά καμία.
	var queueEl   = app.querySelector('#ecrm-queue');
	var queueText = app.querySelector('[data-queue-text]');
	var queueBtn  = app.querySelector('[data-queue-retry]');

	function paintQueue(n) {
		if (!queueEl) { return; }

		queueEl.hidden = n === 0;

		if (n > 0 && queueText) {
			queueText.textContent = n === 1
				? 'Μία αίτηση δεν έχει σταλεί ακόμα.'
				: n + ' αιτήσεις δεν έχουν σταλεί ακόμα.';
		}
	}

	function drainQueue() {
		return queueFlush().then(function (rep) {
			if (rep.sent) {
				toast(rep.sent === 1 ? 'Στάλθηκε 1 αίτηση σε αναμονή.' : 'Στάλθηκαν ' + rep.sent + ' αιτήσεις σε αναμονή.');
			}

			// Το nonce έχει λήξει (ή έφυγε το cookie). Το (259) έδειξε ότι
			// φρέσκο nonce έρχεται σε κάθε ΕΠΙΤΥΧΗ απάντηση -- εδώ όμως δεν
			// υπήρξε καμία επιτυχής απάντηση για ώρες, οπότε δεν υπάρχει
			// τίποτα να το ανανεώσει. Το ΜΟΝΟ που δουλεύει είναι νέα φόρτωση
			// σελίδας, που ξανατυπώνει nonce όσο ζει η σύνδεση του χρήστη.
			// Λέγεται όπως είναι· η σιωπηλή απόρριψη απαγορεύεται ρητά (§2Δ).
			// (316) Αν η φόρμα δεν γράφεται, η ανανέωση γίνεται μόνη της.
			if (rep.auth && !(!formBusy() && reloadFresh())) {
				toast('Ανανέωσε τη σελίδα για να σταλούν οι αιτήσεις που περιμένουν.', false);
			}

			// (430) Στάλθηκαν, αλλά ως πρόχειρες: ο συνεργάτης πρέπει να ξέρει ότι
			// δεν οριστικοποιήθηκαν, και γιατί.
			if (rep.drafted) {
				toast((rep.drafted === 1
					? 'Μία αίτηση εκτός σύνδεσης αποθηκεύτηκε ως πρόχειρη'
					: rep.drafted + ' αιτήσεις εκτός σύνδεσης αποθηκεύτηκαν ως πρόχειρες')
					+ (rep.draftReason ? ': ' + rep.draftReason : '.') + ' Ολοκλήρωσέ τες από τις Αιτήσεις.', false);
			}

			if (rep.blocked) {
				toast(rep.blocked === 1
					? 'Μία αίτηση απορρίφθηκε και περιμένει διόρθωση.'
					: rep.blocked + ' αιτήσεις απορρίφθηκαν και περιμένουν διόρθωση.', false);
			}

			return rep;
		});
	}

	// ---- (316) αυτόματη αποστολή --------------------------------------------
	// Screenshot ιδιοκτήτη, 15/10: η αίτηση έφυγε μόνο όταν πάτησε «Στείλε
	// τώρα». Το 'online' μόνο του δεν φτάνει: στο κινητό έρχεται πριν δουλέψει
	// πραγματικά το δίκτυο (η πρώτη προσπάθεια αποτυγχάνει), δεν έρχεται καθόλου
	// όσο η εφαρμογή είναι στο παρασκήνιο, και το navigator.onLine λέει «ναι» σε
	// WiFi χωρίς ίντερνετ -- οπότε οι 5 προσπάθειες (MAX_ATTEMPTS) καίγονταν σε
	// λίγα λεπτά και η αυτόματη αποστολή σταματούσε για πάντα.
	// Τώρα: όσο υπάρχει κάτι στην ουρά, ξαναδοκιμάζει με αυξανόμενη αναμονή
	// (15″ → 5′ το πολύ) και αμέσως όταν γυρίσει το δίκτυο ή ανοίξει η εφαρμογή.
	// Το retryNow() μηδενίζει τον μετρητή· το όριο ενάντια στο σφυροκόπημα του
	// server είναι πλέον η αναμονή. Ό,τι ΑΡΝΗΘΗΚΕ ο server δεν ξαναστέλνεται.
	var AUTO_MIN = 15000, AUTO_MAX = 300000;
	var autoDelay = AUTO_MIN, autoTimer = null, autoBusy = false;
	function autoSchedule() {
		clearTimeout(autoTimer);
		autoTimer = setTimeout(function () { autoTimer = null; autoSend(false); }, autoDelay);
	}
	function autoSend(now) {
		if (now) { autoDelay = AUTO_MIN; }
		if (autoBusy) { return; }
		clearTimeout(autoTimer); autoTimer = null;
		autoBusy = true;
		queueCount().then(function (n) {
			if (!n) { autoDelay = AUTO_MIN; return null; }
			if (!navigator.onLine) { autoSchedule(); return null; }
			// Από αντίγραφο: φρέσκια σελίδα (φρέσκο nonce) αδειάζει εκείνη.
			if (fromShell && !formBusy() && reloadFresh()) { return null; }

			return retryNow().then(function (rep) {
				if (rep && rep.sent) {
					toast(rep.sent === 1 ? 'Στάλθηκε 1 αίτηση σε αναμονή.' : 'Στάλθηκαν ' + rep.sent + ' αιτήσεις σε αναμονή.');
				}
				if (rep && rep.auth && !formBusy() && reloadFresh()) { return; }
				autoDelay = (rep && rep.sent) ? AUTO_MIN : Math.min(autoDelay * 2, AUTO_MAX);

				return queueCount().then(function (left) { if (left) { autoSchedule(); } });
			});
		}).catch(function () { autoSchedule(); }).then(function () { autoBusy = false; });
	}
	document.addEventListener('visibilitychange', function () {
		if (document.visibilityState === 'visible') { autoSend(true); }
	});
	window.addEventListener('focus', function () { autoSend(true); });

	if (queueBtn) {
		queueBtn.addEventListener('click', function (e) {
			// Δεν πρέπει το «Στείλε τώρα» να ανοιγοκλείνει και το πάνελ από
			// κάτω -- σταματά τη διάδοση όπως ακριβώς το καμπανάκι.
			e.stopPropagation();
			queueBtn.disabled = true;
			retryNow().finally(function () { queueBtn.disabled = false; });
		});
	}

	// ---- πάνελ ουράς (Επίπεδο Ε, docs/UI-QUEUE-PANEL.html, εγκρίθηκε 09/09) --
	// Ίδιο σχήμα με το πάνελ ειδοποιήσεων (bellPanel) παρακάτω -- ίδιο μοτίβο
	// ανοίγματος/κλεισίματος, καμία νέα αφαίρεση. Μόνη ενέργεια πάνω σε
	// μπλοκαρισμένη εγγραφή είναι η διαγραφή (forget) -- σκόπιμα καμία inline
	// επεξεργασία (βλ. σημείωση στη μακέτα).
	var queuePanelToggle = app.querySelector('[data-queue-toggle]');
	var queuePanelEl     = app.querySelector('[data-queue-panel]');
	var queuePanelCount  = app.querySelector('[data-queue-panel-count]');
	var queuePanelList   = app.querySelector('[data-queue-panel-list]');

	function queueItemLabel(r) {
		if (r.payload) {
			var name = ((r.payload.first_name || '') + ' ' + (r.payload.last_name || '')).trim() || 'Χωρίς όνομα';
			return name + (r.payload.afm ? ' — ΑΦΜ ' + r.payload.afm : '');
		}
		// Εγγραφή μόνο-αρχείων (enqueueFiles) -- η σύμβαση ήδη υπάρχει, δεν
		// υπάρχει payload να διαβάσουμε όνομα/ΑΦΜ από αυτό.
		return 'Έγγραφα για σύμβαση #' + r.contractId;
	}

	function renderQueuePanel() {
		if (!queuePanelEl || !queuePanelList) return;

		queuePending().then(function (records) {
			if (queuePanelCount) {
				queuePanelCount.textContent = records.length === 1 ? '1 αίτηση' : records.length + ' αιτήσεις';
			}

			if (!records.length) {
				queuePanelList.innerHTML = '<div class="ecrm-queuepanel__empty">Καμία αίτηση σε αναμονή</div>';
				return;
			}

			queuePanelList.innerHTML = records.map(function (r) {
				var name = esc(queueItemLabel(r));
				var html = '<div class="ecrm-queueitem' + (r.blocked ? ' is-blocked' : '') + '">' +
					'<div class="ecrm-queueitem__dot"></div>' +
					'<div class="ecrm-queueitem__main">' +
					'<span class="ecrm-queueitem__name">' + name + '</span>';

				if (r.blocked) {
					html += '<span class="ecrm-queueitem__meta">Απορρίφθηκε από τον server</span>' +
						'<span class="ecrm-queueitem__err">' + esc(r.lastError || '') + '</span>' +
						'<div class="ecrm-queueitem__actions">' +
						'<button type="button" class="ecrm-queueitem__del" data-queue-del="' + r.id + '">Διαγραφή</button>' +
						'</div>';
				} else {
					html += '<span class="ecrm-queueitem__meta">Σε αναμονή δικτύου · θα σταλεί αυτόματα</span>';
				}

				html += '</div></div>';
				return html;
			}).join('');

			queuePanelList.querySelectorAll('[data-queue-del]').forEach(function (b) {
				b.addEventListener('click', function () {
					var id = this.getAttribute('data-queue-del');
					// Ίδιο μοτίβο με τη διαγραφή αρχείου στη φόρμα -- ένα
					// window.confirm() αρκεί, καμία δική του συνιστώσα διαλόγου.
					if (!window.confirm('Η αίτηση θα διαγραφεί οριστικά — δεν θα σταλεί ποτέ, ούτε τα έγγραφά της. Συνέχεια;')) {
						return;
					}
					queueForget(id).then(renderQueuePanel);
				});
			});
		});
	}

	if (queuePanelToggle) {
		queuePanelToggle.addEventListener('click', function (e) {
			e.stopPropagation();
			if (queuePanelEl) {
				queuePanelEl.hidden = !queuePanelEl.hidden;
				queuePanelToggle.setAttribute('aria-expanded', queuePanelEl.hidden ? 'false' : 'true');
				if (!queuePanelEl.hidden) { renderQueuePanel(); }
			}
		});
		document.addEventListener('click', function (e) {
			if (queuePanelEl && !queuePanelEl.hidden && !queuePanelEl.contains(e.target) &&
				e.target !== queuePanelToggle && !queuePanelToggle.contains(e.target)) {
				queuePanelEl.hidden = true;
				queuePanelToggle.setAttribute('aria-expanded', 'false');
			}
		});
	}

	var lastQueueN = 0;
	onQueueChange(function (n) {
		paintQueue(n);
		// Μόλις μπει κάτι καινούργιο, ξεκινά ο κύκλος αποστολής.
		if (n > lastQueueN && !autoTimer && !autoBusy) { autoSchedule(); }
		lastQueueN = n;
		// Το πάνελ ξαναζωγραφίζεται μόνο όσο είναι ανοιχτό -- ίδια λογική με
		// το loadBell() παρακάτω (κλειστό πάνελ = καμία δουλειά μέχρι το
		// επόμενο άνοιγμα).
		if (queuePanelEl && !queuePanelEl.hidden) { renderQueuePanel(); }
	});
	queueCount().then(paintQueue);

	// Ο,τι πέρασε το TTL φεύγει πριν από κάθε άλλη κουβέντα -- και ο
	// συνεργάτης το μαθαίνει, γιατί «έληξε και σβήστηκε» είναι ακριβώς το
	// είδος του γεγονότος που δεν επιτρέπεται να συμβεί σιωπηλά.
	purgeExpired().then(function (n) {
		if (n) {
			toast(n === 1
				? 'Μία αίτηση σε αναμονή έληξε και διαγράφηκε — δεν στάλθηκε.'
				: n + ' αιτήσεις σε αναμονή έληξαν και διαγράφηκαν — δεν στάλθηκαν.', false);
		}

		// Από αντίγραφο και με σύνδεση (π.χ. το δίκτυο κόλλησε μια στιγμή):
		// ξαναφόρτωση αντί για άδειασμα με πιθανώς παλιό nonce.
		if (fromShell) {
			if (navigator.onLine) { setTimeout(function () { autoSend(true); }, 3000); }
			else { autoSchedule(); }
			return null;
		}

		return drainQueue().then(function () {
			return queueCount().then(function (n) { if (n) { autoSchedule(); } });
		});
	}).catch(function () {});

	// (313) Ο κατάλογος παρόχων για τη φόρμα χωρίς σύνδεση: ένα GET στο
	// παρασκήνιο, ώστε το service worker να έχει αντίγραφο ακόμα κι αν ο
	// συνεργάτης δεν άνοιξε ποτέ τη «Νέα αίτηση» με σύνδεση σε αυτό το κινητό.
	if (navigator.onLine && !fromShell && 'serviceWorker' in navigator) {
		setTimeout(function () { fetch(api('/providers'), { headers: H() }).catch(function () {}); }, 4000);
	}

	// ---- εμφάνιση: ανοιχτό / σκούρο -----------------------------------------
	// Το data-theme το γράφει ήδη η PHP στο ίδιο το .ecrm, οπότε εδώ μένει μόνο
	// η εναλλαγή. Αλλάζει ΠΡΩΤΑ η οθόνη και μετά ειδοποιείται ο διακομιστής: ο
	// χρήστης δεν περιμένει δίκτυο για να δει το κλικ του. Αν το POST αποτύχει,
	// η επιλογή ισχύει για τη συνεδρία και χάνεται στο επόμενο refresh — δεν
	// γυρίζουμε την οθόνη πίσω, γιατί ένα φλας είναι χειρότερο από μια χαμένη
	// προτίμηση.
	// Ένα μόνο σημείο εναλλαγής πλέον — ο διακόπτης του topbar (23/08, το παλιό
	// κουμπί στο footer του πλαϊνού μενού αφαιρέθηκε). querySelectorAll μένει
	// ούτως ή άλλως ανεκτικό αν ξαναχρειαστεί δεύτερο σημείο κάποια στιγμή.
	var themeBtns = app.querySelectorAll('[data-theme-toggle]');
	themeBtns.forEach(function (themeBtn) {
		themeBtn.addEventListener('click', function () {
			var next = app.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
			app.setAttribute('data-theme', next);
			themeBtns.forEach(function (b) {
				if (b.hasAttribute('aria-checked')) b.setAttribute('aria-checked', next === 'dark' ? 'true' : 'false');
			});
			fetch(api('/theme'), {
				method: 'POST',
				headers: Object.assign({ 'Content-Type': 'application/json' }, H()),
				body: JSON.stringify({ theme: next })
			// Best-effort: το tab άλλαξε ήδη οπτικά. Αν δεν αποθηκευτεί η
			// προτίμηση, το επόμενο load απλά ξαναδείχνει το προηγούμενο θέμα.
			}).catch(function () {});
		});
	});

	// (369) Πλαϊνή στήλη της νέας εμφάνισης: κάθε ομάδα μαζεύει με ένα πάτημα
	// και θυμάται την επιλογή· ανοιχτή από προεπιλογή. Μαζεμένη ομάδα δείχνει
	// ακόμη την ενεργή οθόνη της (CSS), ώστε να φαίνεται πού είσαι.
	app.querySelectorAll('[data-rail-grp]').forEach(function (g) {
		var key = 'ecrm_rail_' + g.getAttribute('data-rail-grp');
		var btn = g.querySelector('[data-rail-toggle]');
		if (!btn) return;
		function paint(open) {
			g.classList.toggle('is-shut', !open);
			btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		}
		try { if (localStorage.getItem(key) === '0') paint(false); } catch (e) {}
		btn.addEventListener('click', function () {
			var open = g.classList.contains('is-shut');
			paint(open);
			try { localStorage.setItem(key, open ? '1' : '0'); } catch (e) {}
		});
	});

	// (353) Νέα εμφάνιση «Signature»: μόνο για διαχειριστή, όσο είναι σε δοκιμή.
	// Το φύλλο της φορτώνει η PHP, άρα η αλλαγή θέλει ξαναφόρτωμα της σελίδας.
	app.querySelectorAll('[data-ui-toggle]').forEach(function (b) {
		b.addEventListener('click', function () {
			b.disabled = true;
			fetch(api('/ui'), {
				method: 'POST',
				headers: Object.assign({ 'Content-Type': 'application/json' }, H()),
				body: JSON.stringify({ ui: b.getAttribute('data-next') })
			}).then(function () { window.location.reload(); })
				.catch(function () { b.disabled = false; });
		});
	});

	app.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-go]');
		if (!btn) return;
		e.preventDefault();
		var g = btn.getAttribute('data-go');
		// Ένα KPI που ξέρει ποια κατάσταση δείχνει φιλτράρει τη λίστα αντί απλώς
		// να τη δείχνει. Μπαίνει ΠΡΙΝ το go(), γιατί το go() είναι που φορτώνει —
		// αλλιώς θα γινόταν δεύτερο fetch για ένα κλικ.
		if (g === 'contracts' && btn.hasAttribute('data-status')) {
			setContractsFilter(btn.getAttribute('data-status'));
		}
		// Clicking the sidebar "Νέα Σύμβαση" starts a fresh form -- ΑΛΛΑ
		// όχι σιωπηλά πάνω σε μια ήδη μισο-συμπληρωμένη: αναφέρθηκε 06/09 σαν
		// μέρος του ίδιου προβλήματος με το beforeunload (ecrm-form.js) --
		// εκεί προστατεύει από refresh/κλείσιμο, εδώ από αυτό το ΙΔΙΟ κλικ.
		if (g === 'new-contract' && btn.classList.contains('ecrm-nav__item') && window.ECRMForm && window.ECRMForm.reset) {
			if (window.ECRMForm.isDirty && window.ECRMForm.isDirty() &&
				!window.confirm('Η τρέχουσα αίτηση έχει μη αποθηκευμένες αλλαγές. Να ξεκινήσει νέα αίτηση και να χαθούν;')) {
				return;
			}
			window.ECRMForm.reset();
		}
		go(g);
	});

	// Sidebar collapse (persisted).
	try { if (localStorage.getItem('ecrm_sidebar') === '1') app.setAttribute('data-collapsed', '1'); } catch (e) {}
	var collapseBtn = app.querySelector('[data-collapse]');
	if (collapseBtn) collapseBtn.addEventListener('click', function () {
		// (396g) Στο κινητό το κουμπί είναι ✕: κλείνει το συρτάρι, δεν συμπτύσσει.
		// Ο ιδιοκτήτης (15/11): «όταν πατάω το μενού δεν κλείνει… βάλε ένα Χ».
		if (window.matchMedia('(max-width: 860px)').matches) { app.removeAttribute('data-mobnav'); return; }
		var on = app.getAttribute('data-collapsed') === '1';
		app.setAttribute('data-collapsed', on ? '0' : '1');
		try { localStorage.setItem('ecrm_sidebar', on ? '0' : '1'); } catch (e) {}
	});

	// «Περισσότερα» στο πλαϊνό μενού — πρόταση #2 του χαμηλής-εξοικείωσης πάσου
	// (docs/UI-NAV-MORE-COLLAPSE.html, εγκρίθηκε 23/08). Ανοιχτό από προεπιλογή
	// ΜΟΝΟ όσο δεν υπάρχει καμία αποθηκευμένη προτίμηση — δηλαδή στο πρώτο login
	// κάποιου, ώστε καμία διαδρομή να μη χαθεί αναξήτητα· μετά θυμάται ό,τι
	// διάλεξε ο χρήστης, ανοιχτό ή κλειστό.
	var moreBtn = app.querySelector('[data-nav-more-toggle]');
	var moreBody = app.querySelector('[data-nav-more-body]');
	if (moreBtn && moreBody) {
		var moreOpen = true;
		try {
			var saved = localStorage.getItem('ecrm_nav_more');
			if (saved !== null) moreOpen = saved === '1';
		} catch (e) {}
		function paintMore() {
			moreBtn.setAttribute('aria-expanded', moreOpen ? 'true' : 'false');
			moreBody.classList.toggle('is-open', moreOpen);
		}
		paintMore();
		moreBtn.addEventListener('click', function () {
			moreOpen = !moreOpen;
			paintMore();
			try { localStorage.setItem('ecrm_nav_more', moreOpen ? '1' : '0'); } catch (e) {}
		});
	}

	// ---- mobile nav drawer (off-canvas) ----------------------------------
	var mq = window.matchMedia('(max-width: 860px)');
	function closeMob() { app.removeAttribute('data-mobnav'); }
	var mobToggle = app.querySelector('[data-mobnav-toggle]');
	if (mobToggle) mobToggle.addEventListener('click', function () {
		app.setAttribute('data-mobnav', app.getAttribute('data-mobnav') === '1' ? '0' : '1');
	});
	if (collapseBtn) {
		var labelFor = function () { collapseBtn.setAttribute('aria-label', mq.matches ? 'Κλείσιμο μενού' : 'Σύμπτυξη μενού'); };
		labelFor();
		if (mq.addEventListener) mq.addEventListener('change', labelFor);
	}
	app.querySelectorAll('[data-mobnav-close]').forEach(function (b) { b.addEventListener('click', closeMob); });
	app.querySelectorAll('.ecrm-nav__item[data-go]').forEach(function (b) {
		b.addEventListener('click', function () { if (mq.matches) closeMob(); });
	});

	// ---- global search (topbar) ------------------------------------------
	var gEl = app.querySelector('[data-gsearch]');
	var gRes = app.querySelector('[data-gsearch-results]');
	var gT;
	if (gEl && gRes) {
		function gRender(list) {
			if (!list.length) { gRes.innerHTML = '<div class="ecrm-gsearch__empty">Κανένα αποτέλεσμα.</div>'; gRes.hidden = false; return; }
			gRes.innerHTML = list.map(function (r) {
				return '<button type="button" class="ecrm-gsearch__row" data-gid="' + r.id + '">' +
					'<span class="ecrm-gsearch__main">' + esc(r.customer) + (r.afm ? ' · ' + esc(r.afm) : '') + '</span>' +
					'<span class="ecrm-gsearch__meta">' + esc(r.code || '') + (r.provider ? ' · ' + esc(r.provider) : '') +
					' <span class="ecrm-badge ecrm-badge--' + esc(r.status) + '">' + esc(r.status_label) + '</span></span></button>';
			}).join('');
			gRes.hidden = false;
			gRes.querySelectorAll('[data-gid]').forEach(function (b) {
				b.addEventListener('click', function () {
					var id = +this.getAttribute('data-gid');
					gRes.hidden = true; gEl.value = '';
					if (typeof go === 'function') go('contracts');
					setTimeout(function () { openDetail(id); }, 50);
				});
			});
		}
		gEl.addEventListener('input', function () {
			var q = this.value.trim();
			clearTimeout(gT);
			if (q.length < 2) { gRes.hidden = true; return; }
			gT = setTimeout(function () {
				fetch(api('/search') + '?q=' + encodeURIComponent(q), { headers: H() })
					.then(function (r) { return r.json(); })
					.then(function (d) { if (d && d.ok) gRender(d.results || []); })
					// Background αναζήτηση: αποτυχία σημαίνει απλά καμία λίστα
					// αποτελεσμάτων -- δεν υπάρχει κάτι να γυρίσει πίσω.
					.catch(function () {});
			}, 250);
		});
		document.addEventListener('click', function (e) {
			if (!gEl.contains(e.target) && !gRes.contains(e.target)) gRes.hidden = true;
		});
	}

	// ---- notifications bell ----------------------------------------------
	var bellBtn = app.querySelector('[data-bell]');
	var bellPanel = app.querySelector('[data-bellpanel]');
	var bellBadge = app.querySelector('[data-bell-badge]');

	function loadBell() {
		if (!bellBtn) return;
		// (349) bell=1: χωρίς τις εκκρεμότητες που «καθάρισε» ο χρήστης.
		fetch(api('/notifications') + '?bell=1', { headers: H() })
			.then(function (r) { return r.json(); })
			.then(function (d) {
				if (!d || !d.ok) return;
				renderBell(d);
			})
			// Polling: αν αποτύχει, το κουδούνι μένει στην τελευταία γνωστή
			// κατάσταση μέχρι το επόμενο loadBell().
			.catch(function () {});
	}

	function renderBell(d) {
		var stale = d.stale || 0;
		var unread = d.unread || 0;
		if (bellBadge) {
			var total = stale + unread;
			if (total > 0) { bellBadge.hidden = false; bellBadge.textContent = total > 99 ? '99+' : total; }
			else { bellBadge.hidden = true; }
		}
		if (!bellPanel) return;
		var notifs = (d.notifs || []);
		var rows = (d.rows || []);
		var html = '';

		// (349) Μία κεφαλίδα με «Εκκαθάριση» όταν υπάρχει κάτι να καθαρίσει.
		// docs/UI-BELL-CLEAR.html.
		html += '<div class="ecrm-bellpanel__head"><b>Ειδοποιήσεις</b><span>' + (unread ? unread + ' νέες' : '') + '</span>' +
			(notifs.length || rows.length ? '<button type="button" class="ecrm-bellpanel__clear" data-bell-clear>Εκκαθάριση</button>' : '') + '</div>';

		if (!notifs.length && !rows.length) {
			html += '<div class="ecrm-bellpanel__empty">Δεν έχεις ειδοποιήσεις.</div>';
		}

		if (notifs.length) {
			html += '<div class="ecrm-bellpanel__list">' + notifs.slice(0, 10).map(function (n) {
				var main = '<span class="ecrm-bellitem__main"><span class="ecrm-bellitem__name">' + esc(n.title) + '</span>' +
					'<span class="ecrm-bellitem__meta">' + (n.gone ? 'η αίτηση δεν υπάρχει πια' : esc(n.body || '')) + '</span></span>';
				// (349) Χωρίς σύμβαση και χωρίς σύνδεσμο δεν ανοίγει τίποτα: δεν
				// είναι κουμπί, για να μη μοιάζει χαλασμένο.
				if (n.gone) {
					return '<div class="ecrm-bellitem is-gone"><span class="ecrm-bellitem__dot"></span>' + main + '</div>';
				}
				// (336) Ειδοποίηση με σύνδεσμο (π.χ. τιμές προς ενημέρωση): ανοίγει τη
				// σελίδα, όχι καρτέλα σύμβασης -- δεν έχει σύμβαση.
				var target = n.link ? 'data-bell-link="' + esc(n.link) + '"' : 'data-bell-open="' + esc(n.contract_id) + '"';
				return '<button type="button" class="ecrm-bellitem' + (n.read ? '' : ' is-stale') + '" ' + target + ' data-bell-id="' + esc(n.id) + '">' +
					'<span class="ecrm-bellitem__dot ecrm-badge--processing"></span>' + main +
					'<span class="ecrm-bellitem__go" aria-hidden="true">›</span></button>';
			}).join('') + '</div>';
		}

		if (rows.length) {
			html += '<div class="ecrm-bellpanel__sub">Εκκρεμότητες' + (stale ? ' · ' + stale + ' πάνω από ' + d.threshold + ' ημέρες' : '') + '</div>';
			html += '<div class="ecrm-bellpanel__list">' + rows.slice(0, 12).map(function (r) {
				return '<button type="button" class="ecrm-bellitem' + (r.stale ? ' is-stale' : '') + '" data-bell-open="' + r.id + '">' +
					'<span class="ecrm-bellitem__dot ecrm-badge--' + esc(r.status) + '"></span>' +
					'<span class="ecrm-bellitem__main"><span class="ecrm-bellitem__name">' + esc(r.customer) + '</span>' +
					'<span class="ecrm-bellitem__meta">' + esc(r.code || '') + ' · ' + esc(r.status_label) + '</span></span>' +
					'<span class="ecrm-bellitem__age">' + r.age_days + 'η</span></button>';
			}).join('') + '</div>';
		}
		bellPanel.innerHTML = html;
		// (349) Ό,τι πατάς γίνεται διαβασμένο.
		function markOne(el) {
			var id = el.getAttribute('data-bell-id');
			if (!id) return;
			fetch(api('/notifications/read'), {
				method: 'POST',
				headers: Object.assign({ 'Content-Type': 'application/json' }, H()),
				body: JSON.stringify({ id: Number(id) })
			}).catch(function () {});
		}
		var clearBtn = bellPanel.querySelector('[data-bell-clear]');
		if (clearBtn) clearBtn.addEventListener('click', function (e) {
			e.stopPropagation();
			clearBtn.disabled = true;
			fetch(api('/notifications/clear'), { method: 'POST', headers: H() })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (!res || !res.ok) { clearBtn.disabled = false; toast('Δεν έγινε η εκκαθάριση.', false); return; }
					renderBell({ ok: true, notifs: [], rows: [], stale: 0, unread: 0, threshold: d.threshold });
				})
				.catch(function () { clearBtn.disabled = false; toast('Σφάλμα δικτύου.', false); });
		});
		bellPanel.querySelectorAll('[data-bell-open]').forEach(function (b) {
			b.addEventListener('click', function () { markOne(this); bellPanel.hidden = true; openDetail(this.getAttribute('data-bell-open')); });
		});
		bellPanel.querySelectorAll('[data-bell-link]').forEach(function (b) {
			b.addEventListener('click', function () {
				markOne(this);
				bellPanel.hidden = true;
				var link = this.getAttribute('data-bell-link');
				// (339) Σύνδεσμος μέσα στο CRM (#tickets/58): χωρίς ξαναφόρτωμα.
				if (link.charAt(0) === '#') { route(link.slice(1), true); return; }
				window.location.href = link;
			});
		});

		// Ρητό αίτημα ιδιοκτήτη (06/09): «μόλις πατήσω το καμπανάκι να φεύγουν»
		// -- και οι δύο μετρητές, όχι μόνο οι αποθηκευμένες ειδοποιήσεις. Ο
		// αριθμός μηδενίζει αμέσως εδώ (οπτικά, αισιόδοξα)· ο server
		// φωτογραφίζει τις τρέχουσες εκκρεμότητες ξεχωριστά (βλ.
		// ECRM_Notifications::dismiss_stale_for()) ώστε να ξαναμετρηθούν
		// μόνο αν πραγματικά αλλάξει κάτι πάνω τους -- καμία σύμβαση δεν
		// χάνεται, απλά σταματά να χτυπάει το καμπανάκι γι' αυτήν.
		if ((unread > 0 || stale > 0) && bellPanel && !bellPanel.hidden) {
			fetch(api('/notifications/read'), { method: 'POST', headers: H() })
				.then(function () { if (bellBadge) { bellBadge.hidden = true; } })
				// Best-effort: το badge έμεινε ήδη σωστό οπτικά· αν η σήμανση
				// read στο server αποτύχει, θα ξανασταλεί στο επόμενο άνοιγμα.
				.catch(function () {});
		}
	}

	if (bellBtn) {
		bellBtn.addEventListener('click', function (e) {
			e.stopPropagation();
			if (bellPanel) { bellPanel.hidden = !bellPanel.hidden; if (!bellPanel.hidden) loadBell(); }
		});
		document.addEventListener('click', function (e) {
			if (bellPanel && !bellPanel.hidden && !bellPanel.contains(e.target) && e.target !== bellBtn && !bellBtn.contains(e.target)) {
				bellPanel.hidden = true;
			}
		});
		loadBell();
		setInterval(function () { if (bellPanel && bellPanel.hidden) { loadBell(); } }, 60000);
	}

	function openEdit(c) {
		// Ίδιος έλεγχος με το κλικ στο "Νέα Σύμβαση" παραπάνω: το άνοιγμα
		// επεξεργασίας ΑΛΛΗΣ σύμβασης καλεί reset() πριν το prefill -- χωρίς αυτό
		// θα έσβηνε σιωπηλά μια μισο-συμπληρωμένη νέα αίτηση.
		if (window.ECRMForm && window.ECRMForm.isDirty && window.ECRMForm.isDirty() &&
			!window.confirm('Η τρέχουσα αίτηση έχει μη αποθηκευμένες αλλαγές. Να ανοίξει η επεξεργασία και να χαθούν;')) {
			return;
		}
		// (386) `#edit/123`: η ανανέωση ξανανοίγει την ίδια αίτηση στη φόρμα.
		suppressHash = true; go('new-contract'); suppressHash = false;
		var editHash = c && c.id ? '#edit/' + c.id : '#new-contract';
		try { if (location.hash !== editHash) history.pushState({ v: editHash.slice(1) }, '', editHash); } catch (e) {}
		if (window.ECRMForm && window.ECRMForm.edit) {
			// Clear whatever a previous edit session left behind before
			// prefilling this contract. Without this, a field this contract
			// doesn't have (e.g. price_type, father_name, a supply address)
			// keeps whatever the last-opened contract left in the DOM, and
			// collect() sends it on save as though it belonged here —
			// confirmed live on crm-test, CHANGELOG 2026-08-16 (4)/(5).
			if (window.ECRMForm.reset) { window.ECRMForm.reset(); }
			// give the view a tick to become visible, then prefill
			setTimeout(function () { window.ECRMForm.edit(c); }, 30);
		}
	}

	// The three the views are allowed to call, handed over once. They are
	// declared above rather than imported, so this is the only place the
	// direction of the dependency is decided — see ecrm-navigate.js.
	wire({
		go: go, openDetail: openDetail, openEdit: openEdit, openPartner: openPartner,
		openCustomerCard: openCustomerCard,
		// Build queue 08, 25/08 — παραμένει για το "match card" της φόρμας
		// (βλ. ContractSaveController): εκεί δεν υπάρχει customer id έτοιμο
		// πριν την αποθήκευση, μόνο το ΑΦΜ, οπότε η φόρμα ανοίγει τη λίστα
		// συμβάσεων φιλτραρισμένη σε αυτό. Build queue 09, 05/09 πρόσθεσε την
		// ίδια την καρτέλα πελάτη (openCustomerCard) -- τη χρησιμοποιεί η
		// λίστα «Πελάτες», που έχει customer id σε κάθε γραμμή.
		openCustomerContracts: function (q) { setContractsFilter('', q); go('contracts'); },
		// (342) Από την κάρτα «Γιατί χάνουμε αιτήσεις» των Στατιστικών.
		openReasonContracts: function (reason, label) { setContractsReason(reason, label); go('contracts'); },
		renewContract: renewContract,
		// (343) Τα «Δες» της καρτέλας «Κατάστημα»: η υπάρχουσα οθόνη, στο «Ομάδας».
		openStoreList: function (kind) {
			setScope('team');
			if (kind === 'signatures') { setContractsFilter('awaiting_signature', ''); go('contracts'); return; }
			if (kind === 'docs') { setDocumentsFilter('missing'); go('documents'); return; }
			if (kind === 'stuck') { go('escalations'); return; }
			if (kind === 'leads') { go('leads'); return; }
			if (kind === 'expiring') { setRenewalsScope('team'); go('renewals'); }
		},
	});

		// ---- boot -------------------------------------------------------------
	// Back/forward navigation via URL hash.
	// (339) `#tickets/58`: η οθόνη «Αναφορές» ανοιχτή σε μία αναφορά -- ο
	// σύνδεσμος της ειδοποίησης στο καμπανάκι.
	function route(hash, push) {
		var v = hash || '';
		// (407) Χωρίς σήμα, οι διαδρομές με δική τους φόρτωση (μήνας του
		// Καταστήματος, ενότητα προφίλ, αίτημα) δεν ξεκινούν καν: η κάρτα
		// κρατά ολόκληρο το hash και το ξαναπαίζει όταν γυρίσει το σήμα.
		var deep = /^(store|profile|tickets)\//.exec(v);
		if (deep && !navigator.onLine) {
			if (push) { try { history.pushState({ v: v }, '', '#' + v); } catch (e) {} }
			var deepView = deep[1] === 'store' ? 'dashboard' : deep[1];
			showNeedNet(deepView, v, deepView);
			return;
		}
		// (349) `#store/2026-10`: Αρχική → Κατάστημα → εκείνος ο μήνας (μηνιαία αναφορά).
		var storeMonth = /^store\/(\d{4}-\d{2})$/.exec(v);
		if (storeMonth) {
			if (push) { try { history.pushState({ v: v }, '', '#' + v); } catch (e) {} }
			openStoreMonth(storeMonth[1]);
			suppressHash = true; go('dashboard'); suppressHash = false;
			return;
		}
		// (379) `#profile/notifications`: «Το προφίλ μου» σε μία ενότητα.
		var prof = /^profile(?:\/([a-z]+))?$/.exec(v);
		if (prof) {
			profileSection = prof[1] || '';
			if (push) { try { history.pushState({ v: v }, '', '#' + v); } catch (e) {} }
			suppressHash = true; go('profile'); suppressHash = false;
			return;
		}
		// (386) Καρτέλες με δικό τους hash: η ανανέωση μένει στην ίδια σελίδα
		// αντί να πηγαίνει στη λίστα (ή στην Αρχική).
		var sub = /^(contract|customer|partner|edit)\/(\d+)$/.exec(v);
		if (sub) {
			if (push) { try { history.pushState({ v: v }, '', '#' + v); } catch (e) {} }
			// (407) Η καρτέλα θέλει σύνδεση· η λίστα της φωτίζεται στο μενού.
			if (!navigator.onLine) {
				showNeedNet(sub[1], v, { contract: 'contracts', edit: 'contracts', customer: 'customers', partner: 'team' }[sub[1]]);
				return;
			}
			openSub(sub[1], +sub[2]);
			return;
		}
		var ticket = /^tickets\/(\d+)$/.exec(v);
		if (ticket) {
			if (push) { try { history.pushState({ v: v }, '', '#' + v); } catch (e) {} }
			suppressHash = true; go('tickets'); suppressHash = false;
			openTicket(ticket[1]);
			return;
		}
		// (386b) `#contracts?status=…`: η λίστα με το φίλτρο της.
		var cq = /^contracts\?(.*)$/.exec(v);
		if (cq) { setContractsFromHash(cq[1]); v = 'contracts'; }
		if (VIEWS.indexOf(v) < 0) v = 'dashboard';
		suppressHash = true; go(v); suppressHash = false;
	}
	window.addEventListener('popstate', function () { route((location.hash || '').slice(1), false); });

	function openSub(kind, id) {
		if (kind === 'contract') { openDetail(id); return; }
		if (kind === 'customer') { openCustomerCard(id); return; }
		if (kind === 'partner') { openPartner(id); return; }
		// Η φόρμα θέλει ολόκληρη την αίτηση, όπως της τη δίνει η καρτέλα.
		fetch(api('/contracts/' + id), { headers: H() })
			.then(function (r) { return r.json(); })
			.then(function (d) {
				if (d && d.ok && d.contract) { openEdit(d.contract); return; }
				toast((d && d.error) || 'Η αίτηση δεν βρέθηκε.', false);
				route('contracts', false);
			})
			.catch(function () { toast('Σφάλμα φόρτωσης.', false); });
	}

	// (379) Το μενού του avatar. docs/UI-PROFILE.html.
	(function () {
		var btn = app.querySelector('[data-me-toggle]');
		var menu = app.querySelector('[data-me-menu]');
		if (!btn || !menu) return;
		function show(on) { menu.hidden = !on; btn.setAttribute('aria-expanded', on ? 'true' : 'false'); }
		btn.addEventListener('click', function (e) { e.stopPropagation(); show(menu.hidden); });
		document.addEventListener('click', function (e) { if (!menu.hidden && !menu.contains(e.target)) show(false); });
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !menu.hidden) { show(false); btn.focus(); } });
		menu.querySelectorAll('[data-me-go]').forEach(function (b) {
			b.addEventListener('click', function () { show(false); route(b.getAttribute('data-me-go'), true); });
		});
	})();
	initTickets();
	// (347) Υπενθύμιση «Βάλε το CRM στην αρχική οθόνη» -- αποφασίζει μόνη της αν φαίνεται.
	initInstallBanner();
	initDatePick();
	initSelectSheet();

	// Initial view: respect a #hash so links are copy/paste-able and bookmarkable.
	// (313) Χωρίς σύνδεση και χωρίς #hash, ανοίγει κατευθείαν η «Νέα αίτηση»:
	// οι λίστες θέλουν σύνδεση, η αίτηση όχι (μπαίνει στην ουρά).
	(function () {
		var v = (location.hash || '').slice(1);
		if (!v && !navigator.onLine) v = 'new-contract';
		// (379) Η «Πρώτη οθόνη» από «Το προφίλ μου».
		var cfgPrefs = (window.ECRM && window.ECRM.prefs) || {};
		if (!v && cfgPrefs.start_view && VIEWS.indexOf(cfgPrefs.start_view) >= 0) v = cfgPrefs.start_view;
		route(v, false);
	})();
})();
