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

	if (!window.wp || !wp.data || !wp.data.select('core/editor')) { return; }

	var goAhead = false;

	function missing() {
		var editor = wp.data.select('core/editor');
		var empty = function (name) { var v = editor.getEditedPostAttribute(name); return !v || !v.length; };
		var start = document.getElementById('envelat-start');
		var venue = document.getElementById('envelat-venue');
		var keys = [];
		if (start && !start.value) { keys.push('date'); }
		if (empty('envelat_space') && !(venue && venue.value.trim())) { keys.push('space'); }
		if (empty('envelat_type')) { keys.push('type'); }
		if (!editor.getEditedPostAttribute('featured_media')) { keys.push('image'); }
		// La resta només es miren si l'entitat els ha marcat com a obligatoris.
		var field = function (name) { var el = document.querySelector('[name="envelat[' + name + ']"]'); return el ? el.value.trim() : ''; };
		var checks = {
			title: function () { return !String(editor.getEditedPostAttribute('title') || '').trim(); },
			description: function () { return !String(editor.getEditedPostContent() || '').replace(/<[^>]*>/g, '').trim(); },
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
		(blocked.length ? blocked : keys).forEach(function (key) {
			list.appendChild(document.createElement('li')).textContent = t.labels[key];
		});
		(blocked.length ? [[t.back, 'is-primary', false]] : [[t.back, 'is-primary', false], [t.publish, 'is-tertiary', true]]).forEach(function (option) {
			var b = dialog.appendChild(document.createElement('button'));
			b.type = 'button';
			b.className = 'components-button ' + option[1];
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
		var button = e.target.closest('.editor-post-publish-panel__toggle, .editor-post-publish-button');
		if (!button) { return; }
		var published = wp.data.select('core/editor').isCurrentPostPublished();
		var keys = missing();
		// Publicada o amb l'avís ja acceptat, només atura el que és obligatori.
		if (goAhead || published) { keys = keys.filter(function (key) { return (t.required || []).indexOf(key) !== -1; }); }
		if (!keys.length) { return; }
		e.preventDefault();
		e.stopPropagation();
		warn(keys, button);
	}, true);
})();
/* Després de partir una sèrie, la caixa té dades velles: cal tornar a carregar la pàgina. */
(function () {
	if (!window.wp || !wp.data || !wp.data.select('core/edit-post')) { return; }
	var pending = false;
	wp.data.subscribe(function () {
		var store = wp.data.select('core/edit-post');
		if (!store || !store.isSavingMetaBoxes) { return; }
		var field = document.querySelector('[name="envelat[split_from]"]');
		if (store.isSavingMetaBoxes()) {
			pending = pending || !!(field && field.value);
		} else if (pending) {
			pending = false;
			window.location.reload();
		}
	});
})();
