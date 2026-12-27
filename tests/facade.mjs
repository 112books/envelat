// Prova al navegador del botó de vídeo. Ús: node tests/facade.mjs (cal el paquet playwright).
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
const { chromium } = createRequire(process.cwd() + '/')('playwright');
const script = fileURLToPath(new URL('../assets/public.js', import.meta.url));
const embed = (html) => `<button data-envelat-embed="${encodeURIComponent(html)}">x</button>`;
const cases = {
	img: '<img src="x" onerror="window.pwned=1">',
	jsurl: '<iframe src="javascript:parent.pwned=1"></iframe>',
	handler: '<iframe src="https://video.example/e" onload="window.pwned=1" srcdoc="<script>parent.pwned=1</script>" title="T" allowfullscreen></iframe>',
};
const browser = await chromium.launch();
let failed = 0;
for (const [name, html] of Object.entries(cases)) {
	const page = await browser.newPage();
	await page.route('**/*', (r) => r.fulfill({ contentType: 'text/html', body: r.request().url().startsWith('https://site.example') ? embed(html) : '<p>v</p>' }));
	await page.goto('https://site.example/');
	await page.addScriptTag({ path: script });
	await page.click('button');
	await page.waitForTimeout(500);
	const got = await page.evaluate(() => ({ pwned: !!window.pwned, frame: document.querySelector('iframe')?.outerHTML || '' }));
	const ok = !got.pwned && (name === 'handler'
		? got.frame.includes('src="https://video.example/e"') && got.frame.includes('allowfullscreen') && !/onload|srcdoc/.test(got.frame)
		: got.frame === '');
	console.log(ok ? 'PASS' : 'FAIL', name, ok ? '' : JSON.stringify(got));
	failed += !ok;
	await page.close();
}
await browser.close();
process.exit(failed ? 1 : 0);
