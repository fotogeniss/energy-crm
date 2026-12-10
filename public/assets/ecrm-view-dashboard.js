/* Energy CRM — dashboard: η πρώτη οθόνη, και τι χρειάζεται εσένα σήμερα.
 *
 * Ξαναγράφτηκε 2026-08-18 σε ΕΝΑ ηρωικό νούμερο + level· ξαναγράφτηκε ΠΑΛΙ
 * 2026-08-25, τα τέσσερα πλακίδια ήρθαν πίσω — απόφαση ιδιοκτήτη, ευθυγράμμιση
 * με το `docs/UI-UX-KIT.html` A1, μετά από σύγκριση δίπλα-δίπλα
 * (`docs/UI-DASHBOARD-VS-KIT.html`). Η τάση (γράφημα 12 μηνών) και το
 * ανά-πάροχο ραβδόγραμμα ΔΕΝ έφυγαν — ρητή απόφαση να μείνουν κάτω από τα
 * πλακίδια, το kit δεν τα έχει καθόλου. Το level (Bronze/Silver) επίσης
 * ΔΕΝ έφυγε — ο κάρτα-ήρωας που το κουβαλούσε έφυγε, οπότε πήρε δική του
 * μικρή κάρτα αμέσως μετά τα πλακίδια, αντί να χαθεί σιωπηλά.
 *
 * Οι μορφές δεν διαλέχτηκαν στο μάτι:
 *   · Γραμμή και όχι στήλες για τους 12 μήνες: μία σειρά είναι τάση.
 *   · ΕΝΑ χρώμα για όλες τις ράβδους παρόχων — είναι μέγεθος, όχι ταυτότητα,
 *     και χρώμα ανά πάροχο θα ξόδευε το μοναδικό ελεύθερο κανάλι για
 *     πληροφορία που το μήκος ήδη δείχνει.
 *   · Οι ράβδοι είναι --p500 και η γραμμή --p600, ΟΧΙ το accent: το #16c217
 *     δίνει 2,33:1 σε λευκό, κάτω από το 3:1 που θέλουν τα γραφικά.
 */

import { api, can, esc, fetch, H, openBlobPage, toast, viewEl } from '@energy-crm/util';
import { minutesAgo, timeAgo } from '@energy-crm/format';
import { openDetail, openPartner, openStoreList, go } from '@energy-crm/navigate';
import { openDialog } from '@energy-crm/dialog';
import { statusBadgeHTML, wireStatusMenus } from '@energy-crm/status-menu';

var MONTHS = ['Ιαν', 'Φεβ', 'Μαρ', 'Απρ', 'Μάι', 'Ιουν', 'Ιουλ', 'Αυγ', 'Σεπ', 'Οκτ', 'Νοε', 'Δεκ'];
var MONTHS_LONG_NOM = ['Ιανουάριος', 'Φεβρουάριος', 'Μάρτιος', 'Απρίλιος', 'Μάιος', 'Ιούνιος', 'Ιούλιος',
	'Αύγουστος', 'Σεπτέμβριος', 'Οκτώβριος', 'Νοέμβριος', 'Δεκέμβριος'];
// (381) Αιτιατική, για «από τον Οκτώβριο».
var MONTHS_ACC = ['Ιανουάριο', 'Φεβρουάριο', 'Μάρτιο', 'Απρίλιο', 'Μάιο', 'Ιούνιο', 'Ιούλιο',
	'Αύγουστο', 'Σεπτέμβριο', 'Οκτώβριο', 'Νοέμβριο', 'Δεκέμβριο'];
var MONTHS_LONG = ['Ιανουαρίου', 'Φεβρουαρίου', 'Μαρτίου', 'Απριλίου', 'Μαΐου', 'Ιουνίου', 'Ιουλίου',
	'Αυγούστου', 'Σεπτεμβρίου', 'Οκτωβρίου', 'Νοεμβρίου', 'Δεκεμβρίου'];

/* (343) «Εγώ | Η ομάδα μου» (357b: πρώην «Κατάστημα»): η δεύτερη καρτέλα μόνο για όποιον έχει ομάδα.
 * Η επιλογή μένει στον browser -- απλή ευκολία, τίποτα από τα δεδομένα. */
var STORE_KEY = 'ecrm-home-tab';

function hasStore() {
	return can('ecrm_manage_team');
}

function storeTab() {
	if (!hasStore()) return false;
	try { return localStorage.getItem(STORE_KEY) === 'store'; } catch (e) { return false; }
}

function setStoreTab(on) {
	try { localStorage.setItem(STORE_KEY, on ? 'store' : 'me'); } catch (e) { /* ιδιωτική περιήγηση */ }
}

function tabsHTML(store) {
	if (!hasStore()) return '';
	return '<div class="ecrm-scope ecrm-hometabs">' +
		'<button type="button" class="ecrm-scope__b' + (store ? '' : ' is-on') + '" data-hometab="me">Εγώ</button>' +
		'<button type="button" class="ecrm-scope__b' + (store ? ' is-on' : '') + '" data-hometab="store">Η ομάδα μου</button></div>';
}

function wireTabs(view) {
	view.querySelectorAll('[data-hometab]').forEach(function (b) {
		b.addEventListener('click', function () {
			setStoreTab(b.getAttribute('data-hometab') === 'store');
			storeMonth = '';
			loadDashboard();
		});
	});
}

export function loadDashboard() {
	var view = viewEl('dashboard');
	if (storeTab()) { loadStore(view); return; }
	fetch(api('/dashboard'), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (d) { view.innerHTML = dashboardHTML(d); wire(view, d); wireTabs(view); })
		.catch(function () { view.innerHTML = '<div class="ecrm-card"><div class="ecrm-empty">Σφάλμα φόρτωσης dashboard.</div></div>'; });
}

/* (345) Ποιος μήνας φαίνεται στο «Κατάστημα»: '' = τώρα, αλλιώς «YYYY-MM». */
var storeMonth = '';
var storeMonths = [];

/* (349) Από την ειδοποίηση της μηνιαίας αναφοράς (`#store/2026-10`): ανοίγει
 * το «Κατάστημα» σε εκείνον τον μήνα. Δεν φορτώνει· το go('dashboard') που
 * ακολουθεί φορτώνει. */
export function openStoreMonth(month) {
	if (!hasStore()) return;
	setStoreTab(true);
	storeMonth = /^\d{4}-\d{2}$/.test(month || '') ? month : '';
}

function loadStore(view) {
	// Μήνας χωρίς τη λίστα μηνών (ήρθε από ειδοποίηση): πρώτα η λίστα, για
	// να υπάρχει το «Τώρα» και οι υπόλοιποι μήνες.
	if (storeMonth && !storeMonths.length) {
		fetch(api('/store'), { headers: H() })
			.then(function (r) { return r.json(); })
			.then(function (d) { storeMonths = (d && d.months) || []; loadStoreMonth(view); })
			.catch(function () { loadStoreMonth(view); });
		return;
	}
	if (storeMonth) { loadStoreMonth(view); return; }
	fetch(api('/store'), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (d) {
			if (!d || !d.ok) { throw new Error('store'); }
			storeMonths = d.months || [];
			view.innerHTML = storeHTML(d);
			wireStore(view);
			wireTabs(view);
		})
		.catch(function () {
			view.innerHTML = tabsHTML(true) + '<div class="ecrm-card"><div class="ecrm-empty">Σφάλμα φόρτωσης.</div></div>';
			wireTabs(view);
		});
}

/* «+2 από χθες», «+12% από ίδιο διάστημα Σεπτεμβρίου». */
function delta(n, unit) {
	if (n === null || n === undefined || isNaN(n)) return '';
	var cls = n > 0 ? ' is-up' : (n < 0 ? ' is-down' : '');
	return '<span class="ecrm-storechg' + cls + '">' + (n > 0 ? '+' : '') + Number(n) + (unit === '%' ? '%' : '') + '</span>';
}

function storeTilesHTML(t) {
	var prev = MONTHS_LONG[(new Date().getMonth() + 11) % 12];
	var today = Number(t.today) || 0;
	var late = Number(t.awaiting_late) || 0;
	var change = t.month_change === null || t.month_change === undefined ? null : Number(t.month_change);
	var tiles = [
		{ label: 'Αιτήσεις σήμερα', v: today, delta: today - (Number(t.yesterday) || 0), unit: '', text: ' από χθες' },
		{
			label: 'Αιτήσεις μήνα',
			v: Number(t.month) || 0,
			delta: change, unit: '%',
			text: (change === null ? '' : ' από ίδιο διάστημα ' + prev) +
				(t.target ? (change === null ? '' : ' · ') + 'στόχος ' + t.target + ' · ' + t.of_target + '%' : '')
		},
		{
			label: 'Περιμένουν υπογραφή',
			v: Number(t.awaiting) || 0,
			delta: null, text: late > 0 ? late + ' πάνω από 2 μέρες' : '',
			warn: late > 0
		},
		{
			label: 'Απορρίψεις 30 ημ.',
			v: Number(t.lost) || 0,
			delta: null, text: t.top_reason ? 'κυρίως: ' + t.top_reason : ''
		}
	];

	return '<div class="ecrm-kpis ecrm-kpis--4">' + tiles.map(function (x) {
		var hasFoot = x.delta !== null || x.text !== '';
		return '<div class="ecrm-kpi"><div class="ecrm-kpi__k">' + esc(x.label) + '</div>' +
			'<div class="ecrm-kpi__v">' + x.v + '</div>' +
			(hasFoot
				? '<div class="ecrm-kpi__f' + (x.warn ? ' is-warn' : '') + '">' + delta(x.delta, x.unit) + esc(x.text) + '</div>'
				: '') +
			'</div>';
	}).join('') + '</div>';
}

var TODO = {
	signatures: { label: 'Υπογραφές που περιμένουν πάνω από 2 μέρες', tone: 'bad' },
	docs: { label: 'Λείπουν δικαιολογητικά', tone: 'warn' },
	stuck: { label: 'Κολλημένες αιτήσεις', tone: 'warn' },
	leads: { label: 'Ραντεβού επανάκλησης για σήμερα ή περασμένα', tone: 'info' },
	expiring: { label: 'Λήγουν τις επόμενες 30 μέρες', tone: 'info' }
};

function todoHTML(list) {
	var rows = (list || []).filter(function (x) { return x.count > 0 && TODO[x.key]; });
	if (!rows.length) {
		return '<div class="ecrm-card"><div class="ecrm-step">Θέλει κίνηση σήμερα</div>' +
			'<div class="ecrm-empty">Τίποτα δεν περιμένει την ομάδα αυτή τη στιγμή.</div></div>';
	}
	return '<div class="ecrm-card"><div class="ecrm-step">Θέλει κίνηση σήμερα</div>' + rows.map(function (x) {
		var who = (x.split || []).slice(0, 4).map(function (s) { return esc(s.name) + ' ' + s.count; }).join(' · ');
		return '<div class="ecrm-storedo">' +
			'<span class="ecrm-storedo__n is-' + TODO[x.key].tone + '">' + x.count + '</span>' +
			'<span class="ecrm-storedo__m"><b>' + esc(TODO[x.key].label) + '</b><small>' + who + '</small></span>' +
			'<button type="button" class="ecrm-storedo__a" data-store-go="' + esc(x.key) + '">Δες</button></div>';
	}).join('') + '</div>';
}

function membersHTML(list) {
	var rows = (list || []).map(function (m) {
		var dot = '<span class="ecrm-tldot' + (m.online ? ' is-on' : '') + '" title="' +
			(m.online ? 'Ενεργός τελευταίο 30λεπτο' : 'Ανενεργός') + '"></span>';
		return '<tr class="ecrm-rowlink" data-store-member="' + esc(m.id) + '">' +
			'<td>' + dot + '<strong>' + esc(m.name) + '</strong>' + (m.is_self ? ' <span class="ecrm-muted">(εσύ)</span>' : '') + '</td>' +
			'<td class="ecrm-tlnum">' + m.today + '</td>' +
			'<td>' + targetCell(m.month, m.target, m.behind) + '</td>' +
			'<td class="ecrm-tlnum ecrm-col-sec">' + esc(m.activated) + '</td>' +
			'<td class="ecrm-tlnum ecrm-col-sec">' + esc(m.awaiting) + '</td>' +
			'<td class="ecrm-tlnum">' + (m.lost >= 3 ? '<span class="ecrm-storebad">' + esc(m.lost) + '</span>' : esc(m.lost)) + '</td>' +
			'<td class="ecrm-muted ecrm-col-sec">' + (m.last ? esc(timeAgo(m.last)) : '—') + '</td></tr>';
	}).join('');
	if (!rows) rows = '<tr><td colspan="7" class="ecrm-empty">Δεν υπάρχουν μέλη ομάδας.</td></tr>';

	return '<div class="ecrm-card"><div class="ecrm-step ecrm-step--row"><span>Πωλητές</span>' +
		'<button type="button" class="ecrm-btn ecrm-btn--sm" data-store-targets>Στόχοι μήνα</button></div>' +
		'<div class="ecrm-tablewrap"><table class="ecrm-table ecrm-storetable"><thead><tr>' +
		'<th>Πωλητής</th><th class="ecrm-tlnum">Σήμερα</th><th class="ecrm-tgtcol" title="Μήνας / στόχος"><span class="ecrm-th-l">Μήνας / στόχος</span><span class="ecrm-th-s">Μήνας</span></th>' +
		'<th class="ecrm-tlnum ecrm-col-sec">Ενεργές μήνα</th><th class="ecrm-tlnum ecrm-col-sec">Περ. υπογρ.</th>' +
		'<th class="ecrm-tlnum" title="Απορρίψεις 30 ημερών"><span class="ecrm-th-l">Απορρ. 30 ημ.</span><span class="ecrm-th-s">Απορρ.</span></th><th class="ecrm-col-sec">Τελευταία κίνηση</th>' +
		'</tr></thead><tbody>' + rows + '</tbody></table></div></div>';
}

function storeHTML(d) {
	return storeHeadHTML() +
		storeTilesHTML(d.tiles || {}) +
		todoHTML(d.todo) +
		membersHTML(d.members);
}

function storeHeadHTML() {
	return '<header class="ecrm-head ecrm-head--row"><div><div class="ecrm-eyebrow">' +
		new Date().toLocaleDateString('el-GR', { weekday: 'long', day: 'numeric', month: 'long' }) + '</div>' +
		'<h2 class="ecrm-title">Η ομάδα μου</h2></div>' + tabsHTML(true) + '</header>' +
		monthsHTML();
}

/* (345) «Τώρα · Οκτώβριος · Σεπτέμβριος · Αύγουστος», και οι παλαιότεροι σε λίστα. */
function monthsHTML() {
	if (storeMonths.length < 2) return '';
	var past = storeMonths.slice(1);
	var shown = past.slice(0, 3);
	var older = past.slice(3);
	var seg = '<div class="ecrm-scope ecrm-storemonths">' +
		'<button type="button" class="ecrm-scope__b' + (storeMonth ? '' : ' is-on') + '" data-store-month="">Τώρα</button>' +
		shown.map(function (m) {
			return '<button type="button" class="ecrm-scope__b' + (storeMonth === m.month ? ' is-on' : '') + '" data-store-month="' +
				esc(m.month) + '">' + esc(m.name) + '</button>';
		}).join('') + '</div>';
	var sel = older.length
		? '<select class="ecrm-input ecrm-storemonths__older" data-store-older><option value="">Παλαιότερος μήνας…</option>' +
			older.map(function (m) {
				return '<option value="' + esc(m.month) + '"' + (storeMonth === m.month ? ' selected' : '') + '>' + esc(m.label) + '</option>';
			}).join('') + '</select>'
		: '';
	return '<div class="ecrm-storemonthbar">' + seg + sel + '</div>';
}

/* «31/40» με μπάρα· πορτοκαλί όταν είναι πίσω από τον ρυθμό του μήνα. */
function targetCell(done, target, behind) {
	done = Number(done) || 0;
	if (!target) return '<span class="ecrm-tgt" title="Χωρίς στόχο"><b>' + done + '</b><span class="ecrm-muted ecrm-tgt__none"> · χωρίς στόχο</span></span>';
	var pct = Math.round(done * 100 / Number(target));
	return '<span class="ecrm-tgt' + (behind ? ' is-behind' : '') + '"><b>' + done + '</b>/' + Number(target) +
		'<span class="ecrm-tgt__track"><span class="ecrm-tgt__fill" style="width:' + Math.min(100, pct) + '%"></span></span>' +
		'<span class="ecrm-muted">' + pct + '%</span></span>';
}

function wireMonths(view) {
	view.querySelectorAll('[data-store-month]').forEach(function (b) {
		b.addEventListener('click', function () { storeMonth = b.getAttribute('data-store-month') || ''; loadStore(view); });
	});
	var older = view.querySelector('[data-store-older]');
	if (older) older.addEventListener('change', function () { if (older.value) { storeMonth = older.value; loadStore(view); } });
}

function loadStoreMonth(view) {
	fetch(api('/store/month') + '?month=' + encodeURIComponent(storeMonth), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (d) {
			if (!d || !d.ok || !d.report) { throw new Error('month'); }
			view.innerHTML = storeHeadHTML() + reportHTML(d.report);
			wireMonths(view);
			wireTabs(view);
			var print = view.querySelector('[data-store-print]');
			if (print) print.addEventListener('click', function () {
				if (!openPrintable(d.report)) toast('Ο browser μπλόκαρε το νέο παράθυρο. Επίτρεψέ το και ξαναπάτα.', false);
			});
		})
		.catch(function () {
			storeMonth = '';
			view.innerHTML = tabsHTML(true) + '<div class="ecrm-card"><div class="ecrm-empty">Σφάλμα φόρτωσης.</div></div>';
			wireTabs(view);
		});
}

function reportTilesHTML(r) {
	var t = r.tiles || {};
	var change = t.change === null || t.change === undefined ? null : Number(t.change);
	var actDelta = (Number(t.activated) || 0) - (Number(t.activated_before) || 0);
	var tiles = [
		{
			label: 'Αιτήσεις', v: Number(t.applications) || 0, delta: change, unit: '%',
			text: (change === null ? '' : ' από ' + r.previous) + (t.target ? (change === null ? '' : ' · ') + 'στόχος ' + t.target + ' (' + t.of_target + '%)' : '')
		},
		{ label: 'Έγιναν ενεργές', v: Number(t.activated) || 0, delta: actDelta, unit: '', text: ' από ' + r.previous },
		{
			label: 'Απορρίψεις / ακυρώσεις', v: Number(t.lost) || 0, delta: null,
			text: t.top_reason ? 'κυρίως: ' + t.top_reason + ' (' + t.top_reason_count + ')' : ''
		},
		{
			label: 'Υποψήφιοι', v: Number(t.leads) || 0, delta: null,
			text: (Number(t.leads) || 0) > 0
				? 'έγιναν αίτηση: ' + t.leads_converted + ' (' + Math.round(t.leads_converted * 100 / t.leads) + '%)' + (t.leads_qr ? ' · από QR code: ' + t.leads_qr : '')
				: ''
		}
	];
	return '<div class="ecrm-kpis ecrm-kpis--4">' + tiles.map(function (x) {
		var hasFoot = x.delta !== null || x.text !== '';
		return '<div class="ecrm-kpi"><div class="ecrm-kpi__k">' + esc(x.label) + '</div>' +
			'<div class="ecrm-kpi__v">' + x.v + '</div>' +
			(hasFoot ? '<div class="ecrm-kpi__f">' + delta(x.delta, x.unit) + esc(x.text) + '</div>' : '') +
			'</div>';
	}).join('') + '</div>';
}

function reportMembersRows(list) {
	return (list || []).map(function (m) {
		var apps = m.target
			? '<span class="' + (m.applications >= m.target ? 'ecrm-storeok' : 'ecrm-storewarn') + '">' + esc(m.applications) + '/' + esc(m.target) + '</span>'
			: esc(m.applications);
		return '<tr><td>' + esc(m.name) + '</td><td class="ecrm-tlnum">' + apps + '</td>' +
			'<td class="ecrm-tlnum">' + esc(m.activated) + '</td><td class="ecrm-tlnum">' + esc(m.lost) + '</td></tr>';
	}).join('') || '<tr><td colspan="4" class="ecrm-empty">Καμία κίνηση αυτόν τον μήνα.</td></tr>';
}

function reportProvidersRows(list) {
	return (list || []).map(function (p) {
		return '<tr><td>' + esc(p.name) + '</td><td class="ecrm-tlnum">' + esc(p.applications) + '</td><td class="ecrm-tlnum">' + esc(p.activated) + '</td></tr>';
	}).join('') || '<tr><td colspan="3" class="ecrm-empty">—</td></tr>';
}

function reportHTML(r) {
	return '<div class="ecrm-card"><div class="ecrm-step ecrm-step--row"><span>' + esc(r.label) + ' · σύνοψη</span>' +
		'<button type="button" class="ecrm-btn ecrm-btn--sm" data-store-print>Εκτύπωση / PDF</button></div>' +
		reportTilesHTML(r) + '</div>' +
		'<div class="ecrm-card"><div class="ecrm-step">Πωλητές</div><div class="ecrm-tablewrap"><table class="ecrm-table"><thead><tr>' +
		'<th>Πωλητής</th><th class="ecrm-tlnum">Αιτήσεις / στόχος</th><th class="ecrm-tlnum">Ενεργές</th><th class="ecrm-tlnum">Απορρ.</th>' +
		'</tr></thead><tbody>' + reportMembersRows(r.members) + '</tbody></table></div></div>' +
		'<div class="ecrm-card"><div class="ecrm-step">Πάροχοι</div><div class="ecrm-tablewrap"><table class="ecrm-table"><thead><tr>' +
		'<th>Πάροχος</th><th class="ecrm-tlnum">Αιτήσεις</th><th class="ecrm-tlnum">Ενεργές</th>' +
		'</tr></thead><tbody>' + reportProvidersRows(r.providers) + '</tbody></table></div></div>';
}

/* Η ίδια αναφορά σε νέο παράθυρο, για εκτύπωση ή «Αποθήκευση ως PDF». */
function openPrintable(r) {
	var t = r.tiles || {};
	var css = 'body{font:13px/1.5 Manrope,-apple-system,"Segoe UI",Roboto,sans-serif;color:#1d1d1b;margin:24px}' +
		'h1{font-size:20px;margin:0 0 4px}.mt{color:#666}table{width:100%;border-collapse:collapse;margin-top:14px}' +
		'th,td{border-top:1px solid #ddd;padding:6px;text-align:left}th{color:#666;font-size:12px}td.r,th.r{text-align:right}' +
		'.tiles{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-top:14px}.t{border:1px solid #ddd;border-radius:8px;padding:8px}' +
		'.t b{display:block;font-size:20px}.bar{margin-bottom:12px}@media print{.bar{display:none}}';
	var tile = function (k, v, s) { return '<div class="t">' + esc(k) + '<b>' + esc(v) + '</b><span class="mt">' + esc(s) + '</span></div>'; };
	var members = (r.members || []).map(function (m) {
		return '<tr><td>' + esc(m.name) + '</td><td class="r">' + esc(m.applications) + (m.target ? '/' + esc(m.target) : '') +
			'</td><td class="r">' + esc(m.activated) + '</td><td class="r">' + esc(m.lost) + '</td></tr>';
	}).join('');
	var providers = (r.providers || []).map(function (p) {
		return '<tr><td>' + esc(p.name) + '</td><td class="r">' + esc(p.applications) + '</td><td class="r">' + esc(p.activated) + '</td></tr>';
	}).join('');
	var html = '<!doctype html><html lang="el"><head><meta charset="utf-8"><title>' + esc(r.label) + '</title><style>' + css + '</style></head><body data-page>' +
		'<div class="bar"><button type="button" data-print>Εκτύπωση / PDF</button></div>' +
		'<h1>' + esc(r.label) + '</h1><div class="mt">Μηνιαία αναφορά ομάδας</div>' +
		'<div class="tiles">' +
		tile('Αιτήσεις', t.applications, t.target ? 'στόχος ' + t.target + ' (' + t.of_target + '%)' : '') +
		tile('Έγιναν ενεργές', t.activated, '') +
		tile('Απορρίψεις / ακυρώσεις', t.lost, t.top_reason ? 'κυρίως: ' + t.top_reason : '') +
		tile('Υποψήφιοι', t.leads, 'έγιναν αίτηση: ' + t.leads_converted) +
		'</div>' +
		'<table><tr><th>Πωλητής</th><th class="r">Αιτήσεις</th><th class="r">Ενεργές</th><th class="r">Απορρ.</th></tr>' + members + '</table>' +
		'<table><tr><th>Πάροχος</th><th class="r">Αιτήσεις</th><th class="r">Ενεργές</th></tr>' + providers + '</table>' +
		'</body></html>';
	return openBlobPage(html, function (doc, win) {
		doc.querySelector('[data-print]').addEventListener('click', function () { win.print(); });
	});
}

/* (345) «Στόχοι μήνα»: ο τρέχων ή ο επόμενος μήνας, ένα πεδίο ανά πωλητή. */
function openTargets(view, month) {
	fetch(api('/store/targets') + (month ? '?month=' + encodeURIComponent(month) : ''), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (d) {
			if (!d || !d.ok) { toast((d && d.error) || 'Σφάλμα.', false); return; }
			var next = storeMonths.length ? storeMonths[0].month : '';
			var nextMonth = nextOf(next);
			var switcher = next
				? '<div class="ecrm-scope ecrm-tgtdlg__months">' +
					'<button type="button" class="ecrm-scope__b' + (d.month === next ? ' is-on' : '') + '" data-tgt-month="' + esc(next) + '">' + esc(monthName(next)) + '</button>' +
					'<button type="button" class="ecrm-scope__b' + (d.month === nextMonth ? ' is-on' : '') + '" data-tgt-month="' + esc(nextMonth) + '">' + esc(monthName(nextMonth)) + '</button></div>'
				: '';
			var rows = (d.rows || []).map(function (r) {
				return '<tr><td>' + esc(r.name) + '</td><td class="ecrm-tlnum">' + esc(r.previous) + '</td>' +
					'<td class="ecrm-tlnum"><input type="number" min="0" max="1000" inputmode="numeric" class="ecrm-input ecrm-tgtdlg__in" data-tgt-user="' + esc(r.id) + '"' +
					' data-tgt-prev="' + (r.previous_target === null ? '' : esc(r.previous_target)) + '"' +
					' value="' + (r.target === null ? '' : esc(r.target)) + '" placeholder="—"></td></tr>';
			}).join('');
			var dlg = openDialog({
				eyebrow: d.label,
				title: 'Στόχοι αιτήσεων',
				body: switcher +
					'<div class="ecrm-tablewrap"><table class="ecrm-table"><thead><tr><th>Πωλητής</th>' +
					'<th class="ecrm-tlnum">' + esc(d.previous) + ' (έκανε)</th><th class="ecrm-tlnum">Στόχος</th></tr></thead><tbody>' + rows + '</tbody></table></div>' +
					'<p class="ecrm-muted ecrm-tgtdlg__note">Κενό = χωρίς στόχο. Μετράνε οι αιτήσεις που στάλθηκαν, όχι τα πρόχειρα. ' +
					'<button type="button" class="ecrm-linkbtn" data-tgt-copy>Ίδιοι με τον ' + esc(d.previous_acc) + '</button></p>',
				confirm: 'Αποθήκευση',
				onConfirm: function (ov, close, btn) {
					var targets = {};
					ov.querySelectorAll('[data-tgt-user]').forEach(function (inp) {
						targets[inp.getAttribute('data-tgt-user')] = inp.value === '' ? null : Number(inp.value);
					});
					btn.disabled = true;
					fetch(api('/store/targets'), {
						method: 'POST',
						headers: Object.assign({ 'Content-Type': 'application/json' }, H()),
						body: JSON.stringify({ month: d.month, targets: targets })
					})
						.then(function (r) { return r.json(); })
						.then(function (res) {
							btn.disabled = false;
							if (!res || !res.ok) { toast((res && res.error) || 'Αποτυχία.', false); return; }
							toast('Οι στόχοι αποθηκεύτηκαν.');
							close();
							loadStore(view);
						})
						.catch(function () { btn.disabled = false; toast('Σφάλμα δικτύου.', false); });
				}
			});
			var copy = dlg.el.querySelector('[data-tgt-copy]');
			if (copy) copy.addEventListener('click', function () {
				dlg.el.querySelectorAll('[data-tgt-user]').forEach(function (inp) { inp.value = inp.getAttribute('data-tgt-prev') || ''; });
			});
			dlg.el.querySelectorAll('[data-tgt-month]').forEach(function (b) {
				b.addEventListener('click', function () {
					if (b.getAttribute('data-tgt-month') === d.month) return;
					dlg.close();
					openTargets(view, b.getAttribute('data-tgt-month'));
				});
			});
		})
		.catch(function () { toast('Σφάλμα δικτύου.', false); });
}

function nextOf(month) {
	var p = (month || '').split('-');
	if (p.length !== 2) return '';
	var y = Number(p[0]), m = Number(p[1]) + 1;
	if (m > 12) { m = 1; y++; }
	return y + '-' + (m < 10 ? '0' : '') + m;
}

function monthName(month) {
	var m = Number((month || '').split('-')[1]);
	return MONTHS_LONG_NOM[m - 1] || month;
}

function wireStore(view) {
	wireMonths(view);
	var tg = view.querySelector('[data-store-targets]');
	if (tg) tg.addEventListener('click', function () { openTargets(view, ''); });
	view.querySelectorAll('[data-store-go]').forEach(function (b) {
		b.addEventListener('click', function () { openStoreList(b.getAttribute('data-store-go')); });
	});
	view.querySelectorAll('[data-store-member]').forEach(function (tr) {
		tr.addEventListener('click', function () { openPartner(Number(tr.getAttribute('data-store-member'))); });
	});
}

/* €1.820 — σύμβολο ΜΠΡΟΣΤΑ και τελεία στις χιλιάδες, όπως το kit A1.
 *
 * Χωρίς λεπτά: το πλακίδιο δείχνει άθροισμα μήνα, όπου τα δύο δεκαδικά είναι
 * θόρυβος — και χωρίς `toLocaleString`, που αλλάζει μορφή ανάλογα με τη γλώσσα
 * του browser και θα έδινε «1,820» σε αγγλικό μηχάνημα. Ίδιος χειρισμός με το
 * `ecrm-view-commissions.js`, που έλυσε το ίδιο πρόβλημα με το ίδιο regex. */
function euro(n) {
	return '€' + Math.round(Number(n) || 0).toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

/* Τα τέσσερα πλακίδια, ίδιο βάρος — δομή του kit A1, δεδομένα από
 * `DashboardRepository::tiles()`. Κάθε πλακίδιο μετράει διαφορετικό ΕΙΔΟΣ
 * πράγματος (απόθεμα / απόθεμα-με-προθεσμία / ροή ενός μήνα / εργασίες),
 * οπότε κάθε ένα έχει και δικό του υποκείμενο κείμενο αντί για μια γενική
 * σύγκριση που δεν θα σήμαινε το ίδιο και στα τέσσερα.
 *
 * Κλικαριστά μόνο όσα δείχνουν ΜΙΑ κατάσταση: «Ανοιχτές» και «Αναμονή
 * υπογραφής» καλύπτουν παραπάνω από μία (η δεύτερη δύο: pending_signature +
 * awaiting_signature) και η λίστα συμβάσεων φιλτράρει μόνο σε μία κατάσταση
 * τη φορά — ένα κλικ που δείχνει μισή αλήθεια είναι χειρότερο από κανένα
 * κλικ. «Κλεισμένες» είναι ΜΙΑ κατάσταση (active) και πάει κατευθείαν εκεί.
 * «Εργασίες μου» πάει στην ίδια την οθόνη εργασιών. */
function tilesHTML(t) {
	var closed = Number(t.closed_month) || 0;
	var commission = Number(t.closed_month_commission) || 0;
	var expiring = Number(t.expiring_today) || 0;
	var overdue = Number(t.tasks_overdue) || 0;

	var week = Number(t.open_this_week) || 0;

	var tiles = [
		{
			label: 'Ανοιχτές αιτήσεις',
			v: Number(t.open) || 0,
			foot: week > 0 ? '↑ ' + week + ' αυτή την εβδομάδα' : ''
		},
		{
			label: 'Αναμονή υπογραφής',
			v: Number(t.awaiting_signature) || 0,
			foot: expiring > 0 ? expiring + (expiring === 1 ? ' λήγει σήμερα' : ' λήγουν σήμερα') : '',
			warn: expiring > 0
		},
		{
			label: 'Κλεισμένες (μήνας)',
			v: closed,
			foot: commission > 0 ? '→ ' + euro(commission) + ' προμήθεια' : (closed === 0 ? 'καμία ακόμα' : ''),
			go: 'contracts', status: 'active'
		},
		{
			label: 'Εργασίες μου',
			v: Number(t.tasks_open) || 0,
			foot: overdue > 0 ? overdue + (overdue === 1 ? ' εκπρόθεσμη' : ' εκπρόθεσμες') : '',
			warn: overdue > 0,
			go: 'tasks'
		}
	];

	return '<div class="ecrm-kpis ecrm-kpis--4">' + tiles.map(function (x) {
		var clickable = !!x.go;
		var tag = clickable ? 'button' : 'div';
		var att = clickable
			? ' type="button" data-go="' + esc(x.go) + '"' + (x.status ? ' data-status="' + esc(x.status) + '"' : '')
			: '';

		return '<' + tag + ' class="ecrm-kpi' + (clickable ? ' is-clickable' : '') + '"' + att + '>' +
			'<div class="ecrm-kpi__k">' + esc(x.label) + '</div>' +
			'<div class="ecrm-kpi__v">' + x.v + '</div>' +
			(x.foot ? '<div class="ecrm-kpi__f' + (x.warn ? ' is-warn' : '') + '">' + esc(x.foot) + '</div>' : '') +
			'</' + tag + '>';
	}).join('') + '</div>';
}

/* Η κάρτα level, ξεχωριστή από τα πλακίδια: δεν μετράει «πόσα», μετράει «πόσο
 * κοντά». Έζησε μέσα στο παλιό hero· το hero έφυγε, αυτή έμεινε — απλώς μικρή
 * και μόνη της, αντί να χαθεί σιωπηλά μαζί με το ηρωικό νούμερο. */
/* (345) Ο στόχος αιτήσεων του μήνα, όταν του έχει μπει. */
function myTargetHTML(t) {
	if (!t || !t.target) return '';
	var done = Number(t.done) || 0, target = Number(t.target);
	var pct = Math.min(100, Math.round(done * 100 / target));
	return '<div class="ecrm-card"><div class="ecrm-tier"><span class="ecrm-tier__now">Στόχος μήνα</span>' +
		'<span class="ecrm-tier__next">' + done + ' από ' + target + ' αιτήσεις</span></div>' +
		'<div class="ecrm-meter"><div class="ecrm-meter__f" style="width:' + pct + '%"></div></div></div>';
}

function levelHTML(lvl) {
	if (!lvl || !lvl.current) { return ''; }

	var at  = Number(lvl.next_at) || 0;
	var month = at - (Number(lvl.remaining) || 0);
	var pct = at ? Math.min(100, Math.max(0, Math.round((month / at) * 100))) : 0;

	return '<div class="ecrm-card"><div class="ecrm-tier">' +
		'<span class="ecrm-tier__now">' + esc(lvl.current) + '</span>' +
		(lvl.next ? '<span class="ecrm-tier__next">' + (Number(lvl.remaining) || 0) + ' ακόμα για ' + esc(lvl.next) + '</span>' : '') +
		'</div><div class="ecrm-meter"><div class="ecrm-meter__f" style="width:' + pct + '%"></div></div>' +
		(at ? '<div class="ecrm-tier__scale"><span>0</span><span>' + esc(lvl.next || '') + ' ' + at + '</span></div>' : '') +
		'</div>';
}

/* Ποιο κουμπί ταιριάζει σε κάθε κατάσταση, και τι λέει ο τίτλος στο hover.
 *
 * ΠΡΟΣΟΧΗ στο τι ΔΕΝ επιστρέφει πια: μέχρι 25/08 έφτιαχνε ολόκληρη φράση
 * («περιμένει υπογραφή πελάτη — εδώ και 4 ημέρες») που γραφόταν στη δεύτερη
 * γραμμή. Έφυγε: η κατάσταση λέγεται ήδη από το badge δίπλα, και η φράση
 * απλώς την ξαναέλεγε με άλλα λόγια, σπρώχνοντας κάτω τον κωδικό και τον
 * πάροχο — τα ΜΟΝΑ δύο στοιχεία που δεν φαίνονται αλλού στη γραμμή.
 *
 * Η ηλικία δεν χάθηκε, μετακόμισε στο `title` της γραμμής: η σειρά της λίστας
 * ΕΙΝΑΙ η ηλικία (πιο στάσιμες πρώτες, `ORDER BY updated_at ASC`), οπότε το
 * νούμερο ήταν επανάληψη της θέσης — χρήσιμο στο hover, θόρυβος σε κάθε
 * γραμμή. */
function why(it) {
	var d = Number(it.days) || 0;
	var ago = d === 0 ? 'από σήμερα' : d === 1 ? 'από χθες' : 'εδώ και ' + d + ' ημέρες';

	if (it.status === 'draft') {
		return {
			act: 'Συνέχεια',
			tip: (it.blocked_no_afm ? 'Λείπει ΑΦΜ, δεν οριστικοποιείται' : 'Δεν οριστικοποιήθηκε') + ' — ' + ago
		};
	}
	if (it.status === 'awaiting_signature') {
		return { act: 'Υπενθύμιση', tip: 'Περιμένει υπογραφή πελάτη — ' + ago };
	}
	// (354) Καταχώρηση: έτοιμη, περιμένει να σταλεί για υπογραφή.
	if (it.status === 'registration') {
		return { act: 'Για υπογραφή', tip: 'Έτοιμη για αποστολή υπογραφής — ' + ago };
	}
	// Ό,τι απομένει είναι presale (και οι Εκκρεμότητα/Οφειλή).
	return { act: 'Δικαιολογητικά', tip: 'Λείπουν δικαιολογητικά — ' + ago };
}

/* Η γραμμή του kit A1, τρεις στήλες: ταυτότητα αριστερά, πινακίδα κατάστασης
 * στη μέση, ενέργεια δεξιά.
 *
 * Η ταυτότητα είναι ΔΥΟ γραμμές — όνομα πελάτη από πάνω, `#κωδικός · πάροχος`
 * από κάτω σε σβηστό — και όχι μία με τελείες, επειδή το όνομα είναι αυτό που
 * σαρώνει το μάτι· ο κωδικός είναι για μετά, όταν έχει ήδη βρει τη σωστή
 * γραμμή.
 *
 * Η μεσαία στήλη έχει ΣΤΑΘΕΡΟ πλάτος (`.ecrm-attn__s`) ώστε όλες οι πινακίδες
 * να αρχίζουν στο ίδιο x. Με `flex: 0 0 auto` κάθε μία ξεκινούσε όπου τελείωνε
 * το από πάνω της κείμενο — τέσσερις πινακίδες σε τέσσερα διαφορετικά σημεία
 * διαβάζονται ως τέσσερα άσχετα πράγματα, ενώ είναι μία στήλη.
 *
 * Τα χρώματα είναι του κώδικα, όχι του kit: ίδιες κλάσεις `.ecrm-badge--{status}`
 * με τη λίστα συμβάσεων και τη λεπτομέρεια, ώστε το ίδιο χρώμα να σημαίνει το
 * ίδιο πράγμα παντού. Το ίδιο και οι ετικέτες, από το `window.ECRM.statuses`:
 * το kit γράφει «Υπογραφή», η εφαρμογή «Αναμονή υπογραφής» — δύο ονόματα για
 * την ίδια κατάσταση στην ίδια οθόνη είναι χειρότερο από μια μακριά ετικέτα. */
function attentionHTML(list) {
	if (!list || !list.length) {
		return '<div class="ecrm-card"><div class="ecrm-step">Χρειάζεται ενέργεια</div>' +
			'<div class="ecrm-empty">Τίποτα δεν περιμένει εσένα αυτή τη στιγμή.</div></div>';
	}

	var statuses = (window.ECRM && ECRM.statuses) || {};

	return '<div class="ecrm-card"><div class="ecrm-step">Χρειάζεται ενέργεια</div>' +
		'<ul class="ecrm-attn">' + list.map(function (it) {
			var w = why(it);
			var meta = (it.code ? '#' + esc(it.code) : '') +
				(it.code && it.provider ? ' · ' : '') +
				(it.provider ? esc(it.provider) : '');

			return '<li data-attn="' + esc(it.id) + '" title="' + esc(w.tip) + '">' +
				'<span class="ecrm-attn__m"><b>' + esc(it.customer || '—') + '</b>' +
				'<small>' + (meta || '—') + '</small></span>' +
				'<span class="ecrm-attn__s"><span class="ecrm-badge ecrm-badge--' + esc(it.status) + '">' +
				esc(statuses[it.status] || it.status) + '</span></span>' +
				'<button type="button" class="ecrm-attn__a" data-attn-go="' + esc(it.id) + '">' + esc(w.act) + '</button></li>';
		}).join('') + '</ul></div>';
}

/* «Ελλείψεις & προθεσμίες» -- 31/08, δεύτερη κάρτα δίπλα στο «Χρειάζεται
 * ενέργεια», ΕΠΙΤΗΔΕΣ ξεχωριστή αντί να μπει στην ίδια λίστα.
 *
 * Το attentionHTML() από πάνω μένει actionable-only με τη σημερινή του
 * λογική (draft/pending/υπογραφή, ΧΩΡΙΣ routed) -- ρητή απόφαση ιδιοκτήτη να
 * μη το αγγίξουμε (βλ. DashboardAttentionTest). Αυτή εδώ η κάρτα είναι κάτι
 * διαφορετικό: τρεις πηγές (λείπον έγγραφο, ληγμένο έγγραφο, lead με
 * περασμένο ραντεβού) που ΔΕΝ είναι «σύμβαση σε εξέλιξη», αλλά χρειάζονται
 * δικό σου βήμα -- μαζεμένες εδώ ώστε να μη χαθούν σε μια οθόνη ο καθένας
 * ξεχωριστά. Πηγή: `attention_extra` στο payload του `/dashboard`
 * (`DashboardController`), πάνω σε `ECRM_Notifications::missing_docs_for()`
 * / `expired_docs_for()` / `overdue_leads_for()`.
 *
 * Ταξινόμηση κατά `age_days` φθίνουσα σε ΟΛΗ τη μαζεμένη λίστα -- το πιο
 * παλιό πράγμα πρώτο, ανεξάρτητα από ποια πηγή το έδωσε, γι' αυτό και το
 * `age_days` προστέθηκε στο `missing_docs_for()` (δεν το είχε πριν). */
function attentionExtraHTML(extra) {
	extra = extra || {};
	var rows = []
		.concat((extra.missing_docs || []).map(function (r) {
			return {
				kind: 'doc', kindLabel: 'Έγγραφο', goContract: r.contract_id,
				name: r.customer, meta: '#' + (r.code || '') + ' · λείπει ' + (r.missing || []).join(', '),
				badge: 'pending', badgeLabel: 'Λείπει', age: Number(r.age_days) || 0
			};
		}))
		.concat((extra.expired_docs || []).map(function (r) {
			return {
				kind: 'doc', kindLabel: 'Έγγραφο', goContract: r.contract_id,
				name: r.customer, meta: '#' + (r.code || '') + ' · έληξε ' + (r.label || r.kind),
				badge: 'cancelled', badgeLabel: 'Έληξε', age: Number(r.age_days) || 0
			};
		}))
		.concat((extra.overdue_leads || []).map(function (r) {
			return {
				kind: 'lead', kindLabel: 'Lead', goLead: r.id,
				name: r.name, meta: (r.phone || '') + ' · ραντεβού πέρασε',
				badge: 'cancelled', badgeLabel: 'Επανάκληση', age: Number(r.age_days) || 0
			};
		}));

	rows.sort(function (a, b) { return b.age - a.age; });

	if (!rows.length) {
		return '';
	}

	return '<div class="ecrm-card"><div class="ecrm-step">Ελλείψεις &amp; προθεσμίες</div>' +
		'<ul class="ecrm-attn">' + rows.map(function (it, i) {
			var goAttr = it.goContract ? ' data-attnx-contract="' + esc(it.goContract) + '"' : ' data-attnx-lead="' + esc(it.goLead) + '"';
			return '<li data-attnx-i="' + i + '">' +
				'<span class="ecrm-attnx__kind">' + esc(it.kindLabel) + '</span>' +
				'<span class="ecrm-attn__m"><b>' + esc(it.name || '—') + '</b><small>' + esc(it.meta || '—') + '</small></span>' +
				'<span class="ecrm-attn__s"><span class="ecrm-badge ecrm-badge--' + esc(it.badge) + '">' + esc(it.badgeLabel) + '</span></span>' +
				'<button type="button" class="ecrm-attn__a"' + goAttr + '>Άνοιγμα</button></li>';
		}).join('') + '</ul></div>';
}

/* Γραμμή, μία σειρά, χωρίς legend: ο τίτλος τη δηλώνει. Ετικέτα μόνο στο
 * τελευταίο σημείο — αριθμός σε κάθε σημείο είναι χάος και δεν διαβάζεται. */
function trendHTML(monthly) {
	var vals = (monthly || []).map(function (v) { return Number(v) || 0; });
	var upto = new Date().getMonth() + 1;
	vals = vals.slice(0, Math.max(2, upto));

	// Το SVG κρατά ΜΟΝΟ σχήματα. Τεντώνεται οριζόντια για να γεμίσει την κάρτα,
	// και κείμενο μέσα του θα παραμορφωνόταν μαζί — οι ετικέτες είναι HTML.
	var W = 560, HH = 168, PT = 10, PB = 10;
	var max = Math.max.apply(null, vals.concat([1]));
	var ih = HH - PT - PB;
	var x = function (i) { return vals.length < 2 ? W / 2 : i * W / (vals.length - 1); };
	var y = function (v) { return PT + ih - (v / max) * ih; };

	var s = '';
	var ticks = [0, Math.round(max / 2), max];
	ticks.forEach(function (t) {
		s += '<line x1="0" x2="' + W + '" y1="' + y(t) + '" y2="' + y(t) + '" class="ecrm-gridline" vector-effect="non-scaling-stroke"/>';
	});

	var d = vals.map(function (v, i) { return (i ? 'L' : 'M') + x(i) + ' ' + y(v); }).join(' ');
	s += '<path d="' + d + ' L' + x(vals.length - 1) + ' ' + (PT + ih) + ' L' + x(0) + ' ' + (PT + ih) + ' Z" class="ecrm-area"/>';
	s += '<path d="' + d + '" class="ecrm-line" vector-effect="non-scaling-stroke"/>';

	var li = vals.length - 1;
	s += '<circle cx="' + x(li) + '" cy="' + y(vals[li]) + '" r="4.5" class="ecrm-dot" vector-effect="non-scaling-stroke"/>';

	vals.forEach(function (v, i) {
		var w = vals.length < 2 ? W : W / (vals.length - 1);
		s += '<rect class="ecrm-hit" data-i="' + i + '" data-v="' + v + '" x="' + (x(i) - w / 2) + '" y="' + PT + '" width="' + w + '" height="' + ih + '"/>';
	});

	var yaxis = ticks.map(function (t) {
		return '<span style="top:' + (y(t) / HH * 100) + '%">' + t + '</span>';
	}).join('');

	var xaxis = vals.map(function (v, i) { return '<span>' + MONTHS[i] + '</span>'; }).join('');

	// Ο κατακόρυφος άξονας είναι 1:1 — το SVG έχει ύψος 168px και viewBox 168 —
	// οπότε το y του viewBox ΕΙΝΑΙ pixel. Το +20 είναι το padding-top της κάρτας.
	var endval = '<div class="ecrm-endval" style="left:100%;top:' + (y(vals[li]) + 20) + 'px">' + vals[li] + '</div>';

	var rows = vals.map(function (v, i) { return '<tr><td>' + MONTHS[i] + '</td><td class="ecrm-num">' + v + '</td></tr>'; }).join('');

	return '<div class="ecrm-card"><div class="ecrm-head--row ecrm-attnhead">' +
		'<span class="ecrm-step">Αιτήσεις ανά μήνα</span>' +
		'<button type="button" class="ecrm-tableview" data-tableview>Πίνακας</button></div>' +
		'<div class="ecrm-chartwrap" data-chartwrap><div class="ecrm-chart">' +
		'<div class="ecrm-yaxis">' + yaxis + '</div>' +
		'<svg class="ecrm-plot" viewBox="0 0 ' + W + ' ' + HH + '" preserveAspectRatio="none" role="img" aria-label="Αιτήσεις ανά μήνα">' + s + '</svg>' +
		endval + '<div class="ecrm-charttip" data-charttip></div></div>' +
		'<div class="ecrm-xaxis">' + xaxis + '</div></div>' +
		'<div class="ecrm-tablewrap"><table class="ecrm-charttbl" data-charttbl hidden><thead><tr><th>Μήνας</th><th class="ecrm-num">Αιτήσεις</th></tr></thead><tbody>' + rows + '</tbody></table></div></div>';
}

function providersHTML(list) {
	if (!list || !list.length) {
		return '<div class="ecrm-card"><div class="ecrm-step">Ανά πάροχο</div>' +
			'<div class="ecrm-empty">Δεν έχεις καμία αίτηση ακόμα. Πάτα «Νέα αίτηση» για να ξεκινήσεις.</div></div>';
	}
	var max = Math.max.apply(null, list.map(function (p) { return Number(p.c) || 0; }).concat([1]));

	return '<div class="ecrm-card"><div class="ecrm-head--row ecrm-attnhead">' +
		'<span class="ecrm-step">Ανά πάροχο</span><span class="ecrm-attnhead__n">αυτόν τον μήνα</span></div>' +
		'<div class="ecrm-pbars">' + list.map(function (p) {
			return '<div class="ecrm-pbar"><span class="ecrm-pbar__n">' + esc(p.name || '—') + '</span>' +
				'<span class="ecrm-pbar__t"><span class="ecrm-pbar__f" style="width:' + Math.round((Number(p.c) || 0) / max * 100) + '%"></span></span>' +
				'<span class="ecrm-pbar__v">' + (Number(p.c) || 0) + '</span></div>';
		}).join('') + '</div></div>';
}

/* Δύο γραμμές ανά γεγονός, όπως το kit A1: τι έγινε από πάνω, πότε και σε ποια
 * σύμβαση από κάτω σε σβηστό.
 *
 * Ήταν μία γραμμή τριών στηλών (κωδικός | μήνυμα | χρόνος) και έσπαγε άσχημα:
 * το μήνυμα είναι ελεύθερο κείμενο μεταβλητού μήκους, οπότε ο χρόνος δεξιά
 * χόρευε πάνω-κάτω και ο μονόχωρος κωδικός αριστερά τραβούσε το μάτι πρώτος —
 * ενώ είναι το λιγότερο ενδιαφέρον στοιχείο της γραμμής. */
function feedHTML(feed) {
	if (!feed || !feed.length) {
		return '<div class="ecrm-card"><div class="ecrm-step">Τελευταία δραστηριότητα</div>' +
			'<div class="ecrm-empty">Καμία πρόσφατη δραστηριότητα.</div></div>';
	}
	return '<div class="ecrm-card"><div class="ecrm-step">Τελευταία δραστηριότητα</div><ul class="ecrm-feed">' +
		feed.map(function (f) {
			return '<li><span class="ecrm-feed__t">' + esc(f.message || f.type) + '</span>' +
				'<span class="ecrm-feed__s">' + esc(timeAgo(f.created_at)) +
				(f.code ? ' · #' + esc(f.code) : '') + '</span></li>';
		}).join('') + '</ul></div>';
}

/* ═══ (353) Αρχική «Signature» ════════════════════════════════════════════
 * Μόνο όταν το κέλυφος έχει data-ui="signature" (διαχειριστής, σε δοκιμή).
 * Ίδια δεδομένα με την κλασική, κανένα νέο αίτημα, κανένας νέος αριθμός που
 * δεν υπάρχει ήδη στο /dashboard. Τα κουμπιά φέρουν τα ΙΔΙΑ data-* με την
 * κλασική, οπότε τα ανοίγει η ίδια wire(). docs/UI-REDESIGN-WOW.html.
 *
 * Τα δαχτυλίδια δείχνουν μόνο λόγους που υπάρχουν:
 *   1. Αιτήσεις μήνα προς τον στόχο (345). Χωρίς στόχο: προς τον προηγούμενο μήνα.
 *   2. Ενεργοποιήσεις μήνα προς τις αιτήσεις του μήνα.
 *   3. Πρόοδος προς το επόμενο επίπεδο, όταν υπάρχει επίπεδο.
 * Η «νησίδα» δείχνει το τελευταίο γεγονός της δραστηριότητας, μόνο αν έγινε
 * τα τελευταία 30 λεπτά. Αλλιώς δεν εμφανίζεται καθόλου. */
function isSignature() {
	var app = document.getElementById('ecrm-app');
	return !!app && app.getAttribute('data-ui') === 'signature';
}

/* (381) Αρχική με κάρτες -- mockup docs/UI-HOME-CARDS.html, εγκρίθηκε 14/11.
 * Τέσσερις κάρτες με εικονίδιο, αριθμό και σύγκριση· στόχος σε ημικύκλιο·
 * «Τι πουλάμε» με μπάρες· αιτήσεις ανά μήνα με τον περσινό χρόνο. */
var SIG_KPI_ICON = {
	doc: '<path d="M7 3h8l4 4v14H7z"/><path d="M15 3v4h4M10 13h6M10 17h4"/>',
	pen: '<path d="M3 21l3-1 12-12-2-2L4 18z"/><path d="M14 6l2 2"/>',
	bolt: '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
	task: '<path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9"/>'
};

function sigKpiIcon(name) {
	return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
		SIG_KPI_ICON[name] + '</svg>';
}

/* Σύγκριση «+2 από χθες»: πράσινο όταν ανεβαίνει, σβηστό όταν μένει ίδιο ή πέφτει. */
function sigDelta(now, before, label) {
	var diff = now - before;
	if (diff > 0) return { t: '+' + diff + ' ' + label, cls: 'is-up' };
	if (diff < 0) return { t: '−' + Math.abs(diff) + ' ' + label, cls: 'is-mute' };
	return { t: 'όσες και ' + label.replace(/^από /, ''), cls: 'is-mute' };
}

function sigKpisHTML(d) {
	var t = d.tiles || {}, c = d.cards || {};
	var mi = new Date().getMonth();
	var prevName = MONTHS_ACC[(mi + 11) % 12];
	var prevNom = MONTHS_LONG_NOM[(mi + 11) % 12];

	var today = Number(c.today) || 0;
	var yest = Number(c.yesterday) || 0;
	var d1 = sigDelta(today, yest, 'από χθες');

	var waiting = Number(t.awaiting_signature) || 0;
	var exp = Number(t.expiring_today) || 0;
	var d2 = exp ? { t: exp + ' λήγ' + (exp === 1 ? 'ει' : 'ουν') + ' σήμερα', cls: 'is-warn' }
		: { t: waiting ? 'καμία δεν λήγει σήμερα' : 'καμία σε αναμονή', cls: 'is-mute' };

	var closed = Number(t.closed_month) || 0;
	var prev = Number(t.closed_prev_month) || 0;
	var d3;
	if (prev > 0) {
		var pct = Math.round((closed - prev) * 100 / prev);
		d3 = { t: (pct >= 0 ? '+' : '−') + Math.abs(pct) + '% από τον ' + prevName, cls: pct >= 0 ? 'is-up' : 'is-mute' };
	} else {
		d3 = { t: closed ? 'ο ' + prevNom + ' είχε 0' : 'καμία ακόμα αυτόν τον μήνα', cls: closed ? 'is-up' : 'is-mute' };
	}

	var tasks = Number(t.tasks_open) || 0;
	var over = Number(t.tasks_overdue) || 0;
	var d4 = over ? { t: over + ' εκπρόθεσμ' + (over === 1 ? 'η' : 'ες'), cls: 'is-bad' }
		: { t: tasks ? 'καμία εκπρόθεσμη' : 'όλες κλεισμένες', cls: 'is-up' };

	var cards = [
		{ ic: 'doc', tone: 'is-green', v: today, l: 'Αιτήσεις σήμερα', d: d1, go: 'contracts' },
		{ ic: 'pen', tone: 'is-amber', v: waiting, l: 'Αναμονή υπογραφής', d: d2, go: 'contracts', status: 'awaiting_signature' },
		{ ic: 'bolt', tone: 'is-blue', v: closed, l: 'Ενεργοποιήσεις μήνα', d: d3, go: 'contracts', status: 'active' },
		{ ic: 'task', tone: 'is-violet', v: tasks, l: 'Ανοιχτές εργασίες', d: d4, go: 'tasks' }
	];

	return '<div class="sig-kpis">' + cards.map(function (k) {
		return '<button type="button" class="ecrm-card sig-kpi" data-go="' + esc(k.go) + '"' +
			(k.status ? ' data-status="' + esc(k.status) + '"' : '') + '>' +
			'<span class="sig-kpi__ic ' + esc(k.tone) + '">' + sigKpiIcon(k.ic) + '</span>' +
			'<b class="sig-kpi__v">' + esc(k.v) + '</b><span class="sig-kpi__l">' + esc(k.l) + '</span>' +
			'<small class="sig-kpi__d ' + esc(k.d.cls) + '">' + esc(k.d.t) + '</small></button>';
	}).join('') + '</div>';
}

/* Ημικύκλιο: ο στόχος αιτήσεων του μήνα. Χωρίς στόχο, σύγκριση με τον
 * προηγούμενο μήνα. Δίπλα: πόσες μένουν και η προμήθεια (όπου τη βλέπει) ή
 * το επίπεδο. */
function sigGoalHTML(d) {
	var mi = new Date().getMonth();
	var target = d.target || {};
	var goal = Number(target.target) || 0;
	var monthly = (d.monthly || []).map(function (v) { return Number(v) || 0; });
	var now = monthly[mi] || 0;
	var prev = mi > 0 ? (monthly[mi - 1] || 0) : ((d.monthly_prev || [])[11] || 0);
	var done = goal ? (Number(target.done) || 0) : now;
	var of = goal || prev;
	var pct = of ? Math.round(done * 100 / of) : (done ? 100 : 0);
	var arc = Math.max(0, Math.min(100, pct));

	var lastDay = new Date(new Date().getFullYear(), mi + 1, 0).getDate();
	var daysLeft = Math.max(0, lastDay - new Date().getDate());
	var left = Math.max(0, of - done);
	var box1 = goal
		? { v: left, s: left ? 'ακόμα, σε ' + daysLeft + ' μέρ' + (daysLeft === 1 ? 'α' : 'ες') : 'ο στόχος πιάστηκε' }
		: { v: of ? left : now, s: of ? 'για να φτάσεις τον ' + MONTHS_ACC[(mi + 11) % 12] : 'αιτήσεις αυτόν τον μήνα' };

	var t = d.tiles || {}, lvl = d.level || {};
	var box2;
	if (t.closed_month_commission !== undefined) {
		box2 = { v: euro(t.closed_month_commission), s: 'προμήθεια μήνα' };
	} else if (lvl.current) {
		box2 = { v: String(lvl.current), s: lvl.next ? (Number(lvl.remaining) || 0) + ' ακόμα για ' + lvl.next : 'ανώτατο επίπεδο' };
	} else {
		box2 = { v: Number(t.closed_month) || 0, s: 'ενεργοποιήσεις μήνα' };
	}

	var title = goal ? 'Στόχος ' + MONTHS_LONG[mi] : MONTHS_LONG_NOM[mi];
	var sub = goal ? done + ' από ' + goal : (of ? done + ' / ' + of + ' του ' + MONTHS_LONG[(mi + 11) % 12] : done + ' αιτήσεις');

	return '<section class="ecrm-card sig-panel sig-goal"><div class="sig-ph"><h3>' + esc(title) + '</h3>' +
		'<span class="sig-ph__note">' + (goal ? 'αιτήσεις' : 'χωρίς στόχο μήνα') + '</span></div>' +
		'<svg class="sig-gauge" viewBox="0 0 240 140" role="img" aria-label="' + esc(sub + ', ' + pct + '%') + '">' +
		'<path class="sig-gauge__trk" d="M24 124 A96 96 0 0 1 216 124"/>' +
		(arc > 0 ? '<path class="sig-gauge__arc" d="M24 124 A96 96 0 0 1 216 124" pathLength="100" stroke-dasharray="' + arc + ' 100"/>' : '') +
		'<text class="sig-gauge__v" x="120" y="108" text-anchor="middle">' + esc(pct) + '%</text>' +
		'<text class="sig-gauge__s" x="120" y="131" text-anchor="middle">' + esc(sub) + '</text></svg>' +
		'<div class="sig-goal__boxes"><div><b>' + esc(box1.v) + '</b><small>' + esc(box1.s) + '</small></div>' +
		'<div><b>' + esc(box2.v) + '</b><small>' + esc(box2.s) + '</small></div></div></section>';
}

var SIG_PRICE_TONE = { fixed: 'is-blue', variable: 'is-amber', dynamic: 'is-violet', special: 'is-teal' };
var SIG_PRICE_LABEL = { fixed: 'σταθερό', variable: 'κυμαινόμενο', dynamic: 'δυναμικό', special: 'ειδικό' };

/* «Τι πουλάμε»: τα προγράμματα του μήνα, με μπάρα μεριδίου. */
function sigProgramsHTML(list) {
	list = list || [];
	var max = Math.max.apply(null, list.map(function (p) { return Number(p.c) || 0; }).concat([1]));
	var head = '<div class="sig-ph"><h3>Τι πουλάμε</h3><span class="sig-ph__note">προγράμματα, αυτόν τον μήνα</span></div>';

	if (!list.length) {
		return '<section class="ecrm-card sig-panel">' + head + '<p class="sig-empty">Καμία αίτηση αυτόν τον μήνα ακόμα.</p></section>';
	}

	var rows = list.map(function (p, i) {
		var c = Number(p.c) || 0;
		var tone = SIG_PRICE_TONE[p.price_type] || 'is-green';
		var kind = [p.provider || '', SIG_PRICE_LABEL[p.price_type] || '', p.energy_type === 'gas' ? 'αέριο' : '']
			.filter(Boolean).join(', ');
		return '<tr><td class="sig-prog__n">' + esc(('0' + (i + 1)).slice(-2)) + '</td>' +
			'<td><b>' + esc(p.name || '—') + '</b><small>' + esc(kind) + '</small></td>' +
			'<td class="sig-prog__bar"><i><b class="' + esc(tone) + '" style="width:' + Math.round(c * 100 / max) + '%"></b></i></td>' +
			'<td><span class="sig-prog__pill ' + esc(tone) + '">' + esc(c) + '</span></td></tr>';
	}).join('');

	return '<section class="ecrm-card sig-panel">' + head + '<table class="sig-prog"><thead><tr><th>#</th><th>ΠΡΟΓΡΑΜΜΑ</th>' +
		'<th class="sig-prog__bar">ΜΕΡΙΔΙΟ</th><th>ΑΙΤΗΣΕΙΣ</th></tr></thead><tbody>' + rows + '</tbody></table></section>';
}

/* Στρογγυλό βήμα άξονα (1, 2, 5, 10, 20, 25, 50 …) που χωράει το `raw`. */
function sigNiceStep(raw) {
	var p = Math.pow(10, Math.floor(Math.log10(Math.max(1, raw))));
	var steps = [1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10];
	for (var i = 0; i < steps.length; i++) {
		var st = steps[i] * p;
		if (st >= raw && Math.round(st) === st) return st;
	}
	return 10 * p;
}

/* Αιτήσεις ανά μήνα: φέτος ως τον τρέχοντα μήνα, πέρσι διακεκομμένο.
 * Οι γραμμές σε SVG που τεντώνει στο πλάτος· γράμματα, τελεία και ετικέτα σε
 * HTML από πάνω (σε ποσοστά), για να μη στραβώνουν στο κινητό. */
function sigYearHTML(d) {
	var mi = new Date().getMonth();
	var year = new Date().getFullYear();
	var cur = (d.monthly || []).map(function (v) { return Number(v) || 0; }).slice(0, mi + 1);
	var old = (d.monthly_prev || []).map(function (v) { return Number(v) || 0; });
	var step = sigNiceStep(Math.max.apply(null, cur.concat(old, [4])) / 4);
	var max = step * 4;

	var W = 1000, H = 200, X0 = 40, X1 = 980, Y0 = 12, Y1 = 188;
	var x = function (i) { return X0 + i * (X1 - X0) / 11; };
	var y = function (v) { return Y1 - v * (Y1 - Y0) / max; };
	var px = function (i) { return (x(i) * 100 / W).toFixed(2); };
	var py = function (v) { return (y(v) * 100 / H).toFixed(2); };
	var path = function (vals) { return 'M' + vals.map(function (v, i) { return x(i).toFixed(1) + ' ' + y(v).toFixed(1); }).join(' L'); };

	var grid = '', ylab = '';
	for (var g = 0; g <= 4; g++) {
		grid += '<line x1="' + X0 + '" x2="' + X1 + '" y1="' + y(step * g).toFixed(1) + '" y2="' + y(step * g).toFixed(1) + '"/>';
		ylab += '<span class="sig-year__y" style="top:' + py(step * g) + '%">' + esc(step * g) + '</span>';
	}
	var months = MONTHS.map(function (m, i) {
		return '<span style="left:' + px(i) + '%"' + (i === mi ? ' class="is-now"' : '') + '>' + esc(m) + '</span>';
	}).join('');

	var line = path(cur);
	var now = cur[mi] || 0;
	var tip = MONTHS[mi] + ': ' + now + ' ως τώρα';

	return '<section class="ecrm-card sig-panel sig-year"><div class="sig-ph"><h3>Αιτήσεις ανά μήνα</h3>' +
		'<div class="sig-year__leg"><span><i class="is-cur"></i>' + year + '</span><span><i class="is-old"></i>' + (year - 1) + '</span>' +
		(can('ecrm_view_analytics') ? '<button type="button" class="sig-link" data-go="analytics">Στατιστικά</button>' : '') + '</div></div>' +
		'<div class="sig-year__plot">' +
		'<svg viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none" role="img" aria-label="Αιτήσεις ανά μήνα ' + year + ' με σύγκριση ' + (year - 1) + '">' +
		'<defs><linearGradient id="sigYearFill" x1="0" x2="0" y1="0" y2="1"><stop offset="0" class="sig-year__g0"/><stop offset="1" class="sig-year__g1"/></linearGradient></defs>' +
		'<g class="sig-year__grid">' + grid + '</g>' +
		(old.length ? '<path class="sig-year__old" d="' + path(old) + '" vector-effect="non-scaling-stroke"/>' : '') +
		'<path class="sig-year__area" d="' + line + ' L' + x(mi).toFixed(1) + ' ' + Y1 + ' L' + X0 + ' ' + Y1 + ' Z"/>' +
		'<path class="sig-year__line" d="' + line + '" vector-effect="non-scaling-stroke"/>' +
		'<line class="sig-year__mark" x1="' + x(mi).toFixed(1) + '" x2="' + x(mi).toFixed(1) + '" y1="' + Y0 + '" y2="' + Y1 + '" vector-effect="non-scaling-stroke"/></svg>' +
		ylab +
		'<span class="sig-year__dot" style="left:' + px(mi) + '%;top:' + py(now) + '%"></span>' +
		'<span class="sig-year__tip' + (mi > 8 ? ' is-left' : mi < 2 ? ' is-right' : '') + '" style="left:' + px(mi) + '%">' + esc(tip) + '</span>' +
		'</div><div class="sig-year__x">' + months + '</div></section>';
}

/* «Χρειάζονται εσένα»: οι δύο λίστες της κλασικής σε μία στοίβα, η πιο
 * επείγουσα πάνω. Οι υπόλοιπες ανοίγουν με ένα πάτημα. */
function sigNeedsRows(d) {
	var statuses = (window.ECRM && ECRM.statuses) || {};
	var rows = (d.attention || []).map(function (it) {
		var w = why(it);
		var kind = (it.status === 'awaiting_signature' || it.status === 'registration') ? 'is-sign' : it.status === 'draft' ? 'is-draft' : 'is-docs';
		return { kind: kind, title: statuses[it.status] || it.status, name: it.customer || '—',
			meta: [it.code ? '#' + it.code : '', it.provider || ''].filter(Boolean).join(', '),
			act: w.act, attr: ' data-attn-go="' + esc(it.id) + '"', age: Number(it.days) || 0,
			// (387) Το σήμα της κατάστασης ως κουμπί, όπως στη λίστα (384).
			badge: (it.allowed_next || []).length ? statusBadgeHTML(it, statuses[it.status] || it.status) : '' };
	});
	var extra = d.attention_extra || {};
	(extra.missing_docs || []).forEach(function (r) {
		rows.push({ kind: 'is-docs', title: 'Λείπει ' + (r.missing || []).join(', '), name: r.customer || '—', meta: r.code ? '#' + r.code : '',
			act: 'Άνοιγμα', attr: ' data-attnx-contract="' + esc(r.contract_id) + '"', age: Number(r.age_days) || 0 });
	});
	(extra.expired_docs || []).forEach(function (r) {
		rows.push({ kind: 'is-bad', title: 'Έληξε ' + (r.label || r.kind || ''), name: r.customer || '—', meta: r.code ? '#' + r.code : '',
			act: 'Άνοιγμα', attr: ' data-attnx-contract="' + esc(r.contract_id) + '"', age: Number(r.age_days) || 0 });
	});
	(extra.overdue_leads || []).forEach(function (r) {
		rows.push({ kind: 'is-call', title: 'Πέρασε η επανάκληση', name: r.name || '—', meta: r.phone || '',
			act: 'Άνοιγμα', attr: ' data-attnx-lead="' + esc(r.id) + '"', age: Number(r.age_days) || 0 });
	});
	rows.sort(function (a, b) { return b.age - a.age; });
	return rows;
}

var SIG_ICON = { 'is-sign': '✎', 'is-draft': '…', 'is-docs': '!', 'is-bad': '×', 'is-call': '☎' };

/* (381) «Χρειάζονται εσένα» ως γραμμές με κουμπί ενέργειας δίπλα, οι πιο
 * στάσιμες πάνω. Οι τέσσερις φαίνονται, οι υπόλοιπες με «Όλες (N)». */
var SIG_NEEDS_SHOWN = 4;

function sigNeedsHTML(d) {
	var rows = sigNeedsRows(d);
	var more = rows.length > SIG_NEEDS_SHOWN
		? '<button type="button" class="sig-link" data-sig-more data-all="' + rows.length + '" aria-expanded="false">Όλες (' + rows.length + ')</button>'
		: (rows.length ? '<span class="sig-count">' + rows.length + '</span>' : '');
	var head = '<div class="sig-ph"><h3>Χρειάζονται εσένα</h3>' + more + '</div>';

	if (!rows.length) {
		return '<section class="ecrm-card sig-panel">' + head + '<p class="sig-empty">Τίποτα δεν περιμένει εσένα αυτή τη στιγμή.</p></section>';
	}

	var list = rows.map(function (r, i) {
		var days = r.age === 0 ? 'σήμερα' : r.age === 1 ? 'χθες' : r.age + ' μέρες';
		// Τα data-attn* χτίζονται με esc() στο sigNeedsRows().
		var attr = r.attr;
		return '<div class="sig-need' + (i >= SIG_NEEDS_SHOWN ? ' is-rest' : '') + '">' +
			'<span class="sig-need__ic ' + esc(r.kind) + '">' + esc(SIG_ICON[r.kind] || '!') + '</span>' +
			'<div class="sig-need__b">' + (r.badge || '<b>' + esc(r.title) + '</b>') + '<p>' + esc(r.name) + (r.meta ? ', ' + esc(r.meta) : '') + '</p></div>' +
			'<time>' + esc(days) + '</time>' +
			'<button type="button" class="sig-need__go' + (i === 0 ? ' is-main' : '') + '"' + attr + '>' + esc(r.act) + '</button></div>';
	}).join('');

	return '<section class="ecrm-card sig-panel sig-needs">' + head + '<div class="sig-needlist" data-sig-stack>' + list + '</div></section>';
}

function sigFeedHTML(feed) {
	feed = (feed || []).slice(0, 6);
	// (475) Κάθε γραμμή ανοίγει την αίτησή της (αίτημα ιδιοκτήτη 10/12).
	var body = feed.length ? '<ol class="sig-feed">' + feed.map(function (f) {
		var inner = '<b>' + esc(f.message || '—') + '</b><small>' + esc(timeAgo(f.created_at)) + (f.code ? ', #' + esc(f.code) : '') + '</small>';
		var id = parseInt(f.contract_id, 10) || 0;
		return '<li>' + (id ? '<button type="button" class="sig-feed__go" data-feed-open="' + id + '" title="Άνοιγμα αίτησης">' + inner + '</button>' : inner) + '</li>';
	}).join('') + '</ol>' : '<p class="sig-empty">Καμία πρόσφατη δραστηριότητα.</p>';

	return '<section class="ecrm-card sig-panel"><div class="sig-ph"><h3>Δραστηριότητα</h3></div>' + body + '</section>';
}

/* Η νησίδα: το τελευταίο γεγονός, αν έγινε τα τελευταία 30 λεπτά. */
/* (357) Η ειδοποίηση πάνω φεύγει μόνη της μετά από 8'' και έχει ✕ (αίτημα
 * ιδιοκτήτη 11/11).
 *
 * (413) «Μου τη βγάζει κάθε φορά που συνδέομαι, πατάω ✕ και ξαναβγαίνει»
 * (ιδιοκτήτης 17/11). Τρία λάθη μαζί:
 * 1. Το «την είδα» ζούσε στο sessionStorage: κάθε νέα σύνδεση, νέα καρτέλα ή
 *    άνοιγμα της εφαρμογής στο κινητό είναι νέα συνεδρία, άρα ξανά από την
 *    αρχή. Τώρα κρατιέται στη συσκευή (localStorage, ανά χρήστη) η ώρα του
 *    νεότερου γεγονότος που φάνηκε· βγαίνει μόνο ό,τι είναι πιο καινούριο.
 * 2. Κρατούσε ένα μόνο γεγονός: αν από πίσω υπήρχε άλλο ίδιο (η μεταφορά
 *    χαρτοφυλακίου γράφει ένα ανά σύμβαση, 54 μαζί), ξαναβγαίνε το επόμενο.
 *    Με την ώρα, όλη η ομάδα σβήνει μαζί.
 * 3. Έδειχνε και ό,τι έκανες ο ίδιος. Η νησίδα είναι για ό,τι έγινε χωρίς
 *    εσένα· η δική σου ενέργεια δεν είναι νέο (`actor_id`, DashboardRepository).
 * Μόνο η ώρα και ο κωδικός χρήστη μένουν στη συσκευή, κανένα στοιχείο πελάτη. */
var ISLAND_SECONDS = 8;

function islandKey() {
	return 'ecrm_island_seen_' + String((window.ECRM && ECRM.userId) || 0);
}

function islandSeenUpTo() {
	try { return localStorage.getItem(islandKey()) || ''; } catch (e) { return ''; }
}

function islandMarkSeen(createdAt) {
	try {
		if (String(createdAt) > islandSeenUpTo()) { localStorage.setItem(islandKey(), String(createdAt)); }
	} catch (e) {}
}

/* Το γεγονός που αξίζει νησίδα: το νεότερο που δεν έκανες εσύ, δεν το είδες
 * ήδη, και έγινε τα τελευταία 30 λεπτά. */
function islandEvent(feed) {
	var me = Number((window.ECRM && ECRM.userId) || 0);
	var seen = islandSeenUpTo();
	var f = (feed || []).filter(function (x) { return Number(x.actor_id || 0) !== me || !me; })[0];
	if (!f || !f.created_at || String(f.created_at) <= seen) return null;
	var m = minutesAgo(f.created_at);
	if (m === null || m > 30) return null;
	return { f: f, m: m };
}

function sigIslandHTML(feed) {
	var hit = islandEvent(feed);
	if (!hit) return '';
	var f = hit.f, m = hit.m;
	return '<div class="sig-island" role="status" data-island="' + esc(f.created_at) + '"><span class="sig-island__dot"></span><span class="sig-island__t"><b>' + esc(f.message || f.type) + '</b>' +
		'<small>' + esc(m === 0 ? 'μόλις τώρα' : 'πριν ' + m + '′') + (f.code ? ', #' + esc(f.code) : '') + '</small></span>' +
		'<button type="button" class="sig-island__x" data-island-x aria-label="Κλείσιμο">✕</button></div>';
}

function wireIsland(view) {
	var island = view.querySelector('[data-island]');
	if (!island) return;
	// Φάνηκε: δεν ξαναβγαίνει, είτε πατηθεί ✕ είτε φύγει μόνη της.
	islandMarkSeen(island.getAttribute('data-island'));
	function close() {
		island.classList.add('is-gone');
		setTimeout(function () { if (island.parentNode) island.parentNode.removeChild(island); }, 300);
	}
	var x = island.querySelector('[data-island-x]');
	if (x) x.addEventListener('click', close);
	setTimeout(close, ISLAND_SECONDS * 1000);
}

function sigDashboardHTML(d) {
	// (376) Χωρίς την κεφαλίδα «Παρασκευή 13 Νοεμβρίου / Καλό βράδυ, …»: ο
	// ιδιοκτήτης δεν τη θέλει (13/11). Μένουν μόνο οι καρτέλες «Εγώ / Η ομάδα
	// μου», για όποιον τις έχει.
	// (381) Κάρτες, στόχος, «Τι πουλάμε», αιτήσεις ανά μήνα (UI-HOME-CARDS).
	var tabs = tabsHTML(false);

	return sigIslandHTML(d.feed) +
		(tabs ? '<header class="sig-hello has-tabs is-tabs-only">' + tabs + '</header>' : '') +
		sigKpisHTML(d) +
		'<div class="sig-grid sig-grid--home">' + sigNeedsHTML(d) + sigGoalHTML(d) + '</div>' +
		'<div class="sig-grid sig-grid--home">' + sigProgramsHTML(d.by_program) + sigFeedHTML(d.feed) + '</div>' +
		sigYearHTML(d);
}

function wireSignature(view) {
	wireIsland(view);
	var more = view.querySelector('[data-sig-more]');
	var list = view.querySelector('[data-sig-stack]');
	if (!more || !list) return;
	more.addEventListener('click', function () {
		var open = list.classList.toggle('is-open');
		more.textContent = open ? 'Λιγότερα' : 'Όλες (' + more.getAttribute('data-all') + ')';
		more.setAttribute('aria-expanded', open ? 'true' : 'false');
	});
}

function dashboardHTML(d) {
	if (isSignature()) { return sigDashboardHTML(d); }

	var lvl = d.level || {}, tiles = d.tiles || {};

	return '' +
		'<header class="ecrm-head' + (hasStore() ? ' ecrm-head--row' : '') + '"><div><div class="ecrm-eyebrow">' +
		new Date().toLocaleDateString('el-GR', { weekday: 'long', day: 'numeric', month: 'long' }) + '</div>' +
		'<h2 class="ecrm-title">Αρχική</h2></div>' + tabsHTML(false) + '</header>' +
		tilesHTML(tiles) +
		levelHTML(lvl) +
		myTargetHTML(d.target) +
		attentionHTML(d.attention) +
		attentionExtraHTML(d.attention_extra) +
		'<div class="ecrm-cols">' + trendHTML(d.monthly) + providersHTML(d.by_provider) + '</div>' +
		feedHTML(d.feed);
}

function wire(view, d) {
	wireSignature(view);

	// (387) Αλλαγή κατάστασης από το «Χρειάζονται εσένα». docs/UI-NEEDS-STATUS.html.
	var needRows = {};
	(d.attention || []).forEach(function (it) { needRows[String(it.id)] = it; });
	var needs = view.querySelector('.sig-needs');
	if (needs) {
		wireStatusMenus(needs, {
			rows: needRows,
			statuses: (window.ECRM && ECRM.statuses) || {},
			open: function (id) { openDetail(id); },
			changed: function () { loadDashboard(); },
		});
	}

	// Το κουμπί κάθε γραμμής ανοίγει την ίδια τη σύμβαση: το dashboard δείχνει
	// δουλειά, και η δουλειά γίνεται στην καρτέλα.
	//
	// Μέσω openDetail() και ΟΧΙ location.hash: η εφαρμογή δεν δρομολογείται από
	// το hash — ο router κρατά handlers που περνά το κέλυφος, και το κλικ σε
	// γραμμή της λίστας κάνει ακριβώς αυτό. Η πρώτη γραφή έγραφε hash και το
	// κουμπί δεν έκανε απολύτως τίποτα, χωρίς σφάλμα πουθενά.
	view.querySelectorAll('[data-attn-go]').forEach(function (b) {
		b.addEventListener('click', function () {
			openDetail(b.getAttribute('data-attn-go'));
		});
	});

	// Ίδιο μοτίβο, δεύτερη κάρτα: contract-linked γραμμές ανοίγουν τη
	// σύμβαση, lead γραμμές πάνε στην οθόνη υποψηφίων -- δεν υπάρχει ακόμα
	// δική της καρτέλα lead στο κέλυφος, οπότε η λίστα είναι το πιο κοντινό
	// σωστό προορισμό (όχι εικασία νέου route για μια κάρτα).
	view.querySelectorAll('[data-attnx-contract]').forEach(function (b) {
		b.addEventListener('click', function () {
			openDetail(b.getAttribute('data-attnx-contract'));
		});
	});
	view.querySelectorAll('[data-feed-open]').forEach(function (b) {
		b.addEventListener('click', function () { openDetail(b.getAttribute('data-feed-open')); });
	});
	view.querySelectorAll('[data-attnx-lead]').forEach(function (b) {
		b.addEventListener('click', function () { go('leads'); });
	});

	var tip = view.querySelector('[data-charttip]');
	var svg = view.querySelector('.ecrm-plot');
	if (tip && svg) {
		svg.querySelectorAll('.ecrm-hit').forEach(function (r) {
			r.addEventListener('mouseenter', function () {
				var i = +r.getAttribute('data-i');
				var box = svg.parentNode.getBoundingClientRect(), sr = svg.getBoundingClientRect();
				var cx = +r.getAttribute('x') + (+r.getAttribute('width')) / 2;
				tip.innerHTML = MONTHS[i] + ' · <b>' + r.getAttribute('data-v') + '</b>';
				tip.style.left = (sr.left - box.left + cx / 560 * sr.width) + 'px';
				tip.style.top  = (sr.top - box.top + 20) + 'px';
				tip.classList.add('is-on');
			});
			r.addEventListener('mouseleave', function () { tip.classList.remove('is-on'); });
		});
	}

	// Κάθε γράφημα έχει και πίνακα: οι τιμές δεν επιτρέπεται να είναι
	// προσβάσιμες μόνο με ποντίκι πάνω από ένα σχήμα.
	var tv = view.querySelector('[data-tableview]');
	if (tv) {
		tv.addEventListener('click', function () {
			var tbl = view.querySelector('[data-charttbl]');
			var chart = view.querySelector('[data-chartwrap]');
			var on = tbl.hidden;
			tbl.hidden = !on;
			chart.hidden = on;
			tv.textContent = on ? 'Γράφημα' : 'Πίνακας';
			if (tip) { tip.classList.remove('is-on'); }
		});
	}
}
