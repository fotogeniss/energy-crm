/* Energy CRM — (495) Ομάδες Supervisor. Μόνο ο διαχειριστής.
 *
 * Κάθε ομάδα: όνομα, περιγραφή, Supervisor, μέλη. Ο Supervisor βλέπει μόνο τα
 * μέλη των ομάδων του (WordPressScopeResolver)· εδώ γράφεται μόνο η λίστα.
 * Ένα μέλος ανήκει σε μία ομάδα: η προσθήκη από άλλη ομάδα γράφει
 * «Μεταφορά από …» πάνω στο κουμπί, ώστε να φαίνεται πριν πατηθεί.
 * Μακέτα «Ομάδες Supervisor», εγκρίθηκε 15/12/2026. */

import { api, esc, fetch, H, postJson, toast, viewEl } from '@energy-crm/util';
import { initials, tint } from '@energy-crm/format';
import { openDialog } from '@energy-crm/dialog';

var data = null;

export function loadGroups() {
	var view = viewEl('groups');
	if (!view) return;
	fetch(api('/groups'), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (d) {
			if (!d || !d.ok) { view.innerHTML = '<div class="ecrm-card"><div class="ecrm-empty">' + esc((d && d.error) || 'Σφάλμα.') + '</div></div>'; return; }
			data = d;
			renderList(view);
		})
		.catch(function () { view.innerHTML = '<div class="ecrm-card"><div class="ecrm-empty">Σφάλμα δικτύου.</div></div>'; });
}

function avatar(name) {
	return '<span class="sig-av sig-grp__av" style="--h:' + tint(name || '') + '">' + esc(initials(name || '')) + '</span>';
}

function renderList(view) {
	var cards = data.groups.map(function (g) {
		var sups = g.supervisors.length
			? g.supervisors.map(function (s) { return avatar(s.name) + '<b>' + esc(s.name) + '</b>'; }).join(' ')
			: '<em>Χωρίς Supervisor</em>';
		return '<button type="button" class="ecrm-card sig-grp__card" data-grp-open="' + g.id + '">' +
			'<span class="sig-grp__head"><span class="sig-grp__ic">' + esc(initials(g.name)) + '</span>' +
			'<span><b>' + esc(g.name) + '</b><small>' + esc(g.note || '') + '</small></span></span>' +
			'<span class="sig-grp__stats">' +
				'<span><b>' + esc(String(g.members.length)) + '</b>μέλη</span>' +
				'<span><b>' + esc(String(g.month)) + '</b>αιτήσεις μήνα</span>' +
				'<span><b>' + esc(String(g.active)) + '</b>ενεργές</span>' +
			'</span>' +
			'<span class="sig-grp__sup">Supervisor: ' + sups + '</span>' +
		'</button>';
	}).join('');

	view.innerHTML =
		'<div class="sig-grp">' +
			'<div class="sig-grp__top"><h2>Ομάδες</h2><button type="button" class="ecrm-btn ecrm-btn--primary" data-grp-open="0">+ Νέα ομάδα</button></div>' +
			'<p class="sig-grp__lead">Κάθε Supervisor βλέπει μόνο τα μέλη των ομάδων του. Οι ομάδες δεν αλλάζουν το δίκτυο ούτε τις προμήθειες.</p>' +
			'<div class="sig-grp__grid">' + cards +
				'<button type="button" class="sig-grp__new" data-grp-open="0"><span>＋</span><b>Νέα ομάδα</b>Όνομα, Supervisor και μέλη</button>' +
			'</div>' +
		'</div>';

	view.querySelectorAll('[data-grp-open]').forEach(function (b) {
		b.addEventListener('click', function () { renderEdit(view, parseInt(b.getAttribute('data-grp-open'), 10)); });
	});
}

function groupName(id) {
	for (var i = 0; i < data.groups.length; i++) { if (data.groups[i].id === id) return data.groups[i].name; }
	return '';
}

function renderEdit(view, id) {
	var g = null;
	data.groups.forEach(function (x) { if (x.id === id) g = x; });
	var state = {
		name: g ? g.name : '',
		note: g ? g.note : '',
		supervisors: g ? g.supervisors.map(function (s) { return s.id; }) : [],
		members: g ? g.members.map(function (m) { return m.id; }) : [],
		q: '',
	};
	var people = {};
	data.people.forEach(function (p) { people[p.id] = p; });
	var supNames = {};
	data.supervisors.forEach(function (s) { supNames[s.id] = s.name; });

	function draw() {
		var supChips = state.supervisors.map(function (sid) {
			return '<span class="sig-grp__chip">' + avatar(supNames[sid] || '') + esc(supNames[sid] || ('#' + sid)) +
				'<button type="button" aria-label="Αφαίρεση" data-grp-supx="' + sid + '">✕</button></span>';
		}).join('');
		var supOptions = data.supervisors.filter(function (s) { return state.supervisors.indexOf(s.id) < 0; }).map(function (s) {
			return '<option value="' + s.id + '">' + esc(s.name) + '</option>';
		}).join('');
		var supPick = supOptions
			? '<select class="ecrm-input sig-grp__sel" data-grp-supadd aria-label="Προσθήκη Supervisor"><option value="">+ Προσθήκη Supervisor…</option>' + supOptions + '</select>'
			: (data.supervisors.length ? '' : '<p class="sig-grp__hint">Δεν υπάρχει χρήστης με ρόλο «Supervisor». Ορίστε τον ρόλο από την καρτέλα του μέλους.</p>');

		var rows = state.members.map(function (mid) {
			var p = people[mid] || { name: '#' + mid, role_label: '', company: '' };
			return '<div class="sig-grp__row">' + avatar(p.name) +
				'<span><b>' + esc(p.name) + '</b><small>' + esc([p.role_label, p.company].filter(Boolean).join(' · ')) + '</small></span>' +
				'<button type="button" class="sig-grp__x" aria-label="Αφαίρεση" data-grp-mx="' + mid + '">✕</button></div>';
		}).join('') || '<p class="sig-grp__hint">Κανένα μέλος ακόμα. Ψάξτε από πάνω για να προσθέσετε.</p>';

		var q = state.q.trim().toLowerCase();
		var found = q.length < 2 ? [] : data.people.filter(function (p) {
			return state.members.indexOf(p.id) < 0 && (p.name + ' ' + (p.company || '')).toLowerCase().indexOf(q) >= 0;
		}).slice(0, 8);
		var results = found.map(function (p) {
			var from = p.group && p.group !== id ? groupName(p.group) : '';
			return '<div class="sig-grp__row">' + avatar(p.name) +
				'<span><b>' + esc(p.name) + '</b><small>' + esc(p.role_label || '') + '</small></span>' +
				'<button type="button" class="sig-grp__add' + (from ? ' is-move' : '') + '" data-grp-madd="' + p.id + '">' +
				esc(from ? 'Μεταφορά από ' + from : 'Προσθήκη') + '</button></div>';
		}).join('');

		view.innerHTML =
			'<div class="sig-grp">' +
				'<div class="sig-grp__top"><h2>' + esc(state.name || 'Νέα ομάδα') + '</h2><span class="sig-grp__acts">' +
					(g ? '<button type="button" class="ecrm-btn ecrm-btn--ghost sig-grp__del" data-grp-del>Διαγραφή</button>' : '') +
					'<button type="button" class="ecrm-btn ecrm-btn--ghost" data-grp-back>Άκυρο</button>' +
					'<button type="button" class="ecrm-btn ecrm-btn--primary" data-grp-save>Αποθήκευση</button></span></div>' +
				'<div class="sig-grp__two">' +
					'<div class="ecrm-card sig-grp__pane">' +
						'<label class="sig-grp__l" for="sig-grp-name">Όνομα ομάδας</label>' +
						'<input id="sig-grp-name" class="ecrm-input" data-grp-name maxlength="60" value="' + esc(state.name) + '">' +
						'<label class="sig-grp__l" for="sig-grp-note">Περιγραφή <small>(προαιρετικό)</small></label>' +
						'<input id="sig-grp-note" class="ecrm-input" data-grp-note maxlength="120" value="' + esc(state.note) + '">' +
						'<span class="sig-grp__l">Supervisor</span>' +
						'<div class="sig-grp__chips">' + supChips + '</div>' + supPick +
						'<p class="sig-grp__info">Ο Supervisor βλέπει και δουλεύει μόνο τις αιτήσεις, τους πελάτες και τα στατιστικά των μελών της ομάδας του, με όλες τις δυνατότητες του Back office.</p>' +
					'</div>' +
					'<div class="ecrm-card sig-grp__pane">' +
						'<div class="sig-grp__mhead"><b>Μέλη · ' + state.members.length + '</b>' +
							'<input class="ecrm-input sig-grp__q" data-grp-q placeholder="Αναζήτηση για προσθήκη…" aria-label="Αναζήτηση μέλους" value="' + esc(state.q) + '"></div>' +
						(results ? '<div class="sig-grp__found">' + results + '</div>' : '') +
						rows +
						'<p class="sig-grp__warn">Ένα μέλος ανήκει σε μία μόνο ομάδα. Αν είναι ήδη σε άλλη, το κουμπί γράφει «Μεταφορά από …».</p>' +
					'</div>' +
				'</div>' +
			'</div>';

		wire();
	}

	function wire() {
		var nameIn = view.querySelector('[data-grp-name]');
		var noteIn = view.querySelector('[data-grp-note]');
		nameIn.addEventListener('input', function () { state.name = nameIn.value; });
		noteIn.addEventListener('input', function () { state.note = noteIn.value; });
		var qIn = view.querySelector('[data-grp-q]');
		qIn.addEventListener('input', function () {
			state.q = qIn.value; draw();
			var again = view.querySelector('[data-grp-q]');
			again.focus(); again.setSelectionRange(again.value.length, again.value.length);
		});
		var sel = view.querySelector('[data-grp-supadd]');
		if (sel) sel.addEventListener('change', function () { var v = parseInt(sel.value, 10); if (v) { state.supervisors.push(v); draw(); } });
		view.querySelectorAll('[data-grp-supx]').forEach(function (b) {
			b.addEventListener('click', function () { var v = parseInt(b.getAttribute('data-grp-supx'), 10); state.supervisors = state.supervisors.filter(function (x) { return x !== v; }); draw(); });
		});
		view.querySelectorAll('[data-grp-mx]').forEach(function (b) {
			b.addEventListener('click', function () { var v = parseInt(b.getAttribute('data-grp-mx'), 10); state.members = state.members.filter(function (x) { return x !== v; }); draw(); });
		});
		view.querySelectorAll('[data-grp-madd]').forEach(function (b) {
			b.addEventListener('click', function () { state.members.push(parseInt(b.getAttribute('data-grp-madd'), 10)); state.q = ''; draw(); });
		});
		view.querySelector('[data-grp-back]').addEventListener('click', function () { renderList(view); });
		view.querySelector('[data-grp-save]').addEventListener('click', save);
		var del = view.querySelector('[data-grp-del]');
		if (del) del.addEventListener('click', remove);
	}

	function save(e) {
		var btn = e.currentTarget;
		if (!state.name.trim()) { toast('Γράψτε όνομα ομάδας.', false); return; }
		btn.disabled = true;
		postJson(api('/groups'), { id: id, name: state.name, note: state.note, supervisors: state.supervisors, members: state.members })
			.then(function (res) {
				btn.disabled = false;
				if (!res.d || !res.d.ok) { toast((res.d && res.d.error) || 'Δεν αποθηκεύτηκε.', false); return; }
				data = res.d;
				toast('Η ομάδα αποθηκεύτηκε.', true);
				renderList(view);
			})
			.catch(function () { btn.disabled = false; toast('Σφάλμα δικτύου.', false); });
	}

	function remove() {
		openDialog({
			eyebrow: 'Διαγραφή ομάδας',
			danger: true,
			title: 'Διαγραφή της ομάδας «' + (g ? g.name : '') + '»;',
			lead: 'Τα μέλη και οι αιτήσεις τους δεν αλλάζουν. Ο Supervisor της δεν θα τα βλέπει πια.',
			confirm: 'Διαγραφή',
			onConfirm: function (ov, close) {
				fetch(api('/groups/' + id), { method: 'DELETE', headers: H() })
					.then(function (r) { return r.json(); })
					.then(function (d) {
						close();
						if (!d || !d.ok) { toast((d && d.error) || 'Δεν διαγράφηκε.', false); return; }
						data = d;
						toast('Η ομάδα διαγράφηκε.', true);
						renderList(view);
					})
					.catch(function () { close(); toast('Σφάλμα δικτύου.', false); });
			},
		});
	}

	draw();
}
