/* Energy CRM — partner card: πώς τα πάει ένας άνθρωπος.
 *
 * ## Ο κανόνας αυτής της οθόνης: κανένα νούμερο χωρίς τον παρονομαστή του
 *
 * Ένα «78%» δίπλα σε ένα πρόσωπο διαβάζεται ως κρίση. Με τρεις συμβάσεις είναι
 * θόρυβος που μοιάζει με κρίση, και είναι χειρότερο από το να μη γράφει τίποτα:
 * ο μάνατζερ παίρνει απόφαση για άνθρωπο πάνω σε δείγμα που δεν του είπε κανείς.
 * Γι' αυτό κάθε πλακίδιο έχει υποσημείωση (`ecrm-kpi__f`) που λέει από πόσα
 * μετρήθηκε — και όταν το δείγμα είναι πολύ μικρό, το λέει καθαρά αντί για
 * ποσοστό. Το backend στέλνει πάντα τον παρονομαστή· εδώ απλώς δεν τον κρύβουμε.
 *
 * ## Γιατί ο μέσος χρόνος έχει προειδοποίηση
 *
 * Η στήλη `signed_at` μπήκε 2026-08-18. Ό,τι υπογράφηκε πριν την έχει κενή, όχι
 * επειδή δεν υπογράφηκε αλλά επειδή κανείς δεν κατέγραφε πότε. Ένας μέσος όρος
 * από δώδεκα υπογραφές δεν είναι «ο χρόνος του συνεργάτη» — και χωρίς το
 * δείγμα δίπλα του θα περνούσε για ιστορικό.
 *
 * ## (358b) Νέα εμφάνιση «Signature»
 *
 * sigPartnerHTML(): ίδια κεφαλίδα και πλέγμα με την καρτέλα πελάτη, τα ίδια
 * τέσσερα νούμερα με τις ίδιες υποσημειώσεις (kpiParts(), κοινό και για τις
 * δύο εμφανίσεις -- ο κανόνας του παρονομαστή δεν γράφεται δεύτερη φορά), οι
 * συμβάσεις και οι προμήθειες ως λίστες με το λογότυπο του παρόχου. Η κάρτα
 * «Πάροχοι» είναι η ίδια (providersCard), με την ίδια καλωδίωση.
 */

import { api, banner, checkedProviderIds, esc, failureText, fetch, H, markSubViewOpen, postJson, providerChipsHtml, providerMark, toast, viewEl, wireProviderChips } from '@energy-crm/util';
import { fmtDate, initials, tint } from '@energy-crm/format';
import { go, openDetail } from '@energy-crm/navigate';

/** Κάτω από αυτό, ένα ποσοστό είναι θόρυβος και όχι μέτρηση. */
var MIN_SAMPLE = 5;

export function openPartner(id) {
	go('partner');
	markSubViewOpen('partner/' + id);
	loadPartner(id);
}

/**
 * Δύο αιτήματα μαζί (279): η ίδια η καρτέλα (KPI, ιστορικό) και η κάρτα
 * «Πάροχοι» -- δεν έχουν σχέση μεταξύ τους, οπότε δεν περιμένει το ένα το
 * άλλο. Ξεχωριστή συνάρτηση από το openPartner() ώστε η αποθήκευση παρόχων
 * να μπορεί να ξαναφορτώσει την καρτέλα χωρίς να προσθέσει δεύτερη εγγραφή
 * ιστορικού (markSubViewOpen() τρέχει μία φορά, στο άνοιγμα).
 */
function loadPartner(id) {
	var view = viewEl('partner');
	if (!view) { return; }
	view.innerHTML = '<div class="ecrm-loading">Φόρτωση…</div>';
	Promise.all([
		fetch(api('/team/' + id), { headers: H() }).then(function (r) { return r.json(); }),
		fetch(api('/team/' + id + '/providers'), { headers: H() }).then(function (r) { return r.json(); }).catch(function () { return null; }),
		// (468) «Τι βλέπει» ενός Back office / Supervisor: μόνο ο διαχειριστής.
		isAdminViewer()
			? fetch(api('/team/' + id + '/hidden'), { headers: H() }).then(function (r) { return r.json(); }).catch(function () { return null; })
			: Promise.resolve(null),
	]).then(function (res) {
		var d = res[0], p = res[1];
		if (p && res[2]) { p.hidden = res[2]; }
		if (!d || !d.ok) {
			view.innerHTML = '<div class="ecrm-card"><div class="ecrm-empty">' +
				esc((d && d.error) || 'Δεν βρέθηκε.') + '</div></div>';
			return;
		}
		renderPartner(view, d, id, p);
	}).catch(function () {
		view.innerHTML = '<div class="ecrm-card"><div class="ecrm-empty">Σφάλμα φόρτωσης.</div></div>';
	});
}

/** Το τσιπάκι μεταβολής — ίδιο σχήμα και ίδιο SVG με του πίνακα. */
function deltaChip(now, prev) {
	var d = now - prev;
	if (!d) { return ''; }
	var up = d > 0;
	return '<span class="ecrm-delta ' + (up ? 'is-up' : 'is-down') + '">' +
		'<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 ' +
		(up ? '19V5M5 12l7-7 7 7' : '5v14M5 12l7 7 7-7') + '"/></svg>' +
		(up ? '+' : '') + d + '</span>';
}

function kpi(label, value, foot) {
	return '<div class="ecrm-kpi">' +
		'<div class="ecrm-kpi__k">' + esc(label) + '</div>' +
		'<div class="ecrm-kpi__v">' + value + '</div>' +
		'<div class="ecrm-kpi__f">' + foot + '</div>' +
		'</div>';
}

/** €1.234,50 — ελληνική μορφή, χωρίς εξάρτηση από locale του browser. */
function euro(n) {
	var v = Math.round((Number(n) || 0) * 100) / 100;
	var parts = v.toFixed(2).split('.');
	var whole = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
	return '€' + whole + ',' + parts[1];
}

function kpiCards(k) {
	var p = kpiParts(k);

	return '<div class="ecrm-kpis' + (p.money ? ' ecrm-kpis--4' : '') + '">' +
		kpi('Συμβάσεις μήνα', p.month + deltaChip(p.month, p.prev), esc(p.monthFoot)) +
		kpi('Επιτυχία', p.rate, esc(p.rateFoot)) +
		kpi('Μέσος χρόνος ως υπογραφή', p.days, esc(p.daysFoot)) +
		(p.money ? kpi('Προμήθεια', p.total, esc(p.commFoot)) : '') +
		'</div>';
}

/* Τα νούμερα και οι υποσημειώσεις των πλακιδίων, χωρίς markup: τα ίδια και
 * για τις δύο εμφανίσεις. */
function kpiParts(k) {
	var m = k.month || { month: 0, prev: 0 };
	var s = k.success || { payable: 0, settled: 0 };
	var g = k.sign || { avg: null, sample: 0 };
	// (318) null = ο θεατής δεν έχει δικαίωμα προμηθειών (Back office): ο
	// server δεν έστειλε ποσά, και το πλακίδιο «Προμήθεια» δεν μπαίνει.
	var money = k.commission !== null;
	var c = k.commission || { total: 0, unpaid: 0, count: 0 };

	// ΠΡΟΣΟΧΗ: prev === 0 σημαίνει «καμία τον προηγούμενο μήνα», ΟΧΙ «δεν
	// ξέρουμε». Το πρώτο γράψιμο εδώ έλεγε «δεν υπάρχει προηγούμενος μήνας για
	// σύγκριση» για κάθε μηδενικό — ενώ δίπλα του το τσιπάκι έδειχνε «+3». Δύο
	// στοιχεία της ίδιας κάρτας έλεγαν αντίθετα πράγματα, και φάνηκε μόνο όταν
	// αποδόθηκε ο νέος συνεργάτης.
	var monthFoot = m.prev === 0
		? 'καμία τον προηγούμενο μήνα'
		: 'έναντι ' + m.prev + ' τον προηγούμενο μήνα';

	// Το ποσοστό εμφανίζεται ΜΟΝΟ με αρκετό δείγμα. Αλλιώς μπαίνει ο ωμός
	// λόγος: «3 από 4» λέει την αλήθεια, το «75%» υπονοεί σταθερότητα που
	// τέσσερις συμβάσεις δεν στηρίζουν.
	var rate, rateFoot;
	if (!s.settled) {
		rate = '—';
		rateFoot = 'καμία σύμβαση δεν έχει κλείσει ακόμη';
	} else if (s.settled < MIN_SAMPLE) {
		rate = s.payable + '/' + s.settled;
		rateFoot = 'πολύ μικρό δείγμα για ποσοστό';
	} else {
		rate = Math.round((s.payable / s.settled) * 100) + '%';
		rateFoot = s.payable + ' από ' + s.settled + ' που έκλεισαν';
	}

	var days, daysFoot;
	if (g.avg === null || !g.sample) {
		days = '—';
		daysFoot = 'καμία καταγεγραμμένη υπογραφή';
	} else {
		days = String(g.avg).replace('.', ',') + (g.avg === 1 ? ' μέρα' : ' μέρες');
		daysFoot = 'από ' + g.sample + (g.sample === 1 ? ' υπογραφή' : ' υπογραφές') +
			(g.sample < MIN_SAMPLE ? ' — μικρό δείγμα' : '');
	}

	return {
		month: m.month, prev: m.prev, monthFoot: monthFoot,
		rate: rate, rateFoot: rateFoot,
		days: days, daysFoot: daysFoot,
		money: money, total: euro(c.total),
		commFoot: c.unpaid > 0
			? euro(c.unpaid) + ' δεν έχει πληρωθεί ακόμη'
			: (c.count ? 'όλα πληρωμένα' : 'καμία πληρωτέα σύμβαση'),
	};
}

function recentRows(list, statuses) {
	if (!list.length) {
		return '<tr><td colspan="4" class="ecrm-empty">Καμία σύμβαση ακόμη.</td></tr>';
	}
	return list.map(function (r) {
		return '<tr class="ecrm-rowlink" data-open="' + r.id + '">' +
			'<td><strong>' + esc(r.customer) + '</strong>' +
			(r.code ? '<div class="ecrm-muted ecrm-tlrole">' + esc(r.code) + '</div>' : '') + '</td>' +
			'<td class="ecrm-muted ecrm-col-sec">' + esc(r.provider) + '</td>' +
			'<td><span class="ecrm-badge ecrm-badge--' + esc(r.status) + '">' +
			esc(statuses[r.status] || r.status) + '</span></td>' +
			'<td class="ecrm-muted ecrm-col-sec">' + esc(fmtDate(r.updated)) + '</td>' +
			'</tr>';
	}).join('');
}

/* Χρησιμοποιεί το ήδη υπάρχον euro() παραπάνω για τη μορφή του ποσού --
   ίδιο νόμισμα, ίδια λογική, όχι δεύτερη εκδοχή. */
function commissionRows(rows) {
	if (!rows.length) {
		return '<div class="ecrm-empty">Καμία προμήθεια ακόμη.</div>';
	}
	var body = rows.map(function (r) {
		return '<tr><td><strong>' + esc(r.customer) + '</strong>' +
			(r.code ? '<div class="ecrm-muted ecrm-tlrole">' + esc(r.code) + '</div>' : '') + '</td>' +
			'<td class="ecrm-muted ecrm-col-sec">' + esc(r.provider) + '</td>' +
			'<td class="ecrm-mono" style="text-align:right">' + euro(r.amount) + '</td>' +
			'<td>' + (r.paid
				? '<span class="ecrm-badge ecrm-badge--active">Πληρώθηκε</span>'
				: '<span class="ecrm-badge ecrm-badge--pending">Εκκρεμεί</span>') + '</td></tr>';
	}).join('');
	// Δέκα γραμμές είναι το όριο του ίδιου του backend (TeamController::
	// commissionRows()) -- όχι δικός της υπολογισμός εδώ, άρα δεν ξέρει αν
	// υπάρχουν κι άλλες. Δείχνει τη σημείωση όποτε φτάσει ακριβώς στο όριο,
	// που είναι η μόνη στιγμή που «μπορεί να υπάρχουν κι άλλες» είναι αλήθεια.
	var more = rows.length >= 10
		? '<div class="ecrm-muted" style="text-align:center;padding:9px;font-size:11.5px">+ δες όλες στις «Προμήθειες»</div>'
		: '';
	return '<div class="ecrm-tablewrap"><table class="ecrm-table"><thead><tr>' +
		'<th>Πελάτης</th><th class="ecrm-col-sec">Πάροχος</th><th style="text-align:right">Ποσό</th><th>Κατάσταση</th>' +
		'</tr></thead><tbody>' + body + '</tbody></table></div>' + more;
}

/**
 * Η κάρτα «Πάροχοι» (279, §2 της μακέτας) -- τι βλέπει το μέλος αυτό, και αν
 * επιτρέπεται σε ΕΣΕΝΑ να το αλλάξεις. Το `prov` είναι η απάντηση του GET
 * /team/{id}/providers· `null`/`!ok` όταν απέτυχε το αίτημα (δίκτυο, 404 --
 * δεν εμποδίζει την υπόλοιπη καρτέλα, απλά δεν δείχνει τίποτα εδώ.
 */
function providersCard(prov) {
	if (!prov || !prov.ok) { return ''; }
	// (468) Back office / Supervisor: η κάρτα ζει στο «Τι βλέπει».
	if (prov.company) { return ''; }

	if (prov.unrestricted) {
		return '<div class="ecrm-card"><div class="ecrm-step">Πάροχοι</div>' +
			'<span class="ecrm-badge ecrm-badge--active">Ολοι (διαχειριστής)</span></div>';
	}

	if (prov.editable) {
		return '<div class="ecrm-card" data-provcard>' +
			'<div class="ecrm-step">Πάροχοι <span><a href="#" class="ecrm-plink" data-pall>Ολοι</a><a href="#" class="ecrm-plink" data-pnone>Κανένας</a></span></div>' +
			providerChipsHtml(prov.providers, prov.granted, false) +
			'<button type="button" class="ecrm-btn ecrm-btn--primary ecrm-btn--sm" data-prov-save>Αποθήκευση</button>' +
			'<div class="ecrm-pconfirm" data-prov-confirm hidden></div>' +
			'</div>';
	}

	return '<div class="ecrm-card"><div class="ecrm-step">Πάροχοι</div>' +
		providerChipsHtml(prov.providers, prov.granted, true) +
		'<div class="ecrm-hint">Τους ορίζει ο υπεύθυνός του.</div></div>';
}

/** Καρφώνει τα κλικ της κάρτας «Πάροχοι» -- μόνο όταν είναι επεξεργάσιμη. */
function wireProvidersCard(view, memberId, memberName, prov) {
	if (!prov || !prov.ok || !prov.editable) { return; }

	var card = view.querySelector('[data-provcard]');
	if (!card) { return; }

	wireProviderChips(card);

	var original = (prov.granted || []).map(function (id) { return parseInt(id, 10); });
	var confirmBox = card.querySelector('[data-prov-confirm]');
	var confirmed = false;

	// Αλλαγή στην επιλογή μετά από confirm ζητά νέα επιβεβαίωση -- αλλιώς ένα
	// «Συνέχεια» θα κάλυπτε και μια εντελώς διαφορετική αφαίρεση.
	card.querySelectorAll('.ecrm-pchip[data-pchip]').forEach(function (b) {
		b.addEventListener('click', function () { confirmed = false; confirmBox.hidden = true; confirmBox.innerHTML = ''; });
	});

	var saveBtn = card.querySelector('[data-prov-save]');
	if (!saveBtn) { return; }

	saveBtn.addEventListener('click', function () {
		var requested = checkedProviderIds(card);
		var removedNames = (prov.providers || [])
			.filter(function (pr) {
				var pid = parseInt(pr.id, 10);
				return original.indexOf(pid) !== -1 && requested.indexOf(pid) === -1;
			})
			.map(function (pr) { return pr.name; });

		if (removedNames.length && !confirmed) {
			confirmBox.hidden = false;
			confirmBox.innerHTML = 'Αφαιρείς <b>' + esc(removedNames.join(', ')) + '</b>. Αν ο/η ' + esc(memberName) +
				' έχει δική του/της ομάδα, το χάνουν και όλοι από κάτω του/της. Οι αιτήσεις που έχουν ήδη γίνει ' +
				'μένουν όπως είναι.<br><button type="button" class="ecrm-btn ecrm-btn--danger ecrm-btn--sm" ' +
				'data-prov-confirm-yes style="margin-top:8px">Συνέχεια</button>';
			var yes = confirmBox.querySelector('[data-prov-confirm-yes]');
			if (yes) yes.addEventListener('click', function () { confirmed = true; saveProviders(memberId, requested); });
			return;
		}

		saveProviders(memberId, requested);
	});
}

function saveProviders(memberId, providerIds) {
	fetch(api('/team/' + memberId + '/providers'), {
		method: 'POST', headers: Object.assign({ 'Content-Type': 'application/json' }, H()),
		body: JSON.stringify({ provider_ids: providerIds }),
	})
		.then(function (r) { return r.json(); })
		.then(function (res) {
			if (!res || !res.ok) { toast((res && res.error) || 'Αποτυχία.', false); return; }
			toast(res.below > 0 ? 'Αποθηκεύτηκε -- επηρέασε και ' + res.below + ' από κάτω.' : 'Αποθηκεύτηκε.');
			loadPartner(memberId);
		})
		.catch(function () { toast('Σφάλμα δικτύου.', false); });
}

function renderPartner(view, d, memberId, prov) {
	if (isSignature()) {
		view.innerHTML = sigPartnerHTML(d, prov);
		wirePartner(view, memberId, (d.member || {}).name || '', prov);
		return;
	}
	var m = d.member || {};
	var statuses = d.statuses || {};
	var down = d.downline || [];
	var commRows = d.commission_rows || [];
	// (318) null = χωρίς δικαίωμα προμηθειών· η κάρτα δεν μπαίνει καθόλου.
	var showComm = d.commission_rows !== null;

	// .ecrm-kv και όχι .ecrm-dl: εκεί το <dt> είναι μικρό κεφαλαίο ΕΤΙΚΕΤΑ και
	// το <dd> η τιμή — δηλαδή το όνομα του ανθρώπου θα γινόταν ψιλό γκρι label
	// και το πλήθος συμβάσεων ο πρωταγωνιστής. Ανάποδη έμφαση, και φάνηκε μόνο
	// στην απόδοση. Εδώ το <b> είναι το όνομα και το <span> το πλήθος.
	var downRows = down.length
		? down.map(function (p) {
			return '<div class="ecrm-kv"><b>' + esc(p.name) + '</b><span>' +
				p.contracts + (p.contracts === 1 ? ' σύμβαση' : ' συμβάσεις') + '</span></div>';
		}).join('')
		: '<div class="ecrm-empty">Κανένα μέλος από κάτω του.</div>';

	view.innerHTML =
		// Το κουμπί επιστροφής ΠΑΝΩ από την κεφαλίδα και όχι μέσα της: το
		// .ecrm-head--row στοιχίζει flex-end, οπότε όσο ψήλωνε η αριστερή
		// στήλη τόσο ξεκρεμόταν το badge στα δεξιά.
		'<div style="margin-bottom:10px">' +
		'<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-back>&larr; Η ομάδα μου</button>' +
		'</div>' +
		'<header class="ecrm-head ecrm-head--row">' +
		'<div>' +
		'<h2 class="ecrm-title">' +
		'<span class="ecrm-cell-mark ecrm-cell-mark--cust" style="--h:' + tint(m.name || '') + '">' +
		esc(initials(m.name || '')) + '</span> ' + esc(m.name || '—') +
		(m.is_self ? ' <span class="ecrm-muted">(εσύ)</span>' : '') + '</h2>' +
		'<p class="ecrm-sub">' + esc(m.role_label || '—') + ' · μέλος από ' + esc(fmtDate(m.joined)) + '</p>' +
		'</div>' +
		// Σε κινητό το .ecrm-head--row γίνεται στήλη με align-items:stretch,
		// οπότε ένα γυμνό badge τεντωνόταν σε όλο το πλάτος και διαβαζόταν ως
		// μπάρα. Το περιτύλιγμα τρώει το stretch· το badge μένει στο μέγεθός του.
		'<div>' +
		(m.active
			? '<span class="ecrm-badge ecrm-badge--active">Ενεργός</span>'
			: '<span class="ecrm-badge ecrm-badge--cancelled">Ανενεργός</span>') +
		'</div>' +
		'</header>' +

		kpiCards(d.kpi || {}) +

		providersCard(prov) +
		visibilityHTML(prov, (d.member || {}).name || '') +

		'<div class="ecrm-pgrid">' +
		// .ecrm-pgrid__main: η βασική στήλη (1.6fr) έχει πλέον ΔΥΟ κάρτες
		// αντί για μία, άρα χρειάζεται δικό της wrapper -- χωρίς αυτόν το
		// grid θα έβαζε τη δεύτερη κάρτα στη ΣΤΕΝΗ στήλη (1fr, δίπλα) αντί
		// από κάτω στην ίδια, γιατί το .ecrm-pgrid βάζει τα άμεσα παιδιά του
		// ένα ανά στήλη με τη σειρά.
		'<div class="ecrm-pgrid__main">' +
		'<div class="ecrm-card"><div class="ecrm-step">Τελευταίες συμβάσεις</div>' +
		'<div class="ecrm-tablewrap"><table class="ecrm-table"><thead><tr>' +
		// .ecrm-col-sec: η σύμβαση που ήδη έχει ο κώδικας για «φύγε στο κινητό»
		// (@media 767px). Χωρίς αυτήν ο πίνακας κρατούσε και τις τέσσερις στήλες
		// σε 390px και έσπρωχνε την κάρτα 65px έξω από την οθόνη — φάνηκε μόνο
		// σε απόδοση σε πλάτος κινητού. Μένουν Πελάτης και Κατάσταση.
		'<th>Πελάτης</th><th class="ecrm-col-sec">Πάροχος</th><th>Κατάσταση</th>' +
		'<th class="ecrm-col-sec">Ενημερώθηκε</th>' +
		'</tr></thead><tbody>' + recentRows(d.recent || [], statuses) + '</tbody></table></div></div>' +

		// Build queue 07, docs/UI-COMMISSIONS-ROWS.html (§1.8, εγκρίθηκε
		// 25/08) -- δίπλα στις «Τελευταίες συμβάσεις», όχι αντί για αυτές: η
		// μία δείχνει ΤΙ έγινε (κατάσταση), η άλλη ΠΟΣΟ βγάζει (προμήθεια).
		// Ίδιο σχήμα γραμμής με CommissionsController::index(), όχι νέο
		// υπολογισμό -- το πλακίδιο πάνω και αυτή η κάρτα πάντα συμφωνούν
		// γιατί περνούν από το ίδιο CommissionAmount::of() (task 04).
		(showComm
			? '<div class="ecrm-card"><div class="ecrm-step">Προμήθεια · ανά σύμβαση</div>' +
				commissionRows(commRows) + '</div>'
			: '') +
		'</div>' +

		'<div class="ecrm-pgrid__side">' +
		'<div class="ecrm-card"><div class="ecrm-step">Στοιχεία</div>' +
		'<div class="ecrm-kv"><b>' + esc(m.email || '—') + '</b><span>email</span></div>' +
		(m.can_company ? companyEditHTML(m) : (m.company ? '<div class="ecrm-kv"><b>' + esc(m.company) + '</b><span>επωνυμία</span></div>' : '')) +
		(m.can_move ? managerEditHTML(m) : '') +
		'<div class="ecrm-kv"><b>' + esc(m.role_label || '—') + '</b><span>ρόλος</span></div>' +
		'<div class="ecrm-kv"><b>' + esc(fmtDate(m.joined)) + '</b><span>ένταξη στην ομάδα</span></div>' +
		'</div>' +
		'<div class="ecrm-card"><div class="ecrm-step">Κάτω δίκτυο</div>' + downRows + '</div>' +
		'</div>' +
		'</div>';

	wirePartner(view, memberId, m.name || '', prov);
}

/* (458) Η επωνυμία του μέλους: τη γράφει μόνο ο διαχειριστής από εδώ
 * (ο ίδιος από το προφίλ του). Κενό + Αποθήκευση = σβήνεται. */
function companyEditHTML(m) {
	return '<div class="sig-company" data-company-wrap>' +
		'<label class="ecrm-field"><span class="ecrm-field__label">Επωνυμία</span>' +
		'<input class="ecrm-input" data-company-input maxlength="120" value="' + esc(m.company || '') + '" placeholder="π.χ. ΑΦΟΙ ΠΑΠΑΔΟΠΟΥΛΟΥ ΟΕ"></label>' +
		'<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-company-save>Αποθήκευση</button>' +
	'</div>';
}

/* (474) Σε ποιον Συνεργάτη ανήκει: τον αλλάζει μόνο ο διαχειριστής. Οι
 * αιτήσεις και οι προμήθειες μένουν στο μέλος· αλλάζει μόνο η ομάδα. */
function managerEditHTML(m) {
	var cur = parseInt(m.manager_id, 10) || 0;
	var opts = (m.managers || []).filter(function (p) { return p.id !== m.id; }).map(function (p) {
		return '<option value="' + p.id + '"' + (p.id === cur ? ' selected' : '') + '>' + esc(p.name) + '</option>';
	}).join('');
	var known = (m.managers || []).some(function (p) { return p.id === cur; });
	return '<div class="sig-company" data-manager-wrap>' +
		'<label class="ecrm-field"><span class="ecrm-field__label">Συνεργάτης</span>' +
		'<select class="ecrm-input" data-manager-input>' +
		'<option value="0"' + (known ? '' : ' selected') + '>' + (cur && !known ? esc(m.manager_name || '—') : 'Εμένα (Διαχειριστής)') + '</option>' + opts +
		'</select></label>' +
		'<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-manager-save>Μετακίνηση</button>' +
	'</div>';
}

function wireManager(view, memberId) {
	var btn = view.querySelector('[data-manager-save]');
	var sel = view.querySelector('[data-manager-input]');
	if (!btn || !sel) return;
	btn.addEventListener('click', function () {
		btn.disabled = true;
		postJson(api('/team/' + memberId + '/manager'), { manager_id: parseInt(sel.value, 10) || 0 })
			.then(function (res) {
				var d = res.d;
				if (!d || !d.ok) { toast((d && d.error) || 'Δεν μετακινήθηκε.', false); return; }
				toast(d.moved ? 'Μετακινήθηκε κάτω από ' + (d.manager_name || '—') + '.' : 'Ανήκει ήδη εκεί.');
			})
			.catch(function () { toast('Σφάλμα δικτύου.', false); })
			.finally(function () { btn.disabled = false; });
	});
}

/* (477) Αναζήτηση χωρίς τόνους και κεφαλαία: «σταμελου» βρίσκει «Σταμέλου». */
function fold(t) {
	return String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

function wireSearch(input, rows) {
	if (!input) return;
	input.addEventListener('input', function () {
		var q = fold(input.value.trim());
		rows.forEach(function (r) { r.hidden = q !== '' && fold(r.getAttribute('data-find')).indexOf(q) === -1; });
	});
}

/* (477) Σταθερά εικονίδια (όχι κείμενο χρήστη). */
var I_BUILDING = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V8l8-4 8 4v12"/><path d="M9 20v-6h6v6"/></svg>';
var I_PERSON = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c1.2-3.5 4-5 7-5s5.8 1.5 7 5"/></svg>';
var I_SEARCH = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>';
var I_INFO = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>';
var I_TEAM = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3.5 19c.9-3 3-4.5 5.5-4.5s4.6 1.5 5.5 4.5"/><path d="M17 8v6M14 11h6"/></svg>';
var I_MOVE = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3.5 19c.9-3 3-4.5 5.5-4.5s4.6 1.5 5.5 4.5"/><path d="M16 11l2 2 4-4"/></svg>';
var I_PLUS = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>';

function sigAv(name, cls) {
	return '<span class="sig-av' + (cls ? ' ' + cls : '') + '" style="--h:' + tint(name || '') + '">' + esc(initials(name || '')) + '</span>';
}

/* (477) «Διαχείριση» μέσα στα «Στοιχεία»: επωνυμία και Συνεργάτης ως
 * γραμμές ρυθμίσεων· «Αλλαγή» ανοίγει πλαίσιο από κάτω (docs/UI-PARTNER-SIDE.html). */
function sigAdminRowsHTML(m) {
	if (!m.can_company && !m.can_move) return '';
	var out = '<div class="sig-sect">Διαχείριση <span>μόνο διαχειριστής</span></div>';

	if (m.can_company) {
		out += '<div class="sig-srow">' +
			'<span class="sig-srow__ic">' + I_BUILDING + '</span>' +
			'<span class="sig-srow__v"><small>Επωνυμία</small><b data-company-shown' + (m.company ? '' : ' class="is-muted"') + '>' + esc(m.company || 'Χωρίς επωνυμία') + '</b></span>' +
			'<button type="button" class="sig-srow__go" data-row-toggle="company">' + (m.company ? 'Αλλαγή' : 'Ορισμός') + '</button>' +
		'</div>' +
		'<div class="sig-edit" data-row-pane="company" hidden>' +
			'<label class="sig-edit__l" for="sig-company-in">Επωνυμία</label>' +
			'<input id="sig-company-in" class="sig-edit__in" data-company-input maxlength="120" value="' + esc(m.company || '') + '" placeholder="π.χ. ΑΦΟΙ ΠΑΠΑΔΟΠΟΥΛΟΥ ΟΕ">' +
			'<div class="sig-edit__acts"><button type="button" class="sig-edit__no" data-row-toggle="company">Άκυρο</button>' +
			'<button type="button" class="sig-edit__ok" data-company-save>Αποθήκευση</button></div>' +
		'</div>';
	}

	if (m.can_move) {
		var cur = parseInt(m.manager_id, 10) || 0;
		var list = (m.managers || []).filter(function (p) { return p.id !== m.id; });
		var known = list.some(function (p) { return p.id === cur; });
		var curName = m.manager_name || '—';
		var item = function (id, name, sub, on) {
			return '<li role="option" tabindex="0" aria-selected="' + (on ? 'true' : 'false') + '" class="' + (on ? 'is-on' : '') + '" data-mgr-pick="' + id + '" data-find="' + esc(name) + '">' +
				sigAv(name) + '<span><b>' + esc(name) + '</b><small>' + esc(sub) + '</small></span><i class="sig-radio" aria-hidden="true"></i></li>';
		};
		out += '<div class="sig-srow">' +
			'<span class="sig-srow__ic is-blue">' + I_PERSON + '</span>' +
			'<span class="sig-srow__v"><small>Ανήκει στον Συνεργάτη</small><b>' + sigAv(curName, 'is-xs') + esc(curName) + '</b></span>' +
			'<button type="button" class="sig-srow__go" data-row-toggle="manager">Αλλαγή</button>' +
		'</div>' +
		'<div class="sig-edit" data-row-pane="manager" data-mgr-cur="' + (known ? cur : 0) + '" hidden>' +
			'<span class="sig-edit__l">Νέος Συνεργάτης για ' + esc(m.name || '') + '</span>' +
			'<label class="sig-edit__search">' + I_SEARCH + '<input class="sig-edit__in" data-mgr-q placeholder="Αναζήτηση συνεργάτη" aria-label="Αναζήτηση συνεργάτη"></label>' +
			'<ul class="sig-pick" role="listbox">' +
				item(0, known ? 'Εμένα (Διαχειριστής)' : curName, known ? 'Διαχειριστής' : 'τώρα · Διαχειριστής', !known) +
				list.map(function (p) { return item(p.id, p.name, p.id === cur ? 'τώρα · Συνεργάτης' : 'Συνεργάτης', p.id === cur); }).join('') +
			'</ul>' +
			'<p class="sig-edit__note">' + I_INFO + 'Οι αιτήσεις και οι προμήθειές του μένουν δικές του. Οι πάροχοι περιορίζονται σε όσους έχει ο νέος συνεργάτης.</p>' +
			'<div class="sig-edit__acts"><button type="button" class="sig-edit__no" data-row-toggle="manager">Άκυρο</button>' +
			'<button type="button" class="sig-edit__ok" data-mgr-move disabled>Μετακίνηση</button></div>' +
		'</div>';
	}
	return out;
}

function wireSigRows(view, memberId) {
	view.querySelectorAll('[data-row-toggle]').forEach(function (b) {
		b.addEventListener('click', function () {
			var pane = view.querySelector('[data-row-pane="' + b.getAttribute('data-row-toggle') + '"]');
			if (!pane) return;
			pane.hidden = !pane.hidden;
			if (!pane.hidden) { var f = pane.querySelector('input'); if (f) f.focus(); }
		});
	});

	var pane = view.querySelector('[data-row-pane="manager"]');
	if (!pane) return;
	var cur = pane.getAttribute('data-mgr-cur');
	var move = pane.querySelector('[data-mgr-move]');
	var picks = Array.prototype.slice.call(pane.querySelectorAll('[data-mgr-pick]'));
	var chosen = cur;
	picks.forEach(function (li) {
		var choose = function () {
			chosen = li.getAttribute('data-mgr-pick');
			picks.forEach(function (x) { x.classList.toggle('is-on', x === li); x.setAttribute('aria-selected', x === li ? 'true' : 'false'); });
			move.disabled = chosen === cur;
		};
		li.addEventListener('click', choose);
		li.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); choose(); } });
	});
	wireSearch(pane.querySelector('[data-mgr-q]'), picks);
	move.addEventListener('click', function () {
		move.disabled = true;
		postJson(api('/team/' + memberId + '/manager'), { manager_id: parseInt(chosen, 10) || 0 })
			.then(function (res) {
				var d = res.d;
				if (!d || !d.ok) { toast((d && d.error) || 'Δεν μετακινήθηκε.', false); move.disabled = false; return; }
				toast('Μετακινήθηκε κάτω από ' + (d.manager_name || '—') + '.');
				loadPartner(memberId);
			})
			.catch(function () { toast('Σφάλμα δικτύου.', false); move.disabled = false; });
	});
}

/* (477) Πάροχοι στη νέα εμφάνιση: διακόπτες με το σήμα του παρόχου, «3 από 10»,
 * και η αποθήκευση μόνο όταν κάτι άλλαξε. Ίδια data-* με την κλασική κάρτα,
 * ώστε το wireProvidersCard() (επιβεβαίωση αφαίρεσης, αποθήκευση) να μένει ένα. */
function sigProvidersCard(prov) {
	if (!prov || !prov.ok || prov.company) { return ''; }
	var all = prov.providers || [];
	var granted = (prov.granted || []).map(function (id) { return parseInt(id, 10); });
	var head = function (count) { return '<h3 class="sig-ch">Πάροχοι <b data-prov-count>' + count + '</b></h3>'; };

	if (prov.unrestricted) {
		return '<section class="ecrm-card sig-dcard sig-provs">' + head('όλοι') +
			'<p class="sig-provs__all">Ο διαχειριστής βλέπει όλους τους παρόχους, και όσους προστεθούν.</p></section>';
	}

	var on = all.filter(function (p) { return granted.indexOf(parseInt(p.id, 10)) !== -1; });
	var pct = all.length ? Math.round(on.length * 100 / all.length) : 0;
	var meter = '<div class="sig-provs__meter"><i data-prov-meter style="width:' + pct + '%"></i></div>';

	if (!prov.editable) {
		return '<section class="ecrm-card sig-dcard sig-provs">' + head(on.length + ' από ' + all.length) + meter +
			'<div class="sig-provs__grid">' + on.map(function (p) {
				return '<span class="sig-pv is-on is-ro">' + providerMark(p.name, p.logo) + '<span>' + esc(p.name) + '</span></span>';
			}).join('') + '</div><p class="sig-provs__ro">Τους ορίζει ο υπεύθυνός του.</p></section>';
	}

	return '<section class="ecrm-card sig-dcard sig-provs" data-provcard>' +
		'<div class="sig-provs__top">' + head(on.length + ' από ' + all.length) +
			'<span class="sig-seg"><button type="button" data-pall>Όλοι</button><button type="button" data-pnone>Κανένας</button></span></div>' +
		meter +
		'<div class="sig-provs__grid">' + all.map(function (p) {
			var pid = parseInt(p.id, 10);
			var is = granted.indexOf(pid) !== -1;
			return '<button type="button" class="ecrm-pchip sig-pv' + (is ? ' is-on' : '') + '" data-pchip="' + pid + '" aria-pressed="' + (is ? 'true' : 'false') + '">' +
				providerMark(p.name, p.logo) + '<span>' + esc(p.name) + '</span><i class="sig-sw" aria-hidden="true"></i></button>';
		}).join('') + '</div>' +
		'<div class="sig-provs__dirty" data-prov-dirty hidden><small data-prov-diff></small>' +
			'<span><button type="button" class="sig-provs__undo" data-prov-undo>Άκυρο</button>' +
			'<button type="button" class="sig-edit__ok" data-prov-save>Αποθήκευση</button></span></div>' +
		'<div class="ecrm-pconfirm" data-prov-confirm hidden></div>' +
	'</section>';
}

/* Μετρητής, μπάρα και λωρίδα αποθήκευσης της sigProvidersCard. */
function wireSigProviders(view, prov) {
	var card = view.querySelector('.sig-provs[data-provcard]');
	if (!card) return;
	var chips = Array.prototype.slice.call(card.querySelectorAll('[data-pchip]'));
	var names = {};
	(prov.providers || []).forEach(function (p) { names[parseInt(p.id, 10)] = p.name; });
	var original = chips.filter(function (c) { return c.classList.contains('is-on'); }).map(function (c) { return parseInt(c.getAttribute('data-pchip'), 10); });
	var refresh = function () {
		var now = chips.filter(function (c) { c.setAttribute('aria-pressed', c.classList.contains('is-on') ? 'true' : 'false'); return c.classList.contains('is-on'); })
			.map(function (c) { return parseInt(c.getAttribute('data-pchip'), 10); });
		var added = now.filter(function (id) { return original.indexOf(id) === -1; });
		var removed = original.filter(function (id) { return now.indexOf(id) === -1; });
		card.querySelector('[data-prov-count]').textContent = now.length + ' από ' + chips.length;
		card.querySelector('[data-prov-meter]').style.width = (chips.length ? Math.round(now.length * 100 / chips.length) : 0) + '%';
		var n = added.length + removed.length;
		card.querySelector('[data-prov-dirty]').hidden = n === 0;
		card.querySelector('[data-prov-diff]').textContent = n + (n === 1 ? ' αλλαγή' : ' αλλαγές') + ' · ' +
			added.map(function (id) { return '+' + names[id]; }).concat(removed.map(function (id) { return '−' + names[id]; })).join(', ');
	};
	card.addEventListener('click', function (ev) {
		if (ev.target.closest('[data-pchip], [data-pall], [data-pnone]')) setTimeout(refresh, 0);
	});
	card.querySelector('[data-prov-undo]').addEventListener('click', function () {
		chips.forEach(function (c) { c.classList.toggle('is-on', original.indexOf(parseInt(c.getAttribute('data-pchip'), 10)) !== -1); });
		var box = card.querySelector('[data-prov-confirm]');
		box.hidden = true; box.innerHTML = '';
		refresh();
	});
}

/* (476/477) «Κάτω δίκτυο» συνεργάτη, μόνο για τον διαχειριστή: βάζει από κάτω
 * του έναν υπάρχοντα πωλητή ή φτιάχνει νέο κατευθείαν κάτω από αυτόν. */
function belowToolsHTML(sellers) {
	var rows = sellers.map(function (s) {
		var where = (s.manager_name ? 'τώρα · ' + s.manager_name : 'χωρίς ομάδα') + (s.active === false ? ' · ανενεργός' : '');
		return '<div class="sig-mrow" data-find="' + esc(s.name + ' ' + (s.manager_name || '')) + '">' + sigAv(s.name) +
			'<span><b>' + esc(s.name) + '</b><small>' + esc(where) + '</small></span>' +
			'<button type="button" class="sig-mrow__add" data-below-addid="' + s.id + '">Προσθήκη</button></div>';
	}).join('');
	return '<div class="sig-tiles">' +
			'<button type="button" class="sig-tile" data-below-toggle="add" aria-expanded="false"><span class="sig-srow__ic">' + I_MOVE + '</span><b>Υπάρχων υποσυνεργάτης</b><small>Μεταφορά από άλλη ομάδα</small></button>' +
			'<button type="button" class="sig-tile" data-below-toggle="new" aria-expanded="false"><span class="sig-srow__ic is-blue">' + I_PLUS + '</span><b>Νέος υποσυνεργάτης</b><small>Λογαριασμός με πρόσκληση</small></button>' +
		'</div>' +
		'<div class="sig-edit" data-below-pane="add" hidden>' +
			(sellers.length
				? '<label class="sig-edit__search">' + I_SEARCH + '<input class="sig-edit__in" data-below-q placeholder="Αναζήτηση" aria-label="Αναζήτηση υποσυνεργάτη"></label>' +
					'<div class="sig-mlist">' + rows + '</div>' +
					'<p class="sig-edit__note">' + I_INFO + 'Οι αιτήσεις και οι προμήθειές του μένουν δικές του.</p>'
				: '<p class="sig-edit__note">' + I_INFO + 'Δεν υπάρχει άλλος υποσυνεργάτης.</p>') +
		'</div>' +
		'<div class="sig-edit" data-below-pane="new" hidden>' +
			'<label class="sig-edit__l" for="sig-bn-name">Ονοματεπώνυμο</label><input id="sig-bn-name" class="sig-edit__in" data-below-f="name">' +
			'<label class="sig-edit__l" for="sig-bn-mail">Email</label><input id="sig-bn-mail" class="sig-edit__in" type="email" data-below-f="email">' +
			'<label class="sig-edit__l" for="sig-bn-co">Επωνυμία <small>(προαιρετικό)</small></label><input id="sig-bn-co" class="sig-edit__in" data-below-f="company" maxlength="120">' +
			'<p class="sig-edit__note">' + I_INFO + 'Θα βλέπει όσους παρόχους έχει ο συνεργάτης. Θα του σταλεί email για να ορίσει κωδικό.</p>' +
			'<div class="ecrm-ai-status" data-below-msg></div>' +
			'<div class="sig-edit__acts"><button type="button" class="sig-edit__no" data-below-toggle="new">Άκυρο</button>' +
			'<button type="button" class="sig-edit__ok" data-below-new>Δημιουργία υποσυνεργάτη</button></div>' +
		'</div>';
}

function wireBelow(view, memberId) {
	view.querySelectorAll('[data-below-toggle]').forEach(function (b) {
		b.addEventListener('click', function () {
			var which = b.getAttribute('data-below-toggle');
			view.querySelectorAll('[data-below-pane]').forEach(function (p) {
				p.hidden = p.getAttribute('data-below-pane') !== which ? true : !p.hidden;
			});
			view.querySelectorAll('.sig-tile[data-below-toggle]').forEach(function (t) {
				var open = !view.querySelector('[data-below-pane="' + t.getAttribute('data-below-toggle') + '"]').hidden;
				t.classList.toggle('is-on', open);
				t.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		});
	});

	wireSearch(view.querySelector('[data-below-q]'), Array.prototype.slice.call(view.querySelectorAll('.sig-mrow[data-find]')));

	view.querySelectorAll('[data-below-addid]').forEach(function (add) {
		add.addEventListener('click', function () {
			add.disabled = true;
			postJson(api('/team/' + add.getAttribute('data-below-addid') + '/manager'), { manager_id: memberId })
				.then(function (res) {
					var d = res.d;
					if (!d || !d.ok) { toast((d && d.error) || 'Δεν προστέθηκε.', false); add.disabled = false; return; }
					toast('Μπήκε κάτω από ' + (d.manager_name || 'τον συνεργάτη') + '.');
					loadPartner(memberId);
				})
				.catch(function () { toast('Σφάλμα δικτύου.', false); add.disabled = false; });
		});
	});

	var mk = view.querySelector('[data-below-new]');
	if (mk) mk.addEventListener('click', function () {
		var get = function (f) { var el = view.querySelector('[data-below-f="' + f + '"]'); return el ? el.value.trim() : ''; };
		var out = view.querySelector('[data-below-msg]');
		var payload = { name: get('name'), email: get('email'), role: 'ecrm_seller', manager_id: memberId };
		if (get('company')) payload.company = get('company');
		if (!payload.name || !payload.email) { banner(out, 'Συμπλήρωσε όνομα και email.', false); return; }
		var label = mk.textContent;
		mk.disabled = true; mk.textContent = 'Δημιουργία…';
		postJson(api('/team'), payload)
			.then(function (res) {
				var d = res.d;
				if (!d || !d.ok) { banner(out, failureText(res), false); return; }
				toast(d.invited
					? 'Δημιουργήθηκε ο/η ' + payload.name + '. Στάλθηκε email πρόσκλησης.'
					: 'Δημιουργήθηκε ο λογαριασμός ' + d.username + ', αλλά το email ΔΕΝ στάλθηκε: πείτε του να πατήσει «Ξέχασα τον κωδικό».', !!d.invited);
				loadPartner(memberId);
			})
			.catch(function () { banner(out, 'Σφάλμα δικτύου -- δεν έφτασε στον server. Ξαναδοκίμασε.', false); })
			.finally(function () { mk.disabled = false; mk.textContent = label; });
	});
}

function wireCompany(view, memberId) {
	var btn = view.querySelector('[data-company-save]');
	var input = view.querySelector('[data-company-input]');
	if (!btn || !input) return;
	btn.addEventListener('click', function () {
		btn.disabled = true;
		postJson(api('/team/' + memberId + '/company'), { company: input.value.trim() })
			.then(function (res) {
				var d = res.d;
				if (!d || !d.ok) { toast((d && d.error) || 'Δεν αποθηκεύτηκε.', false); return; }
				input.value = d.company || '';
				toast(d.company ? 'Η επωνυμία αποθηκεύτηκε.' : 'Η επωνυμία σβήστηκε.');
				// (477) Νέα εμφάνιση: η γραμμή «Επωνυμία» δείχνει τη νέα τιμή και το πλαίσιο κλείνει.
				var shown = view.querySelector('[data-company-shown]');
				if (shown) {
					shown.textContent = d.company || 'Χωρίς επωνυμία';
					shown.classList.toggle('is-muted', !d.company);
					var pane = view.querySelector('[data-row-pane="company"]');
					if (pane) pane.hidden = true;
				}
			})
			.catch(function () { toast('Σφάλμα δικτύου.', false); })
			.finally(function () { btn.disabled = false; });
	});
}

function wirePartner(view, memberId, name, prov) {
	var back = view.querySelector('[data-back]');
	if (back) { back.addEventListener('click', function () { go('team'); }); }

	view.querySelectorAll('[data-open]').forEach(function (row) {
		row.addEventListener('click', function () { openDetail(this.getAttribute('data-open')); });
	});

	wireProvidersCard(view, memberId, name, prov);
	wireVisibility(view, memberId, name, prov);
	wireCompany(view, memberId);
	wireManager(view, memberId);
	wireBelow(view, memberId);
	wireSigRows(view, memberId);
	wireSigProviders(view, prov);
}

// ---------------------------------------------------------------------
// (358b) «Signature»: η καρτέλα συνεργάτη
// ---------------------------------------------------------------------

function isSignature() {
	var app = document.getElementById('ecrm-app');
	return !!app && app.getAttribute('data-ui') === 'signature';
}

function sigFact(label, value) {
	return '<div class="sig-fact' + (value ? '' : ' is-empty') + '"><small>' + esc(label) + '</small><b>' + (value ? esc(value) : '—') + '</b></div>';
}

function sigPartnerHTML(d, prov) {
	var m = d.member || {};
	var statuses = d.statuses || {};
	var down = d.downline || [];
	var recent = d.recent || [];
	var commRows = d.commission_rows || [];
	var showComm = d.commission_rows !== null;
	var p = kpiParts(d.kpi || {});
	var name = m.name || '—';

	var delta = p.month - p.prev;
	var kpis = '<div class="sig-kpis' + (p.money ? '' : ' sig-kpis--3') + '">' +
		'<div><small>Συμβάσεις μήνα</small><b>' + esc(String(p.month)) +
			(delta ? ' <span class="sig-delta' + (delta > 0 ? ' is-up' : ' is-down') + '">' + esc((delta > 0 ? '+' : '') + delta) + '</span>' : '') +
			'</b><em>' + esc(p.monthFoot) + '</em></div>' +
		'<div><small>Επιτυχία</small><b>' + esc(p.rate) + '</b><em>' + esc(p.rateFoot) + '</em></div>' +
		'<div><small>Μέχρι την υπογραφή</small><b>' + esc(p.days) + '</b><em>' + esc(p.daysFoot) + '</em></div>' +
		(p.money ? '<div><small>Προμήθεια</small><b>' + esc(p.total) + '</b><em>' + esc(p.commFoot) + '</em></div>' : '') +
	'</div>';

	var recentList = recent.length
		? '<ul class="sig-paylist sig-custlist">' + recent.map(function (r) {
			return '<li class="ecrm-rowlink" data-open="' + esc(String(r.id)) + '">' +
				'<span class="sig-crow__prov">' + providerMark(r.provider, r.logo) + '</span>' +
				'<span class="sig-paylist__who"><b>' + esc(r.customer) + '</b><small>' + esc([r.code, r.provider].filter(Boolean).join(' · ')) + '</small></span>' +
				'<span class="ecrm-badge ecrm-badge--' + esc(r.status) + '">' + esc(statuses[r.status] || r.status) + '</span>' +
				'<span class="sig-custlist__end">' + esc(fmtDate(r.updated)) + '</span>' +
			'</li>';
		}).join('') + '</ul>'
		: '<div class="sig-tempty"><b>Καμία σύμβαση ακόμη.</b></div>';

	var commList = commRows.length
		? '<ul class="sig-paylist sig-custlist">' + commRows.map(function (r) {
			return '<li>' +
				'<span class="sig-crow__prov">' + providerMark(r.provider, r.logo) + '</span>' +
				'<span class="sig-paylist__who"><b>' + esc(r.customer) + '</b><small>' + esc([r.code, r.provider].filter(Boolean).join(' · ')) + '</small></span>' +
				(r.paid ? '<em class="is-ok">Πληρώθηκε</em>' : '<em>Εκκρεμεί</em>') +
				'<b class="sig-paylist__amt">' + esc(euro(r.amount)) + '</b>' +
			'</li>';
		}).join('') + '</ul>' +
			(commRows.length >= 10 ? '<p class="sig-pmore">Δες όλες στις Προμήθειες.</p>' : '')
		: '<div class="sig-tempty"><b>Καμία προμήθεια ακόμη.</b></div>';

	// (477) Μέλη με αρχικά, πλήθος συμβάσεων και ρόλο· κενό με εικονίδιο.
	var downList = down.length
		? '<div class="sig-mlist">' + down.map(function (x) {
			return '<div class="sig-mrow">' + sigAv(x.name) +
				'<span><b>' + esc(x.name) + '</b><small>' + esc(String(x.contracts)) + (x.contracts === 1 ? ' σύμβαση' : ' συμβάσεις') + '</small></span>' +
				(x.role_label ? '<em class="sig-mrow__role">' + esc(x.role_label) + '</em>' : '') + '</div>';
		}).join('') + '</div>'
		: '<div class="sig-dempty"><span class="sig-dempty__orb">' + I_TEAM + '</span><b>Κανένας υποσυνεργάτης από κάτω του</b>' +
			(m.can_add_below ? '<small>Πρόσθεσε έναν υπάρχοντα ή φτιάξε νέο.</small>' : '') + '</div>';

	var sub = [m.company, m.role_label, m.joined ? 'μέλος από ' + fmtDate(m.joined) : ''].filter(Boolean).join(' · ');

	return '<div class="sig-detail sig-cust sig-partner">' +
		'<button type="button" class="sig-detail__back" data-back><svg class="ecrm-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg> Η ομάδα μου</button>' +
		'<header class="sig-dh">' +
			'<span class="sig-dh__av" style="--h:' + tint(m.name || '') + '">' + esc(initials(m.name || '')) + '</span>' +
			'<div class="sig-dh__who"><h2>' + esc(name) + (m.is_self ? ' <span class="sig-partner__self">εσύ</span>' : '') + '</h2><small>' + esc(sub) + '</small></div>' +
			'<div class="sig-dh__acts">' +
				(m.active ? '<span class="sig-age is-ok">Ενεργός</span>' : '<span class="sig-age">Ανενεργός</span>') +
				(m.email ? '<a class="ecrm-btn ecrm-btn--ghost" href="' + esc('mailto:' + m.email) + '">Email</a>' : '') +
			'</div>' +
		'</header>' +
		kpis +
		visibilityHTML(prov, name) +
		'<div class="sig-dgrid"><div class="sig-dmain">' +
			'<section class="ecrm-card sig-dcard"><h3 class="sig-ch">Τελευταίες συμβάσεις</h3>' + recentList + '</section>' +
			(showComm ? '<section class="ecrm-card sig-dcard"><h3 class="sig-ch">Προμήθεια ανά σύμβαση</h3>' + commList + '</section>' : '') +
		'</div><aside class="sig-dside">' +
			'<section class="ecrm-card sig-dcard"><h3 class="sig-ch">Στοιχεία</h3><div class="sig-facts sig-facts--2">' +
				sigFact('Ρόλος', m.role_label) + sigFact('Στην ομάδα από', m.joined ? fmtDate(m.joined) : '') +
				'<div class="sig-fact is-wide' + (m.email ? '' : ' is-empty') + '"><small>Email</small><b>' + esc(m.email || '—') + '</b></div>' +
				(m.can_company ? '' : (m.company ? '<div class="sig-fact is-wide"><small>Επωνυμία</small><b>' + esc(m.company) + '</b></div>' : '')) +
			'</div>' + sigAdminRowsHTML(m) + '</section>' +
			sigProvidersCard(prov) +
			'<section class="ecrm-card sig-dcard"><h3 class="sig-ch">Κάτω δίκτυο <b>' + esc(String(down.length)) + '</b></h3>' + downList +
				(m.can_add_below ? belowToolsHTML(d.available_sellers || []) : '') + '</section>' +
		'</aside></div>' +
	'</div>';
}

// ---------------------------------------------------------------------
// (468) «Τι βλέπει» ένας Back office / Supervisor (docs/UI-VISIBILITY.html)
// ---------------------------------------------------------------------

function isAdminViewer() {
	return !!(window.ECRM && window.ECRM.isAdmin);
}

/**
 * Οι κάρτες «Πάροχοι που βλέπει» και «Συνεργάτες που δεν βλέπει», μόνο για
 * μέλος Back office / Supervisor (`prov.company`). Τις αλλάζει μόνο ο
 * διαχειριστής· ο server το ξανακρίνει (manage_options).
 */
function visibilityHTML(prov, name) {
	if (!prov || !prov.ok || !prov.company) { return ''; }

	var providers = prov.providers || [];
	var granted = (prov.granted || []).map(function (id) { return parseInt(id, 10); });
	var hid = prov.hidden && prov.hidden.ok && prov.hidden.company ? prov.hidden : null;
	var hidden = hid ? (hid.hidden || []) : [];

	var tiles = providers.map(function (pr) {
		var on = granted.indexOf(parseInt(pr.id, 10)) !== -1;
		return '<button type="button" class="sig-vprov' + (on ? ' is-on' : '') + '" data-vprov="' + esc(String(pr.id)) + '"' +
			' aria-pressed="' + (on ? 'true' : 'false') + '"' + (prov.editable ? '' : ' disabled') + '>' +
			providerMark(pr.name, pr.logo) + '<span>' + esc(pr.name) + '</span><i aria-hidden="true"></i></button>';
	}).join('');

	var provCard = '<section class="ecrm-card sig-vcard" data-vprov-card>' +
		'<div class="sig-vhead"><span class="sig-vic is-ok" aria-hidden="true">' + ICON_EYE + '</span>' +
			'<div><h3>Πάροχοι που βλέπει</h3><p>Αιτήσεις, πελάτες και στατιστικά μόνο αυτών. Νέες αιτήσεις μόνο σε αυτούς.</p></div>' +
			(prov.editable ? '<span class="sig-vlinks"><a href="#" data-vall>Όλοι</a><a href="#" data-vnone>Κανένας</a></span>' : '') +
		'</div>' +
		(providers.length ? '<div class="sig-vprovs">' + tiles + '</div>' : '<div class="sig-tempty"><b>Κανένας ενεργός πάροχος.</b></div>') +
		(prov.editable
			? '<div class="sig-vfoot"><span>' + (prov.unrestricted ? 'Βλέπει όλους, και όσους προστεθούν.' : 'Βλέπει μόνο τους επιλεγμένους.') + '</span>' +
				'<button type="button" class="ecrm-btn ecrm-btn--primary ecrm-btn--sm" data-vprov-save>Αποθήκευση</button></div>'
			: '') +
		'</section>';

	var hidCard = '';
	if (hid) {
		var rows = hidden.length
			? '<ul class="sig-vhids">' + hidden.map(function (h) {
				var sub = [h.company, h.role_label, h.contracts + (h.contracts === 1 ? ' αίτηση' : ' αιτήσεις')].filter(Boolean).join(' · ');
				return '<li><span class="sig-vhids__av">' + esc(initials(h.name || '')) + '</span>' +
					'<div><b>' + esc(h.name) + '</b><small>' + esc(sub) + '</small></div>' +
					'<button type="button" class="sig-vshow" data-vshow="' + esc(String(h.id)) + '">Να φαίνεται</button></li>';
			}).join('') + '</ul>'
			: '<div class="sig-tempty"><b>Βλέπει τις αιτήσεις όλων.</b></div>';
		var options = (hid.candidates || []).map(function (c) {
			var label = c.name + (c.role_label ? ' · ' + c.role_label : '');
			return '<option value="' + esc(String(c.id)) + '">' + esc(label) + '</option>';
		}).join('');

		hidCard = '<section class="ecrm-card sig-vcard" data-vhid-card>' +
			'<div class="sig-vhead"><span class="sig-vic is-bad" aria-hidden="true">' + ICON_BAN + '</span>' +
				'<div><h3>Συνεργάτες που δεν βλέπει</h3><p>Οι αιτήσεις τους κρύβονται παντού. Η ομάδα τους από κάτω συνεχίζει να φαίνεται.</p></div></div>' +
			rows +
			(options
				? '<div class="sig-vadd"><select class="ecrm-input" data-vpick aria-label="Συνεργάτης ή πωλητής">' +
					'<option value="">Διάλεξε συνεργάτη ή πωλητή…</option>' + options + '</select>' +
					'<button type="button" class="ecrm-btn ecrm-btn--ghost" data-vhide>Απόκρυψη</button></div>'
				: '') +
			'<div class="sig-vask" data-vask hidden></div>' +
			'</section>';
	}

	var sees = ['Λίστα αιτήσεων', 'Πελάτες', 'Υποψήφιοι', 'Αναζήτηση', 'Αρχική', 'Στατιστικά', 'Εξαγωγή Excel'];
	var never = ['Αμοιβές', 'Εκκαθαρίσεις', 'Στόχοι'];
	var summary = '<section class="ecrm-card sig-vcard sig-vcard--wide">' +
		'<div class="sig-vhead"><span class="sig-vic is-ok" aria-hidden="true">' + ICON_EYE + '</span>' +
			'<div><h3>Με αυτές τις ρυθμίσεις βλέπει</h3><p>Ό,τι φαίνεται στο μέλος, φιλτραρισμένο παντού με τους δύο κανόνες.</p></div></div>' +
		'<div class="sig-vtags">' +
			sees.map(function (t) { return '<span class="sig-vtag is-ok">' + esc(t) + '</span>'; }).join('') +
			never.map(function (t) { return '<span class="sig-vtag is-no">' + esc(t) + '</span>'; }).join('') +
		'</div></section>';

	var facts = '<div class="sig-vfacts">' +
		'<div><b>' + esc(granted.length + ' / ' + providers.length) + '</b><small>πάροχοι</small></div>' +
		(hid ? '<div><b>' + esc(String(hidden.length)) + '</b><small>' + (hidden.length === 1 ? 'κρυφός συνεργάτης' : 'κρυφοί συνεργάτες') + '</small></div>' : '') +
		'</div>';

	return '<div class="sig-vis" data-vis data-vname="' + esc(name) + '">' +
		'<div class="sig-vis__top"><h3 class="sig-ch">Τι βλέπει</h3>' + facts + '</div>' +
		'<div class="sig-vgrid">' + provCard + hidCard + summary + '</div>' +
		'</div>';
}

var ICON_EYE = '<svg class="ecrm-i" viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
var ICON_BAN = '<svg class="ecrm-i" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/></svg>';

function wireVisibility(view, memberId, name, prov) {
	var box = view.querySelector('[data-vis]');
	if (!box || !prov || !prov.company) { return; }

	var provCard = box.querySelector('[data-vprov-card]');
	if (provCard && prov.editable) {
		var tiles = provCard.querySelectorAll('[data-vprov]');
		var setAll = function (on) {
			tiles.forEach(function (t) { t.classList.toggle('is-on', on); t.setAttribute('aria-pressed', on ? 'true' : 'false'); });
		};
		tiles.forEach(function (t) {
			t.addEventListener('click', function () {
				var on = !t.classList.contains('is-on');
				t.classList.toggle('is-on', on);
				t.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
		});
		var all = provCard.querySelector('[data-vall]');
		var none = provCard.querySelector('[data-vnone]');
		if (all) { all.addEventListener('click', function (e) { e.preventDefault(); setAll(true); }); }
		if (none) { none.addEventListener('click', function (e) { e.preventDefault(); setAll(false); }); }

		var save = provCard.querySelector('[data-vprov-save]');
		if (save) {
			save.addEventListener('click', function () {
				var ids = Array.prototype.filter.call(tiles, function (t) { return t.classList.contains('is-on'); })
					.map(function (t) { return parseInt(t.getAttribute('data-vprov'), 10); });
				save.disabled = true;
				postJson(api('/team/' + memberId + '/providers'), { provider_ids: ids })
					.then(function (x) {
						var res = x && x.d;
						if (!res || !res.ok) { toast((res && res.error) || 'Αποτυχία.', false); return; }
						toast('Οι πάροχοι αποθηκεύτηκαν.');
						loadPartner(memberId);
					})
					.catch(function () { toast('Σφάλμα δικτύου.', false); })
					.finally(function () { save.disabled = false; });
			});
		}
	}

	var hidCard = box.querySelector('[data-vhid-card]');
	if (!hidCard) { return; }

	var send = function (ownerId, op, done) {
		postJson(api('/team/' + memberId + '/hidden'), { user_id: ownerId, op: op })
			.then(function (x) {
				var res = x && x.d;
				if (!res || !res.ok) { toast((res && res.error) || 'Αποτυχία.', false); return; }
				if (done) { done(); }
				loadPartner(memberId);
			})
			.catch(function () { toast('Σφάλμα δικτύου.', false); });
	};

	hidCard.querySelectorAll('[data-vshow]').forEach(function (b) {
		b.addEventListener('click', function () {
			b.disabled = true;
			send(parseInt(b.getAttribute('data-vshow'), 10), 'show', function () { toast('Οι αιτήσεις του φαίνονται ξανά.'); });
		});
	});

	var pick = hidCard.querySelector('[data-vpick]');
	var hide = hidCard.querySelector('[data-vhide]');
	var ask = hidCard.querySelector('[data-vask]');
	if (!pick || !hide || !ask) { return; }

	var closeAsk = function () { ask.hidden = true; ask.innerHTML = ''; };
	pick.addEventListener('change', closeAsk);

	hide.addEventListener('click', function () {
		var ownerId = parseInt(pick.value, 10);
		if (!ownerId) { toast('Διάλεξε πρώτα συνεργάτη ή πωλητή.', false); return; }
		var ownerName = (pick.options[pick.selectedIndex].text || '').split(' · ')[0];

		// Επιβεβαίωση μέσα στην κάρτα, ποτέ confirm() του browser.
		ask.hidden = false;
		ask.innerHTML = '<p>Να κρυφτούν οι αιτήσεις του/της <b>' + esc(ownerName) + '</b> από ' + esc(name) + ';</p>' +
			'<button type="button" class="ecrm-btn ecrm-btn--danger ecrm-btn--sm" data-vask-yes>Απόκρυψη</button>' +
			'<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-vask-no>Άκυρο</button>';
		ask.querySelector('[data-vask-no]').addEventListener('click', closeAsk);
		ask.querySelector('[data-vask-yes]').addEventListener('click', function () {
			this.disabled = true;
			send(ownerId, 'hide', function () { toast(name + ' δεν βλέπει πια τις αιτήσεις του/της ' + ownerName + '.'); });
		});
	});
}
