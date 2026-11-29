/* Energy CRM — «Το προφίλ μου» (379).
 *
 * Mockup docs/UI-PROFILE.html (εγκρίθηκε 13/11/2026). Αριστερά ο χρήστης
 * και οι ενότητες, δεξιά η ενότητα. Ό,τι αποθηκεύεται πάει στο
 * POST /me/profile (UserProfile, user meta)· το θέμα και η εμφάνιση
 * περνούν από τους διακόπτες που υπάρχουν ήδη στη σελίδα, ώστε να μην
 * υπάρχουν δύο δρόμοι για το ίδιο πράγμα. (388) «Ασφάλεια»: αλλαγή κωδικού
 * και συνδέσεις (docs/UI-PROFILE-SECURITY.html). (406) Σύνδεση σε δύο
 * βήματα, πάντα προαιρετική (docs/UI-2FA.html).
 */

import { api, esc, fetch, H, openBlobPage, providerMark, toast, viewEl } from '@energy-crm/util';
import { qrPosterHtml, wireQrPoster } from '@energy-crm/qr-poster';
import { qrSvg } from '@energy-crm/qr';

var SECTIONS = [
	{ key: '', label: 'Τα στοιχεία μου' },
	{ key: 'security', label: 'Ασφάλεια' },
	{ key: 'notifications', label: 'Ειδοποιήσεις' },
	{ key: 'look', label: 'Εμφάνιση' },
	{ key: 'work', label: 'Η δουλειά μου' },
	{ key: 'numbers', label: 'Τα νούμερά μου' }
];

var START = [
	['dashboard', 'Αρχική'], ['contracts', 'Συμβάσεις'], ['tasks', 'Εργασίες'],
	['leads', 'Υποψήφιοι'], ['customers', 'Πελάτες'], ['new-contract', 'Νέα αίτηση']
];

var state = { section: '', data: null, providers: null, dash: null, link: null };

export function loadProfile(section) {
	var view = viewEl('profile');
	state.section = SECTIONS.some(function (s) { return s.key === section; }) ? section : '';
	fetch(api('/me/profile'), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (d) {
			if (!d || !d.ok) { view.innerHTML = '<div class="ecrm-card"><div class="ecrm-empty">Σφάλμα.</div></div>'; return; }
			state.data = d;
			render(view);
		})
		.catch(function () { view.innerHTML = '<div class="ecrm-card"><div class="ecrm-empty">Σφάλμα φόρτωσης.</div></div>'; });
}

function initialsOf(name) {
	var p = String(name || '').trim().split(/\s+/);
	return ((p[0] || '').charAt(0) + (p.length > 1 ? p[p.length - 1].charAt(0) : '')).toUpperCase() || '·';
}

/* (382) Η φωτογραφία ή, χωρίς αυτή, τα αρχικά. */
function avatarInner(p) {
	return p.photo_url ? '<img src="' + esc(p.photo_url) + '" alt="">' : esc(initialsOf(p.display_name));
}

/* Τα avatar της πάνω μπάρας και του μενού ακολουθούν χωρίς ανανέωση σελίδας. */
function syncShellAvatars(url) {
	document.querySelectorAll('[data-me-av]').forEach(function (el) {
		if (url) {
			el.innerHTML = '<img src="' + esc(url) + '" alt="">';
		} else {
			el.textContent = el.getAttribute('data-initials') || '';
		}
	});
}

function render(view) {
	var p = state.data.profile;
	var nav = SECTIONS.map(function (s) {
		return '<button type="button" class="sig-pf__nav' + (s.key === state.section ? ' is-on' : '') + '" data-pf-sec="' + esc(s.key) + '">' + esc(s.label) + '</button>';
	}).join('');

	view.innerHTML = '<div class="sig-pf">' +
		'<aside class="sig-pf__side">' +
			'<div class="sig-pf__me"><span class="sig-pf__av' + (p.photo_url ? ' has-photo' : '') + '">' + avatarInner(p) + '</span>' +
			'<b>' + esc(p.display_name) + '</b><small>' + esc(p.email) + '</small>' +
			(p.title ? '<span class="sig-pf__title">' + esc(p.title) + '</span>' : '') + '</div>' +
			'<nav class="sig-pf__navs">' + nav + '</nav>' +
		'</aside>' +
		'<div class="sig-pf__main" data-pf-main></div>' +
	'</div>';

	view.querySelectorAll('[data-pf-sec]').forEach(function (b) {
		b.addEventListener('click', function () {
			var k = b.getAttribute('data-pf-sec');
			try { history.replaceState({ v: 'profile' }, '', '#profile' + (k ? '/' + k : '')); } catch (e) {}
			state.section = k;
			render(view);
		});
	});

	var main = view.querySelector('[data-pf-main]');
	if (state.section === 'security') { securityHTML(main); return; }
	if (state.section === 'notifications') { notificationsHTML(main); return; }
	if (state.section === 'look') { lookHTML(main); return; }
	if (state.section === 'work') { workHTML(main); return; }
	if (state.section === 'numbers') { numbersHTML(main); return; }
	detailsHTML(main);
}

function save(patch, done) {
	return fetch(api('/me/profile'), {
		method: 'POST',
		headers: Object.assign({ 'Content-Type': 'application/json' }, H()),
		body: JSON.stringify(patch)
	})
		.then(function (r) { return r.json(); })
		.then(function (d) {
			if (!d || !d.ok) { toast((d && d.error) || 'Δεν αποθηκεύτηκε.', false); return; }
			state.data = d;
			// Ό,τι διαβάζει η σελίδα κατά τη φόρτωση (window.ECRM.prefs) μένει σε συμφωνία.
			if (window.ECRM) {
				window.ECRM.prefs = {
					start_view: d.profile.start_view, scope: d.profile.scope,
					font: d.profile.font, fav_providers: d.profile.fav_providers
				};
			}
			if (done) { done(d); }
		})
		.catch(function () { toast('Σφάλμα δικτύου.', false); });
}

/* ---- 1α. Φωτογραφία προφίλ (382) — docs/UI-PROFILE-PHOTO.html --------
 *
 * Το κόψιμο σε κύκλο γίνεται εδώ, σε canvas· στον server πάει μόνο το
 * τετράγωνο αποτέλεσμα (512×512 JPEG), που εκείνος ξαναφτιάχνει 256×256
 * χωρίς μεταδεδομένα (Infrastructure\ProfilePhoto). */

var PHOTO_MIN = 128;
var PHOTO_MAX_BYTES = 8 * 1024 * 1024;
var PHOTO_OUT = 512;

function photoRowHTML(p) {
	var has = !!p.photo_url;
	return '<div class="sig-pf__photo">' +
		'<span class="sig-pf__photoav' + (has ? ' has-photo' : '') + '">' + avatarInner(p) + '</span>' +
		'<div><b>Φωτογραφία προφίλ</b><div class="sig-pf__photobtns">' +
			(has
				? '<button type="button" class="ecrm-btn ecrm-btn--ghost" data-photo-pick>Αλλαγή</button>' +
					'<button type="button" class="ecrm-btn ecrm-btn--ghost sig-pf__danger" data-photo-remove>Αφαίρεση</button>'
				: '<button type="button" class="ecrm-btn ecrm-btn--primary" data-photo-pick>Ανέβασμα φωτογραφίας</button>') +
		'</div>' +
		'<small>' + (has ? 'Η αφαίρεση σβήνει το αρχείο από τον server.' : 'JPG, PNG ή WEBP, έως 8 MB. Στο κινητό ανοίγει και η κάμερα.') + '</small>' +
		(has ? '<label class="sig-pf__chk"><input type="checkbox" data-photo-pdf' + (p.photo_in_pdf ? ' checked' : '') + '> Να φαίνεται στο PDF προσφοράς</label>' : '') +
		'<div class="sig-pf__err" data-photo-err hidden></div>' +
		'<input type="file" accept="image/jpeg,image/png,image/webp" data-photo-file hidden></div></div>';
}

function wirePhoto(main) {
	var file = main.querySelector('[data-photo-file]');
	var err = main.querySelector('[data-photo-err]');
	function fail(msg) { err.textContent = msg; err.hidden = false; }

	main.querySelector('[data-photo-pick]').addEventListener('click', function () { err.hidden = true; file.value = ''; file.click(); });

	file.addEventListener('change', function () {
		var f = file.files && file.files[0];
		if (!f) return;
		if (['image/jpeg', 'image/png', 'image/webp'].indexOf(f.type) < 0) { fail('Μόνο φωτογραφία JPG, PNG ή WebP.'); return; }
		if (f.size > PHOTO_MAX_BYTES) { fail('Η φωτογραφία πρέπει να είναι έως 8 MB.'); return; }
		var url = URL.createObjectURL(f);
		var img = new Image();
		img.onload = function () {
			if (Math.min(img.naturalWidth, img.naturalHeight) < PHOTO_MIN) {
				URL.revokeObjectURL(url);
				fail('Η εικόνα είναι πολύ μικρή (κάτω από ' + PHOTO_MIN + '×' + PHOTO_MIN + '). Διάλεξε μεγαλύτερη.');
				return;
			}
			openCropper(img, url, function (blob) { uploadPhoto(blob, fail); });
		};
		img.onerror = function () { URL.revokeObjectURL(url); fail('Η φωτογραφία δεν διαβάζεται.'); };
		img.src = url;
	});

	var rm = main.querySelector('[data-photo-remove]');
	if (rm) {
		rm.addEventListener('click', function () {
			if (!window.confirm('Να αφαιρεθεί η φωτογραφία προφίλ;')) return;
			fetch(api('/me/photo'), { method: 'DELETE', headers: H() })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (!d || !d.ok) { fail((d && d.error) || 'Δεν αφαιρέθηκε.'); return; }
					photoChanged('');
					toast('Η φωτογραφία αφαιρέθηκε.');
				})
				.catch(function () { fail('Σφάλμα δικτύου.'); });
		});
	}

	var pdf = main.querySelector('[data-photo-pdf]');
	if (pdf) {
		pdf.addEventListener('change', function () {
			save({ photo_in_pdf: pdf.checked }, function () {
				toast(pdf.checked ? 'Η φωτογραφία θα μπαίνει στο PDF προσφοράς.' : 'Η φωτογραφία δεν θα μπαίνει στο PDF προσφοράς.');
			});
		});
	}
}

function photoChanged(url) {
	state.data.profile.photo_url = url;
	syncShellAvatars(url);
	render(viewEl('profile'));
}

function uploadPhoto(blob, fail) {
	var fd = new FormData();
	fd.append('photo', blob, 'photo.jpg');
	fetch(api('/me/photo'), { method: 'POST', headers: H(), body: fd })
		.then(function (r) { return r.json(); })
		.then(function (d) {
			if (!d || !d.ok) { fail((d && d.error) || 'Η φωτογραφία δεν αποθηκεύτηκε.'); return; }
			photoChanged(d.photo_url || '');
			toast('Η φωτογραφία αποθηκεύτηκε.');
		})
		.catch(function () { fail('Σφάλμα δικτύου.'); });
}

/* Κόψιμο σε κύκλο: σύρσιμο για μετακίνηση, μπάρα για ζουμ. Η εικόνα
 * καλύπτει πάντα όλο τον κύκλο. */
function openCropper(img, url, done) {
	var box = document.createElement('div');
	box.className = 'sig-crop';
	box.innerHTML = '<div class="sig-crop__dlg" role="dialog" aria-modal="true" aria-label="Φωτογραφία προφίλ">' +
		'<header><b>Φωτογραφία προφίλ</b><button type="button" class="sig-crop__x" data-crop-x aria-label="Κλείσιμο">✕</button></header>' +
		'<div class="sig-crop__stage" data-crop-stage><img alt="" data-crop-img><span class="sig-crop__mask"></span>' +
		'<span class="sig-crop__tip">Σύρε για να μετακινήσεις</span></div>' +
		'<div class="sig-crop__zoom"><span>−</span><input type="range" min="100" max="300" value="100" aria-label="Μεγέθυνση" data-crop-zoom><span>+</span></div>' +
		'<footer><button type="button" class="ecrm-btn ecrm-btn--ghost" data-crop-x>Άκυρο</button>' +
		'<button type="button" class="ecrm-btn ecrm-btn--primary" data-crop-ok>Αποθήκευση</button></footer></div>';
	// Μέσα στο #ecrm-app: εκεί ζουν τα χρώματα (tokens) της εφαρμογής.
	(document.getElementById('ecrm-app') || document.body).appendChild(box);

	var stage = box.querySelector('[data-crop-stage]');
	var el = box.querySelector('[data-crop-img]');
	var zoom = box.querySelector('[data-crop-zoom]');
	el.src = url;

	var W = img.naturalWidth, Hh = img.naturalHeight;
	var S = stage.clientWidth, Sh = stage.clientHeight;
	var D = Math.min(S, Sh) - 40;
	var cx = (S - D) / 2, cy = (Sh - D) / 2;
	stage.style.setProperty('--r', (D / 2) + 'px');
	var base = D / Math.min(W, Hh);
	var scale = base;
	var ox = (D - W * scale) / 2, oy = (D - Hh * scale) / 2;

	function clamp() {
		ox = Math.min(0, Math.max(D - W * scale, ox));
		oy = Math.min(0, Math.max(D - Hh * scale, oy));
	}
	function draw() {
		clamp();
		el.style.width = (W * scale) + 'px';
		el.style.height = (Hh * scale) + 'px';
		el.style.transform = 'translate(' + (cx + ox) + 'px,' + (cy + oy) + 'px)';
	}
	draw();

	zoom.addEventListener('input', function () {
		var mid = { x: (D / 2 - ox) / scale, y: (D / 2 - oy) / scale };
		scale = base * (Number(zoom.value) / 100);
		ox = D / 2 - mid.x * scale;
		oy = D / 2 - mid.y * scale;
		draw();
	});

	var drag = null;
	stage.addEventListener('pointerdown', function (e) {
		drag = { x: e.clientX, y: e.clientY, ox: ox, oy: oy };
		try { stage.setPointerCapture(e.pointerId); } catch (x) {}
	});
	stage.addEventListener('pointermove', function (e) {
		if (!drag) return;
		ox = drag.ox + (e.clientX - drag.x);
		oy = drag.oy + (e.clientY - drag.y);
		draw();
	});
	['pointerup', 'pointercancel'].forEach(function (t) { stage.addEventListener(t, function () { drag = null; }); });

	function close() {
		document.removeEventListener('keydown', onKey);
		URL.revokeObjectURL(url);
		if (box.parentNode) box.parentNode.removeChild(box);
	}
	function onKey(e) { if (e.key === 'Escape') close(); }
	document.addEventListener('keydown', onKey);
	box.querySelectorAll('[data-crop-x]').forEach(function (b) { b.addEventListener('click', close); });

	box.querySelector('[data-crop-ok]').addEventListener('click', function () {
		var c = document.createElement('canvas');
		c.width = PHOTO_OUT;
		c.height = PHOTO_OUT;
		var g = c.getContext('2d');
		g.fillStyle = '#fff';
		g.fillRect(0, 0, PHOTO_OUT, PHOTO_OUT);
		g.drawImage(img, -ox / scale, -oy / scale, D / scale, D / scale, 0, 0, PHOTO_OUT, PHOTO_OUT);
		c.toBlob(function (blob) {
			close();
			if (blob) done(blob);
		}, 'image/jpeg', 0.9);
	});
}

/* ---- 1. Τα στοιχεία μου -------------------------------------------- */

function field(label, key, value, attrs, hint) {
	return '<label class="sig-pf__f"><span>' + esc(label) + '</span>' +
		'<input class="ecrm-input" data-pf="' + esc(key) + '" value="' + esc(value || '') + '" ' + (attrs || '') + '>' +
		(hint ? '<small>' + esc(hint) + '</small>' : '') + '</label>';
}

function detailsHTML(main) {
	var p = state.data.profile;
	main.innerHTML = '<section class="sig-pf__card"><h3>Τα στοιχεία μου</h3><p class="sig-pf__lead">Μπαίνουν στο PDF προσφοράς και στην αφίσα QR.</p>' +
		photoRowHTML(p) +
		'<div class="sig-pf__grid">' +
			field('Όνομα', 'first_name', p.first_name, 'maxlength="60" autocomplete="off"') +
			field('Επώνυμο', 'last_name', p.last_name, 'maxlength="60" autocomplete="off"') +
			field('Κινητό', 'phone', p.phone, 'maxlength="30" inputmode="tel" autocomplete="off"') +
			field('Email', 'email', p.email, 'readonly', 'Αλλάζει από την Ασφάλεια, με τον κωδικό σου.') +
			field('Τίτλος', 'title', p.title, 'maxlength="60" placeholder="π.χ. Σύμβουλος ενέργειας" autocomplete="off"') +
			// (458) Η επωνυμία του: από εδώ μόνο ο ίδιος, για τους άλλους ο διαχειριστής.
			field('Επωνυμία', 'company', p.company, 'maxlength="120" placeholder="π.χ. ΑΦΟΙ ΠΑΠΑΔΟΠΟΥΛΟΥ ΟΕ" autocomplete="off"') +
		'</div>' +
		'<label class="sig-pf__f"><span>Υπογραφή στα email</span><textarea class="ecrm-input" data-pf="signature" rows="3" maxlength="500">' + esc(p.signature || '') + '</textarea></label>' +
		'<div class="sig-pf__prev" data-pf-prev></div>' +
		'<div class="sig-pf__foot"><button type="button" class="ecrm-btn ecrm-btn--primary" data-pf-save>Αποθήκευση</button></div></section>';

	function preview() {
		var v = function (k) { var el = main.querySelector('[data-pf="' + k + '"]'); return el ? el.value.trim() : ''; };
		var line = [(v('first_name') + ' ' + v('last_name')).trim(), v('phone'), p.email].filter(Boolean).join(' · ');
		main.querySelector('[data-pf-prev]').innerHTML = 'Στο PDF προσφοράς: <b>Σύμβουλος</b> ' + esc(line);
	}
	preview();
	main.querySelectorAll('[data-pf]').forEach(function (el) { el.addEventListener('input', preview); });

	wirePhoto(main);

	main.querySelector('[data-pf-save]').addEventListener('click', function () {
		var body = {};
		['first_name', 'last_name', 'phone', 'title', 'company', 'signature'].forEach(function (k) {
			body[k] = main.querySelector('[data-pf="' + k + '"]').value;
		});
		if (!body.first_name.trim() || !body.last_name.trim()) { toast('Το όνομα και το επώνυμο δεν μένουν κενά.', false); return; }
		save(body, function () { toast('Αποθηκεύτηκε.'); render(viewEl('profile')); });
	});
}

/* ---- 2. Ασφάλεια (388) — docs/UI-PROFILE-SECURITY.html ---------------
 *
 * Οι κανόνες του κωδικού ελέγχονται και εδώ, για να βλέπει ο χρήστης πριν
 * πατήσει· ο server (Domain\Security\PasswordPolicy) ελέγχει ξανά, και μόνο
 * εκείνος ξέρει τη λίστα των πιο συνηθισμένων.
 */
var PW_MIN = 10;

function personalParts(p) {
	var out = [];
	[String(p.email || '').split('@')[0], p.display_name, p.first_name, p.last_name].forEach(function (v) {
		v = String(v || '').toLowerCase().trim();
		if (!v) return;
		out.push(v);
		v.split(/[\s._\-]+/).forEach(function (w) { out.push(w); });
	});
	return out.filter(function (w) { return w.length >= 3; });
}

function pwChecks(pw, p) {
	var low = String(pw || '').toLowerCase();
	return {
		length: Array.from(pw || '').length >= PW_MIN,
		personal: !!pw && !personalParts(p).some(function (w) { return low.indexOf(w) !== -1; }),
		simple: !!pw && !/^(.)\1+$/.test(low) && !/^(0123456789|1234567890|12345678910|qwertyuiop)$/.test(low)
	};
}

/* 0–4 γραμμές: μήκος και ποικιλία χαρακτήρων. Ενδεικτικό, όχι κανόνας. */
function pwScore(pw) {
	var n = Array.from(pw || '').length;
	if (!n) return 0;
	var kinds = [/[a-zα-ω]/, /[A-ZΑ-Ω]/, /[0-9]/, /[^A-Za-zΑ-Ωα-ω0-9]/].filter(function (r) { return r.test(pw); }).length;
	var s = n >= 16 ? 3 : n >= 12 ? 2 : n >= PW_MIN ? 1 : 0;
	return Math.min(4, s + (kinds >= 3 ? 1 : 0));
}

function sessionRowHTML(s) {
	var id = esc(s.id);
	return '<div class="sig-pf__sess"><span class="sig-pf__sessic" aria-hidden="true">' + (s.mobile ? '📱' : '💻') + '</span>' +
		'<div><b>' + esc(s.device) + '</b>' + (s.current ? '<span class="sig-pf__now">αυτή η συσκευή</span>' : '') +
		'<small>Σύνδεση ' + esc(s.login) + (s.ip ? ' · IP ' + esc(s.ip) : '') + '</small></div>' +
		(s.current ? '' : '<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-sess-out="' + id + '">Αποσύνδεση</button>') +
		'</div>';
}

function sessionsHTML(list) {
	var others = list.filter(function (s) { return !s.current; }).length;
	return '<section class="sig-pf__card" data-pf-sessions><h3>Πού είμαι συνδεδεμένος</h3>' +
		'<p class="sig-pf__lead">Αν δεν αναγνωρίζεις κάποια σύνδεση, αποσύνδεσέ την και άλλαξε κωδικό.</p>' +
		(list.length ? list.map(sessionRowHTML).join('') : '<p class="sig-pf__lead">Καμία ενεργή σύνδεση.</p>') +
		(others ? '<div class="sig-pf__foot"><button type="button" class="ecrm-btn ecrm-btn--danger" data-sess-all>Αποσύνδεση από όλες τις άλλες</button></div>' : '') +
		'</section>';
}

function securityHTML(main) {
	main.innerHTML = '<div class="ecrm-loading">Φόρτωση…</div>';
	fetch(api('/me/security'), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (d) {
			if (!d || !d.ok) { main.innerHTML = '<div class="ecrm-empty">Σφάλμα.</div>'; return; }
			renderSecurity(main, d);
		})
		.catch(function () { main.innerHTML = '<div class="ecrm-empty">Σφάλμα φόρτωσης.</div>'; });
}

function renderSecurity(main, d) {
	var p = state.data.profile;
	var changed = d.password_changed_at ? 'Τελευταία αλλαγή: ' + d.password_changed_at + '.' : 'Δεν έχει αλλάξει από εδώ.';
	main.innerHTML = '<div data-em-wrap>' + emailCardHTML(d) + '</div><section class="sig-pf__card"><h3>Κωδικός</h3><p class="sig-pf__lead">' + esc(changed) + '</p>' +
		'<div class="sig-pf__grid">' +
			'<label class="sig-pf__f"><span>Τωρινός κωδικός</span><input class="ecrm-input" type="password" data-pw="current" autocomplete="current-password"></label><span></span>' +
			'<label class="sig-pf__f"><span>Νέος κωδικός</span><input class="ecrm-input" type="password" data-pw="new" autocomplete="new-password" maxlength="200">' +
				'<span class="sig-pf__meter" data-pw-meter><i></i><i></i><i></i><i></i></span><small data-pw-score></small></label>' +
			'<label class="sig-pf__f"><span>Ξανά ο νέος</span><input class="ecrm-input" type="password" data-pw="again" autocomplete="new-password" maxlength="200">' +
				'<small data-pw-same></small></label>' +
		'</div>' +
		'<div class="sig-pf__rules" data-pw-rules>' +
			'<span data-rule="length">Τουλάχιστον ' + PW_MIN + ' χαρακτήρες</span>' +
			'<span data-rule="personal">Όχι ίδιος με το email ή το όνομα</span>' +
			'<span data-rule="simple">Όχι από τους πιο συνηθισμένους</span>' +
		'</div>' +
		'<div class="sig-pf__err" data-pw-err hidden></div>' +
		'<div class="sig-pf__foot sig-pf__foot--note"><small>Οι άλλες συνδέσεις σου θα αποσυνδεθούν· εδώ μένεις συνδεδεμένος.</small>' +
			'<button type="button" class="ecrm-btn ecrm-btn--primary" data-pw-save disabled>Αλλαγή κωδικού</button></div>' +
		'</section>' +
		'<div data-pf-2fa></div>' +
		'<div data-pf-sess-wrap>' + sessionsHTML(d.sessions || []) + '</div>';

	var cur = main.querySelector('[data-pw="current"]');
	var nw = main.querySelector('[data-pw="new"]');
	var again = main.querySelector('[data-pw="again"]');
	var btn = main.querySelector('[data-pw-save]');
	var err = main.querySelector('[data-pw-err]');
	var WORDS = ['', 'Αδύναμος', 'Μέτριος', 'Καλός κωδικός', 'Πολύ καλός κωδικός'];

	function check() {
		var c = pwChecks(nw.value, p);
		var score = c.length ? Math.max(1, pwScore(nw.value)) : (nw.value ? 1 : 0);
		main.querySelectorAll('[data-pw-meter] i').forEach(function (i, k) {
			i.className = k < score ? (c.length && score >= 3 ? 'is-ok' : 'is-on') : '';
		});
		main.querySelector('[data-pw-score]').textContent = nw.value ? (c.length ? WORDS[score] : 'Πολύ σύντομος') : '';
		Object.keys(c).forEach(function (k) {
			var el = main.querySelector('[data-rule="' + k + '"]');
			el.classList.toggle('is-ok', !!nw.value && c[k]);
			el.classList.toggle('is-bad', !!nw.value && !c[k]);
		});
		var same = main.querySelector('[data-pw-same]');
		same.textContent = again.value ? (again.value === nw.value ? '✓ Ίδιοι' : 'Δεν είναι ίδιοι') : '';
		same.className = again.value ? (again.value === nw.value ? 'is-ok' : 'is-bad') : '';
		btn.disabled = !(cur.value && c.length && c.personal && c.simple && again.value === nw.value);
		err.hidden = true;
	}
	[cur, nw, again].forEach(function (el) { el.addEventListener('input', check); });

	btn.addEventListener('click', function () {
		btn.disabled = true;
		var label = btn.textContent;
		btn.textContent = 'Αλλαγή…';
		fetch(api('/me/password'), {
			method: 'POST',
			headers: Object.assign({ 'Content-Type': 'application/json' }, H()),
			body: JSON.stringify({ current: cur.value, new: nw.value })
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				btn.textContent = label;
				if (!res || !res.ok) {
					err.hidden = false;
					err.textContent = (res && (res.error || res.message)) || 'Ο κωδικός δεν άλλαξε.';
					btn.disabled = false;
					return;
				}
				var closed = Number(res.closed) || 0;
				toast('Ο κωδικός άλλαξε.' + (closed ? ' Αποσυνδέθηκ' + (closed === 1 ? 'ε 1 άλλη σύνδεση.' : 'αν ' + closed + ' άλλες συνδέσεις.') : ''));
				renderSecurity(main, res);
			})
			.catch(function () { btn.textContent = label; btn.disabled = false; toast('Σφάλμα δικτύου.', false); });
	});

	wireSessions(main);
	wireEmail(main, d);
	load2fa(main.querySelector('[data-pf-2fa]'));
}

/* ---- (459) Αλλαγή email: νέο email + τωρινός κωδικός, σύνδεσμος στο νέο.
 * Η αλλαγή γίνεται όταν πατηθεί ο σύνδεσμος (ισχύει 24 ώρες). */
function emailCardHTML(d) {
	var pending = d.email_pending || '';
	return '<section class="sig-pf__card" data-em-card><h3>Email</h3>' +
		'<p class="sig-pf__lead">Τωρινό: <b>' + esc(d.email || '') + '</b></p>' +
		(pending
			? '<div class="sig-pf__prev">Περιμένει επιβεβαίωση: <b>' + esc(pending) + '</b>. Πάτησε τον σύνδεσμο που στάλθηκε εκεί (ισχύει 24 ώρες).</div>' +
				'<div class="sig-pf__foot"><button type="button" class="ecrm-btn ecrm-btn--ghost" data-em-cancel>Ακύρωση αλλαγής</button></div>'
			: '<div class="sig-pf__grid">' +
				'<label class="sig-pf__f"><span>Νέο email</span><input class="ecrm-input" type="email" data-em="email" autocomplete="email" maxlength="100"></label>' +
				'<label class="sig-pf__f"><span>Τωρινός κωδικός</span><input class="ecrm-input" type="password" data-em="password" autocomplete="current-password"></label>' +
			'</div>' +
			'<div class="sig-pf__err" data-em-err hidden></div>' +
			'<div class="sig-pf__foot sig-pf__foot--note"><small>Θα σταλεί σύνδεσμος στο νέο email· αλλάζει όταν τον πατήσεις.</small>' +
				'<button type="button" class="ecrm-btn ecrm-btn--primary" data-em-save disabled>Αλλαγή email</button></div>') +
	'</section>';
}

function wireEmail(main, d) {
	var card = main.querySelector('[data-em-card]');
	if (!card) return;
	var redraw = function (pending) {
		d.email_pending = pending;
		main.querySelector('[data-em-wrap]').innerHTML = emailCardHTML(d);
		wireEmail(main, d);
	};
	var cancel = card.querySelector('[data-em-cancel]');
	if (cancel) {
		cancel.addEventListener('click', function () {
			cancel.disabled = true;
			fetch(api('/me/email'), { method: 'DELETE', headers: H() })
				.then(function (r) { return r.json(); })
				.then(function () { toast('Η αλλαγή ακυρώθηκε.'); redraw(''); })
				.catch(function () { cancel.disabled = false; toast('Σφάλμα δικτύου.', false); });
		});
		return;
	}
	var email = card.querySelector('[data-em="email"]');
	var pw = card.querySelector('[data-em="password"]');
	var btn = card.querySelector('[data-em-save]');
	var err = card.querySelector('[data-em-err]');
	var check = function () {
		btn.disabled = !(email.value.trim() && email.checkValidity() && pw.value);
		err.hidden = true;
	};
	[email, pw].forEach(function (el) { el.addEventListener('input', check); });
	btn.addEventListener('click', function () {
		btn.disabled = true;
		var label = btn.textContent;
		btn.textContent = 'Αποστολή…';
		fetch(api('/me/email'), {
			method: 'POST',
			headers: Object.assign({ 'Content-Type': 'application/json' }, H()),
			body: JSON.stringify({ email: email.value.trim(), password: pw.value })
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				btn.textContent = label;
				if (!res || !res.ok) {
					err.hidden = false;
					err.textContent = (res && (res.error || res.message)) || 'Το email δεν άλλαξε.';
					btn.disabled = false;
					return;
				}
				toast('Στάλθηκε σύνδεσμος στο ' + res.email_pending + '.');
				redraw(res.email_pending || '');
			})
			.catch(function () { btn.textContent = label; btn.disabled = false; toast('Σφάλμα δικτύου.', false); });
	});
}

/* ---- (406) Σύνδεση σε δύο βήματα — docs/UI-2FA.html ------------------
 *
 * Πάντα προαιρετική. Το QR φτιάχνεται εδώ (ecrm-qr.js): το μυστικό δεν
 * φεύγει προς καμία υπηρεσία. Οι εφεδρικοί κωδικοί φαίνονται μία φορά.
 */
var SHIELD = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.4-7 10-4-1.6-7-5.5-7-10V6z"/></svg>';
var SHIELD_OK = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.4-7 10-4-1.6-7-5.5-7-10V6z"/>' +
	'<path d="M8.5 12l2.4 2.4L15.5 9.8"/></svg>';

function post2fa(path, body, method) {
	return fetch(api('/me/2fa' + path), {
		method: method || 'POST',
		headers: Object.assign({ 'Content-Type': 'application/json' }, H()),
		body: body ? JSON.stringify(body) : undefined
	}).then(function (r) { return r.json(); });
}

function load2fa(box) {
	if (!box) return;
	fetch(api('/me/2fa'), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (d) { if (d && d.ok) render2fa(box, d); })
		.catch(function () {});
}

function render2fa(box, d) {
	if (!d.available) {
		box.innerHTML = '<section class="sig-pf__card sig-2fa"><div class="sig-2fa__hero"><span class="sig-2fa__shield">' + SHIELD + '</span>' +
			'<div><h3>Σύνδεση σε δύο βήματα</h3><p class="sig-pf__lead">Δεν γίνεται σε αυτόν τον server: λείπει η κρυπτογράφηση (libsodium).</p></div></div></section>';
		return;
	}
	if (d.enabled) { renderActive(box, d); return; }

	box.innerHTML = '<section class="sig-pf__card sig-2fa">' +
		'<div class="sig-2fa__hero"><span class="sig-2fa__shield">' + SHIELD + '</span>' +
		'<div><h3>Σύνδεση σε δύο βήματα <span class="sig-2fa__chip">Ανενεργή</span></h3>' +
		'<p class="sig-pf__lead">Προαιρετική. Ένας κλεμμένος κωδικός μόνος του δεν θα φτάνει.</p></div></div>' +
		'<div class="sig-2fa__ben"><div><b>Ένα δευτερόλεπτο</b>Ένας αριθμός από το κινητό, όταν μπαίνεις.</div>' +
		'<div><b>Μία φορά τον μήνα</b>Σε δική σου συσκευή που σε θυμάται.</div>' +
		'<div><b>Χωρίς SMS</b>Δουλεύει και χωρίς σήμα.</div></div>' +
		'<div class="sig-2fa__foot"><button type="button" class="ecrm-btn ecrm-btn--primary" data-2fa-on>Ενεργοποίηση</button>' +
		'<small>Google ή Microsoft Authenticator στο κινητό</small></div></section>';

	box.querySelector('[data-2fa-on]').addEventListener('click', function () {
		var b = this;
		b.disabled = true;
		post2fa('/start').then(function (res) {
			if (!res || !res.ok) { b.disabled = false; toast((res && res.error) || 'Δεν έγινε.', false); return; }
			stepScan(box, res);
		}).catch(function () { b.disabled = false; toast('Σφάλμα δικτύου.', false); });
	});
}

function stepper(cur) {
	var names = ['Σκανάρισμα', 'Έλεγχος', 'Εφεδρικοί'];
	return '<div class="sig-2fa__steps">' + names.map(function (n, i) {
		var cls = i < cur ? ' is-done' : (i === cur ? ' is-cur' : '');
		return (i ? '<span class="sig-2fa__ln' + (i <= cur ? ' is-done' : '') + '"></span>' : '') +
			'<span class="sig-2fa__st' + cls + '"><i>' + (i < cur ? '✓' : (i + 1)) + '</i><span>' + esc(n) + '</span></span>';
	}).join('') + '</div>';
}

function stepScan(box, setup) {
	box.innerHTML = '<section class="sig-pf__card sig-2fa">' + stepper(0) +
		'<div class="sig-2fa__setup"><div class="sig-2fa__qr">' + qrSvg(setup.uri) + '</div>' +
		'<div><ol class="sig-2fa__how"><li>Άνοιξε το Authenticator στο κινητό σου.</li><li>Πάτα «+» και στόχευσε τον κωδικό.</li>' +
		'<li>Δεν σκανάρει; Γράψε το κλειδί:</li></ol>' +
		'<div class="sig-2fa__key"><code>' + esc(setup.grouped) + '</code>' +
		'<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-2fa-copy>Αντιγραφή</button></div></div></div>' +
		'<div class="sig-2fa__foot is-end"><button type="button" class="ecrm-btn ecrm-btn--ghost" data-2fa-cancel>Άκυρο</button>' +
		'<button type="button" class="ecrm-btn ecrm-btn--primary" data-2fa-next>Επόμενο</button></div></section>';

	box.querySelector('[data-2fa-copy]').addEventListener('click', function () {
		copyText(setup.secret, 'Το κλειδί αντιγράφηκε.');
	});
	box.querySelector('[data-2fa-cancel]').addEventListener('click', function () { load2fa(box); });
	box.querySelector('[data-2fa-next]').addEventListener('click', function () { stepCode(box, setup); });
}

function codeInputHTML() {
	return '<input class="sig-2fa__code" data-2fa-code inputmode="numeric" autocomplete="one-time-code" maxlength="7" ' +
		'placeholder="••••••" aria-label="Αριθμός 6 ψηφίων">';
}

function digitsOf(input) { return String(input.value || '').replace(/\D/g, ''); }

function stepCode(box, setup) {
	box.innerHTML = '<section class="sig-pf__card sig-2fa">' + stepper(1) +
		'<h3>Γράψε τον αριθμό</h3><p class="sig-pf__lead">Αυτόν που δείχνει τώρα η εφαρμογή για το Energy CRM.</p>' +
		codeInputHTML() + '<div class="sig-pf__err" data-2fa-err hidden></div>' +
		'<div class="sig-2fa__foot is-end"><button type="button" class="ecrm-btn ecrm-btn--ghost" data-2fa-back>Πίσω</button>' +
		'<button type="button" class="ecrm-btn ecrm-btn--primary" data-2fa-check disabled>Έλεγχος</button></div></section>';

	var input = box.querySelector('[data-2fa-code]');
	var btn = box.querySelector('[data-2fa-check]');
	var err = box.querySelector('[data-2fa-err]');
	input.focus();
	input.addEventListener('input', function () { btn.disabled = digitsOf(input).length !== 6; err.hidden = true; input.classList.remove('is-bad'); });
	input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !btn.disabled) btn.click(); });
	box.querySelector('[data-2fa-back]').addEventListener('click', function () { stepScan(box, setup); });
	btn.addEventListener('click', function () {
		btn.disabled = true;
		post2fa('/confirm', { code: digitsOf(input) }).then(function (res) {
			if (!res || !res.ok) {
				err.hidden = false; err.textContent = (res && res.error) || 'Δεν έγινε.';
				input.classList.add('is-bad'); input.select(); btn.disabled = false;
				return;
			}
			stepCodes(box, res);
		}).catch(function () { btn.disabled = false; toast('Σφάλμα δικτύου.', false); });
	});
}

function codesText(codes) {
	var me = state.data.profile;
	return 'Energy CRM — εφεδρικοί κωδικοί σύνδεσης\n' + (me.email || '') + '\n\n' +
		codes.map(function (c, i) { return (i + 1) + '. ' + c; }).join('\n') +
		'\n\nΚάθε κωδικός δουλεύει μία φορά. Φύλαξέ τους μακριά από το κινητό.\n';
}

function vaultHTML(codes) {
	var me = state.data.profile;
	return '<div class="sig-2fa__vault"><div class="sig-2fa__vtop"><span>ENERGY CRM · ' + esc(me.email || '') + '</span>' +
		'<span>' + esc(new Date().toLocaleDateString('el-GR')) + '</span></div>' +
		'<div class="sig-2fa__vgrid">' + codes.map(function (c, i) { return '<span><i>' + (i + 1) + '</i>' + esc(c) + '</span>'; }).join('') + '</div></div>' +
		'<div class="sig-2fa__warn">Φαίνονται μόνο τώρα. Φύλαξέ τους μακριά από το κινητό.</div>';
}

function wireVault(box, codes) {
	box.querySelector('[data-2fa-ccopy]').addEventListener('click', function () { copyText(codesText(codes), 'Οι κωδικοί αντιγράφηκαν.'); });
	box.querySelector('[data-2fa-cdl]').addEventListener('click', function () {
		var a = document.createElement('a');
		a.href = URL.createObjectURL(new Blob([codesText(codes)], { type: 'text/plain;charset=utf-8' }));
		a.download = 'energy-crm-efedrikoi-kodikoi.txt';
		document.body.appendChild(a); a.click(); a.remove();
		setTimeout(function () { URL.revokeObjectURL(a.href); }, 10000);
	});
	box.querySelector('[data-2fa-cprint]').addEventListener('click', function () {
		openBlobPage('<!doctype html><html lang="el"><head><meta charset="utf-8"><title>Εφεδρικοί κωδικοί</title></head>' +
			'<body data-page style="font:16px/1.6 ui-monospace,Menlo,Consolas,monospace;padding:32px"><pre>' + esc(codesText(codes)) + '</pre></body></html>',
			function (doc, win) { win.print(); });
	});
}

function vaultButtonsHTML() {
	return '<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-2fa-ccopy>Αντιγραφή</button>' +
		'<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-2fa-cprint>Εκτύπωση</button>' +
		'<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-2fa-cdl>Λήψη</button>';
}

function stepCodes(box, res) {
	box.innerHTML = '<section class="sig-pf__card sig-2fa">' + stepper(2) +
		'<div class="sig-2fa__ok">✓ Η εφαρμογή συνδέθηκε.</div>' +
		'<h3>Κράτα τους εφεδρικούς κωδικούς</h3><p class="sig-pf__lead">Αν χάσεις το κινητό, μπαίνεις με έναν από αυτούς. Ο καθένας δουλεύει μία φορά.</p>' +
		vaultHTML(res.codes || []) +
		'<div class="sig-2fa__foot">' + vaultButtonsHTML() + '<span class="sig-2fa__sp"></span>' +
		'<button type="button" class="ecrm-btn ecrm-btn--primary" data-2fa-done>Τους κράτησα</button></div></section>';
	wireVault(box, res.codes || []);
	box.querySelector('[data-2fa-done]').addEventListener('click', function () {
		toast('Η σύνδεση σε δύο βήματα ενεργοποιήθηκε.');
		renderActive(box, res);
	});
}

function deviceRowHTML(dv) {
	return '<div class="sig-pf__sess"><span class="sig-pf__sessic" aria-hidden="true">' + (dv.mobile ? '📱' : '💻') + '</span>' +
		'<div><b>' + esc(dv.label || 'Συσκευή') + '</b>' + (dv.current ? '<span class="sig-pf__now">αυτή η συσκευή</span>' : '') +
		'<small>έως ' + esc(dv.until) + '</small></div>' +
		'<button type="button" class="ecrm-btn ecrm-btn--ghost ecrm-btn--sm" data-2fa-forget="' + esc(dv.id) + '">Ξέχνα την</button></div>';
}

function renderActive(box, d) {
	var devices = d.devices || [];
	box.innerHTML = '<section class="sig-pf__card sig-2fa sig-2fa--on">' +
		'<div class="sig-2fa__hero"><span class="sig-2fa__shield is-on">' + SHIELD_OK + '</span>' +
		'<div><h3>Προστατεύεσαι <span class="sig-2fa__chip is-on">Ενεργή</span></h3>' +
		'<p class="sig-2fa__sub">Σύνδεση σε δύο βήματα' + (d.since ? ' από ' + esc(d.since) : '') + ', με Authenticator.</p></div></div>' +
		'<div class="sig-2fa__stats"><div><small>Εφεδρικοί κωδικοί</small><b>' + esc(d.backup_left) + ' από 8</b></div>' +
		'<div><small>Συσκευές που με θυμούνται</small><b>' + devices.length + '</b></div>' +
		'<div><small>Τελευταίος έλεγχος</small><b>' + esc(d.last_used || '—') + '</b></div></div>' +
		'<div class="sig-2fa__foot"><button type="button" class="ecrm-btn ecrm-btn--sm sig-2fa__glass" data-2fa-new>Νέοι εφεδρικοί κωδικοί</button>' +
		'<button type="button" class="ecrm-btn ecrm-btn--sm sig-2fa__white" data-2fa-off>Απενεργοποίηση</button></div>' +
		'<div data-2fa-panel></div></section>' +
		'<section class="sig-pf__card"><h3>Συσκευές που με θυμούνται</h3>' +
		'<p class="sig-pf__lead">Εδώ δεν ζητείται αριθμός για 30 ημέρες. Αλλαγή κωδικού τις ξεχνά όλες.</p>' +
		(devices.length ? devices.map(deviceRowHTML).join('') : '<p class="sig-pf__lead">Καμία.</p>') +
		(devices.length > 1 ? '<div class="sig-pf__foot"><button type="button" class="ecrm-btn ecrm-btn--ghost" data-2fa-forget-all>Ξέχνα όλες</button></div>' : '') +
		'</section>';

	var panel = box.querySelector('[data-2fa-panel]');

	box.querySelector('[data-2fa-new]').addEventListener('click', function () {
		panel.innerHTML = '<div class="sig-2fa__panel"><p>Για νέους εφεδρικούς, γράψε τον αριθμό της εφαρμογής. Οι παλιοί παύουν να ισχύουν.</p>' +
			codeInputHTML() + '<div class="sig-pf__err" data-2fa-err hidden></div>' +
			'<div class="sig-2fa__foot is-end"><button type="button" class="ecrm-btn ecrm-btn--primary" data-2fa-go>Νέοι κωδικοί</button></div></div>';
		var input = panel.querySelector('[data-2fa-code]');
		input.focus();
		panel.querySelector('[data-2fa-go]').addEventListener('click', function () {
			var b = this; b.disabled = true;
			post2fa('/codes', { code: digitsOf(input) }).then(function (res) {
				if (!res || !res.ok) { b.disabled = false; showErr(panel, res); return; }
				panel.innerHTML = '<div class="sig-2fa__panel">' + vaultHTML(res.codes || []) + '<div class="sig-2fa__foot">' + vaultButtonsHTML() + '</div></div>';
				wireVault(panel, res.codes || []);
			}).catch(function () { b.disabled = false; toast('Σφάλμα δικτύου.', false); });
		});
	});

	box.querySelector('[data-2fa-off]').addEventListener('click', function () {
		panel.innerHTML = '<div class="sig-2fa__panel"><p>Για απενεργοποίηση, ο κωδικός πρόσβασης και ένας αριθμός από την εφαρμογή.</p>' +
			'<input class="ecrm-input" type="password" data-2fa-pw autocomplete="current-password" placeholder="Κωδικός πρόσβασης">' +
			codeInputHTML() + '<div class="sig-pf__err" data-2fa-err hidden></div>' +
			'<div class="sig-2fa__foot is-end"><button type="button" class="ecrm-btn ecrm-btn--danger" data-2fa-go>Απενεργοποίηση</button></div></div>';
		panel.querySelector('[data-2fa-pw]').focus();
		panel.querySelector('[data-2fa-go]').addEventListener('click', function () {
			var b = this; b.disabled = true;
			post2fa('/disable', { password: panel.querySelector('[data-2fa-pw]').value, code: digitsOf(panel.querySelector('[data-2fa-code]')) })
				.then(function (res) {
					if (!res || !res.ok) { b.disabled = false; showErr(panel, res); return; }
					toast('Η σύνδεση σε δύο βήματα απενεργοποιήθηκε.');
					render2fa(box, res);
				}).catch(function () { b.disabled = false; toast('Σφάλμα δικτύου.', false); });
		});
	});

	box.querySelectorAll('[data-2fa-forget]').forEach(function (b) {
		b.addEventListener('click', function () {
			b.disabled = true;
			post2fa('/devices/' + encodeURIComponent(b.getAttribute('data-2fa-forget')), null, 'DELETE').then(function (res) {
				if (!res || !res.ok) { b.disabled = false; toast((res && res.error) || 'Δεν έγινε.', false); return; }
				toast('Η συσκευή ξεχάστηκε.');
				renderActive(box, res);
			}).catch(function () { b.disabled = false; toast('Σφάλμα δικτύου.', false); });
		});
	});

	var all = box.querySelector('[data-2fa-forget-all]');
	if (all) all.addEventListener('click', function () {
		all.disabled = true;
		post2fa('/devices', null, 'DELETE').then(function (res) {
			if (!res || !res.ok) { all.disabled = false; toast((res && res.error) || 'Δεν έγινε.', false); return; }
			toast('Ξεχάστηκαν όλες οι συσκευές.');
			renderActive(box, res);
		}).catch(function () { all.disabled = false; toast('Σφάλμα δικτύου.', false); });
	});
}

function showErr(panel, res) {
	var err = panel.querySelector('[data-2fa-err]');
	err.hidden = false;
	err.textContent = (res && res.error) || 'Δεν έγινε.';
	var input = panel.querySelector('[data-2fa-code]');
	if (input) { input.classList.add('is-bad'); input.select(); }
}

function copyText(text, done) {
	if (navigator.clipboard && navigator.clipboard.writeText) {
		navigator.clipboard.writeText(text).then(function () { toast(done); }, function () { toast('Δεν αντιγράφηκε.', false); });
	} else {
		toast('Δεν αντιγράφηκε.', false);
	}
}

function wireSessions(main) {
	var wrap = main.querySelector('[data-pf-sess-wrap]');
	function redraw(list) { wrap.innerHTML = sessionsHTML(list); wireSessions(main); }

	wrap.querySelectorAll('[data-sess-out]').forEach(function (b) {
		b.addEventListener('click', function () {
			b.disabled = true;
			fetch(api('/me/sessions/' + encodeURIComponent(b.getAttribute('data-sess-out'))), { method: 'DELETE', headers: H() })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (!res || !res.ok) { b.disabled = false; toast((res && res.error) || 'Δεν έγινε.', false); return; }
					toast('Η σύνδεση αποσυνδέθηκε.');
					redraw(res.sessions || []);
				})
				.catch(function () { b.disabled = false; toast('Σφάλμα δικτύου.', false); });
		});
	});

	var all = wrap.querySelector('[data-sess-all]');
	if (all) all.addEventListener('click', function () {
		all.disabled = true;
		fetch(api('/me/sessions'), { method: 'DELETE', headers: H() })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (!res || !res.ok) { all.disabled = false; toast((res && res.error) || 'Δεν έγινε.', false); return; }
				var n = Number(res.closed) || 0;
				toast(n === 1 ? 'Αποσυνδέθηκε 1 σύνδεση.' : 'Αποσυνδέθηκαν ' + n + ' συνδέσεις.');
				redraw(res.sessions || []);
			})
			.catch(function () { all.disabled = false; toast('Σφάλμα δικτύου.', false); });
	});
}

/* ---- 3. Ειδοποιήσεις ------------------------------------------------ */

function switchHTML(key, on, label, sub) {
	return '<div class="sig-pf__row"><div><b>' + esc(label) + '</b><small>' + esc(sub) + '</small></div>' +
		'<button type="button" class="sig-pf__sw' + (on ? ' is-on' : '') + '" role="switch" aria-checked="' + (on ? 'true' : 'false') + '" data-pf-flag="' + esc(key) + '" aria-label="' + esc(label) + '"></button></div>';
}

function notificationsHTML(main) {
	var p = state.data.profile;
	main.innerHTML = '<section class="sig-pf__card"><h3>Ειδοποιήσεις</h3>' +
		'<p class="sig-pf__lead">Στο καμπανάκι του CRM έρχονται πάντα όλα. Εδώ διαλέγεις ποια θέλεις και με email.</p>' +
		switchHTML('notify_status_email', p.notify_status_email, 'Email όταν μια αίτησή μου θέλει ενέργεια', 'Εκκρεμότητα, οφειλή ή απόρριψη.') +
		switchHTML('notify_digest_email', p.notify_digest_email, 'Ημερήσια σύνοψη με email', 'Κάθε πρωί: ό,τι περιμένει, εργασίες, έγγραφα που λείπουν.') +
		switchHTML('quiet', p.quiet, 'Μην με ενοχλείς', 'Χωρίς email 21:00–08:00 και την Κυριακή. Στο CRM μαζεύονται κανονικά.') +
		'</section>';
	main.querySelectorAll('[data-pf-flag]').forEach(function (b) {
		b.addEventListener('click', function () {
			var k = b.getAttribute('data-pf-flag');
			var patch = {};
			patch[k] = !b.classList.contains('is-on');
			save(patch, function () { notificationsHTML(main); toast('Αποθηκεύτηκε.'); });
		});
	});
}

/* ---- 4. Εμφάνιση ---------------------------------------------------- */

function segHTML(attr, items, current) {
	return '<span class="sig-pf__seg" role="group">' + items.map(function (it) {
		var on = it[0] === current;
		return '<button type="button" ' + attr + '="' + esc(it[0]) + '" class="' + (on ? 'is-on' : '') + '" aria-pressed="' + (on ? 'true' : 'false') + '">' + esc(it[1]) + '</button>';
	}).join('') + '</span>';
}

function lookHTML(main) {
	var app = document.getElementById('ecrm-app');
	var root = app ? app.closest('.ecrm') || app : null;
	var theme = root ? root.getAttribute('data-theme') : 'light';
	var p = state.data.profile;
	var collapsed = app && app.getAttribute('data-collapsed') === '1';

	main.innerHTML = '<section class="sig-pf__card"><h3>Εμφάνιση</h3><p class="sig-pf__lead">Ισχύουν σε κάθε συσκευή που μπαίνεις.</p>' +
		'<div class="sig-pf__row"><div><b>Θέμα</b><small>Ανοιχτό ή σκούρο.</small></div>' + segHTML('data-pf-theme', [['light', 'Ανοιχτό'], ['dark', 'Σκούρο']], theme) + '</div>' +
		(state.data.can_ui
			? '<div class="sig-pf__row"><div><b>Εμφάνιση CRM</b><small>Η νέα ή η κλασική.</small></div>' + segHTML('data-pf-ui', [['signature', 'Νέα'], ['classic', 'Κλασική']], state.data.ui) + '</div>'
			: '') +
		'<div class="sig-pf__row"><div><b>Μέγεθος γραμμάτων</b><small>Για όσους κουράζονται στην οθόνη.</small></div>' + segHTML('data-pf-font', [['normal', 'Κανονικό'], ['large', 'Μεγάλο']], p.font) + '</div>' +
		'<div class="sig-pf__row is-desk"><div><b>Στενή πλαϊνή στήλη</b><small>Μόνο εικονίδια στο μενού, περισσότερος χώρος. Σε αυτόν τον υπολογιστή.</small></div>' +
			'<button type="button" class="sig-pf__sw' + (collapsed ? ' is-on' : '') + '" role="switch" aria-checked="' + (collapsed ? 'true' : 'false') + '" data-pf-collapse aria-label="Στενή πλαϊνή στήλη"></button></div>' +
		'</section>';

	main.querySelectorAll('[data-pf-theme]').forEach(function (b) {
		b.addEventListener('click', function () {
			// Ο ίδιος διακόπτης της μπάρας: αποθηκεύει και αλλάζει χρώματα.
			var want = b.getAttribute('data-pf-theme');
			var now = root ? root.getAttribute('data-theme') : '';
			var sw = document.querySelector('[data-theme-toggle]');
			if (want !== now && sw) { sw.click(); }
			setTimeout(function () { lookHTML(main); }, 50);
		});
	});
	main.querySelectorAll('[data-pf-ui]').forEach(function (b) {
		b.addEventListener('click', function () {
			if (b.getAttribute('data-pf-ui') === state.data.ui) { return; }
			var sw = document.querySelector('[data-ui-toggle]');
			if (sw) { sw.click(); }
		});
	});
	main.querySelectorAll('[data-pf-font]').forEach(function (b) {
		b.addEventListener('click', function () {
			var f = b.getAttribute('data-pf-font');
			if (app) { app.setAttribute('data-fs', f); }
			save({ font: f }, function () { lookHTML(main); });
		});
	});
	var col = main.querySelector('[data-pf-collapse]');
	col.addEventListener('click', function () {
		var btn = document.querySelector('[data-collapse]');
		if (btn) { btn.click(); }
		lookHTML(main);
	});
}

/* ---- 5. Η δουλειά μου ---------------------------------------------- */

function workHTML(main) {
	var p = state.data.profile;

	main.innerHTML = '<section class="sig-pf__card"><h3>Η δουλειά μου</h3><p class="sig-pf__lead">Για να ξεκινάς πιο γρήγορα. Ισχύουν από την επόμενη φόρτωση της σελίδας.</p>' +
		'<div class="sig-pf__row is-wrap"><div><b>Πρώτη οθόνη</b><small>Τι ανοίγει όταν μπαίνεις.</small></div>' + segHTML('data-pf-start', START, p.start_view) + '</div>' +
		'<div class="sig-pf__row"><div><b>Οι λίστες ξεκινούν με</b><small>Συμβάσεις, Πελάτες, Εργασίες.</small></div>' +
			segHTML('data-pf-scope', [['own', 'Δικά μου'], ['team', 'Ομάδας']], p.scope || 'own') + '</div>' +
		'<div class="sig-pf__row is-block"><div><b>Αγαπημένοι πάροχοι</b><small>Μπαίνουν πρώτοι στη «Νέα αίτηση».</small></div><div class="sig-pf__chips" data-pf-favs><span class="sig-pf__muted">Φόρτωση…</span></div></div>' +
		'<div class="sig-pf__row is-block"><div><b>Ο σύνδεσμός μου για υποψηφίους</b><small>Όποιος τον ανοίξει αφήνει στοιχεία και έρχεται σε σένα.</small></div><div data-pf-link>' +
			'<button type="button" class="ecrm-btn ecrm-btn--ghost" data-pf-showlink>Δείξε τον σύνδεσμο</button></div></div>' +
		'</section>';

	main.querySelectorAll('[data-pf-start]').forEach(function (b) {
		b.addEventListener('click', function () { save({ start_view: b.getAttribute('data-pf-start') }, function () { workHTML(main); toast('Αποθηκεύτηκε.'); }); });
	});
	main.querySelectorAll('[data-pf-scope]').forEach(function (b) {
		b.addEventListener('click', function () { save({ scope: b.getAttribute('data-pf-scope') }, function () { workHTML(main); toast('Αποθηκεύτηκε.'); }); });
	});
	favourites(main);
	main.querySelector('[data-pf-showlink]').addEventListener('click', function () { showLink(main); });
	if (state.link) { showLink(main); }
}

function favourites(main) {
	var box = main.querySelector('[data-pf-favs]');
	function paint() {
		var favs = state.data.profile.fav_providers || [];
		var list = state.providers || [];
		if (!list.length) { box.innerHTML = '<span class="sig-pf__muted">Δεν σου έχει δοθεί κανένας πάροχος ακόμα.</span>'; return; }
		box.innerHTML = list.map(function (pr) {
			var on = favs.indexOf(+pr.id) >= 0;
			return '<button type="button" class="sig-pf__chip' + (on ? ' is-on' : '') + '" data-pf-fav="' + esc(String(pr.id)) + '" aria-pressed="' + (on ? 'true' : 'false') + '">' +
				providerMark(pr.name, pr.logo_url) + '<span>' + esc(pr.name) + '</span></button>';
		}).join('');
		box.querySelectorAll('[data-pf-fav]').forEach(function (b) {
			b.addEventListener('click', function () {
				var id = +b.getAttribute('data-pf-fav');
				var cur = (state.data.profile.fav_providers || []).slice();
				var i = cur.indexOf(id);
				if (i >= 0) { cur.splice(i, 1); } else { cur.push(id); }
				save({ fav_providers: cur }, paint);
			});
		});
	}
	if (state.providers) { paint(); return; }
	fetch(api('/providers'), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (d) { state.providers = (d && d.providers) || []; paint(); })
		.catch(function () { box.innerHTML = '<span class="sig-pf__muted">Δεν φόρτωσαν οι πάροχοι.</span>'; });
}

function showLink(main) {
	var box = main.querySelector('[data-pf-link]');
	function paint() {
		var l = state.link;
		box.innerHTML = '<div class="sig-pf__link"><input class="ecrm-input" value="' + esc(l.url) + '" readonly data-pf-url aria-label="Ο σύνδεσμός μου">' +
			'<button type="button" class="ecrm-btn ecrm-btn--ghost" data-pf-copy>Αντιγραφή</button>' +
			'<button type="button" class="ecrm-btn ecrm-btn--ghost" data-pf-qr>Αφίσα QR</button></div>';
		box.querySelector('[data-pf-copy]').addEventListener('click', function () {
			var inp = box.querySelector('[data-pf-url]');
			inp.select();
			var ok = false;
			try { ok = document.execCommand('copy'); } catch (e) {}
			if (navigator.clipboard) { navigator.clipboard.writeText(l.url).then(function () { toast('Αντιγράφηκε.'); }, function () { if (ok) { toast('Αντιγράφηκε.'); } }); }
			else if (ok) { toast('Αντιγράφηκε.'); }
		});
		box.querySelector('[data-pf-qr]').addEventListener('click', function () {
			// Ίδια αφίσα με τους Υποψήφιους (344): ο σύνδεσμος με via=qr.
			var target = l.url + (l.url.indexOf('?') >= 0 ? '&' : '?') + 'via=qr';
			var opened = openBlobPage(qrPosterHtml(target, { name: l.name || '', company: l.company || '' }), wireQrPoster);
			if (!opened) { toast('Ο browser μπλόκαρε το νέο παράθυρο. Επίτρεψέ το και ξαναπάτα.', false); }
		});
	}
	if (state.link) { paint(); return; }
	fetch(api('/intake/link'), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (res) {
			if (!res || !res.ok || !res.url) { toast('Δεν ήταν δυνατή η δημιουργία συνδέσμου.', false); return; }
			state.link = { url: res.url, name: res.name || '', company: res.company || '' };
			paint();
		})
		.catch(function () { toast('Σφάλμα δικτύου.', false); });
}

/* ---- 6. Τα νούμερά μου --------------------------------------------- */

function numbersHTML(main) {
	main.innerHTML = '<section class="sig-pf__card"><h3>Τα νούμερά μου</h3><p class="sig-pf__lead">Αυτός ο μήνας. Μόνο ανάγνωση.</p><div data-pf-nums><span class="sig-pf__muted">Φόρτωση…</span></div></section>';
	fetch(api('/dashboard'), { headers: H() })
		.then(function (r) { return r.json(); })
		.then(function (d) {
			var box = main.querySelector('[data-pf-nums]');
			if (!box) { return; }
			var t = (d && d.tiles) || {};
			var lvl = (d && d.level) || {};
			var tg = d && d.target;
			var stat = function (label, value, extra) {
				return '<div class="sig-pf__stat"><small>' + esc(label) + '</small><b>' + esc(value) + '</b>' + (extra || '') + '</div>';
			};
			var bar = tg && tg.target > 0
				? '<span class="sig-pf__bar"><i style="width:' + esc(String(Math.min(100, Math.round(100 * tg.done / tg.target)))) + '%"></i></span>'
				: '';
			var money = t.closed_month_commission != null
				? stat('Προμήθειες μήνα', '€' + Number(t.closed_month_commission || 0).toLocaleString('el-GR', { maximumFractionDigits: 0 }))
				: stat('Ανοιχτές αιτήσεις', String(Number(t.open) || 0));
			box.innerHTML = '<div class="sig-pf__stats">' +
				stat('Κλεισμένες μήνα', String(Number(t.closed_month) || 0)) +
				(tg && tg.target > 0 ? stat('Στόχος μήνα', String(Number(tg.done) || 0) + ' / ' + String(Number(tg.target) || 0), bar) : stat('Στόχος μήνα', 'Χωρίς στόχο')) +
				money + '</div>' +
				'<div class="sig-pf__row"><div><b>Level: ' + esc(lvl.current || 'Χωρίς level') + '</b><small>' +
					(lvl.next ? esc(String(Number(lvl.remaining) || 0)) + ' ακόμα για ' + esc(lvl.next) : 'Το ψηλότερο level') + '</small></div>' +
					'<button type="button" class="ecrm-btn ecrm-btn--ghost" data-pf-goto="dashboard">Αρχική ›</button></div>';
			var go = box.querySelector('[data-pf-goto]');
			if (go) {
				go.addEventListener('click', function () {
					var nav = document.querySelector('.ecrm-nav__item[data-go="dashboard"]');
					if (nav) { nav.click(); }
				});
			}
		})
		.catch(function () { var box = main.querySelector('[data-pf-nums]'); if (box) { box.innerHTML = '<span class="sig-pf__muted">Δεν φόρτωσαν.</span>'; } });
}
