/* Energy CRM — Εκκρεμότητες: οι αιτήσεις που κάθονται ανοιχτές πολύ καιρό.
 *
 * Μία κλήση, ένας πίνακας, και ο κοινός διακόπτης «Δικά μου / Ομάδας». Ο
 * διακόπτης είναι ο ΙΔΙΟΣ με της λίστας συμβάσεων — δες @energy-crm/scope.
 *
 * (357) Στη νέα εμφάνιση «Signature»: μεγάλος τίτλος και γραμμές-κάρτες
 * (sigPendingHTML). Ίδια data-*, ίδια καλωδίωση. */

import { api, esc, fetch, H, toast, viewEl } from '@energy-crm/util';
import { initials, tint } from '@energy-crm/format';
import { openDetail } from '@energy-crm/navigate';
import { scope, setScope } from '@energy-crm/scope';
import { statusBadgeHTML, wireStatusMenus } from '@energy-crm/status-menu';

export function loadPending() {
	var view = viewEl('pending');
	fetch(api('/notifications') + '?scope=' + scope(), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (d) { if (!d || !d.ok) { view.innerHTML = '<div class="ecrm-card"><div class="ecrm-empty">Σφάλμα.</div></div>'; return; } renderPending(view, d); })
		.catch(function () { view.innerHTML = '<div class="ecrm-card"><div class="ecrm-empty">Σφάλμα φόρτωσης.</div></div>'; });
}

function renderPending(view, d) {
	var rows = d.rows || [];
	var statuses = (window.ECRM && ECRM.statuses) || {};
	var body = rows.map(function (r) {
		return '<tr class="ecrm-rowlink" data-id="' + r.id + '">' +
			'<td><span class="ecrm-cell-cust"><span class="ecrm-cell-mark ecrm-cell-mark--cust" style="--h:' + tint(r.customer) + '">' + esc(initials(r.customer)) + '</span><span>' + esc(r.customer) + '</span></span></td>' +
			'<td class="ecrm-col-sec"><span class="ecrm-code">' + esc(r.code || '') + '</span></td>' +
			'<td>' + statusBadgeHTML(r, r.status_label || statuses[r.status] || r.status) + '</td>' +
			'<td><span class="ecrm-agepill' + (r.stale ? ' is-stale' : '') + '">' + r.age_days + ' ημέρες</span></td>' +
			'</tr>';
	}).join('');
	var table = rows.length
		? '<div class="ecrm-tablewrap"><table class="ecrm-table"><thead><tr><th>Πελάτης</th><th class="ecrm-col-sec">Κωδικός</th><th>Κατάσταση</th><th>Ανοιχτή για</th></tr></thead><tbody>' + body + '</tbody></table></div>'
		: '<div class="ecrm-emptybox ecrm-emptybox--big"><span class="ecrm-emptybox__ico">✓</span><div class="ecrm-emptybox__txt">Καμία εκκρεμότητα — όλα εντάξει!</div></div>';

	if (isSignature()) {
		pend = { d: d, statuses: statuses };
		view.innerHTML = sigPendingHTML(d, rows, statuses);
		wireSigPending(view);
	} else view.innerHTML =
		'<header class="ecrm-head ecrm-head--row"><div class="ecrm-titlewrap"><span class="ecrm-pageicon">' +
		'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v5"/><circle cx="12" cy="16.5" r=".6"/><path d="M10.3 3.8 2.6 17.5A2 2 0 0 0 4.3 20.5h15.4a2 2 0 0 0 1.7-3L13.7 3.8a2 2 0 0 0-3.4 0z"/></svg></span>' +
		'<div><h2 class="ecrm-title">Εκκρεμότητες</h2><p class="ecrm-sub">' + (d.count || 0) + ' ανοιχτές · ' + (d.stale || 0) + ' πάνω από ' + d.threshold + ' ημέρες</p></div></div>' +
		'<div class="ecrm-scope"><button type="button" class="ecrm-scope__b' + (scope()==="own"?" is-on":"") + '" data-pscope="own">Δικά μου</button><button type="button" class="ecrm-scope__b' + (scope()==="team"?" is-on":"") + '" data-pscope="team">Ομάδας</button></div></header>' +
		'<div class="ecrm-card">' + table + '</div>';

	view.querySelectorAll('.ecrm-rowlink').forEach(function (tr) {
		tr.addEventListener('click', function (e) {
			// (517) Η σημείωση γράφεται πάνω στη γραμμή: δεν ανοίγει την αίτηση.
			if (e.target.closest && e.target.closest('[data-pnote]')) return;
			openDetail(this.getAttribute('data-id'));
		});
	});
	view.querySelectorAll('[data-pscope]').forEach(function (b) { b.addEventListener('click', function () { setScope(this.getAttribute('data-pscope')); loadPending(); }); });

	// (390) Αλλαγή κατάστασης από το σήμα, με το μενού της λίστας (384).
	var byId = {};
	rows.forEach(function (r) { byId[String(r.id)] = r; });
	wireStatusMenus(view, {
		rows: byId,
		statuses: statuses,
		open: function (id) { openDetail(id); },
		changed: function () { loadPending(); },
	});
}

// ---------------------------------------------------------------------
// (357) «Signature»: Εκκρεμότητες
// ---------------------------------------------------------------------

function isSignature() {
	var app = document.getElementById('ecrm-app');
	return !!app && app.getAttribute('data-ui') === 'signature';
}

/* (517) Γεωργία μέσω ιδιοκτήτη 18/12/2026: στις Εκκρεμότητες ομάδα,
 * συνεργάτης, προμήθεια και οι «Παρατηρήσεις Back office». Εγκρίθηκε το
 * mockup v3: φίλτρο ανά ομάδα, σύνολο προμήθειας, ταξινόμηση, και η σημείωση
 * γράφεται πάνω στη γραμμή, χωρίς να ανοίξει η αίτηση. */
var pend = null;
var pendTeam = '';
var pendSort = 'age';

var PEND_SORTS = [['age', 'Παλαιότερες'], ['money', 'Προμήθεια'], ['nonote', 'Χωρίς σημείωση']];

function euro(n) {
	return Number(n || 0).toLocaleString('el-GR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
}

function teamOf(r) { return r.group || 'Χωρίς ομάδα'; }

function sigPendingHTML(d, rows, statuses) {
	var sub = (d.count || 0) + ' ανοιχτές' + (d.stale ? ', ' + d.stale + ' πάνω από ' + d.threshold + ' ημέρες' : '');

	return '<header class="sig-cuhead"><div><h2>Εκκρεμότητες</h2><p>' + esc(sub) + '</p></div>' +
		'<div class="ecrm-scope"><button type="button" class="ecrm-scope__b' + (scope() === 'own' ? ' is-on' : '') + '" data-pscope="own">Δικά μου</button>' +
		'<button type="button" class="ecrm-scope__b' + (scope() === 'team' ? ' is-on' : '') + '" data-pscope="team">Ομάδας</button></div></header>' +
		(rows.length
			? '<div class="sig-pend" data-pend>' + pendBodyHTML() + '</div>'
			: '<div class="sig-tempty"><b>Καμία εκκρεμότητα.</b><span>Όλα εντάξει.</span></div>');
}

function pendBodyHTML() {
	var d = pend.d, rows = d.rows || [], money = !!d.show_money;
	var teams = {};
	rows.forEach(function (r) { var t = teamOf(r); teams[t] = (teams[t] || 0) + 1; });
	var names = Object.keys(teams).sort(function (a, b) { return a.localeCompare(b, 'el'); });
	if (pendTeam && !teams[pendTeam]) pendTeam = '';

	var shown = rows.filter(function (r) { return !pendTeam || teamOf(r) === pendTeam; });
	if (pendSort === 'money') shown = shown.slice().sort(function (a, b) { return (b.commission || 0) - (a.commission || 0); });
	if (pendSort === 'nonote') shown = shown.filter(function (r) { return !r.bo_remark; });
	var total = shown.reduce(function (s, r) { return s + (Number(r.commission) || 0); }, 0);

	var chips = '<button type="button" class="sig-pend__chip' + (pendTeam ? '' : ' is-on') + '" data-pteam="">Όλες <em>' + rows.length + '</em></button>' +
		(names.length > 1 ? names.map(function (t) {
			return '<button type="button" class="sig-pend__chip' + (pendTeam === t ? ' is-on' : '') + '" data-pteam="' + esc(t) + '">' +
				'<i style="--h:' + tint(t) + '"></i>' + esc(t) + ' <em>' + teams[t] + '</em></button>';
		}).join('') : '');
	var sorts = PEND_SORTS.filter(function (o) { return money || o[0] !== 'money'; }).map(function (o) {
		return '<button type="button" class="' + (pendSort === o[0] ? 'is-on' : '') + '" data-psort="' + o[0] + '">' + esc(o[1]) + '</button>';
	}).join('');

	var bar = '<div class="sig-pend__bar">' + chips + '<span class="sig-pend__sp"></span>' +
		(money ? '<span class="sig-pend__tot"><b>' + esc(euro(total)) + '</b><small>ΠΡΟΜΗΘΕΙΑ ΣΕ ΑΝΑΜΟΝΗ</small></span>' : '') +
		'<span class="sig-pend__seg" role="group" aria-label="Ταξινόμηση">' + sorts + '</span></div>';

	var list = shown.length
		? '<ul class="sig-rows">' + shown.map(function (r) { return pendRowHTML(r, money, !!d.can_backoffice); }).join('') + '</ul>'
		: '<div class="sig-tempty"><b>Καμία εδώ.</b><span>Όλες έχουν σημείωση Back office.</span></div>';

	return bar + list;
}

function pendRowHTML(r, money, canWrite) {
	var statuses = pend.statuses;
	var note = r.bo_remark
		? '<span class="sig-pend__note" data-pnote' + (canWrite ? ' data-pnote-edit="' + esc(String(r.id)) + '" role="button" tabindex="0" title="Αλλαγή σημείωσης"' : '') + '>' +
			'<em>✎ BO</em>' + esc(r.bo_remark.text) + '</span>'
		: (canWrite ? '<button type="button" class="sig-pend__add" data-pnote data-pnote-edit="' + esc(String(r.id)) + '">+ Σημείωση Back office</button>' : '');
	var partner = r.partner
		? '<span class="sig-pend__pt"><i style="--h:' + tint(r.partner) + '">' + esc(initials(r.partner)) + '</i><span>' + esc(r.partner) +
			'<small>' + esc(r.group || '') + '</small></span></span>'
		: '<span class="sig-pend__pt"></span>';

	return '<li class="sig-row ecrm-rowlink" data-id="' + esc(String(r.id)) + '">' +
		'<span class="sig-row__av" style="--h:' + tint(r.customer) + '">' + esc(initials(r.customer)) + '</span>' +
		'<span class="sig-row__who sig-pend__who"><b>' + esc(r.customer || '—') + '</b><small>' + esc(r.code ? '#' + r.code : '') + '</small>' +
			'<span class="sig-pend__nw">' + note + '</span></span>' +
		partner +
		(money ? '<span class="sig-pend__money">' + (r.commission == null ? '' : esc(euro(r.commission))) + '</span>' : '') +
		statusBadgeHTML(r, r.status_label || statuses[r.status] || r.status) +
		'<span class="sig-age' + (r.stale ? ' is-warn' : '') + '">' + esc(String(r.age_days)) + (Number(r.age_days) === 1 ? ' ημέρα' : ' ημέρες') + '</span>' +
	'</li>';
}

function redrawPend(view) {
	var box = view.querySelector('[data-pend]');
	if (!box) return;
	box.innerHTML = pendBodyHTML();
	wireSigPending(view);
	var byId = {};
	(pend.d.rows || []).forEach(function (r) { byId[String(r.id)] = r; });
	box.querySelectorAll('.ecrm-rowlink').forEach(function (li) {
		li.addEventListener('click', function (e) {
			if (e.target.closest && e.target.closest('[data-pnote], [data-stmenu]')) return;
			openDetail(this.getAttribute('data-id'));
		});
	});
	wireStatusMenus(box, { rows: byId, statuses: pend.statuses, open: function (id) { openDetail(id); }, changed: function () { loadPending(); } });
}

function wireSigPending(view) {
	view.querySelectorAll('[data-pteam]').forEach(function (b) {
		b.addEventListener('click', function () { pendTeam = b.getAttribute('data-pteam'); redrawPend(view); });
	});
	view.querySelectorAll('[data-psort]').forEach(function (b) {
		b.addEventListener('click', function () { pendSort = b.getAttribute('data-psort'); redrawPend(view); });
	});
	view.querySelectorAll('[data-pnote-edit]').forEach(function (el) {
		function open(e) {
			e.stopPropagation();
			openInlineNote(view, el, el.getAttribute('data-pnote-edit'));
		}
		el.addEventListener('click', open);
		el.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(e); } });
	});
}

function openInlineNote(view, el, id) {
	var row = (pend.d.rows || []).filter(function (r) { return String(r.id) === String(id); })[0];
	var wrap = document.createElement('span');
	wrap.className = 'sig-pend__in';
	wrap.setAttribute('data-pnote', '');
	wrap.innerHTML = '<input type="text" maxlength="1000" placeholder="Τι λείπει ή τι έγινε…" aria-label="Παρατήρηση Back office">' +
		'<button type="button">Αποθήκευση</button>';
	el.replaceWith(wrap);
	var input = wrap.querySelector('input'), btn = wrap.querySelector('button');
	input.value = row && row.bo_remark ? row.bo_remark.text : '';
	input.focus();
	input.addEventListener('click', function (e) { e.stopPropagation(); });
	input.addEventListener('keydown', function (e) {
		if (e.key === 'Enter') { e.preventDefault(); btn.click(); }
		if (e.key === 'Escape') { redrawPend(view); }
	});
	btn.addEventListener('click', function (e) {
		e.stopPropagation();
		var text = input.value.trim();
		if (!text) { input.focus(); return; }
		btn.disabled = true;
		fetch(api('/contracts/' + id + '/remarks'), {
			method: 'POST',
			headers: Object.assign({ 'Content-Type': 'application/json' }, H()),
			body: JSON.stringify({ kind: 'backoffice', text: text }),
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (!res || !res.ok) { btn.disabled = false; toast((res && res.error) || 'Αποτυχία.', false); return; }
				if (row) row.bo_remark = res.remarks && res.remarks.backoffice ? res.remarks.backoffice : { text: text };
				redrawPend(view);
				toast('Η παρατήρηση αποθηκεύτηκε.');
			})
			.catch(function () { btn.disabled = false; toast('Σφάλμα δικτύου.', false); });
	});
}
