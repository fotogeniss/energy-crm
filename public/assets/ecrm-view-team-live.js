/* Energy CRM — team live: who is working right now.
 *
 * Owns a timer, and clearing it is not optional: leaving the interval running
 * after the view is left keeps polling a screen nobody is looking at. */

import { api, banner, can, checkedProviderIds, esc, failureText, fetch, H, postJson, providerMark, toast, viewEl } from '@energy-crm/util';
import { initials, timeAgo, tint } from '@energy-crm/format';
import { openPartner } from '@energy-crm/navigate';

var teamLiveTimer = null;
/* (479) Όσο η κάρτα «Νέο μέλος» είναι ανοιχτή, η ανανέωση των 30″ δεν
 * ξαναζωγραφίζει την οθόνη: θα έσβηνε ό,τι γράφεται. */
var teamLiveFormOpen = false;
export function loadTeamLive() {
	var view = viewEl('teamlive');
	fetch(api('/team/live'), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (d) {
			if (!d || !d.ok) { view.innerHTML = '<div class="ecrm-card"><div class="ecrm-empty">' + esc((d && d.error) || 'Σφάλμα.') + '</div></div>'; return; }
			renderTeamLive(view, d);
		})
		.catch(function () { view.innerHTML = '<div class="ecrm-card"><div class="ecrm-empty">Σφάλμα δικτύου.</div></div>'; });

	// auto-refresh every 30s while this view is active
	clearInterval(teamLiveTimer);
	teamLiveTimer = setInterval(function () {
		var v = viewEl('teamlive');
		if (!v || !v.classList.contains('is-active')) { clearInterval(teamLiveTimer); return; }
		// Best-effort: μία αποτυχημένη ανανέωση απλά αφήνει τον πίνακα στα
		// τελευταία γνωστά νούμερα μέχρι το επόμενο tick των 30".
		fetch(api('/team/live'), { headers: H() }).then(function (r) { return r.json(); })
			.then(function (d) { if (d && d.ok && !teamLiveFormOpen) renderTeamLive(v, d); }).catch(function () {});
	}, 30000);
}
/* (364) «Signature»: ο πίνακας της μέρας. Σκούρα κάρτα με το «σήμερα» της
 * ομάδας, δίπλα «Θέλουν προσοχή» (καταχωρήσεις και εργασίες που περιμένουν),
 * από κάτω όλοι σε κατάταξη της μέρας με μπάρες σήμερα/μήνας. Ίδια δεδομένα
 * και ίδια ανανέωση κάθε 30". docs/UI-TEAMLIVE-FRESH.html, Β. */
function isSignature() {
	var app = document.getElementById('ecrm-app');
	return !!app && app.getAttribute('data-ui') === 'signature';
}

function sigAv(m, size) {
	return '<span class="sig-tlav' + (m.online ? ' is-on' : '') + (size ? ' sig-tlav--' + size : '') + '" style="--h:' + tint(m.name) + '">' + esc(initials(m.name)) + '</span>';
}

function sigPlural(n, one, many) { return n === 1 ? one : many; }

function sigTeamLiveHTML(d) {
	var t = d.totals || {};
	var members = d.members || [];
	var online = members.filter(function (m) { return m.online; }).length;
	var topToday = members.reduce(function (n, m) { return Math.max(n, Number(m.today) || 0); }, 0);
	var topMonth = members.reduce(function (n, m) { return Math.max(n, Number(m.month) || 0); }, 0);

	var needs = members.filter(function (m) { return (m.presale || 0) + (m.open_tasks || 0) > 0; })
		.sort(function (a, b) { return ((b.presale || 0) + (b.open_tasks || 0)) - ((a.presale || 0) + (a.open_tasks || 0)); });
	var needsHTML = needs.length
		? needs.map(function (m) {
			var pills = (m.presale ? '<span class="sig-tlpill">' + m.presale + ' σε καταχώρηση</span>' : '') +
				(m.open_tasks ? '<span class="sig-tlpill">' + m.open_tasks + sigPlural(m.open_tasks, ' εργασία', ' εργασίες') + '</span>' : '');
			return '<div class="sig-tlneed">' + sigAv(m, 'sm') + '<b>' + esc(m.name) + '</b><span class="sig-tlneed__p">' + pills + '</span></div>';
		}).join('')
		: '<p class="sig-tlcalm">Τίποτα δεν περιμένει. Καμία καταχώρηση ή εργασία σε αναμονή.</p>';

	var rows = members.map(function (m) {
		var today = Number(m.today) || 0;
		var month = Number(m.month) || 0;
		var total = Number(m.total) || 0;
		var pt = topToday ? Math.round(today / topToday * 100) : 0;
		var pm = topMonth ? Math.round(month / topMonth * 100) : 0;
		// (497) Κλικ στη γραμμή ανοίγει την καρτέλα του μέλους (πάροχοι, ομάδα,
		// στοιχεία). Όχι για τον εαυτό του: εκείνος έχει το «Το προφίλ μου».
		var open = !m.is_self && m.id ? ' data-member="' + esc(String(m.id)) + '" role="button" tabindex="0" title="Άνοιγμα καρτέλας"' : '';
		return '<div class="sig-tlrow' + (m.online ? ' is-on' : '') + (open ? ' is-link' : '') + '"' + open + '>' +
			sigAv(m) +
			'<div class="sig-tlrow__who"><b>' + esc(m.name) + '</b><small>' + esc(m.role || '') + (m.is_self ? ' · εσύ' : '') + '</small></div>' +
			'<div class="sig-tlrow__bars" aria-hidden="true"><span class="is-today"><i style="width:' + pt + '%"></i></span><span class="is-month"><i style="width:' + pm + '%"></i></span></div>' +
			// (485) Μεγάλος αριθμός: όλες οι αιτήσεις του (χωρίς ακυρωμένες).
			'<div class="sig-tlrow__n"><b title="Αιτήσεις συνολικά">' + total + '</b><span>' + month + ' τον μήνα · ' + today + ' νέες σήμερα</span></div>' +
			'<div class="sig-tlrow__last">' + (m.online ? 'online' : (m.last ? esc(timeAgo(m.last)) : '—')) + '</div>' +
		'</div>';
	}).join('');

	return '<header class="sig-cuhead"><div><h2>Ομάδα τώρα</h2><p>Ανανεώνεται μόνο του κάθε 30″</p></div>' +
			'<span class="sig-tlhead__r"><span class="sig-tllive"><i></i>' + online + ' online' + (d.ts ? ' · ' + esc(d.ts) : '') + '</span>' +
			(can('ecrm_manage_team') ? '<button type="button" class="sig-tlnew__open" data-tlnew-open aria-expanded="false">' + I_PLUS + 'Νέο μέλος</button>' : '') +
			'</span></header>' +
		'<div data-tlnew-slot></div>' +
		'<div class="sig-tlhero">' +
			'<div class="sig-tlday"><small>ΣΗΜΕΡΑ</small><div class="sig-tlday__big">' + (t.today || 0) + '</div>' +
				'<p>' + sigPlural(t.today || 0, 'αίτηση', 'αιτήσεις') + ' από την ομάδα · ' + online + ' από ' + members.length + ' online</p>' +
				'<div class="sig-tlday__row">' +
					'<div><b>' + (t.month || 0) + '</b><span>τον μήνα</span></div>' +
					'<div><b>' + (t.presale || 0) + '</b><span>καταχώρηση</span></div>' +
					'<div><b>' + (t.finalisation || 0) + '</b><span>οριστικοποίηση</span></div>' +
					'<div><b>' + (t.active || 0) + '</b><span>ενεργές</span></div>' +
				'</div></div>' +
			'<div class="sig-tlhelp"><h3>Θέλουν προσοχή</h3>' + needsHTML + '</div>' +
		'</div>' +
		(members.length
			? '<div class="sig-tlboard"><div class="sig-tlboard__key" aria-hidden="true"><span class="is-today">νέες σήμερα</span><span class="is-month">μήνας</span></div>' + rows + '</div>'
			: '<div class="sig-tempty"><b>Δεν υπάρχουν μέλη ομάδας.</b></div>');
}

/* (497) Η γραμμή μέλους ανοίγει την καρτέλα του: εκεί αλλάζουν οι πάροχοι. */
function wireRows(view) {
	view.querySelectorAll('.sig-tlrow[data-member]').forEach(function (row) {
		row.addEventListener('click', function () { openPartner(row.getAttribute('data-member')); });
		row.addEventListener('keydown', function (ev) {
			if ((ev.key === 'Enter' || ev.key === ' ') && ev.target === row) { ev.preventDefault(); openPartner(row.getAttribute('data-member')); }
		});
	});
}

function renderTeamLive(view, d) {
	if (isSignature()) { view.innerHTML = sigTeamLiveHTML(d); wireNewMember(view); wireRows(view); return; }
	var t = d.totals || {};
	var stat = function (label, val, cls) {
		return '<div class="ecrm-tlstat ' + (cls || '') + '"><div class="ecrm-tlstat__n">' + val + '</div><div class="ecrm-tlstat__l">' + label + '</div></div>';
	};
	var cards = '<div class="ecrm-tlstats">' +
		stat('Online τώρα', (t.online || 0), 'is-online') +
		stat('Σήμερα', (t.today || 0)) +
		stat('Αυτόν τον μήνα', (t.month || 0)) +
		stat('Καταχώρηση', (t.presale || 0)) + // (354) Presale + Καταχώρηση
		stat('Οριστικοποίηση', (t.finalisation || 0)) +
		stat('Ενεργές', (t.active || 0)) +
	'</div>';

	var rows = (d.members || []).map(function (m) {
		var dot = m.online ? '<span class="ecrm-tldot is-on" title="Ενεργός τελευταίο 30λεπτο"></span>' : '<span class="ecrm-tldot" title="Ανενεργός"></span>';
		var last = m.last ? timeAgo(m.last) : '—';
		return '<tr>' +
			'<td>' + dot + '<strong>' + esc(m.name) + '</strong>' + (m.is_self ? ' <span class="ecrm-muted">(εσύ)</span>' : '') + '<div class="ecrm-muted ecrm-tlrole">' + esc(m.role) + '</div></td>' +
			'<td class="ecrm-tlnum">' + m.today + '</td>' +
			'<td class="ecrm-tlnum ecrm-col-sec">' + m.month + '</td>' +
			'<td class="ecrm-tlnum">' + (m.presale ? '<span class="ecrm-pillwarn">' + m.presale + '</span>' : '0') + '</td>' +
			'<td class="ecrm-tlnum ecrm-col-sec">' + m.finalisation + '</td>' +
			'<td class="ecrm-tlnum">' + (m.open_tasks ? '<span class="ecrm-pillwarn">' + m.open_tasks + '</span>' : '0') + '</td>' +
			'<td class="ecrm-muted ecrm-col-sec">' + last + '</td>' +
			'</tr>';
	}).join('');
	if (!(d.members || []).length) rows = '<tr><td colspan="7" class="ecrm-empty">Δεν υπάρχουν μέλη ομάδας.</td></tr>';

	view.innerHTML =
		'<header class="ecrm-head ecrm-head--row"><div><div class="ecrm-eyebrow">Πραγματικός χρόνος</div><h2 class="ecrm-title">Ομάδα Live</h2>' +
		'<p class="ecrm-sub">Δραστηριότητα ομάδας · αυτόματη ανανέωση κάθε 30″</p></div>' +
		'<span class="ecrm-live"><span class="ecrm-live__dot"></span> ' + esc(d.ts || '') + '</span></header>' +
		cards +
		'<div class="ecrm-card"><div class="ecrm-tablewrap"><table class="ecrm-table"><thead><tr>' +
		'<th>Μέλος</th><th>Σήμερα</th><th class="ecrm-col-sec">Μήνας</th><th>Καταχώρηση</th><th class="ecrm-col-sec">Οριστ/ση</th><th>Εργασίες</th><th class="ecrm-col-sec">Τελ. δραστηριότητα</th>' +
		'</tr></thead><tbody>' + rows + '</tbody></table></div></div>';
}

// ---------------------------------------------------------------------
// (479) «Νέο μέλος» από την «Ομάδα τώρα»: Συνεργάτης ή Πωλητής, με
// «Κάτω από» και επωνυμία για τον διαχειριστή. Ίδιο POST /team με τις
// οθόνες «Η ομάδα μου» και «Συνεργάτες»· ίδιοι κανόνες στον server.
// ---------------------------------------------------------------------

/* Σταθερά εικονίδια (όχι κείμενο χρήστη). */
var I_PLUS = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>';
var I_INFO = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>';
var I_CLOSE = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
var I_EYE = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
var I_SPARK = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5L18 18M6 18l2.5-2.5M15.5 8.5L18 6"/></svg>';
var I_COPY = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/></svg>';

/* (480) Ισχυρός κωδικός 14 χαρακτήρων, χωρίς χαρακτήρες που μπερδεύονται
 * (0/O, 1/l/I) όταν τον υπαγορεύει κανείς. Από τον browser (crypto), όχι Math.random. */
function suggestPassword() {
	var set = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%*?';
	var bytes = new Uint32Array(14);
	window.crypto.getRandomValues(bytes);
	var out = '';
	for (var i = 0; i < bytes.length; i++) { out += set.charAt(bytes[i] % set.length); }
	return out;
}

function newMemberHTML(team, prov) {
	var managers = (team && team.managers) || [];
	var isAdmin = !!(team && team.can_company);
	var providers = (prov && prov.providers) || [];
	var chips = providers.map(function (p) {
		return '<button type="button" class="ecrm-pchip sig-pv is-on" data-pchip="' + parseInt(p.id, 10) + '" aria-pressed="true">' +
			providerMark(p.name, p.logo) + '<span>' + esc(p.name) + '</span><i class="sig-sw" aria-hidden="true"></i></button>';
	}).join('');
	return '<section class="ecrm-card sig-tlnew" data-tlnew>' +
		'<div class="sig-tlnew__top"><div><h3>Νέο μέλος</h3><p data-tlnew-sub>Θα του σταλεί email για να ορίσει κωδικό.</p></div>' +
			'<button type="button" class="sig-tlnew__x" data-tlnew-close aria-label="Κλείσιμο">' + I_CLOSE + '</button></div>' +
		'<div class="sig-tlnew__role" role="radiogroup" aria-label="Ρόλος">' +
			'<button type="button" class="is-on" role="radio" aria-checked="true" data-tlnew-role="ecrm_partner"><b>Συνεργάτης</b><small>Έχει δική του ομάδα</small></button>' +
			'<button type="button" role="radio" aria-checked="false" data-tlnew-role="ecrm_seller"><b>Πωλητής</b><small>Κάνει αιτήσεις</small></button>' +
		'</div>' +
		'<div class="sig-tlnew__grid">' +
			'<label><span class="sig-edit__l">Ονοματεπώνυμο</span><input class="sig-edit__in" data-tlnew-f="name" autocomplete="off"></label>' +
			'<label><span class="sig-edit__l">Email</span><input class="sig-edit__in" type="email" data-tlnew-f="email" autocomplete="off"></label>' +
			(isAdmin ? '<label><span class="sig-edit__l">Επωνυμία <small>(προαιρετικό)</small></span><input class="sig-edit__in" data-tlnew-f="company" maxlength="120" placeholder="π.χ. ΑΦΟΙ ΠΑΠΑΔΟΠΟΥΛΟΥ ΟΕ"></label>' : '') +
			(isAdmin ? '<label><span class="sig-edit__l">Κάτω από</span><select class="sig-edit__in" data-tlnew-f="manager_id"><option value="">Εμένα (Διαχειριστής)</option>' +
				managers.map(function (m) { return '<option value="' + parseInt(m.id, 10) + '">' + esc(m.name) + ' (Συνεργάτης)</option>'; }).join('') +
				'</select></label>' : '') +
			'<label class="sig-tlnew__pw"><span class="sig-edit__l">Κωδικός <small>(προαιρετικό)</small></span>' +
				'<span class="sig-tlnew__pwrow"><input class="sig-edit__in" type="password" data-tlnew-f="password" autocomplete="new-password" placeholder="Κενό = email με σύνδεσμο">' +
				'<button type="button" class="sig-tlnew__ic" data-tlnew-eye aria-label="Εμφάνιση κωδικού" aria-pressed="false">' + I_EYE + '</button>' +
				'<button type="button" class="sig-tlnew__sug" data-tlnew-suggest>' + I_SPARK + 'Πρόταση</button></span></label>' +
		'</div>' +
		(providers.length
			? '<div class="sig-provs__top sig-tlnew__ph"><span class="sig-edit__l">Πάροχοι που θα βλέπει · <b data-tlnew-count>' + providers.length + ' από ' + providers.length + '</b></span>' +
				'<span class="sig-seg"><button type="button" data-tlnew-all>Όλοι</button><button type="button" data-tlnew-none>Κανένας</button></span></div>' +
				'<div class="sig-provs__grid sig-tlnew__provs">' + chips + '</div>'
			: '') +
		'<p class="sig-edit__note">' + I_INFO + '<span data-tlnew-hint>Ο συνεργάτης βλέπει μόνο όσους παρόχους έχει κι αυτός από πάνω του.</span></p>' +
		'<p class="sig-edit__note" data-tlnew-pwnote hidden>' + I_INFO + '<span>Με κωδικό δεν στέλνεται email· τον δίνετε εσείς στο μέλος. Τουλάχιστον 10 χαρακτήρες.</span></p>' +
		'<div class="ecrm-ai-status" data-tlnew-msg></div>' +
		'<div class="sig-edit__acts"><button type="button" class="sig-edit__no" data-tlnew-close>Άκυρο</button>' +
			'<button type="button" class="sig-edit__ok" data-tlnew-save>Δημιουργία συνεργάτη</button></div>' +
	'</section>';
}

function wireNewMember(view) {
	var open = view.querySelector('[data-tlnew-open]');
	var slot = view.querySelector('[data-tlnew-slot]');
	if (!open || !slot) return;

	var close = function () {
		slot.innerHTML = '';
		teamLiveFormOpen = false;
		open.setAttribute('aria-expanded', 'false');
		open.classList.remove('is-on');
	};

	open.addEventListener('click', function () {
		if (teamLiveFormOpen) { close(); return; }
		teamLiveFormOpen = true;
		open.setAttribute('aria-expanded', 'true');
		open.classList.add('is-on');
		slot.innerHTML = '<section class="ecrm-card sig-tlnew"><p class="sig-edit__note">Φόρτωση…</p></section>';
		Promise.all([
			fetch(api('/team'), { headers: H() }).then(function (r) { return r.json(); }).catch(function () { return null; }),
			fetch(api('/team/providers'), { headers: H() }).then(function (r) { return r.json(); }).catch(function () { return null; }),
		]).then(function (res) {
			if (!teamLiveFormOpen) return;
			slot.innerHTML = newMemberHTML(res[0], res[1]);
			wireForm(slot, close);
			var first = slot.querySelector('[data-tlnew-f="name"]');
			if (first) first.focus();
		});
	});
}

function wireForm(card, close) {
	var role = 'ecrm_partner';
	var save = card.querySelector('[data-tlnew-save]');
	var hint = card.querySelector('[data-tlnew-hint]');
	var chips = Array.prototype.slice.call(card.querySelectorAll('[data-pchip]'));
	var count = card.querySelector('[data-tlnew-count]');
	var refresh = function () {
		chips.forEach(function (c) { c.setAttribute('aria-pressed', c.classList.contains('is-on') ? 'true' : 'false'); });
		if (count) count.textContent = chips.filter(function (c) { return c.classList.contains('is-on'); }).length + ' από ' + chips.length;
	};

	card.querySelectorAll('[data-tlnew-close]').forEach(function (b) { b.addEventListener('click', close); });
	card.querySelectorAll('[data-tlnew-role]').forEach(function (b) {
		b.addEventListener('click', function () {
			role = b.getAttribute('data-tlnew-role');
			card.querySelectorAll('[data-tlnew-role]').forEach(function (x) {
				x.classList.toggle('is-on', x === b);
				x.setAttribute('aria-checked', x === b ? 'true' : 'false');
			});
			save.textContent = role === 'ecrm_partner' ? 'Δημιουργία συνεργάτη' : 'Δημιουργία πωλητή';
			hint.textContent = role === 'ecrm_partner'
				? 'Ο συνεργάτης βλέπει μόνο όσους παρόχους έχει κι αυτός από πάνω του.'
				: 'Ο πωλητής βλέπει μόνο όσους παρόχους έχει κι ο συνεργάτης του.';
		});
	});
	chips.forEach(function (c) { c.addEventListener('click', function () { c.classList.toggle('is-on'); refresh(); }); });

	// (480) Κωδικός: εμφάνιση, πρόταση, και η σημείωση «χωρίς email».
	var pw = card.querySelector('[data-tlnew-f="password"]');
	var eye = card.querySelector('[data-tlnew-eye]');
	var pwNote = card.querySelector('[data-tlnew-pwnote]');
	var sub = card.querySelector('[data-tlnew-sub]');
	var syncPw = function () {
		pwNote.hidden = pw.value === '';
		sub.textContent = pw.value === '' ? 'Θα του σταλεί email για να ορίσει κωδικό.' : 'Με τον κωδικό που ορίζετε· χωρίς email.';
	};
	pw.addEventListener('input', syncPw);
	eye.addEventListener('click', function () {
		var show = pw.type === 'password';
		pw.type = show ? 'text' : 'password';
		eye.setAttribute('aria-pressed', show ? 'true' : 'false');
		eye.classList.toggle('is-on', show);
	});
	card.querySelector('[data-tlnew-suggest]').addEventListener('click', function () {
		pw.value = suggestPassword();
		pw.type = 'text';
		eye.setAttribute('aria-pressed', 'true');
		eye.classList.add('is-on');
		syncPw();
	});
	var all = card.querySelector('[data-tlnew-all]');
	var none = card.querySelector('[data-tlnew-none]');
	if (all) all.addEventListener('click', function () { chips.forEach(function (c) { c.classList.add('is-on'); }); refresh(); });
	if (none) none.addEventListener('click', function () { chips.forEach(function (c) { c.classList.remove('is-on'); }); refresh(); });

	save.addEventListener('click', function () {
		var get = function (f) { var el = card.querySelector('[data-tlnew-f="' + f + '"]'); return el ? el.value.trim() : ''; };
		var out = card.querySelector('[data-tlnew-msg]');
		var payload = { name: get('name'), email: get('email'), role: role };
		if (get('company')) payload.company = get('company');
		if (get('manager_id')) payload.manager_id = parseInt(get('manager_id'), 10);
		var chosen = pw.value;
		if (chosen !== '') payload.password = chosen;
		if (!payload.name || !payload.email) { banner(out, 'Συμπλήρωσε όνομα και email.', false); return; }
		if (chips.length) {
			payload.provider_ids = checkedProviderIds(card);
			if (!payload.provider_ids.length) { banner(out, 'Διάλεξε τουλάχιστον έναν πάροχο.', false); return; }
		}
		var label = save.textContent;
		save.disabled = true; save.textContent = 'Δημιουργία…';
		postJson(api('/team'), payload)
			.then(function (res) {
				var d = res.d;
				if (!d || !d.ok) { banner(out, failureText(res), false); return; }
				if (d.password_set) { showCredentials(card, payload.name, d.username, chosen, close); return; }
				toast(d.invited
					? 'Δημιουργήθηκε ο/η ' + payload.name + '. Στάλθηκε email πρόσκλησης.'
					: 'Δημιουργήθηκε ο λογαριασμός ' + d.username + ', αλλά το email ΔΕΝ στάλθηκε: πείτε του να πατήσει «Ξέχασα τον κωδικό».', !!d.invited);
				close();
				loadTeamLive();
			})
			.catch(function () { banner(out, 'Σφάλμα δικτύου -- δεν έφτασε στον server. Ξαναδοκίμασε.', false); })
			.finally(function () { save.disabled = false; save.textContent = label; });
	});
}

/* (480) Με δικό του κωδικό: η κάρτα δείχνει username και κωδικό με αντιγραφή,
 * ώστε να τα δώσετε στο μέλος. Ο κωδικός δεν ξαναφαίνεται πουθενά μετά. */
function showCredentials(card, name, username, password, close) {
	card.innerHTML = '<section class="ecrm-card sig-tlnew">' +
		'<div class="sig-tlnew__top"><div><h3>Ο λογαριασμός είναι έτοιμος</h3><p>' + esc(name) + ' · δώστε του τα στοιχεία σύνδεσης. Δεν στάλθηκε email.</p></div></div>' +
		'<div class="sig-tlnew__creds">' +
			'<div><small>Username</small><b data-cred>' + esc(username) + '</b><button type="button" class="sig-tlnew__ic" data-copy aria-label="Αντιγραφή username">' + I_COPY + '</button></div>' +
			'<div><small>Κωδικός</small><b data-cred>' + esc(password) + '</b><button type="button" class="sig-tlnew__ic" data-copy aria-label="Αντιγραφή κωδικού">' + I_COPY + '</button></div>' +
		'</div>' +
		'<p class="sig-edit__note">' + I_INFO + '<span>Ο κωδικός δεν αποθηκεύεται πουθενά ορατός· αν χαθεί, ο ίδιος πατά «Ξέχασα τον κωδικό».</span></p>' +
		'<div class="sig-edit__acts"><button type="button" class="sig-edit__ok" data-tlnew-done>Τέλος</button></div></section>';
	card.querySelectorAll('[data-copy]').forEach(function (b) {
		b.addEventListener('click', function () {
			var text = b.parentNode.querySelector('[data-cred]').textContent;
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text).then(function () { toast('Αντιγράφηκε.'); }, function () { toast('Δεν αντιγράφηκε· επιλέξτε το με το χέρι.', false); });
			} else {
				toast('Δεν αντιγράφηκε· επιλέξτε το με το χέρι.', false);
			}
		});
	});
	card.querySelector('[data-tlnew-done]').addEventListener('click', function () { close(); loadTeamLive(); });
}

