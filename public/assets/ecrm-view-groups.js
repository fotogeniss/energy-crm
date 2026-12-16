/* Energy CRM — (495/496) Ομάδες Supervisor. Μόνο ο διαχειριστής.
 *
 * Κάθε ομάδα: όνομα, περιγραφή, Supervisor, μέλη, πάροχοι. Ο Supervisor
 * βλέπει μόνο τα μέλη των ομάδων του (WordPressScopeResolver)· εδώ γράφεται
 * μόνο η λίστα. Ένα μέλος ανήκει σε μία ομάδα: η προσθήκη από άλλη ομάδα
 * γράφει «Μεταφορά από …» πάνω στο κουμπί, ώστε να φαίνεται πριν πατηθεί.
 * Μακέτα «Ομάδες Supervisor», εγκρίθηκε 15/12/2026· (496) «πιο premium»:
 * κάρτες ενοτήτων, διακόπτες παρόχων με σήμα, λίστα μελών όπως στο «Κάτω
 * δίκτυο». */

import { api, esc, fetch, H, postJson, providerMark, toast, viewEl } from '@energy-crm/util';
import { initials, tint } from '@energy-crm/format';
import { openDialog } from '@energy-crm/dialog';

var data = null;

var I_BACK = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>';
var I_SEARCH = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>';
var I_PLUS = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>';
var I_X = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
var I_SHIELD = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/></svg>';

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

function avatar(name, cls) {
	return '<span class="sig-av' + (cls ? ' ' + cls : '') + '" style="--h:' + tint(name || '') + '">' + esc(initials(name || '')) + '</span>';
}

function providersById() {
	var out = {};
	(data.providers || []).forEach(function (p) { out[p.id] = p; });
	return out;
}

function provSummary(g) {
	var all = data.providers || [];
	var byId = providersById();
	var list = g.providers && g.providers.length ? g.providers.map(function (id) { return byId[id]; }).filter(Boolean) : all;
	var marks = list.slice(0, 6).map(function (p) { return providerMark(p.name, p.logo); }).join('');
	var label = g.providers && g.providers.length ? list.length + ' από ' + all.length + ' παρόχους' : 'Όλοι οι πάροχοι';
	return '<span class="sig-grp__pmarks">' + marks + '</span><span>' + esc(label) + '</span>';
}

function renderList(view) {
	var cards = data.groups.map(function (g) {
		var stack = g.members.slice(0, 5).map(function (m) { return avatar(m.name, 'is-xs'); }).join('') +
			(g.members.length > 5 ? '<span class="sig-grp__more">+' + esc(String(g.members.length - 5)) + '</span>' : '');
		var sups = g.supervisors.length
			? g.supervisors.map(function (s) { return '<span class="sig-grp__supn">' + avatar(s.name, 'is-xs') + esc(s.name) + '</span>'; }).join('')
			: '<em class="sig-grp__none">Χωρίς Supervisor</em>';
		return '<button type="button" class="ecrm-card sig-grp__card" data-grp-open="' + g.id + '">' +
			'<span class="sig-grp__head"><span class="sig-grp__ic" style="--h:' + tint(g.name) + '">' + esc(initials(g.name)) + '</span>' +
				'<span class="sig-grp__ttl"><b>' + esc(g.name) + '</b><small>' + esc(g.note || (g.network ? 'Όλο το δίκτυο συνεργατών' : 'Ομάδα')) + '</small></span>' +
				(g.network ? '<span class="sig-grp__auto">Αυτόματα</span>' : '') +
				'<span class="sig-grp__stack">' + stack + '</span></span>' +
			'<span class="sig-grp__stats">' +
				'<span><b>' + esc(String(g.members.length)) + '</b>μέλη</span>' +
				'<span><b>' + esc(String(g.month)) + '</b>αιτήσεις μήνα</span>' +
				'<span><b>' + esc(String(g.active)) + '</b>ενεργές</span>' +
			'</span>' +
			'<span class="sig-grp__foot"><span class="sig-grp__sup"><i>' + I_SHIELD + '</i>' + sups + '</span>' +
				'<span class="sig-grp__pv">' + provSummary(g) + '</span></span>' +
		'</button>';
	}).join('');

	view.innerHTML =
		'<div class="sig-grp">' +
			'<div class="sig-grp__top"><div><h2>Ομάδες</h2>' +
				'<p class="sig-grp__lead">Κάθε Supervisor βλέπει μόνο τα μέλη και τους παρόχους των ομάδων του. Οι ομάδες δεν αλλάζουν το δίκτυο ούτε τις προμήθειες.</p></div>' +
				'<button type="button" class="ecrm-btn ecrm-btn--primary sig-grp__cta" data-grp-open="0">' + I_PLUS + ' Νέα ομάδα</button></div>' +
			'<div class="sig-grp__grid">' + cards +
				'<button type="button" class="sig-grp__new" data-grp-open="0"><span class="sig-grp__newic">' + I_PLUS + '</span><b>Νέα ομάδα</b>Όνομα, Supervisor, μέλη και πάροχοι</button>' +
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
		// (511) Στο δίκτυο, μέλη = όσοι προστέθηκαν με το χέρι (extra).
		members: g ? (g.network ? (g.extra || []).slice() : g.members.map(function (m) { return m.id; })) : [],
		// (503) Όλο το δίκτυο συνεργατών αυτόματα.
		network: !!(g && g.network),
		// (511) Όσοι του δικτύου βγήκαν με το χέρι.
		excluded: g && g.excluded ? g.excluded.map(function (m) { return m.id; }) : [],
		// (496) Πάροχοι της ομάδας· κενό = όλοι (αποθηκεύεται κενό όταν είναι όλοι επιλεγμένοι).
		providers: g && g.providers && g.providers.length ? g.providers.slice()
			: (data.providers || []).map(function (p) { return p.id; }),
		q: '',
		// (496) Νέος λογαριασμός από εδώ: '' | 'sup' | 'member'.
		open: '',
		f: { name: '', email: '', password: '', role: 'ecrm_seller', under: 0 },
	};
	var people = {};
	var supNames = {};
	function index() {
		people = {};
		// Και τα ονόματα των μελών κάθε ομάδας: ένα μέλος που δεν είναι πια
		// «συνεργάτης ή πωλητής» να φαίνεται με το όνομά του, όχι με #id.
		data.groups.forEach(function (x) {
			x.members.concat(x.excluded || []).forEach(function (m) { people[m.id] = { id: m.id, name: m.name, role_label: '', company: '' }; });
		});
		data.people.forEach(function (p) { people[p.id] = p; });
		supNames = {};
		data.supervisors.forEach(function (s) { supNames[s.id] = s.name; });
	}
	index();

	/* (496) Η φόρμα νέου λογαριασμού: ίδιο POST /team με την «Ομάδα», ίδιοι
	 * έλεγχοι (email, κωδικός). Χωρίς κωδικό φεύγει email πρόσκλησης. */
	function newForm(kind) {
		var f = state.f;
		var partners = data.people.filter(function (p) { return p.partner; });
		var roleRow = kind === 'member'
			? '<div class="sig-grp__fl"><span class="sig-grp__l">Ρόλος</span><span class="sig-seg sig-grp__seg">' +
				'<button type="button" data-grp-frole="ecrm_seller" class="' + (f.role === 'ecrm_seller' ? 'is-on' : '') + '">Πωλητής</button>' +
				'<button type="button" data-grp-frole="ecrm_partner" class="' + (f.role === 'ecrm_partner' ? 'is-on' : '') + '">Συνεργάτης</button></span></div>' +
				(f.role === 'ecrm_seller' && partners.length
					? '<div class="sig-grp__fl"><label class="sig-grp__l" for="sig-grp-under">Κάτω από <small>προαιρετικό, για τις προμήθειες</small></label>' +
						'<select id="sig-grp-under" class="ecrm-input" data-grp-f="under"><option value="0">Κανένας</option>' +
						partners.map(function (p) { return '<option value="' + p.id + '"' + (f.under === p.id ? ' selected' : '') + '>' + esc(p.name) + '</option>'; }).join('') +
						'</select></div>'
					: '')
			: '';
		return '<div class="sig-grp__form">' +
			'<div class="sig-grp__fhead"><b>' + (kind === 'sup' ? 'Νέος Supervisor' : 'Νέο μέλος') + '</b>' +
				'<button type="button" class="sig-grp__icbtn" aria-label="Κλείσιμο" data-grp-fcancel>' + I_X + '</button></div>' +
			'<div class="sig-grp__fgrid">' +
				'<div class="sig-grp__fl"><label class="sig-grp__l" for="sig-grp-fn">Ονοματεπώνυμο</label><input id="sig-grp-fn" class="ecrm-input" data-grp-f="name" value="' + esc(f.name) + '"></div>' +
				'<div class="sig-grp__fl"><label class="sig-grp__l" for="sig-grp-fe">Email</label><input id="sig-grp-fe" class="ecrm-input" type="email" data-grp-f="email" value="' + esc(f.email) + '"></div>' +
			'</div>' +
			roleRow +
			'<div class="sig-grp__fl"><label class="sig-grp__l" for="sig-grp-fp">Κωδικός <small>προαιρετικό· χωρίς κωδικό του στέλνουμε email</small></label>' +
			'<input id="sig-grp-fp" class="ecrm-input" type="text" autocomplete="new-password" data-grp-f="password" value="' + esc(f.password) + '"></div>' +
			'<div class="sig-grp__facts"><button type="button" class="ecrm-btn ecrm-btn--ghost" data-grp-fcancel>Άκυρο</button>' +
			'<button type="button" class="ecrm-btn ecrm-btn--primary" data-grp-fcreate>Δημιουργία λογαριασμού</button></div></div>';
	}

	function draw() {
		var allProv = data.providers || [];

		var supRows = state.supervisors.map(function (sid) {
			var n = supNames[sid] || ('#' + sid);
			return '<div class="sig-mrow">' + avatar(n) + '<span><b>' + esc(n) + '</b><small>Supervisor</small></span>' +
				'<button type="button" class="sig-grp__icbtn" aria-label="Αφαίρεση" data-grp-supx="' + sid + '">' + I_X + '</button></div>';
		}).join('');
		var supOptions = data.supervisors.filter(function (s) { return state.supervisors.indexOf(s.id) < 0; }).map(function (s) {
			return '<option value="' + s.id + '">' + esc(s.name) + '</option>';
		}).join('');
		var supTools = '<div class="sig-grp__tools">' +
			(supOptions ? '<select class="ecrm-input sig-grp__sel" data-grp-supadd aria-label="Προσθήκη Supervisor"><option value="">Υπάρχων Supervisor…</option>' + supOptions + '</select>' : '') +
			(state.open === 'sup' ? '' : '<button type="button" class="sig-grp__pill" data-grp-open-form="sup">' + I_PLUS + ' Νέος Supervisor</button>') +
			'</div>';
		var supEmpty = !state.supervisors.length && state.open !== 'sup'
			? '<p class="sig-grp__hint">' + (data.supervisors.length ? 'Διαλέξτε Supervisor ή φτιάξτε νέο.' : 'Δεν υπάρχει ακόμα Supervisor· φτιάξτε έναν από εδώ.') + '</p>'
			: '';

		var pct = allProv.length ? Math.round(state.providers.length * 100 / allProv.length) : 0;
		var provCards = allProv.map(function (pr) {
			var on = state.providers.indexOf(pr.id) >= 0;
			return '<button type="button" class="sig-pv' + (on ? ' is-on' : '') + '" aria-pressed="' + (on ? 'true' : 'false') + '" data-grp-prov="' + pr.id + '">' +
				providerMark(pr.name, pr.logo) + '<span>' + esc(pr.name) + '</span><i class="sig-sw" aria-hidden="true"></i></button>';
		}).join('');

		var rows = state.members.map(function (mid) {
			var p = people[mid] || { name: '#' + mid, role_label: '', company: '' };
			return '<div class="sig-mrow">' + avatar(p.name) +
				'<span><b>' + esc(p.name) + '</b><small>' + esc(p.company || '') + '</small></span>' +
				'<span class="sig-grp__rend">' + (p.role_label ? '<em class="sig-mrow__role">' + esc(p.role_label) + '</em>' : '') +
				'<button type="button" class="sig-grp__icbtn" aria-label="Αφαίρεση" data-grp-mx="' + mid + '">' + I_X + '</button></span></div>';
		}).join('');

		var q = state.q.trim().toLowerCase();
		var found = q.length < 2 ? [] : data.people.filter(function (p) {
			return state.members.indexOf(p.id) < 0 && (p.name + ' ' + (p.company || '')).toLowerCase().indexOf(q) >= 0;
		}).slice(0, 8);
		var results = q.length < 2 ? '' : (found.length ? found.map(function (p) {
			var from = p.group && p.group !== id ? groupName(p.group) : '';
			return '<div class="sig-mrow">' + avatar(p.name) +
				'<span><b>' + esc(p.name) + '</b><small>' + esc([p.role_label, p.company].filter(Boolean).join(' · ')) + '</small></span>' +
				'<button type="button" class="sig-mrow__add' + (from ? ' is-move' : '') + '" data-grp-madd="' + p.id + '">' +
				esc(from ? 'Μεταφορά από ' + from : 'Προσθήκη') + '</button></div>';
		}).join('') : '<p class="sig-grp__hint">Δεν βρέθηκε κανείς. Φτιάξτε νέο λογαριασμό από το «Νέο μέλος».</p>');

		var netCount = g && g.network
			? g.members.filter(function (m) { return m.auto && state.excluded.indexOf(m.id) < 0; }).length + state.members.length : 0;
		var membersCount = state.network ? netCount : state.members.length;
		var sub = [(state.network && !netCount ? 'όλο το δίκτυο' : membersCount + (membersCount === 1 ? ' μέλος' : ' μέλη')),
			state.supervisors.length ? state.supervisors.map(function (s) { return supNames[s] || ''; }).join(', ') : 'χωρίς Supervisor',
			state.providers.length === allProv.length ? 'όλοι οι πάροχοι' : state.providers.length + ' πάροχοι'].join(' · ');

		view.innerHTML =
			'<div class="sig-grp">' +
				'<button type="button" class="sig-grp__back" data-grp-back>' + I_BACK + ' Ομάδες</button>' +
				'<div class="sig-grp__top sig-grp__top--edit">' +
					'<div class="sig-grp__hero"><span class="sig-grp__ic is-lg" style="--h:' + tint(state.name || 'Νέα') + '">' + esc(initials(state.name || 'Νέα ομάδα')) + '</span>' +
						'<div><h2>' + esc(state.name || 'Νέα ομάδα') + '</h2><p class="sig-grp__lead">' + esc(sub) + '</p></div></div>' +
					'<span class="sig-grp__acts">' +
						(g ? '<button type="button" class="ecrm-btn ecrm-btn--ghost sig-grp__del" data-grp-del>Διαγραφή</button>' : '') +
						'<button type="button" class="ecrm-btn ecrm-btn--primary sig-grp__cta" data-grp-save>Αποθήκευση</button></span></div>' +
				'<div class="sig-grp__two">' +
					'<div class="sig-grp__col">' +
						'<section class="ecrm-card sig-dcard sig-grp__pane">' +
							'<h3 class="sig-ch">Στοιχεία</h3>' +
							'<div class="sig-grp__fl"><label class="sig-grp__l" for="sig-grp-name">Όνομα ομάδας</label>' +
							'<input id="sig-grp-name" class="ecrm-input" data-grp-name maxlength="60" value="' + esc(state.name) + '"></div>' +
							'<div class="sig-grp__fl"><label class="sig-grp__l" for="sig-grp-note">Περιγραφή <small>προαιρετικό</small></label>' +
							'<input id="sig-grp-note" class="ecrm-input" data-grp-note maxlength="120" value="' + esc(state.note) + '"></div>' +
							'<div class="sig-grp__net' + (state.network ? ' is-on' : '') + '">' +
								'<button type="button" class="sig-pf__sw' + (state.network ? ' is-on' : '') + '" role="switch" aria-checked="' + (state.network ? 'true' : 'false') + '" data-grp-network aria-label="Όλο το δίκτυο συνεργατών, αυτόματα"></button>' +
								'<span><b>Όλο το δίκτυο συνεργατών, αυτόματα</b><small>Μπαίνουν όλοι οι Συνεργάτες και όσοι είναι κάτω από αυτούς, και όσοι προστεθούν αργότερα. Μπορείτε και να προσθέσετε ή να βγάλετε κάποιον με το χέρι.</small></span></div>' +
						'</section>' +
						'<section class="ecrm-card sig-dcard sig-grp__pane">' +
							'<h3 class="sig-ch">Supervisor <b>' + esc(String(state.supervisors.length)) + '</b></h3>' +
							(supRows ? '<div class="sig-mlist">' + supRows + '</div>' : '') + supEmpty + supTools +
							(state.open === 'sup' ? newForm('sup') : '') +
							'<p class="sig-grp__note">' + I_SHIELD + '<span>Βλέπει και δουλεύει μόνο τις αιτήσεις, τους πελάτες και τα στατιστικά της ομάδας, με όλες τις δυνατότητες του Back office.</span></p>' +
						'</section>' +
						'<section class="ecrm-card sig-dcard sig-grp__pane sig-provs">' +
							'<div class="sig-provs__top"><h3 class="sig-ch">Πάροχοι <b>' + esc(state.providers.length === allProv.length ? 'όλοι' : state.providers.length + ' από ' + allProv.length) + '</b></h3>' +
								'<span class="sig-seg"><button type="button" data-grp-pall>Όλοι</button></span></div>' +
							'<div class="sig-provs__meter"><i style="width:' + pct + '%"></i></div>' +
							'<div class="sig-provs__grid">' + provCards + '</div>' +
							'<p class="sig-provs__ro">Τα μέλη βλέπουν και πουλάνε μόνο αυτούς· ο Supervisor βλέπει αιτήσεις μόνο αυτών.</p>' +
						'</section>' +
					'</div>' +
					(state.network ? netPane() :
					'<section class="ecrm-card sig-dcard sig-grp__pane sig-grp__members">' +
						'<div class="sig-grp__mhead"><h3 class="sig-ch">Μέλη <b>' + esc(String(membersCount)) + '</b></h3>' +
							(state.open === 'member' ? '' : '<button type="button" class="sig-grp__pill" data-grp-open-form="member">' + I_PLUS + ' Νέο μέλος</button>') + '</div>' +
						'<label class="sig-grp__search">' + I_SEARCH +
							'<input data-grp-q placeholder="Αναζήτηση συνεργάτη ή πωλητή για προσθήκη" aria-label="Αναζήτηση μέλους" value="' + esc(state.q) + '"></label>' +
						(results ? '<div class="sig-grp__found sig-mlist">' + results + '</div>' : '') +
						(state.open === 'member' ? newForm('member') : '') +
						(rows ? '<div class="sig-mlist">' + rows + '</div>'
							: '<div class="sig-dempty"><b>Κανένα μέλος ακόμα</b><small>Ψάξτε από πάνω ή φτιάξτε νέο λογαριασμό.</small></div>') +
						'<p class="sig-grp__note is-amber">' + I_SHIELD + '<span>Ένα μέλος ανήκει σε μία μόνο ομάδα. Αν είναι ήδη σε άλλη, το κουμπί γράφει «Μεταφορά από …».</span></p>' +
					'</section>') +
				'</div>' +
			'</div>';

		wire();
	}

	/* (503/511) Ομάδα «δίκτυο»: όλο το δίκτυο αυτόματα, και με το χέρι
	 * προσθήκη (μέλη) ή αφαίρεση (εξαιρέσεις, δεν ξαναμπαίνουν αυτόματα). */
	function netPane() {
		var autos = g && g.network ? g.members.filter(function (m) { return m.auto && state.excluded.indexOf(m.id) < 0; }) : [];
		var autoIds = autos.map(function (m) { return m.id; });
		var saved = !!(g && g.network);
		var count = autos.length + state.members.length;
		function row(mid, badge, btn) {
			var p = people[mid] || { name: '#' + mid, role_label: '', company: '' };
			return '<div class="sig-mrow">' + avatar(p.name) +
				'<span><b>' + esc(p.name) + '</b><small>' + esc([p.role_label, p.company].filter(Boolean).join(' · ')) + '</small></span>' +
				'<span class="sig-grp__rend">' + badge + btn + '</span></div>';
		}
		var rows = autos.map(function (m) {
			return row(m.id, '<em class="sig-grp__tag">Από το δίκτυο</em>',
				'<button type="button" class="sig-grp__icbtn" aria-label="Έξω από την ομάδα" data-grp-mex="' + m.id + '">' + I_X + '</button>');
		}).join('') + state.members.map(function (mid) {
			return row(mid, '<em class="sig-grp__tag is-hand">Με το χέρι</em>',
				'<button type="button" class="sig-grp__icbtn" aria-label="Αφαίρεση" data-grp-mx="' + mid + '">' + I_X + '</button>');
		}).join('');
		var out = state.excluded.map(function (mid) {
			var p = people[mid] || { name: '#' + mid };
			return '<div class="sig-mrow is-out">' + avatar(p.name) + '<span><b>' + esc(p.name) + '</b><small>Έξω από την ομάδα</small></span>' +
				'<button type="button" class="sig-mrow__add" data-grp-mrestore="' + mid + '">Επαναφορά</button></div>';
		}).join('');

		var q = state.q.trim().toLowerCase();
		var found = q.length < 2 ? [] : data.people.filter(function (p) {
			return state.members.indexOf(p.id) < 0 && autoIds.indexOf(p.id) < 0 &&
				(p.name + ' ' + (p.company || '')).toLowerCase().indexOf(q) >= 0;
		}).slice(0, 8);
		var results = q.length < 2 ? '' : (found.length ? found.map(function (p) {
			var back = state.excluded.indexOf(p.id) >= 0;
			var from = !back && p.group && p.group !== id ? groupName(p.group) : '';
			return '<div class="sig-mrow">' + avatar(p.name) +
				'<span><b>' + esc(p.name) + '</b><small>' + esc([p.role_label, p.company].filter(Boolean).join(' · ')) + '</small></span>' +
				(back
					? '<button type="button" class="sig-mrow__add" data-grp-mrestore="' + p.id + '">Επαναφορά</button>'
					: '<button type="button" class="sig-mrow__add' + (from ? ' is-move' : '') + '" data-grp-madd="' + p.id + '">' +
						esc(from ? 'Μεταφορά από ' + from : 'Προσθήκη') + '</button>') + '</div>';
		}).join('') : '<p class="sig-grp__hint">Δεν βρέθηκε κανείς.</p>');

		return '<section class="ecrm-card sig-dcard sig-grp__pane sig-grp__members">' +
			'<div class="sig-grp__mhead"><h3 class="sig-ch">Μέλη <b>' + (saved ? esc(String(count)) : 'αυτόματα') + '</b></h3></div>' +
			'<label class="sig-grp__search">' + I_SEARCH +
				'<input data-grp-q placeholder="Προσθήκη κάποιου εκτός δικτύου" aria-label="Αναζήτηση μέλους" value="' + esc(state.q) + '"></label>' +
			(results ? '<div class="sig-grp__found sig-mlist">' + results + '</div>' : '') +
			(rows ? '<div class="sig-mlist">' + rows + '</div>'
				: (saved
					? '<div class="sig-dempty"><b>Κανένα μέλος</b><small>Όλοι του δικτύου είναι έξω από την ομάδα.</small></div>'
					: '<div class="sig-dempty"><b>Όλο το δίκτυο συνεργατών</b><small>Τα μέλη του δικτύου φαίνονται εδώ μόλις αποθηκευτεί η ομάδα.</small></div>')) +
			(out ? '<h4 class="sig-grp__outh">Έξω από την ομάδα <b>' + esc(String(state.excluded.length)) + '</b></h4><div class="sig-mlist">' + out + '</div>' : '') +
			'<p class="sig-grp__note">' + I_SHIELD + '<span>Όποιος μπει αργότερα στο δίκτυο μπαίνει μόνος του. Όποιον βγάλετε με το × δεν ξαναμπαίνει αυτόματα· τον φέρνει πίσω η «Επαναφορά».</span></p>' +
		'</section>';
	}

	function wire() {
		var nameIn = view.querySelector('[data-grp-name]');
		var noteIn = view.querySelector('[data-grp-note]');
		nameIn.addEventListener('input', function () { state.name = nameIn.value; });
		noteIn.addEventListener('input', function () { state.note = noteIn.value; });
		var net = view.querySelector('[data-grp-network]');
		if (net) net.addEventListener('click', function () { state.network = !state.network; state.open = ''; draw(); });
		var qIn = view.querySelector('[data-grp-q]');
		if (qIn) qIn.addEventListener('input', function () {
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
		// (511) Δίκτυο: βγάζω κάποιον του δικτύου / τον επαναφέρω.
		view.querySelectorAll('[data-grp-mex]').forEach(function (b) {
			b.addEventListener('click', function () { state.excluded.push(parseInt(b.getAttribute('data-grp-mex'), 10)); draw(); });
		});
		view.querySelectorAll('[data-grp-mrestore]').forEach(function (b) {
			b.addEventListener('click', function () {
				var v = parseInt(b.getAttribute('data-grp-mrestore'), 10);
				state.excluded = state.excluded.filter(function (x) { return x !== v; }); state.q = ''; draw();
			});
		});
		view.querySelectorAll('[data-grp-prov]').forEach(function (b) {
			b.addEventListener('click', function () {
				var v = parseInt(b.getAttribute('data-grp-prov'), 10);
				var i = state.providers.indexOf(v);
				if (i >= 0) {
					if (state.providers.length === 1) { toast('Η ομάδα θέλει τουλάχιστον έναν πάροχο.', false); return; }
					state.providers.splice(i, 1);
				} else state.providers.push(v);
				draw();
			});
		});
		var pall = view.querySelector('[data-grp-pall]');
		if (pall) pall.addEventListener('click', function () { state.providers = (data.providers || []).map(function (p) { return p.id; }); draw(); });
		view.querySelectorAll('[data-grp-open-form]').forEach(function (b) {
			b.addEventListener('click', function () {
				state.open = b.getAttribute('data-grp-open-form');
				state.f = { name: '', email: '', password: '', role: 'ecrm_seller', under: 0 };
				draw();
				var first = view.querySelector('[data-grp-f="name"]');
				if (first) first.focus();
			});
		});
		view.querySelectorAll('[data-grp-f]').forEach(function (inp) {
			var key = inp.getAttribute('data-grp-f');
			inp.addEventListener(inp.tagName === 'SELECT' ? 'change' : 'input', function () {
				state.f[key] = key === 'under' ? parseInt(inp.value, 10) || 0 : inp.value;
			});
		});
		view.querySelectorAll('[data-grp-frole]').forEach(function (b) {
			b.addEventListener('click', function () { state.f.role = b.getAttribute('data-grp-frole'); draw(); });
		});
		view.querySelectorAll('[data-grp-fcancel]').forEach(function (b) {
			b.addEventListener('click', function () { state.open = ''; draw(); });
		});
		var fcreate = view.querySelector('[data-grp-fcreate]');
		if (fcreate) fcreate.addEventListener('click', createAccount);
		view.querySelector('[data-grp-back]').addEventListener('click', function () { renderList(view); });
		view.querySelector('[data-grp-save]').addEventListener('click', save);
		var del = view.querySelector('[data-grp-del]');
		if (del) del.addEventListener('click', remove);
	}

	function createAccount(e) {
		var btn = e.currentTarget;
		var f = state.f;
		var kind = state.open;
		if (!f.name.trim() || !f.email.trim()) { toast('Γράψτε ονοματεπώνυμο και email.', false); return; }
		var body = { name: f.name.trim(), email: f.email.trim(), password: f.password, role: kind === 'sup' ? 'ecrm_supervisor' : f.role };
		if (kind === 'member' && f.role === 'ecrm_seller' && f.under) body.manager_id = f.under;
		btn.disabled = true;
		postJson(api('/team'), body)
			.then(function (res) {
				if (!res.d || !res.d.ok) { btn.disabled = false; toast((res.d && res.d.error) || 'Δεν φτιάχτηκε ο λογαριασμός.', false); return null; }
				var newId = parseInt(res.d.id, 10);
				var invited = !!res.d.invited;
				return fetch(api('/groups'), { headers: H() }).then(function (r) { return r.json(); }).then(function (d) {
					if (d && d.ok) { data = d; index(); }
					if (kind === 'sup') state.supervisors.push(newId); else state.members.push(newId);
					state.open = '';
					draw();
					toast((invited ? 'Ο λογαριασμός φτιάχτηκε και στάλθηκε email. ' : 'Ο λογαριασμός φτιάχτηκε. ') + 'Πατήστε «Αποθήκευση» για την ομάδα.', true);
				});
			})
			.catch(function () { btn.disabled = false; toast('Σφάλμα δικτύου.', false); });
	}

	function save(e) {
		var btn = e.currentTarget;
		if (!state.name.trim()) { toast('Γράψτε όνομα ομάδας.', false); return; }
		btn.disabled = true;
		postJson(api('/groups'), { id: id, name: state.name, note: state.note, supervisors: state.supervisors, members: state.members, providers: state.providers,
			network: state.network, excluded: state.network ? state.excluded : [] })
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
