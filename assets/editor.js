/* Files d'excepcions i enllaços, i repàs abans de publicar. */
(function () {
	var t = window.envelatEditor;

	document.addEventListener('click', function (e) {
		var add = e.target.closest('[data-envelat-add]');
		if (!add) { return; }
		var rows = add.closest('fieldset').querySelector('[data-envelat-rows]');
		var row = rows.lastElementChild.cloneNode(true);
		var index = rows.children.length;
		row.querySelectorAll('input, select').forEach(function (field) {
			field.name = field.name.replace(/\[\d+\](?=\[\w+\]$)/, '[' + index + ']');
			if (field.tagName === 'INPUT') { field.value = ''; }
		});
		rows.appendChild(row);
	});

	var goAhead = false;
	var value = function (selector) { var el = document.querySelector(selector); return el ? el.value.trim() : ''; };
	var field = function (name) { return value('[name="envelat[' + name + ']"]'); };
	var ticked = function (taxonomy) { return !!document.querySelector('#' + taxonomy + 'checklist input:checked'); };
	var description = function () {
		var visual = window.tinymce && window.tinymce.get('content');
		return (visual && !visual.isHidden() ? visual.getContent() : value('#content')).replace(/<[^>]*>|&nbsp;/g, '').trim();
	};

	function missing() {
		var keys = [];
		if (!field('start')) { keys.push('date'); }
		if (!ticked('envelat_space') && !field('venue_text')) { keys.push('space'); }
		if (!ticked('envelat_type')) { keys.push('type'); }
		if (!(Number(value('#_thumbnail_id')) > 0)) { keys.push('image'); }
		// La resta només es miren si l'entitat els ha marcat com a obligatoris.
		var checks = {
			title: function () { return !value('#title'); },
			description: function () { return !description(); },
			price: function () { return !field('price'); },
			age: function () { return !field('age'); },
			artists: function () { return !Array.prototype.some.call(document.querySelectorAll('[name^="envelat[artists]"][name$="[name]"]'), function (el) { return el.value.trim(); }); }
		};
		(t.required || []).forEach(function (key) {
			if (checks[key] && checks[key]()) { keys.push(key); }
		});
		return keys;
	}

	function warn(keys, button) {
		var blocked = keys.filter(function (key) { return (t.required || []).indexOf(key) !== -1; });
		var dialog = document.createElement('dialog');
		var heading = dialog.appendChild(document.createElement('h2'));
		heading.id = 'envelat-check-title';
		heading.textContent = blocked.length ? t.must : t.title;
		dialog.setAttribute('aria-labelledby', heading.id);
		var list = dialog.appendChild(document.createElement('ul'));
		list.className = 'ul-disc';
		list.style.marginLeft = '1.5em';
		(blocked.length ? blocked : keys).forEach(function (key) {
			list.appendChild(document.createElement('li')).textContent = t.labels[key];
		});
		(blocked.length ? [[t.back, 'button-primary', false]] : [[t.back, 'button-primary', false], [t.publish, 'button-link', true]]).forEach(function (option) {
			var b = dialog.appendChild(document.createElement('button'));
			b.type = 'button';
			b.className = 'button ' + option[1];
			b.style.marginRight = '1em';
			b.textContent = option[0];
			b.addEventListener('click', function () {
				dialog.close();
				if (option[2]) { goAhead = true; button.click(); }
			});
		});
		dialog.addEventListener('close', function () { dialog.remove(); });
		document.body.appendChild(dialog);
		dialog.showModal();
	}

	document.addEventListener('click', function (e) {
		var button = e.target.closest('#publish');
		if (!button) { return; }
		var keys = missing();
		// Publicat o amb l'avís ja acceptat, només atura el que és obligatori.
		if (goAhead || value('#original_post_status') === 'publish') { keys = keys.filter(function (key) { return (t.required || []).indexOf(key) !== -1; }); }
		if (!keys.length) { return; }
		e.preventDefault();
		e.stopImmediatePropagation();
		warn(keys, button);
	}, true);
})();
