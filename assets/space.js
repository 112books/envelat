/* Triar la fotografia d'una sala a la mediateca. */
document.addEventListener('click', function (e) {
	var pick = e.target.closest('[data-envelat-media]'), clear = e.target.closest('[data-envelat-media-clear]');
	if (!pick && !clear) { return; }
	var input = document.getElementById((pick || clear).getAttribute(pick ? 'data-envelat-media' : 'data-envelat-media-clear'));
	var preview = input.parentNode.querySelector('[data-envelat-preview]');
	if (clear) { input.value = ''; preview.textContent = ''; return; }
	var frame = wp.media({ multiple: false, library: { type: 'image' } });
	frame.on('select', function () {
		var file = frame.state().get('selection').first().toJSON();
		input.value = file.id;
		var img = document.createElement('img');
		img.src = (file.sizes && file.sizes.thumbnail ? file.sizes.thumbnail : file).url;
		img.alt = '';
		preview.textContent = '';
		preview.appendChild(img);
	});
	frame.open();
});
