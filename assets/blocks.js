/* Blocs del calendari i la llista a l'editor. La vista la genera el servidor. */
(function (wp, t) {
	var el = wp.element.createElement;
	var C = wp.components;

	function register(name, title, controls) {
		wp.blocks.registerBlockType('envelat/' + name, {
			apiVersion: 3,
			title: title,
			icon: 'calendar-alt',
			category: 'widgets',
			edit: function (props) {
				return el('div', wp.blockEditor.useBlockProps(),
					el(wp.blockEditor.InspectorControls, {},
						el(C.PanelBody, {}, controls(props.attributes, props.setAttributes))),
					el(C.Disabled, {}, el(wp.serverSideRender, { block: 'envelat/' + name, attributes: props.attributes })));
			},
			save: function () { return null; }
		});
	}

	function text(key, attributes, set) {
		return el(C.TextControl, { key: key, label: t[key], value: attributes[key] || '', onChange: function (v) { var o = {}; o[key] = v; set(o); } });
	}

	function toggle(a, set) {
		return el(C.ToggleControl, { key: 'filters', label: t.filters, checked: a.filters === 'yes', onChange: function (v) { set({ filters: v ? 'yes' : '' }); } });
	}

	register('weather', t.weather, function (a, set) {
		return [el(C.ToggleControl, { key: 'view', label: t.bar, checked: a.view === 'bar', onChange: function (v) { set({ view: v ? 'bar' : '' }); } })];
	});
	register('calendar', t.calendar, function (a, set) { return [text('month', a, set), text('type', a, set), text('space', a, set), toggle(a, set)]; });
	register('list', t.list, function (a, set) {
		return [
			el(C.SelectControl, { key: 'when', label: t.when, value: a.when, options: [{ value: 'upcoming', label: t.upcoming }, { value: 'past', label: t.past }], onChange: function (v) { set({ when: v }); } }),
			text('type', a, set),
			text('space', a, set),
			toggle(a, set),
			el(C.SelectControl, { key: 'view', label: t.view, value: a.view, options: [{ value: '', label: t['default'] }].concat(Object.keys(t.views).map(function (v) { return { value: v, label: t.views[v] }; })), onChange: function (v) { set({ view: v }); } }),
			el(C.ToggleControl, { key: 'switch', label: t['switch'], checked: a['switch'] === 'yes', onChange: function (v) { set({ 'switch': v ? 'yes' : '' }); } }),
			el(C.RangeControl, { key: 'limit', label: t.limit, min: 1, max: 50, value: a.limit, onChange: function (v) { set({ limit: v }); } })
		];
	});
})(window.wp, window.envelatBlocks);
