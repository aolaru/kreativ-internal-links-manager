/* global kreativILM, wp */
(() => {
	'use strict';
	const config = kreativILM;
	const text = config.text;
	const status = document.getElementById('kilm-scan-status');
	const progress = document.getElementById('kilm-progress');
	const notice = document.getElementById('kilm-message');
	let timer;
	let inFlight = false;
	let previewBusy = false;
	let mutationPending = false;
	let activeDialog;
	let lastFocus;
	let scanRequests = Promise.resolve();
	let lastAnnouncement = '';
	let lastAnnouncementAt = 0;

	const announce = (message, error = false, {refresh = false, focus = false} = {}) => {
		const paragraph = document.createElement('p');
		paragraph.textContent = message;
		if (refresh) {
			const link = document.createElement('a');
			link.href = window.location.href;
			link.textContent = text.refresh;
			paragraph.append(document.createTextNode(' '), link);
		}
		notice.replaceChildren(paragraph);
		notice.className = `notice inline ${error ? 'notice-error' : 'notice-success'}`;
		notice.hidden = false;
		if (focus) { notice.focus(); }
		else { wp.a11y.speak(message, error ? 'assertive' : 'polite'); }
	};
	const request = async (task, values = {}) => {
		const response = await fetch(config.url, {
			method: 'POST', credentials: 'same-origin',
			headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
			body: new URLSearchParams({action: 'kreativ_ilm', nonce: config.nonce, task, ...values})
		});
		let result;
		try { result = await response.json(); } catch (_) { throw new Error(text.network); }
		if (!response.ok || !result || !result.success) { throw new Error(result?.data?.message || text.network); }
		return result.data;
	};
	const requestScan = task => {
		const result = scanRequests.then(() => request(task));
		scanRequests = result.catch(() => undefined);
		return result;
	};
	const renderState = (state, speak = false) => {
		if (!status) { return; }
		const active = ['running', 'paused', 'error'].includes(state.status);
		const focused = document.activeElement;
		const message = [text.states[state.status], active ? text.phases[state.phase] : '', active ? `${state.processed} / ${state.total}` : '', state.error].filter(Boolean).join(' · ');
		status.textContent = message;
		progress.value = state.status === 'completed' ? 100 : Math.min(100, state.total ? 100 * state.processed / state.total : 0);
		progress.hidden = !active;
		progress.setAttribute('aria-valuetext', text.progress.replace('%1$s', text.phases[state.phase] || '').replace('%2$d', state.processed).replace('%3$d', state.total));
		document.querySelectorAll('[data-scan]').forEach(button => {
			const action = button.dataset.scan;
			button.hidden = action === 'start' ? active : action === 'pause' ? state.status !== 'running' : action === 'resume' ? !['paused', 'error'].includes(state.status) : action === 'cancel' ? !active : active;
		});
		if (focused?.matches('[data-scan]') && focused.hidden) {
			document.querySelector('[data-scan]:not([hidden]):not([disabled])')?.focus();
		}
		const key = `${state.status}:${state.phase}`;
		if (speak && (key !== lastAnnouncement || Date.now() - lastAnnouncementAt >= 10000)) {
			wp.a11y.speak(message, state.error ? 'assertive' : 'polite');
			lastAnnouncement = key;
			lastAnnouncementAt = Date.now();
		}
	};
	const continueScan = async () => {
		if (inFlight) { return; }
		inFlight = true;
		try {
			const state = await requestScan('step');
			renderState(state, true);
			if (state.status === 'running') { timer = window.setTimeout(continueScan, 800); }
			if (state.status === 'completed') { announce(text.complete, false, {refresh: true}); }
		} catch (error) { announce(error.message, true, {refresh: true}); }
		finally { inFlight = false; }
	};
	document.querySelectorAll('[data-scan]').forEach(button => button.addEventListener('click', async () => {
		if (button.getAttribute('aria-disabled') === 'true') { return; }
		clearTimeout(timer);
		// Keep focus while the request runs so a hidden control can hand it onward.
		button.setAttribute('aria-disabled', 'true');
		button.setAttribute('aria-busy', 'true');
		try {
			const state = await requestScan(button.dataset.scan);
			clearTimeout(timer);
			renderState(state, true);
			if (state.status === 'running') { timer = window.setTimeout(continueScan, 300); }
			else if (button.dataset.scan === 'step') { announce(state.error || text.updated, Boolean(state.error), {refresh: true}); }
		} catch (error) { announce(error.message, true, {refresh: true}); }
		finally { button.removeAttribute('aria-disabled'); button.removeAttribute('aria-busy'); }
	}));
	const closeDialog = () => {
		if (activeDialog) { activeDialog.close(); activeDialog.remove(); activeDialog = null; }
		lastFocus?.focus();
	};
	const showPreview = (preview, origin) => {
		const dialog = document.createElement('dialog');
		if (typeof dialog.showModal !== 'function') { throw new Error(text.dialogUnavailable); }
		lastFocus = origin;
		activeDialog = dialog;
		dialog.className = 'kilm-dialog';
		dialog.setAttribute('aria-labelledby', 'kilm-preview-title');
		dialog.setAttribute('aria-describedby', 'kilm-preview-route');
		const title = document.createElement('h2');
		title.id = 'kilm-preview-title'; title.textContent = text.preview;
		const route = document.createElement('p');
		route.id = 'kilm-preview-route';
		route.textContent = `${preview.source_title} → ${preview.target_title}`;
		dialog.append(title, route);
		['before', 'after'].forEach(key => {
			const label = document.createElement('h3'); label.textContent = text[key];
			const code = document.createElement('pre'); code.textContent = preview[key];
			dialog.append(label, code);
		});
		const confirm = document.createElement('button'); confirm.type = 'button';
		confirm.className = 'button button-primary'; confirm.textContent = text.confirmInsert;
		confirm.addEventListener('click', async () => {
			if (mutationPending) { return; }
			mutationPending = true;
			confirm.disabled = true;
			dialog.setAttribute('aria-busy', 'true');
			try {
				const result = await request('insert', {operation: preview.operation_id});
				closeDialog();
				document.querySelectorAll('[data-preview], [data-add-link]').forEach(button => {
					if (button.dataset.source === origin.dataset.source) { button.disabled = true; button.setAttribute('aria-describedby', 'kilm-message'); }
				});
				announce(result.message, false, {refresh: true, focus: true});
			} catch (error) { closeDialog(); announce(error.message, true, {refresh: true, focus: true}); }
			finally { mutationPending = false; }
		});
		const close = document.createElement('button'); close.type = 'button';
		close.className = 'button'; close.textContent = text.close; close.addEventListener('click', closeDialog);
		dialog.append(confirm, document.createTextNode(' '), close);
		dialog.addEventListener('keydown', event => {
			if (event.key !== 'Tab') { return; }
			const buttons = [...dialog.querySelectorAll('button:not([disabled])')];
			const first = buttons[0]; const last = buttons[buttons.length - 1];
			if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
			else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
		});
		dialog.addEventListener('cancel', event => { event.preventDefault(); closeDialog(); });
		document.body.append(dialog); dialog.showModal(); close.focus();
	};
	document.querySelectorAll('[data-preview]').forEach(button => button.addEventListener('click', async () => {
		if (previewBusy || mutationPending || activeDialog) { return; }
		previewBusy = true;
		button.disabled = true;
		button.setAttribute('aria-busy', 'true');
		try { showPreview(await request('preview', {source: button.dataset.source, target: button.dataset.target}), button); }
		catch (error) { announce(error.message, true, {refresh: true, focus: true}); }
		finally { button.disabled = false; button.removeAttribute('aria-busy'); previewBusy = false; }
	}));
	document.querySelectorAll('[data-add-link]').forEach(button => button.addEventListener('click', async () => {
		if (mutationPending || previewBusy || activeDialog) { return; }
		mutationPending = true;
		button.disabled = true;
		button.setAttribute('aria-busy', 'true');
		try {
			const result = await request('insert_high_score', {source: button.dataset.source, target: button.dataset.target});
			document.querySelectorAll('[data-preview], [data-add-link]').forEach(action => {
				if (action.dataset.source === button.dataset.source) { action.disabled = true; action.setAttribute('aria-describedby', 'kilm-message'); }
			});
			announce(result.message, false, {refresh: true, focus: true});
		} catch (error) { announce(error.message, true, {refresh: true, focus: true}); button.disabled = false; }
		finally { button.removeAttribute('aria-busy'); mutationPending = false; }
	}));
	document.querySelectorAll('[data-undo]').forEach(button => button.addEventListener('click', async () => {
		if (mutationPending || !window.confirm(`${text.confirmUndo}\n${button.getAttribute('aria-label') || ''}`)) { return; }
		mutationPending = true;
		button.disabled = true;
		button.setAttribute('aria-busy', 'true');
		try { const result = await request('undo', {operation: button.dataset.undo}); announce(result.message, false, {refresh: true, focus: true}); }
		catch (error) { announce(error.message, true, {refresh: true, focus: true}); button.disabled = false; }
		finally { button.removeAttribute('aria-busy'); mutationPending = false; }
	}));
	renderState(config.state);
	if (status && config.state.status === 'running') { timer = window.setTimeout(continueScan, 500); }
})();
