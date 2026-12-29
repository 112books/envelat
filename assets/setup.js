/* Ajustos: afegir seus i sales, i veure la icona triada. */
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
