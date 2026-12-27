/* Carrega el vídeo extern només quan es demana. */
document.addEventListener('click', function (e) {
	var button = e.target.closest('[data-envelat-embed]');
	if (!button) { return; }
	var box = document.createElement('div');
	box.innerHTML = decodeURIComponent(button.getAttribute('data-envelat-embed'));
	var frame = box.firstElementChild;
	button.replaceWith(frame);
	frame.focus();
});
