/* Development-only keyboard, accessibility, and escaped-rendering regression tests. */
const fs = require('fs');
const path = require('path');
const assert = require('assert/strict');
const {chromium} = require('playwright');
const {default: AxeBuilder} = require('@axe-core/playwright');

if (process.env.KREATIV_ILM_TEST_SITE !== '1') throw new Error('Use a disposable site with KREATIV_ILM_TEST_SITE=1.');
const base = process.env.KREATIV_ILM_BASE_URL;
const password = process.env.KREATIV_ILM_ADMIN_PASSWORD;
const fixtures = JSON.parse(fs.readFileSync(process.env.KREATIV_ILM_FIXTURES_JSON, 'utf8'));
const output = path.resolve(process.env.KREATIV_ILM_BROWSER_RESULTS || 'docs/results/final-review/browser.json');
if (!base || !password) throw new Error('Set the disposable site URL and administrator password.');
const report = {axeVersion: require('axe-core/package.json').version, audits: [], checks: [], pageErrors: [], failures: []};
const url = (name, args = {}) => `${base}/wp-admin/admin.php?${new URLSearchParams({page: `kreativ-ilm${name === 'dashboard' ? '' : `-${name}`}`, ...args})}`;
const check = (value, label) => { assert.ok(value, label); report.checks.push(label); console.log('PASS', label); };

(async () => {
	const browser = await chromium.launch({headless: true, executablePath: process.env.KREATIV_ILM_BROWSER || undefined});
	const context = await browser.newContext();
	const page = await context.newPage();
	page.on('pageerror', error => report.pageErrors.push(error.message));
	let writes = 0;
	page.on('request', request => { if (request.url().endsWith('/admin-ajax.php') && ['insert', 'undo'].includes(new URLSearchParams(request.postData()).get('task'))) writes++; });
	const isFocused = locator => locator.evaluate(element => document.activeElement === element);
	const audit = async (label, selector = '.kilm') => {
		const result = await new AxeBuilder({page}).include(selector).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
		const findings = result.violations.map(item => ({id: item.id, impact: item.impact, description: item.description, nodes: item.nodes.map(node => ({target: node.target, summary: node.failureSummary}))}));
		report.audits.push({label, viewport: page.viewportSize(), violations: findings, incomplete: result.incomplete.map(item => ({id: item.id, nodes: item.nodes.map(node => node.target)}))});
		check(findings.length === 0, `No automated WCAG A/AA findings: ${label}`);
	};
	try {
		await page.goto(`${base}/wp-login.php`);
		await page.getByLabel('Username or Email Address').fill(process.env.KREATIV_ILM_ADMIN_USER || 'admin');
		await page.getByLabel('Password', {exact: true}).fill(password);
		await Promise.all([page.waitForURL('**/wp-admin/**'), page.getByRole('button', {name: 'Log In', exact: true}).click()]);
		for (const width of [1280, 390, 320]) {
			await page.setViewportSize({width, height: 900});
			for (const name of ['dashboard', 'orphaned', 'weak', 'explorer', 'suggestions', 'history', 'settings']) {
				await page.goto(url(name));
				await audit(`${name} at ${width}px`);
				check(await page.evaluate(() => document.body.scrollWidth <= innerWidth), `Page reflows without body overflow: ${name} ${width}px`);
				check(await page.evaluate(() => !window.kilmReviewXss && !document.querySelector('.kilm img[onerror]')), `Stored title markup remains inert: ${name} ${width}px`);
			}
		}
		await page.goto(url('explorer', {search: '<svg onload="window.kilmReviewXss=1">'}));
		check(await page.locator('.kilm svg').count() === 0 && !(await page.evaluate(() => window.kilmReviewXss)), 'Reflected report search markup remains inert');
		await audit('empty report');
		await page.goto(url('explorer', {post_id: fixtures.untitled}));
		check((await page.locator('.kilm h2').innerText()).includes(String(fixtures.untitled)), 'Untitled post details have a meaningful heading');
		await audit('untitled post details');
		await page.goto(url('explorer', {post_id: fixtures.target}));
		await audit('incoming link details');
		await page.goto(url('explorer', {post_id: fixtures.history_source, direction: 'outgoing'}));
		await audit('outgoing link details');
		await page.goto(url('explorer'));
		await page.getByRole('link', {name: 'Export filtered CSV'}).focus();
		await page.keyboard.press('Tab');
		check(await isFocused(page.locator('.kilm-table')), 'Keyboard reaches the horizontal report scroller');
		await page.keyboard.press('ArrowRight');
		await page.waitForFunction(() => document.querySelector('.kilm-table').scrollLeft > 0);
		check(true, 'Arrow keys scroll the report on narrow screens');
		await page.goto(url('explorer', {paged: 2}));
		check(await page.locator('nav[aria-label="Report pages"] [aria-current="page"]').innerText() === '2', 'Pagination exposes the current report page');
		await audit('second report page');

		await page.setViewportSize({width: 1280, height: 900});
		await page.goto(url('suggestions', {source: fixtures.source}));
		const previewButton = page.locator(`[data-preview][data-source="${fixtures.source}"][data-target="${fixtures.target}"]`);
		await previewButton.focus(); await page.keyboard.press('Enter');
		await page.locator('dialog[open]').waitFor();
		check(await isFocused(page.getByRole('button', {name: 'Close', exact: true})), 'Preview opens with focus on Close');
		check(writes === 0, 'Opening a preview does not request a content write');
		await audit('preview dialog desktop', '.kilm-dialog');
		// axe uses a temporary browser page; re-establish the keyboard starting point.
		await page.getByRole('button', {name: 'Close', exact: true}).focus();
		await page.keyboard.press('Tab');
		check(await isFocused(page.getByRole('button', {name: 'Confirm insertion', exact: true})), 'Tab stays inside the modal');
		await page.keyboard.press('Shift+Tab');
		check(await isFocused(page.getByRole('button', {name: 'Close', exact: true})), 'Shift+Tab stays inside the modal');
		await page.keyboard.press('Escape');
		check(await page.locator('dialog').count() === 0 && await isFocused(previewButton), 'Escape closes the preview and restores its trigger focus');

		await page.route('**/admin-ajax.php', async route => {
			if (new URLSearchParams(route.request().postData()).get('task') === 'preview') await route.fulfill({status: 409, contentType: 'application/json', body: JSON.stringify({success: false, data: {message: 'Review conflict <img src=x onerror="window.kilmReviewXss=1">'}})});
			else await route.continue();
		});
		await previewButton.focus(); await page.keyboard.press('Enter');
		await page.waitForFunction(() => document.getElementById('kilm-message').textContent.includes('Review conflict'));
		check(await isFocused(page.locator('#kilm-message')) && await page.locator('#kilm-message img').count() === 0, 'Failed previews announce a focused, escaped error');
		await page.unroute('**/admin-ajax.php');

		await page.setViewportSize({width: 320, height: 900});
		await previewButton.focus(); await page.keyboard.press('Enter'); await page.locator('dialog[open]').waitFor();
		const bounds = await page.locator('dialog').boundingBox();
		check(bounds.x >= 0 && bounds.x + bounds.width <= 320, 'Preview dialog fits a 320px viewport');
		await audit('preview dialog narrow screen', '.kilm-dialog');
		await page.getByRole('button', {name: 'Close', exact: true}).focus();
		const after = await page.locator('dialog pre').last().innerText();
		const operation = after.match(/data-kreativ-ilm="([^"]+)"/)[1];
		let navigations = 0; const navigation = frame => { if (frame === page.mainFrame()) navigations++; }; page.on('framenavigated', navigation);
		await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Enter');
		await page.waitForFunction(() => document.getElementById('kilm-message').textContent.includes('Link inserted'));
		await page.waitForTimeout(1800);
		check(navigations === 0 && await page.getByRole('link', {name: 'Refresh reports'}).isVisible(), 'Successful insertion keeps feedback and an explicit refresh action');
		check(await isFocused(page.locator('#kilm-message')), 'Insertion feedback receives useful focus after the dialog closes');
		page.off('framenavigated', navigation);

		await page.goto(url('history', {source: fixtures.source}));
		const undo = page.locator(`[data-undo="${operation}"]`);
		await undo.focus();
		await Promise.all([page.waitForEvent('dialog').then(dialog => dialog.accept()), page.keyboard.press('Enter')]);
		await page.waitForFunction(() => document.getElementById('kilm-message').textContent.includes('Link removed.'));
		check(await isFocused(page.locator('#kilm-message')), 'Keyboard-confirmed undo keeps focus on its result');
		await audit('successful undo feedback');

		await page.goto(url('suggestions', {source: fixtures.quick_source, quick: '1'}));
		const quickButton = page.locator(`[data-add-link][data-source="${fixtures.quick_source}"][data-target="${fixtures.target}"]`);
		check(await quickButton.isVisible(), 'High-scoring filter exposes the one-click action');
		await audit('one-click suggestions');
		await quickButton.focus(); await page.keyboard.press('Enter');
		await page.waitForFunction(() => document.getElementById('kilm-message').textContent.includes('Link inserted'));
		check(await isFocused(page.locator('#kilm-message')), 'One-click insertion announces success with focus');
		check(await quickButton.isDisabled(), 'One-click action is disabled after insertion');

		await page.goto(url('settings'));
		await page.locator('[data-scan="start"]').focus(); await page.keyboard.press('Enter');
		await page.waitForFunction(() => document.activeElement?.dataset.scan === 'pause');
		check(true, 'Starting a scan moves focus to its visible Pause control');
		await page.keyboard.press('Enter');
		await page.waitForFunction(() => document.activeElement?.dataset.scan === 'resume');
		check(true, 'Pausing a scan moves focus to Resume');
		await page.waitForFunction(() => document.getElementById('a11y-speak-polite')?.textContent.includes('Paused'));
		check(true, 'Scan state is sent to the WordPress screen-reader live region');
		await page.keyboard.press('Enter');
		await page.waitForFunction(() => document.activeElement?.dataset.scan === 'pause');
		await page.locator('[data-scan="cancel"]').focus(); await page.keyboard.press('Enter');
		await page.waitForFunction(() => document.activeElement?.dataset.scan === 'start');
		check(true, 'Cancelling a scan restores a visible start control');

		await page.route('**/admin-ajax.php', async route => {
			const task = new URLSearchParams(route.request().postData()).get('task');
			if (['start', 'step'].includes(task)) await route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify({success: true, data: {status: task === 'start' ? 'running' : 'completed', phase: 'index', processed: task === 'start' ? 0 : 1, total: 1, error: ''}})});
			else await route.continue();
		});
		await page.locator('[data-scan="start"]').focus(); await page.keyboard.press('Enter');
		await page.waitForFunction(() => document.querySelector('[data-scan="pause"]').hidden === false);
		await page.locator('#kreativ-ilm-batch_size').focus();
		await page.waitForFunction(() => document.getElementById('kilm-message').textContent.includes('Scan completed'));
		check(await isFocused(page.locator('#kreativ-ilm-batch_size')), 'Background completion preserves the user’s input focus');
		await page.unroute('**/admin-ajax.php');
		check(report.pageErrors.length === 0, 'No uncaught browser JavaScript errors');
	} catch (error) { report.failures.push(error.stack); throw error; }
	finally {
		fs.mkdirSync(path.dirname(output), {recursive: true});
		fs.writeFileSync(output, JSON.stringify(report, null, 2) + '\n');
		await browser.close();
	}
	console.log(`RESULT ${report.audits.length} accessibility audits and ${report.checks.length} browser checks passed`);
})().catch(error => { console.error(error); process.exitCode = 1; });
