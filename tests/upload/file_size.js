#!/usr/bin/env node
'use strict';

// npm install --no-save playwright-core
// CHROMIUM_EXECUTABLE=/usr/bin/chromium node tests/upload/file_size.js SOURCE_ROOT FIXTURES_JSON OUTPUT_JSON
// Use "-" for FIXTURES_JSON to exercise six synthetic byte-limit examples.
// Rendered fixtures: {forms: [{id, area, configured_mib, language, button_html}]}.
// This tests the real upload handler, DOM, File, FormData and timers. Only the
// AJAX transport is replaced; server validation is a separate integration test.

const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {chromium} = require('playwright-core');

const [sourceArgument, fixtureArgument, outputArgument] = process.argv.slice(2);

if (!sourceArgument || !fixtureArgument || !outputArgument) {
	console.error('Usage: node file_size.js SOURCE_ROOT FIXTURES_JSON|- OUTPUT_JSON');
	process.exit(2);
}

const sourceRoot = path.resolve(sourceArgument);
const sha256 = value => crypto.createHash('sha256').update(value).digest('hex');
const limits = {'0.5': 524288, '1': 1048576, '1.5': 1572864};
const escapeAttribute = value => String(value).replaceAll('&', '&amp;').replaceAll('"', '&quot;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
const fixtureBytes = fixtureArgument === '-' ? null : fs.readFileSync(fixtureArgument);
const fixtures = fixtureBytes ? JSON.parse(fixtureBytes) : {
	forms: ['admin', 'catalog'].flatMap(area => Object.entries(limits).map(([configured_mib, bytes]) => ({
		id: area + '-example', area, configured_mib, language: 'en-gb',
		button_html: '<button type="button" data-oc-toggle="upload" data-oc-size-max="' + bytes + '" data-oc-size-error="' + escapeAttribute('Warning: The uploaded file exceeds the ' + configured_mib + 'mb maximum file size!') + '">Upload</button>'
	})))
};

if (!Array.isArray(fixtures.forms) || !fixtures.forms.length) {
	throw new Error('At least one rendered form fixture is required.');
}

const fixtureIds = new Set();
for (const form of fixtures.forms) {
	if (!form.id || !['admin', 'catalog'].includes(form.area) || !Object.hasOwn(limits, form.configured_mib) || !form.language || typeof form.button_html !== 'string') {
		throw new Error('Invalid form fixture.');
	}
	const id = [form.id, form.configured_mib, form.language].join('/');
	if (fixtureIds.has(id)) throw new Error('Duplicate form fixture: ' + id);
	fixtureIds.add(id);
}

const report = {
	schema: 1,
	fixture_mode: fixtureBytes ? 'rendered_buttons' : 'synthetic_byte_contract_examples',
	fixture_sha256: fixtureBytes ? sha256(fixtureBytes) : sha256(JSON.stringify(fixtures)),
	test_sha256: sha256(fs.readFileSync(__filename)),
	forms: fixtures.forms.length,
	sources: [],
	cases: [],
	coverage: [],
	limitations: [
		'Isolated upload-button DOM, not complete page navigation or layout.',
		'AJAX transport records FormData and runs loading/reset callbacks; no server response is simulated.',
		'One synthetic document is fulfilled in memory to provide a normal storage origin; every subsequent request is aborted.'
	]
};

const sources = {};
for (const area of new Set(fixtures.forms.map(form => form.area))) {
	sources[area] = ['jquery/jquery-3.7.1.min.js', 'bootstrap/js/bootstrap.bundle.min.js', 'common.js'].map(relative => {
		const filename = 'upload/' + area + '/view/javascript/' + relative;
		const fullPath = path.join(sourceRoot, filename);
		const bytes = fs.readFileSync(fullPath);
		report.sources.push({path: filename, bytes: bytes.length, sha256: sha256(bytes)});
		return {filename, fullPath};
	});
}

const coverage = new Map();
const assertion = (id, expected, actual) => ({id, expected, actual, pass: JSON.stringify(expected) === JSON.stringify(actual)});

async function exercise(browser, form, boundary, fileBytes) {
	const context = await browser.newContext({serviceWorkers: 'block'});
	const page = await context.newPage();
	const requests = [];
	const errors = [];
	const alerts = [];
	let documentServed = false;

	page.on('pageerror', error => errors.push(error.message));
	page.on('dialog', async dialog => {
		alerts.push(dialog.message());
		await dialog.dismiss();
	});
	await context.route('**/*', async route => {
		if (!documentServed && route.request().isNavigationRequest() && route.request().url() === 'http://upload.test/') {
			documentServed = true;
			await route.fulfill({contentType: 'text/html', body: '<!doctype html><html><head><meta charset="utf-8"></head><body><div id="alert"></div><div id="fixture"></div><input id="upload-code" value="unchanged"></body></html>'});
		} else {
			requests.push({method: route.request().method(), url: route.request().url()});
			await route.abort();
		}
	});

	try {
		await page.goto('http://upload.test/');
		const attributes = await page.evaluate(html => {
			const template = document.createElement('template');
			template.innerHTML = html.trim();
			const button = template.content.firstElementChild;
			if (template.content.children.length !== 1 || !button || button.tagName !== 'BUTTON' || button.getAttribute('data-oc-toggle') !== 'upload' || button.querySelector('script,style,link,img,iframe,object,embed')) {
				throw new Error('Expected one sanitized upload button.');
			}
			for (const element of [button, ...button.querySelectorAll('*')]) {
				if ([...element.attributes].some(attribute => /^on/i.test(attribute.name))) throw new Error('Inline event handlers are not fixture data.');
			}
			const result = {size: button.getAttribute('data-oc-size-max'), error: button.getAttribute('data-oc-size-error')};
			if (result.size === null || !result.error) throw new Error('Missing size or error attribute.');
			button.type = 'button';
			button.setAttribute('data-oc-url', 'http://upload.test/upload');
			button.setAttribute('data-oc-target', '#upload-code');
			document.querySelector('#fixture').append(button);
			return result;
		}, form.button_html);

		await page.coverage.startJSCoverage({resetOnNavigation: false});
		for (const source of sources[form.area]) await page.addScriptTag({path: source.fullPath});
		await page.evaluate(() => new Promise(resolve => jQuery(resolve)));
		await page.evaluate(() => {
			window.uploadEvidence = {dispatches: []};
			jQuery.ajax = options => {
				const file = options.data instanceof FormData ? options.data.get('file') : null;
				const button = document.querySelector('#fixture button');
				const record = {
					url: options.url, method: options.type, file: file instanceof File ? {name: file.name, size: file.size, type: file.type} : null,
					contentType: options.contentType, processData: options.processData,
					disabledBefore: button.disabled
				};
				if (options.beforeSend) options.beforeSend();
				record.disabledDuring = button.disabled;
				if (options.complete) options.complete();
				record.disabledAfter = button.disabled;
				window.uploadEvidence.dispatches.push(record);
				return jQuery.Deferred().resolve({}).promise();
			};
		});

		const button = page.locator('#fixture button');
		if (boundary === 'disabled') {
			await button.evaluate(element => { element.disabled = true; element.click(); });
		} else {
			await button.click();
			await page.locator('#form-upload input[type=file]').setInputFiles({name: 'boundary.txt', mimeType: 'text/plain', buffer: Buffer.alloc(fileBytes, 65)});
		}
		// The application polls every 500 ms. Let its real timer run, including
		// the no-dispatch case; do not replace or directly invoke the handler.
		await page.waitForTimeout(650);

		const observed = await page.evaluate(() => {
			const input = document.querySelector('#form-upload input[type=file]');
			return {
				...window.uploadEvidence,
				input: input ? {selected: input.value !== '', files: input.files.length, size: input.files[0]?.size ?? null} : null,
				buttonDisabled: document.querySelector('#fixture button').disabled,
				target: document.querySelector('#upload-code').value
			};
		});
		const entries = await page.coverage.stopJSCoverage();
		const common = sources[form.area].find(source => source.filename.endsWith('/common.js'));
		const entry = entries.find(item => item.url === common.fullPath || item.url.endsWith(common.filename));
		if (entry) {
			for (const func of entry.functions) {
				for (const range of func.ranges) {
					const key = [common.filename, func.functionName, range.startOffset, range.endOffset].join(':');
					if (!coverage.has(key)) coverage.set(key, {source: common.filename, function: func.functionName, start: range.startOffset, end: range.endOffset, count: 0});
					coverage.get(key).count += range.count;
				}
			}
		}

		const allowed = boundary !== 'above' && boundary !== 'disabled';
		const expectedInput = boundary === 'disabled' ? null : allowed ? {selected: true, files: 1, size: fileBytes} : {selected: false, files: 0, size: null};
		const expectedPayload = allowed ? [{url: 'http://upload.test/upload', method: 'post', file: {name: 'boundary.txt', size: fileBytes, type: 'text/plain'}, contentType: false, processData: false, disabledBefore: false, disabledDuring: true, disabledAfter: false}] : [];
		const assertions = [
			assertion('LIMIT_BYTES', String(limits[form.configured_mib]), attributes.size),
			assertion('DISPATCH_COUNT', allowed ? 1 : 0, observed.dispatches.length),
			assertion('ALERT_TEXT', boundary === 'above' ? [attributes.error] : [], alerts),
			assertion('INPUT_SELECTION', expectedInput, observed.input),
			assertion('MULTIPART_PAYLOAD', expectedPayload, observed.dispatches),
			assertion('BUTTON_STATE', boundary === 'disabled', observed.buttonDisabled),
			assertion('TARGET_UNCHANGED', 'unchanged', observed.target),
			assertion('NETWORK_ISOLATION', [], requests),
			assertion('SCRIPT_ERRORS', [], errors),
			assertion('COMMON_JS_EXECUTED', true, Boolean(entry && entry.functions.some(func => func.ranges.some(range => range.count > 0))))
		];
		return {id: [form.id, form.configured_mib, form.language, boundary].join('/'), form: form.id, area: form.area, configured_mib: form.configured_mib, language: form.language, boundary, file_bytes: fileBytes, attributes, assertions, pass: assertions.every(item => item.pass)};
	} finally {
		await context.close();
	}
}

(async () => {
	let browser;
	try {
		browser = await chromium.launch({executablePath: process.env.CHROMIUM_EXECUTABLE || '/usr/bin/chromium', headless: true, args: ['--no-sandbox', '--host-resolver-rules=MAP * ~NOTFOUND', '--disable-background-networking']});
		report.chromium = browser.version();
		for (const form of fixtures.forms) {
			for (const [boundary, delta] of [['below', -1], ['at', 0], ['above', 1], ['disabled', 0]]) {
				report.cases.push(await exercise(browser, form, boundary, limits[form.configured_mib] + delta));
			}
		}
	} catch (error) {
		report.harness_error = String(error.stack || error);
	} finally {
		if (browser) await browser.close();
		report.coverage = [...coverage.values()];
		const assertions = report.cases.flatMap(item => item.assertions);
		report.summary = {
			expected_cases: fixtures.forms.length * 4,
			actual_cases: report.cases.length,
			assertions: assertions.length,
			passed: assertions.filter(item => item.pass).length,
			failed: assertions.filter(item => !item.pass).length,
			pass: !report.harness_error && report.cases.length === fixtures.forms.length * 4 && assertions.every(item => item.pass)
		};
		fs.mkdirSync(path.dirname(path.resolve(outputArgument)), {recursive: true});
		fs.writeFileSync(outputArgument, JSON.stringify(report, null, 2) + '\n');
		console.log(JSON.stringify(report.summary));
		if (report.harness_error) console.error(report.harness_error);
		process.exitCode = report.harness_error ? 2 : report.summary.pass ? 0 : 1;
	}
})();
