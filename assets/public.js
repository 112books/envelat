/* Carrega el vídeo extern només quan es demana. */
document.addEventListener('click', function (e) {
	var button = e.target.closest('[data-envelat-embed]');
	if (!button) { return; }
	// L'atribut el pot haver escrit qualsevol autor: no s'insereix mai com a HTML.
	var parsed = new DOMParser().parseFromString(decodeURIComponent(button.getAttribute('data-envelat-embed')), 'text/html');
	var source = parsed.querySelector('iframe');
	if (!source || !source.getAttribute('src')) { return; }
	var url = new URL(source.getAttribute('src'), location.href);
	if ((url.protocol !== 'https:' && url.protocol !== 'http:') || url.host === location.host) { return; }
	var frame = document.createElement('iframe');
	['title', 'allow', 'allowfullscreen', 'width', 'height'].forEach(function (name) {
		if (source.hasAttribute(name)) { frame.setAttribute(name, source.getAttribute(name)); }
	});
	frame.src = url.href;
	// Sense mida pròpia un iframe fa 300×150: ocupa l'amplada i manté la proporció del vídeo.
	frame.className = 'envelat-video-frame';
	button.replaceWith(frame);
	frame.focus();
});
/* El mapa d'OpenStreetMap només es carrega quan es demana. */
document.addEventListener('click', function (e) {
	var button = e.target.closest('[data-envelat-map]');
	if (!button) { return; }
	var url = new URL(button.getAttribute('data-envelat-map'), location.href);
	// L'atribut el pot haver escrit qualsevol autor: només s'accepta el mapa d'OpenStreetMap.
	if (url.protocol !== 'https:' || url.host !== 'www.openstreetmap.org' || url.pathname !== '/export/embed.html') { return; }
	var frame = document.createElement('iframe');
	frame.src = url.href;
	frame.title = button.getAttribute('data-title');
	frame.className = 'envelat-map-frame';
	button.replaceWith(frame);
	frame.focus();
});
/* Vistes de les llistes, carrusel, copiar l'enllaç i avís per a les estadístiques. */
(function () {
	var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	function centre(track, item, smooth) {
		if (!item) { return; }
		track.scrollTo({ left: item.offsetLeft - (track.clientWidth - item.offsetWidth) / 2, behavior: smooth && !calm ? 'smooth' : 'auto' });
	}
	function animate(box) {
		if (calm || !('IntersectionObserver' in window) || !box.classList.contains('envelat-view-cards')) { return; }
		var seen = new IntersectionObserver(function (entries) {
			var n = 0;
			entries.forEach(function (entry) {
				if (!entry.isIntersecting) { return; }
				setTimeout(function () { entry.target.classList.remove('envelat-waiting'); }, 80 * n++);
				seen.unobserve(entry.target);
			});
		}, { threshold: 0.1 });
		box.querySelectorAll('.envelat-only-list > li, :scope > .envelat-list:not(.envelat-only-list) > li').forEach(function (li) {
			li.classList.add('envelat-waiting');
			seen.observe(li);
		});
	}
	function show(box, view) {
		box.className = 'envelat-items envelat-view-' + view;
		box.querySelectorAll('li').forEach(function (li) { li.classList.remove('envelat-waiting'); });
		if (view === 'slider') {
			var track = box.querySelector('.envelat-track');
			if (track) { centre(track, track.querySelector('[data-envelat-next]'), false); }
		}
		animate(box);
	}
	document.querySelectorAll('.envelat-items').forEach(function (box) {
		var group = box.parentNode.querySelector('.envelat-switch'), view = (box.className.match(/envelat-view-(\w+)/) || [])[1];
		if (group) {
			var saved = null;
			try { saved = window.localStorage.getItem('envelat-view'); } catch (e) {}
			if (saved && group.querySelector('[data-envelat-view="' + saved.replace(/\W/g, '') + '"]')) { view = saved; }
			group.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.envelatView === view)); });
		}
		show(box, view);
	});
	document.addEventListener('click', function (e) {
		var button = e.target.closest('[data-envelat-view]');
		if (button) {
			var group = button.parentNode, box = group.parentNode.querySelector('.envelat-items');
			group.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', String(b === button)); });
			try { window.localStorage.setItem('envelat-view', button.dataset.envelatView); } catch (err) {}
			show(box, button.dataset.envelatView);
		}
		var arrow = e.target.closest('[data-envelat-slide]');
		if (arrow) {
			var track = arrow.parentNode.querySelector('.envelat-track'), item = track.querySelector('li');
			track.scrollBy({ left: Number(arrow.dataset.envelatSlide) * (item ? item.offsetWidth + 16 : 300), behavior: calm ? 'auto' : 'smooth' });
		}
		var copy = e.target.closest('[data-envelat-copy]');
		if (copy && navigator.clipboard) {
			navigator.clipboard.writeText(copy.dataset.envelatCopy).then(function () {
				var label = copy.querySelector('span');
				var name = copy.title;
				label.setAttribute('role', 'status');
				label.textContent = copy.dataset.done;
				// El botó només té icona: l'avís es veu una estona.
				label.classList.remove('envelat-sr');
				setTimeout(function () { label.textContent = name; label.classList.add('envelat-sr'); }, 2500);
			});
		}
		var tracked = e.target.closest('[data-envelat-track]');
		if (tracked) {
			document.dispatchEvent(new CustomEvent('envelat:track', { detail: { action: tracked.dataset.envelatTrack, id: tracked.dataset.envelatId || '', name: tracked.getAttribute('data-goatcounter-click') } }));
		}
	});
	// L'explicació d'una sala es pot tancar amb Esc sense moure el ratolí ni el focus.
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			document.querySelectorAll('.envelat-tip').forEach(function (tip) { tip.classList.add('envelat-tip-off'); });
		}
	});
	['mouseover', 'focusin'].forEach(function (type) {
		document.addEventListener(type, function (e) {
			var tip = e.target.closest && e.target.closest('.envelat-tip');
			if (tip && !tip.contains(e.relatedTarget)) { tip.classList.remove('envelat-tip-off'); }
		});
	});
})();
/* Imprimir la pàgina d'una activitat, amb les preguntes obertes. */
(function () {
	var opened = [];
	window.addEventListener('beforeprint', function () {
		opened = Array.prototype.filter.call(document.querySelectorAll('.envelat-faq details'), function (d) { return !d.open; });
		opened.forEach(function (d) { d.open = true; });
	});
	window.addEventListener('afterprint', function () { opened.forEach(function (d) { d.open = false; }); });
	document.addEventListener('click', function (e) {
		if (e.target.closest('[data-envelat-print]')) { window.print(); }
	});
})();
/* Avís de darrera hora: surt si no s'ha tancat, i es recorda quan es tanca. */
(function () {
	var box = document.querySelector('[data-envelat-promo]');
	if (!box) { return; }
	var key = 'envelat-promo', id = box.getAttribute('data-envelat-promo');
	try { if (localStorage.getItem(key) === id) { return; } } catch (e) {}
	box.hidden = false;
	box.querySelector('[data-envelat-promo-close]').addEventListener('click', function () {
		box.hidden = true;
		try { localStorage.setItem(key, id); } catch (e) {}
	});
})();
