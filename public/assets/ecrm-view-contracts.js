/* Energy CRM — η λίστα συμβάσεων.
 *
 * Η μεγαλύτερη οθόνη του CRM και η τελευταία που έμενε στο κέλυφος: καρτέλες
 * κατάστασης με μετρητές, αναζήτηση, αποθηκευμένα φίλτρα, σελιδοποίηση στον
 * client, ανάπτυξη γραμμής, και μαζικές ενέργειες.
 *
 * Το contractsState μένει εδώ γιατί εδώ ανήκει — εκτός από το scope, που το
 * μοιράζεται με τις Εκκρεμότητες και γι' αυτό ζει στο @energy-crm/scope.
 * Δες το docblock εκεί: αν έμενε ιδιότητα αυτού του αρχείου, οι Εκκρεμότητες
 * θα εισήγαγαν τη λίστα συμβάσεων για να διαβάσουν μία λέξη.
 *
 * Η σελιδοποίηση είναι στον client: το /contracts επιστρέφει όλες τις γραμμές
 * του φίλτρου και κόβονται εδώ. Δουλεύει επειδή τα φίλτρα κρατάνε το σύνολο
 * μικρό· αν ποτέ μια σελίδα αργήσει, το πρόβλημα είναι εδώ και όχι στο δίκτυο. */

import { api, can, esc, fetch, H, providerMark, toast, viewEl } from '@energy-crm/util';
import { fmtDate, initials, svgIcon, timeAgo, tint, up } from '@energy-crm/format';
import { openDetail, openEdit } from '@energy-crm/navigate';
import { openExportModal } from '@energy-crm/export-modal';
import { confirmTyped, confirmTypedWithReason } from '@energy-crm/dialog';
import { scope, setScope } from '@energy-crm/scope';
import { pickReason } from '@energy-crm/close-reason';
import { statusBadgeHTML, wireStatusMenus } from '@energy-crm/status-menu';

var contractsState = { status: '', q: '', page: 1, pageSize: 12, reason: '', reasonLabel: '',
	// (503) Φίλτρα: ομάδα, συνεργάτης (με το δίκτυό του), πωλητής, πάροχος, διάστημα.
	group: 0, partner: 0, seller: 0, provider: 0, period: '', from: '', to: '',
	// (520) Το διάστημα μετρά: '' = καταχώρηση, 'changed' = τελευταία αλλαγή.
	basis: '' };

/* (503) Οι επιλογές των φίλτρων, μία φορά ανά φόρτωση της σελίδας. `allowed`
 * false = δεν φαίνονται (μόνο admin, Back office, Supervisor). */
var filterMeta = null;

var CF_KEYS = ['group', 'partner', 'seller', 'provider'];

function cfActive() {
	return CF_KEYS.some(function (k) { return contractsState[k] > 0; }) || !!contractsState.period;
}

function ymd(d) {
	return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
}

/* Από το «Διάστημα» στις ημερομηνίες που στέλνονται (τοπική ώρα). */
function periodRange() {
	var p = contractsState.period, now = new Date();
	if (p === 'today') return [ymd(now), ymd(now)];
	if (p === 'week') {
		var d = new Date(now); d.setDate(d.getDate() - ((d.getDay() + 6) % 7));
		return [ymd(d), ymd(now)];
	}
	if (p === 'month') return [ymd(new Date(now.getFullYear(), now.getMonth(), 1)), ymd(now)];
	if (p === 'lastmonth') {
		return [ymd(new Date(now.getFullYear(), now.getMonth() - 1, 1)), ymd(new Date(now.getFullYear(), now.getMonth(), 0))];
	}
	if (p === 'custom') return [contractsState.from || '', contractsState.to || ''];
	return ['', ''];
}

var PERIODS = { '': 'Όλο', today: 'Σήμερα', week: 'Εβδομάδα', month: 'Μήνας', lastmonth: 'Προηγ. μήνας', custom: 'Από – έως' };

function cfName(list, id) {
	var hit = (list || []).filter(function (x) { return x.id === id; })[0];
	return hit ? hit.name : '#' + id;
}

/* (506) Κοινή λογική στα φίλτρα: κάθε λίστα δείχνει μόνο επιλογές που, μαζί
 * με τα άλλα επιλεγμένα φίλτρα, βγάζουν αιτήσεις. Ομάδα Call center -> μόνο
 * συνεργάτες/πωλητές του Call center· συνεργάτης -> μόνο πωλητές του δικτύου
 * του· ομάδα με πάροχους -> μόνο αυτοί οι πάροχοι. Ο server στενεύει ούτως ή
 * άλλως (ListFilter)· εδώ απλώς δεν προσφέρουμε κάτι που θα έβγαζε 0.
 *
 * Οι άνθρωποι που επιτρέπουν τα ΑΛΛΑ φίλτρα (όχι το `skip`), ή null = όλοι. */
function cfPeople(skip) {
	var m = filterMeta || {}, st = contractsState, sets = [];
	if (skip !== 'group' && st.group) sets.push(cfFind(m.groups, st.group, 'people'));
	if (skip !== 'partner' && st.partner) sets.push(cfFind(m.partners, st.partner, 'network'));
	if (skip !== 'seller' && st.seller) sets.push([st.seller]);
	if (!sets.length) return null;
	return sets.reduce(function (acc, ids) { return acc.filter(function (id) { return ids.indexOf(id) !== -1; }); });
}

function cfFind(list, id, field) {
	var hit = (list || []).filter(function (x) { return x.id === id; })[0];
	return hit && hit[field] ? hit[field] : [];
}

function cfMeets(ids, allowed) {
	return allowed === null || (ids || []).some(function (id) { return allowed.indexOf(id) !== -1; });
}

/* (510) Πάροχοι: μόνο όσους δουλεύει ο επιλεγμένος άνθρωπος/ομάδα (ό,τι του
 * έχει δοθεί· null = όλοι). Και αντίστροφα: με επιλεγμένο πάροχο, μόνο όσοι
 * δουλεύουν μαζί του. Ιδιοκτήτης 16/12: «μόνο τις εταιρείες με τις οποίες
 * είναι συνδεδεμένος ο χρήστης». */
function cfReaches(x, providerId) {
	return !providerId || !x || x.providers === null || x.providers === undefined || x.providers.indexOf(providerId) !== -1;
}

function cfProviderLimits() {
	var m = filterMeta || {}, st = contractsState, sets = [];
	if (st.group) sets.push(cfRow(m.groups, st.group));
	if (st.partner) sets.push(cfRow(m.partners, st.partner));
	if (st.seller) sets.push(cfRow(m.sellers, st.seller));
	return sets.filter(function (x) { return x && Array.isArray(x.providers); }).map(function (x) { return x.providers; });
}

function cfRow(list, id) {
	return (list || []).filter(function (x) { return x.id === id; })[0] || null;
}

/* Οι επιλογές κάθε φίλτρου μετά από τα υπόλοιπα. */
function cfOptions(key) {
	var m = filterMeta || {}, allowed = cfPeople(key), prov = key === 'provider' ? 0 : contractsState.provider;
	if (key === 'group') return (m.groups || []).filter(function (g) { return cfMeets(g.people, allowed) && cfReaches(g, prov); });
	if (key === 'partner') return (m.partners || []).filter(function (p) { return cfMeets(p.network, allowed) && cfReaches(p, prov); });
	if (key === 'seller') return (m.sellers || []).filter(function (u) { return cfMeets([u.id], allowed) && cfReaches(u, prov); });
	var limits = cfProviderLimits();
	return (m.providers || []).filter(function (p) {
		return limits.every(function (ids) { return ids.indexOf(p.id) !== -1; });
	});
}

/* Ό,τι έμεινε επιλεγμένο αλλά δεν ταιριάζει πια με τα υπόλοιπα, φεύγει. */
function cfPrune(changed) {
	CF_KEYS.forEach(function (k) {
		if (k === changed || !contractsState[k]) return;
		var ok = cfOptions(k).some(function (x) { return x.id === contractsState[k]; });
		if (!ok) contractsState[k] = 0;
	});
}

/* (508) Μακέτα «A» εγκρίθηκε 16/12/2026 («πολύ μπέρδεμα»): όλα τα φίλτρα σε
 * ένα κουμπί «Φίλτρα (N)» που ανοίγει πάνελ· τα ενεργά φαίνονται σαν μικρά
 * chips κάτω από την αναζήτηση. Το πάνελ μένει ανοιχτό όσο διαλέγεις (κάθε
 * αλλαγή εφαρμόζεται αμέσως) και κλείνει με κλικ έξω, Esc ή «Κλείσιμο». */
var cfOpen = false;

function cfCount() {
	return CF_KEYS.filter(function (k) { return contractsState[k] > 0; }).length + (contractsState.period ? 1 : 0);
}

function fmtDay(v) {
	var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v || '');
	return m ? m[3] + '/' + m[2] : '…';
}

/* (509) Για αναζήτηση χωρίς τόνους/κεφαλαία («δεη» βρίσκει «ΔΕΗ»). */
function cfNorm(v) {
	return String(v || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
}

/* Το σήμα κάθε επιλογής: λογότυπο παρόχου, αρχικά ανθρώπου/ομάδας, ◎ για «Όλοι». */
function cfMark(key, x) {
	if (!x) return '<span class="sig-pick__m is-all" aria-hidden="true"></span>';
	if (key === 'provider') return providerMark(x.name, x.logo || '');
	var ini = String(x.name || '?').trim().split(/\s+/).slice(0, 2).map(function (w) { return w.charAt(0); }).join('').toUpperCase();
	return '<span class="sig-pick__m" style="--h:' + ((x.id * 47) % 360) + '" aria-hidden="true">' + esc(ini || '?') + '</span>';
}

/* Το κουμπί δίπλα στην αναζήτηση (μόνο όσοι έχουν φίλτρα). */
function filterButtonHTML() {
	var n = cfCount();
	return '<button type="button" class="sig-cfbtn' + (n ? ' is-on' : '') + '" data-cf-open aria-haspopup="dialog" aria-expanded="' + (cfOpen ? 'true' : 'false') + '">' +
		'<svg class="ecrm-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg> <span class="ecrm-btn__t">Φίλτρα</span>' +
		(n ? '<span class="sig-cfbtn__n">' + n + '</span>' : '') + '</button>';
}

function filterBarHTML() {
	if (!isSignature() || !filterMeta || !filterMeta.allowed) return '';
	var m = filterMeta, st = contractsState;
	// (509) Δικές μας λίστες αντί για <select>: λογότυπα παρόχων, αρχικά για
	// ανθρώπους/ομάδες, ✓ στην επιλεγμένη, αναζήτηση όταν είναι πολλές.
	function sel(key, label, all_, optText) {
		if (!all_.length && key !== 'provider') return '';
		var list = cfOptions(key);
		if (!list.length && !st[key]) return '';
		var allText = 'Όλ' + (key === 'group' ? 'ες' : 'οι');
		var cur = st[key] ? (all_.filter(function (x) { return x.id === st[key]; })[0] || null) : null;
		function opt(x) {
			var on = x ? st[key] === x.id : !st[key];
			return '<button type="button" role="option" class="sig-pick__o' + (on ? ' is-sel' : '') + '" aria-selected="' + (on ? 'true' : 'false') + '"' +
				' data-pick-val="' + (x ? x.id : 0) + '" data-pick-text="' + esc(cfNorm(x ? x.name : allText)) + '">' +
				cfMark(key, x) + '<span class="sig-pick__t">' + esc(x ? optText(x) : allText) + '</span>' +
				(on ? '<svg class="sig-pick__ck" viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg>' : '') + '</button>';
		}
		return '<div class="sig-cfp__f"><span class="sig-cfp__l" id="sig-cfl-' + key + '">' + esc(label) + '</span>' +
			'<div class="sig-pick" data-pick="' + key + '">' +
			'<button type="button" class="sig-pick__btn' + (st[key] ? ' is-on' : '') + '" data-pick-btn aria-haspopup="listbox" aria-expanded="false"' +
				' aria-labelledby="sig-cfl-' + key + '">' + cfMark(key, cur) +
				'<span class="sig-pick__v">' + esc(cur ? cur.name : allText) + '</span>' +
				'<svg class="sig-pick__dn" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>' +
			'<div class="sig-pick__menu" role="listbox" aria-labelledby="sig-cfl-' + key + '" data-pick-menu hidden>' +
				(list.length > 7 ? '<input type="search" class="sig-pick__q" data-pick-q placeholder="Αναζήτηση…" aria-label="Αναζήτηση">' : '') +
				opt(null) + list.map(opt).join('') + '</div></div></div>';
	}
	var fields = sel('group', 'ΟΜΑΔΑ', m.groups || [], function (g) { return g.name + (g.network ? ' (δίκτυο)' : ''); }) +
		sel('partner', 'ΣΥΝΕΡΓΑΤΗΣ', m.partners || [], function (p) {
			var pad = p.depth > 0 ? new Array(p.depth + 1).join('\u00a0\u00a0') + '↳ ' : '';
			return pad + p.name + (p.team ? ' (+' + p.team + ')' : '');
		}) +
		sel('seller', 'ΠΩΛΗΤΗΣ', m.sellers || [], function (u) { return u.name; }) +
		sel('provider', 'ΠΑΡΟΧΟΣ', m.providers || [], function (p) { return p.name; });
	var periods = Object.keys(PERIODS).map(function (k) {
		return '<button type="button" class="sig-cfp__p' + (st.period === k ? ' is-on' : '') + '" data-cf-period="' + k + '"' +
			' aria-pressed="' + (st.period === k ? 'true' : 'false') + '">' + esc(PERIODS[k]) + '</button>';
	}).join('');

	var chips = [];
	if (st.group) chips.push(['group', 'Ομάδα', cfName(m.groups, st.group)]);
	if (st.partner) chips.push(['partner', 'Συνεργάτης', cfName(m.partners, st.partner) + ' + δίκτυο']);
	if (st.seller) chips.push(['seller', 'Πωλητής', cfName(m.sellers, st.seller)]);
	if (st.provider) chips.push(['provider', 'Πάροχος', cfName(m.providers, st.provider)]);
	if (st.period) {
		chips.push(['period', st.basis === 'changed' ? 'Άλλαξαν' : 'Διάστημα',
			st.period === 'custom' ? fmtDay(st.from) + ' – ' + fmtDay(st.to) : PERIODS[st.period]]);
	}
	// (520) Καταχώρηση ή Άλλαξαν: τι μετρά το διάστημα.
	var basis = '<span class="sig-cfp__basis" role="group" aria-label="Το διάστημα μετρά">' +
		[['', 'Καταχώρηση'], ['changed', 'Άλλαξαν']].map(function (o) {
			var on = (st.basis || '') === o[0];
			return '<button type="button" class="' + (on ? 'is-on' : '') + '" data-cf-basis="' + o[0] + '" aria-pressed="' + (on ? 'true' : 'false') + '">' +
				esc(o[1]) + '</button>';
		}).join('') + '</span>';

	return '<div class="sig-cfwrap">' +
		(chips.length
			? '<div class="sig-cfchips">' + chips.map(function (c) {
				return '<span class="sig-cfchip"><span class="sig-cfchip__k">' + esc(c[1]) + '</span>' + esc(c[2]) +
					'<button type="button" class="sig-cfchip__x" data-cf-x="' + c[0] + '" aria-label="Αφαίρεση φίλτρου ' + esc(c[1]) + '">×</button></span>';
			}).join('') + '<button type="button" class="sig-cfchips__clear" data-cf-clear>Καθαρισμός</button></div>'
			: '') +
		'<div class="sig-cfp" role="dialog" aria-label="Φίλτρα" data-cf-pop' + (cfOpen ? '' : ' hidden') + '>' +
			'<div class="sig-cfp__h"><strong>Φίλτρα</strong><button type="button" class="sig-cfp__close" data-cf-close aria-label="Κλείσιμο">×</button></div>' +
			'<div class="sig-cfp__grid">' + fields + '</div>' +
			'<div class="sig-cfp__f"><div class="sig-cfp__lrow"><span class="sig-cfp__l">ΔΙΑΣΤΗΜΑ</span>' + basis + '</div>' +
				'<div class="sig-cfp__seg">' + periods + '</div>' +
			(st.period === 'custom'
				? '<div class="sig-cfp__dates"><input type="date" class="sig-cfp__date" data-cf-date="from" aria-label="Από" value="' + esc(st.from) + '">' +
					'<span aria-hidden="true">–</span><input type="date" class="sig-cfp__date" data-cf-date="to" aria-label="Έως" value="' + esc(st.to) + '"></div>'
				: '') + '</div>' +
			'<div class="sig-cfp__foot"><button type="button" class="sig-cfp__clear" data-cf-clear>Καθαρισμός</button>' +
			'<button type="button" class="sig-cfp__done" data-cf-close>Κλείσιμο</button></div>' +
		'</div></div>';
}

/* Ένας ακροατής για κλικ έξω/Esc, όχι ένας ανά φόρτωση. */
var cfDocWired = false;

function cfSetOpen(view, open) {
	cfOpen = open;
	var pop = view.querySelector('[data-cf-pop]'), btn = view.querySelector('[data-cf-open]');
	if (pop) pop.hidden = !open;
	if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
	if (open && pop) { var first = pop.querySelector('select, button'); if (first) first.focus({ preventScroll: true }); }
}

/* (509) Οι λίστες των φίλτρων: άνοιγμα κάτω από το κουμπί, βελάκια/Enter/Esc,
 * αναζήτηση. Esc κλείνει μόνο τη λίστα, όχι το πάνελ. */
function wirePickers(view, choose) {
	var pop = view.querySelector('[data-cf-pop]');
	function closeAll(except) {
		view.querySelectorAll('[data-pick]').forEach(function (p) {
			if (p === except) return;
			var m = p.querySelector('[data-pick-menu]');
			if (m) m.hidden = true;
			p.querySelector('[data-pick-btn]').setAttribute('aria-expanded', 'false');
		});
	}
	function items(menu) {
		return Array.prototype.filter.call(menu.querySelectorAll('[data-pick-val]'), function (o) { return !o.hidden; });
	}
	view.querySelectorAll('[data-pick]').forEach(function (p) {
		var btn = p.querySelector('[data-pick-btn]'), menu = p.querySelector('[data-pick-menu]'), q = p.querySelector('[data-pick-q]');
		function open() {
			closeAll(p);
			menu.hidden = false;
			btn.setAttribute('aria-expanded', 'true');
			if (pop) {
				var pr = pop.getBoundingClientRect(), br = btn.getBoundingClientRect();
				menu.style.top = (br.bottom - pr.top + pop.scrollTop + 6) + 'px';
				// Όσο χωράει κάτω από το κουμπί (όχι λιγότερο από 200px· κυλά μέσα).
				menu.style.maxHeight = Math.max(200, Math.min(330, window.innerHeight - br.bottom - 16)) + 'px';
			}
			var sel = menu.querySelector('.is-sel') || items(menu)[0];
			(q || sel).focus({ preventScroll: true });
			if (sel && sel.scrollIntoView) sel.scrollIntoView({ block: 'nearest' });
		}
		function close(focusBtn) { menu.hidden = true; btn.setAttribute('aria-expanded', 'false'); if (focusBtn) btn.focus(); }
		btn.addEventListener('click', function () { if (menu.hidden) open(); else close(false); });
		btn.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); open(); }
		});
		menu.addEventListener('click', function (e) {
			var o = e.target.closest('[data-pick-val]');
			if (!o) return;
			close(false);
			choose(p.getAttribute('data-pick'), parseInt(o.getAttribute('data-pick-val'), 10) || 0);
		});
		menu.addEventListener('keydown', function (e) {
			var list = items(menu), i = list.indexOf(document.activeElement);
			if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(true); return; }
			if (e.key === 'ArrowDown') { e.preventDefault(); (list[i + 1] || list[0] || btn).focus(); }
			if (e.key === 'ArrowUp') { e.preventDefault(); if (i <= 0 && q) q.focus(); else (list[i - 1] || list[list.length - 1]).focus(); }
			if (e.key === 'Tab') close(false);
		});
		if (q) q.addEventListener('input', function () {
			var t = cfNorm(q.value.trim());
			menu.querySelectorAll('[data-pick-val]').forEach(function (o) {
				o.hidden = !!t && o.getAttribute('data-pick-text').indexOf(t) === -1;
			});
		});
	});
	if (pop) pop.addEventListener('mousedown', function (e) {
		if (!e.target.closest('[data-pick]')) closeAll(null);
	});
}

function wireFilterBar(view) {
	function apply() { contractsState.page = 1; if (cfActive()) setScope('team'); loadContracts(); }
	var openBtn = view.querySelector('[data-cf-open]');
	if (openBtn) openBtn.addEventListener('click', function () { cfSetOpen(view, !cfOpen); });
	view.querySelectorAll('[data-cf-close]').forEach(function (b) {
		b.addEventListener('click', function () { cfSetOpen(view, false); if (openBtn) openBtn.focus(); });
	});
	if (!cfDocWired) {
		cfDocWired = true;
		document.addEventListener('mousedown', function (e) {
			if (!cfOpen || !e.target.closest || e.target.closest('[data-cf-pop], [data-cf-open]')) return;
			var v = document.querySelector('[data-cf-pop]');
			cfSetOpen(document, false);
		});
		document.addEventListener('keydown', function (e) {
			if (e.key !== 'Escape' || !cfOpen) return;
			cfSetOpen(document, false);
			var b = document.querySelector('[data-cf-open]'); if (b) b.focus();
		});
	}
	wirePickers(view, function (key, val) {
		contractsState[key] = val;
		cfPrune(key);
		apply();
	});
	view.querySelectorAll('[data-cf-period]').forEach(function (b) {
		b.addEventListener('click', function () {
			var p = b.getAttribute('data-cf-period');
			if (p === contractsState.period) return;
			contractsState.period = p;
			if (p !== 'custom') { contractsState.from = ''; contractsState.to = ''; }
			apply();
		});
	});
	view.querySelectorAll('[data-cf-basis]').forEach(function (b) {
		b.addEventListener('click', function () {
			var v = b.getAttribute('data-cf-basis');
			if (v === (contractsState.basis || '')) return;
			contractsState.basis = v;
			// Χωρίς διάστημα ο διακόπτης δεν φιλτράρει: «Άλλαξαν» σημαίνει «Άλλαξαν σήμερα».
			if (v === 'changed' && !contractsState.period) contractsState.period = 'today';
			apply();
		});
	});
	view.querySelectorAll('[data-cf-date]').forEach(function (el) {
		el.addEventListener('change', function () {
			// (519) Μισογραμμένη ημερομηνία (έτος 0002, 0020...) δεν στέλνεται.
			if (el.value && !/^(19|20)\d\d-\d\d-\d\d$/.test(el.value)) return;
			contractsState[el.getAttribute('data-cf-date')] = el.value;
			apply();
		});
	});
	view.querySelectorAll('[data-cf-x]').forEach(function (b) {
		b.addEventListener('click', function () {
			var k = b.getAttribute('data-cf-x');
			if (k === 'period') { contractsState.period = ''; contractsState.from = ''; contractsState.to = ''; contractsState.basis = ''; } else contractsState[k] = 0;
			apply();
		});
	});
	view.querySelectorAll('[data-cf-clear]').forEach(function (clr) {
		clr.addEventListener('click', function () {
			CF_KEYS.forEach(function (k) { contractsState[k] = 0; });
			contractsState.period = ''; contractsState.from = ''; contractsState.to = ''; contractsState.basis = '';
			apply();
		});
	});
}

/* Ορίζει το φίλτρο κατάστασης από ΕΞΩ, χωρίς να φορτώσει.
 *
 * Το καλεί το κέλυφος όταν πατηθεί ένα KPI του dashboard που ξέρει ποια
 * κατάσταση δείχνει. Δεν φορτώνει μόνο του επίτηδες: το go('contracts') που
 * ακολουθεί είναι που φορτώνει, και δύο fetch για ένα κλικ είναι σπατάλη σε
 * σύστημα με 20-40 ταυτόχρονες αιτήσεις. */
/* (458) Ο συνεργάτης της αίτησης, με την επωνυμία του όπου έχει. */
function ownerLine(r) {
	return [r.partner_name || '—', r.partner_company].filter(Boolean).join(' · ');
}

export function setContractsFilter(status, q) {
	contractsState.status = typeof status === 'string' ? status : '';
	// q προαιρετικό — προστέθηκε 25/08 (build queue 08) για το
	// openCustomerContracts(): οι προϋπάρχουσες κλήσεις με ένα όρισμα (τα KPI
	// του dashboard) συνεχίζουν να αφήνουν την αναζήτηση όπως ήταν.
	if (typeof q === 'string') contractsState.q = q;
	contractsState.reason = '';
	contractsState.reasonLabel = '';
	contractsState.page = 1;
}

/* (342) Από την κάρτα «Γιατί χάνουμε αιτήσεις»: όσες πήραν αυτόν τον λόγο
 * τις τελευταίες 90 μέρες. Φαίνεται ως φίλτρο που κλείνει με ×. */
export function setContractsReason(reason, label) {
	setContractsFilter('', '');
	contractsState.reason = reason || '';
	contractsState.reasonLabel = label || '';
}

/* (386b) Το φίλτρο της λίστας στη διεύθυνση (`#contracts?status=…&page=2`),
 * ώστε η ανανέωση και το «πίσω» από μια αίτηση να δείχνουν την ίδια λίστα.
 * Κατάσταση, λόγος, σελίδα και «Δικά μου/Ομάδας» -- ΟΧΙ η αναζήτηση: εκεί
 * γράφονται ονόματα και ΑΦΜ, που δεν πρέπει να μένουν στο ιστορικό του
 * browser (GDPR). */
export function contractsHash() {
	var parts = [];
	if (contractsState.status) parts.push('status=' + encodeURIComponent(contractsState.status));
	if (contractsState.reason) {
		parts.push('reason=' + encodeURIComponent(contractsState.reason));
		if (contractsState.reasonLabel) parts.push('rl=' + encodeURIComponent(contractsState.reasonLabel));
	}
	if (contractsState.page > 1) parts.push('page=' + contractsState.page);
	// (503) Τα φίλτρα με κωδικούς, όχι ονόματα.
	CF_KEYS.forEach(function (k) { if (contractsState[k] > 0) parts.push(k + '=' + contractsState[k]); });
	if (contractsState.period) parts.push('period=' + encodeURIComponent(contractsState.period));
	if (contractsState.period && contractsState.basis === 'changed') parts.push('basis=changed');
	if (contractsState.period === 'custom') {
		if (contractsState.from) parts.push('from=' + encodeURIComponent(contractsState.from));
		if (contractsState.to) parts.push('to=' + encodeURIComponent(contractsState.to));
	}
	// Πάντα γραμμένο: η προεπιλογή διαφέρει ανά ρόλο (Back office → «Ομάδας»).
	parts.push('scope=' + (scope() === 'team' ? 'team' : 'own'));
	return 'contracts?' + parts.join('&');
}

/** Το αντίστροφο του contractsHash(): από το κομμάτι μετά το «?». */
export function setContractsFromHash(query) {
	var get = function (k) {
		var m = new RegExp('(?:^|&)' + k + '=([^&]*)').exec(String(query || ''));
		if (!m) return '';
		try { return decodeURIComponent(m[1]); } catch (e) { return ''; }
	};
	contractsState.status = get('status');
	contractsState.reason = get('reason');
	contractsState.reasonLabel = contractsState.reason ? get('rl') : '';
	contractsState.page = Math.max(1, parseInt(get('page'), 10) || 1);
	CF_KEYS.forEach(function (k) { contractsState[k] = parseInt(get(k), 10) || 0; });
	contractsState.period = PERIODS.hasOwnProperty(get('period')) ? get('period') : '';
	contractsState.from = contractsState.period === 'custom' ? get('from') : '';
	contractsState.to = contractsState.period === 'custom' ? get('to') : '';
	contractsState.basis = contractsState.period && get('basis') === 'changed' ? 'changed' : '';
	var sc = get('scope');
	if (sc) setScope(sc === 'team' ? 'team' : 'own');
}

function syncHash() {
	var app = document.getElementById('ecrm-app');
	if (!app || app.getAttribute('data-view') !== 'contracts') return;
	var want = '#' + contractsHash();
	// replace, όχι push: ένα κλικ σε καρτέλα φίλτρου δεν είναι «σελίδα» για το back.
	if (location.hash !== want) { try { history.replaceState({ v: want.slice(1) }, '', want); } catch (e) {} }
}

// (519) Κάθε φόρτωση παίρνει αριθμό· απάντηση παλιότερου αιτήματος δεν
// ζωγραφίζεται. Αλλιώς γρήγορα κλικ στα φίλτρα (ή ημερομηνία που γράφεται
// ψηφίο-ψηφίο: 0002, 0020, 0202, 2026) άφηναν στην οθόνη τη λίστα ενός
// προηγούμενου φίλτρου, αν εκείνη η απάντηση ερχόταν τελευταία.
var listSeq = 0;

export function loadContracts() {
	var view = viewEl('contracts');
	var seq = ++listSeq;
	syncHash();
	var range = periodRange();
	var url = api('/contracts') + '?status=' + encodeURIComponent(contractsState.status) + '&q=' + encodeURIComponent(contractsState.q) + '&scope=' + encodeURIComponent(scope()) +
		(contractsState.reason ? '&reason=' + encodeURIComponent(contractsState.reason) : '') +
		CF_KEYS.map(function (k) { return contractsState[k] > 0 ? '&' + k + '=' + contractsState[k] : ''; }).join('') +
		(range[0] ? '&from=' + encodeURIComponent(range[0]) : '') + (range[1] ? '&to=' + encodeURIComponent(range[1]) : '') +
		(contractsState.period && contractsState.basis === 'changed' ? '&basis=changed' : '');
	// (503) Οι επιλογές των φίλτρων, μία φορά (μόνο στη νέα εμφάνιση).
	var meta = filterMeta !== null || !isSignature()
		? Promise.resolve(filterMeta)
		: fetch(api('/contracts/filters'), { headers: H() }).then(function (r) { return r.json(); })
			.then(function (m) { filterMeta = m && m.ok ? m : { allowed: false }; return filterMeta; })
			.catch(function () { filterMeta = { allowed: false }; return filterMeta; });
	Promise.all([fetch(url, { headers: H() }).then(function (r) { return r.json(); }), meta])
		.then(function (res) { if (seq === listSeq) renderContracts(view, res[0]); })
		.catch(function () { if (seq === listSeq) view.innerHTML = '<div class="ecrm-card"><div class="ecrm-empty">Σφάλμα φόρτωσης.</div></div>'; });
}

var expandCache = {};
function loadExpand(id, view, target) {
	var box = target || view.querySelector('[data-exppanel="' + id + '"]');
	if (!box) return;
	if (expandCache[id]) { box.innerHTML = expandPanel(expandCache[id], view); bindExpand(box, expandCache[id], view); return; }
	fetch(api('/contracts/' + id), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (d) {
			if (!d || !d.ok) { box.innerHTML = '<div class="ecrm-empty">Σφάλμα φόρτωσης.</div>'; return; }
			expandCache[id] = d.contract || d;
			box.innerHTML = expandPanel(expandCache[id], view);
			bindExpand(box, expandCache[id], view);
		})
		.catch(function () { box.innerHTML = '<div class="ecrm-empty">Σφάλμα δικτύου.</div>'; });
}

function expandPanel(c, view) {
	var statuses = (window.ECRM && ECRM.statuses) || {};
	var stLabel = statuses[c.status] || c.status;
	var name = c.company_name || ((c.first_name || '') + ' ' + (c.last_name || '')).trim() || '—';
	var mobile = c.mobile || c.phone || '';
	var dl = function (l, v) { return '<div class="ecrm-tr"><span>' + l + '</span><b>' + (v ? esc(v) : '—') + '</b></div>'; };

	var banner =
		'<div class="ecrm-expbanner ecrm-expbanner--' + esc(c.status) + '">' +
		'<span class="ecrm-expbanner__ico">' + (c.status === 'draft' ? '<svg class="ecrm-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/></svg>' : (c.status === 'cancelled' || c.status === 'terminated' ? '✕' : '!')) + '</span>' +
		'<div><div class="ecrm-expbanner__eyebrow">' + esc(up(stLabel)) + '</div>' +
		'<div class="ecrm-expbanner__title">' + esc(stLabel) + ' για ' + esc(name) + '</div>' +
		'<div class="ecrm-expbanner__sub">Δημιουργήθηκε: <b>' + fmtDate(c.created_at) + '</b> · Αριθμός συμβολαίου: <b>' + esc(c.code || '—') + '</b></div></div>' +
		providerRemark(c) + '</div>';

	var cards =
		'<div class="ecrm-expcards">' +
		'<div class="ecrm-card"><div class="ecrm-step">Στοιχεία πελάτη</div>' + dl('Ονοματεπώνυμο', name) + dl('ΑΦΜ', c.afm) + dl('Κινητό', mobile) + '</div>' +
		// Ίδιο θέμα με το (112) στο ecrm-view-detail.js, εδώ στο πλαϊνό
		// «άνοιγμα» της λίστας: καμία φόρμα Orizon δεν συλλέγει ΗΚΑΣΠ/Παροχή
		// ή Τιμολόγιο — δύο γραμμές πάντα «—» σε κάθε αίτηση κινητής, με
		// τίτλο «Παροχή» που δεν έχει καν νόημα όταν δεν μένει τίποτα άλλο.
		'<div class="ecrm-card"><div class="ecrm-step">' +
		(c.energy_type === 'mobile' ? 'Πάροχος' : 'Παροχή') + '</div>' +
		(c.energy_type !== 'mobile'
			? dl('ΗΚΑΣΠ/Παροχή', c.supply_number) + dl('Τιμολόγιο', c.invoice_code)
			: '') +
		dl('Πάροχος', c.provider_name) + '</div>' +
		'<div class="ecrm-card"><div class="ecrm-step">Tracking</div>' + dl('Ημ. δημιουργίας', fmtDate(c.created_at)) + dl('Ημ. Thalis', '') + dl('Ημ. Εκπροσώπησης', '') + dl('Ημ. Τερματισμού', '') + dl('Τελ. ενημέρωση', fmtDate(c.updated_at)) + '</div>' +
		'</div>';

	var phone = mobile || c.phone || '';
	var email = c.email || '';
	var viberNum = (phone || '').replace(/[^0-9+]/g, '');
	if (viberNum && viberNum.charAt(0) !== '+') { viberNum = '+30' + viberNum.replace(/^0+/, ''); }
	var actions = '<div class="ecrm-expactions">' +
		// Η καρτέλα της αίτησης (κατάσταση, ιστορικό, PDF). Στο κινητό το
		// πάτημα της κάρτας την ανοίγει εδώ αντί να πάει στην καρτέλα, οπότε
		// χωρίς αυτό το κουμπί δεν υπήρχε δρόμος για αλλαγή κατάστασης (14/10).
		'<button type="button" class="ecrm-btn ecrm-btn--primary ecrm-btn--sm" data-exp-open>Καρτέλα · αλλαγή κατάστασης</button>' +
		'<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-exp-edit>' + svgIcon('edit') + ' Επεξεργασία</button>' +
		(phone ? '<a class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" href="tel:' + esc(phone) + '">' + svgIcon('phone') + ' Κάλεσε</a>' : '') +
		(viberNum ? '<a class="ecrm-btn ecrm-btn--viber ecrm-btn--sm" href="viber://chat?number=' + encodeURIComponent(viberNum) + '" target="_blank" rel="noopener">' + svgIcon('viber') + ' Viber</a>' : '') +
		(email ? '<a class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" href="mailto:' + esc(email) + '">' + svgIcon('mail') + ' Email</a>' : '') +
		// (191) Ίδιο κριτήριο διαγραφής με την καρτέλα αίτησης: ο server
		// (DeletionGate) αρνείται μόνο ό,τι υπογράφηκε ΠΟΤΕ, όχι ό,τι έχει
		// τρέχον status διαφορετικό από draft -- πριν έδειχνε το κουμπί ΜΟΝΟ
		// σε πρόχειρο, οπότε μια αίτηση «Σε επεξεργασία» που ποτέ δεν
		// υπογράφηκε δεν είχε ΚΑΜΙΑ επιλογή διαγραφής από εδώ.
		(can('ecrm_delete_contract') ? '<button type="button" class="ecrm-btn ecrm-btn--danger ecrm-btn--sm" data-exp-del>' + svgIcon('trash') + ' Διαγραφή</button>' : '') +
		'</div>';

	return banner + boCard(c) + cards + actions;
}

/* (517) «Παρατηρήσεις Back office» πρώτες στο πλαϊνό: η τελευταία ως
 * συννεφάκι, πόσες παλαιότερες (ανοίγουν), και για τον Back office γραφή με
 * Enter ή με έτοιμες φράσεις. Οι υπόλοιποι τη βλέπουν μόνο. */
var BO_QUICK = ['Λείπει ταυτότητα', 'Λείπει λογαριασμός', 'Λείπουν ενδείξεις', 'Καλέστε τον πελάτη'];

function boHistory(c) {
	return (c.events || []).filter(function (e) { return e.type === 'remark_backoffice'; })
		.sort(function (a, b) { return String(b.created_at).localeCompare(String(a.created_at)); });
}

function boCard(c) {
	var r = c.remarks;
	if (!r || !isSignature()) return '';
	var list = boHistory(c);
	var cur = r.backoffice;
	if (!cur && !r.can_backoffice) return '';
	var older = list.slice(1);
	var bubble = cur
		? '<div class="sig-bo__msg">' + esc(cur.text) + '<small>' + esc(cur.actor || '') + ' · ' + esc(fmtStamp(cur.created_at)) + '</small></div>'
		: '<div class="sig-bo__msg is-none">Καμία παρατήρηση ακόμα.</div>';
	var hist = older.length
		? '<details class="sig-bo__old"><summary>' + older.length + (older.length === 1 ? ' παλαιότερη' : ' παλαιότερες') + '</summary><ul>' +
			older.map(function (e) {
				return '<li>' + esc(e.message || '') + '<small>' + esc(e.actor || '') + ' · ' + esc(fmtStamp(e.created_at)) + '</small></li>';
			}).join('') + '</ul></details>'
		: '';
	var write = r.can_backoffice
		? '<div class="sig-bo__quick">' + BO_QUICK.map(function (q) {
			return '<button type="button" data-bo-quick="' + esc(q) + '">+ ' + esc(q) + '</button>';
		}).join('') + '</div>' +
		'<div class="sig-bo__in"><input type="text" maxlength="' + esc(String(r.max || 1000)) + '" data-bo-text placeholder="Νέα παρατήρηση…" aria-label="Νέα παρατήρηση Back office">' +
		'<button type="button" data-bo-save>Αποθήκευση</button></div>'
		: '';
	return '<div class="sig-bo" data-bo>' +
		'<div class="sig-bo__h"><span class="sig-bo__ic" aria-hidden="true">✎</span><b>Παρατηρήσεις Back office</b>' +
		'<small>τη βλέπει και ο συνεργάτης</small></div>' + bubble + hist + write + '</div>';
}

function bindBo(box, c, view) {
	var input = box.querySelector('[data-bo-text]');
	var save = box.querySelector('[data-bo-save]');
	if (!input || !save) return;
	box.querySelectorAll('[data-bo-quick]').forEach(function (b) {
		b.addEventListener('click', function () {
			var q = b.getAttribute('data-bo-quick');
			input.value = input.value.trim() ? input.value.trim() + '. ' + q : q;
			input.focus();
		});
	});
	input.addEventListener('keydown', function (e) {
		if (e.key === 'Enter') { e.preventDefault(); save.click(); }
	});
	save.addEventListener('click', function () {
		var text = input.value.trim();
		if (!text) { toast('Γράψε μια παρατήρηση.', false); input.focus(); return; }
		save.disabled = true;
		saveBoRemark(c.id, text).then(function (res) {
			save.disabled = false;
			if (!res || !res.ok) { toast((res && res.error) || 'Αποτυχία.', false); return; }
			var cur = res.remarks && res.remarks.backoffice;
			c.remarks.backoffice = cur;
			c.events = c.events || [];
			if (cur) c.events.unshift({ id: cur.id, type: 'remark_backoffice', message: cur.text, actor: cur.actor, created_at: cur.created_at });
			var el = box.querySelector('[data-bo]');
			if (el) {
				var tmp = document.createElement('div');
				tmp.innerHTML = boCard(c);
				if (tmp.firstChild) { el.replaceWith(tmp.firstChild); bindBo(box, c, view); }
			}
			markRowBo(view, c.id, cur ? cur.text : '');
			toast('Η παρατήρηση αποθηκεύτηκε.');
		}).catch(function () { save.disabled = false; toast('Σφάλμα δικτύου.', false); });
	});
}

function saveBoRemark(id, text) {
	return fetch(api('/contracts/' + id + '/remarks'), {
		method: 'POST',
		headers: Object.assign({ 'Content-Type': 'application/json' }, H()),
		body: JSON.stringify({ kind: 'backoffice', text: text }),
	}).then(function (r) { return r.json(); });
}

function markRowBo(view, id, text) {
	var row = view && view.querySelector('.sig-crow[data-id="' + id + '"] .sig-crow__who small');
	if (!row) return;
	var old = row.querySelector('.sig-crow__bo');
	if (old) old.remove();
	if (!text) return;
	var tmp = document.createElement('span');
	tmp.innerHTML = boChip(text);
	if (tmp.firstChild) row.insertBefore(tmp.firstChild, row.firstChild);
}

function bindExpand(box, c, view) {
	bindBo(box, c, view);
	var open = box.querySelector('[data-exp-open]');
	if (open) open.addEventListener('click', function () { openDetail(c.id); });
	var edit = box.querySelector('[data-exp-edit]');
	if (edit) edit.addEventListener('click', function () { openEdit(c); });
	var del = box.querySelector('[data-exp-del]');
	if (del) del.addEventListener('click', function () {
		var b = this;

		function doDelete() {
			b.disabled = true;
			fetch(api('/contracts/' + c.id), { method: 'DELETE', headers: H() })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (d && d.ok) { toast('Διαγράφηκε.'); delete expandCache[c.id]; loadContracts(); }
					// build queue #15: ίδιο σκεπτικό με το ecrm-view-detail.js
					// -- η δεύτερη πύλη ανοίγει μόνο μετά την άρνηση, μόνο
					// για admin, ξαναελέγχεται στον server.
					else if (d && d.code === 'was_signed' && window.ECRM && window.ECRM.isAdmin) {
						b.disabled = false;
						offerForceDelete(c, b);
					}
					else { toast((d && d.error) || 'Αποτυχία.', false); b.disabled = false; }
				})
				.catch(function () { toast('Σφάλμα δικτύου.', false); b.disabled = false; });
		}

		function offerForceDelete(c, b) {
			var hasCode = !!c.code;
			confirmTypedWithReason({
				eyebrow: 'Παράκαμψη admin',
				expect: hasCode ? String(c.code) : String(c.id),
				expectLabel: hasCode ? 'Πληκτρολόγησε τον κωδικό της αίτησης' : 'Πληκτρολόγησε τον αριθμό της αίτησης',
				reasonLabel: 'Γιατί χρειάζεται να διαγραφεί αυτή η υπογεγραμμένη σύμβαση;',
				title: 'Οριστική διαγραφή υπογεγραμμένης — ' + (c.code || ('#' + c.id)),
				lead: ['Αυτή η σύμβαση ', { b: 'υπογράφηκε' }, '. Η κανονική διαγραφή την αρνείται εσκεμμένα. Ως admin μπορείς να προχωρήσεις, αλλά η ενέργεια είναι ', { b: 'οριστική' }, ' και καταγράφεται μόνιμα ποιος, πότε και γιατί.'],
				confirm: 'Οριστική διαγραφή (admin)',
				onConfirm: function (reason) { doForceDelete(c, b, reason); },
			});
		}

		function doForceDelete(c, b, reason) {
			b.disabled = true;
			fetch(api('/contracts/' + c.id + '/force'), {
				method: 'DELETE',
				headers: Object.assign({ 'Content-Type': 'application/json' }, H()),
				body: JSON.stringify({ reason: reason }),
			})
				.then(function (r) { return r.json(); })
				.then(function (d) { if (d && d.ok) { toast('Διαγράφηκε.'); delete expandCache[c.id]; loadContracts(); } else { toast((d && d.error) || 'Αποτυχία.', false); b.disabled = false; } })
				.catch(function () { toast('Σφάλμα δικτύου.', false); b.disabled = false; });
		}

		// (191) Ίδια πύλη με το ecrm-view-detail.js: πρόχειρο δεν έχει έγγραφα
		// ούτε υπογραφή -- απλό confirm() αρκεί. Οτιδήποτε άλλο περνάει από
		// πληκτρολόγηση κωδικού, ίδιο confirmTyped() dialog με την καρτέλα.
		if (c.status === 'draft') {
			if (!confirm('Διαγραφή πρόχειρης σύμβασης; Δεν αναιρείται.')) return;
			doDelete();
			return;
		}

		var hasCode = !!c.code;
		confirmTyped({
			expect: hasCode ? String(c.code) : String(c.id),
			expectLabel: hasCode ? 'Πληκτρολόγησε τον κωδικό της αίτησης' : 'Πληκτρολόγησε τον αριθμό της αίτησης',
			title: 'Διαγραφή αίτησης ' + (c.code || ('#' + c.id)),
			lead: ['Η ενέργεια είναι ', { b: 'οριστική' }, ' και θα διαγράψει και τα σχετικά έγγραφα και τις ', { b: 'υπογραφές' }, '.'],
			confirm: 'Οριστική διαγραφή',
			onConfirm: doDelete,
		});
	});
}

/* Δύο γραμμές σε ένα κελί — η μορφή του UX kit (A2). Ο λόγος δεν είναι
 * αισθητικός: έντεκα στήλες δεν χωράνε σε καμία οθόνη χωρίς οριζόντιο σκρολ,
 * και ό,τι δεν χωράει δεν διαβάζεται. Πάροχος+πρόγραμμα, πελάτης+ταυτότητα,
 * παροχή+τιμολόγιο γίνονται τρία κελιά αντί για έξι στήλες. ΚΑΝΕΝΑ δεδομένο δεν
 * χάνεται· αλλάζει μόνο πού κάθεται. */
function person(main, sub, cls) {
	return '<span class="ecrm-person"><strong' + (cls ? ' class="' + cls + '"' : '') + '>' +
		esc(main || '—') + '</strong><span>' + esc(sub || '—') + '</span></span>';
}

/* Η δεύτερη γραμμή του πελάτη: ΑΦΜ και αριθμός συμβολαίου, όπως στο kit.
 *
 * Ο ΑΦΜ γράφεται ΜΑΣΚΑΡΙΣΜΕΝΟΣ, με τα τέσσερα τελευταία ψηφία. Δεν είναι θέμα
 * δικαιωμάτων — ο πλήρης ΑΦΜ ταξιδεύει ΗΔΗ στην απάντηση του /contracts
 * (SELECT cu.afm — ContractQueries::search) και φαίνεται ολόκληρος στο
 * άνοιγμα της γραμμής και στη λεπτομέρεια. Είναι θέμα ΠΟΣΟΤΗΤΑΣ: η
 * λεπτομέρεια δείχνει ΕΝΑΝ ΑΦΜ, η λίστα εικοσιπέντε — και μια φωτογραφία
 * οθόνης ή ένας περαστικός τους παίρνει όλους μαζί. Τα τέσσερα ψηφία αρκούν
 * για να αναγνωρίσει ο συνεργάτης τη γραμμή του. */
function subLine(r) {
	var afm  = r.afm ? String(r.afm) : '';
	var out  = afm ? esc('ΑΦΜ ' + (afm.length > 4 ? '••••' + afm.slice(-4) : afm)) : '';
	// Ο κωδικός δεν σπάει στη μέση, και στο κινητό πάει σε δική του γραμμή
	// (βλ. .ecrm-sub-code / .ecrm-sub-sep στο ecrm-app.css). Επιστρέφει HTML,
	// ήδη escaped, για το personHtml().
	if (r.code) out += (out ? '<span class="ecrm-sub-sep"> · </span>' : '') + '<span class="ecrm-sub-code">#' + esc(r.code) + '</span>';
	return out;
}

function personHtml(main, subHtml) {
	return '<span class="ecrm-person"><strong>' + esc(main || '—') + '</strong><span>' + (subHtml || '—') + '</span></span>';
}

/* Η μία λέξη που λέει τι χρειάζεται η γραμμή — και κυρίως ΠΟΙΟΣ έχει τη μπάλα.
 *
 * Ο χάρτης δεν είναι καινούριος: το ecrm-view-dashboard.js τον τρέχει ήδη για τη
 * λίστα «Τι χρειάζεται εσένα», με τις ίδιες λέξεις. Εδώ επεκτείνεται και στις
 * δώδεκα καταστάσεις αντί για τρεις.
 *
 * `quiet` σημαίνει «δεν περιμένει εσένα». Γράφεται πιο σβηστά ώστε το μάτι να
 * πέφτει στις γραμμές που περιμένουν — αυτό είναι όλο το νόημα της ουράς. Το
 * routed είναι quiet για τον ίδιο λόγο που λείπει από το dashboard, γραμμένο στο
 * DashboardAttentionTest: εκεί η μπάλα είναι στον πάροχο.
 *
 * Το κουμπί ΔΕΝ κάνει τίποτα δικό του. Αφήνεται να ανέβει στο κλικ της γραμμής,
 * που ήδη καλεί openDetail — μηδέν νέα λειτουργία, μηδέν δεύτερος δρόμος. */
function primaryAction(status) {
	switch (status) {
		case 'draft':              return { txt: 'Συνέχεια',      quiet: false };
		case 'presale':            return { txt: 'Δικαιολογητικά', quiet: false };
		case 'registration':       return { txt: 'Για υπογραφή',  quiet: false }; // (354)
		case 'awaiting_signature': return { txt: 'Υπενθύμιση',    quiet: false };
		case 'pending_issue':
		case 'debt':               return { txt: 'Άνοιγμα',       quiet: false };
		case 'active':
		case 'cancelled':          return { txt: 'Άνοιγμα',       quiet: true };
		default:                   return { txt: 'Παρακολούθηση', quiet: true };
	}
}

/* ═══ (353c) «Signature»: ο επιθεωρητής ═══════════════════════════════════
 * Με τη νέα εμφάνιση (διαχειριστής, σε δοκιμή), σε υπολογιστή, το πάτημα σε
 * γραμμή ΔΕΝ φεύγει από τη λίστα: ανοίγει δεξιά ένα πάνελ με ό,τι δείχνει και
 * το «+» της γραμμής (στοιχεία, πάροχος, κουμπιά, «Καρτέλα · αλλαγή
 * κατάστασης»). Η λίστα, τα φίλτρα και οι μαζικές ενέργειες μένουν όπως είναι.
 * Στο κινητό δεν αλλάζει τίποτα. docs/UI-REDESIGN-PREMIUM.html. */
function isSignature() {
	var app = document.getElementById('ecrm-app');
	return !!app && app.getAttribute('data-ui') === 'signature';
}

/* (353f) Οι αιτήσεις ως κάρτες, ομαδοποιημένες ανά μέρα της τελευταίας
 * αλλαγής: Σήμερα, Χθες, Αυτή την εβδομάδα, Παλιότερα. Η σειρά είναι αυτή
 * που στέλνει ήδη ο server· εδώ μπαίνουν μόνο οι επικεφαλίδες. Ίδιες κλάσεις
 * (.ecrm-rowlink, .ecrm-rowcheck, data-checkall) με τον πίνακα, οπότε η
 * επιλογή πολλών, η μαζική μπάρα και το πάτημα δουλεύουν όπως πριν.
 * docs/UI-REDESIGN-NEW-SKELETON.html. */
function sigDayGroup(updated) {
	var t = new Date(String(updated || '').replace(' ', 'T'));
	if (isNaN(t.getTime())) return 'Παλιότερα';
	var today = new Date(); today.setHours(0, 0, 0, 0);
	var day = new Date(t.getTime()); day.setHours(0, 0, 0, 0);
	var diff = Math.round((today - day) / 86400000);
	// (498) «Άλλαξαν …»: η ομάδα είναι η τελευταία αλλαγή, όχι η δημιουργία.
	// Με σκέτο «Σήμερα» διαβαζόταν ως «νέες σήμερα» και δεν ταίριαζε με την
	// «Ομάδα τώρα», που μετρά όσες φτιάχτηκαν σήμερα (ιδιοκτήτης 15/12/2026).
	if (diff <= 0) return SIG_TODAY;
	if (diff === 1) return SIG_YESTERDAY;
	if (diff < 7) return 'Άλλαξαν αυτή την εβδομάδα';
	return 'Παλιότερα';
}

var SIG_TODAY = 'Άλλαξαν σήμερα';
var SIG_YESTERDAY = 'Άλλαξαν χθες';

function sigWhen(updated, group) {
	if (group === SIG_TODAY || group === SIG_YESTERDAY) {
		var t = new Date(String(updated || '').replace(' ', 'T'));
		var p = function (n) { return (n < 10 ? '0' : '') + n; };
		return isNaN(t.getTime()) ? '' : p(t.getHours()) + ':' + p(t.getMinutes());
	}
	return fmtDate(updated);
}

function sigCardsHTML(rows, statuses, showOwner) {
	var last = '';
	// (505) Το «Επιλογή όλων» πήγε δεξιά στη λωρίδα καταστάσεων.
	var out = '<div class="sig-clist">';

	rows.forEach(function (r) {
		var name = r.company_name || ((r.first_name || '') + ' ' + (r.last_name || '')).trim() || '—';
		var group = sigDayGroup(r.updated_at);
		var act = primaryAction(r.status);
		if (group !== last) { out += '<div class="sig-clist__day">' + esc(group) + '</div>'; last = group; }

		var sig = r.signatures && !r.signatures.complete
			? '<span class="ecrm-sigpill">' + r.signatures.collected.length + '/' + r.signatures.required.length + '</span>'
			: '';

		out += '<div class="sig-crow ecrm-rowlink" data-id="' + r.id + '" data-status="' + esc(r.status) + '">' +
			'<input type="checkbox" class="ecrm-rowcheck sig-crow__check" data-cid="' + r.id + '" aria-label="Επιλογή">' +
			// (517) Η μέρα καταχώρησης στη θέση του εικονιδίου, σαν φύλλο ημερολογίου.
			regTile(r.created_at, name) +
			'<span class="sig-crow__who"><b>' + esc(name) + '</b><small>' + boChip(r.bo_remark) + subLine(r) +
				activeMobile(r.activated_at) + '</small></span>' +
			'<span class="sig-crow__prov">' + providerMark(r.provider_name, r.provider_logo) + '<span><b>' + esc(r.provider_name || '—') + '</b>' +
			'<small>' + esc(r.program_name || '') + '</small></span></span>' +
			(showOwner ? '<span class="sig-crow__owner">' + esc(ownerLine(r)) + '</span>' : '') +
			'<span class="sig-crow__st">' + statusBadgeHTML(r, statuses[r.status] || r.status) + sig +
				// (512) Πότε μπήκε στο στάδιο (όχι πότε την άγγιξε κάποιος).
				// (514) Κλικ: όλο το ιστορικό σταδίων με ημερομηνία και ώρα.
				(r.status_since ? '<button type="button" class="sig-crow__since" data-sthist="' + r.id + '" aria-haspopup="dialog"' +
					' title="Ιστορικό σταδίων">από ' + esc(fmtDate(r.status_since)) + '</button>' : '') + '</span>' +
			'<span class="sig-crow__when">' + esc(sigWhen(r.updated_at, group)) + '</span>' +
			// (517) Κάτω από την ενέργεια, πότε ενεργοποιήθηκε (η πρώτη φορά «Ενεργός»).
			'<span class="sig-crow__end"><span class="sig-crow__act' + (act.quiet ? ' is-quiet' : '') + '">' + esc(act.txt) + '</span>' +
				activePill(r.activated_at) + '</span>' +
			'</div>';
	});

	return out + '</div>';
}

/* (517) Γεωργία μέσω ιδιοκτήτη 18/12/2026: ημερομηνία καταχώρησης μπροστά
 * από τον πελάτη, ημερομηνία ενεργοποίησης δίπλα στην «Παρακολούθηση», και οι
 * «Παρατηρήσεις Back office» να φαίνονται. Εγκρίθηκε το mockup v3. */
var REG_MONTHS = ['ΙΑΝ', 'ΦΕΒ', 'ΜΑΡ', 'ΑΠΡ', 'ΜΑΙ', 'ΙΟΥΝ', 'ΙΟΥΛ', 'ΑΥΓ', 'ΣΕΠ', 'ΟΚΤ', 'ΝΟΕ', 'ΔΕΚ'];
var BOLT = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg>';

function regTile(created, name) {
	var m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(created || '');
	if (!m) return '<span class="sig-crow__av" style="--h:' + tint(name) + '">' + esc(initials(name)) + '</span>';
	var title = 'Καταχώρηση ' + m[3] + '/' + m[2] + '/' + m[1] + (m[4] ? ' ' + m[4] + ':' + m[5] : '');
	return '<span class="sig-crow__av sig-crow__cal" style="--h:' + tint(name) + '" title="' + esc(title) + '" aria-label="' + esc(title) + '">' +
		'<i>' + esc(REG_MONTHS[parseInt(m[2], 10) - 1] || '') + '</i><b>' + esc(m[3]) + '</b></span>';
}

function boChip(text) {
	if (!text) return '';
	return '<span class="sig-crow__bo" title="' + esc('Παρατηρήσεις Back office: ' + text) + '">✎ BO: ' + esc(text) + '</span>';
}

function activePill(at) {
	return at ? '<span class="sig-crow__on">' + BOLT + 'Ενεργή ' + esc(fmtDate(at)) + '</span>' : '';
}

function activeMobile(at) {
	return at ? '<span class="sig-crow__on-m"> · Ενεργή ' + esc(fmtDate(at)) + '</span>' : '';
}

function openInspector(view, id) {
	var panel = view.querySelector('[data-insp]');
	if (!panel) {
		panel = document.createElement('aside');
		panel.className = 'sig-insp';
		panel.setAttribute('data-insp', '');
		panel.setAttribute('aria-label', 'Η αίτηση');
		view.appendChild(panel);
	}
	view.querySelectorAll('.ecrm-rowlink.is-sel').forEach(function (r) { r.classList.remove('is-sel'); });
	var row = view.querySelector('.ecrm-rowlink[data-id="' + id + '"]');
	if (row) { row.classList.add('is-sel'); }

	panel.innerHTML = '<div class="sig-insp__bar"><span>Αίτηση</span>' +
		'<button type="button" class="sig-insp__x" data-insp-close aria-label="Κλείσιμο">×</button></div>' +
		'<div class="sig-insp__body"><div class="ecrm-loading">Φόρτωση…</div></div>';
	panel.querySelector('[data-insp-close]').addEventListener('click', function () { closeInspector(view); });
	requestAnimationFrame(function () { panel.classList.add('is-open'); });
	loadExpand(id, view, panel.querySelector('.sig-insp__body'));
}

function closeInspector(view) {
	var panel = view.querySelector('[data-insp]');
	if (panel) { panel.classList.remove('is-open'); }
	view.querySelectorAll('.ecrm-rowlink.is-sel').forEach(function (r) { r.classList.remove('is-sel'); });
}

document.addEventListener('keydown', function (e) {
	if (e.key !== 'Escape') return;
	var view = viewEl('contracts');
	if (view && view.querySelector('[data-insp].is-open')) { closeInspector(view); }
});

/* (360c) Κλικ έξω από τον επιθεωρητή τον κλείνει, όπως το Esc. Εξαιρούνται
 * οι γραμμές (ανοίγουν άλλη αίτηση στο ίδιο πάνελ), τα παράθυρα διαλόγου που
 * ανοίγουν τα κουμπιά του πάνελ, και στοιχεία που αφαιρέθηκαν από τη σελίδα
 * μέσα στο ίδιο κλικ (π.χ. ξαναγράφτηκε το περιεχόμενο του πάνελ). */
document.addEventListener('click', function (e) {
	var view = viewEl('contracts');
	var panel = view && view.querySelector('[data-insp].is-open');
	var t = e.target;
	if (!panel || !t || !t.closest || !document.contains(t)) return;
	if (panel.contains(t)) return;
	if (t.closest('.ecrm-rowlink, [role="dialog"], dialog, .ecrm-modalov, .ecrm-toast, .ecrm-stmenu, .ecrm-stmenu-shade')) return;
	closeInspector(view);
});

/* (514) Ιστορικό σταδίων από τη λίστα. Ιδιοκτήτης 17/12/2026: «στα στάδια να
 * κρατάει και ιστορικό με το πότε έγινε κάθε αλλαγή». Το ιστορικό υπάρχει ήδη
 * (γεγονότα της αίτησης)· εδώ φαίνεται με ακριβή ημερομηνία και ώρα, νεότερο
 * πρώτο. Φορτώνει μόνο όταν πατηθεί (ένα αίτημα, ίδιο scope με την καρτέλα). */
function fmtStamp(v) {
	var m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(v || '');
	return m ? m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5] : fmtDate(v);
}

function closeStageHistory() {
	var old = document.querySelector('.sig-sthist');
	if (old) old.remove();
	document.querySelectorAll('[data-sthist][aria-expanded="true"]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
}

var stHistWired = false;

function wireStageHistory(view, statuses) {
	if (!stHistWired) {
		stHistWired = true;
		document.addEventListener('mousedown', function (e) {
			if (e.target.closest && !e.target.closest('.sig-sthist, [data-sthist]')) closeStageHistory();
		});
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeStageHistory(); });
		// Η σελίδα κυλά, το παράθυρο είναι fixed: κλείνει για να μη μείνει ξεκρέμαστο.
		window.addEventListener('scroll', function (e) {
			if (!(e.target && e.target.closest && e.target.closest('.sig-sthist'))) closeStageHistory();
		}, true);
	}
	view.querySelectorAll('[data-sthist]').forEach(function (btn) {
		btn.addEventListener('click', function (e) {
			e.stopPropagation();
			var open = btn.getAttribute('aria-expanded') === 'true';
			closeStageHistory();
			if (open) return;
			btn.setAttribute('aria-expanded', 'true');
			var pop = document.createElement('div');
			pop.className = 'sig-sthist';
			pop.setAttribute('role', 'dialog');
			pop.setAttribute('aria-label', 'Ιστορικό σταδίων');
			pop.innerHTML = '<div class="sig-sthist__h">Ιστορικό σταδίων</div><div class="sig-sthist__empty">Φόρτωση…</div>';
			(view.closest('.ecrm-app') || document.body).appendChild(pop);
			var r = btn.getBoundingClientRect(), w = Math.min(340, window.innerWidth - 24);
			pop.style.width = w + 'px';
			pop.style.left = Math.max(12, Math.min(r.left, window.innerWidth - w - 12)) + 'px';
			pop.style.top = (r.bottom + 6) + 'px';
			// Κάτω από το «από …» όσο χωράει (κυλά μέσα)· πάνω μόνο αν κάτω δεν μένει χώρος.
			var below = window.innerHeight - r.bottom - 16;
			pop.style.maxHeight = Math.max(200, below) + 'px';
			fetch(api('/contracts/' + btn.getAttribute('data-sthist')), { headers: H() })
				.then(function (res) { return res.json(); })
				.then(function (d) {
					if (!pop.isConnected) return;
					var c = (d && d.contract) || {};
					var steps = (c.events || []).filter(function (ev) { return ev.to_status; })
						.sort(function (a, b) { return String(b.created_at).localeCompare(String(a.created_at)); });
					pop.innerHTML = '<div class="sig-sthist__h">Ιστορικό σταδίων</div>' + (steps.length
						? '<ol class="sig-sthist__list">' + steps.map(function (ev, i) {
							return '<li' + (i === 0 ? ' class="is-now"' : '') + '><i aria-hidden="true"></i><span><b>' +
								esc(statuses[ev.to_status] || ev.to_status) + '</b><small>' + esc(fmtStamp(ev.created_at)) +
								(ev.actor ? ' · ' + esc(ev.actor) : '') + '</small></span></li>';
						}).join('') + '</ol>'
						: '<div class="sig-sthist__empty">Δεν υπάρχει ιστορικό.</div>');
					if (below < 200) {
						pop.style.maxHeight = Math.max(200, r.top - 16) + 'px';
						pop.style.top = Math.max(8, r.top - pop.getBoundingClientRect().height - 6) + 'px';
					}
				})
				.catch(function () { if (pop.isConnected) pop.querySelector('.sig-sthist__empty').textContent = 'Σφάλμα δικτύου.'; });
		});
	});
}

function renderContracts(view, d) {
	var statuses = d.statuses || {}, counts = d.counts || {};
	var allRows = d.rows || [];

	// status tabs — show ALL statuses with counts + colour dots (like PSS)
	//
	// Χωρίς εξαιρέσεις πλέον: η παράκαμψη που έκρυβε το 'awaiting_signature'
	// υπήρχε επειδή δύο ονόματα έδειχναν στο ίδιο βήμα. Το νέο μοντέλο έχει
	// ένα (07/09/2026), οπότε κάθε κατάσταση παίρνει την καρτέλα της.
	var tabs = '<button type="button" class="ecrm-tab' + (contractsState.status === '' ? ' is-on' : '') + '" data-status=""><span class="ecrm-tabdot ecrm-tabdot--all"></span>' + (isSignature() ? 'Όλες' : 'ΟΛΕΣ') + ' <b>' + (counts.all || 0) + '</b></button>';
	// 05/10/2026: με δύο λίστες οι καταστάσεις έγιναν 18, οπότε καρτέλα
	// παίρνουν μόνο όσες έχουν αιτήσεις, συν αυτή που είναι επιλεγμένη.
	Object.keys(statuses).forEach(function (st) {
		if (!counts[st] && contractsState.status !== st) return;
		tabs += '<button type="button" class="ecrm-tab' + (contractsState.status === st ? ' is-on' : '') + '" data-status="' + st + '"><span class="ecrm-tabdot ecrm-tabdot--' + esc(st) + '"></span>' + esc(isSignature() ? statuses[st] : up(statuses[st])) + ' <b>' + (counts[st] || 0) + '</b></button>';
	});

	// client-side pagination
	var total = allRows.length;
	var pages = Math.max(1, Math.ceil(total / contractsState.pageSize));
	if (contractsState.page > pages) contractsState.page = pages;
	var startI = (contractsState.page - 1) * contractsState.pageSize;
	var rowsPage = allRows.slice(startI, startI + contractsState.pageSize);

	// Ownership only matters when more than one partner is in view.
	var showOwner = scope() === 'team';

	var body = rowsPage.map(function (r) {
		var name = r.company_name || ((r.first_name || '') + ' ' + (r.last_name || '')).trim() || '—';
		var stLabel = statuses[r.status] || r.status;
		var prov = r.provider_logo
			? '<img class="ecrm-cell-logo" src="' + esc(r.provider_logo) + '" alt="">'
			: '<span class="ecrm-cell-mark" style="--h:' + tint(r.provider_name || r.provider_slug || '') + '">' + esc(initials(r.provider_name || '·')) + '</span>';
		var cust = '<span class="ecrm-cell-mark ecrm-cell-mark--cust" style="--h:' + tint(name) + '">' + esc(initials(name)) + '</span>';
		var act = primaryAction(r.status);
		return '<tr class="ecrm-rowlink" data-id="' + r.id + '" data-status="' + esc(r.status) + '">' +
			'<td class="ecrm-checkcol"><input type="checkbox" class="ecrm-rowcheck" data-cid="' + r.id + '"></td>' +
			'<td class="ecrm-expandcol"><button type="button" class="ecrm-expand" data-expand="' + r.id + '" aria-label="Λεπτομέρειες">+</button></td>' +
			'<td class="ecrm-c-cust"><span class="ecrm-cell-cust">' + cust + personHtml(name, subLine(r)) + '</span></td>' +
			'<td class="ecrm-c-prov"><span class="ecrm-cell-prov">' + prov + person(r.provider_name, r.program_name) + '</span></td>' +
			(showOwner ? '<td class="ecrm-col-sec"><span class="ecrm-cell-owner">' + esc(ownerLine(r)) + '</span></td>' : '') +
			'<td class="ecrm-col-sec">' + person(r.supply_number, r.invoice_code, 'ecrm-mono') + '</td>' +
			// 3β-Γ, 04/09: πλήθος «1/2» δίπλα στο status badge, ΜΟΝΟ όταν η
			// αίτηση χρειάζεται δύο υπογραφές και ΔΕΝ έχουν ολοκληρωθεί --
			// όταν ολοκληρωθούν, το status το λέει ήδη (π.χ. «Υπογράφηκε»),
			// δεύτερη σήμανση θα ήταν διπλή πληροφορία. Κάθε άλλη σύμβαση
			// (η συντριπτική πλειοψηφία) δεν βλέπει τίποτα νέο εδώ.
			'<td class="ecrm-c-status">' + statusBadgeHTML(r, stLabel) +
			(r.signatures && !r.signatures.complete
				? '<span class="ecrm-sigpill" title="Υπογραφές: ' + r.signatures.collected.length + ' από ' + r.signatures.required.length + '">' + r.signatures.collected.length + '/' + r.signatures.required.length + '</span>'
				: '') +
			'</td>' +
			'<td class="ecrm-cell-date ecrm-col-sec"><div>' + fmtDate(r.updated_at) + '</div><div class="ecrm-muted">' + timeAgo(r.updated_at) + '</div></td>' +
			'<td class="ecrm-rowactcol"><button type="button" class="ecrm-rowact' + (act.quiet ? ' is-quiet' : '') + '">' + esc(act.txt) + '</button></td>' +
			'</tr>' +
			'<tr class="ecrm-exprow" data-exprow="' + r.id + '" data-status="' + esc(r.status) + '" hidden><td class="ecrm-expaccent" data-status="' + esc(r.status) + '"></td><td colspan="' + (showOwner ? 8 : 7) + '"><div class="ecrm-exppanel" data-exppanel="' + r.id + '"><div class="ecrm-loading">Φόρτωση…</div></div></td></tr>';
	}).join('');

	var table = total
		? '<div class="ecrm-bulkbar" data-bulkbar hidden><span class="ecrm-bulkbar__n"><b data-bulk-n>0</b> επιλεγμένες</span>' +
			'<select class="ecrm-input ecrm-input--sm" data-bulk-status><option value="">— Αλλαγή κατάστασης —</option>' +
			Object.keys(statuses).map(function (s) { return '<option value="' + esc(s) + '">' + esc(statuses[s]) + '</option>'; }).join('') +
			'</select><button type="button" class="ecrm-btn ecrm-btn--sm ecrm-btn--primary" data-bulk-apply-status>Εφαρμογή</button>' +
			(scope() === 'team' ? '<select class="ecrm-input ecrm-input--sm" data-bulk-assign><option value="">— Ανάθεση σε… —</option></select><button type="button" class="ecrm-btn ecrm-btn--sm" data-bulk-apply-assign>Ανάθεση</button>' : '') +
			(can('ecrm_export_data') ? '<button type="button" class="ecrm-btn ecrm-btn--sm ecrm-btn--ghost" data-bulk-export><svg class="ecrm-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m0 0l-4-4m4 4l4-4M4 21h16"/></svg> Export επιλογής</button>' : '') +
			(can('ecrm_delete_contract') ? '<button type="button" class="ecrm-btn ecrm-btn--sm ecrm-btn--danger" data-bulk-delete><svg class="ecrm-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V5a1 1 0 011-1h4a1 1 0 011 1v2M6 7l1 13a1 1 0 001 1h8a1 1 0 001-1l1-13"/></svg> Διαγραφή</button>' : '') +
			'<button type="button" class="ecrm-btn ecrm-btn--sm ecrm-btn--ghost" data-bulk-clear>Ακύρωση</button></div>' +
			(isSignature() ? sigCardsHTML(rowsPage, statuses, showOwner) :
			'<div class="ecrm-tablewrap"><table class="ecrm-table ecrm-table--rich ecrm-table--cards"><thead><tr>' +
			'<th class="ecrm-checkcol"><input type="checkbox" data-checkall></th><th></th><th>Πελάτης</th><th>Πάροχος / πρόγραμμα</th>' +
			(showOwner ? '<th class="ecrm-col-sec">Συνεργάτης</th>' : '') +
			'<th class="ecrm-col-sec">Παροχή / τιμολόγιο</th><th>Κατάσταση</th><th class="ecrm-col-sec">Ενημέρωση</th><th></th>' +
			'</tr></thead><tbody>' + body + '</tbody></table></div>') +
			'<div class="ecrm-pager"><span>Σύνολο <b>' + total + '</b> συμβάσεις</span>' +
			'<div class="ecrm-pager__nav"><button type="button" class="ecrm-pager__b" data-page="prev"' + (contractsState.page <= 1 ? ' disabled' : '') + '>‹ Προηγούμενη</button>' +
			'<span class="ecrm-pager__pos">Σελίδα ' + contractsState.page + ' από ' + pages + '</span>' +
			'<button type="button" class="ecrm-pager__b" data-page="next"' + (contractsState.page >= pages ? ' disabled' : '') + '>Επόμενη ›</button></div></div>'
		// counts.all (όχι το filtered total) ξεχωρίζει το «καμία αίτηση ποτέ»
		// από το «καμία αίτηση με αυτό το φίλτρο/αναζήτηση» — μόνο το πρώτο
		// χρειάζεται CTA, το δεύτερο έχει ήδη λύση: αλλαγή φίλτρου.
		: '<div class="ecrm-empty">' + (
			(contractsState.q || contractsState.status || cfActive())
				? 'Δεν υπάρχουν συμβάσεις' + (contractsState.q ? ' για «' + esc(contractsState.q) + '»' : '') + (cfActive() ? ' με αυτά τα φίλτρα' : '') + '.'
				: (counts.all
					? 'Δεν υπάρχουν συμβάσεις.'
					: 'Δεν έχεις καμία αίτηση ακόμα. Πάτα «Νέα αίτηση» για να ξεκινήσεις.')
		) + '</div>';

	view.innerHTML = '' +
		'<header class="ecrm-head ecrm-head--row"><div><h2 class="ecrm-title">Οι συμβάσεις μου</h2><p class="ecrm-sub">' + total + ' συμβάσεις · κάνε click σε γραμμή για λεπτομέρειες</p></div>' +
		'<div class="ecrm-head__actions">' +
		'<div class="ecrm-scope"><button type="button" class="ecrm-scope__b' + (scope()==="own"?" is-on":"") + '" data-scope="own">Δικά μου</button><button type="button" class="ecrm-scope__b' + (scope()==="team"?" is-on":"") + '" data-scope="team">Ομάδας</button></div>' +
		'<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-export><svg class="ecrm-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m0 0l-4-4m4 4l4-4M4 21h16"/></svg> Export Excel</button></div></header>' +
		'<div class="ecrm-card">' +
		'<div class="ecrm-search-row"><div class="ecrm-search"><svg class="ecrm-i ecrm-search__ic" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg><input type="search" class="ecrm-input" placeholder="Αναζήτηση πελάτη, ΑΦΜ, ΗΚΑΣΠ, αριθμού συμβολαίου…" aria-label="Αναζήτηση αίτησης" value="' + esc(contractsState.q) + '" data-search></div>' +
		'<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-save-filter title="Αποθήκευση φίλτρου"><svg class="ecrm-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l2.9 6 6.6.9-4.8 4.6 1.2 6.5-5.9-3.1-5.9 3.1 1.2-6.5L2.5 9.9 9.1 9z"/></svg> <span class="ecrm-btn__t">Αποθήκευση φίλτρου</span></button>' +
		// (508) Όσοι έχουν φίλτρα: το «Φίλτρα» ανοίγει το πάνελ τους.
		(isSignature() && filterMeta && filterMeta.allowed
			? filterButtonHTML()
			: '<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-toggle-filters title="Φίλτρα"><svg class="ecrm-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg> <span class="ecrm-btn__t">Φίλτρα</span></button>') +
		'</div>' +
		(contractsState.reason
			? '<div class="ecrm-savedfilters"><span class="ecrm-savedchip"><span class="ecrm-savedchip__go">Λόγος: ' + esc(contractsState.reasonLabel || contractsState.reason) + ' · 90 μέρες</span>' +
				'<button type="button" class="ecrm-savedchip__x" data-reason-clear aria-label="Χωρίς φίλτρο λόγου">×</button></span></div>'
			: '') +
		filterBarHTML() +
		'<div class="ecrm-savedfilters" data-savedfilters></div>' +
		// (505) Νέα εμφάνιση: οι καταστάσεις σε λωρίδα ίδια με των φίλτρων, μία
		// γραμμή (κυλά), με το «Επιλογή όλων» δεξιά. Μακέτα «B» εγκρίθηκε 16/12/2026.
		(isSignature()
			? '<div class="sig-strow"><div class="ecrm-tabs" data-tabs>' + tabs + '</div>' +
				(total ? '<label class="sig-clist__all"><input type="checkbox" data-checkall> Επιλογή όλων</label>' : '') + '</div>'
			: '<div class="ecrm-tabs" data-tabs>' + tabs + '</div>') +
		table + '</div>';

	view.querySelectorAll('.ecrm-tab').forEach(function (t) {
		t.addEventListener('click', function () { contractsState.status = this.getAttribute('data-status'); contractsState.page = 1; loadContracts(); });
	});
	var search = view.querySelector('[data-search]');
	if (search) {
		var timer;
		search.addEventListener('input', function () { clearTimeout(timer); var val = this.value; timer = setTimeout(function () { contractsState.q = val; contractsState.page = 1; loadContracts(); }, 350); });
	}
	wireFilterBar(view);
	// (507) Στο κινητό η λωρίδα καταστάσεων κυλά: η ενεργή να φαίνεται πάντα.
	var stOn = view.querySelector('.sig-strow .ecrm-tab.is-on');
	if (stOn && stOn.parentNode.scrollWidth > stOn.parentNode.clientWidth) {
		stOn.parentNode.scrollLeft = Math.max(0, stOn.offsetLeft - 8);
	}
	var rc = view.querySelector('[data-reason-clear]');
	if (rc) rc.addEventListener('click', function () { contractsState.reason = ''; contractsState.reasonLabel = ''; contractsState.page = 1; loadContracts(); });
	var ft = view.querySelector('[data-toggle-filters]');
	if (ft) ft.addEventListener('click', function () { var t = view.querySelector('[data-tabs]'); if (t) t.classList.toggle('is-hidden'); });

	// ---- saved filters ----
	var sfBox = view.querySelector('[data-savedfilters]');
	function renderSavedFilters(list) {
		if (!sfBox) return;
		if (!list.length) { sfBox.innerHTML = ''; return; }
		sfBox.innerHTML = '<span class="ecrm-savedfilters__lbl">Αποθηκευμένα:</span>' + list.map(function (f, i) {
			return '<span class="ecrm-savedchip" data-sf="' + i + '"><button type="button" class="ecrm-savedchip__go" data-sfgo="' + i + '">' + esc(f.name) + '</button>' +
				'<button type="button" class="ecrm-savedchip__x" data-sfdel="' + i + '" aria-label="Διαγραφή">×</button></span>';
		}).join('');
		sfBox.querySelectorAll('[data-sfgo]').forEach(function (b) {
			b.addEventListener('click', function () {
				var f = list[+this.getAttribute('data-sfgo')];
				// (519) Τα νεότερα κρατούν όλη την οθόνη (ομάδα, συνεργάτης, πωλητής,
				// πάροχος, διάστημα), όπως η διεύθυνση της σελίδας.
				if (f.view) { setContractsFromHash(f.view); contractsState.q = f.q || ''; contractsState.page = 1; loadContracts(); return; }
				contractsState.status = f.status || ''; contractsState.q = f.q || ''; setScope((f.scope === 'team' ? 'team' : 'own')); contractsState.page = 1;
				loadContracts();
			});
		});
		sfBox.querySelectorAll('[data-sfdel]').forEach(function (b) {
			b.addEventListener('click', function () {
				fetch(api('/filters/' + this.getAttribute('data-sfdel')), { method: 'DELETE', headers: H() })
					.then(function (r) { return r.json(); })
					.then(function (d) { if (d && d.ok) renderSavedFilters(d.filters || []); else toast((d && d.error) || 'Αποτυχία διαγραφής.', false); })
					.catch(function () { toast('Σφάλμα δικτύου.', false); });
			});
		});
	}
	// Best-effort: αν αποτύχει, απλά δεν εμφανίζονται αποθηκευμένα φίλτρα --
	// η υπόλοιπη οθόνη δουλεύει κανονικά χωρίς αυτά.
	fetch(api('/filters'), { headers: H() }).then(function (r) { return r.json(); })
		.then(function (d) { if (d && d.ok) renderSavedFilters(d.filters || []); }).catch(function () {});

	var saveBtn = view.querySelector('[data-save-filter]');
	if (saveBtn) saveBtn.addEventListener('click', function () {
		var dflt = (statuses[contractsState.status] || 'Όλες') + (contractsState.q ? ' · ' + contractsState.q : '') + (scope() === 'team' ? ' · Ομάδας' : '');
		var name = prompt('Όνομα φίλτρου:', dflt);
		if (!name) return;
		fetch(api('/filters'), { method: 'POST', headers: Object.assign({ 'Content-Type': 'application/json' }, H()),
			body: JSON.stringify({ name: name, status: contractsState.status, q: contractsState.q, scope: scope(),
				view: contractsHash().replace(/^contracts\?/, '') }) })
			.then(function (r) { return r.json(); })
			.then(function (d) { if (d && d.ok) { toast('Αποθηκεύτηκε φίλτρο.'); renderSavedFilters(d.filters || []); } else { toast((d && d.error) || 'Αποτυχία.', false); } })
			.catch(function () { toast('Σφάλμα δικτύου.', false); });
	});

	// Κινητό (<768px): ο πίνακας γίνεται κάρτες. Πάτημα σε κάρτα την ανοίγει
	// στη θέση της· το κουμπί της γραμμής και το «Προβολή / Επεξεργασία»
	// ανοίγουν την καρτέλα. Παρατεταμένο πάτημα ξεκινά επιλογή πολλών.
	function isMobile() { return window.matchMedia('(max-width: 767px)').matches; }
	function toggleExpand(id) {
		var row = view.querySelector('[data-exprow="' + id + '"]');
		var b = view.querySelector('[data-expand="' + id + '"]');
		if (!row || !b) return;
		row.hidden = !row.hidden;
		b.textContent = row.hidden ? '+' : '×';
		b.classList.toggle('is-open', !row.hidden);
		if (!row.hidden) loadExpand(id, view);
	}
	var pressTimer = null, pressFired = false, pressX = 0, pressY = 0;
	function cancelPress() { if (pressTimer) { clearTimeout(pressTimer); pressTimer = null; } }
	view.querySelectorAll('.ecrm-rowlink').forEach(function (tr) {
		tr.addEventListener('click', function () {
			var id = this.getAttribute('data-id');
			if (pressFired) { pressFired = false; return; }
			if (!isMobile()) { if (isSignature()) { openInspector(view, id); return; } openDetail(id); return; }
			if (isSignature()) { openDetail(id); return; }
			var cb = this.querySelector('.ecrm-rowcheck');
			if (view.querySelector('.ecrm-table--cards.is-selecting') && cb) { cb.checked = !cb.checked; refreshBar(); return; }
			toggleExpand(id);
		});
		tr.addEventListener('touchstart', function (e) {
			if (!isMobile() || !e.touches || e.touches.length !== 1) return;
			pressFired = false;
			pressX = e.touches[0].clientX; pressY = e.touches[0].clientY;
			var cb = this.querySelector('.ecrm-rowcheck');
			cancelPress();
			pressTimer = setTimeout(function () {
				pressTimer = null; pressFired = true;
				var tbl = view.querySelector('.ecrm-table--cards');
				if (tbl) tbl.classList.add('is-selecting');
				if (cb) { cb.checked = true; refreshBar(); }
				if (navigator.vibrate) { try { navigator.vibrate(15); } catch (er) {} }
			}, 500);
		}, { passive: true });
		tr.addEventListener('touchmove', function (e) {
			var t = e.touches && e.touches[0];
			if (t && (Math.abs(t.clientX - pressX) > 8 || Math.abs(t.clientY - pressY) > 8)) cancelPress();
		}, { passive: true });
		tr.addEventListener('touchend', cancelPress);
		tr.addEventListener('touchcancel', cancelPress);
		// Το μενού «κράτα πατημένο» του browser δεν πρέπει να πετάγεται πάνω στην επιλογή.
		tr.addEventListener('contextmenu', function (e) { if (isMobile()) e.preventDefault(); });
	});
	view.querySelectorAll('.ecrm-rowact').forEach(function (b) {
		b.addEventListener('click', function (e) {
			if (!isMobile()) return;
			e.stopPropagation();
			var tr = this.closest('.ecrm-rowlink');
			if (tr) openDetail(tr.getAttribute('data-id'));
		});
	});
	view.querySelectorAll('[data-expand]').forEach(function (b) {
		b.addEventListener('click', function (e) {
			e.stopPropagation();
			toggleExpand(this.getAttribute('data-expand'));
		});
	});
	// (384) Αλλαγή κατάστασης από το σήμα της γραμμής. docs/UI-STATUS-INLINE.html.
	var rowsById = {};
	rowsPage.forEach(function (r) { rowsById[String(r.id)] = r; });
	wireStageHistory(view, statuses);
	wireStatusMenus(view, {
		rows: rowsById,
		statuses: statuses,
		open: function (id) {
			if (!isMobile() && isSignature()) { openInspector(view, id); return; }
			openDetail(id);
		},
		changed: function (id, to) {
			delete expandCache[id];
			var act = primaryAction(to);
			view.querySelectorAll('.ecrm-rowlink[data-id="' + id + '"], [data-exprow="' + id + '"]').forEach(function (el) {
				el.setAttribute('data-status', to);
			});
			var line = view.querySelector('.ecrm-rowlink[data-id="' + id + '"]');
			if (!line) return;
			var btn = line.querySelector('.sig-crow__act, .ecrm-rowact');
			if (btn) { btn.textContent = act.txt; btn.classList.toggle('is-quiet', act.quiet); }
			// Σε λίστα φιλτραρισμένη σε μία κατάσταση η γραμμή μένει ως την
			// επόμενη φόρτωση, θολή: φαίνεται τι έγινε, δεν «εξαφανίζεται».
			line.classList.toggle('is-moved', !!contractsState.status && contractsState.status !== to);
			line.classList.remove('is-flash');
			void line.offsetWidth;
			line.classList.add('is-flash');
			var exp = view.querySelector('[data-exprow="' + id + '"]');
			if (exp && !exp.hidden) loadExpand(id, view);
			if (line.classList.contains('is-sel') && view.querySelector('[data-insp].is-open')) openInspector(view, id);
		},
	});
	view.querySelectorAll('[data-page]').forEach(function (b) {
		b.addEventListener('click', function () {
			if (this.disabled) return;
			contractsState.page += (this.getAttribute('data-page') === 'next' ? 1 : -1);
			loadContracts();
		});
	});

	var exportBtn = view.querySelector('[data-export]');
	if (exportBtn) exportBtn.addEventListener('click', function () {
		openExportModal({ status: contractsState.status, scope: scope(), q: contractsState.q });
	});
	view.querySelectorAll('[data-scope]').forEach(function (b) { b.addEventListener('click', function () { setScope(this.getAttribute('data-scope')); contractsState.page = 1; loadContracts(); }); });

	// ---- bulk selection & actions ----
	// Διάγνωση εμφάνισης στο κινητό: ?ecrmdiag=1 στη διεύθυνση δείχνει τι
	// βλέπει ο browser (πλάτος, εκδόσεις αρχείων, στυλ της πρώτης κάρτας).
	// Μόνο ανάγνωση, κανένα προσωπικό στοιχείο.
	if (/[?&]ecrmdiag=1/.test(location.search)) { showDiag(view); }

	var bar = view.querySelector('[data-bulkbar]');
	function selectedIds() { return Array.prototype.slice.call(view.querySelectorAll('.ecrm-rowcheck:checked')).map(function (c) { return +c.getAttribute('data-cid'); }); }
	function refreshBar() {
		if (!bar) return;
		var ids = selectedIds();
		bar.hidden = ids.length === 0;
		var cards = view.querySelector('.ecrm-table--cards');
		if (cards && ids.length === 0) cards.classList.remove('is-selecting');
		var n = bar.querySelector('[data-bulk-n]'); if (n) n.textContent = ids.length;
		syncCheckAll();
	}

	// Η κεφαλίδα έχει ΤΡΕΙΣ καταστάσεις, όχι δύο: καμία, μερικές, όλες. Μέχρι
	// τώρα έδειχνε κενή και για «καμία» και για «μερικές» — δηλαδή έλεγε ψέματα
	// σε κάθε μερική επιλογή. Το indeterminate είναι ιδιότητα του DOM, δεν
	// γράφεται σε HTML και δεν στυλάρεται χωρίς να τεθεί από εδώ.
	function syncCheckAll() {
		var box = view.querySelector('[data-checkall]');
		if (!box) return;

		var all = view.querySelectorAll('.ecrm-rowcheck').length;
		var on = view.querySelectorAll('.ecrm-rowcheck:checked').length;

		box.checked = all > 0 && on === all;
		box.indeterminate = on > 0 && on < all;
	}

	view.querySelectorAll('.ecrm-rowcheck').forEach(function (cb) {
		cb.addEventListener('click', function (e) { e.stopPropagation(); refreshBar(); });
	});
	var checkAll = view.querySelector('[data-checkall]');
	if (checkAll) checkAll.addEventListener('click', function (e) {
		e.stopPropagation();
		// Από «μερικές», το κλικ επιλέγει ΟΛΕΣ. Ο browser δίνει checked=false σε
		// indeterminate κουτί, που θα σήμαινε «καθάρισε» — το ανάποδο από αυτό
		// που περιμένει ο χρήστης όταν βλέπει παύλα και πατάει.
		var on = this.indeterminate ? true : this.checked;
		this.indeterminate = false;
		this.checked = on;
		view.querySelectorAll('.ecrm-rowcheck').forEach(function (c) { c.checked = on; });
		refreshBar();
	});
	syncCheckAll();
	if (bar) {
		// populate assignee list (team scope)
		var assignSel = bar.querySelector('[data-bulk-assign]');
		if (assignSel) {
			// Best-effort: αν αποτύχει, το dropdown μένει άδειο -- η μαζική
			// ενέργεια απλά δεν προσφέρει ανάθεση σε συγκεκριμένο μέλος.
			fetch(api('/team'), { headers: H() }).then(function (r) { return r.json(); }).then(function (t) {
				(t && t.members || []).forEach(function (m) { var o = document.createElement('option'); o.value = m.id; o.textContent = m.name; assignSel.appendChild(o); });
			}).catch(function () {});
		}
		/* Το body.ids υπερισχύει της τρέχουσας επιλογής όταν δίνεται.
		   Χρειάστηκε μόλις μπήκε ο διάλογος με πληκτρολόγηση: ο χρήστης
		   πληκτρολογεί «12» επειδή διάβασε ότι είναι δώδεκα, και το πλήθος που
		   φεύγει στον server πρέπει να είναι ΑΥΤΟ, όχι ό,τι βρεθεί επιλεγμένο
		   δευτερόλεπτα αργότερα. Το πέπλο σήμερα δεν αφήνει την επιλογή να
		   αλλάξει· ο κανόνας δεν πρέπει να εξαρτάται από αυτό. */
		function runBulk(body, okMsg) {
			var ids = body.ids || selectedIds();
			if (!ids.length) { toast('Δεν επιλέχθηκαν συμβάσεις.', false); return; }
			body.ids = ids;
			fetch(api('/contracts/bulk'), { method: 'POST', headers: Object.assign({ 'Content-Type': 'application/json' }, H()), body: JSON.stringify(body) })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (!d || !d.ok) { toast((d && d.error) || 'Αποτυχία.', false); return; }
					if (d.b64) {
						var bin = atob(d.b64), len = bin.length, arr = new Uint8Array(len);
						for (var i = 0; i < len; i++) arr[i] = bin.charCodeAt(i);
						var url = URL.createObjectURL(new Blob([arr], { type: d.mime }));
						var a = document.createElement('a'); a.href = url; a.download = d.filename || 'export.xlsx'; document.body.appendChild(a); a.click(); a.remove();
						setTimeout(function () { URL.revokeObjectURL(url); }, 4000);
						toast('Εξήχθησαν ' + d.count + ' συμβάσεις.');
						return;
					}
					// Nothing moved and the pipeline explained why: lead with
					// that, instead of reporting a success that never happened.
					if (d.notice && !d.updated) { toast(d.notice, false); loadContracts(); return; }

					var msg = okMsg + (d.updated != null ? ' (' + d.updated + ')' : '');
					if (d.notice) msg += ' · ' + d.notice;
					if (d.skipped) msg += ' · παραλείφθηκαν ' + d.skipped + ' (ελλιπή δικαιολογητικά)';
					toast(msg);
					loadContracts();
				})
				.catch(function () { toast('Σφάλμα δικτύου.', false); });
		}
		var bs = bar.querySelector('[data-bulk-apply-status]');
		if (bs) bs.addEventListener('click', function () {
			var sel = bar.querySelector('[data-bulk-status]');
			var v = sel.value;
			if (!v) { toast('Διάλεξε κατάσταση.', false); return; }
			// (342) Απόρριψη/ακύρωση: ένας λόγος για όλες.
			var label = sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].textContent : v;
			pickReason(v, label, selectedIds().length).then(function (picked) {
				if (!picked) return;
				runBulk({ action: 'status', value: v, reason: picked.reason, note: picked.note }, 'Ενημερώθηκαν');
			});
		});
		var ba = bar.querySelector('[data-bulk-apply-assign]');
		if (ba) ba.addEventListener('click', function () {
			var v = assignSel ? assignSel.value : '';
			if (!v) { toast('Διάλεξε μέλος.', false); return; }
			runBulk({ action: 'assign', value: +v }, 'Ανατέθηκαν');
		});
		var be = bar.querySelector('[data-bulk-export]');
		if (be) be.addEventListener('click', function () { runBulk({ action: 'export' }, ''); });
		var bd = bar.querySelector('[data-bulk-delete]');
		if (bd) bd.addEventListener('click', function () {
			var ids = selectedIds();
			if (!ids.length) { toast('Δεν επιλέχθηκαν αιτήσεις.', false); return; }
			// Το πλήθος, όχι λέξη-κλειδί. Όποιος πληκτρολογεί «12» έχει διαβάσει
			// ότι είναι δώδεκα — και αυτό ακριβώς είναι που έπρεπε να κοιτάξει.
			confirmTyped({
				expect: String(ids.length),
				expectLabel: 'Πληκτρολόγησε το πλήθος για επιβεβαίωση',
				title: 'Διαγραφή ' + ids.length + (ids.length === 1 ? ' αίτησης' : ' αιτήσεων'),
				lead: ['Η ενέργεια είναι ', { b: 'οριστική' }, ' και θα διαγράψει και τα σχετικά έγγραφα και τις ', { b: 'υπογραφές' }, '.'],
				confirm: 'Διαγραφή ' + ids.length,
				onConfirm: function () { runBulk({ action: 'delete', ids: ids }, 'Διαγράφηκαν'); },
			});
		});
		// Στο κινητό η επιλογή κλείνει και με πάτημα έξω από τις κάρτες και
		// τη μπάρα (ο ιδιοκτήτης δεν έβρισκε πώς να την ακυρώσει, 14/10). Ένας
		// listener ανά οθόνη: το view μένει ίδιο, μόνο το περιεχόμενο ξαναγράφεται.
		if (!view.__ecrmSelOutside) {
			view.__ecrmSelOutside = true;
			document.addEventListener('click', function (e) {
				var cards = view.querySelector('.ecrm-table--cards.is-selecting');
				if (!cards || !isMobile()) return;
				if (e.target.closest && (e.target.closest('.ecrm-rowlink') || e.target.closest('[data-bulkbar]') || e.target.closest('.ecrm-modal, .ecrm-dialog'))) return;
				var clr = view.querySelector('[data-bulk-clear]');
				if (clr) clr.click();
			});
		}
		var bc = bar.querySelector('[data-bulk-clear]');
		if (bc) bc.addEventListener('click', function () {
			view.querySelectorAll('.ecrm-rowcheck').forEach(function (c) { c.checked = false; });
			if (checkAll) checkAll.checked = false;
			refreshBar();
		});
	}
}

function showDiag(view) {
	var tr = view.querySelector('tr.ecrm-rowlink');
	var st = function (sel) {
		var el = sel === ':scope' ? tr : (tr && tr.querySelector(sel));
		if (!el) { return '—'; }
		var cs = getComputedStyle(el);
		return cs.display + ' ' + cs.position + ' ws:' + cs.whiteSpace + ' w:' + Math.round(el.getBoundingClientRect().width);
	};
	var css = Array.prototype.map.call(document.styleSheets, function (x) { return x.href || ''; })
		.filter(function (h) { return h.indexOf('ecrm-app.css') > -1; })[0] || '—';
	var tbl = view.querySelector('.ecrm-table');
	var lines = [
		'w=' + window.innerWidth + ' dpr=' + window.devicePixelRatio,
		'css ' + css.split('?')[1],
		'table ' + (tbl ? tbl.className : '—'),
		'tr ' + st(':scope') ,
		'chk ' + st('.ecrm-checkcol'),
		'cust ' + st('.ecrm-c-cust'),
		'name ' + st('.ecrm-c-cust strong'),
		'prov ' + st('.ecrm-c-prov'),
		'has() ' + (CSS.supports && CSS.supports('selector(:has(a))')),
		navigator.userAgent
	];
	var old = document.getElementById('ecrm-diag');
	if (old) { old.remove(); }
	var box = document.createElement('pre');
	box.id = 'ecrm-diag';
	box.style.cssText = 'position:fixed;left:6px;right:6px;top:70px;z-index:99999;background:#000;color:#0f0;font:11px/1.4 monospace;padding:8px;white-space:pre-wrap;border-radius:8px';
	box.textContent = lines.join('\n');
	box.addEventListener('click', function () { box.remove(); });
	document.body.appendChild(box);
}

/* (348) «Παρατηρήσεις Protergia» στο κενό δεξιά της κάρτας «Εκκρεμότητα»
 * (όπως τη ζήτησε η Protergia, 03/11). Μόνο όταν ο server λέει
 * `show_provider` (κατάσταση «Εκκρεμότητα»). */
function providerRemark(c) {
	var r = c.remarks;
	if (!r || !r.show_provider) { return ''; }
	var cur = r.provider;
	return '<div class="ecrm-expbanner__remark' + (cur ? '' : ' is-none') + '"><b>Παρατηρήσεις Protergia</b>' +
		(cur ? esc(cur.text) : 'Δεν υπάρχει ακόμα παρατήρηση.') + '</div>';
}
