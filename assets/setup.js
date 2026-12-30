/* Ajustos: pestanyes, afegir seus i sales, i veure la icona triada. */
(function () {
	function renumber(node, pattern, value) {
		node.querySelectorAll('[name]').forEach(function (f) { f.name = f.name.replace(pattern, value); });
	}
	document.addEventListener('click', function (e) {
		var space = e.target.closest('[data-envelat-add-space]');
		if (space) {
			var list = space.parentElement.previousElementSibling;
			var row = list.lastElementChild.cloneNode(true);
			renumber(row, /\[\d+\](?=\[(id|name)\]$)/, '[' + list.children.length + ']');
			row.querySelectorAll('input').forEach(function (f) { f.value = ''; });
			row.querySelectorAll('a').forEach(function (a) { a.remove(); });
			list.appendChild(row);
			row.querySelector('input[type="text"]').focus();
		}
		if (e.target.closest('[data-envelat-add-venue]')) {
			var box = document.querySelector('[data-envelat-venues]');
			var venue = box.lastElementChild.cloneNode(true);
			renumber(venue, /^envelat\[venues\]\[\d+\]/, 'envelat[venues][' + box.children.length + ']');
			venue.querySelectorAll('input').forEach(function (f) { f.value = ''; });
			venue.querySelectorAll('a').forEach(function (a) { a.remove(); });
			venue.querySelector('legend').textContent = box.dataset.envelatNew || '+';
			var spaces = venue.querySelector('[data-envelat-spaces]');
			while (spaces.children.length > 1) { spaces.removeChild(spaces.lastElementChild); }
			renumber(spaces, /\[\d+\](?=\[(id|name)\]$)/, '[0]');
			box.appendChild(venue);
			venue.querySelector('input[type="text"]').focus();
		}
		var type = e.target.closest('[data-envelat-add-type]');
		if (type) {
			var rows = type.parentElement.previousElementSibling;
			var t = rows.lastElementChild.cloneNode(true);
			renumber(t, /\[types\]\[\d+\]/, '[types][' + rows.children.length + ']');
			t.querySelector('input[type="text"]').value = '';
			t.querySelector('select').value = '';
			t.querySelector('.envelat-icon-preview').textContent = '';
			rows.appendChild(t);
		}
	});
	document.addEventListener('change', function (e) {
		var select = e.target.closest('[data-envelat-icon]');
		if (!select) { return; }
		var preview = select.closest('label').parentElement.querySelector('.envelat-icon-preview');
		preview.textContent = '';
		var src = select.selectedOptions[0].dataset.src;
		if (src) {
			var img = document.createElement('img');
			img.alt = '';
			img.width = img.height = 22;
			img.src = src;
			preview.appendChild(img);
		}
	});
})();

/* Els apartats, en un menú lateral. És un sol formulari: «Desa» ho guarda tot, es vegi l'apartat que es vegi.
   Cada <h2 data-tab> obre (o continua) l'apartat amb aquell nom; sense JavaScript es veu tot seguit. */
(function () {
	var first = document.querySelector('form h2[data-tab]');
	if (!first) { return; }
	var form = first.closest('form');
	var shell = document.createElement('div'), nav = document.createElement('nav'), body = document.createElement('div');
	shell.className = 'envelat-settings';
	nav.className = 'envelat-settings-nav';
	body.className = 'envelat-settings-body';
	var panels = [], names = {}, current = null, node = first;
	form.insertBefore(shell, first);
	shell.appendChild(nav);
	shell.appendChild(body);
	while (node && !(node.classList && node.classList.contains('submit'))) {
		var next = node === first ? shell.nextSibling : node.nextSibling;
		var name = node.nodeType === 1 && node.tagName === 'H2' ? node.getAttribute('data-tab') : null;
		if (name) {
			if (!(name in names)) {
				var panel = document.createElement('section');
				panel.className = 'envelat-settings-panel';
				body.appendChild(panel);
				names[name] = panels.push({ name: name, panel: panel, icon: node.getAttribute('data-icon') || 'admin-generic', desc: node.getAttribute('data-desc') || '' }) - 1;
			}
			current = panels[names[name]].panel;
		}
		current.appendChild(node);
		node = next;
	}
	if (node) { node.classList.add('envelat-settings-save'); }
	function show(i) {
		panels.forEach(function (p, j) {
			p.panel.hidden = i !== j;
			p.tab.setAttribute('aria-current', i === j ? 'true' : 'false');
		});
		try { window.sessionStorage.setItem('envelat_tab', String(i)); } catch (e) { /* sense emmagatzematge */ }
	}
	panels.forEach(function (p, i) {
		p.tab = document.createElement('button');
		p.tab.type = 'button';
		var icon = document.createElement('span'), text = document.createElement('span'), title = document.createElement('strong'), desc = document.createElement('small');
		icon.className = 'dashicons dashicons-' + p.icon;
		icon.setAttribute('aria-hidden', 'true');
		title.textContent = p.name;
		desc.textContent = p.desc;
		text.appendChild(title);
		text.appendChild(desc);
		p.tab.appendChild(icon);
		p.tab.appendChild(text);
		p.tab.addEventListener('click', function () {
			show(i);
			if (shell.getBoundingClientRect().top < 0) { shell.scrollIntoView(); }
		});
		nav.appendChild(p.tab);
	});
	var saved = 0;
	try { saved = Number(window.sessionStorage.getItem('envelat_tab')) || 0; } catch (e) { /* el primer */ }
	show(panels[saved] ? saved : 0);
	// Un camp incorrecte en un apartat amagat impediria desar sense dir res: s'hi va.
	form.addEventListener('invalid', function (e) {
		panels.forEach(function (p, i) { if (p.panel.contains(e.target)) { show(i); } });
	}, true);
})();
