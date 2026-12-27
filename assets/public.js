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
	button.replaceWith(frame);
	frame.focus();
});
