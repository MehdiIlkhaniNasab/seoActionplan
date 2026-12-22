/* Sokan (سُکان) — app interactions (no build step). */
(function () {
	'use strict';
	if (!window.SAP) { return; }

	function api(path, opts) {
		opts = opts || {};
		opts.headers = Object.assign({ 'X-WP-Nonce': SAP.nonce }, opts.headers || {});
		opts.credentials = 'same-origin';
		return fetch(SAP.rest + path, opts).then(function (r) {
			return r.text().then(function (txt) {
				var j;
				try {
					j = JSON.parse(txt);
				} catch (e) {
					// The server printed something else (a PHP error page or warning): show its text, not «Unexpected token».
					var start = txt.indexOf('{"');
					try { j = start > 0 ? JSON.parse(txt.slice(start)) : null; } catch (e2) { j = null; }
					if (!j) {
						var plain = (new DOMParser().parseFromString(txt, 'text/html').body.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 300);
						throw new Error('پاسخ نامعتبر از سرور (HTTP ' + r.status + '): ' + (plain || 'خالی'));
					}
				}
				if (!r.ok) { var err = new Error((j && j.message) || ('HTTP ' + r.status)); err.status = r.status; err.code = j && j.code; err.data = (j && j.data) || {}; throw err; }
				return j;
			});
		});
	}

	function post(path, data) {
		return api(path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data || {}) }).catch(function (e) {
			// A task whose work standard is not complete: a manager may close it with a reason.
			if (e.code === 'sap_work_gate' && e.data && e.data.force && !(data && data.force)) {
				var why = window.prompt(e.message);
				if (why && why.trim()) { return post(path, Object.assign({}, data || {}, { force: why.trim() })); }
			}
			throw e;
		});
	}

	/* ---- Toast ---- */
	var toastEl;
	function toast(msg, bad) {
		if (!toastEl) {
			toastEl = document.createElement('div');
			toastEl.className = 'sap-toast';
			toastEl.setAttribute('role', 'status');
			document.body.appendChild(toastEl);
		}
		// Plain text, but URLs become links (e.g. «enable this Google API» errors).
		toastEl.textContent = '';
		String(msg).split(/(https?:\/\/[^\s]+)/).forEach(function (part, i) {
			if (i % 2) {
				var a = document.createElement('a');
				a.href = part.replace(/[.,)]+$/, '');
				a.target = '_blank';
				a.rel = 'noopener';
				a.textContent = 'باز کردن لینک ↗';
				toastEl.appendChild(a);
			} else {
				toastEl.appendChild(document.createTextNode(part));
			}
		});
		var long = String(msg).length > 90 || /https?:/.test(msg);
		toastEl.className = 'sap-toast is-show' + (bad ? ' is-bad' : '') + (long ? ' is-long' : '');
		clearTimeout(toastEl._t);
		toastEl._t = setTimeout(function () { toastEl.className = 'sap-toast'; }, long ? 14000 : 2600);
	}

	function fadeOut(el) {
		if (!el) { return; }
		el.classList.add('is-leaving');
		setTimeout(function () { el.remove(); }, 260);
	}

	/* ---- Mobile navigation ---- */
	document.querySelectorAll('[data-sap-open-nav]').forEach(function (b) {
		b.addEventListener('click', function () { document.body.classList.add('nav-open'); });
	});
	document.querySelectorAll('[data-sap-close-nav]').forEach(function (b) {
		b.addEventListener('click', function () { document.body.classList.remove('nav-open'); });
	});

	/* ---- Sync runner: one REST request per step, in order ---- */
	document.querySelectorAll('[data-sap-sync]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var project = btn.getAttribute('data-sap-sync');
			var force = btn.getAttribute('data-force') === '1';
			var panel = document.querySelector('[data-sap-sync-panel]');
			if (!panel) { return; }
			if (force && !window.confirm('این بار داده‌های سئو سیگنال هم از نو گرفته می‌شود و از سهمیه روزانه مصرف می‌کند. ادامه می‌دهید؟')) { return; }
			panel.hidden = false;
			panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
			document.querySelectorAll('[data-sap-sync]').forEach(function (b) { b.disabled = true; });
			var items = Array.prototype.slice.call(panel.querySelectorAll('[data-step]'));
			items.forEach(function (li) { li.className = ''; li.sapStarted = 0; li.querySelector('[data-msg]').textContent = ''; });
			var num = function (n) { return n.toLocaleString('fa-IR'); };
			// Phase heads and the bar follow the steps; only the running phase is open.
			var progress = function () {
				var end = 0, now = 'تمام شد؛ نتیجه‌ها آماده است.';
				panel.querySelectorAll('[data-sap-phase]').forEach(function (ph) {
					var all = ph.querySelectorAll('[data-step]'), fin = ph.querySelectorAll('.is-ok, .is-skip, .is-err').length, err = ph.querySelectorAll('.is-err').length, run = ph.querySelector('.is-run, .is-ask');
					end += fin;
					ph.className = 'sap-phase' + (run ? ' is-run' : (fin === all.length ? (err ? ' is-err' : ' is-ok') : ''));
					ph.querySelector('[data-sap-phase-n]').textContent = err && !run ? num(err) + ' خطا' : num(fin) + ' از ' + num(all.length);
					if (run) { now = ph.querySelector('summary b').textContent + '، ' + run.querySelector('b').textContent; }
					if (!ph.sapTouched) { ph.open = !!run || (err > 0 && fin === all.length); }
				});
				panel.querySelector('[data-sap-sync-now]').textContent = now;
				panel.querySelector('[data-sap-sync-pct]').textContent = num(Math.round(end / items.length * 100)) + '٪';
				panel.querySelector('[data-sap-sync-bar]').style.width = (end / items.length * 100) + '%';
			};
			if (!panel.sapWatch) {
				panel.sapWatch = new MutationObserver(function (m) { if (m.some(function (x) { return x.target.hasAttribute('data-step'); })) { panel.sapProgress(); } });
				panel.sapWatch.observe(panel, { subtree: true, attributes: true, attributeFilter: ['class'] });
				panel.addEventListener('click', function (ev) { var h = ev.target.closest('.sap-phase > summary'); if (h) { h.parentNode.sapTouched = true; } });
			}
			panel.sapProgress = progress;
			progress();
			var done = panel.querySelector('[data-sap-sync-done]');
			done.hidden = true;
			var i = 0;
			function next() {
				if (i >= items.length) {
					done.hidden = false;
					document.querySelectorAll('[data-sap-sync]').forEach(function (b) { b.disabled = false; });
					toast('تحلیل کامل تمام شد.');
					return;
				}
				var li = items[i++];
				var msg = li.querySelector('[data-msg]');
				var askBox = panel.querySelector('[data-sap-sync-ask]');
				// SEO Signal steps: show what they cost and wait for the user's answer.
				if (li.hasAttribute('data-ask') && askBox && askBox.checked && !li.hasAttribute('data-approved')) {
					li.className = 'is-ask';
					msg.textContent = 'در حال محاسبه مصرف سهمیه…';
					api('estimate/' + project + '/' + li.getAttribute('data-step')).then(function (est) {
						if (!est.connected || (est.free && !force)) { li.setAttribute('data-approved', '1'); i--; next(); return; }
						msg.innerHTML = '';
						var t = document.createElement('span');
						t.textContent = est.msg + ' — ' + (est.units ? est.units.toLocaleString('fa-IR') + ' واحد از ' + est.left.toLocaleString('fa-IR') + ' واحد باقی‌مانده امروز' : 'بدون مصرف سهمیه') + ' ';
						var yes = document.createElement('button'); yes.type = 'button'; yes.className = 'sap-btn is-small is-primary'; yes.textContent = 'اجرا';
						var no = document.createElement('button'); no.type = 'button'; no.className = 'sap-btn is-small is-ghost'; no.textContent = 'رد این بخش';
						msg.appendChild(t); msg.appendChild(yes); msg.appendChild(no);
						yes.addEventListener('click', function () { li.setAttribute('data-approved', '1'); i--; next(); });
						no.addEventListener('click', function () { li.className = 'is-skip'; msg.textContent = 'به انتخاب شما رد شد (بدون مصرف سهمیه).'; next(); });
					}).catch(function () { li.setAttribute('data-approved', '1'); i--; next(); });
					return;
				}
				li.removeAttribute('data-approved');
				li.className = 'is-run';
				// Keep the progress of a resumable step and show a live clock, so a long step
				// (e.g. 10,000 products) visibly moves instead of a bare «در حال اجرا…».
				if (!li.sapStarted) { li.sapStarted = Date.now(); li.sapNote = 'در حال اجرا…'; }
				var started = li.sapStarted;
				var tick = function () {
					var sec = Math.round((Date.now() - started) / 1000);
					msg.textContent = li.sapNote + ' · ' + clock(sec);
				};
				tick();
				var timer = setInterval(tick, 1000);
				api('sync/' + project + '/' + li.getAttribute('data-step') + (force ? '?force=1' : ''), { method: 'POST' })
					.then(function (res) {
						clearInterval(timer);
						if (res.more) {
							// Resumable step: same step again until it reports done.
							li.sapNote = res.msg || '…';
							tick();
							i--;
							return;
						}
						li.sapStarted = 0;
						li.className = res.ok ? (res.skipped ? 'is-skip' : 'is-ok') : 'is-err';
						msg.textContent = (res.msg || '') + ' (' + clock(Math.round((Date.now() - started) / 1000)) + ')';
						if (!res.ok) { retryButton(li, msg); }
					})
					.catch(function (e) {
						clearInterval(timer);
						li.sapStarted = 0;
						li.className = 'is-err';
						msg.textContent = e.message;
						retryButton(li, msg);
					})
					.then(next);
			}
			function clock(sec) {
				return sec < 60 ? sec.toLocaleString('fa-IR') + ' ثانیه' : Math.floor(sec / 60).toLocaleString('fa-IR') + ' دقیقه و ' + (sec % 60).toLocaleString('fa-IR') + ' ثانیه';
			}
			// A failed step can be run again on its own; resumable steps go on from where they stopped.
			function retryButton(li, msg) {
				var again = document.createElement('button');
				again.type = 'button';
				again.className = 'sap-btn is-small is-primary';
				again.textContent = 'ادامه از همین نقطه';
				msg.appendChild(document.createTextNode(' '));
				msg.appendChild(again);
				again.addEventListener('click', function () {
					again.remove();
					li.className = 'is-run';
					var t0 = Date.now();
					msg.textContent = 'در حال اجرا…';
					(function once() {
						api('sync/' + project + '/' + li.getAttribute('data-step') + (force ? '?force=1' : ''), { method: 'POST' }).then(function (res) {
							if (res.more) { msg.textContent = (res.msg || '…') + ' · ' + clock(Math.round((Date.now() - t0) / 1000)); return once(); }
							li.className = res.ok ? (res.skipped ? 'is-skip' : 'is-ok') : 'is-err';
							msg.textContent = res.msg || '';
							if (!res.ok) { retryButton(li, msg); }
						}).catch(function (e) { li.className = 'is-err'; msg.textContent = e.message; retryButton(li, msg); });
					})();
				});
			}
			next();
		});
	});

	/* ---- Task status buttons: change in place ---- */
	function refreshCounts() {
		document.querySelectorAll('.sap-col').forEach(function (col) {
			var n = col.querySelectorAll('.sap-task').length;
			var small = col.querySelector('h3 small');
			if (small) { small.textContent = n.toLocaleString('fa-IR'); }
			var empty = col.querySelector('.sap-col-empty');
			if (empty) { empty.hidden = n > 0; }
		});
	}
	document.addEventListener('click', function (ev) {
		var btn = ev.target.closest('.sap-quick button[name="status"]');
		if (!btn) { return; }
		ev.preventDefault();
		var form = btn.closest('form');
		var id = form.querySelector('input[name="task_id"]').value;
		var status = btn.value;
		btn.disabled = true;
		post('task/' + id + '/status', { status: status }).then(function (res) {
			toast('وضعیت: ' + res.label);
			if (form.hasAttribute('data-sap-remove-on-done')) {
				fadeOut(form.closest('[data-sap-row]'));
				return;
			}
			var card = form.closest('.sap-task') || (document.querySelector('.sap-task.is-active'));
			card.className = card.className.replace(/\bis-[a-z]+\b/g, '').trim() + ' is-' + status;
			form.querySelectorAll('button[name="status"]').forEach(function (b) { b.hidden = b.value === status; });
			var select = card.querySelector('select[name="status"]');
			if (select) { select.value = status; }
			var col = document.querySelector('.sap-col.is-' + status);
			if (col) {
				card.open = false;
				col.insertBefore(card, col.querySelector('.sap-task'));
				refreshCounts();
				document.dispatchEvent(new Event('sap:task-moved'));
			} else if (document.querySelector('.sap-board') || ['done', 'dropped', 'someday'].indexOf(status) !== -1) {
				fadeOut(card);
				setTimeout(function () { refreshCounts(); document.dispatchEvent(new Event('sap:task-moved')); }, 300);
			}
		}).catch(function (e) { toast(e.message, true); }).then(function () { btn.disabled = false; });
	});

	/* ---- Finding row buttons: act in place ---- */
	document.addEventListener('click', function (ev) {
		var btn = ev.target.closest('button[name="quick"]');
		if (!btn) { return; }
		ev.preventDefault();
		var parts = btn.value.split(':');
		var form = btn.closest('form');
		var period = form.querySelector('select[name="period"]');
		btn.disabled = true;
		post('finding/' + parts[1], { do: parts[0], period: period ? period.value : '' }).then(function (res) {
			toast(res.msg);
			var row = btn.closest('.sap-finding, .sap-proposal');
			if (row && row.classList.contains('sap-proposal')) {
				var list = row.parentNode;
				fadeOut(row);
				setTimeout(function () { if (list && !list.querySelector('.sap-proposal:not(.is-leaving)')) { location.reload(); } }, 400);
			} else {
				fadeOut(row);
			}
			var counter = document.querySelector('[data-sap-count]');
			if (counter) {
				var n = Math.max(0, parseInt(counter.getAttribute('data-sap-count'), 10) - 1);
				counter.setAttribute('data-sap-count', n);
				counter.textContent = n.toLocaleString('fa-IR');
			}
		}).catch(function (e) { toast(e.message, true); btn.disabled = false; });
	});

	/* ---- SERP analysis: run (resumable), pick, turn into a brief ---- */
	(function () {
		var form = document.querySelector('[data-sap-serp-form]');
		var prog = document.querySelector('[data-sap-serp-progress]');
		var run = function (pid, kw, url, restart) {
			if (prog) { prog.hidden = false; prog.querySelector('span').textContent = 'گرفتن ۱۰ نتیجه اول گوگل…'; prog.querySelector('i').style.width = '4%'; }
			var step = function (first) {
				post('serp/' + pid, { keyword: kw, url: url, restart: first && restart ? 1 : 0 }).then(function (res) {
					if (prog) { prog.querySelector('span').textContent = res.msg; prog.querySelector('i').style.width = (res.pct || 50) + '%'; }
					if (res.more) { return step(false); }
					toast(res.msg);
					location.href = res.url;
				}).catch(function (e) { toast(e.message, true); if (prog) { prog.querySelector('span').textContent = e.message; } });
			};
			step(true);
		};
		if (form) {
			form.addEventListener('submit', function (ev) {
				ev.preventDefault();
				run(form.getAttribute('data-sap-serp-form'), form.keyword.value.trim(), form.url.value.trim(), true);
			});
		}
		document.addEventListener('click', function (ev) {
			var pick = ev.target.closest('[data-sap-serp-pick]');
			var re = ev.target.closest('[data-sap-serp-rerun]');
			var idea = ev.target.closest('[data-sap-serp-idea]');
			var upd = ev.target.closest('[data-sap-serp-update]');
			if (pick && form) { form.keyword.value = pick.getAttribute('data-sap-serp-pick'); form.keyword.focus(); return; }
			if (re) { run(re.getAttribute('data-sap-serp-rerun'), re.getAttribute('data-keyword'), re.getAttribute('data-url') || '', true); return; }
			if (idea) {
				idea.disabled = true; idea.classList.add('is-loading');
				post('ideas/' + idea.getAttribute('data-sap-serp-idea') + '/keyword', { keyword: idea.getAttribute('data-keyword') }).then(function (res) { toast(res.msg); idea.classList.remove('is-loading'); }).catch(function (e) { toast(e.message, true); idea.disabled = false; idea.classList.remove('is-loading'); });
				return;
			}
			if (upd) {
				upd.disabled = true;
				post('updates/' + upd.getAttribute('data-sap-serp-update'), { url: upd.getAttribute('data-url'), reason: upd.getAttribute('data-reason') || '', source: 'serp' }).then(function (res) { toast(res.msg); }).catch(function (e) { toast(e.message, true); upd.disabled = false; });
			}
		});
	})();

	/* ---- My tasks: filter, status, finish with a work report ---- */
	(function () {
		var groups = document.querySelectorAll('[data-sap-my-group]');
		if (!groups.length && !document.querySelector('[data-sap-remind-now]')) { return; }
		var proj = '';
		var q = '';
		var apply = function () {
			document.querySelectorAll('[data-sap-mytask]').forEach(function (c) {
				var ok = (!proj || c.getAttribute('data-project') === proj) && (!q || c.getAttribute('data-text').indexOf(q) !== -1);
				c.hidden = !ok;
			});
			groups.forEach(function (g) { g.hidden = !g.querySelector('[data-sap-mytask]:not([hidden])'); });
		};
		document.querySelectorAll('[data-sap-my-project]').forEach(function (b) {
			b.addEventListener('click', function () {
				document.querySelectorAll('[data-sap-my-project]').forEach(function (x) { x.classList.remove('is-active'); });
				b.classList.add('is-active');
				proj = b.getAttribute('data-sap-my-project');
				apply();
			});
		});
		var s = document.querySelector('[data-sap-my-search]');
		if (s) { s.addEventListener('input', function () { q = s.value.trim().toLowerCase(); apply(); }); }
		document.addEventListener('click', function (ev) {
			var st = ev.target.closest('[data-sap-my-status]');
			var dn = ev.target.closest('[data-sap-my-done]');
			var cn = ev.target.closest('[data-sap-my-cancel]');
			var rm = ev.target.closest('[data-sap-remind-now]');
			if (rm) {
				rm.disabled = true;
				post('team/remind', {}).then(function (res) { toast(res.msg); rm.disabled = false; }).catch(function (e) { toast(e.message, true); rm.disabled = false; });
				return;
			}
			var card = ev.target.closest('[data-sap-mytask]');
			if (!card) { return; }
			if (st) {
				st.disabled = true;
				post('task/' + card.getAttribute('data-sap-mytask') + '/status', { status: st.getAttribute('data-sap-my-status') }).then(function (res) {
					toast(res.msg);
					setTimeout(function () { location.reload(); }, 500);
				}).catch(function (e) { toast(e.message, true); st.disabled = false; });
			} else if (dn) {
				card.querySelector('[data-sap-my-report]').hidden = false;
				card.querySelector('[data-sap-my-report] textarea').focus();
			} else if (cn) {
				card.querySelector('[data-sap-my-report]').hidden = true;
			}
		});
		document.addEventListener('submit', function (ev) {
			var f = ev.target.closest('[data-sap-my-report]');
			if (!f) { return; }
			ev.preventDefault();
			var card = f.closest('[data-sap-mytask]');
			var btn = f.querySelector('button[type="submit"]');
			btn.disabled = true;
			var links = f.links ? f.links.value.split(/\n+/).map(function (l) { return l.trim(); }).filter(Boolean) : [];
			post('task/' + card.getAttribute('data-sap-mytask') + '/submit', { result: f.result.value, spent: f.spent.value, links: links }).then(function (res) {
				toast(res.msg);
				fadeOut(card);
				setTimeout(function () { card.remove(); apply(); }, 450);
			}).catch(function (e) { toast(e.message, true); btn.disabled = false; });
		});
	})();

	/* ---- Alerts: act in place, check now, test channels ---- */
	document.addEventListener('click', function (ev) {
		var act = ev.target.closest('[data-sap-alert-do]');
		var chk = ev.target.closest('[data-sap-alerts-check]');
		var tst = ev.target.closest('[data-sap-notify-test]');
		if (!act && !chk && !tst) { return; }
		ev.preventDefault();
		var b = act || chk || tst;
		b.disabled = true;
		b.classList.add('is-loading');
		var done = function () { b.disabled = false; b.classList.remove('is-loading'); };
		if (act) {
			var li = act.closest('[data-sap-alert]');
			post('alert/' + li.getAttribute('data-sap-alert'), { do: act.getAttribute('data-sap-alert-do'), days: 7 }).then(function (res) {
				toast(res.msg);
				var what = act.getAttribute('data-sap-alert-do');
				if (what === 'task' || what === 'ack') { setTimeout(function () { location.reload(); }, 500); } else { fadeOut(li); }
			}).catch(function (e) { toast(e.message, true); done(); });
		} else if (chk) {
			post('alerts/' + chk.getAttribute('data-sap-alerts-check') + '/check', {}).then(function (res) {
				toast(res.msg);
				setTimeout(function () { location.reload(); }, 900);
			}).catch(function (e) { toast(e.message, true); done(); });
		} else {
			post('notify/test', { channel: tst.getAttribute('data-sap-notify-test') }).then(function (res) { toast(res.msg); done(); }).catch(function (e) { toast(e.message, true); done(); });
		}
	});

	/* ---- Search Console properties ---- */
	document.querySelectorAll('[data-sap-load-gsc]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			btn.disabled = true;
			api('gsc/sites').then(function (res) {
				var dl = document.getElementById('sap-gsc-sites');
				dl.innerHTML = '';
				(res.sites || []).forEach(function (s) {
					var o = document.createElement('option');
					o.value = s.url;
					dl.appendChild(o);
				});
				btn.textContent = (res.sites || []).length.toLocaleString('fa-IR') + ' پراپرتی — روی فیلد کلیک کنید';
			}).catch(function (e) { toast(e.message, true); }).then(function () { btn.disabled = false; });
		});
	});

	/* ---- SEO Signal rank tracker projects ---- */
	document.querySelectorAll('[data-sap-load-ss]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var out = btn.closest('label').querySelector('[data-sap-ss-list]');
			var input = btn.closest('label').querySelector('input');
			btn.disabled = true;
			api('seosignal/projects').then(function (res) {
				out.innerHTML = '';
				(res.projects || []).forEach(function (p) {
					var a = document.createElement('a');
					a.href = '#';
					a.textContent = p.id + ' — ' + p.name + ' (' + p.domain + '، ' + p.keywords + ' کلمه)';
					a.style.display = 'block';
					a.addEventListener('click', function (ev) { ev.preventDefault(); input.value = p.id; });
					out.appendChild(a);
				});
				if (!(res.projects || []).length) { out.textContent = 'پروژه‌ای در ردیاب رتبه نیست.'; }
			}).catch(function (e) { out.textContent = e.message; }).then(function () { btn.disabled = false; });
		});
	});

	/* ---- Select all findings ---- */
	document.querySelectorAll('[data-sap-check-all]').forEach(function (box) {
		box.addEventListener('change', function () {
			box.closest('form').querySelectorAll('input[name="ids[]"]').forEach(function (c) { c.checked = box.checked; });
		});
	});

	/* ---- Team: one-time password link of a member ---- */
	document.addEventListener('click', function (ev) {
		var b = ev.target.closest('[data-sap-team-link]');
		if (!b) { return; }
		if (!window.confirm('یک لینک تازه تعیین رمز ساخته شود؟ (لینک‌های قبلی این عضو باطل می‌شوند)')) { return; }
		b.disabled = true;
		post('team/link', { user_id: b.getAttribute('data-sap-team-link') }).then(function (res) {
			var text = 'پنل کارها: ' + res.panel + '\nنام کاربری: ' + res.login + '\nتعیین رمز: ' + res.link;
			var fallback = function () { window.prompt('این متن را کپی کنید و برای عضو بفرستید:', text); };
			if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(function () { toast(res.msg); }, fallback); } else { fallback(); }
		}).catch(function (e) { toast(e.message, true); }).then(function () { b.disabled = false; });
	});

	/* ---- Copy to clipboard ---- */
	document.querySelectorAll('[data-sap-copy]').forEach(function (el) {
		el.title = 'کلیک برای کپی';
		el.addEventListener('click', function () {
			var text = el.getAttribute('data-sap-copy') || el.textContent.trim();
			var ok = function () {
				el.classList.add('is-copied');
				toast('کپی شد');
				setTimeout(function () { el.classList.remove('is-copied'); }, 900);
			};
			var fallback = function () {
				var ta = document.createElement('textarea');
				ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
				document.body.appendChild(ta); ta.select();
				try { document.execCommand('copy'); ok(); } catch (e) { toast('کپی نشد؛ متن را دستی انتخاب کنید', true); }
				ta.remove();
			};
			if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(ok, fallback); } else { fallback(); }
		});
	});

	/* ---- Flash messages fade; open the task named in the URL ---- */
	var flash = document.querySelector('.sap-flash.is-ok');
	if (flash) { setTimeout(function () { flash.classList.add('is-leaving'); }, 6000); }

	/* ---- Tag input: textarea[data-sap-tags] (one item per line) ---- */
	document.querySelectorAll('textarea[data-sap-tags]').forEach(function (ta) {
		var box = document.createElement('div');
		box.className = 'sap-tags';
		var input = document.createElement('input');
		input.type = 'text';
		input.placeholder = (ta.getAttribute('placeholder') || '').split('\n')[0] + ' — Enter';
		if (ta.getAttribute('dir')) { input.setAttribute('dir', ta.getAttribute('dir')); }
		var items = ta.value.split(/\r?\n|،|,/).map(function (v) { return v.trim(); }).filter(Boolean);
		function sync() { ta.value = items.join('\n'); }
		function render() {
			box.querySelectorAll('.sap-tag').forEach(function (t) { t.remove(); });
			items.forEach(function (v, i) {
				var tag = document.createElement('span');
				tag.className = 'sap-tag';
				tag.textContent = v;
				var x = document.createElement('button');
				x.type = 'button';
				x.textContent = '×';
				x.setAttribute('aria-label', 'حذف');
				x.addEventListener('click', function () { items.splice(i, 1); sync(); render(); });
				tag.appendChild(x);
				box.insertBefore(tag, input);
			});
		}
		function add() {
			input.value.split(/،|,/).map(function (v) { return v.trim(); }).filter(Boolean).forEach(function (v) {
				if (items.indexOf(v) === -1) { items.push(v); }
			});
			input.value = '';
			sync(); render();
		}
		input.addEventListener('keydown', function (ev) {
			if (ev.key === 'Enter' || ev.key === ',' || ev.key === '،') { ev.preventDefault(); add(); }
			else if (ev.key === 'Backspace' && !input.value && items.length) { items.pop(); sync(); render(); }
		});
		input.addEventListener('blur', add);
		box.addEventListener('click', function (ev) { if (ev.target === box) { input.focus(); } });
		box.appendChild(input);
		ta.hidden = true;
		ta.parentNode.insertBefore(box, ta.nextSibling);
		render();
	});

	/* ---- Search Console select: list properties, auto-pick the one matching the site ---- */
	document.querySelectorAll('[data-sap-gsc-select]').forEach(function (sel) {
		var form = sel.closest('form');
		var site = form && form.querySelector('[data-sap-site]');
		var current = sel.getAttribute('data-current');
		var host = function (u) { return (u || '').replace(/^sc-domain:/, '').replace(/^https?:\/\//, '').replace(/^www\./, '').split('/')[0].toLowerCase(); };
		function pick() {
			if (current || !site || !site.value) { return; }
			var h = host(site.value), best = null;
			Array.prototype.forEach.call(sel.options, function (o) {
				if (o.value && host(o.value) === h && (!best || o.value.indexOf('sc-domain:') === 0)) { best = o; }
			});
			if (best) { sel.value = best.value; }
		}
		api('gsc/sites').then(function (res) {
			var keep = sel.value;
			sel.innerHTML = '';
			var auto = document.createElement('option');
			auto.value = ''; auto.textContent = 'خودکار از روی آدرس سایت';
			sel.appendChild(auto);
			(res.sites || []).forEach(function (s) {
				var o = document.createElement('option');
				o.value = s.url; o.textContent = s.url;
				sel.appendChild(o);
			});
			sel.value = keep;
			pick();
		}).catch(function () {});
		if (site) { site.addEventListener('change', pick); }
	});

	/* ---- AI assistant on a task ---- */
	document.addEventListener('click', function (ev) {
		var btn = ev.target.closest('[data-sap-ai-task]');
		if (!btn) { return; }
		var scope = btn.closest('.sap-task-body') || btn.parentNode;
		var box = scope.querySelector('[data-sap-ai-box]');
		btn.classList.add('is-loading');
		var label = btn.lastChild.textContent;
		btn.lastChild.textContent = 'در حال نوشتن…';
		post('ai/task/' + btn.getAttribute('data-sap-ai-task'), {}).then(function (res) {
			box.querySelector('pre').textContent = res.output;
			box.hidden = false;
			btn.lastChild.textContent = 'نوشتن دوباره';
			toast('خروجی آماده شد');
		}).catch(function (e) {
			btn.lastChild.textContent = label;
			toast(e.message, true);
		}).then(function () { btn.classList.remove('is-loading'); });
	});

	/* ---- Copy an AI output block ---- */
	document.addEventListener('click', function (ev) {
		var btn = ev.target.closest('[data-sap-copy-target]');
		if (!btn || !navigator.clipboard) { return; }
		var pre = btn.closest('.sap-ai-output').querySelector('pre');
		navigator.clipboard.writeText(pre.textContent.trim()).then(function () { toast('کپی شد'); });
	});

	/* ---- Buttons that submit a form show progress ---- */
	document.addEventListener('submit', function (ev) {
		var b = ev.submitter;
		if (b && b.classList.contains('sap-btn') && !ev.defaultPrevented) { b.classList.add('is-loading'); }
	});

	/* ---- Show fields for the selected option: data-sap-show="name=value" ---- */
	document.querySelectorAll('[data-sap-show]').forEach(function (el) {
		var parts = el.getAttribute('data-sap-show').split('=');
		var form = el.closest('form');
		function apply() {
			var on = form.querySelector('input[name="' + parts[0] + '"]:checked');
			el.hidden = !on || on.value !== parts[1];
		}
		form.querySelectorAll('input[name="' + parts[0] + '"]').forEach(function (r) { r.addEventListener('change', apply); });
		apply();
	});

	/* ---- Task drawer: open a task beside the board instead of expanding it in place ---- */
	var drawer = document.createElement('aside');
	drawer.className = 'sap-drawer';
	drawer.setAttribute('aria-hidden', 'true');
	drawer.innerHTML = '<div class="sap-drawer-head"><span class="sap-drawer-title"></span><button type="button" class="sap-icon-btn" data-sap-drawer-close aria-label="بستن">✕</button></div><div class="sap-drawer-body"></div>';
	var shade = document.createElement('div');
	shade.className = 'sap-drawer-shade';
	document.body.appendChild(shade);
	document.body.appendChild(drawer);
	var current = null;
	function closeDrawer() {
		if (!current) { return; }
		current.card.appendChild(current.body);
		current.card.classList.remove('is-active');
		current = null;
		document.body.classList.remove('drawer-open');
		drawer.setAttribute('aria-hidden', 'true');
	}
	function openDrawer(card) {
		closeDrawer();
		var body = card.querySelector('.sap-task-body');
		if (!body) { return; }
		current = { card: card, body: body };
		card.classList.add('is-active');
		drawer.querySelector('.sap-drawer-title').textContent = card.querySelector('.sap-task-title').textContent;
		drawer.querySelector('.sap-drawer-body').appendChild(body);
		document.body.classList.add('drawer-open');
		drawer.setAttribute('aria-hidden', 'false');
		drawer.querySelector('.sap-drawer-body').scrollTop = 0;
		// Cards on the board carry only their summary: load the body now.
		var lazy = body.getAttribute('data-sap-lazy');
		if (lazy) {
			var mine = current;
			api('task/' + lazy + '/body?here=' + encodeURIComponent(location.href.split('#')[0])).then(function (r) {
				var tmp = document.createElement('div');
				tmp.innerHTML = r.html;
				var fresh = tmp.querySelector('.sap-task-body');
				if (!fresh) { throw new Error('بدنه کار خوانده نشد.'); }
				body.replaceWith(fresh);
				if (mine) { mine.body = fresh; }
				document.dispatchEvent(new CustomEvent('sap:content', { detail: fresh }));
			}).catch(function (e) { body.innerHTML = '<p class="sap-warn">' + e.message + '</p>'; });
		}
	}
	document.addEventListener('click', function (ev) {
		var sum = ev.target.closest('.sap-task > summary');
		if (sum && !ev.target.closest('a, button, input')) {
			ev.preventDefault();
			openDrawer(sum.parentNode);
			return;
		}
		if (ev.target.closest('[data-sap-drawer-close]') || ev.target === shade) { closeDrawer(); }
	});
	document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { closeDrawer(); } });
	// A status change moves the card: keep the drawer in sync, close when the card leaves the page.
	document.addEventListener('sap:task-moved', function () { if (current && !document.body.contains(current.card)) { current = null; closeDrawer(); } });
	if (location.hash && location.hash.indexOf('#task-') === 0) {
		var target = document.querySelector(location.hash);
		if (target && target.classList.contains('sap-task')) { target.open = false; openDrawer(target); target.scrollIntoView({ block: 'center' }); }
	}

	/* ---- Run one or more sync steps from a button (data-sap-step="a,b"), then reload ---- */
	document.addEventListener('click', function (ev) {
		var btn = ev.target.closest('[data-sap-step]');
		if (!btn) { return; }
		ev.preventDefault();
		var steps = btn.getAttribute('data-sap-step').split(',');
		var project = btn.getAttribute('data-project');
		var label = btn.innerHTML;
		btn.disabled = true;
		btn.classList.add('is-loading');
		function run(i) {
			if (i >= steps.length) { toast('انجام شد؛ صفحه بروز می‌شود.'); setTimeout(function () { location.reload(); }, 700); return; }
			api('sync/' + project + '/' + steps[i] + '?force=' + (btn.hasAttribute('data-force') ? 1 : 0), { method: 'POST' }).then(function (res) {
				btn.textContent = res.msg || '…';
				if (res.more) { return run(i); }
				if (!res.ok) { throw new Error(res.msg || 'خطا'); }
				run(i + 1);
			}).catch(function (e) {
				toast(e.message, true);
				btn.disabled = false;
				btn.classList.remove('is-loading');
				btn.innerHTML = label;
			});
		}
		run(0);
	});

	/* ---- Keyword map: save / confirm rows in place ---- */
	document.addEventListener('submit', function (ev) {
		var form = ev.target.closest('.sap-km-row');
		if (!form) { return; }
		ev.preventDefault();
		var box = form.closest('[data-sap-keymap]');
		var pid = box ? box.getAttribute('data-sap-keymap') : form.getAttribute('data-sap-keymap-new');
		var data = {};
		new FormData(form).forEach(function (v, k) { data[k] = v; });
		var btn = form.querySelector('[type="submit"]');
		btn.disabled = true;
		post('keymap/' + pid, data).then(function (res) {
			toast(res.msg, !!res.warn);
			if (!box) { location.reload(); return; }
			form.classList.add('is-confirmed');
			form.setAttribute('data-id', res.id || form.getAttribute('data-id'));
			var chip = form.querySelector('.sap-km-meta .sap-chip');
			if (chip) { chip.textContent = 'تأیید شده'; chip.className = 'sap-chip is-src-manual'; }
		}).catch(function (e) { toast(e.message, true); }).then(function () { btn.disabled = false; });
	});
	document.addEventListener('change', function (ev) {
		var sel = ev.target.closest('[data-sap-km-status]');
		if (sel) {
			var row = sel.closest('.sap-km-row');
			var red = row.querySelector('.is-redirect');
			if (red) { red.hidden = sel.value !== 'prune_301'; }
			row.className = row.className.replace(/\bis-st-[a-z0-9_]+\b/, '') + ' is-st-' + sel.value;
		}
		if (ev.target.matches('[data-sap-km-all]')) {
			document.querySelectorAll('[data-sap-km-pick]').forEach(function (c) { c.checked = ev.target.checked; });
		}
	});
	document.addEventListener('click', function (ev) {
		var q = ev.target.closest('[data-sap-km-q]');
		if (q) {
			var row = q.closest('.sap-km-row');
			row.querySelector('[name="primary_kw"]').value = q.getAttribute('data-sap-km-q');
			var st = row.querySelector('[data-sap-km-status]');
			if (st && ['none', 'noindex', 'prune_410', 'prune_301'].indexOf(st.value) !== -1) { st.value = 'target'; st.dispatchEvent(new Event('change', { bubbles: true })); }
			row.querySelector('[name="primary_kw"]').focus();
		}
		var bar = ev.target.closest('[data-sap-km-bulk]');
		if (!bar) { return; }
		var pid = bar.getAttribute('data-sap-km-bulk');
		var go = ev.target.closest('[data-sap-km-bulk-go]');
		var prune = ev.target.closest('[data-sap-km-prune-task]');
		if (go) {
			var urls = Array.prototype.map.call(document.querySelectorAll('[data-sap-km-pick]:checked'), function (c) { return c.value; });
			if (!urls.length) { toast('اول صفحه‌ها را تیک بزنید.', true); return; }
			var status = bar.querySelector('[data-sap-km-bulk-status]').value;
			if (/^prune/.test(status) && !window.confirm(urls.length + ' صفحه برای هرس علامت بخورد؟ (چیزی روی سایت حذف نمی‌شود؛ فقط در نقشه و اکشن پلن ثبت می‌شود)')) { return; }
			busy(go, '…');
			post('keymap/' + pid, { do: 'bulk', urls: urls, status: status }).then(function (res) { toast(res.msg); setTimeout(function () { location.reload(); }, 600); }).catch(function (e) { toast(e.message, true); idle(go); });
		}
		if (prune) {
			busy(prune, '…');
			post('keymap/' + pid, { do: 'prune_task' }).then(function (res) { toast(res.msg); idle(prune); }).catch(function (e) { toast(e.message, true); idle(prune); });
		}
	});
	document.addEventListener('click', function (ev) {
		var btn = ev.target.closest('[data-sap-keymap-confirm-all]');
		if (!btn) { return; }
		if (!window.confirm('همه کلمه‌های پیشنهادی (خودکار و هوش مصنوعی) به‌عنوان کلمه اصلی صفحه تأیید شوند؟')) { return; }
		post('keymap/' + btn.getAttribute('data-sap-keymap-confirm-all'), { confirm_all: 1 }).then(function (res) {
			toast(res.msg);
			setTimeout(function () { location.reload(); }, 600);
		}).catch(function (e) { toast(e.message, true); });
	});

	/* ---- Content audit & rewrite ---- */
	function contentStart(pid, url, task, btn) {
		if (btn) { btn.disabled = true; btn.classList.add('is-loading'); btn.textContent = 'خواندن محتوای صفحه…'; }
		post('content/' + pid + '/start', { url: url, task_id: task || 0 }).then(function (res) {
			location.href = res.url;
		}).catch(function (e) {
			toast(e.message, true);
			if (btn) { btn.disabled = false; btn.classList.remove('is-loading'); btn.textContent = 'دوباره امتحان کنید'; }
		});
	}
	document.addEventListener('click', function (ev) {
		var btn = ev.target.closest('[data-sap-content-start]');
		if (!btn) { return; }
		ev.preventDefault();
		contentStart(btn.getAttribute('data-sap-content-start'), btn.getAttribute('data-url'), btn.getAttribute('data-task'), btn);
	});
	document.addEventListener('submit', function (ev) {
		var f = ev.target.closest('[data-sap-content-form]');
		if (!f) { return; }
		ev.preventDefault();
		contentStart(f.getAttribute('data-sap-content-form'), f.querySelector('[name="url"]').value, 0, f.querySelector('button'));
	});
	var runBox = document.querySelector('[data-sap-rev-run]');
	if (runBox) {
		var revId = runBox.getAttribute('data-sap-rev-run');
		var bar = runBox.querySelector('[data-bar]');
		var msgEl = runBox.querySelector('[data-msg]');
		(function step() {
			post('revision/' + revId + '/step').then(function (res) {
				msgEl.textContent = res.msg;
				bar.style.width = (res.pct || 50) + '%';
				if (res.more) { step(); } else { setTimeout(function () { location.reload(); }, 500); }
			}).catch(function (e) {
				msgEl.textContent = e.message;
				runBox.classList.add('is-err');
				var again = document.createElement('button');
				again.type = 'button';
				again.className = 'sap-btn is-small is-primary';
				again.textContent = 'ادامه از همین مرحله';
				again.addEventListener('click', function () { again.remove(); runBox.classList.remove('is-err'); step(); });
				runBox.appendChild(again);
			});
		})();
	}
	var rev = document.querySelector('[data-sap-rev]');
	if (rev) {
		var edits = JSON.parse(rev.querySelector('[data-sap-rev-edits]').textContent || '[]');
		var blocks = JSON.parse(rev.querySelector('[data-sap-rev-blocks]').textContent || '[]');
		var accepted = function () {
			return Array.prototype.map.call(rev.querySelectorAll('input[name="accepted[]"]:checked'), function (c) { return parseInt(c.value, 10); });
		};
		var finalHtml = function () {
			var on = accepted(), out = [];
			blocks.forEach(function (b) {
				var html = b.html, add = [];
				edits.forEach(function (e) {
					if (e.block !== b.id || on.indexOf(e.id) === -1) { return; }
					if (e.op === 'replace') { html = e.html; } else if (e.op === 'delete') { html = ''; } else { add.push(e.html); }
				});
				if (html) { out.push(html); }
				out = out.concat(add);
			});
			return out.join('\n\n');
		};
		var setMode = function (mode) {
			rev.querySelectorAll('[data-sap-rev-mode] a').forEach(function (a) { a.classList.toggle('is-active', a.getAttribute('data-mode') === mode); });
			rev.querySelectorAll('.sap-edit [data-v]').forEach(function (v) { v.hidden = v.getAttribute('data-v').split(' ').indexOf(mode) === -1; });
			rev.querySelectorAll('.sap-blk.is-insert').forEach(function (b) { b.hidden = mode === 'old'; });
			rev.className = rev.className.replace(/\bis-mode-\w+/g, '') + ' is-mode-' + mode;
		};
		rev.querySelectorAll('[data-sap-rev-mode] a').forEach(function (a) {
			a.addEventListener('click', function (ev) { ev.preventDefault(); setMode(a.getAttribute('data-mode')); });
		});
		rev.addEventListener('change', function (ev) {
			if (ev.target.name !== 'accepted[]') { return; }
			ev.target.closest('.sap-edit').classList.toggle('is-off', !ev.target.checked);
			rev.querySelector('[data-sap-rev-count]').textContent = accepted().length.toLocaleString('fa-IR');
		});
		rev.addEventListener('submit', function (ev) {
			ev.preventDefault();
			var btn = rev.querySelector('[type="submit"]');
			btn.disabled = true;
			var prodBox = rev.querySelector('input[name="product_accept[]"]');
			var product = prodBox ? Array.prototype.map.call(rev.querySelectorAll('input[name="product_accept[]"]:checked'), function (c) { return c.value; }) : null;
			post('revision/' + rev.getAttribute('data-sap-rev') + '/approve', { accepted: accepted(), product: product === null ? undefined : (product.length ? product : ['none']) }).then(function (res) {
				toast(res.msg);
				setTimeout(function () { location.reload(); }, 900);
			}).catch(function (e) { toast(e.message, true); btn.disabled = false; });
		});
		var rej = rev.querySelector('[data-sap-rev-reject]');
		if (rej) {
			rej.addEventListener('click', function () {
				if (!window.confirm('کل این پیشنهاد رد شود؟')) { return; }
				post('revision/' + rev.getAttribute('data-sap-rev') + '/reject').then(function () { location.reload(); });
			});
		}
		rev.querySelector('[data-sap-copy-html]').addEventListener('click', function () {
			var html = finalHtml();
			(navigator.clipboard ? navigator.clipboard.writeText(html) : Promise.reject()).then(function () {
				toast('HTML نهایی (با تغییرات انتخاب‌شده) کپی شد.');
			}).catch(function () {
				var ta = rev.querySelector('[data-sap-final-html]');
				ta.value = html; ta.hidden = false; ta.select(); document.execCommand('copy'); ta.hidden = true;
				toast('HTML نهایی کپی شد.');
			});
		});
	}

	/* ---- Comments (your own notes) ---- */
	function esc(t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;'); } // Safe in text and attributes.
	document.addEventListener('click', function (ev) {
		var add = ev.target.closest('[data-sap-comment-add]');
		var del = ev.target.closest('[data-sap-comment-del]');
		if (!add && !del) { return; }
		var box = ev.target.closest('[data-sap-comments]');
		if (add) {
			var ta = box.querySelector('textarea');
			var body = ta.value.trim();
			if (!body) { ta.focus(); return; }
			var p = box.getAttribute('data-sap-comments').split(':');
			add.disabled = true;
			post('comment', { type: p[0], id: p[1], project: p[2], body: body }).then(function (res) {
				var li = document.createElement('li');
				li.setAttribute('data-id', res.id);
				li.innerHTML = '<p>' + esc(body).replace(/\n/g, '<br>') + '</p><small class="sap-muted">' + esc(res.meta) + '</small><button type="button" class="sap-icon-btn" data-sap-comment-del title="حذف">✕</button>';
				box.querySelector('.sap-comment-list').appendChild(li);
				ta.value = '';
				toast('یادداشت ثبت شد');
			}).catch(function (e) { toast(e.message, true); }).then(function () { add.disabled = false; });
		} else {
			var li2 = del.closest('li');
			if (!window.confirm('این یادداشت حذف شود؟')) { return; }
			api('comment/' + li2.getAttribute('data-id'), { method: 'DELETE' }).then(function () { fadeOut(li2); }).catch(function (e) { toast(e.message, true); });
		}
	});

	/* ---- Delete a task card / bulk actions on the plan board ---- */
	document.addEventListener('click', function (ev) {
		var btn = ev.target.closest('[data-sap-task-del]');
		if (!btn) { return; }
		ev.preventDefault();
		ev.stopPropagation();
		if (!window.confirm('این کار حذف شود؟ (یافته مرتبط به صندوق ورودی برمی‌گردد)')) { return; }
		var card = btn.closest('.sap-task') || document.querySelector('.sap-task.is-active');
		api('task/' + btn.getAttribute('data-sap-task-del'), { method: 'DELETE' }).then(function (res) {
			toast(res.msg);
			document.dispatchEvent(new Event('sap:task-moved'));
			fadeOut(card);
			setTimeout(refreshCounts, 300);
		}).catch(function (e) { toast(e.message, true); });
	});
	var bulk = document.querySelector('[data-sap-bulkbar]');
	if (bulk) {
		var tools = bulk.querySelector('.sap-bulk-tools');
		var picks = function () { return Array.prototype.slice.call(document.querySelectorAll('.sap-board .sap-task-pick, .sap-stack .sap-task-pick')); };
		var count = function () { bulk.querySelector('[data-sap-bulk-n]').textContent = picks().filter(function (c) { return c.checked; }).length.toLocaleString('fa-IR'); };
		bulk.querySelector('[data-sap-bulk-toggle]').addEventListener('change', function (ev) {
			document.body.classList.toggle('is-picking', ev.target.checked);
			tools.hidden = !ev.target.checked;
			if (!ev.target.checked) { picks().forEach(function (c) { c.checked = false; }); count(); }
		});
		bulk.querySelector('[data-sap-bulk-all]').addEventListener('change', function (ev) {
			document.querySelectorAll('.sap-board .sap-task-pick').forEach(function (c) { c.checked = ev.target.checked; });
			count();
		});
		document.addEventListener('change', function (ev) { if (ev.target.classList.contains('sap-task-pick')) { count(); } });
		document.addEventListener('click', function (ev) { if (ev.target.classList.contains('sap-task-pick')) { ev.stopPropagation(); } }, true);
		bulk.querySelector('[data-sap-bulk-go]').addEventListener('click', function () {
			var ids = picks().filter(function (c) { return c.checked; }).map(function (c) { return c.value; });
			var v = bulk.querySelector('[data-sap-bulk-do]').value;
			if (!ids.length || !v) { toast('کارها و اقدام را انتخاب کنید', true); return; }
			var parts = v.split(':');
			if (parts[0] === 'delete' && !window.confirm(ids.length.toLocaleString('fa-IR') + ' کار حذف شود؟')) { return; }
			post('tasks/bulk', { ids: ids, do: parts[0], value: parts[1] || '' }).then(function (res) {
				toast(res.msg);
				setTimeout(function () { location.reload(); }, 600);
			}).catch(function (e) { toast(e.message, true); });
		});
	}

	/* ---- Content ideas & calendar ---- */
	function busy(btn, text) { btn.disabled = true; btn.classList.add('is-loading'); if (text) { btn.dataset.label = btn.innerHTML; btn.textContent = text; } }
	function idle(btn) { btn.disabled = false; btn.classList.remove('is-loading'); if (btn.dataset.label) { btn.innerHTML = btn.dataset.label; } }
	document.addEventListener('click', function (ev) {
		var gen = ev.target.closest('[data-sap-ideas-gen]');
		var fill = ev.target.closest('[data-sap-cal-fill]');
		var sheet = ev.target.closest('[data-sap-cal-sheet]');
		var create = ev.target.closest('[data-sap-sheet-create]');
		var act = ev.target.closest('[data-sap-idea-do]');
		if (gen) {
			busy(gen, 'هوش مصنوعی در حال بررسی داده‌ها… (۳۰ تا ۹۰ ثانیه)');
			var n = document.querySelector('[data-sap-ideas-count]');
			post('ideas/' + gen.getAttribute('data-sap-ideas-gen') + '/generate', { count: n ? n.value : 10, source: gen.getAttribute('data-source') || 'all' }).then(function (res) {
				toast(res.msg); setTimeout(function () { location.reload(); }, 900);
			}).catch(function (e) { toast(e.message, true); idle(gen); });
		} else if (fill) {
			var t = document.querySelector('[data-sap-cal-target]');
			busy(fill, 'در حال ساخت ایده‌ها و تکمیل ماه…');
			post('ideas/' + fill.getAttribute('data-sap-cal-fill') + '/generate', { period: fill.getAttribute('data-period'), target: t ? t.value : 8 }).then(function (res) {
				toast(res.msg); setTimeout(function () { location.reload(); }, 900);
			}).catch(function (e) { toast(e.message, true); idle(fill); });
		} else if (sheet) {
			busy(sheet, 'در حال نوشتن در شیت…');
			post('calendar/' + sheet.getAttribute('data-sap-cal-sheet') + '/sheet').then(function (res) { toast(res.msg); idle(sheet); })
				.catch(function (e) { toast(e.message, true); idle(sheet); });
		} else if (create) {
			var existing = create.hasAttribute('data-existing') ? (document.querySelector('[data-sap-sheet-existing]') || {}).value : '';
			if (create.hasAttribute('data-existing') && !existing) { toast('لینک گوگل شیت را وارد کنید', true); return; }
			if (!window.confirm(existing ? 'تب‌های Blog، B keyword، کلاسترینگ، نقشه کلمات و لاگ تغییرات به این شیت اضافه و پر شوند؟' : 'گوگل شیت پروژه در حساب گوگل متصل ساخته و به پروژه وصل شود؟')) { return; }
			busy(create, 'در حال ساخت و پر کردن شیت…');
			post('calendar/' + create.getAttribute('data-sap-sheet-create') + '/sheet', { create: 1, existing: existing }).then(function (res) {
				toast(res.msg);
				if (res.url) { window.open(res.url, '_blank'); }
				setTimeout(function () { location.reload(); }, 1200);
			}).catch(function (e) { toast(e.message, true); idle(create); });
		} else if (act) {
			var box = act.closest('[data-sap-idea]');
			var id = box.getAttribute('data-sap-idea');
			var doing = act.getAttribute('data-sap-idea-do');
			var data = { do: doing };
			if (doing === 'schedule') { var m = box.querySelector('[data-sap-idea-month]'); data.period = m ? m.value : ''; }
			if (doing === 'move') { data.dir = act.getAttribute('data-dir'); }
			if (doing === 'published') { var u = window.prompt('لینک مقاله منتشرشده:'); if (u === null) { return; } data.url = u; }
			if (doing === 'delete' && !window.confirm('این ایده کامل حذف شود؟')) { return; }
			act.disabled = true;
			post('idea/' + id, data).then(function (res) {
				toast(res.msg);
				if (['schedule', 'approve', 'reject', 'delete'].indexOf(doing) !== -1 && box.classList.contains('sap-idea')) { fadeOut(box); return; }
				setTimeout(function () { location.reload(); }, 500);
			}).catch(function (e) { toast(e.message, true); act.disabled = false; });
		}
	});
	document.addEventListener('submit', function (ev) {
		var f = ev.target.closest('[data-sap-idea-edit]');
		if (!f) { return; }
		ev.preventDefault();
		var data = { do: 'edit' };
		new FormData(f).forEach(function (v, k) { data[k] = v; });
		post('idea/' + f.closest('[data-sap-idea]').getAttribute('data-sap-idea'), data).then(function (res) { toast(res.msg); setTimeout(function () { location.reload(); }, 500); })
			.catch(function (e) { toast(e.message, true); });
	});

	/* ---- Keyword cloud filter ---- */
	document.querySelectorAll('[data-sap-cloud-kind] a').forEach(function (a) {
		a.addEventListener('click', function (ev) {
			ev.preventDefault();
			var kind = a.getAttribute('data-kind');
			a.parentNode.querySelectorAll('a').forEach(function (x) { x.classList.toggle('is-active', x === a); });
			a.closest('[data-sap-cloud]').querySelectorAll('.sap-cloud-w').forEach(function (w) { w.classList.toggle('is-hidden', kind !== 'all' && w.getAttribute('data-kind') !== kind); });
		});
	});

	/* ---- Client site: test connection, revision draft / publish / rollback ---- */
	document.addEventListener('click', function (ev) {
		var test = ev.target.closest('[data-sap-site-test]');
		var act = ev.target.closest('[data-sap-site-do]');
		if (test) {
			var st = document.querySelector('[data-sap-site-status]');
			busy(test, 'در حال تست…');
			post('site/' + test.getAttribute('data-sap-site-test') + '/test').then(function (res) { st.textContent = res.msg; st.className = 'sap-ok'; })
				.catch(function (e) { st.textContent = e.message; st.className = 'sap-bad'; }).then(function () { idle(test); });
		} else if (act) {
			var box = act.closest('[data-sap-rev-site]');
			var doing = act.getAttribute('data-sap-site-do');
			var msgs = { publish: 'تغییرات روی سایت کارفرما منتشر شود؟', rollback: 'محتوا به نسخه قبل از انتشار برگردد؟', discard: 'پیش‌نویس روی سایت حذف شود؟' };
			if (msgs[doing] && !window.confirm(msgs[doing])) { return; }
			var seo = box.querySelector('[data-sap-site-seo]');
			busy(act, 'در حال ارتباط با سایت…');
			post('revision/' + box.getAttribute('data-sap-rev-site') + '/site', { do: doing, extra: { seo: seo && seo.checked ? 1 : 0 } }).then(function (res) {
				toast(res.msg);
				if (res.preview_url) { window.open(res.preview_url, '_blank'); }
				setTimeout(function () { location.reload(); }, 900);
			}).catch(function (e) { toast(e.message, true); idle(act); });
		}
	});

	/* ---- Network test (settings) ---- */
	document.addEventListener('click', function (ev) {
		var b = ev.target.closest('[data-sap-net-test]');
		if (!b) { return; }
		var out = document.querySelector('[data-sap-net-result]');
		busy(b);
		post('net/test', { url: b.getAttribute('data-sap-net-test') }).then(function (res) {
			out.textContent = b.textContent.replace('تست اتصال ', '') + ': ' + res.msg; out.className = res.ok ? 'sap-ok' : 'sap-bad';
		}).catch(function (e) { out.textContent = e.message; out.className = 'sap-bad'; }).then(function () { idle(b); });
	});

	/* ---- Monthly repeating tasks ---- */
	document.addEventListener('click', function (ev) {
		var rp = ev.target.closest('[data-sap-task-repeat]');
		if (rp) {
			ev.preventDefault();
			ev.stopPropagation();
			post('task/' + rp.getAttribute('data-sap-task-repeat') + '/repeat').then(function (res) { toast(res.msg); rp.classList.toggle('is-on', !!res.on); }).catch(function (e) { toast(e.message, true); });
		}
		var pr = ev.target.closest('[data-sap-plan-recurring]');
		if (pr) {
			busy(pr, '…');
			post('plan/' + pr.getAttribute('data-sap-plan-recurring') + '/recurring', { period: pr.getAttribute('data-period') }).then(function (res) { toast(res.msg); setTimeout(function () { location.reload(); }, 800); }).catch(function (e) { toast(e.message, true); idle(pr); });
		}
	}, true);

	/* ---- Custom tasks from a brief; calendar article from your keyword ---- */
	document.addEventListener('submit', function (ev) {
		var f = ev.target;
		if (f.matches('[data-sap-custom-form]')) {
			ev.preventDefault();
			var box = f.closest('[data-sap-custom]');
			var out = box.querySelector('[data-sap-custom-out]');
			var b = f.querySelector('[type=submit]');
			busy(b, 'در حال تحلیل و ساخت کارها… (۲۰ تا ۶۰ ثانیه)');
			post('plan/' + box.getAttribute('data-sap-custom') + '/custom', { brief: f.brief.value, focus_id: f.focus_id.value }).then(function (res) {
				idle(b);
				out.innerHTML = res.html;
			}).catch(function (e) { toast(e.message, true); idle(b); });
		}
		if (f.matches('[data-sap-kwidea]')) {
			ev.preventDefault();
			var bt = f.querySelector('[type=submit]');
			busy(bt, 'در حال ساخت بریف… (۱۵ تا ۴۰ ثانیه)');
			post('ideas/' + f.getAttribute('data-sap-kwidea') + '/keyword', { keyword: f.keyword.value, secondary: f.secondary.value, notes: f.notes.value, period: f.getAttribute('data-period'), as_idea: f.hasAttribute('data-as-idea') ? 1 : 0 }).then(function (res) {
				toast(res.msg, /هشدار/.test(res.msg || ''));
				setTimeout(function () { location.reload(); }, 2200);
			}).catch(function (e) { toast(e.message, true); idle(bt); });
		}
	});
	document.addEventListener('click', function (ev) {
		var c = ev.target.closest('[data-sap-custom-commit]');
		if (!c) { return; }
		var box = c.closest('[data-sap-custom]');
		var picked = Array.prototype.map.call(box.querySelectorAll('[data-sap-custom-pick]:checked'), function (x) { return x.value; });
		if (!picked.length) { toast('حداقل یک کار را انتخاب کنید.', true); return; }
		busy(c, '…');
		post('plan/' + box.getAttribute('data-sap-custom') + '/custom', { do: 'commit', picked: picked, period: box.getAttribute('data-period') }).then(function (res) {
			toast(res.msg);
			setTimeout(function () { location.reload(); }, 900);
		}).catch(function (e) { toast(e.message, true); idle(c); });
	});

	/* ---- Screaming Frog wizard: steps, scope, connection test (polls the agent's ping) ---- */
	(function () {
		var box = document.querySelector('[data-sap-sfw]');
		if (!box) { return; }
		var pid = box.getAttribute('data-sap-sfw');
		var result = box.querySelector('[data-sap-sf-result]');
		var reload = function (msg) { if (msg) { toast(msg); } setTimeout(function () { location.reload(); }, 700); };
		box.addEventListener('click', function (ev) {
			var head = ev.target.closest('.sap-sfw-steps > li.is-done .sap-sfw-body > b');
			if (head) { head.closest('li').classList.toggle('is-edit'); }
			var cfg = ev.target.closest('[data-sap-sf-config]');
			if (cfg) {
				var d = {}; d[cfg.getAttribute('data-sap-sf-config')] = 1;
				busy(cfg, '…');
				post('crawl/' + pid + '/config', d).then(function (r) { reload(r.msg); }).catch(function (e) { toast(e.message, true); idle(cfg); });
			}
			var chk = ev.target.closest('[data-sap-sf-check]');
			if (chk) {
				busy(chk, 'در انتظار پیام ایجنت…');
				var started = Date.now(), before = null;
				var tick = function () {
					api('crawl/' + pid + '/status').then(function (r) {
						var at = r.ping ? r.ping.at : '';
						if (before === null) { before = at; }
						if (r.ping && (at !== before || (Date.now() - started < 1500 && r.ping.sf_found))) {
							idle(chk);
							result.innerHTML = '';
							var sp = document.createElement('span');
							sp.className = r.ping.sf_found ? 'sap-ok' : 'sap-bad';
							sp.textContent = r.ping.sf_found ? '✓ اتصال برقرار است و Screaming Frog پیدا شد (' + r.ping.os + ' · ' + r.ping.host + ').' : 'ایجنت به سکان وصل شد ولی Screaming Frog را پیدا نکرد؛ برنامه را نصب کنید یا مسیرش را با -SpiderPath بدهید.';
							result.appendChild(sp);
							if (r.ping.sf_found) { reload('اتصال تأیید شد؛ مرحله بعد.'); }
							return;
						}
						if (Date.now() - started > 180000) {
							idle(chk);
							result.innerHTML = '<span class="sap-bad">پیامی نرسید. دستور تست را اجرا کرده‌اید؟ اگر خطای اتصال داد، فایروال/پروکسی کامپیوتر یا آدرس سایت سکان را بررسی کنید.</span>';
							return;
						}
						result.innerHTML = '<span class="sap-muted">در انتظار اجرای دستور تست روی کامپیوتر شما… (' + Math.round((Date.now() - started) / 1000) + ' ثانیه)</span>';
						setTimeout(tick, 4000);
					}).catch(function (e) { idle(chk); toast(e.message, true); });
				};
				tick();
			}
		});
		box.addEventListener('submit', function (ev) {
			var f = ev.target;
			if (f.matches('[data-sap-sf-scope]')) {
				ev.preventDefault();
				var b = f.querySelector('[type=submit]');
				busy(b, '…');
				post('crawl/' + pid + '/config', { mode: f.mode.value, limit: f.limit.value }).then(function (r) { reload(r.msg); }).catch(function (e) { toast(e.message, true); idle(b); });
			}
			if (f.matches('[data-sap-sf-download]')) {
				toast('فایل ایجنت دانلود می‌شود؛ مرحله بعد: تست اتصال.');
				setTimeout(function () { location.reload(); }, 2500);
			}
		});
	}());

	/* ---- Pillars: content audit, content updates, clustering sheet, competitors, off-page data ---- */
	(function () {
		var done = function (res) { toast(res.msg || 'انجام شد'); setTimeout(function () { location.reload(); }, 900); };
		var drawer = document.querySelector('[data-sap-audit-drawer]');
		var auditTouched = false;
		var openAudit = function (html) {
			if (!drawer) { return; }
			drawer.querySelector('[data-sap-audit-body]').innerHTML = html;
			drawer.hidden = false;
			document.body.classList.add('sap-sheet-open');
		};
		var closeAudit = function () {
			if (!drawer) { return; }
			drawer.hidden = true;
			document.body.classList.remove('sap-sheet-open');
			if (auditTouched) { location.reload(); }
		};
		document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && drawer && !drawer.hidden) { closeAudit(); } });
		var picked = function () { return Array.prototype.map.call(document.querySelectorAll('[data-sap-audit-pick]:checked'), function (c) { return c.value; }); };
		document.addEventListener('change', function (ev) {
			if (ev.target.matches('[data-sap-audit-all]')) {
				document.querySelectorAll('[data-sap-audit-pick]').forEach(function (c) { c.checked = ev.target.checked; });
			}
		});
		document.addEventListener('click', function (ev) {
			var one = ev.target.closest('[data-sap-audit-one]');
			var add = ev.target.closest('[data-sap-update-add]');
			var bulk = ev.target.closest('[data-sap-update-bulk]');
			var udo = ev.target.closest('[data-sap-update-do]');
			var cl = ev.target.closest('[data-sap-cluster-sheet]');
			var rm = ev.target.closest('[data-sap-comp-remove]');
			var oc = ev.target.closest('[data-sap-offpage-collect]');
			if (one) {
				var oneUrl = one.getAttribute('data-sap-audit-one');
				busy(one, '…');
				openAudit('<div class="sap-ar-loading"><span class="sap-spin"></span><b>در حال تحلیل هوشمند صفحه…</b><p class="sap-muted">محتوا و داده وردپرس صفحه خوانده می‌شود، با کلمات و کوئری‌های سرچ کنسول سنجیده و از دید Focus و فروش تحلیل می‌شود (۲۰ تا ۶۰ ثانیه).</p><div class="sap-progress"><i class="is-indeterminate"></i></div></div>');
				post('audit/' + one.getAttribute('data-project') + '/' + one.getAttribute('data-group'), { url: oneUrl }).then(function (res) {
					idle(one);
					if (res.html) { openAudit(res.html); auditTouched = true; } else { closeAudit(); }
					toast(res.msg || 'تحلیل انجام شد');
				}).catch(function (e) { toast(e.message, true); idle(one); closeAudit(); });
			}
			var view = ev.target.closest('[data-sap-audit-view]');
			if (view) {
				ev.preventDefault();
				openAudit('<div class="sap-ar-loading"><span class="sap-spin"></span><b>در حال باز کردن…</b></div>');
				api('audit/' + view.getAttribute('data-project') + '/view?url=' + encodeURIComponent(view.getAttribute('data-sap-audit-view'))).then(function (res) { openAudit(res.html); }).catch(function (e) { toast(e.message, true); closeAudit(); });
			}
			if (ev.target.closest('[data-sap-audit-close]')) { closeAudit(); }
			var pk = ev.target.closest('[data-sap-audit-picked]');
			if (pk) {
				var urlsP = picked();
				if (!urlsP.length) { toast('اول صفحه‌ها را تیک بزنید.', true); return; }
				if (urlsP.length > 30) { toast('حداکثر ۳۰ صفحه در هر بار؛ ۳۰ صفحه اول تحلیل می‌شود.'); }
				busy(pk, '…');
				post('audit/' + pk.getAttribute('data-sap-audit-picked') + '/' + pk.getAttribute('data-group'), { urls: urlsP }).then(function () {
					idle(pk);
					var runner = document.createElement('button');
					runner.type = 'button';
					runner.className = 'sap-btn is-small is-primary';
					runner.setAttribute('data-sap-step', 'audit_' + pk.getAttribute('data-group'));
					runner.setAttribute('data-project', pk.getAttribute('data-sap-audit-picked'));
					runner.setAttribute('data-force', '');
					runner.textContent = 'در حال تحلیل ' + urlsP.length + ' صفحه…';
					pk.parentNode.insertBefore(runner, pk.nextSibling);
					pk.hidden = true;
					runner.click();
				}).catch(function (e) { toast(e.message, true); idle(pk); });
			}
			var cp = ev.target.closest('[data-sap-audit-body] [data-sap-copy]');
			if (cp && navigator.clipboard) {
				navigator.clipboard.writeText(cp.textContent.trim()).then(function () { cp.classList.add('is-copied'); toast('کپی شد'); setTimeout(function () { cp.classList.remove('is-copied'); }, 900); });
			}
			if (add) {
				busy(add, '…');
				post('updates/' + add.getAttribute('data-project'), { url: add.getAttribute('data-sap-update-add'), source: 'audit', force: add.hasAttribute('data-force') }).then(function (res) { toast(res.msg); add.textContent = '✓ در تقویم'; }).catch(function (e) { toast(e.message, true); idle(add); });
			}
			if (bulk) {
				var urls = picked();
				if (!urls.length) { toast('اول صفحه‌ها را تیک بزنید.', true); return; }
				var per = document.querySelector('[data-sap-update-period]');
				busy(bulk, '…');
				post('updates/' + bulk.getAttribute('data-sap-update-bulk'), { urls: urls, period: per ? per.value : '', source: 'audit' }).then(function (res) { toast(res.msg); idle(bulk); }).catch(function (e) { toast(e.message, true); idle(bulk); });
			}
			if (udo) {
				var what = udo.getAttribute('data-sap-update-do');
				if (what === 'delete' && !window.confirm('این صفحه از آپدیت‌های این ماه حذف شود؟')) { return; }
				busy(udo, what === 'brief' ? 'در حال نوشتن بریف… (۲۰ تا ۶۰ ثانیه)' : '…');
				post('update/' + udo.getAttribute('data-id'), { do: what, status: udo.getAttribute('data-status') || '' }).then(done).catch(function (e) { toast(e.message, true); idle(udo); });
			}
			if (cl) {
				var go = function (over) {
					busy(cl, 'در حال نوشتن در شیت…');
					post('cluster/' + cl.getAttribute('data-sap-cluster-sheet') + '/sheet', { overwrite: over ? 1 : 0 }).then(function (res) { toast(res.msg); idle(cl); }).catch(function (e) {
						idle(cl);
						if (e.status === 409 && window.confirm(e.message + '\n\nجایگزین شود؟')) { go(true); } else { toast(e.message, true); }
					});
				};
				go(false);
			}
			if (rm) {
				if (!window.confirm('رقیب ' + rm.getAttribute('data-sap-comp-remove') + ' حذف شود؟')) { return; }
				post('competitors/' + rm.getAttribute('data-project'), { do: 'remove', domain: rm.getAttribute('data-sap-comp-remove') }).then(done).catch(function (e) { toast(e.message, true); });
			}
			if (oc) {
				if (!window.confirm('این درخواست از سهمیه روزانه سئو سیگنال مصرف می‌کند. ادامه؟')) { return; }
				busy(oc, 'در حال دریافت از سئو سیگنال…');
				post('offpage/' + oc.getAttribute('data-project') + '/collect', { what: oc.getAttribute('data-sap-offpage-collect') }).then(done).catch(function (e) { toast(e.message, true); idle(oc); });
			}
		});
		document.addEventListener('submit', function (ev) {
			var f = ev.target;
			if (f.matches('[data-sap-update-form]')) {
				ev.preventDefault();
				var b = f.querySelector('[type=submit]');
				busy(b, '…');
				post('updates/' + f.getAttribute('data-sap-update-form'), { url: f.url.value, reason: f.reason.value, period: f.getAttribute('data-period'), source: 'manual' }).then(done).catch(function (e) { toast(e.message, true); idle(b); });
			}
			if (f.matches('[data-sap-comp-add]')) {
				ev.preventDefault();
				var bb = f.querySelector('[type=submit]');
				busy(bb, '…');
				post('competitors/' + f.getAttribute('data-sap-comp-add'), { do: 'add', domain: f.domain.value }).then(done).catch(function (e) { toast(e.message, true); idle(bb); });
			}
		});
	}());

	/* ---- AI cost profiles (settings) ---- */
	document.querySelectorAll('[data-sap-ai-profile]').forEach(function (b) {
		b.addEventListener('click', function () {
			var m = JSON.parse(b.getAttribute('data-sap-ai-profile'));
			Object.keys(m).forEach(function (k) { var f = document.querySelector('input[name=' + k + ']'); if (f) { f.value = m[k]; } });
			document.querySelectorAll('[data-sap-ai-profile]').forEach(function (x) { x.classList.toggle('is-on', x === b); });
			toast('مدل‌ها پر شدند؛ «ذخیره تنظیمات» را بزنید.');
		});
	});

	/* ---- AI gateway test (settings) ---- */
	var aiTest = document.querySelector('[data-sap-ai-test]');
	if (aiTest) {
		aiTest.addEventListener('click', function () {
			var out = document.querySelector('[data-sap-ai-test-out]');
			busy(aiTest, 'در حال تست…');
			post('ai/test').then(function (j) {
				out.hidden = false;
				out.innerHTML = '<ol class="sap-ss-steps">' + j.steps.map(function (s) {
					return '<li class="' + (s.ok ? 'is-done' : 'is-todo is-bad') + '"><i>' + (s.ok ? '✓' : '!') + '</i><div><b dir="auto">' + esc(s.name) + '</b><p class="sap-small">' + esc(s.msg) + '</p></div></li>';
				}).join('') + '</ol>' + (j.models && j.models.length ? '<details class="sap-small"><summary>مدل‌های حساب شما (' + j.models.length.toLocaleString('fa-IR') + ') — روی هر کدام بزنید تا در «مدل تحلیل پروژه» قرار بگیرد</summary><div class="sap-kw-chips" dir="ltr">' + j.models.map(function (m) { return '<button type="button" class="sap-chip" data-sap-ai-pick="' + esc(m) + '">' + esc(m) + '</button>'; }).join('') + '</div></details>' : '');
				toast(j.ok ? 'کلید و مدل‌ها سالم‌اند.' : 'مشکل پیدا شد؛ جزئیات زیر دکمه.', !j.ok);
			}).catch(function (e) { toast(e.message, true); }).then(function () { idle(aiTest); });
		});
		document.addEventListener('click', function (ev) {
			var pick = ev.target.closest('[data-sap-ai-pick]');
			if (!pick) { return; }
			var f = document.querySelector('input[name=ai_model]');
			f.value = pick.getAttribute('data-sap-ai-pick'); f.focus();
			toast('مدل در فیلد قرار گرفت؛ تنظیمات را ذخیره کنید.');
		});
	}

	/* ---- SEO Signal tab ---- */
	var ssProject = document.querySelector('[data-sap-ss-project]');
	if (ssProject) {
		var pid = ssProject.value, box = document.querySelector('[data-sap-ss-results]'), last = null, rows = [], lastMeta = {};
		var titles = { research: 'تحقیق کلمه', bulk: 'حجم دسته‌ای', analyzer: 'آنالیز کلمات سایت', compare: 'مقایسه سایت', rp_suggest: 'پیشنهاد رسانه رپورتاژ', rp_check: 'جزئیات رسانه', rp_seller: 'آنالیز فروشنده رپورتاژ', rp_buyer: 'آنالیز خریدار رپورتاژ', rt_status: 'وضعیت تغییر رتبه‌ها', rt_history: 'تاریخچه رتبه کلمات', rt_projects: 'پروژه‌های ردیاب رتبه' };
		var labels = { Domain: 'دامنه', Score: 'امتیاز', Count: 'تعداد', RankAvg: 'میانگین رتبه', Price: 'قیمت (تومان)', Ranks: 'رتبه‌ها', FromUrl: 'صفحه مبدأ', AnchorText: 'انکر', ToUrl: 'مقصد', ToHost: 'دامنه مقصد', Follow: 'فالو', NoFollow: 'نوفالو', All: 'همه', Url: 'آدرس', InLinkCount: 'لینک ورودی', OutDomainCount: 'دامنه خروجی', OutLinkCount: 'لینک خروجی', PublishDate: 'تاریخ انتشار', Title: 'عنوان', FromHost: 'رسانه', Keyword: 'کلمه', Rank: 'رتبه', Word: 'کلمه', SearchVolume: 'حجم', Page: 'صفحه', Anchor: 'انکر', Host: 'دامنه' };
		var fa = function (v) { return (v === null || v === undefined || v === '') ? '—' : (typeof v === 'number' ? v.toLocaleString('fa-IR') : (typeof v === 'boolean' ? (v ? '✓' : '—') : esc(String(v)))); };
		var cell = function (v) {
			if (Array.isArray(v)) { return v.map(function (x) { return typeof x === 'object' ? esc((x.Keyword || x.keyword || '') + (x.Rank ? ' (' + x.Rank + ')' : '')) : esc(String(x)); }).join('، '); }
			if (v && typeof v === 'object') { return esc(JSON.stringify(v)); }
			if (typeof v === 'string' && /^https?:\/\//.test(v)) { return '<a href="' + esc(v) + '" target="_blank" rel="noopener" dir="ltr">' + esc(v.replace(/^https?:\/\//, '').slice(0, 60)) + '</a>'; }
			return fa(v);
		};
		var spark = function (data, lbls) {
			if (!data || data.length < 2) { return ''; }
			var max = Math.max.apply(null, data) || 1, w = 220, h = 46, step = w / (data.length - 1);
			var pts = data.map(function (v, i) { return (w - i * step).toFixed(1) + ',' + (h - 4 - (v / max) * (h - 10)).toFixed(1); }).join(' ');
			return '<svg class="sap-spark" viewBox="0 0 ' + w + ' ' + h + '" width="' + w + '" height="' + h + '"><polyline points="' + pts + '" fill="none" stroke="#2563EB" stroke-width="2"/></svg><small class="sap-muted">' + esc((lbls || [])[0] || '') + ' ← ' + esc((lbls || [])[data.length - 1] || '') + '</small>';
		};
		var extra = function (tool, m) {
			var h = '';
			if (tool === 'research' && m) {
				h += '<div class="sap-ss-kpis"><div><span>حجم «' + esc(m.keyword || '') + '»</span><b>' + fa(m.volume) + '</b></div><div><span>حجم کل خوشه</span><b>' + fa(m.all) + '</b></div><div><span>تغییر</span><b class="' + (m.change > 0 ? 'sap-ok' : (m.change < 0 ? 'sap-bad' : '')) + '">' + (m.change === null || m.change === undefined ? '—' : (m.change > 0 ? '+' : '') + Number(m.change).toLocaleString('fa-IR') + '٪') + '</b></div><div class="is-chart"><span>روند ماهانه</span>' + spark(m.chart && m.chart.data, m.chart && m.chart.labels) + '</div></div>';
			}
			if (m && m.ctr && m.ctr.length) {
				h += '<p class="sap-label">سهم کلیک دامنه‌ها</p><div class="sap-kw-chips">' + m.ctr.map(function (c) { return '<span>' + esc(c[0]) + '</span>'; }).join('') + '</div>';
			}
			if (tool === 'analyzer' && m) {
				if (m.pages && m.pages.length) {
					h += '<p class="sap-label">صفحات برتر ' + esc(m.domain || '') + '</p><div class="sap-table-wrap"><table class="sap-table is-compact"><thead><tr><th>صفحه</th><th>میانگین رتبه</th><th>تعداد کلمه</th></tr></thead><tbody>' + m.pages.slice(0, 15).map(function (p) { return '<tr><td dir="ltr">' + esc(p.page) + '</td><td>' + fa(p.avg) + '</td><td>' + fa(p.count) + '</td></tr>'; }).join('') + '</tbody></table></div>';
				}
				if (m.related && m.related.length) {
					h += '<p class="sap-label">سایت‌های مرتبط (برای مقایسه کلیک کنید)</p><div class="sap-kw-chips">' + m.related.map(function (d) { return '<button type="button" class="sap-chip" data-sap-ss-compare="' + esc(d) + '">' + esc(d) + '</button>'; }).join('') + '</div>';
				}
			}
			if (tool === 'rt_status' && m) {
				var dist = function (o) { return Object.keys(o || {}).map(function (k) { return '<span>' + esc(k) + ': <b>' + fa(o[k]) + '</b></span>'; }).join(''); };
				h += '<div class="sap-kw-chips">' + dist(m.changes) + '</div><div class="sap-kw-chips">' + dist(m.distribution) + '</div>';
			}
			return h;
		};
		var render = function (res) {
			rows = res.rows || []; lastMeta = res.meta || {};
			var tool = last.tool, head = '', body = '';
			box.hidden = false;
			box.querySelector('[data-sap-ss-title]').textContent = titles[tool] + ' — ' + rows.length.toLocaleString('fa-IR') + ' ردیف';
			box.querySelector('[data-sap-ss-meta]').textContent = (res.cached ? 'از کش (بدون مصرف سهمیه) · ' : 'دریافت تازه · ') + (res.left !== undefined ? 'باقی‌مانده امروز: ' + res.left.toLocaleString('fa-IR') : '');
			box.querySelector('[data-sap-ss-extra]').innerHTML = extra(tool, lastMeta);
			box.querySelector('.sap-ss-use').hidden = ['research', 'bulk', 'analyzer', 'compare'].indexOf(tool) === -1;
			if (tool === 'research' || tool === 'bulk' || tool === 'analyzer') {
				head = '<tr><th></th><th>کلمه</th><th>حجم جستجو</th><th>رقابت</th>' + (tool === 'analyzer' ? '<th>صفحه</th>' : '') + '</tr>';
				rows.forEach(function (r, i) { body += '<tr><td><input type="checkbox" data-i="' + i + '"></td><td>' + esc(r.word) + '</td><td>' + fa(r.volume) + '</td><td>' + esc(r.competition || '') + '</td>' + (tool === 'analyzer' ? '<td dir="ltr" class="sap-small">' + esc(r.page || '') + '</td>' : '') + '</tr>'; });
			} else if (tool === 'compare') {
				head = '<tr><th></th><th>کلمه</th><th>رتبه ما</th><th>رتبه رقیب</th><th>فاصله</th><th>حجم</th></tr>';
				rows.forEach(function (r, i) { body += '<tr><td><input type="checkbox" data-i="' + i + '"></td><td>' + esc(r.word) + '</td><td>' + fa(r.rank1 || '') + '</td><td>' + fa(r.rank2 || '') + '</td><td>' + fa(r.diff || '') + '</td><td>' + fa(r.volume) + '</td></tr>'; });
			} else if (tool === 'rt_status') {
				head = '<tr><th>کلمه</th><th>رتبه</th><th>تغییر</th><th>بهترین</th><th>میانگین</th><th>حجم</th><th>صفحه</th></tr>';
				rows.sort(function (a, b) { return b.rank_change - a.rank_change; });
				rows.forEach(function (r) {
					var d = r.rank_change; // positive = rank number grew = dropped.
					body += '<tr><td>' + esc(r.keyword) + '</td><td>' + fa(r.rank || '') + '</td><td class="' + (d > 0 ? 'sap-bad' : (d < 0 ? 'sap-ok' : '')) + '">' + (d > 0 ? '▼ ' : (d < 0 ? '▲ ' : '')) + fa(Math.abs(d) || '') + '</td><td>' + fa(r.best_rank || '') + '</td><td>' + fa(r.avg_rank || '') + '</td><td>' + fa(r.volume) + '</td><td dir="ltr" class="sap-small">' + esc((r.target_url || '').replace(/^https?:\/\/[^/]+/, '')) + '</td></tr>';
				});
			} else if (tool === 'rt_history') {
				rows.sort(function (a, b) { return (b.start_rank - b.end_rank) - (a.start_rank - a.end_rank); });
				head = '<tr><th>کلمه</th><th>رتبه اول دوره</th><th>رتبه آخر</th><th>تغییر</th><th>بهترین</th><th>حجم</th><th>صفحه</th></tr>';
				rows.forEach(function (r) {
					var d = r.start_rank && r.end_rank ? r.start_rank - r.end_rank : 0;
					body += '<tr><td>' + esc(r.keyword) + '</td><td>' + fa(r.start_rank || '') + '</td><td>' + fa(r.end_rank || '') + '</td><td class="' + (d > 0 ? 'sap-ok' : (d < 0 ? 'sap-bad' : '')) + '">' + (d > 0 ? '▲ ' : (d < 0 ? '▼ ' : '')) + fa(Math.abs(d) || '') + '</td><td>' + fa(r.best_rank || '') + '</td><td>' + fa(r.volume) + '</td><td dir="ltr" class="sap-small">' + esc((r.target_url || '').replace(/^https?:\/\/[^/]+/, '')) + '</td></tr>';
				});
			} else if (tool === 'rt_projects') {
				head = '<tr><th>شناسه</th><th>نام</th><th>دامنه</th><th>کلمات</th><th>فعال</th></tr>';
				rows.forEach(function (r) { body += '<tr><td>' + fa(r.id) + '</td><td>' + esc(r.name) + '</td><td dir="ltr">' + esc(r.domain) + '</td><td>' + fa(r.keywords) + '</td><td>' + (r.active ? '✓' : '—') + '</td></tr>'; });
			} else {
				// Reportage tools: columns from the data itself.
				var keys = [];
				rows.slice(0, 20).forEach(function (r) { Object.keys(r).forEach(function (k) { if (keys.indexOf(k) === -1) { keys.push(k); } }); });
				head = '<tr>' + keys.map(function (k) { return '<th>' + esc(labels[k] || k) + '</th>'; }).join('') + (tool === 'rp_suggest' ? '<th></th>' : '') + '</tr>';
				rows.forEach(function (r) {
					body += '<tr>' + keys.map(function (k) { return '<td class="sap-small">' + cell(r[k]) + '</td>'; }).join('') + (tool === 'rp_suggest' ? '<td><button type="button" class="sap-btn is-small" data-sap-ss-check="' + esc(r.Domain || '') + '">جزئیات</button></td>' : '') + '</tr>';
				});
			}
			box.querySelector('[data-sap-ss-head]').innerHTML = head;
			box.querySelector('[data-sap-ss-body]').innerHTML = body || '<tr><td colspan="8" class="sap-muted">داده‌ای نبود.</td></tr>';
			box.scrollIntoView({ behavior: 'smooth', block: 'start' });
		};
		var run = function (tool, params, force, btn) {
			last = { tool: tool, params: params };
			if (btn) { busy(btn); }
			post('ss/' + pid + '/tool', { tool: tool, params: params, force: force ? 1 : 0 }).then(render).catch(function (e) {
				// Keep the error on screen (a toast disappears before it can be read).
				box.hidden = false;
				box.querySelector('[data-sap-ss-title]').textContent = titles[tool] + ' — ناموفق';
				box.querySelector('[data-sap-ss-meta]').textContent = '';
				box.querySelector('[data-sap-ss-extra]').innerHTML = '<div class="sap-alert is-bad"><div><b>سئو سیگنال جواب نداد</b><br>' + esc(e.message) + '<br><small>برای دیدن علت دقیق، «تست اتصال سئو سیگنال» را در بالای همین صفحه بزنید.</small></div></div>';
				box.querySelector('.sap-ss-use').hidden = true;
				box.querySelector('[data-sap-ss-head]').innerHTML = '';
				box.querySelector('[data-sap-ss-body]').innerHTML = '';
				box.scrollIntoView({ behavior: 'smooth', block: 'start' });
			}).then(function () { if (btn) { idle(btn); } });
		};
		var tst = document.querySelector('[data-sap-ss-test]');
		if (tst) {
			tst.addEventListener('click', function () {
				var out = document.querySelector('[data-sap-ss-test-out]');
				busy(tst, 'در حال تست…');
				post('ss/' + tst.getAttribute('data-sap-ss-test') + '/test').then(function (j) {
					out.hidden = false;
					out.innerHTML = '<ol class="sap-ss-steps">' + j.steps.map(function (s) {
						var cls = s.ok === true ? 'is-done' : (s.ok === false ? 'is-todo is-bad' : 'is-info');
						return '<li class="' + cls + '"><i>' + (s.ok === true ? '✓' : (s.ok === false ? '!' : 'i')) + '</i><div><b>' + esc(s.name) + '</b><p class="sap-small">' + esc(s.msg) + '</p></div></li>';
					}).join('') + '</ol>';
					toast(j.ok ? 'اتصال سئو سیگنال سالم است.' : 'اتصال مشکل دارد؛ جزئیات زیر دکمه.', !j.ok);
				}).catch(function (e) { toast(e.message, true); }).then(function () { idle(tst); });
			});
		}
		document.querySelectorAll('[data-sap-ss-form]').forEach(function (f) {
			f.addEventListener('submit', function (ev) {
				ev.preventDefault();
				var params = {}; new FormData(f).forEach(function (v, k) { params[k] = v; });
				var sub = ev.submitter;
				var tool = sub && sub.getAttribute('data-sap-ss-alt') ? sub.getAttribute('data-sap-ss-alt') : f.getAttribute('data-sap-ss-form');
				run(tool, params, false, sub || f.querySelector('[type=submit]'));
			});
		});
		document.addEventListener('click', function (ev) {
			var r = ev.target.closest('[data-sap-ss-run]');
			var adv = ev.target.closest('[data-sap-ss-advise]');
			var use = ev.target.closest('[data-sap-ss-use]');
			var chk = ev.target.closest('[data-sap-ss-check]');
			var cmp = ev.target.closest('[data-sap-ss-compare]');
			if (r) { var d = JSON.parse(r.getAttribute('data-sap-ss-run')); run(d.tool, d.params, false, r); }
			if (chk) { run('rp_check', { domain: chk.getAttribute('data-sap-ss-check'), keywords: (lastMeta.keywords || []).join('\n') }, false, chk); }
			if (cmp) { var cf = document.querySelector('form[data-sap-ss-form="compare"]'); cf.querySelector('[name=site2]').value = cmp.getAttribute('data-sap-ss-compare'); cf.scrollIntoView({ behavior: 'smooth', block: 'center' }); toast('دامنه در فرم «مقایسه دو سایت» قرار گرفت (۲ واحد)'); }
			if (ev.target.closest('[data-sap-ss-refresh]') && last) { if (window.confirm('درخواست تازه از سهمیه روزانه مصرف می‌کند. ادامه؟')) { run(last.tool, last.params, true, ev.target); } }
			var lnk = ev.target.closest('[data-sap-ss-link]');
			if (lnk) {
				busy(lnk, 'در حال جستجو در ردیاب…');
				post('ss/' + lnk.getAttribute('data-sap-ss-link') + '/link').then(function (j) { toast(j.msg); setTimeout(function () { location.reload(); }, 1600); }).catch(function (e) { toast(e.message, true); idle(lnk); });
			}
			var cpf = ev.target.closest('[data-sap-copy-from]');
			if (cpf) {
				var src = document.querySelector(cpf.getAttribute('data-sap-copy-from'));
				(navigator.clipboard ? navigator.clipboard.writeText(src.value) : Promise.reject()).then(function () { toast('کپی شد'); }).catch(function () { src.select(); document.execCommand('copy'); toast('کپی شد'); });
			}
			if (adv) {
				busy(adv, 'در حال بررسی داده‌ها…');
				post('ss/' + adv.getAttribute('data-sap-ss-advise') + '/advise').then(function () { location.reload(); }).catch(function (e) { toast(e.message, true); idle(adv); });
			}
			if (use) {
				var picked = Array.prototype.map.call(box.querySelectorAll('[data-i]:checked'), function (c) { return rows[+c.getAttribute('data-i')]; });
				var action = use.getAttribute('data-sap-ss-use');
				if (action === 'volumes' && !picked.length) { picked = rows; }
				var url = (box.querySelector('[data-sap-ss-page]') || {}).value || '';
				if (!picked.length) { toast('ردیف‌ها را انتخاب کنید', true); return; }
				if (action === 'secondary' && !url) { toast('صفحه را انتخاب کنید', true); return; }
				post('ss/' + pid + '/use', { action: action, items: picked, url: url }).then(function (res) { toast(res.msg); }).catch(function (e) { toast(e.message, true); });
			}
		});
		var all = box.querySelector('[data-sap-ss-all]');
		if (all) { all.addEventListener('change', function () { box.querySelectorAll('[data-i]').forEach(function (c) { c.checked = all.checked; }); }); }
	}

	/* ---- Site automation: preview → approve → apply (links, schema, alts, attributes) ---- */
	(function () {
		var modal = document.querySelector('[data-sap-auto-modal]');
		if (!modal) { return; }
		var body = modal.querySelector('[data-sap-auto-body]');
		var current = null; // {pid, kind, res}
		var open = function (html) { body.innerHTML = html; modal.hidden = false; document.body.classList.add('sap-modal-open'); };
		var close = function () { modal.hidden = true; document.body.classList.remove('sap-modal-open'); current = null; };
		var mark = function (s) { return esc(s).replace(/\[\[/g, '<mark>').replace(/\]\]/g, '</mark>'); };
		var where = { featured: 'تصویر شاخص', gallery: 'گالری', content: 'داخل متن' };
		var statusTxt = { 'new': ['جدید', 'is-good'], update: ['به‌روزرسانی', 'is-info'], exists: ['از قبل هست (افزونه دیگر)', 'is-soft'], invalid: ['ناقص', 'is-bad'] };
		var foot = function (label) {
			return '<div class="sap-auto-foot"><button type="button" class="sap-btn is-primary" data-sap-auto-apply>' + label + '</button><button type="button" class="sap-btn is-ghost" data-sap-auto-close>انصراف</button></div>';
		};
		var render = {
			link: function (r) {
				return '<h3 class="sap-modal-t">پیش‌نمایش درج لینک</h3>' +
					'<p class="sap-auto-route"><span>از <b>' + esc(r.source.title) + '</b></span><i>←</i><span>به <b>' + esc(r.target.title) + '</b></span></p>' +
					'<p class="sap-auto-note">' + esc(r.note) + '</p>' +
					'<div class="sap-auto-diff"><div class="is-before"><small>قبل</small><p>' + esc(r.before) + '</p></div><div class="is-after"><small>بعد (لینک: «' + esc(r.anchor) + '»)</small><p>' + mark(r.after) + '</p></div></div>' +
					(r.why ? '<p class="sap-small sap-muted">چرا این جمله: ' + esc(r.why) + '</p>' : '') + foot('تایید و درج روی سایت');
			},
			schema: function (r) {
				var h = '<h3 class="sap-modal-t">اسکیمای «' + esc(r.title) + '» <span class="sap-chip">' + esc(r.nature) + '</span></h3>';
				if (r.other && r.other.length) { h += '<p class="sap-auto-note">روی صفحه از قبل (افزونه‌های دیگر): ' + esc(r.other.join('، ')) + ' — این نوع‌ها تکراری اضافه نمی‌شوند.</p>'; }
				h += '<div class="sap-schema-list">';
				r.blocks.forEach(function (b) {
					var st = statusTxt[b.status] || [b.status, ''];
					var can = b.status === 'new' || b.status === 'update';
					h += '<div class="sap-schema-b ' + (can ? '' : 'is-off') + '"><label class="sap-schema-top">' + (can ? '<input type="checkbox" checked data-type="' + esc(b.type) + '">' : '') + '<b dir="ltr">' + esc(b.type) + '</b><span class="sap-chip ' + st[1] + '">' + st[0] + '</span></label>';
					if (b.why) { h += '<p class="sap-small">' + esc(b.why) + '</p>'; }
					b.errors.forEach(function (e) { h += '<p class="sap-schema-msg is-bad">✗ ' + esc(e) + '</p>'; });
					b.warnings.forEach(function (e) { h += '<p class="sap-schema-msg is-warn">! ' + esc(e) + '</p>'; });
					h += '<details><summary>JSON-LD</summary><pre dir="ltr">' + esc(JSON.stringify(b.json, null, 2)) + '</pre></details></div>';
				});
				h += '</div>';
				if (r.editor === 'elementor') { h += '<p class="sap-small sap-muted">صفحه المنتوری است؛ اسکیما در head چاپ می‌شود و به محتوای المنتور دست نمی‌زند.</p>'; }
				h += '<p class="sap-small"><a href="' + esc(r.test) + '" target="_blank" rel="noopener">بررسی صفحه در ابزار Rich Results گوگل ↗</a></p>';
				return h + (r.token ? foot('تایید و انتشار اسکیما') : '<p class="sap-muted">اسکیمای جدیدی برای افزودن نیست.</p>');
			},
			alt: function (r) {
				var h = '<h3 class="sap-modal-t">متن جایگزین تصاویر «' + esc(r.title) + '»</h3>';
				h += '<p class="sap-auto-note">' + (r.source === 'ai' ? 'نوشته‌شده با هوش مصنوعی از روی محتوای صفحه' : 'بر اساس قواعد (هوش مصنوعی در دسترس نبود)') + (r.keyword ? ' · کلمه کلیدی: «' + esc(r.keyword) + '»' : '') + ' — قبل از تایید می‌توانید هر متن را ویرایش کنید.</p><div class="sap-alt-list">';
				r.images.forEach(function (im) {
					h += '<div class="sap-alt-item ' + (im.change ? '' : 'is-keep') + '"><img src="' + esc(im.src) + '" alt="" loading="lazy"><div><p class="sap-small"><span class="sap-chip is-soft">' + (where[im.where] || im.where) + '</span> <bdi dir="ltr">' + esc(im.file) + '</bdi></p>' +
						'<p class="sap-small sap-muted">فعلی: ' + (im.old ? esc(im.old) : '<em>خالی</em>') + '</p>' +
						(im.change ? '<input type="text" maxlength="160" data-src="' + esc(im.src) + '" value="' + esc(im.new || '') + '"><small class="sap-alt-len"></small>' : '<p class="sap-small">alt فعلی مناسب است و تغییر نمی‌کند.</p>') + '</div></div>';
				});
				return h + '</div>' + (r.elementor ? '<p class="sap-small sap-muted">صفحه المنتوری است: alt در کتابخانه رسانه ثبت می‌شود (تصاویر المنتور از همان استفاده می‌کنند).</p>' : '') + foot('تایید و ثبت روی سایت');
			},
			attr: function (r) {
				var h = '<h3 class="sap-modal-t">ویژگی‌های «' + esc(r.title) + '»</h3><p class="sap-auto-note">' + (r.source === 'ai' ? 'استخراج‌شده از توضیحات با هوش مصنوعی' : 'مقادیری که عیناً در متن بود') + ' — مقادیر را با کلیک انتخاب یا حذف کنید. مقدار تازه فقط با تیک شما به ویژگی سراسری اضافه می‌شود.</p><div class="sap-attr-pick">';
				r.rows.forEach(function (row) {
					h += '<div class="sap-attr-p" data-name="' + esc(row.name) + '"><div class="sap-attr-p-head"><b>' + esc(row.name) + '</b>' + (row.current.length ? '<span class="sap-muted sap-small">فعلی: ' + esc(row.current.join('، ')) + '</span>' : '') + '</div><p>';
					row.allowed.forEach(function (v) { h += '<button type="button" class="sap-pick ' + (row.pick.indexOf(v) >= 0 ? 'is-on' : '') + '" data-v="' + esc(v) + '">' + esc(v) + '</button>'; });
					h += '</p>';
					row['new'].forEach(function (v) { h += '<label class="sap-check sap-attr-new"><input type="checkbox" data-new="' + esc(v) + '"> افزودن مقدار تازه «' + esc(v) + '»</label>'; });
					if (row.evidence) { h += '<small class="sap-muted">' + esc(row.evidence) + '</small>'; }
					h += '</div>';
				});
				return h + '</div>' + foot('تایید و ثبت روی محصول');
			}
		};
		var preview = function (pid, kind, data, btn) {
			if (btn) { btn.disabled = true; btn.classList.add('is-loading'); }
			return post('auto/' + pid + '/' + kind + '-preview', data).then(function (res) {
				current = { pid: pid, kind: kind, res: res };
				open(render[kind](res));
				body.querySelectorAll('.sap-alt-item input').forEach(function (i) { var f = function () { i.nextElementSibling.textContent = i.value.length + ' / ۱۲۵'; i.nextElementSibling.classList.toggle('is-bad', i.value.length > 125); }; i.addEventListener('input', f); f(); });
			}).catch(function (e) { toast(e.message, true); }).then(function () { if (btn) { btn.disabled = false; btn.classList.remove('is-loading'); } });
		};
		var applyData = function () {
			var d = { token: current.res.token };
			if (current.kind === 'alt') {
				d.alts = [];
				body.querySelectorAll('.sap-alt-item input[data-src]').forEach(function (i) { d.alts.push({ src: i.getAttribute('data-src'), alt: i.value.trim() }); });
			} else if (current.kind === 'schema') {
				d.types = [];
				body.querySelectorAll('.sap-schema-b input[data-type]:checked').forEach(function (i) { d.types.push(i.getAttribute('data-type')); });
			} else if (current.kind === 'attr') {
				d.picks = {};
				body.querySelectorAll('.sap-attr-p').forEach(function (p) {
					var vals = [];
					p.querySelectorAll('.sap-pick.is-on').forEach(function (b) { vals.push(b.getAttribute('data-v')); });
					p.querySelectorAll('input[data-new]:checked').forEach(function (c) { vals.push(c.getAttribute('data-new')); });
					d.picks[p.getAttribute('data-name')] = vals;
				});
			}
			return d;
		};
		document.addEventListener('submit', function (ev) {
			var f = ev.target.closest('[data-sap-auto-form]');
			if (!f) { return; }
			ev.preventDefault();
			var data = {};
			new FormData(f).forEach(function (v, k) { data[k] = v; });
			preview(f.getAttribute('data-project'), f.getAttribute('data-sap-auto-form'), data, f.querySelector('[type=submit]'));
		});
		document.addEventListener('click', function (ev) {
			var pv = ev.target.closest('[data-sap-auto-preview]');
			var ap = ev.target.closest('[data-sap-auto-apply]');
			var rb = ev.target.closest('[data-sap-auto-rollback]');
			var pk = ev.target.closest('.sap-pick');
			var op = ev.target.closest('[data-sap-attr-open]');
			if (ev.target.closest('[data-sap-auto-close]') || ev.target === modal) { close(); return; }
			if (pk && !pk.closest('[data-sap-attr-bulk-out]')) { pk.classList.toggle('is-on'); return; }
			if (op) { var form = op.parentNode.querySelector('.sap-attr-desc'); form.hidden = !form.hidden; if (!form.hidden) { form.querySelector('textarea').focus(); } return; }
			if (pv) {
				var d = {};
				['source', 'target', 'anchor', 'url'].forEach(function (k) { if (pv.hasAttribute('data-' + k)) { d[k] = pv.getAttribute('data-' + k); } });
				preview(pv.getAttribute('data-project'), pv.getAttribute('data-sap-auto-preview'), d, pv);
				return;
			}
			if (ap && current) {
				ap.disabled = true; ap.classList.add('is-loading');
				post('auto/' + current.pid + '/apply', applyData()).then(function (res) {
					toast(res.msg); close(); setTimeout(function () { location.reload(); }, 900);
				}).catch(function (e) { toast(e.message, true); ap.disabled = false; ap.classList.remove('is-loading'); });
				return;
			}
			if (rb) {
				if (!window.confirm('این تغییر روی سایت به حالت قبل برگردد؟')) { return; }
				rb.disabled = true;
				var doRb = function (force) {
					return post('auto/' + rb.getAttribute('data-project') + '/rollback', { ref: rb.getAttribute('data-sap-auto-rollback'), force: force ? 1 : 0 }).then(function (res) { toast(res.msg); setTimeout(function () { location.reload(); }, 800); });
				};
				doRb(false).catch(function (e) {
					// Edited on the site since: only with an explicit second confirmation.
					if (e.code === 'sap_rb_changed' && window.confirm(e.message + '\n\nبرگرداندن به‌هرحال؟')) { return doRb(true); }
					throw e;
				}).catch(function (e) { toast(e.message, true); rb.disabled = false; });
			}
			var vf = ev.target.closest('[data-sap-auto-verify]');
			if (vf) {
				vf.disabled = true; vf.classList.add('is-loading');
				post('auto/' + vf.getAttribute('data-project') + '/verify', { ref: vf.getAttribute('data-sap-auto-verify') }).then(function (res) { toast(res.msg, res.state !== 'live'); setTimeout(function () { location.reload(); }, 1600); }).catch(function (e) { toast(e.message, true); vf.disabled = false; vf.classList.remove('is-loading'); });
			}
		});
		document.addEventListener('keydown', function (ev) { if ('Escape' === ev.key && !modal.hidden) { close(); } });
		/* Autopilot queue: review a prepared change in the same preview modal */
		document.addEventListener('click', function (ev) {
			var rv = ev.target.closest('[data-sap-ap-review]');
			if (!rv) { return; }
			var view = JSON.parse(rv.getAttribute('data-view') || '{}');
			current = { pid: rv.getAttribute('data-project'), kind: rv.getAttribute('data-sap-ap-review'), res: view };
			open(render[current.kind](view));
			body.querySelectorAll('.sap-alt-item input').forEach(function (i) { var f = function () { i.nextElementSibling.textContent = i.value.length + ' / ۱۲۵'; }; i.addEventListener('input', f); f(); });
		});

		/* Attribute set editor */
		var setBox = document.querySelector('[data-sap-attr-set]');
		if (setBox) {
			var rows = setBox.querySelector('[data-sap-attr-rows]');
			var rowHtml = function (a) {
				return '<div class="sap-attr-row"><input type="text" data-f="name" value="' + esc(a.name || '') + '" placeholder="نام ویژگی (مثلاً رنگ)"><input type="text" data-f="slug" value="' + esc(a.slug || '') + '" dir="ltr" placeholder="slug (color)"><textarea data-f="values" rows="2" placeholder="مقادیر مجاز، با ویرگول یا خط جدا">' + esc((a.values || []).join('، ')) + '</textarea><label class="sap-check"><input type="checkbox" data-f="filter"' + (a.filter === false ? '' : ' checked') + '> فیلتر</label><button type="button" class="sap-icon-btn" data-sap-attr-del title="حذف">×</button></div>';
			};
			var collect = function () {
				var out = [];
				rows.querySelectorAll('.sap-attr-row').forEach(function (r) {
					var name = r.querySelector('[data-f=name]').value.trim();
					if (!name) { return; }
					out.push({ name: name, slug: r.querySelector('[data-f=slug]').value.trim(), values: r.querySelector('[data-f=values]').value, filter: r.querySelector('[data-f=filter]').checked });
				});
				return out;
			};
			var pid = setBox.getAttribute('data-project');
			setBox.addEventListener('click', function (ev) {
				var del = ev.target.closest('[data-sap-attr-del]');
				var sv = ev.target.closest('[data-sap-attr-save]');
				var sg = ev.target.closest('[data-sap-attr-suggest]');
				if (del) { del.closest('.sap-attr-row').remove(); return; }
				if (ev.target.closest('[data-sap-attr-add]')) { rows.insertAdjacentHTML('beforeend', rowHtml({})); rows.lastElementChild.querySelector('input').focus(); return; }
				if (sg) {
					sg.disabled = true; sg.classList.add('is-loading');
					post('auto/' + pid + '/attr-suggest', { cat: setBox.getAttribute('data-cat') }).then(function (res) {
						rows.innerHTML = res.attrs.map(rowHtml).join('');
						toast('پیشنهاد آماده شد؛ بررسی و ویرایش کنید، بعد ذخیره کنید.');
					}).catch(function (e) { toast(e.message, true); }).then(function () { sg.disabled = false; sg.classList.remove('is-loading'); });
					return;
				}
				if (sv) {
					var attrs = collect();
					var sync = sv.getAttribute('data-sap-attr-save') === '1';
					if (sync && !window.confirm('ویژگی‌ها به‌صورت ویژگی سراسری در ووکامرس سایت ساخته شوند؟')) { return; }
					sv.disabled = true; sv.classList.add('is-loading');
					post('auto/' + pid + '/attr-set', { cat: setBox.getAttribute('data-cat'), cat_name: setBox.getAttribute('data-cat_name'), attrs: attrs, sync: sync }).then(function (res) {
						toast(res.msg); setTimeout(function () { location.reload(); }, 900);
					}).catch(function (e) { toast(e.message, true); sv.disabled = false; sv.classList.remove('is-loading'); });
				}
			});
		}

		/* Bulk: extract the attributes of several products, review, approve all */
		var bulk = document.querySelector('[data-sap-attr-bulk]');
		if (bulk) {
			bulk.addEventListener('click', function () {
				var urls = JSON.parse(bulk.getAttribute('data-urls') || '[]');
				var pid = bulk.getAttribute('data-project');
				var out = document.querySelector('[data-sap-attr-bulk-out]');
				var items = [];
				bulk.disabled = true;
				out.innerHTML = '<div class="sap-serp-progress"><i style="width:3%"></i><span>استخراج ویژگی‌ها…</span></div><div class="sap-bulk-list"></div>';
				var list = out.querySelector('.sap-bulk-list');
				var bar = out.querySelector('.sap-serp-progress');
				var next = function (i) {
					if (i >= urls.length) {
						bar.querySelector('span').textContent = items.length + ' محصول آماده تایید است. مقادیر را بررسی کنید.';
						if (items.length) { list.insertAdjacentHTML('afterend', '<div class="sap-actions"><button type="button" class="sap-btn is-primary" data-sap-bulk-apply>تایید و ثبت همه موارد تیک‌خورده</button></div>'); }
						return;
					}
					bar.querySelector('span').textContent = 'استخراج ویژگی‌ها (' + (i + 1) + ' از ' + urls.length + ')…';
					bar.querySelector('i').style.width = Math.round(100 * i / urls.length) + '%';
					post('auto/' + pid + '/attr-preview', { url: urls[i], cat: bulk.getAttribute('data-cat') }).then(function (res) {
						var picked = res.rows.filter(function (r) { return r.pick.length; });
						items.push(res);
						list.insertAdjacentHTML('beforeend', '<label class="sap-bulk-item' + (picked.length ? '' : ' is-empty') + '"><input type="checkbox" data-token="' + esc(res.token) + '"' + (picked.length ? ' checked' : '') + '><div><b>' + esc(res.title) + '</b><p>' + (picked.length ? picked.map(function (r) { return '<span class="sap-chip is-soft">' + esc(r.name) + ': ' + esc(r.pick.join('، ')) + '</span>'; }).join(' ') : '<span class="sap-muted sap-small">از متن محصول مقداری پیدا نشد؛ توضیحات را دستی بدهید.</span>') + '</p></div></label>');
						list.lastElementChild._picks = res.rows.reduce(function (o, r) { o[r.name] = r.pick; return o; }, {});
					}).catch(function (e) {
						list.insertAdjacentHTML('beforeend', '<p class="sap-schema-msg is-bad">' + esc(urls[i]) + ': ' + esc(e.message) + '</p>');
					}).then(function () { next(i + 1); });
				};
				next(0);
			});
			document.addEventListener('click', function (ev) {
				var ba = ev.target.closest('[data-sap-bulk-apply]');
				if (!ba) { return; }
				var boxes = Array.prototype.slice.call(document.querySelectorAll('.sap-bulk-item input[data-token]:checked'));
				var pid = bulk.getAttribute('data-project');
				var ok = 0;
				ba.disabled = true;
				var run = function (i) {
					if (i >= boxes.length) { toast(ok + ' محصول روی سایت به‌روز شد.'); setTimeout(function () { location.reload(); }, 1200); return; }
					ba.textContent = 'ثبت ' + (i + 1) + ' از ' + boxes.length + '…';
					var item = boxes[i].closest('.sap-bulk-item');
					post('auto/' + pid + '/apply', { token: boxes[i].getAttribute('data-token'), picks: item._picks }).then(function () { ok++; item.classList.add('is-done'); }).catch(function (e) { item.classList.add('is-err'); toast(e.message, true); }).then(function () { run(i + 1); });
				};
				run(0);
			});
		}
	})();

	/* ---- Project memory ---- */
	(function () {
		var form = document.querySelector('[data-sap-mem-form]');
		if (form) {
			form.addEventListener('submit', function (ev) {
				ev.preventDefault();
				var d = {}; new FormData(form).forEach(function (v, k) { d[k] = v; });
				var b = form.querySelector('[type=submit]'); b.disabled = true;
				post(form.getAttribute('data-project') + '/memory', d).then(function (res) { toast(res.msg); setTimeout(function () { location.reload(); }, 700); }).catch(function (e) { toast(e.message, true); b.disabled = false; });
			});
		}
		document.addEventListener('click', function (ev) {
			var m = ev.target.closest('[data-sap-mem]');
			if (!m) { return; }
			var act = m.getAttribute('data-sap-mem');
			if ('delete' === act && !window.confirm('این مورد از حافظه پروژه حذف شود؟')) { return; }
			post(m.getAttribute('data-project') + '/memory/' + m.getAttribute('data-id') + '/' + act, {}).then(function (res) { toast(res.msg); setTimeout(function () { location.reload(); }, 500); }).catch(function (e) { toast(e.message, true); });
		});
	})();

	/* ---- Chat with data ---- */
	(function () {
		var box = document.querySelector('[data-sap-chat]');
		if (!box) { return; }
		var pid = box.getAttribute('data-project');
		var labels = JSON.parse(box.getAttribute('data-labels') || '{}');
		var log = box.querySelector('[data-sap-chat-log]');
		var form = box.querySelector('[data-sap-chat-form]');
		var ta = form.querySelector('textarea');
		var welcome = box.querySelector('[data-sap-chat-welcome]');
		var busy = false;
		var acts = []; // Suggested tasks of the answers, by index.
		var fmt = function (t) {
			var lines = esc(t || '').split(/\n/);
			var out = '', list = false;
			lines.forEach(function (l) {
				l = l.replace(/\*\*(.+?)\*\*/g, '<b>$1</b>');
				if (/^\s*[-•]\s+/.test(l)) { if (!list) { out += '<ul>'; list = true; } out += '<li>' + l.replace(/^\s*[-•]\s+/, '') + '</li>'; return; }
				if (list) { out += '</ul>'; list = false; }
				if (l.trim()) { out += '<p>' + l + '</p>'; }
			});
			return out + (list ? '</ul>' : '');
		};
		var chart = function (c) {
			var W = 560, H = 190, P = 28, n = c.labels.length, all = [];
			c.series.forEach(function (s) { s.values.forEach(function (v) { if (v !== null && !isNaN(v)) { all.push(+v); } }); });
			if (!all.length) { return ''; }
			var mn = Math.min.apply(null, all), mx = Math.max.apply(null, all);
			if (c.type === 'bar') { mn = Math.min(0, mn); }
			if (mx === mn) { mx = mn + 1; }
			var colors = ['#2563EB', '#F59E0B', '#16A34A'];
			var y = function (v) { var r = (v - mn) / (mx - mn); return c.reverse ? P + r * (H - 2 * P) : H - P - r * (H - 2 * P); };
			var x = function (i) { return P + (n === 1 ? (W - 2 * P) / 2 : i * (W - 2 * P) / (n - 1)); };
			var svg = '<svg class="sap-chart" viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none">';
			[0, 0.5, 1].forEach(function (r) { var yy = P + r * (H - 2 * P); svg += '<line class="sap-chart-grid" x1="' + P + '" x2="' + (W - P) + '" y1="' + yy + '" y2="' + yy + '"/>'; });
			if (c.type === 'bar') {
				var groups = c.series.length, bw = Math.max(4, (W - 2 * P) / n / (groups + 1));
				c.series.forEach(function (s, si) {
					s.values.forEach(function (v, i) {
						var cx = P + (i + 0.5) * (W - 2 * P) / n - groups * bw / 2 + si * bw, top = y(Math.max(+v, 0)), base = y(Math.max(mn, 0));
						svg += '<rect x="' + cx + '" y="' + Math.min(top, base) + '" width="' + (bw - 2) + '" height="' + Math.max(1, Math.abs(base - top)) + '" rx="3" fill="' + colors[si % 3] + '"><title>' + esc(c.labels[i] + ': ' + v) + '</title></rect>';
					});
				});
			} else {
				c.series.forEach(function (s, si) {
					var d = '';
					s.values.forEach(function (v, i) { if (v === null || isNaN(v)) { return; } d += (d ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(+v).toFixed(1); });
					svg += '<path d="' + d + '" fill="none" stroke="' + colors[si % 3] + '" stroke-width="2.2" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>';
				});
			}
			[0, Math.floor((n - 1) / 2), n - 1].filter(function (v, i, a) { return a.indexOf(v) === i; }).forEach(function (i) { svg += '<text class="sap-chart-axis" x="' + x(i) + '" y="' + (H - 6) + '" text-anchor="middle">' + esc(String(c.labels[i] || '')) + '</text>'; });
			svg += '<text class="sap-chart-axis" x="2" y="' + (c.reverse ? H - P : P) + '">' + esc(String(Math.round(mx * 10) / 10)) + '</text><text class="sap-chart-axis" x="2" y="' + (c.reverse ? P : H - P) + '">' + esc(String(Math.round(mn * 10) / 10)) + '</text></svg>';
			var legend = '<p class="sap-chart-legend">' + c.series.map(function (s, si) { return '<span><i style="background:' + colors[si % 3] + '"></i>' + esc(s.name) + '</span>'; }).join('') + '</p>';
			return '<div class="sap-chat-chart">' + (c.title ? '<b>' + esc(c.title) + '</b>' : '') + svg + legend + '</div>';
		};
		var bubble = function (m) {
			if (m.role === 'user') { return '<div class="sap-msg is-user"><p>' + esc(m.text) + '</p></div>'; }
			var h = '<div class="sap-msg is-bot"><span class="sap-chat-bot"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="8" width="16" height="12" rx="3"/><path d="M12 8V4M9 13h.01M15 13h.01"/></svg></span><div class="sap-msg-body">' + fmt(m.text);
			if (m.table && m.table.columns && m.table.columns.length) {
				h += '<div class="sap-table-wrap"><table class="sap-table sap-chat-table">' + (m.table.title ? '<caption>' + esc(m.table.title) + '</caption>' : '') + '<thead><tr>' + m.table.columns.map(function (c) { return '<th>' + esc(c) + '</th>'; }).join('') + '</tr></thead><tbody>' + (m.table.rows || []).map(function (r) { return '<tr>' + r.map(function (c) { return '<td dir="auto">' + esc(String(c)) + '</td>'; }).join('') + '</tr>'; }).join('') + '</tbody></table></div>';
			}
			if (m.chart && m.chart.labels && m.chart.labels.length) { h += chart(m.chart); }
			if (m.actions && m.actions.length) {
				h += '<div class="sap-chat-actions"><b>کارهای پیشنهادی</b>' + m.actions.map(function (a) {
					return '<div class="sap-chat-act"><div><p><b>' + esc(a.title) + '</b></p>' + (a.why ? '<p class="sap-small sap-muted">' + esc(a.why) + '</p>' : '') + '</div><button type="button" class="sap-btn is-soft is-small" data-sap-chat-task="' + (acts.push(a) - 1) + '">+ اکشن پلن</button></div>';
				}).join('') + '</div>';
			}
			h += '<p class="sap-chat-foot">' + (m.tools && m.tools.length ? '<span>داده: ' + m.tools.map(function (t) { return esc(labels[t] || t); }).join('، ') + '</span>' : '') + '<button type="button" class="sap-btn is-ghost is-small" data-sap-chat-remember>ذخیره در حافظه پروژه</button></p>';
			if (m.followups && m.followups.length) { h += '<div class="sap-chat-starts">' + m.followups.map(function (f) { return '<button type="button" class="sap-chip" data-sap-chat-ask="' + esc(f) + '">' + esc(f) + '</button>'; }).join('') + '</div>'; }
			return h + '</div></div>';
		};
		var scroll = function () { log.scrollTop = log.scrollHeight; };
		JSON.parse(box.getAttribute('data-history') || '[]').forEach(function (m) { log.insertAdjacentHTML('beforeend', bubble(m)); });
		log.style.scrollBehavior = 'auto'; scroll(); setTimeout(function () { scroll(); log.style.scrollBehavior = ''; }, 60);
		var ask = function (q) {
			q = (q || '').trim();
			if (!q || busy) { return; }
			busy = true;
			if (welcome) { welcome.hidden = true; }
			box.querySelector('[data-sap-chat-clear]').hidden = false;
			log.insertAdjacentHTML('beforeend', bubble({ role: 'user', text: q }) + '<div class="sap-msg is-bot is-typing" data-sap-typing><span class="sap-chat-bot">…</span><div class="sap-msg-body"><p class="sap-typing"><i></i><i></i><i></i> در حال خواندن داده‌ها و تحلیل…</p></div></div>');
			scroll(); ta.value = '';
			post(pid + '/chat', { message: q }).then(function (res) {
				log.querySelector('[data-sap-typing]').remove();
				log.insertAdjacentHTML('beforeend', bubble(res.reply)); scroll();
			}).catch(function (e) {
				var t = log.querySelector('[data-sap-typing]'); if (t) { t.remove(); }
				log.insertAdjacentHTML('beforeend', '<div class="sap-msg is-bot is-err"><div class="sap-msg-body"><p>' + esc(e.message) + '</p></div></div>');
			}).then(function () { busy = false; ta.focus(); });
		};
		form.addEventListener('submit', function (ev) { ev.preventDefault(); ask(ta.value); });
		ta.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && !ev.shiftKey) { ev.preventDefault(); ask(ta.value); } });
		ta.addEventListener('input', function () { ta.style.height = 'auto'; ta.style.height = Math.min(160, ta.scrollHeight) + 'px'; });
		box.addEventListener('click', function (ev) {
			var a = ev.target.closest('[data-sap-chat-ask]');
			var t = ev.target.closest('[data-sap-chat-task]');
			var r = ev.target.closest('[data-sap-chat-remember]');
			if (a) { ask(a.getAttribute('data-sap-chat-ask')); return; }
			if (t) {
				t.disabled = true;
				post(pid + '/chat/task', acts[+t.getAttribute('data-sap-chat-task')]).then(function (res) { toast(res.msg); t.textContent = '✓ اضافه شد'; }).catch(function (e) { toast(e.message, true); t.disabled = false; });
				return;
			}
			if (r) {
				var msg = r.closest('.sap-msg-body'); var prev = msg.closest('.sap-msg').previousElementSibling;
				var q = prev && prev.classList.contains('is-user') ? prev.textContent : 'از گفتگو با داده‌ها';
				r.disabled = true;
				post(pid + '/memory', { kind: 'note', title: q.slice(0, 200), body: msg.querySelector('p') ? Array.prototype.map.call(msg.querySelectorAll(':scope > p, :scope > ul li'), function (p) { return p.textContent; }).join('\n').slice(0, 2000) : '', source: 'chat' }).then(function (res) { toast(res.msg); r.textContent = '✓ در حافظه'; }).catch(function (e) { toast(e.message, true); r.disabled = false; });
				return;
			}
			if (ev.target.closest('[data-sap-chat-clear]')) {
				post(pid + '/chat/clear', {}).then(function () { location.reload(); });
			}
		});
	})();

	/* ---- GEO: questions, run, audit, llms.txt ---- */
	(function () {
		var form = document.querySelector('[data-sap-geo-prompts]');
		var parse = function (txt) { return txt.split(/\n+/).map(function (l) { var p = l.split('|'); return { q: (p[0] || '').trim(), kw: (p[1] || '').trim() }; }).filter(function (x) { return x.q; }); };
		if (form) {
			var pid = form.getAttribute('data-project');
			var ta = form.querySelector('textarea');
			var save = function () { return post(pid + '/geo/prompts', { prompts: parse(ta.value) }); };
			form.addEventListener('submit', function (ev) { ev.preventDefault(); save().then(function (res) { toast(res.msg); setTimeout(function () { location.reload(); }, 600); }).catch(function (e) { toast(e.message, true); }); });
			form.querySelector('[data-sap-geo-suggest]').addEventListener('click', function (ev) {
				var b = ev.currentTarget; b.disabled = true; b.classList.add('is-loading');
				post(pid + '/geo/suggest', {}).then(function (res) {
					var cur = parse(ta.value).map(function (x) { return x.q; });
					var add = res.prompts.filter(function (p) { return cur.indexOf(p.q) < 0; }).map(function (p) { return p.q + (p.kw ? ' | ' + p.kw : ''); });
					ta.value = (ta.value.trim() ? ta.value.trim() + '\n' : '') + add.join('\n');
					toast(add.length + ' سوال پیشنهاد شد؛ ویرایش و ذخیره کنید.');
				}).catch(function (e) { toast(e.message, true); }).then(function () { b.disabled = false; b.classList.remove('is-loading'); });
			});
			var prog = form.querySelector('[data-sap-geo-progress]');
			form.querySelector('[data-sap-geo-run]').addEventListener('click', function (ev) {
				var b = ev.currentTarget; b.disabled = true;
				prog.hidden = false; prog.querySelector('span').textContent = 'ذخیره سوال‌ها…';
				var step = function (first) {
					post(pid + '/geo/run', { restart: first ? 1 : 0 }).then(function (res) {
						prog.querySelector('span').textContent = res.msg; prog.querySelector('i').style.width = (res.pct || 5) + '%';
						if (res.more) { return step(false); }
						toast(res.msg); setTimeout(function () { location.reload(); }, 900);
					}).catch(function (e) { toast(e.message, true); prog.querySelector('span').textContent = e.message; b.disabled = false; });
				};
				save().then(function () { step(true); }).catch(function (e) { toast(e.message, true); b.disabled = false; });
			});
		}
		document.addEventListener('click', function (ev) {
			var au = ev.target.closest('[data-sap-geo-audit]');
			var ll = ev.target.closest('[data-sap-llms] [data-sap-llms]');
			if (au) {
				au.disabled = true; au.classList.add('is-loading');
				post(au.getAttribute('data-project') + '/geo/audit', {}).then(function (res) { toast(res.msg); setTimeout(function () { location.reload(); }, 600); }).catch(function (e) { toast(e.message, true); au.disabled = false; au.classList.remove('is-loading'); });
				return;
			}
			if (ll) {
				var wrap = ll.closest('section[data-sap-llms]');
				var pid2 = wrap.getAttribute('data-project');
				var text = wrap.querySelector('[data-sap-llms-text]');
				var act = ll.getAttribute('data-sap-llms');
				if (act === 'publish' && !text.value.trim()) { toast('اول پیش‌نویس را بسازید یا متن را بنویسید.', true); return; }
				if (act !== 'build' && !window.confirm(act === 'publish' ? 'llms.txt روی سایت منتشر شود؟' : 'llms.txt به نسخه قبل برگردد؟')) { return; }
				ll.disabled = true; ll.classList.add('is-loading');
				post(pid2 + '/geo/llms', { 'do': act, content: text.value }).then(function (res) {
					if (act === 'build') { text.value = res.content; toast('پیش‌نویس ساخته شد؛ بررسی و ویرایش کنید، بعد منتشر کنید.'); } else { toast(res.msg); }
				}).catch(function (e) { toast(e.message, true); }).then(function () { ll.disabled = false; ll.classList.remove('is-loading'); });
			}
		});
	})();

	/* ---- Experiments ---- */
	(function () {
		var form = document.querySelector('[data-sap-exp-form]');
		if (form) {
			var pid = form.getAttribute('data-project');
			form.addEventListener('submit', function (ev) {
				ev.preventDefault();
				var d = {}; new FormData(form).forEach(function (v, k) { d[k] = v; });
				var b = form.querySelector('[type=submit]'); b.disabled = true; b.classList.add('is-loading');
				post(pid + '/exp', d).then(function (res) { toast(res.msg); setTimeout(function () { location.reload(); }, 700); }).catch(function (e) { toast(e.message, true); b.disabled = false; b.classList.remove('is-loading'); });
			});
			form.querySelector('[data-sap-exp-control]').addEventListener('click', function (ev) {
				var b = ev.currentTarget; b.disabled = true;
				post(pid + '/exp/control', { test: form.test.value }).then(function (res) {
					if (!res.control.length) { toast('صفحه مشابهی پیدا نشد؛ دستی وارد کنید.', true); return; }
					form.control.value = res.control.join('\n'); toast(res.control.length + ' صفحه کنترل مشابه پیشنهاد شد.');
				}).catch(function (e) { toast(e.message, true); }).then(function () { b.disabled = false; });
			});
		}
		document.addEventListener('click', function (ev) {
			var x = ev.target.closest('[data-sap-exp]');
			if (!x) { return; }
			var act = x.getAttribute('data-sap-exp');
			if (act !== 'measure' && !window.confirm(act === 'delete' ? 'این آزمایش حذف شود؟' : 'آزمایش پایان یابد؟')) { return; }
			x.disabled = true; x.classList.add('is-loading');
			post(x.getAttribute('data-project') + '/exp/' + x.getAttribute('data-id') + '/' + act, {}).then(function (res) { toast(res.msg); setTimeout(function () { location.reload(); }, 600); }).catch(function (e) { toast(e.message, true); x.disabled = false; x.classList.remove('is-loading'); });
		});
	})();

	/* ---- Autopilot policy, run, dismiss ---- */
	(function () {
		var form = document.querySelector('[data-sap-ap-form]');
		if (form) {
			form.addEventListener('submit', function (ev) {
				ev.preventDefault();
				var d = { mode: (form.querySelector('[name=mode]:checked') || {}).value || 'off', limit: form.limit.value };
				['schema', 'alts', 'links', 'alerts'].forEach(function (k) { d[k] = form[k].checked ? 1 : 0; });
				post(form.getAttribute('data-project') + '/autopilot', d).then(function (res) { toast(res.msg); setTimeout(function () { location.reload(); }, 600); }).catch(function (e) { toast(e.message, true); });
			});
		}
		document.addEventListener('click', function (ev) {
			var run = ev.target.closest('[data-sap-ap-run]');
			var dis = ev.target.closest('[data-sap-ap-dismiss]');
			if (run) {
				run.disabled = true; run.classList.add('is-loading');
				post(run.getAttribute('data-project') + '/autopilot/run', {}).then(function (res) { toast(res.msg); setTimeout(function () { location.reload(); }, 1500); }).catch(function (e) { toast(e.message, true); run.disabled = false; run.classList.remove('is-loading'); });
			}
			if (dis) {
				dis.disabled = true;
				post(dis.getAttribute('data-project') + '/autopilot/dismiss', { token: dis.getAttribute('data-sap-ap-dismiss') }).then(function (res) { toast(res.msg); dis.closest('li').remove(); }).catch(function (e) { toast(e.message, true); dis.disabled = false; });
			}
		});
	})();

	/* ---- Project transfer: chunked upload → preview → import ---- */
	(function () {
		var box = document.querySelector('[data-sap-transfer]');
		if (!box) { return; }
		var input = box.querySelector('[data-sap-transfer-file]');
		var go = box.querySelector('[data-sap-transfer-go]');
		var prev = box.querySelector('[data-sap-transfer-preview]');
		var prog = box.querySelector('[data-sap-transfer-progress]');
		var out = box.querySelector('[data-sap-transfer-result]');
		var upload = '';
		var CHUNK = 1024 * 1024; // 1 MB parts: below every host's upload limit.
		function bar(pct, text) {
			prog.hidden = false;
			prog.querySelector('i').style.width = Math.max(4, pct) + '%';
			prog.querySelector('span').textContent = text;
		}
		function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
		function send(file, i, n) {
			var fd = new FormData();
			fd.append('upload', upload);
			fd.append('index', i);
			fd.append('chunk', file.slice(i * CHUNK, (i + 1) * CHUNK), 'part');
			return api('transfer/chunk', { method: 'POST', body: fd }).then(function () {
				bar(Math.round((i + 1) / n * 90), 'آپلود فایل: ' + (i + 1).toLocaleString('fa-IR') + ' از ' + n.toLocaleString('fa-IR') + ' بخش');
				return i + 1 < n ? send(file, i + 1, n) : null;
			});
		}
		input.addEventListener('change', function () {
			var file = input.files[0];
			go.disabled = true; prev.hidden = true; out.innerHTML = '';
			if (!file) { return; }
			upload = (Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2)).replace(/[^a-z0-9]/g, '').slice(0, 24);
			var n = Math.max(1, Math.ceil(file.size / CHUNK));
			bar(2, 'آپلود فایل…');
			send(file, 0, n).then(function () {
				bar(95, 'خواندن فایل…');
				return post('transfer/import', { upload: upload, step: 'preview' });
			}).then(function (res) {
				prog.hidden = true;
				var html = '<p class="sap-small">از <b dir="ltr">' + esc(res.source) + '</b> · نسخه ' + esc(res.version) + ' · ' + esc(res.at) + ' · ' + Number(res.users).toLocaleString('fa-IR') + ' عضو</p><ul>';
				res.projects.forEach(function (p) {
					var c = p.counts || {};
					html += '<li><b>' + esc(p.name) + '</b> <small dir="ltr">' + esc(p.site) + '</small><br><small>' +
						[['tasks', 'کار'], ['findings', 'یافته'], ['activity', 'اقدام در لاگ'], ['focuses', 'حوزه'], ['keymap', 'کلمه در نقشه'], ['datasets', 'داده'], ['ranks', 'رتبه']].map(function (k) {
							return (c[k[0]] || 0).toLocaleString('fa-IR') + ' ' + k[1];
						}).join(' · ') + '</small></li>';
				});
				prev.innerHTML = html + '</ul>';
				prev.hidden = false;
				box.querySelector('[data-sap-transfer-settings-row]').hidden = !res.has_settings;
				go.disabled = false;
			}).catch(function (e) { prog.hidden = true; toast(e.message, true); });
		});
		go.addEventListener('click', function () {
			go.disabled = true;
			bar(96, 'در حال وارد کردن پروژه‌ها… (ممکن است چند دقیقه طول بکشد)');
			post('transfer/import', {
				upload: upload,
				create_users: box.querySelector('[data-sap-transfer-users]').checked ? 1 : 0,
				settings: box.querySelector('[data-sap-transfer-settings]').checked ? 1 : 0
			}).then(function (res) {
				bar(100, res.msg);
				out.innerHTML = '<ul class="sap-transfer-done">' + res.projects.map(function (p) {
					return '<li><a href="' + esc(p.url) + '">' + esc(p.name) + ' ←</a> <small>' + Number(p.tasks).toLocaleString('fa-IR') + ' کار · ' + Number(p.findings).toLocaleString('fa-IR') + ' یافته · ' + Number(p.activity).toLocaleString('fa-IR') + ' اقدام</small></li>';
				}).join('') + '</ul>';
				toast(res.msg);
				input.value = ''; prev.hidden = true;
			}).catch(function (e) { toast(e.message, true); go.disabled = false; prog.hidden = true; });
		});
	})();

	/* ---- «show more» rows in long lists ---- */
	document.addEventListener('click', function (ev) {
		var b = ev.target.closest('[data-sap-more-rows]');
		if (!b) { return; }
		var box = b.parentElement;
		box.querySelectorAll('.is-more[hidden]').forEach(function (li) { li.hidden = false; });
		b.remove();
	});

	/* ---- Profile dialog ---- */
	(function () {
		var dlg = document.querySelector('[data-sap-profile]');
		if (!dlg) { return; }
		document.addEventListener('click', function (ev) {
			if (ev.target.closest('[data-sap-profile-open]')) { ev.preventDefault(); if (dlg.showModal) { dlg.showModal(); } else { dlg.setAttribute('open', ''); } }
			if (ev.target.closest('[data-sap-profile-close]')) { ev.preventDefault(); dlg.close ? dlg.close() : dlg.removeAttribute('open'); }
		});
		dlg.addEventListener('click', function (ev) { if (ev.target === dlg) { dlg.close(); } });
		var inp = dlg.querySelector('[data-sap-avatar-input]');
		var prev = dlg.querySelector('[data-sap-avatar-preview]');
		if (inp && prev) {
			inp.addEventListener('change', function () {
				var f = inp.files[0];
				if (!f) { return; }
				if (f.size > 5 * 1024 * 1024) { toast('حجم تصویر بیشتر از ۵ مگابایت است.', true); inp.value = ''; return; }
				var img = document.createElement('img');
				img.className = 'sap-av';
				img.src = URL.createObjectURL(f);
				prev.innerHTML = '';
				prev.appendChild(img);
			});
		}
	})();

	/* ---- Member task card: panels, AI help, questions, documents, long descriptions ---- */
	(function () {
		var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
		var history = {};
		document.addEventListener('click', function (ev) {
			var pb = ev.target.closest('[data-sap-my-panel]');
			var more = ev.target.closest('[data-sap-desc-more]');
			var rm = ev.target.closest('[data-sap-att-rm]');
			if (more) {
				var dsc = more.previousElementSibling;
				if (dsc) { dsc.classList.remove('is-long'); }
				more.remove();
				return;
			}
			var card = ev.target.closest('[data-sap-mytask]');
			if (pb && card) {
				var which = pb.getAttribute('data-sap-my-panel');
				card.querySelectorAll('[data-sap-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-sap-panel') !== which ? true : !p.hidden; });
				var inp = card.querySelector('[data-sap-panel="' + which + '"] input, [data-sap-panel="' + which + '"] textarea');
				if (inp) { inp.focus(); }
				return;
			}
			if (rm && card) {
				rm.disabled = true;
				post('task/' + card.getAttribute('data-sap-mytask') + '/attach', { do: 'remove', url: rm.getAttribute('data-sap-att-rm') }).then(function () { rm.parentElement.remove(); }).catch(function (e) { toast(e.message, true); rm.disabled = false; });
			}
		});
		document.addEventListener('change', function (ev) {
			var inp = ev.target.closest('[data-sap-attach]');
			if (!inp) { return; }
			var card = inp.closest('[data-sap-mytask]');
			var list = card.querySelector('[data-sap-att-list]');
			Array.prototype.forEach.call(inp.files, function (f) {
				if (f.size > 8 * 1024 * 1024) { toast('«' + f.name + '» بیشتر از ۸ مگابایت است.', true); return; }
				var chip = document.createElement('span');
				chip.className = 'sap-att is-loading';
				chip.textContent = f.name;
				list.appendChild(chip);
				var fd = new FormData();
				fd.append('file', f);
				api('task/' + card.getAttribute('data-sap-mytask') + '/attach', { method: 'POST', body: fd }).then(function (res) {
					chip.className = 'sap-att' + ('image' === res.file.type ? ' is-img' : '');
					chip.innerHTML = ('image' === res.file.type ? '<img src="' + esc(res.file.url) + '" alt="">' : esc(res.file.name)) + '<button type="button" data-sap-att-rm="' + esc(res.file.url) + '" aria-label="حذف">×</button>';
				}).catch(function (e) { chip.remove(); toast(e.message, true); });
			});
			inp.value = '';
		});
		document.addEventListener('submit', function (ev) {
			var hf = ev.target.closest('[data-sap-help-form]');
			var af = ev.target.closest('[data-sap-ask-form]');
			if (!hf && !af) { return; }
			ev.preventDefault();
			var card = ev.target.closest('[data-sap-mytask]');
			var id = card.getAttribute('data-sap-mytask');
			var btn = ev.target.querySelector('button');
			var q = ev.target.q.value.trim();
			if (!q) { return; }
			btn.disabled = true;
			if (af) {
				post('task/' + id + '/ask', { question: q }).then(function (res) {
					toast(res.msg);
					af.q.value = '';
					af.closest('[data-sap-panel]').hidden = true;
					setTimeout(function () { location.reload(); }, 900);
					btn.disabled = false; btn.classList.remove('is-loading');
				}).catch(function (e) { toast(e.message, true); btn.disabled = false; btn.classList.remove('is-loading'); });
				return;
			}
			var log = card.querySelector('[data-sap-help-log]');
			log.insertAdjacentHTML('beforeend', '<p class="sap-help-msg is-me">' + esc(q) + '</p><p class="sap-help-msg is-bot is-typing">در حال فکر کردن…</p>');
			log.scrollTop = log.scrollHeight;
			hf.q.value = '';
			history[id] = history[id] || [];
			post('task/' + id + '/help', { question: q, history: history[id] }).then(function (res) {
				var t = log.querySelector('.is-typing');
				t.classList.remove('is-typing');
				t.innerHTML = esc(res.answer).replace(/\n/g, '<br>');
				history[id].push({ role: 'user', text: q }, { role: 'bot', text: res.answer });
				log.scrollTop = log.scrollHeight;
				btn.disabled = false; btn.classList.remove('is-loading');
			}).catch(function (e) { var t = log.querySelector('.is-typing'); if (t) { t.remove(); } toast(e.message, true); btn.disabled = false; btn.classList.remove('is-loading'); });
		});
	})();

	/* ---- Desk: approve / feedback, answers, proposals; review on the plan card too ---- */
	document.addEventListener('click', function (ev) {
		var rv = ev.target.closest('[data-sap-review]');
		var an = ev.target.closest('[data-sap-answer-send]');
		var pr = ev.target.closest('[data-sap-proposal]');
		if (!rv && !an && !pr) { return; }
		ev.preventDefault();
		var card = ev.target.closest('[data-sap-desk-card], .sap-task, .sap-tactions');
		var gone = function (msg) {
			toast(msg);
			if (ev.target.closest('.sap-pm-row')) { setTimeout(function () { location.reload(); }, 700); return; }
			var box = ev.target.closest('[data-sap-desk-card]') || ev.target.closest('.sap-task');
			if (box) { fadeOut(box); setTimeout(function () { box.remove(); }, 420); }
		};
		if (rv) {
			var fb = card.querySelector('[data-sap-desk-feedback]');
			if ('feedback' === rv.getAttribute('data-sap-review') && fb && fb.hidden) {
				fb.hidden = false;
				fb.querySelector('textarea').focus();
				rv.textContent = 'ارسال بازخورد';
				return;
			}
			rv.disabled = true;
			post('task/' + rv.getAttribute('data-id') + '/review', { do: rv.getAttribute('data-sap-review'), note: fb ? fb.querySelector('textarea').value : '' }).then(function (res) { gone(res.msg); }).catch(function (e) { toast(e.message, true); rv.disabled = false; });
		} else if (an) {
			var ta = card.querySelector('[data-sap-answer]');
			an.disabled = true;
			post('question/' + an.getAttribute('data-sap-answer-send'), { answer: ta.value }).then(function (res) { gone(res.msg); }).catch(function (e) { toast(e.message, true); an.disabled = false; });
		} else if (pr) {
			var as = card.querySelector('[data-sap-prop-assignee]');
			var du = card.querySelector('[data-sap-prop-due]');
			if ('reject' === pr.getAttribute('data-sap-proposal') && !window.confirm('این کار پیشنهادی رد شود؟')) { return; }
			pr.disabled = true;
			post('proposal/' + pr.getAttribute('data-id'), { do: pr.getAttribute('data-sap-proposal'), assignee: as ? as.value : null, due_date: du ? du.value : '' }).then(function (res) { gone(res.msg); }).catch(function (e) { toast(e.message, true); pr.disabled = false; });
		}
	});

	/* ---- AI brief: clarify a task for the person doing it (cheap model) ---- */
	document.addEventListener('click', function (ev) {
		var b = ev.target.closest('[data-sap-brief], [data-sap-brief-task]');
		if (!b) { return; }
		ev.preventDefault();
		var form = b.closest('[data-sap-brief-form]');
		var task = b.getAttribute('data-sap-brief-task');
		var data = {};
		if (task) {
			var card = b.closest('.sap-task, .sap-drawer-body');
			var ta = card.querySelector('[data-sap-task-notes-input]');
			var ti = card.querySelector('input[name="title"]');
			var ct = card.querySelector('select[name="context"]');
			var ur = card.querySelector('input[name="url"]');
			data = { task_id: task, project_id: b.getAttribute('data-project'), title: ti ? ti.value : '', notes: ta ? ta.value : '', context: ct ? ct.value : '', url: ur ? ur.value : '' };
		} else if (form) {
			var pj = form.querySelector('[name="project_id"], [data-sap-brief-project]');
			var fv = function (n) { var el = form.querySelector('[name="' + n + '"]'); return el ? el.value : ''; };
			data = { project_id: pj ? pj.value : 0, title: fv('title'), notes: form.querySelector('[data-sap-brief-notes]').value, context: fv('context'), url: fv('url'), due_date: fv('due_date') };
		}
		if (!data.title) { toast('اول عنوان کار را بنویسید.', true); return; }
		b.disabled = true;
		b.classList.add('is-loading');
		post('task-brief', data).then(function (res) {
			if (task) {
				var card2 = b.closest('.sap-task, .sap-drawer-body');
				var box = card2.querySelector('[data-sap-task-notes]');
				if (box) { box.textContent = res.notes; box.style.whiteSpace = 'pre-line'; }
				var ta2 = card2.querySelector('[data-sap-task-notes-input]');
				if (ta2) { ta2.value = res.notes; }
				var tf = card2.querySelector('.sap-tedit form');
				if (res.checklist_saved) {
					toast('توضیحات شفاف شد و چک‌لیست ' + res.checklist.length.toLocaleString('fa-IR') + ' موردی هم ساخته شد.');
					setTimeout(function () { location.reload(); }, 900);
				} else {
					if (tf && window.sapChecklistFill) { window.sapChecklistFill(tf, res.checklist); }
					toast('توضیحات کار شفاف و ذخیره شد.');
				}
			} else {
				form.querySelector('[data-sap-brief-notes]').value = res.notes;
				var oc = form.querySelector('[data-sap-brief-outcome]');
				if (oc) { oc.value = res.outcome; }
				var tt = form.querySelector('[name="title"]');
				var retitled = tt && res.title && res.title !== tt.value.trim();
				if (retitled) { tt.value = res.title; }
				var filled = window.sapChecklistFill && window.sapChecklistFill(form, res.checklist);
				toast((retitled ? 'عنوان دقیق‌تر شد؛ ' : '') + (filled ? 'کار به چک‌لیست ' + res.checklist.length.toLocaleString('fa-IR') + ' موردی و معیار تحویل تبدیل شد؛ بررسی و ویرایش کنید.' : 'توضیحات آماده شد؛ بررسی و ویرایش کنید.') + (res.split ? ' پیشنهاد فازبندی: ' + res.split : ''), !!res.split);
				form.dispatchEvent(new Event('input', { bubbles: true }));
			}
		}).catch(function (e) { toast(e.message, true); }).then(function () { b.disabled = false; b.classList.remove('is-loading'); });
	});

	/* ---- Task dialog: one open at a time, Esc / backdrop closes ---- */
	document.addEventListener('toggle', function (ev) {
		var d = ev.target;
		if (!d.classList || !d.classList.contains('sap-task') || !d.closest('.sap-board, .sap-stack')) { return; }
		if (d.open) {
			document.querySelectorAll('.sap-board .sap-task[open], .sap-stack .sap-task[open]').forEach(function (o) { if (o !== d) { o.open = false; } });
		}
		document.body.classList.toggle('has-task-open', !!document.querySelector('.sap-board .sap-task[open], .sap-stack .sap-task[open]'));
	}, true);
	document.addEventListener('keydown', function (ev) {
		if ('Escape' !== ev.key) { return; }
		document.querySelectorAll('.sap-board .sap-task[open], .sap-stack .sap-task[open]').forEach(function (o) { o.open = false; });
	});
	document.addEventListener('click', function (ev) {
		var o = document.querySelector('.sap-board .sap-task[open], .sap-stack .sap-task[open]');
		if (o && !o.contains(ev.target) && !ev.target.closest('.sap-toast, dialog, .sap-jdp')) { o.open = false; }
	});


	/* ---- Sidebar: collapse to an icon rail, remembered ---- */
	document.addEventListener('click', function (ev) {
		var b = ev.target.closest('[data-sap-side-toggle]');
		if (!b) { return; }
		var off = document.body.classList.toggle('side-collapsed');
		try { localStorage.setItem('sapSide', off ? '0' : '1'); } catch (e) {}
	});

	/* ---- Jalali date picker: every date field shows and takes Persian dates ---- */
	(function () {
		var MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
		var WD = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'];
		var fa = function (n) { return String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); };
		var div = function (a, b) { return Math.floor(a / b); };
		function g2j(gy, gm, gd) {
			var gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
			var gy2 = gm > 2 ? gy + 1 : gy;
			var days = 355666 + 365 * gy + div(gy2 + 3, 4) - div(gy2 + 99, 100) + div(gy2 + 399, 400) + gd + gdm[gm - 1];
			var jy = -1595 + 33 * div(days, 12053);
			days %= 12053;
			jy += 4 * div(days, 1461);
			days %= 1461;
			if (days > 365) { jy += div(days - 1, 365); days = (days - 1) % 365; }
			var jm = days < 186 ? 1 + div(days, 31) : 7 + div(days - 186, 30);
			var jd = 1 + (days < 186 ? days % 31 : (days - 186) % 30);
			return [jy, jm, jd];
		}
		function j2g(jy, jm, jd) {
			jy += 1595;
			var days = -355668 + 365 * jy + div(jy, 33) * 8 + div((jy % 33) + 3, 4) + jd + (jm < 7 ? (jm - 1) * 31 : (jm - 7) * 30 + 186);
			var gy = 400 * div(days, 146097);
			days %= 146097;
			if (days > 36524) { gy += 100 * div(--days, 36524); days %= 36524; if (days >= 365) { days++; } }
			gy += 4 * div(days, 1461);
			days %= 1461;
			if (days > 365) { gy += div(days - 1, 365); days = (days - 1) % 365; }
			var gd = days + 1;
			var sal = [0, 31, (gy % 4 === 0 && gy % 100 !== 0) || gy % 400 === 0 ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
			var gm = 0;
			for (gm = 1; gm <= 12 && gd > sal[gm]; gm++) { gd -= sal[gm]; }
			return [gy, gm, gd];
		}
		var pad = function (n) { return (n < 10 ? '0' : '') + n; };
		var iso = function (g) { return g[0] + '-' + pad(g[1]) + '-' + pad(g[2]); };
		var jlen = function (jy, jm) { return jm <= 6 ? 31 : (jm <= 11 ? 30 : (iso(j2g(jy + 1, 1, 1)) === iso(j2g(jy, 12, 30)) ? 29 : 30)); };
		var label = function (v) {
			if (!/^\d{4}-\d{2}-\d{2}$/.test(v || '')) { return ''; }
			var p = v.split('-').map(Number), j = g2j(p[0], p[1], p[2]);
			return fa(j[2]) + ' ' + MONTHS[j[1] - 1] + ' ' + fa(j[0]);
		};
		var pop, cur;
		function close() { if (pop) { pop.remove(); pop = null; cur = null; } }
		function render(view) {
			var jy = view[0], jm = view[1];
			var first = j2g(jy, jm, 1);
			var wd = (new Date(Date.UTC(first[0], first[1] - 1, first[2])).getUTCDay() + 1) % 7; // Saturday = 0
			var t = new Date(), today = iso([t.getFullYear(), t.getMonth() + 1, t.getDate()]);
			var val = cur.hidden.value;
			var h = '<div class="sap-jdp-head"><button type="button" data-jdp="prev" aria-label="ماه قبل">›</button><b>' + MONTHS[jm - 1] + ' ' + fa(jy) + '</b><button type="button" data-jdp="next" aria-label="ماه بعد">‹</button></div><div class="sap-jdp-grid">';
			WD.forEach(function (w, i) { h += '<span class="sap-jdp-wd' + (i === 6 ? ' is-fri' : '') + '">' + w + '</span>'; });
			for (var i = 0; i < wd; i++) { h += '<span></span>'; }
			for (var d = 1; d <= jlen(jy, jm); d++) {
				var g = iso(j2g(jy, jm, d));
				var col = (wd + d - 1) % 7;
				h += '<button type="button" ' + (col === 6 ? 'disabled title="جمعه تعطیل است" ' : 'data-jdp-day="' + g + '" ') + 'class="' + (g === val ? 'is-sel ' : '') + (g === today ? 'is-today ' : '') + (col === 6 ? 'is-fri' : '') + '">' + fa(d) + '</button>';
			}
			h += '</div><div class="sap-jdp-foot"><button type="button" data-jdp="today">امروز</button><button type="button" data-jdp="tomorrow">فردا</button><button type="button" data-jdp="clear">پاک کردن</button></div>';
			pop.innerHTML = h;
			pop._view = view;
		}
		function setVal(field, v) {
			field.hidden.value = v;
			field.text.value = label(v);
			field.hidden.dispatchEvent(new Event('change', { bubbles: true }));
		}
		function open(field) {
			close();
			cur = field;
			pop = document.createElement('div');
			pop.className = 'sap-jdp';
			document.body.appendChild(pop);
			var v = field.hidden.value, t = new Date();
			var base = /^\d{4}-\d{2}-\d{2}$/.test(v) ? v.split('-').map(Number) : [t.getFullYear(), t.getMonth() + 1, t.getDate()];
			var j = g2j(base[0], base[1], base[2]);
			render([j[0], j[1]]);
			var r = field.text.getBoundingClientRect();
			var top = r.bottom + window.scrollY + 6, left = r.right + window.scrollX - pop.offsetWidth;
			if (left < 8) { left = 8; }
			if (r.bottom + pop.offsetHeight + 12 > window.innerHeight && r.top > pop.offsetHeight + 12) { top = r.top + window.scrollY - pop.offsetHeight - 6; }
			pop.style.top = top + 'px';
			pop.style.left = left + 'px';
		}
		function enhance(inp) {
			if (inp._jdp || inp.hasAttribute('data-sap-gregorian')) { return; }
			var text = document.createElement('input');
			text.type = 'text';
			text.readOnly = true;
			text.className = 'sap-jdate ' + (inp.className || '');
			text.placeholder = inp.getAttribute('placeholder') || 'انتخاب تاریخ';
			if (inp.title) { text.title = inp.title; }
			text.value = label(inp.value);
			inp.type = 'hidden';
			inp.parentNode.insertBefore(text, inp);
			var field = { hidden: inp, text: text, initial: inp.value }; // initial: what a form reset goes back to (a hidden input keeps what was set).
			inp._jdp = field;
			text.addEventListener('click', function () { open(field); });
			text.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(field); } if (e.key === 'Backspace' || e.key === 'Delete') { setVal(field, ''); } });
		}
		var scan = function (root) { (root || document).querySelectorAll('input[type="date"]').forEach(enhance); };
		// Set a date field from code (a draft filling the form, a form reset): value and its Jalali label.
		window.sapDateSet = function (inp, v) { if (inp && inp._jdp) { setVal(inp._jdp, v || ''); } else if (inp) { inp.value = v || ''; } };
		scan();
		new MutationObserver(function (ms) { ms.forEach(function (m) { m.addedNodes.forEach(function (n) { if (n.nodeType === 1) { if (n.matches && n.matches('input[type="date"]')) { enhance(n); } else { scan(n); } } }); }); }).observe(document.body, { childList: true, subtree: true });
		document.addEventListener('click', function (ev) {
			if (!pop) { return; }
			var day = ev.target.closest('[data-jdp-day]');
			var act = ev.target.closest('[data-jdp]');
			if (day) { setVal(cur, day.getAttribute('data-jdp-day')); close(); return; }
			if (act) {
				var a = act.getAttribute('data-jdp'), v = pop._view;
				if (a === 'prev') { render(v[1] === 1 ? [v[0] - 1, 12] : [v[0], v[1] - 1]); }
				if (a === 'next') { render(v[1] === 12 ? [v[0] + 1, 1] : [v[0], v[1] + 1]); }
				if (a === 'today' || a === 'tomorrow') { var t = new Date(); if (a === 'tomorrow') { t.setDate(t.getDate() + 1); } if (t.getDay() === 5) { t.setDate(t.getDate() + 1); } setVal(cur, iso([t.getFullYear(), t.getMonth() + 1, t.getDate()])); close(); }
				if (a === 'clear') { setVal(cur, ''); close(); }
				return;
			}
			if (!pop.contains(ev.target) && (!cur || ev.target !== cur.text)) { close(); }
		});
		document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { close(); } });
		window.addEventListener('resize', close);
	})();

	/* ---- Checklist tasks: tick items, live progress, report after the last one ---- */
	document.addEventListener('change', function (ev) {
		var cb = ev.target.closest('[data-sap-check]');
		if (!cb) { return; }
		var box = cb.closest('[data-sap-checklist]');
		var id = box.getAttribute('data-sap-checklist');
		var li = cb.closest('li');
		cb.disabled = true;
		li.classList.toggle('is-done', cb.checked);
		post('task/' + id + '/check', { i: Number(cb.getAttribute('data-sap-check')), done: cb.checked }).then(function (res) {
			cb.disabled = false;
			var fa = function (n) { return String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); };
			box.querySelector('[data-sap-check-count]').textContent = fa(res.done) + ' از ' + fa(res.total);
			box.querySelector('[data-sap-check-bar]').style.width = res.pct + '%';
			box.querySelector('[data-sap-check-pct]').textContent = fa(res.pct) + '٪';
			box.classList.toggle('is-complete', !!res.all);
			var card = box.closest('[data-sap-mytask]');
			if (card) {
				var f = card.querySelector('[data-sap-my-report]');
				if (f && f.result && (!f.result.value.trim() || /^[✔✖] /.test(f.result.value.trim()))) { f.result.value = res.report; }
				if (res.all && f) {
					f.hidden = false;
					toast('همه موارد انجام شد! 🎉 حالا گزارش کار را ثبت کن.');
					setTimeout(function () { f.scrollIntoView({ behavior: 'smooth', block: 'center' }); f.result.focus(); }, 250);
				}
			} else if (res.all) {
				toast('همه موارد چک‌لیست تیک خورد.');
			}
		}).catch(function (e) { cb.disabled = false; cb.checked = !cb.checked; li.classList.toggle('is-done', cb.checked); toast(e.message, true); });
	});

	/* ---- Checklist field in task forms: rows (item + own date), switch, AI fill ---- */
	(function () {
		var parse = function (txt) {
			return String(txt || '').split(/\n/).map(function (l) {
				var m = l.match(/^(.*?)\s*\|\s*(\d{4}-\d{2}-\d{2})\s*$/);
				return m ? { t: m[1].trim(), due: m[2] } : { t: l.trim(), due: '' };
			}).filter(function (r) { return r.t; });
		};
		var count = function (fl) {
			var n = parse(fl.querySelector('[data-sap-check-text]').value).length;
			fl.querySelector('[data-sap-check-n]').textContent = n ? n.toLocaleString('fa-IR') + ' مورد' : '';
		};
		var sync = function (fl) {
			var lines = [];
			fl.querySelectorAll('.sap-ci-row').forEach(function (r) {
				var t = r.querySelector('[data-ci-t]').value.replace(/\|/g, '/').trim();
				var d = r.querySelector('[data-ci-due]').value;
				if (t) { lines.push(t + (d ? ' | ' + d : '')); }
			});
			fl.querySelector('[data-sap-check-text]').value = lines.join('\n');
			count(fl);
		};
		var row = function (r) {
			var el = document.createElement('div');
			el.className = 'sap-ci-row';
			el.innerHTML = '<span class="sap-ci-n"></span><input type="text" data-ci-t placeholder="مثلاً: محصول ۱ — پاشنه کش فلزی"><input type="date" data-ci-due placeholder="تاریخ (اختیاری)"><button type="button" class="sap-ci-rm" data-ci-rm aria-label="حذف">×</button>';
			el.querySelector('[data-ci-t]').value = r ? r.t : '';
			el.querySelector('[data-ci-due]').value = r ? r.due : '';
			return el;
		};
		var number = function (fl) { fl.querySelectorAll('.sap-ci-n').forEach(function (n, i) { n.textContent = (i + 1).toLocaleString('fa-IR'); }); };
		var render = function (fl) {
			var box = fl.querySelector('[data-sap-ci-rows]');
			var ta = fl.querySelector('[data-sap-check-text]');
			if (!box) { return; }
			box.innerHTML = '';
			var rows = parse(ta.value);
			(rows.length ? rows : [null]).forEach(function (r) { box.appendChild(row(r)); });
			var add = document.createElement('div');
			add.className = 'sap-ci-foot';
			add.innerHTML = '<button type="button" class="sap-linkbtn" data-ci-add>+ افزودن مورد</button><button type="button" class="sap-linkbtn" data-ci-all>یک تاریخ برای همه</button><small class="sap-muted">Enter = مورد بعدی · چند خط را یک‌جا Paste کنید</small>';
			box.appendChild(add);
			box.hidden = false;
			ta.hidden = true;
			number(fl);
			count(fl);
		};
		var setOn = function (fl, on) {
			fl.classList.toggle('is-on', on);
			fl.querySelector('[data-sap-check-toggle]').checked = on;
			fl.querySelector('.sap-check-items').hidden = !on;
			fl.querySelector('[data-sap-check-text]').disabled = !on;
		};
		document.querySelectorAll('[data-sap-check-field]').forEach(render);
		document.addEventListener('sap:content', function (ev) { ev.detail.querySelectorAll('[data-sap-check-field]').forEach(render); });
		document.addEventListener('change', function (ev) {
			var tg = ev.target.closest('[data-sap-check-toggle]');
			if (tg) {
				var fl = tg.closest('[data-sap-check-field]');
				setOn(fl, tg.checked);
				var first = fl.querySelector('[data-ci-t]');
				if (tg.checked && first) { first.focus(); }
				return;
			}
			var d = ev.target.closest('[data-ci-due]');
			if (d) { sync(d.closest('[data-sap-check-field]')); }
		});
		document.addEventListener('input', function (ev) {
			var t = ev.target.closest('[data-ci-t]');
			if (t) { sync(t.closest('[data-sap-check-field]')); }
		});
		document.addEventListener('paste', function (ev) {
			var t = ev.target.closest && ev.target.closest('[data-ci-t]');
			if (!t) { return; }
			var txt = (ev.clipboardData || window.clipboardData).getData('text');
			if (txt.indexOf('\n') === -1) { return; }
			ev.preventDefault();
			var fl = t.closest('[data-sap-check-field]');
			var cur = t.closest('.sap-ci-row');
			var lines = txt.split(/\r?\n/).map(function (l) { return l.replace(/^\s*(?:[-•*]|\d+[.)\-])\s*/, '').trim(); }).filter(Boolean);
			t.value = lines.shift() || t.value;
			lines.forEach(function (l) { var r = row({ t: l, due: '' }); cur.after(r); cur = r; });
			number(fl);
			sync(fl);
		});
		document.addEventListener('keydown', function (ev) {
			var t = ev.target.closest && ev.target.closest('[data-ci-t]');
			if (!t || ev.key !== 'Enter') { return; }
			ev.preventDefault();
			var fl = t.closest('[data-sap-check-field]');
			var r = row(null);
			t.closest('.sap-ci-row').after(r);
			number(fl);
			r.querySelector('[data-ci-t]').focus();
		});
		document.addEventListener('click', function (ev) {
			var rm = ev.target.closest('[data-ci-rm]');
			var ad = ev.target.closest('[data-ci-add]');
			var al = ev.target.closest('[data-ci-all]');
			if (rm || ad || al) {
				ev.preventDefault();
				var fl = ev.target.closest('[data-sap-check-field]');
				var box = fl.querySelector('[data-sap-ci-rows]');
				if (rm) {
					var r0 = rm.closest('.sap-ci-row');
					if (box.querySelectorAll('.sap-ci-row').length > 1) { r0.remove(); } else { r0.querySelector('[data-ci-t]').value = ''; r0.querySelector('[data-ci-due]').value = ''; r0.querySelector('[data-ci-due]').dispatchEvent(new Event('change', { bubbles: true })); }
				} else if (ad) {
					var nr = row(null);
					box.insertBefore(nr, box.querySelector('.sap-ci-foot'));
					nr.querySelector('[data-ci-t]').focus();
				} else {
					var firstDue = '';
					box.querySelectorAll('[data-ci-due]').forEach(function (d) { if (!firstDue && d.value) { firstDue = d.value; } });
					if (!firstDue) { toast('اول برای یک مورد تاریخ بگذارید؛ همان تاریخ روی همه می‌نشیند.', true); return; }
					sync(fl);
					var ta = fl.querySelector('[data-sap-check-text]');
					ta.value = parse(ta.value).map(function (r) { return r.t + ' | ' + firstDue; }).join('\n');
					render(fl);
					toast('تاریخ روی همه موارد گذاشته شد.');
					return;
				}
				number(fl);
				sync(fl);
				return;
			}
			var b = ev.target.closest('[data-sap-check-ai]');
			if (!b) { return; }
			ev.preventDefault();
			var form = b.closest('form');
			var ti = form.querySelector('[name="title"]');
			var no = form.querySelector('[name="notes"]');
			if (!ti || !ti.value.trim()) { toast('اول عنوان کار را بنویسید.', true); return; }
			b.disabled = true;
			b.classList.add('is-loading');
			post('task-checklist', { title: ti.value, notes: no ? no.value : '' }).then(function (res) {
				var fl = b.closest('[data-sap-check-field]');
				if (res.items.length) { fl.querySelector('[data-sap-check-text]').value = res.items.join('\n'); render(fl); }
				toast(res.msg, !res.items.length);
			}).catch(function (e) { toast(e.message, true); }).then(function () { b.disabled = false; b.classList.remove('is-loading'); });
		});
		window.sapChecklistFill = function (form, items) {
			var fl = form && form.querySelector('[data-sap-check-field]');
			if (!fl || !items || !items.length) { return false; }
			var ta = fl.querySelector('[data-sap-check-text]');
			if (ta.value.trim()) { return false; }			if (window.sapCkfMode && fl.closest('[data-sap-ckf]')) { window.sapCkfMode(fl.closest('[data-sap-ckf]'), 'hand'); }
			setOn(fl, true);
			ta.value = items.join('\n');
			render(fl);
			return true;
		};
	})();

	/* ---- Conversations (questions / requests): manager answers, member replies ---- */
	document.addEventListener('submit', function (ev) {
		var f = ev.target.closest('[data-sap-thread-form]');
		var rq = ev.target.closest('[data-sap-request-form]');
		if (!f && !rq) { return; }
		ev.preventDefault();
		var btn = ev.target.querySelector('button[type="submit"]');
		var text = ev.target.text.value.trim();
		if (!text) { return; }
		btn.disabled = true;
		var p;
		if (rq) {
			p = post('request', { title: rq.title.value, text: text });
		} else {
			var id = f.closest('[data-sap-thread]').getAttribute('data-sap-thread');
			p = 'answer' === f.getAttribute('data-sap-thread-form') ? post('question/' + id, { answer: text }) : post('thread/' + id + '/reply', { text: text });
		}
		p.then(function (res) {
			toast(res.msg);
			setTimeout(function () { location.reload(); }, 650);
		}).catch(function (e) { toast(e.message, true); btn.disabled = false; btn.classList.remove('is-loading'); });
	});

	/* ---- Project manager: filter the tracked tasks ---- */
	document.addEventListener('click', function (ev) {
		var b = ev.target.closest('[data-sap-pm-tab]');
		if (!b) { return; }
		var k = b.getAttribute('data-sap-pm-tab');
		var box = document.querySelector('[data-sap-pm-track]');
		if (!box) { return; }
		box.querySelectorAll('.sap-seg-mini [data-sap-pm-tab]').forEach(function (x) { x.classList.toggle('is-active', x.getAttribute('data-sap-pm-tab') === k); });
		box.querySelectorAll('.sap-pm-row').forEach(function (r) { r.hidden = k !== 'all' && r.getAttribute('data-bucket') !== k; });
		var dn = box.querySelector('[data-sap-pmp-done]');
		if (dn) { dn.open = k === 'done'; dn.hidden = k !== 'all' && k !== 'done'; }
	});
	if (/^#t-\d+$/.test(location.hash)) {
		var tr = document.querySelector(location.hash + '.sap-pm-row');
		if (tr) { tr.open = true; }
	}

	/* ---- Calendar: tick all / none people ---- */
	document.addEventListener('click', function (ev) {
		var b = ev.target.closest('[data-sap-cal-all]');
		if (!b) { return; }
		var on = b.getAttribute('data-sap-cal-all') === '1';
		b.closest('.sap-cal-people-list').querySelectorAll('input[type="checkbox"]').forEach(function (c) { c.checked = on; });
	});

	/* ---- Daily progress reports on a task ---- */
	document.addEventListener('change', function (ev) {
		var r = ev.target.closest('.sap-plog-state input');
		if (!r) { return; }
		var f = r.closest('[data-sap-plog-form]');
		var why = f.querySelector('[data-sap-plog-why]');
		var bl = f.querySelector('input[name="state"]:checked').value === 'blocked';
		why.hidden = !bl;
		why.required = bl;
		f.classList.toggle('is-blocked', bl);
		if (bl) { why.focus(); }
	});
	document.addEventListener('click', function (ev) {
		var b = ev.target.closest('[data-sap-plog-more]');
		if (!b) { return; }
		var l = b.previousElementSibling;
		if (l) { l.classList.remove('is-collapsed'); }
		b.remove();
	});
	document.addEventListener('change', function (ev) {
		var fi = ev.target.closest('[data-sap-plog-files]');
		if (!fi) { return; }
		var n = fi.closest('label').querySelector('[data-sap-plog-fn]');
		n.textContent = fi.files.length ? fi.files.length.toLocaleString('fa-IR') + ' فایل' : 'پیوست';
	});
	document.addEventListener('submit', function (ev) {
		var f = ev.target.closest('[data-sap-plog-form]');
		if (!f) { return; }
		ev.preventDefault();
		var id = f.closest('[data-sap-plog]').getAttribute('data-sap-plog');
		var btn = f.querySelector('button[type="submit"]');
		btn.disabled = true;
		var fi = f.querySelector('[data-sap-plog-files]');
		var big = fi && Array.prototype.some.call(fi.files, function (x) { return x.size > 8 * 1024 * 1024; });
		if (big) { toast('هر فایل حداکثر ۸ مگابایت.', true); btn.disabled = false; return; }
		var send;
		if (fi && fi.files.length) {
			var fd = new FormData();
			fd.append('text', f.text.value); fd.append('state', f.querySelector('input[name="state"]:checked').value); fd.append('why', f.why.value);
			Array.prototype.forEach.call(fi.files, function (x) { fd.append('files[]', x); });
			send = api('task/' + id + '/progress', { method: 'POST', body: fd });
		} else {
			send = post('task/' + id + '/progress', { text: f.text.value, state: f.querySelector('input[name="state"]:checked').value, why: f.why.value });
		}
		send.then(function (res) {
			toast(res.msg);
			setTimeout(function () { location.reload(); }, 700);
		}).catch(function (e) { toast(e.message, true); btn.disabled = false; btn.classList.remove('is-loading'); });
	});

	/* ---- Reminder: ask the person for a status report (notification + email) ---- */
	(function () {
		var pop = null;
		var close = function () { if (pop) { pop.remove(); pop = null; } };
		document.addEventListener('click', function (ev) {
			var b = ev.target.closest('[data-sap-nudge]');
			if (b) {
				ev.preventDefault();
				ev.stopPropagation();
				close();
				pop = document.createElement('div');
				pop.className = 'sap-nudge-pop';
				pop.innerHTML = '<b>📣 یادآوری به ' + (b.getAttribute('data-name') || 'مسئول') + '</b><small>اعلان در پنل و ایمیل می‌رود تا وضعیت این کار را گزارش کند.</small><textarea rows="3" placeholder="پیام کوتاه (اختیاری)؛ مثلاً: تا فردا ظهر وضعیت اینماد را بگو."></textarea><div><button type="button" class="sap-btn is-primary is-small" data-sap-nudge-send>ارسال یادآوری</button><button type="button" class="sap-btn is-ghost is-small" data-sap-nudge-cancel>انصراف</button></div>';
				document.body.appendChild(pop);
				var r = b.getBoundingClientRect();
				var left = Math.max(8, Math.min(r.right + window.scrollX - pop.offsetWidth, window.innerWidth - pop.offsetWidth - 8));
				var top = r.bottom + window.scrollY + 6;
				if (r.bottom + pop.offsetHeight + 12 > window.innerHeight && r.top > pop.offsetHeight + 12) { top = r.top + window.scrollY - pop.offsetHeight - 6; }
				pop.style.left = left + 'px';
				pop.style.top = top + 'px';
				pop._btn = b;
				pop.querySelector('textarea').focus();
				return;
			}
			if (!pop) { return; }
			if (ev.target.closest('[data-sap-nudge-cancel]')) { close(); return; }
			var send = ev.target.closest('[data-sap-nudge-send]');
			if (send) {
				var btn = pop._btn;
				send.disabled = true;
				send.classList.add('is-loading');
				post('task/' + btn.getAttribute('data-sap-nudge') + '/nudge', { note: pop.querySelector('textarea').value }).then(function (res) {
					toast(res.msg);
					close();
					btn.disabled = true;
					btn.textContent = '✓ یادآوری ارسال شد';
					var st = btn.parentNode.querySelector('[data-sap-nudge-state]');
					if (!st && !btn.parentNode.classList.contains('is-compact')) { st = document.createElement('small'); st.setAttribute('data-sap-nudge-state', ''); btn.parentNode.appendChild(st); }
					if (st) { st.textContent = 'آخرین یادآوری: ' + res.at + ' · منتظر پاسخ'; st.className = 'sap-nudge-state is-wait'; }
				}).catch(function (e) { toast(e.message, true); send.disabled = false; send.classList.remove('is-loading'); });
				return;
			}
			if (!pop.contains(ev.target)) { close(); }
		}, true);
		document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { close(); } });
	})();

	/* ---- Project form: SEO project or execution project ---- */
	document.addEventListener('change', function (ev) {
		var r = ev.target.closest('[data-sap-kind] input[name="kind"]');
		if (!r) { return; }
		var f = r.closest('form');
		var ops = r.value === 'ops';
		f.querySelectorAll('[data-sap-seo-only]').forEach(function (el) { el.hidden = ops; });
		f.querySelectorAll('[data-sap-ops-only]').forEach(function (el) { el.hidden = !ops; });
		var site = f.querySelector('input[name="site_url"]');
		if (site) { site.required = !ops; }
	});

	/* ---- Coordinator desk: panes, triage (delegate / own), bulk, follow-up ---- */
	(function () {
		if (!document.querySelector('.sap-coord-pane')) { return; }
		var showPane = function (k, filter) {
			document.querySelectorAll('.sap-coord-pane').forEach(function (p) { p.hidden = p.getAttribute('data-pane') !== k; });
			document.querySelectorAll('.sap-coord-tabs [data-sap-coord-pane]').forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-sap-coord-pane') === k); });
			if (filter) { var t = document.querySelector('[data-sap-follow-tab="' + filter + '"]'); if (t) { t.click(); } }
		};
		var nextCard = function (card) {
			var n = card.nextElementSibling;
			fadeOut(card);
			setTimeout(function () {
				if (!document.querySelector('[data-sap-tri]:not(.is-leaving)')) { location.reload(); return; }
				if (n && n.matches('[data-sap-tri]')) { n.scrollIntoView({ behavior: 'smooth', block: 'center' }); var b = n.querySelector('[data-sap-tri-mode="delegate"]'); if (b) { b.focus(); } }
			}, 300);
		};
		var picked = function () { return Array.prototype.slice.call(document.querySelectorAll('.sap-tri-pick:checked')).map(function (c) { return c.value; }); };
		var countPicked = function () { var n = document.querySelector('[data-sap-tri-n]'); if (n) { n.textContent = picked().length.toLocaleString('fa-IR'); } };
		if (/^#f-\d+$/.test(location.hash)) { showPane('follow'); var fr = document.querySelector(location.hash); if (fr) { fr.open = true; fr.scrollIntoView({ block: 'center' }); } }
		document.addEventListener('click', function (ev) {
			var pb = ev.target.closest('[data-sap-coord-pane]');
			if (pb) { ev.preventDefault(); showPane(pb.getAttribute('data-sap-coord-pane'), pb.getAttribute('data-filter')); return; }
			var md = ev.target.closest('[data-sap-tri-mode]');
			if (md) {
				var card = md.closest('[data-sap-tri]');
				var mode = md.getAttribute('data-sap-tri-mode');
				card.querySelectorAll('[data-sap-tri-form]').forEach(function (f) { f.hidden = f.getAttribute('data-sap-tri-form') !== mode ? true : !f.hidden; });
				card.querySelectorAll('[data-sap-tri-mode]').forEach(function (b) { b.classList.toggle('is-on', b === md && !card.querySelector('[data-sap-tri-form="' + mode + '"]').hidden); });
				var first = card.querySelector('[data-sap-tri-form="' + mode + '"] select, [data-sap-tri-form="' + mode + '"] [data-day]');
				if (first) { first.focus(); }
				return;
			}
			var day = ev.target.closest('.sap-load [data-day]');
			if (day) {
				var f = day.closest('form');
				var inp = f.querySelector('input[name="start_date"]');
				inp.value = day.getAttribute('data-day');
				if (inp._jdp) { inp._jdp.hidden.dispatchEvent(new Event('change')); inp._jdp.text.value = day.getAttribute('title').split(' · ')[0]; }
				day.parentNode.querySelectorAll('button').forEach(function (b) { b.classList.toggle('is-sel', b === day); });
				return;
			}
			var tf = ev.target.closest('[data-sap-follow-tab]');
			if (tf) {
				var k = tf.getAttribute('data-sap-follow-tab');
				document.querySelectorAll('[data-sap-follow-tab]').forEach(function (b) { b.classList.toggle('is-active', b === tf); });
				document.querySelectorAll('.sap-follow').forEach(function (r) {
					var st = r.getAttribute('data-state');
					r.hidden = !(k === 'all' || (k === 'need' ? r.getAttribute('data-need') === '1' : st === k));
				});
				return;
			}
			var bg = ev.target.closest('[data-sap-bulk-go]');
			if (bg) {
				var ids = picked();
				var who = document.querySelector('[data-sap-bulk-who]').value;
				var due = document.querySelector('[data-sap-bulk-due]').value;
				if (!ids.length) { toast('اول کارها را تیک بزنید.', true); return; }
				if (!who || !due) { toast('مسئول و ددلاین را انتخاب کنید.', true); return; }
				bg.disabled = true;
				post('coord/bulk', { ids: ids, assignee: who, due_date: due }).then(function (res) { toast(res.msg); setTimeout(function () { location.reload(); }, 800); }).catch(function (e) { toast(e.message, true); bg.disabled = false; bg.classList.remove('is-loading'); });
			}
		});
		document.addEventListener('change', function (ev) {
			if (ev.target.closest('[data-sap-tri-all]')) { document.querySelectorAll('.sap-tri-pick').forEach(function (c) { c.checked = ev.target.checked; }); countPicked(); return; }
			if (ev.target.closest('.sap-tri-pick')) { countPicked(); return; }
			var au = ev.target.closest('[data-sap-coord-auto]');
			if (au) { post('coord/auto', { on: au.checked }).then(function (res) { toast(res.msg); }).catch(function (e) { toast(e.message, true); au.checked = !au.checked; }); }
		});
		document.addEventListener('submit', function (ev) {
			var f = ev.target.closest('[data-sap-tri-form], [data-sap-follow-form]');
			if (!f) { return; }
			ev.preventDefault();
			var btn = f.querySelector('button[type="submit"]');
			btn.disabled = true;
			var fail = function (e) { toast(e.message, true); btn.disabled = false; btn.classList.remove('is-loading'); };
			if (f.hasAttribute('data-sap-follow-form')) {
				post('coord/follow', { task_id: f.getAttribute('data-sap-follow-form'), text: f.text.value }).then(function (res) { toast(res.msg); setTimeout(function () { location.hash = 'f-' + f.getAttribute('data-sap-follow-form'); location.reload(); }, 600); }).catch(fail);
				return;
			}
			var card = f.closest('[data-sap-tri]');
			var id = card.getAttribute('data-sap-tri');
			var p;
			if (f.getAttribute('data-sap-tri-form') === 'delegate') {
				var cl = f.querySelector('[data-sap-check-text]');
				var hc = f.querySelector('[data-sap-check-toggle]');
				p = post('coord/delegate', { task_id: id, assignee: f.assignee.value, due_date: f.due_date.value, notes: f.notes.value, checklist_sent: 1, has_checklist: hc && hc.checked ? 1 : 0, checklist: cl ? cl.value : '' });
			} else {
				p = post('coord/plan', { task_id: id, start_date: f.start_date.value, due_date: f.due_date.value });
			}
			p.then(function (res) { toast(res.msg); nextCard(card); }).catch(fail);
		});
	})();

	/* ---- Conversation with the client on a task (shown to the client in Pilot) ---- */
	document.addEventListener('input', function (ev) {
		var ta = ev.target.closest && ev.target.closest('[data-sap-ct-text]');
		if (!ta) { return; }
		ta.style.height = 'auto';
		ta.style.height = Math.min(200, ta.scrollHeight) + 'px';
		var b = ta.parentNode.querySelector('[data-sap-ct-send]');
		if (b) { b.disabled = !ta.value.trim(); }
	});
	document.addEventListener('keydown', function (ev) {
		var ta = ev.target.closest && ev.target.closest('[data-sap-ct-text]');
		if (ta && 'Enter' === ev.key && (ev.ctrlKey || ev.metaKey)) {
			ev.preventDefault();
			var b = ta.parentNode.querySelector('[data-sap-ct-send]');
			if (b && !b.disabled) { b.click(); }
		}
	});
	document.addEventListener('click', function (ev) {
		var b = ev.target.closest('[data-sap-ct-send]');
		if (!b) { return; }
		ev.preventDefault();
		var box = b.closest('[data-sap-ct]');
		var ta = box.querySelector('[data-sap-ct-text]');
		var text = ta.value.trim();
		if (!text) { ta.focus(); return; }
		b.disabled = true;
		post('client-talk/' + box.getAttribute('data-sap-ct'), { text: text }).then(function (res) {
			var list = box.querySelector('[data-sap-ct-list]');
			var empty = list.querySelector('[data-sap-ct-empty]');
			if (empty) { empty.remove(); }
			list.insertAdjacentHTML('beforeend', res.html);
			ta.value = '';
			ta.style.height = 'auto';
			var warn = box.querySelector('summary .is-warn');
			if (warn) { warn.remove(); }
			toast(res.msg);
		}).catch(function (e) { toast(e.message, true); b.disabled = false; });
	});

	/* ---- Desk: approve or decline a client's request ---- */
	document.addEventListener('click', function (ev) {
		var b = ev.target.closest('[data-sap-creq="approve"], [data-sap-creq="decline"]');
		if (!b) { return; }
		ev.preventDefault();
		var card = b.closest('article[data-sap-creq]');
		var data = { do: b.getAttribute('data-sap-creq') };
		card.querySelectorAll('[data-sap-creq-field]').forEach(function (f) { data[f.getAttribute('data-sap-creq-field')] = f.value; });
		if ('approve' === data.do && (!data.assignee || '0' === data.assignee)) {
			toast('مسئول کار را انتخاب کنید.', true);
			card.querySelector('[data-sap-creq-field="assignee"]').focus();
			return;
		}
		if ('decline' === data.do) {
			if (!String(data.note || '').trim()) {
				toast('دلیل رد را در «پیام به کارفرما» بنویسید؛ کارفرما همین را می‌بیند.', true);
				card.querySelector('[data-sap-creq-field="note"]').focus();
				return;
			}
			if (!window.confirm('این درخواست رد شود؟ پیام شما برای کارفرما فرستاده می‌شود.')) { return; }
		}
		b.disabled = true;
		post('client-request/' + card.getAttribute('data-sap-creq'), data).then(function (res) {
			toast(res.msg);
			fadeOut(card);
			setTimeout(function () { card.remove(); }, 420);
		}).catch(function (e) { toast(e.message, true); b.disabled = false; });
	});

	/* ---- Project assistant (project manager chat about the tasks of a project) ---- */
	(function () {
		var box = document.querySelector('[data-sap-assist]');
		if (!box) { return; }
		var pid = box.getAttribute('data-sap-assist');
		var log = box.querySelector('[data-sap-assist-log]');
		var form = box.querySelector('[data-sap-assist-form]');
		var starts = box.querySelector('[data-sap-assist-starts]');
		var clear = box.querySelector('[data-sap-assist-clear]');
		var tpl = box.querySelector('[data-sap-assist-users]');
		var busy = false;
		function e(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML.replace(/"/g, '&quot;'); }
		function bottom() { log.scrollTop = log.scrollHeight; }
		function card(s) {
			var users = tpl ? tpl.innerHTML : '';
			var el = document.createElement('form');
			el.className = 'sap-assist-sug';
			el.innerHTML = '<p class="sap-assist-sug-tag">✨ پیشنهاد کار تازه</p>' +
				'<input type="text" name="title" required maxlength="190" value="' + e(s.title) + '" aria-label="عنوان کار">' +
				'<textarea name="notes" rows="2" placeholder="شرح کار" aria-label="شرح کار">' + e(s.notes) + '</textarea>' +
				'<div class="sap-assist-sug-row"><label>مسئول<select name="assignee">' + users + '</select></label><label>ددلاین<input type="date" name="due_date" value="' + e(s.due) + '"></label></div>' +
				(s.why ? '<p class="sap-assist-sug-why">' + e(s.why) + '</p>' : '') +
				'<div class="sap-assist-sug-acts"><button type="submit" class="sap-btn is-primary is-small">+ ایجاد کار</button><button type="button" class="sap-btn is-ghost is-small" data-sap-assist-skip>لازم نیست</button></div>';
			var sel = el.querySelector('select');
			if (sel) { sel.value = String(s.assignee || 0); if (!sel.value) { sel.value = '0'; } }
			return el;
		}
		function ask(q) {
			q = (q || '').trim();
			if (!q || busy) { return; }
			busy = true;
			if (starts) { starts.hidden = true; }
			box.classList.add('is-open');
			log.insertAdjacentHTML('beforeend', '<div class="sap-assist-msg is-me"><p>' + e(q) + '</p></div><div class="sap-assist-msg is-bot is-typing" data-sap-assist-typing><p class="sap-typing"><i></i><i></i><i></i> در حال بررسی کارهای پروژه…</p></div>');
			bottom();
			var btn = form.querySelector('button[type="submit"]');
			btn.disabled = true;
			post('pm-assist/' + pid, { question: q }).then(function (res) {
				var typing = log.querySelector('[data-sap-assist-typing]');
				var msg = document.createElement('div');
				msg.className = 'sap-assist-msg is-bot';
				msg.innerHTML = res.html || '<p>' + e(res.answer) + '</p>';
				(res.suggest || []).forEach(function (s) { msg.appendChild(card(s)); });
				if (res.followups && res.followups.length) {
					var f = document.createElement('div');
					f.className = 'sap-assist-starts is-follow';
					f.innerHTML = res.followups.map(function (x) { return '<button type="button" class="sap-chip" data-sap-assist-ask="' + e(x) + '">' + e(x) + '</button>'; }).join('');
					msg.appendChild(f);
				}
				typing.replaceWith(msg);
				if (clear) { clear.hidden = false; }
				bottom();
			}).catch(function (err) {
				var typing = log.querySelector('[data-sap-assist-typing]');
				if (typing) { typing.outerHTML = '<div class="sap-assist-msg is-bot is-err"><p>⚠️ ' + e(err.message) + '</p></div>'; }
			}).then(function () { busy = false; btn.disabled = false; });
		}
		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			var ta = form.querySelector('textarea');
			ask(ta.value);
			ta.value = '';
			ta.style.height = '';
		});
		var ta = form.querySelector('textarea');
		ta.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && !ev.shiftKey) { ev.preventDefault(); form.requestSubmit(); } });
		ta.addEventListener('input', function () { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 140) + 'px'; });
		box.addEventListener('click', function (ev) {
			var a = ev.target.closest('[data-sap-assist-ask]');
			var skip = ev.target.closest('[data-sap-assist-skip]');
			var ref = ev.target.closest('[data-sap-assist-ref]');
			if (a) { ask(a.getAttribute('data-sap-assist-ask')); return; }
			if (skip) { fadeOut(skip.closest('.sap-assist-sug')); return; }
			if (ref) {
				var row = document.getElementById('t-' + ref.getAttribute('data-sap-assist-ref'));
				if (!row) { return; }
				ev.preventDefault();
				if (row.hidden || row.closest('[hidden]')) { var all = document.querySelector('[data-sap-pm-tab="all"]'); if (all) { all.click(); } }
				var done = row.closest('details[data-sap-pmp-done]');
				if (done) { done.open = true; }
				row.open = true;
				row.scrollIntoView({ behavior: 'smooth', block: 'center' });
				row.classList.add('is-flash');
				setTimeout(function () { row.classList.remove('is-flash'); }, 1800);
			}
			if (ev.target.closest('[data-sap-assist-clear]')) {
				post('pm-assist/' + pid, { clear: true }).then(function () {
					log.innerHTML = '';
					clear.hidden = true;
					if (starts) { starts.hidden = false; }
					box.classList.remove('is-open');
				});
			}
		});
		box.addEventListener('submit', function (ev) {
			var f = ev.target.closest('.sap-assist-sug');
			if (!f) { return; }
			ev.preventDefault();
			var b = f.querySelector('button[type="submit"]');
			b.disabled = true;
			post('pm-assist/' + pid + '/create', {
				title: f.elements.title.value, notes: f.elements.notes.value,
				assignee: f.elements.assignee ? f.elements.assignee.value : 0, due_date: f.elements.due_date.value
			}).then(function (res) {
				toast(res.msg);
				f.classList.add('is-done');
				var tt = f.elements.title.value;
				f.innerHTML = '<p>✓ ' + e(tt) + ' — ' + e(res.msg) + '</p>';
			}).catch(function (err) { toast(err.message, true); b.disabled = false; });
		}, true);
		bottom();
	})();

	/* ---- Focus form: pages picker, live counter; measure refresh; «my view» ---- */
	(function () {
		function e(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML.replace(/"/g, '&quot;'); }
		var fa = function (n) { return Number(n || 0).toLocaleString('fa-IR'); };
		document.querySelectorAll('[data-sap-ff]').forEach(function (form) {
			var pid = form.getAttribute('data-sap-ff');
			var live = form.querySelector('[data-sap-ff-live]');
			var box = form.querySelector('[data-sap-ff-pages]');
			var q = form.querySelector('[data-sap-ff-q]');
			var res = form.querySelector('[data-sap-ff-results]');
			var filt = form.querySelector('[data-sap-ff-filter]');
			var hint = form.querySelector('[data-sap-ff-hint]');
			var tgt = form.querySelector('[data-sap-ff-target]');
			var timer, qtimer, lastClicks = null;
			function collect() {
				var cats = {};
				form.querySelectorAll('input[name="scope_cats[]"]:checked').forEach(function (c) { cats[c.value] = false; });
				form.querySelectorAll('input[name="scope_withp[]"]:checked').forEach(function (c) { if (c.value in cats) { cats[c.value] = true; } });
				var pages = Array.prototype.map.call(form.querySelectorAll('input[name="scope_pages[]"]'), function (i) { return i.value; });
				var pat = form.querySelector('[data-sap-ff-pat]');
				return { cats: cats, pages: pages, patterns: pat ? pat.value : '' };
			}
			function refresh() {
				clearTimeout(timer);
				timer = setTimeout(function () {
					var d = collect();
					if (!Object.keys(d.cats).length && !d.pages.length && !d.patterns.trim()) {
						live.innerHTML = '<span class="sap-muted">صفحه‌ها را انتخاب کنید تا تعداد و کلیک فعلی‌شان اینجا دیده شود.</span>';
						return;
					}
					live.innerHTML = '<span class="sap-muted">در حال شمارش…</span>';
					post('focus-preview/' + pid, d).then(function (r) {
						lastClicks = r.clicks;
						live.innerHTML = '<b>' + fa(r.pages) + ' صفحه</b> · ' + fa(r.clicks) + ' کلیک و ' + fa(r.impr) + ' نمایش در ۲۸ روز' + (r.range ? ' <span class="sap-muted">(' + e(r.range) + '، آخرین همگام‌سازی)</span>' : '');
						suggest();
					}).catch(function (er) { live.textContent = er.message; });
				}, 350);
			}
			function suggest() {
				if (!hint || lastClicks === null) { return; }
				var m = form.querySelector('input[name="kpi_metric"]:checked');
				if (m && m.value !== 'clicks') { hint.textContent = ''; return; }
				hint.innerHTML = lastClicks ? 'پیشنهاد واقع‌بینانه برای ۳ ماه: <a href="#" data-sap-ff-use="' + Math.round(lastClicks * 1.3) + '">' + fa(Math.round(lastClicks * 1.3)) + '</a> (۳۰٪ رشد)' : '';
			}
			form.addEventListener('change', function (ev) {
				var t = ev.target;
				if (t.name === 'scope_withp[]' && t.checked) {
					var main = t.closest('.sap-ff-cat').querySelector('input[name="scope_cats[]"]');
					if (main) { main.checked = true; }
				}
				if (t.name === 'scope_cats[]' && !t.checked) {
					var w = t.closest('.sap-ff-cat').querySelector('input[name="scope_withp[]"]');
					if (w) { w.checked = false; }
				}
				if (/^scope_|url_patterns/.test(t.name || '') || t.hasAttribute('data-sap-ff-pat')) { refresh(); }
				if (t.name === 'kpi_metric') { suggest(); }
			});
			form.addEventListener('input', function (ev) { if (ev.target.hasAttribute('data-sap-ff-pat')) { refresh(); } });
			form.addEventListener('click', function (ev) {
				var rm = ev.target.closest('[data-sap-ff-rm]');
				var add = ev.target.closest('[data-sap-ff-add]');
				var use = ev.target.closest('[data-sap-ff-use]');
				if (rm) { rm.parentNode.remove(); refresh(); }
				if (use) { ev.preventDefault(); tgt.value = use.getAttribute('data-sap-ff-use'); }
				if (add) {
					var u = add.getAttribute('data-sap-ff-add');
					if (!box.querySelector('input[value="' + u.replace(/"/g, '\\"') + '"]')) {
						box.insertAdjacentHTML('beforeend', '<span class="sap-ff-page"><input type="hidden" name="scope_pages[]" value="' + e(u) + '">' + e(add.getAttribute('data-title')) + '<button type="button" data-sap-ff-rm aria-label="حذف">×</button></span>');
						refresh();
					}
					add.classList.add('is-added');
				}
			});
			if (filt) {
				filt.addEventListener('input', function () {
					var v = filt.value.trim().replace(/ي/g, 'ی').replace(/ك/g, 'ک').toLowerCase();
					form.querySelectorAll('.sap-ff-cat').forEach(function (c) { c.hidden = v && c.getAttribute('data-name').indexOf(v) < 0; });
				});
			}
			if (q) {
				q.addEventListener('input', function () {
					clearTimeout(qtimer);
					var v = q.value.trim();
					if (v.length < 2) { res.hidden = true; return; }
					qtimer = setTimeout(function () {
						api('focus-pages/' + pid + '?q=' + encodeURIComponent(v)).then(function (r) {
							res.hidden = false;
							res.innerHTML = r.items.length ? r.items.map(function (it) {
								return '<button type="button" data-sap-ff-add="' + e(it.url) + '" data-title="' + e(it.title) + '"><b>' + e(it.title) + '</b><small>' + e(it.type) + (it.clicks ? ' · ' + fa(it.clicks) + ' کلیک' : '') + '</small></button>';
							}).join('') : '<p class="sap-muted sap-small">صفحه‌ای پیدا نشد.</p>';
						});
					}, 300);
				});
				q.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); } });
				document.addEventListener('click', function (ev) { if (!ev.target.closest('.sap-ff-search')) { res.hidden = true; } });
			}
			refresh();
		});
		document.addEventListener('click', function (ev) {
			var b = ev.target.closest('[data-sap-focus-measure]');
			if (!b) { return; }
			b.disabled = true;
			b.lastChild.textContent = ' در حال سنجش…';
			post('focus-measure/' + b.getAttribute('data-sap-focus-measure'), {}).then(function (r) { toast(r.msg); setTimeout(function () { location.reload(); }, 600); }).catch(function (er) { toast(er.message, true); b.disabled = false; });
		});
		var fv = document.querySelector('[data-sap-fv]');
		if (fv) {
			var f = fv.querySelector('[data-sap-fv-form]');
			f.addEventListener('submit', function (ev) {
				ev.preventDefault();
				var ta = f.querySelector('textarea'), btn = f.querySelector('button');
				btn.disabled = true;
				var list = fv.querySelector('[data-sap-fv-list]');
				list.insertAdjacentHTML('afterbegin', '<div class="sap-fv is-typing" data-sap-fv-wait><p class="sap-typing"><i></i><i></i><i></i> در حال سنجیدن دیدگاه با داده پروژه…</p></div>');
				post('focus-view/' + fv.getAttribute('data-sap-fv'), { text: ta.value }).then(function (r) {
					fv.querySelector('[data-sap-fv-wait]').outerHTML = r.html;
					ta.value = '';
				}).catch(function (er) {
					var w = fv.querySelector('[data-sap-fv-wait]'); if (w) { w.remove(); }
					toast(er.message, true);
				}).then(function () { btn.disabled = false; });
			});
		}
	})();

	/* ---- Update strategy: analysis, filters, add to the calendar, ready texts ---- */
	(function () {
		var root = document.querySelector('[data-sap-upd]');
		if (!root) { return; }
		var pid = root.getAttribute('data-sap-upd');
		var rows = Array.prototype.slice.call(root.querySelectorAll('.sap-upd-row'));
		var more = root.querySelector('[data-sap-upd-more]');
		var play = '', all = false;
		var filter = function () {
			var sel = root.querySelector('[data-sap-upd-type]'), type = sel ? sel.value : '', n = 0, any = play || type;
			rows.forEach(function (r) {
				var ok = r.isConnected && (!play || r.getAttribute('data-play') === play) && (!type || r.getAttribute('data-type') === type);
				r.hidden = !ok || (!any && !all && r.classList.contains('is-more'));
				if (ok) { n++; }
			});
			if (more) { more.hidden = !!any || all; }
			root.querySelector('[data-sap-upd-none]').hidden = n > 0;
		};
		var add = function (data) {
			data.period = data.period || root.getAttribute('data-period');
			return post('upd/' + pid + '/add', data);
		};
		var added = function (row) {
			row.open = false;
			row.classList.remove('is-top');
			row.classList.add('is-added');
			row.querySelector('.sap-upd-gain').innerHTML = '<small class="is-ok">به تقویم اضافه شد</small>';
			var acts = row.querySelector('[data-sap-upd-add]');
			if (acts) { acts.remove(); }
		};
		root.addEventListener('click', function (ev) {
			var t = ev.target, b;
			if ((b = t.closest('[data-sap-upd-refresh]'))) {
				busy(b, 'در حال خواندن داده‌ها…');
				post('upd/' + pid + '/refresh', {}).then(function (r) { toast(r.msg); setTimeout(function () { location.reload(); }, 700); }).catch(function (e) { toast(e.message, true); idle(b); });
			} else if ((b = t.closest('[data-sap-upd-play]'))) {
				play = b.getAttribute('data-sap-upd-play');
				root.querySelectorAll('[data-sap-upd-play]').forEach(function (x) { x.classList.toggle('is-active', x === b); x.setAttribute('aria-pressed', x === b); });
				filter();
			} else if (more && t.closest('[data-sap-upd-more]')) {
				all = true;
				filter();
			} else if ((b = t.closest('[data-sap-upd-add]'))) {
				var row = b.closest('.sap-upd-row');
				busy(b);
				add({ url: row.getAttribute('data-url') }).then(function (r) { toast(r.msg); added(row); }).catch(function (e) { toast(e.message, true); idle(b); });
			} else if ((b = t.closest('[data-sap-upd-bulk]'))) {
				var list = Array.prototype.slice.call(root.querySelectorAll('.sap-upd-row.is-top')), left = list.length;
				busy(b);
				var next = function () { // One by one: each addition writes the calendar and its sheet.
					var r = list.shift();
					if (!r) { toast(left.toLocaleString('fa-IR') + ' صفحه به تقویم اضافه شد'); setTimeout(function () { location.reload(); }, 800); return; }
					add({ url: r.getAttribute('data-url') }).then(function () { added(r); next(); }).catch(function (e) { toast(e.message, true); idle(b); });
				};
				next();
			} else if ((b = t.closest('[data-sap-upd-ai]'))) {
				var card = b.closest('.sap-upd-row'), box = card.querySelector('[data-sap-upd-ai-box]');
				busy(b, 'در حال نوشتن…');
				post('upd/' + pid + '/ai', { url: card.getAttribute('data-url') }).then(function (r) {
					box.innerHTML = r.html;
					var ta = card.querySelector('[data-sap-upd-todo]');
					if (ta && r.lines && r.lines.length) { ta.value = ta.value.replace(/\n+■ متن‌های آماده[\s\S]*$/, '').replace(/\s+$/, '') + '\n\n■ متن‌های آماده\n- ' + r.lines.join('\n- '); }
					idle(b);
				}).catch(function (e) { toast(e.message, true); idle(b); });
			} else if ((b = t.closest('.sap-upd-ai [data-sap-copy]')) && navigator.clipboard) {
				navigator.clipboard.writeText(b.textContent.trim()).then(function () { toast('کپی شد'); });
			}
		});
		root.addEventListener('change', function (ev) { if (ev.target.matches('[data-sap-upd-type]')) { filter(); } });
		root.addEventListener('submit', function (ev) {
			var f = ev.target.closest('[data-sap-upd-form]');
			if (!f) { return; }
			ev.preventDefault();
			var d = {}, b = f.querySelector('button[type="submit"]');
			Array.prototype.forEach.call(f.elements, function (el) { if (el.name) { d[el.name] = el.value; } });
			busy(b);
			add(d).then(function (r) { toast(r.msg); idle(b); added(f.closest('.sap-upd-row')); }).catch(function (e) { toast(e.message, true); idle(b); });
		});
	})();

	/* ---- Content calendar: refresh results from Search Console ---- */
	document.addEventListener('click', function (ev) {
		var b = ev.target.closest('[data-sap-track]');
		if (!b) { return; }
		b.disabled = true;
		post('track/' + b.getAttribute('data-sap-track'), { period: b.getAttribute('data-period') }).then(function (r) { toast(r.msg); setTimeout(function () { location.reload(); }, 900); }).catch(function (e) { toast(e.message, true); b.disabled = false; });
	});
	/* ---- Monthly slots: pick the page / keyword, «my view», AI plan, commit ---- */
	(function () {
		var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
		var fa = function (n) { return String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); };
		document.querySelectorAll('[data-sap-slots]').forEach(function (root) {
			var pid = root.getAttribute('data-sap-slots');
			var kind = root.getAttribute('data-kind');
			root.querySelectorAll('[data-sap-pgpick]').forEach(function (pick) {
				var q = pick.querySelector('[data-sap-pick-q]');
				var list = pick.querySelector('[data-sap-pgpick-list]');
				var chosen = pick.querySelector('[data-sap-pgpick-chosen]');
				var url = pick.querySelector('[data-sap-pick-url]');
				var form = pick.closest('form');
				var type = '';
				var timer = null;
				var seq = 0;
				var items = [];
				var active = -1;
				var render = function () {
					if (!items.length) { list.innerHTML = '<li class="is-empty">صفحه‌ای پیدا نشد؛ آدرس کامل را بنویسید و Enter بزنید.</li>'; list.hidden = false; return; }
					list.innerHTML = items.map(function (p, i) {
						return '<li role="option" data-i="' + i + '" class="' + (i === active ? 'is-active' : '') + (p.busy ? ' is-busy' : '') + '"><b>' + esc(p.title) + '</b><span><em class="sap-ptype is-' + esc(p.type) + '">' + esc(p.type_l) + '</em>' + (p.kw ? '🔑 ' + esc(p.kw) : '') + (p.impr ? ' · ' + fa(p.impr) + ' نمایش · ' + fa(p.clicks) + ' کلیک' + (p.pos ? ' · رتبه ' + fa(p.pos) : '') : '') + '</span>' + (p.busy ? '<small>' + esc(p.busy) + '</small>' : '') + '</li>';
					}).join('');
					list.hidden = false;
				};
				var load = function () {
					var my = ++seq;
					api('cplan/' + pid + '/pages?q=' + encodeURIComponent(q.value.trim()) + '&t=' + type).then(function (r) {
						if (my !== seq) { return; }
						items = r.pages || []; active = -1; render();
					}).catch(function (e) { toast(e.message, true); });
				};
				var choose = function (p) {
					url.value = p.url;
					list.hidden = true;
					q.value = p.title;
					if (form.keyword && !form.keyword.value) { form.keyword.value = p.kw || ''; }
					if (form.secondary && !form.secondary.value) { form.secondary.value = p.secondary || ''; }
					chosen.innerHTML = '<a href="' + esc(p.url) + '" target="_blank" rel="noopener" dir="ltr">' + esc(decodeURI(p.url)) + '</a>' + '<span>' + (p.impr ? fa(p.impr) + ' نمایش و ' + fa(p.clicks) + ' کلیک در ۲۸ روز' + (p.pos ? '، میانگین رتبه ' + fa(p.pos) : '') + ' — ثبت می‌شود به‌عنوان «قبل از آپدیت»' : 'در ۲۸ روز اخیر نمایشی در گوگل نداشته') + '</span>' + (p.busy ? '<strong>⚠️ ' + esc(p.busy) + '</strong>' : '');
					chosen.hidden = false;
				};
				q.addEventListener('input', function () { url.value = ''; chosen.hidden = true; clearTimeout(timer); timer = setTimeout(load, 220); });
				q.addEventListener('focus', function () { if (!items.length) { load(); } else { list.hidden = false; } });
				q.addEventListener('keydown', function (ev) {
					if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') { ev.preventDefault(); if (!items.length) { return; } active = (active + (ev.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length; render(); }
					else if (ev.key === 'Enter') {
						ev.preventDefault();
						if (active >= 0 && items[active]) { choose(items[active]); }
						else if (/^https?:\/\//i.test(q.value.trim())) { choose({ url: q.value.trim(), title: q.value.trim(), kw: '', secondary: '' }); }
					} else if (ev.key === 'Escape') { list.hidden = true; }
				});
				list.addEventListener('mousedown', function (ev) { var li = ev.target.closest('li[data-i]'); if (li) { ev.preventDefault(); choose(items[+li.getAttribute('data-i')]); } });
				q.addEventListener('blur', function () { setTimeout(function () { list.hidden = true; }, 150); });
				pick.querySelectorAll('.sap-pgpick-type button').forEach(function (b) {
					b.addEventListener('click', function () {
						pick.querySelectorAll('.sap-pgpick-type button').forEach(function (x) { x.classList.toggle('is-active', x === b); });
						type = b.getAttribute('data-t'); load(); q.focus();
					});
				});
			});
			root.addEventListener('click', function (ev) {
				var ai = ev.target.closest('[data-sap-slot-ai]');
				if (!ai) { return; }
				var f = ai.closest('form');
				var d = { kind: kind, view: f.view.value, keyword: f.keyword.value, secondary: f.secondary.value, url: f.url ? f.url.value : '' };
				busy(ai, 'هوش مصنوعی دیدگاه شما را مرتب می‌کند…');
				post('cplan/' + pid + '/ai', d).then(function (r) {
					idle(ai);
					var x = r.fields || {};
					Object.keys(x).forEach(function (k) { if (f[k] && x[k] !== '' && k !== 'warning') { f[k].value = x[k]; } });
					var plan = f.querySelector('[data-sap-slot-plan]');
					plan.classList.add('is-filled');
					if (x.warning) { toast('هشدار: ' + x.warning, true); } else { toast('برنامه آماده شد؛ بخوانید، ویرایش کنید و ثبت کنید.'); }
					(f.plan || f.brief).focus();
				}).catch(function (e) { idle(ai); toast(e.message, true); });
			});
			root.addEventListener('submit', function (ev) {
				var f = ev.target.closest('[data-sap-slot-form]');
				if (!f) { return; }
				ev.preventDefault();
				if (f.url && !f.url.value) { toast('اول صفحه را از فهرست انتخاب کنید.', true); f.querySelector('[data-sap-pick-q]').focus(); return; }
				if (kind === 'new' && !f.keyword.value.trim()) { toast('کلمه کلیدی اصلی را بنویسید.', true); f.keyword.focus(); return; }
				var d = { kind: kind };
				Array.prototype.forEach.call(f.elements, function (el) { if (el.name) { d[el.name] = el.value; } });
				var b = f.querySelector('[type=submit]');
				var send = function (move) {
					var old = f.querySelector('.sap-slot-move');
					if (old) { old.remove(); }
					d.move = move ? 1 : 0;
					busy(b, move ? 'در حال انتقال…' : 'در حال ثبت…');
					post('cplan/' + pid + '/commit', d).then(function (r) { toast(r.msg); setTimeout(function () { location.reload(); }, 1100); }).catch(function (e) {
						idle(b);
						if (e.code !== 'sap_upd_open' || !e.data.move) { toast(e.message, true); return; }
						// The page already has an open update (in another month, or without a task): offer that one instead of a second.
						var box = document.createElement('div');
						box.className = 'sap-slot-move';
						box.setAttribute('role', 'alert');
						var p = document.createElement('p');
						p.textContent = e.message;
						var mv = document.createElement('button');
						mv.type = 'button';
						mv.className = 'sap-btn is-primary is-small';
						mv.textContent = e.data.move;
						mv.addEventListener('click', function () { send(true); });
						box.appendChild(p);
						box.appendChild(mv);
						f.querySelector('.sap-slot-foot').before(box);
						mv.focus();
					});
				};
				send(false);
			});
		});
	})();

	/* ---- Calendar sheet: filter rows, edit cells in place, row details ---- */
	(function () {
		var sheet = document.querySelector('[data-sap-sheet]');
		if (!sheet) { return; }
		var fbar = sheet.querySelector('[data-sap-sheet-filter]');
		if (fbar) {
			fbar.addEventListener('click', function (ev) {
				var b = ev.target.closest('button');
				if (!b) { return; }
				fbar.querySelectorAll('button').forEach(function (x) { x.classList.toggle('is-active', x === b); });
				var k = b.getAttribute('data-k');
				sheet.querySelectorAll('tbody[data-k]').forEach(function (tb) { tb.hidden = !!k && tb.getAttribute('data-k') !== k; });
			});
		}
		// A status, link, date or person changes more than its own cell: take the row again from the server.
		sheet.sapRow = function (row) {
			return fetch(location.href, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) {
				var doc = new DOMParser().parseFromString(t, 'text/html');
				var fresh = doc.querySelector('.sap-sr[data-kind="' + row.getAttribute('data-kind') + '"][data-id="' + row.getAttribute('data-id') + '"]');
				var kpi = doc.querySelector('.sap-calx-kpis');
				if (kpi) { document.querySelector('.sap-calx-kpis').innerHTML = kpi.innerHTML; }
				if (!fresh || row.querySelector('.is-editing')) { return; }
				row.className = fresh.className;
				Array.prototype.slice.call(fresh.children).forEach(function (c, i) {
					var old = row.children[i];
					var act = document.activeElement;
					if (old.outerHTML === c.outerHTML || (act !== old && old.contains(act))) { return; }
					var n = document.importNode(c, true);
					row.replaceChild(n, old);
					if (act === old) { n.focus({ preventScroll: true }); }
				});
				var heads = doc.querySelectorAll('.sap-ledger-group em');
				sheet.querySelectorAll('.sap-ledger-group em').forEach(function (e, i) { if (heads[i]) { e.textContent = heads[i].textContent; } });
				row.dispatchEvent(new CustomEvent('sap-row', { bubbles: true }));
			}).catch(function () {});
		};
		var editing = null;
		var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
		var close = function (save) {
			if (!editing) { return; }
			var ed = editing;
			editing = null;
			var el = ed.cell;
			var input = ed.input;
			var val = input.value;
			if (!save || val === el.getAttribute('data-v')) { el.classList.remove('is-editing'); input.remove(); ed.view.hidden = false; return; }
			var row = el.closest('[data-kind]');
			el.classList.add('is-saving');
			post('cell/' + row.getAttribute('data-kind') + '/' + row.getAttribute('data-id'), { field: el.getAttribute('data-f'), value: val }).then(function (res) {
				el.setAttribute('data-v', val);
				el.classList.remove('is-editing', 'is-saving');
				input.remove();
				ed.view.hidden = false;
				var type = el.getAttribute('data-type');
				if (type === 'select') {
					var opts = JSON.parse(el.getAttribute('data-opts') || '{}');
					var chip = ed.view.querySelector('.sap-chip');
					if (chip) { chip.textContent = opts[val] || val; chip.className = 'sap-chip' + (val === 'done' || val === 'published' ? ' is-good' : (val === 'in_progress' ? ' is-warn' : '')); }
					var hint = ed.view.querySelector('.sap-sc-hint'); if (hint) { hint.remove(); }
					row.classList.toggle('is-done', val === 'done' || val === 'published');
				} else if (type === 'links') {
					ed.view.innerHTML = val.trim() ? '<ul class="sap-sc-links">' + val.trim().split(/\n+/).slice(0, 5).map(function (l) { var p = l.split(/\s*\|\s*/); return '<li><bdi dir="ltr">' + esc(p[0].replace(/^https?:\/\/[^/]+/, '').slice(0, 34)) + '</bdi>' + (p[1] ? '<span>«' + esc(p[1]) + '»</span>' : '') + '</li>'; }).join('') + '</ul>' : '<span class="sap-sc-empty">—</span>';
				} else if (type === 'num') {
					(ed.view.tagName === 'B' ? ed.view : ed.view.querySelector('b')).textContent = val.trim() ? val.replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }) : '—';
				} else {
					var main = ed.view.querySelector('b') && el.getAttribute('data-f') === 'keyword' ? ed.view.querySelector('b') : null;
					if (main) { main.textContent = val; } else { ed.view.innerHTML = val.trim() ? esc(val.length > 150 ? val.slice(0, 150) + '…' : val) : '<span class="sap-sc-empty">—</span>'; }
				}
				el.classList.add('is-saved');
				setTimeout(function () { el.classList.remove('is-saved'); }, 1200);
				if (/^(status|published_url|published_at|done_at)$/.test(el.getAttribute('data-f'))) { toast(res.msg); sheet.sapRow(row); }
			}).catch(function (e) {
				toast(e.message, true);
				el.classList.remove('is-saving');
				editing = ed; input.focus();
			});
		};
		var open = function (el) {
			if (editing && editing.cell === el) { return; }
			close(true);
			var type = el.getAttribute('data-type');
			var view = el.querySelector('.sap-sc-v') || el.querySelector('b').parentNode;
			if (el.classList.contains('sap-bf')) { view = el; }
			var v = el.getAttribute('data-v') || '';
			var input;
			if (type === 'select') {
				input = document.createElement('select');
				var opts = JSON.parse(el.getAttribute('data-opts') || '{}');
				Object.keys(opts).forEach(function (k) { var o = document.createElement('option'); o.value = k; o.textContent = opts[k]; if (k === v) { o.selected = true; } input.appendChild(o); });
				input.addEventListener('change', function () { close(true); });
			} else if (type === 'long' || type === 'links') {
				input = document.createElement('textarea');
				input.rows = type === 'links' ? 5 : 6;
				input.value = v;
				if (type === 'links') { input.dir = 'ltr'; input.placeholder = 'https://site.com/page/ | انکر'; }
			} else {
				input = document.createElement('input');
				input.type = 'text';
				input.value = v;
				if (type === 'url') { input.dir = 'ltr'; input.placeholder = 'https://'; }
				if (type === 'date') { input.placeholder = '۱۴۰۵/۰۸/۱۲'; input.dir = 'ltr'; }
				if (type === 'num') { input.inputMode = 'decimal'; input.dir = 'ltr'; }
			}
			input.className = 'sap-sc-input';
			if (el.classList.contains('sap-bf')) { el.classList.add('is-editing'); el.appendChild(input); view = el.querySelector('b'); view.hidden = true; }
			else { el.classList.add('is-editing'); view.hidden = true; el.appendChild(input); }
			editing = { cell: el, input: input, view: view };
			input.focus();
			if (input.tagName === 'INPUT') { input.select(); } else if (input.tagName === 'TEXTAREA') { input.setSelectionRange(input.value.length, input.value.length); }
			input.addEventListener('keydown', function (ev) {
				if (ev.key === 'Escape') { ev.preventDefault(); close(false); el.focus(); }
				else if (ev.key === 'Enter' && (input.tagName !== 'TEXTAREA' || ev.ctrlKey || ev.metaKey)) { ev.preventDefault(); close(true); el.focus(); }
			});
			input.addEventListener('blur', function () { setTimeout(function () { if (editing && editing.input === input) { close(true); } }, 120); });
		};
		sheet.addEventListener('click', function (ev) {
			var more = ev.target.closest('[data-sap-sr-more]');
			if (more) {
				var tr = more.closest('tr').nextElementSibling;
				if (tr && tr.classList.contains('sap-sr-more')) { tr.hidden = !tr.hidden; more.setAttribute('aria-expanded', tr.hidden ? 'false' : 'true'); }
				return;
			}
			if (ev.target.closest('a, button, .sap-sc-input')) { return; }
			var el = ev.target.closest('.sap-sc[data-f], .sap-bf[data-f]');
			if (el) { open(el); }
		});
		sheet.addEventListener('keydown', function (ev) {
			var el = ev.target.closest('.sap-sc[data-f], .sap-bf[data-f]');
			if (el && ev.target === el && (ev.key === 'Enter' || ev.key === 'F2')) { ev.preventDefault(); open(el); }
		});
	})();

	/* ---- Managers edit the team's reports (daily and final), with AI polish ---- */
	(function () {
		var editor = function (host, text, ai, onSave) {
			var box = document.createElement('div');
			box.className = 'sap-redit';
			box.innerHTML = '<textarea rows="5"></textarea><div class="sap-redit-bar"><button type="button" class="sap-btn is-small is-primary" data-s>ذخیره</button>' + (ai ? '<button type="button" class="sap-btn is-small is-soft" data-p>بهتر کردن با هوش مصنوعی</button>' : '') + '<button type="button" class="sap-btn is-small is-ghost" data-c>انصراف</button><small class="sap-muted">متن اصلی عضو نگه داشته می‌شود.</small></div>';
			var ta = box.querySelector('textarea');
			ta.value = text;
			host.hidden = true;
			host.parentNode.insertBefore(box, host.nextSibling);
			ta.focus();
			var done = function () { box.remove(); host.hidden = false; };
			box.addEventListener('click', function (ev) {
				var b = ev.target.closest('button');
				if (!b) { return; }
				if (b.hasAttribute('data-c')) { done(); }
				if (b.hasAttribute('data-p')) {
					busy(b, 'در حال بازنویسی…');
					onSave('polish', ta.value).then(function (r) { idle(b); ta.value = r.text; toast('پیشنهاد هوش مصنوعی آماده است؛ بخوانید و ذخیره کنید.'); }).catch(function (e) { idle(b); toast(e.message, true); });
				}
				if (b.hasAttribute('data-s')) {
					busy(b, '…');
					onSave('save', ta.value).then(function (r) { toast(r.msg); done(); }).catch(function (e) { idle(b); toast(e.message, true); });
				}
			});
		};
		document.addEventListener('click', function (ev) {
			var pe = ev.target.closest('[data-sap-pedit]');
			if (pe) {
				var li = pe.closest('[data-sap-pentry]');
				var log = pe.closest('[data-sap-plog]');
				var p = li.querySelector('[data-sap-ptext]');
				if (li.querySelector('.sap-redit')) { return; }
				editor(p, p.innerText.trim(), log.getAttribute('data-ai') === '1', function (what, text) {
					return post('task/' + log.getAttribute('data-sap-plog') + '/report-edit', what === 'polish' ? { what: 'polish', text: text } : { what: 'progress', i: li.getAttribute('data-sap-pentry'), text: text }).then(function (r) {
						if (what === 'save') { p.textContent = r.text; }
						return r;
					});
				});
				return;
			}
			var re = ev.target.closest('[data-sap-report-edit]');
			if (re) {
				var rep = re.closest('[data-sap-report]');
				var html = rep.querySelector('[data-sap-report-html]');
				var raw = rep.querySelector('[data-sap-report-raw]');
				if (!html || rep.querySelector('.sap-redit')) { return; }
				editor(html, raw.value, re.getAttribute('data-ai') === '1', function (what, text) {
					return post('task/' + rep.getAttribute('data-sap-report') + '/report-edit', what === 'polish' ? { what: 'polish', text: text } : { what: 'report', text: text }).then(function (r) {
						if (what === 'save') { html.innerHTML = r.html; raw.value = text; }
						return r;
					});
				});
			}
		});
	})();

	/* ---- Wide tables and boards: a horizontal scrollbar pinned to the bottom of the
	   window while the table is on screen, so nobody scrolls down to find it ---- */
	(function () {
		var wraps = Array.prototype.slice.call(document.querySelectorAll('[data-sap-xscroll], .sap-table-wrap, .sap-board-wrap'));
		if (!wraps.length) { return; }
		var bar = document.createElement('div');
		bar.className = 'sap-xbar';
		bar.setAttribute('aria-hidden', 'true');
		bar.innerHTML = '<div></div>';
		document.body.appendChild(bar);
		var inner = bar.firstChild;
		var cur = null;
		var lock = false;
		var pick = function () {
			var vh = window.innerHeight;
			var best = null;
			wraps.forEach(function (w) {
				if (w.scrollWidth <= w.clientWidth + 2 || !w.offsetParent) { return; }
				var r = w.getBoundingClientRect();
				// On screen, and its own scrollbar (bottom edge) is below the window.
				if (r.top < vh - 60 && r.bottom > vh && r.bottom > 0) { if (!best || r.top < best.r.top) { best = { w: w, r: r }; } }
			});
			if (!best) { bar.classList.remove('is-on'); cur = null; return; }
			cur = best.w;
			bar.style.left = Math.max(0, best.r.left) + 'px';
			bar.style.width = Math.min(best.r.width, window.innerWidth - Math.max(0, best.r.left)) + 'px';
			inner.style.width = cur.scrollWidth + 'px';
			lock = true;
			bar.scrollLeft = cur.scrollLeft;
			lock = false;
			bar.classList.add('is-on');
		};
		bar.addEventListener('scroll', function () { if (cur && !lock) { lock = true; cur.scrollLeft = bar.scrollLeft; lock = false; } });
		wraps.forEach(function (w) { w.addEventListener('scroll', function () { if (w === cur && !lock) { lock = true; bar.scrollLeft = w.scrollLeft; lock = false; } }, { passive: true }); });
		var raf = 0;
		var queue = function () { if (!raf) { raf = requestAnimationFrame(function () { raf = 0; pick(); }); } };
		window.addEventListener('scroll', queue, { passive: true });
		window.addEventListener('resize', queue);
		document.addEventListener('toggle', queue, true);
		if (window.ResizeObserver) { var ro = new ResizeObserver(queue); wraps.forEach(function (w) { ro.observe(w); }); }
		queue();
	})();
	/* ---- Task card: status, person and deadline are staged and saved together, in place ---- */
	(function () {
		var snap = function (f) {
			return JSON.stringify(Array.prototype.map.call(f.querySelectorAll('[name]'), function (el) { return [el.name, el.value]; }));
		};
		var init = function (f) { if (!f._snap) { f._snap = snap(f); } };
		var dirty = function (f) {
			var bar = f.querySelector('.sap-tquick-save');
			bar.hidden = snap(f) === f._snap;
			f.classList.toggle('is-dirty', !bar.hidden);
		};
		var stage = function (f, v) {
			f.status.value = v;
			f.querySelectorAll('[data-v]').forEach(function (b) { var on = b.getAttribute('data-v') === v; b.classList.toggle('is-active', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); });
			var scope = f.closest('.sap-task-body') || f.closest('.sap-task');
			var ed = scope && scope.querySelector('[data-sap-tedit-status]');
			if (ed) { ed.value = v; }
		};
		document.addEventListener('click', function (ev) {
			var b = ev.target.closest('[data-sap-tquick] [data-v]');
			if (b) { var f = b.closest('form'); init(f); stage(f, b.getAttribute('data-v')); dirty(f); return; }
			var u = ev.target.closest('[data-sap-tquick-undo]');
			if (u) {
				var fu = u.closest('form');
				JSON.parse(fu._snap).forEach(function (p) { var el = fu.querySelector('[name="' + p[0] + '"]'); if (el) { el.value = p[1]; } });
				stage(fu, fu.status.value);
				dirty(fu);
			}
		});
		document.addEventListener('focusin', function (ev) { var f = ev.target.closest('[data-sap-tquick]'); if (f) { init(f); } });
		document.addEventListener('change', function (ev) { var f = ev.target.closest('[data-sap-tquick]'); if (f) { init(f); dirty(f); } });
		document.addEventListener('submit', function (ev) {
			var f = ev.target.closest('[data-sap-tquick]');
			if (!f) { return; }
			ev.preventDefault();
			var id = f.getAttribute('data-sap-tquick');
			var d = {};
			f.querySelectorAll('[name]').forEach(function (el) { d[el.name] = el.value; });
			var btn = f.querySelector('[type=submit]');
			busy(btn, '…');
			post('task/' + id + '/quick', d).then(function (r) {
				idle(btn);
				toast(r.msg);
				// The body may sit in the drawer, away from its card: look in both.
				var task = document.getElementById('task-' + id) || f.closest('.sap-task');
				var scopes = [task, f.closest('.sap-task-body')].filter(Boolean);
				var find = function (k) { for (var i = 0; i < scopes.length; i++) { var el = scopes[i].querySelector('[data-sap-ti="' + k + '"]'); if (el) { return el; } } return null; };
				var set = function (k, html) { var el = find(k); if (el) { el.innerHTML = html; } };
				set('assignee', r.person); set('avatar', r.avatar); set('status', r.label);
				if (r.state) { var sc = find('state'); if (sc) { sc.textContent = r.state[0]; sc.className = 'sap-chip sap-task-state ' + r.state[1]; } }
				var due = find('due');
				if (due) { due.textContent = r.due; due.className = 'sap-due ' + r.due_cls; }
				if (task) { task.className = task.className.replace(/\bis-(inbox|next|doing|waiting|someday|review|done|dropped|proposed)\b/g, '').trim() + ' is-' + r.status; }
				stage(f, r.status);
				f.setAttribute('data-status', r.status);
				f._snap = snap(f);
				dirty(f);
				// On the board, the card moves to its new column.
				if (!task) { return; }
				var col = task.closest('[data-sap-col]');
				var to = document.querySelector('[data-sap-col="' + r.status + '"]');
				if (col && to && col !== to) {
					var h = to.querySelector('h3');
					h.parentNode.insertBefore(task, h.nextSibling);
					document.dispatchEvent(new CustomEvent('sap:task-moved', { detail: task }));
					[col, to].forEach(function (c) {
						var n = c.querySelectorAll(':scope > .sap-task').length;
						var em = c.querySelector('.sap-col-empty'); if (em) { em.hidden = n > 0; }
						var cnt = c.querySelector('[data-sap-col-n]'); if (cnt && !c.querySelector('[data-sap-done-open]')) { cnt.textContent = String(n).replace(/\d/g, function (x) { return '۰۱۲۳۴۵۶۷۸۹'[x]; }); }
					});
				}
			}).catch(function (e) { idle(btn); toast(e.message, true); });
		});
	})();



	/* ---- Calendar: person and task status per row, written to the action-plan task ---- */
	document.addEventListener('change', function (ev) {
		var sel = ev.target.closest('[data-sap-tk]');
		if (!sel) { return; }
		var row = sel.closest('[data-kind]');
		var cell = sel.closest('[data-sap-tk-cell]');
		if (sel.value === '' ) { return; }
		cell.classList.add('is-saving');
		post('cell/' + row.getAttribute('data-kind') + '/' + row.getAttribute('data-id'), { field: sel.getAttribute('data-sap-tk'), value: sel.value }).then(function (r) {
			cell.classList.remove('is-saving', 'is-notask');
			toast(r.msg);
			sel.blur();
			row.closest('[data-sap-sheet]').sapRow(row);
			cell.classList.add('is-saved'); setTimeout(function () { cell.classList.remove('is-saved'); }, 1200);
		}).catch(function (e) { cell.classList.remove('is-saving'); toast(e.message, true); sel.blur(); row.closest('[data-sap-sheet]').sapRow(row); });
	});

	/* ---- Calendar: internal links editor — one row per link: anchor + page (with search) ---- */
	(function () {
		var sheet = document.querySelector('[data-sap-sheet]');
		if (!sheet) { return; }
		var pid = sheet.getAttribute('data-project');
		var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
		var pop = null;
		var parse = function (v) {
			return (v || '').split(/\n+/).map(function (l) { var p = l.split(/\s*[|｜]\s*/); return { url: (p[0] || '').trim(), anchor: (p[1] || '').trim() }; }).filter(function (x) { return x.url; });
		};
		var row = function (l) {
			var r = document.createElement('div');
			r.className = 'sap-lk-row';
			r.innerHTML = '<span class="sap-lk-n"></span><label><span>انکر</span><input type="text" data-a placeholder="متن لینک" value="' + esc(l.anchor) + '"></label><label class="sap-lk-u"><span>صفحه مقصد</span><input type="text" data-u dir="ltr" autocomplete="off" placeholder="جستجوی نام صفحه یا آدرس" value="' + esc(decodeURI(l.url || '')) + '"><ul class="sap-lk-sug" hidden></ul></label><button type="button" class="sap-icon-btn" data-x aria-label="حذف این لینک" title="حذف">✕</button>';
			return r;
		};
		var number = function () { pop.querySelectorAll('.sap-lk-row').forEach(function (r, i) { r.querySelector('.sap-lk-n').textContent = String(i + 1).replace(/\d/g, function (x) { return '۰۱۲۳۴۵۶۷۸۹'[x]; }); }); };
		var closePop = function () { if (pop) { pop.remove(); pop = null; } };
		var place = function (cell) {
			document.body.appendChild(pop);
			var r = cell.getBoundingClientRect();
			var w = Math.min(560, window.innerWidth - 24);
			pop.style.width = w + 'px';
			pop.style.top = (window.scrollY + r.bottom + 6) + 'px';
			pop.style.left = Math.max(12, Math.min(window.scrollX + r.right - w, window.scrollX + window.innerWidth - w - 12)) + 'px';
		};
		// Read the links of a published row from its page.
		var readLinks = function (cell) {
			var tr = cell.closest('[data-kind]');
			cell.classList.add('is-saving');
			return post('links/' + tr.getAttribute('data-kind') + '/' + tr.getAttribute('data-id'), {}).then(function (r) {
				cell.querySelector('.sap-sc-v').innerHTML = r.html;
				cell.setAttribute('data-live', JSON.stringify(r.data));
				cell.classList.remove('is-saving');
				return r;
			}, function (e) { cell.classList.remove('is-saving'); throw e; });
		};
		// The window of a published row: what the page has, and what the plan wanted but the page lacks.
		var showLive = function (cell) {
			closePop();
			var d = JSON.parse(cell.getAttribute('data-live'));
			var li = function (l) { return '<li><b>' + (l.a ? esc(l.a) : 'بدون متن') + '</b><a href="' + esc(l.u).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener"><bdi dir="ltr">' + esc(l.u.replace(/^https?:\/\//, '')) + '</bdi></a></li>'; };
			pop = document.createElement('div');
			pop.className = 'sap-lk-pop';
			pop.setAttribute('role', 'dialog');
			pop.setAttribute('aria-label', 'لینک‌های داخلی صفحه');
			pop.innerHTML = '<header><b>لینک‌های داخلی صفحه</b><small>' + (d.read ? 'انکر و مقصد از متن همین صفحه خوانده شده است.' : 'این صفحه هنوز خوانده نشده است.') + '</small></header>'
				+ (d.live.length ? '<ul class="sap-lk-list">' + d.live.map(li).join('') + '</ul>' : (d.read ? '<p class="sap-sc-warn">در متن این صفحه لینک داخلی نیست.</p>' : ''))
				+ (d.miss.length ? '<div><b class="sap-small">در برنامه بود، در صفحه نیست</b><ul class="sap-lk-list is-miss">' + d.miss.map(li).join('') + '</ul></div>' : '')
				+ '<footer><button type="button" class="sap-btn is-small is-ghost" data-cancel>بستن</button><button type="button" class="sap-btn is-small is-primary" data-read>خواندن دوباره از صفحه</button></footer>';
			place(cell);
			pop.querySelector('[data-read]').focus({ preventScroll: true });
			pop.addEventListener('click', function (ev) {
				if (ev.target.closest('[data-cancel]')) { closePop(); cell.focus(); return; }
				var b = ev.target.closest('[data-read]');
				if (!b) { return; }
				busy(b, 'در حال خواندن…');
				readLinks(cell).then(function (r) { toast(r.msg); if (pop) { showLive(cell); } }).catch(function (e) { idle(b); toast(e.message, true); });
			});
			pop.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { ev.stopPropagation(); closePop(); cell.focus(); } });
		};
		// Published rows whose page was not read yet: a few, one after another.
		var readDue = function () {
			var due = Array.prototype.slice.call(sheet.querySelectorAll('[data-links-due]'), 0, 6);
			due.forEach(function (c) { c.removeAttribute('data-links-due'); });
			(function next() { var c = due.shift(); if (c) { readLinks(c).then(next, next); } })();
		};
		readDue();
		sheet.addEventListener('sap-row', readDue);
		var openLinks = function (cell) {
			if (cell.hasAttribute('data-live')) { showLive(cell); return; }
			closePop();
			pop = document.createElement('div');
			pop.className = 'sap-lk-pop';
			pop.setAttribute('role', 'dialog');
			pop.setAttribute('aria-label', 'لینک‌های داخلی و انکر');
			pop.innerHTML = '<header><b>لینک‌های داخلی و انکر</b><small>برای هر لینک، متن انکر و صفحه مقصد را مشخص کنید.</small></header><div class="sap-lk-rows"></div><button type="button" class="sap-btn is-small is-soft" data-add>+ افزودن لینک</button><footer><button type="button" class="sap-btn is-small is-ghost" data-cancel>انصراف</button><button type="button" class="sap-btn is-small is-primary" data-save>ذخیره لینک‌ها</button></footer>';
			var rows = pop.querySelector('.sap-lk-rows');
			var list = parse(cell.getAttribute('data-v'));
			(list.length ? list : [{ url: '', anchor: '' }]).forEach(function (l) { rows.appendChild(row(l)); });
			number();
			place(cell);
			var first = pop.querySelector('[data-a]'); if (first) { first.focus(); }
			var timer = null;
			pop.addEventListener('input', function (ev) {
				var u = ev.target.closest('[data-u]');
				if (!u) { return; }
				var sug = u.parentNode.querySelector('.sap-lk-sug');
				clearTimeout(timer);
				var v = u.value.trim();
				if (v.length < 2 || /^https?:\/\//i.test(v)) { sug.hidden = true; return; }
				timer = setTimeout(function () {
					api('cplan/' + pid + '/pages?q=' + encodeURIComponent(v)).then(function (res) {
						var pages = (res.pages || []).slice(0, 8);
						sug.innerHTML = pages.length ? pages.map(function (p, i) { return '<li data-i="' + i + '"><b>' + esc(p.title) + '</b><span><em class="sap-ptype is-' + esc(p.type) + '">' + esc(p.type_l) + '</em>' + (p.kw ? '🔑 ' + esc(p.kw) : '') + '</span></li>'; }).join('') : '<li class="is-empty">صفحه‌ای پیدا نشد؛ آدرس کامل را بنویسید.</li>';
						sug._pages = pages;
						sug.hidden = false;
					}).catch(function () { sug.hidden = true; });
				}, 220);
			});
			pop.addEventListener('mousedown', function (ev) {
				var li = ev.target.closest('.sap-lk-sug li[data-i]');
				if (!li) { return; }
				ev.preventDefault();
				var sug = li.parentNode;
				var p = sug._pages[+li.getAttribute('data-i')];
				var rr = li.closest('.sap-lk-row');
				rr.querySelector('[data-u]').value = decodeURI(p.url);
				var a = rr.querySelector('[data-a]');
				if (!a.value.trim()) { a.value = p.kw || p.title; }
				sug.hidden = true;
			});
			pop.addEventListener('focusout', function (ev) { var u = ev.target.closest('[data-u]'); if (u) { setTimeout(function () { var s = u.parentNode.querySelector('.sap-lk-sug'); if (s) { s.hidden = true; } }, 150); } });
			pop.addEventListener('click', function (ev) {
				if (ev.target.closest('[data-add]')) { var nr = row({ url: '', anchor: '' }); rows.appendChild(nr); number(); nr.querySelector('[data-a]').focus(); return; }
				var x = ev.target.closest('[data-x]');
				if (x) { x.closest('.sap-lk-row').remove(); number(); return; }
				if (ev.target.closest('[data-cancel]')) { closePop(); cell.focus(); return; }
				var sv = ev.target.closest('[data-save]');
				if (!sv) { return; }
				var lines = [];
				var bad = false;
				pop.querySelectorAll('.sap-lk-row').forEach(function (r) {
					var u = r.querySelector('[data-u]').value.trim();
					var a = r.querySelector('[data-a]').value.trim();
					if (!u && !a) { return; }
					if (!u) { bad = true; r.querySelector('[data-u]').focus(); return; }
					lines.push(u + (a ? ' | ' + a : ''));
				});
				if (bad) { toast('برای هر انکر، صفحه مقصد را مشخص کنید.', true); return; }
				var val = lines.join('\n');
				var tr = cell.closest('[data-kind]');
				busy(sv, '…');
				post('cell/' + tr.getAttribute('data-kind') + '/' + tr.getAttribute('data-id'), { field: 'links', value: val }).then(function () {
					cell.setAttribute('data-v', val);
					var view = cell.querySelector('.sap-sc-v');
					view.innerHTML = lines.length ? '<ul class="sap-sc-links">' + lines.slice(0, 5).map(function (l) { var p = l.split(/\s*\|\s*/); return '<li><bdi dir="ltr">' + esc(p[0].replace(/^https?:\/\/[^/]+/, '').slice(0, 34)) + '</bdi>' + (p[1] ? '<span>«' + esc(p[1]) + '»</span>' : '') + '</li>'; }).join('') + '</ul>' : '<span class="sap-sc-empty">—</span>';
					closePop();
					toast('لینک‌ها ذخیره شد');
					cell.classList.add('is-saved'); setTimeout(function () { cell.classList.remove('is-saved'); }, 1200);
				}).catch(function (e) { idle(sv); toast(e.message, true); });
			});
			pop.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { ev.stopPropagation(); closePop(); cell.focus(); } });
		};
		// Capture phase: the links cell opens this editor instead of the plain text box.
		sheet.addEventListener('click', function (ev) {
			var cell = ev.target.closest('.sap-sc[data-type="links"]');
			if (!cell || ev.target.closest('a, button')) { return; }
			ev.stopPropagation();
			openLinks(cell);
		}, true);
		sheet.addEventListener('keydown', function (ev) {
			var cell = ev.target.closest('.sap-sc[data-type="links"]');
			if (cell && ev.target === cell && (ev.key === 'Enter' || ev.key === 'F2')) { ev.preventDefault(); ev.stopPropagation(); openLinks(cell); }
		}, true);
		document.addEventListener('mousedown', function (ev) { if (pop && !pop.contains(ev.target) && !ev.target.closest('.sap-sc[data-type="links"]')) { closePop(); } });
	})();
	/* ---- Project sections: add, rename, delete ---- */
	(function () {
		var nav = document.querySelector('[data-sap-sections]');
		if (!nav) { return; }
		var pid = nav.getAttribute('data-sap-sections');
		var send = function (d, done) {
			post('sections/' + pid, d).then(function (r) { toast(r.msg); if (done) { done(r); } }).catch(function (e) { toast(e.message, true); });
		};
		nav.addEventListener('submit', function (ev) {
			var f = ev.target.closest('[data-sap-section-add]');
			if (!f) { return; }
			ev.preventDefault();
			var b = f.querySelector('button');
			busy(b, '…');
			send({ do: 'add', name: f.name.value }, function () { location.reload(); });
			setTimeout(function () { idle(b); }, 1500);
		});
		nav.addEventListener('change', function (ev) {
			var inp = ev.target.closest('[data-sap-section-name]');
			if (!inp) { return; }
			send({ do: 'rename', key: inp.closest('li').getAttribute('data-key'), name: inp.value }, function () {
				var tab = nav.querySelector('a[data-key="' + inp.closest('li').getAttribute('data-key') + '"]');
				if (tab) { tab.childNodes.forEach(function (n) { if (n.nodeType === 3 && n.textContent.trim()) { n.textContent = inp.value + ' '; } }); }
			});
		});
		nav.addEventListener('click', function (ev) {
			var del = ev.target.closest('[data-sap-section-del]');
			if (!del) { return; }
			var li = del.closest('li');
			if (!window.confirm('بخش «' + li.querySelector('input').value + '» حذف شود؟ کارهایش «بدون بخش» می‌شوند.')) { return; }
			send({ do: 'delete', key: li.getAttribute('data-key') }, function () { location.reload(); });
		});
	})();
	/* ---- New task forms: similar tasks of the project while typing (no task twice) ---- */
	(function () {
		var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
		document.querySelectorAll('[data-sap-dupcheck]').forEach(function (f) {
			var title = f.querySelector('input[name="title"]');
			var box = f.querySelector('[data-sap-dup]');
			if (!title || !box) { return; }
			var timer = null;
			var seq = 0;
			var same = false;
			var project = function () { var s = f.querySelector('select[name="project_id"]'); return s ? s.value : f.getAttribute('data-project'); };
			var check = function () {
				var v = title.value.trim();
				var my = ++seq;
				if (v.length < 6 || !project()) { box.hidden = true; same = false; return; }
				api('tasks/similar?project=' + encodeURIComponent(project()) + '&title=' + encodeURIComponent(v)).then(function (r) {
					if (my !== seq) { return; }
					var items = r.items || [];
					same = items.some(function (x) { return x.same && x.status !== 'done'; });
					if (!items.length) { box.hidden = true; box.innerHTML = ''; return; }
					box.className = 'sap-dup' + (same ? ' is-same' : '') + (box.classList.contains('is-wide') ? ' is-wide' : '');
					box.innerHTML = '<b>' + (same ? 'این کار قبلاً ثبت شده است' : 'کارهای مشابه در این پروژه') + '</b><ul>' + items.map(function (x) {
						return '<li class="is-' + esc(x.status) + '"><a href="' + esc(x.url) + '" target="_blank" rel="noopener">' + esc(x.title) + '</a><small>' + esc(x.label) + (x.assignee ? ' · ' + esc(x.assignee) : '') + (x.due ? ' · ' + esc(x.due) : '') + (x.period ? ' · ' + esc(x.period) : '') + '</small></li>';
					}).join('') + '</ul>' + (same ? '<label class="sap-check"><input type="checkbox" name="dup_ok" value="1"> کار دیگری است؛ با این حال ثبت شود</label>' : '');
					box.hidden = false;
				}).catch(function () {});
			};
			title.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(check, 380); });
			var ps = f.querySelector('select[name="project_id"]');
			if (ps) { ps.addEventListener('change', check); }
			f.addEventListener('submit', function (ev) {
				var ok = f.querySelector('input[name="dup_ok"]');
				if (same && !(ok && ok.checked)) {
					ev.preventDefault();
					ev.stopImmediatePropagation();
					toast('این کار قبلاً ثبت شده؛ اگر کار دیگری است، تیک «با این حال ثبت شود» را بزنید.', true);
					box.scrollIntoView({ block: 'center' });
				}
			}, true);
		});
		// Project manager form: the section list follows the chosen project.
		document.querySelectorAll('[data-sap-secmap]').forEach(function (f) {
			var map = JSON.parse(f.getAttribute('data-sap-secmap') || '{}');
			var ps = f.querySelector('select[name="project_id"]');
			var field = f.querySelector('[data-sap-secfield]');
			if (!ps || !field) { return; }
			var sel = field.querySelector('select');
			var fill = function () {
				var list = map[ps.value] || [];
				sel.innerHTML = '<option value="">— بدون بخش —</option>' + list.map(function (x) { return '<option value="' + esc(x[0]) + '">' + esc(x[1]) + '</option>'; }).join('');
				field.hidden = !list.length;
			};
			ps.addEventListener('change', fill);
			fill();
		});
	})();

	/* ---- Sections graph: pick a section on the graph or the chips; lanes follow ---- */
	document.querySelectorAll('[data-sap-graph]').forEach(function (g) {
		var pick = function (k) {
			g.querySelectorAll('[data-sap-g-pick]').forEach(function (b) { var on = b.getAttribute('data-sap-g-pick') === k; b.classList.toggle('is-active', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
			g.querySelectorAll('.sap-g-node, .sap-g-edge').forEach(function (n) { n.classList.toggle('is-dim', !!k && n.getAttribute('data-sec') !== k); });
			g.querySelectorAll('.sap-g-lane li').forEach(function (li) { li.hidden = !!k && li.getAttribute('data-sec') !== k; });
			g.querySelectorAll('.sap-g-lane').forEach(function (l) { l.classList.toggle('is-empty', !l.querySelector('li:not([hidden])')); });
		};
		g.addEventListener('click', function (ev) {
			var b = ev.target.closest('[data-sap-g-pick]');
			if (b) { pick(b.getAttribute('data-sap-g-pick')); return; }
			if (ev.target.closest('.sap-g-dot')) { return; }
			var n = ev.target.closest('.sap-g-node');
			if (n) { var k = n.getAttribute('data-sec'); pick(n.classList.contains('is-on') ? '' : k); g.querySelectorAll('.sap-g-node').forEach(function (x) { x.classList.toggle('is-on', x === n && !x.classList.contains('is-on')); }); }
		});
		g.addEventListener('keydown', function (ev) { var n = ev.target.closest('.sap-g-node'); if (n && (ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); n.dispatchEvent(new MouseEvent('click', { bubbles: true })); } });
		pick('');
	});

	/* ---- «ذهنت را خالی کن»: private notebook, autosave, AI reading, checklist ---- */
	(function () {
		var root = document.querySelector('[data-sap-mind]');
		if (!root) { return; }
		var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
		var data = JSON.parse((root.querySelector('[data-sap-mind-data]') || {}).textContent || '{"notes":[]}');
		var notes = data.notes || [];
		var when = data.when || {};
		var cur = notes[0] || null;
		var ta = root.querySelector('[data-sap-mind-text]');
		var read = root.querySelector('[data-sap-mind-read]');
		var stateEl = root.querySelector('[data-sap-mind-state]');
		var whenEl = root.querySelector('[data-sap-mind-when]');
		var canTask = root.getAttribute('data-can-task') === '1';
		var timer = null;
		var saving = null;
		var setState = function (t) { stateEl.textContent = t; };
		var render = function () {
			var r = cur && cur.result;
			if (!r) {
				read.innerHTML = '<div class="sap-mind-empty"><b>اینجا ذهنت مرتب می‌شود</b><p>بنویس و «مرتبش کن» را بزن: کارهایی که باید انجام شوند چک‌لیست می‌شوند، و می‌بینی ذهنت درگیر چیست، چالش اصلی چیست و از کجا شروع کنی.</p></div>';
				return;
			}
			var groups = { now: [], soon: [], later: [] };
			(r.checklist || []).forEach(function (c, i) { (groups[c.when] || groups.soon).push([c, i]); });
			var check = Object.keys(groups).filter(function (k) { return groups[k].length; }).map(function (k) {
				return '<div class="sap-mind-g is-' + k + '"><h5>' + esc(when[k] || k) + '</h5><ul>' + groups[k].map(function (p) {
					var c = p[0];
					var made = c.task ? '<em class="sap-mind-made">✓ در کارها</em>'
						: (c.draft ? '<a class="sap-mind-made is-draft" href="#drafts">در پیش‌نویس کارها</a>'
						: (canTask ? '<button type="button" class="sap-linkbtn" data-sap-mind-mk="' + p[1] + '">به پیش‌نویس کار</button>' : ''));
					return '<li class="' + (c.d ? 'is-done' : '') + '"><label><input type="checkbox" data-sap-mind-tick="' + p[1] + '"' + (c.d ? ' checked' : '') + '><span>' + esc(c.t) + '</span></label>' + made + '</li>';
				}).join('') + '</ul></div>';
			}).join('');
			read.innerHTML =
				(r.busy && r.busy.length ? '<section class="sap-mind-busy"><h4>ذهنت درگیر این‌هاست</h4><ul>' + r.busy.map(function (b) { return '<li>' + esc(b) + '</li>'; }).join('') + '</ul></section>' : '') +
				(r.challenge ? '<section class="sap-mind-ch"><h4>چالش اصلی</h4><p>' + esc(r.challenge) + '</p></section>' : '') +
				(r.start && r.start.length ? '<section class="sap-mind-start"><h4>از اینجا شروع کن</h4><ol>' + r.start.map(function (s) { return '<li>' + esc(s) + '</li>'; }).join('') + '</ol>' + (r.advice ? '<p>' + esc(r.advice) + '</p>' : '') + '</section>' : (r.advice ? '<section class="sap-mind-start"><h4>بهتر است</h4><p>' + esc(r.advice) + '</p></section>' : '')) +
				(check ? '<section class="sap-mind-check"><h4>کارهایی که باید انجام شوند</h4>' + check + '</section>' : '<section class="sap-mind-check"><h4>کارها</h4><p class="sap-muted">در این یادداشت کار مشخصی برای انجام دادن نبود.</p></section>');
		};
		var put = function (n) {
			cur = n;
			var i = notes.findIndex(function (x) { return x.id === n.id; });
			if (i === -1) { notes.unshift(n); } else { notes[i] = n; }
		};
		var histEl = root.querySelector('[data-sap-mind-hist]');
		var renderHist = function () {
			// Earlier notes, refreshed in place (a new note shows here without a reload).
			if (!histEl) { return; }
			var rest = notes.filter(function (x) { return !cur || x.id !== cur.id; });
			histEl.hidden = !rest.length;
			histEl.querySelector('summary').textContent = 'یادداشت‌های قبلی (' + rest.length.toLocaleString('fa-IR') + ')';
			histEl.querySelector('ul').innerHTML = rest.map(function (n) {
				var d = n.at ? new Date(n.at.replace(' ', 'T')).toLocaleDateString('fa-IR', { day: 'numeric', month: 'short' }) : '';
				var t = String(n.text || '').replace(/\s+/g, ' ');
				return '<li><button type="button" data-sap-mind-open="' + esc(n.id) + '"><b>' + esc(d) + '</b><span>' + esc(t.length > 70 ? t.slice(0, 70) + '…' : t) + '</span></button></li>';
			}).join('');
		};
		// One request at a time: a save of a new note must finish (and give its id) before
		// the next save or «مرتبش کن», or two notes would be made.
		var queue = Promise.resolve();
		var save = function () {
			setState('در حال ذخیره…');
			saving = queue = queue.then(function () {
				return post('mind', { do: 'save', id: cur ? cur.id : '', text: ta.value }).then(function (r) {
					put(Object.assign({}, cur || {}, r.note, { result: cur && cur.id === r.note.id ? cur.result : r.note.result }));
					setState('ذخیره شد');
					renderHist();
				}).catch(function (e) { setState(''); toast(e.message, true); });
			});
			queue.then(function () { if (saving === queue) { saving = null; } });
			return saving;
		};
		ta.addEventListener('input', function () { clearTimeout(timer); setState(''); timer = setTimeout(save, 1200); });
		root.addEventListener('click', function (ev) {
			var an = ev.target.closest('[data-sap-mind-analyze]');
			if (an) {
				clearTimeout(timer);
				busy(an, 'در حال خواندن یادداشت…');
				read.innerHTML = '<p class="sap-typing"><i></i><i></i><i></i> ذهنت را مرتب می‌کنم…</p>';
				queue = queue.then(function () {
					return post('mind', { do: 'analyze', id: cur ? cur.id : '', text: ta.value }).then(function (r) { put(r.note); render(); renderHist(); idle(an); setState('ذخیره شد'); }).catch(function (e) { idle(an); render(); toast(e.message, true); });
				});
				return;
			}
			if (ev.target.closest('[data-sap-mind-new]')) {
				clearTimeout(timer);
				cur = null; ta.value = ''; whenEl.textContent = 'یادداشت تازه'; setState(''); render(); renderHist(); ta.focus();
				return;
			}
			var op = ev.target.closest('[data-sap-mind-open]');
			if (op) {
				var n = notes.find(function (x) { return x.id === op.getAttribute('data-sap-mind-open'); });
				if (n) { clearTimeout(timer); cur = n; ta.value = n.text; whenEl.textContent = 'یادداشت ' + (n.at ? new Date(n.at.replace(' ', 'T')).toLocaleDateString('fa-IR', { day: 'numeric', month: 'long' }) : ''); render(); renderHist(); ta.focus(); }
				return;
			}
			var mk = ev.target.closest('[data-sap-mind-mk]');
			if (mk && cur) {
				// One click: the item waits as a task draft under the task form, to be completed there.
				busy(mk, '…');
				post('mind', { do: 'task', id: cur.id, i: mk.getAttribute('data-sap-mind-mk') }).then(function (r) {
					put(r.note); render(); toast(r.msg);
					if (window.sapDraftsRefresh) { window.sapDraftsRefresh(); }
				}).catch(function (e) { idle(mk); toast(e.message, true); });
			}
		});
		root.addEventListener('change', function (ev) {
			var tk = ev.target.closest('[data-sap-mind-tick]');
			if (!tk || !cur) { return; }
			tk.closest('li').classList.toggle('is-done', tk.checked);
			post('mind', { do: 'tick', id: cur.id, i: tk.getAttribute('data-sap-mind-tick') }).then(function (r) { put(r.note); }).catch(function (e) { toast(e.message, true); tk.checked = !tk.checked; });
		});
		render();
	})();
	/* ---- Task drafts: half-made tasks completed in the task form ---- */
	(function () {
		var fields = ['title', 'notes', 'project_id', 'context', 'section', 'assignee', 'due_date', 'url', 'effort'];
		var formOf = function () { return document.querySelector('form[data-sap-draft-form]'); };
		var isField = function (el) { return el && (el.type !== 'hidden' || el._jdp); }; // A Jalali date field keeps its value in a hidden input.
		var setField = function (form, name, v) {
			var el = form.elements[name];
			if (!isField(el) || v === undefined || v === null || v === '') { return; }
			if (el._jdp && window.sapDateSet) { window.sapDateSet(el, String(v)); return; }
			if (el.tagName === 'SELECT' && !Array.prototype.some.call(el.options, function (o) { return o.value === String(v); })) { return; }
			el.value = String(v);
			el.dispatchEvent(new Event('input', { bubbles: true }));
			el.dispatchEvent(new Event('change', { bubbles: true }));
		};
		var banner = function (form, title) {
			var b = form.querySelector('.sap-draft-on');
			if (!title) { if (b) { b.remove(); } return; }
			if (!b) {
				b = document.createElement('div');
				b.className = 'sap-draft-on';
				b.setAttribute('role', 'status');
				b.innerHTML = '<p></p><button type="button" class="sap-linkbtn" data-sap-draft-cancel>کنار بگذار</button>';
				form.insertBefore(b, form.querySelector('input[type=hidden][data-sap-draft-id]').nextSibling);
			}
			b.querySelector('p').textContent = 'در حال تکمیل پیش‌نویس «' + title + '». بعد از ثبت، از پیش‌نویس‌ها برداشته می‌شود.';
		};
		var clear = function (form, root) {
			form.reset();
			Array.prototype.forEach.call(form.querySelectorAll('input[type=hidden]'), function (h) { if (h._jdp && window.sapDateSet) { window.sapDateSet(h, h._jdp.initial || ''); } });
			form.querySelector('[data-sap-draft-id]').value = '';
			form.classList.remove('is-drafting');
			banner(form, '');
			if (root) { root.querySelectorAll('.sap-draft.is-on').forEach(function (x) { x.classList.remove('is-on'); }); }
		};
		var fill = function (li, scroll) {
			var form = formOf();
			if (!form) { return; }
			var root = li.closest('[data-sap-drafts]');
			var f = {};
			try { f = JSON.parse(li.getAttribute('data-f') || '{}'); } catch (e) { f = {}; }
			var det = form.closest('details');
			if (det) { det.open = true; }
			clear(form, root);
			setField(form, 'project_id', f.project_id); // First: the project decides the sections.
			fields.forEach(function (k) { if (k !== 'project_id') { setField(form, k, f[k]); } });
			form.querySelector('[data-sap-draft-id]').value = li.getAttribute('data-id');
			form.classList.add('is-drafting');
			banner(form, f.title || '');
			li.classList.add('is-on');
			if (scroll) { form.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
			// Straight to what is missing: the person, then the deadline, then the description.
			var next = ['assignee', 'due_date', 'notes'].map(function (k) { return form.elements[k]; }).filter(function (el) { return el && (!el.value || el.value === '0'); })[0] || form.elements.title;
			if (next) { setTimeout(function () { next.focus({ preventScroll: true }); }, scroll ? 350 : 0); }
		};
		var swap = function (root, html) {
			var t = document.createElement('div');
			t.innerHTML = html.trim();
			var fresh = t.firstElementChild;
			if (fresh) { root.replaceWith(fresh); }
			return fresh;
		};
		window.sapDraftsRefresh = function () {
			var root = document.querySelector('[data-sap-drafts]');
			if (!root) { return; }
			post('drafts', { do: 'list', mode: root.getAttribute('data-mode'), project: root.getAttribute('data-project') || 0 }).then(function (r) { swap(root, r.html); }).catch(function () {});
		};
		document.addEventListener('click', function (ev) {
			var fb = ev.target.closest('[data-sap-draft-fill]');
			if (fb) { fill(fb.closest('.sap-draft'), true); return; }
			var cancel = ev.target.closest('[data-sap-draft-cancel]');
			if (cancel) { clear(cancel.closest('form'), document.querySelector('[data-sap-drafts]')); return; }
			var del = ev.target.closest('[data-sap-draft-del]');
			if (del) {
				var li = del.closest('.sap-draft');
				var root = li.closest('[data-sap-drafts]');
				var form = formOf();
				busy(del, '');
				post('drafts', { do: 'delete', id: li.getAttribute('data-id'), mode: root.getAttribute('data-mode'), project: root.getAttribute('data-project') || 0 }).then(function (r) {
					if (form && form.querySelector('[data-sap-draft-id]').value === li.getAttribute('data-id')) { clear(form); }
					swap(root, r.html); toast(r.msg);
				}).catch(function (e) { idle(del); toast(e.message, true); });
				return;
			}
			var save = ev.target.closest('[data-sap-draft-save]');
			if (save) {
				var form2 = formOf();
				var root2 = save.closest('[data-sap-drafts]');
				if (!form2) { return; }
				var data = {};
				fields.forEach(function (k) { var el = form2.elements[k]; if (isField(el)) { data[k] = el.value; } });
				if (!String(data.title || '').trim()) { toast('برای پیش‌نویس دست‌کم عنوان کار را بنویسید.', true); if (form2.elements.title) { form2.elements.title.focus(); } return; }
				busy(save, 'در حال نگه‌داشتن…');
				post('drafts', { do: 'save', id: form2.querySelector('[data-sap-draft-id]').value, fields: data, mode: root2.getAttribute('data-mode'), project: root2.getAttribute('data-project') || 0 }).then(function (r) {
					clear(form2);
					swap(root2, r.html); toast(r.msg);
				}).catch(function (e) { idle(save); toast(e.message, true); });
				return;
			}
			var go = ev.target.closest('[data-sap-draft-go]');
			if (go) {
				var sel = go.parentNode.querySelector('[data-sap-draft-proj]');
				if (sel && sel.value) { location.href = sel.value; }
			}
		});
		// Opened from the desk with ?draft=…: fill the form with it.
		var auto = document.querySelector('[data-sap-drafts][data-auto]:not([data-auto=""])');
		if (auto) {
			var li0 = auto.querySelector('.sap-draft[data-id="' + auto.getAttribute('data-auto') + '"]');
			if (li0) { setTimeout(function () { fill(li0, true); }, 60); }
		}
	})();
	/* ---- Week board: drag a card to another week to move its deadline ---- */
	(function () {
		var board = document.querySelector('[data-sap-weeks]');
		if (!board) { return; }
		var dragged = null;
		board.querySelectorAll('.sap-task').forEach(function (c) { c.setAttribute('draggable', 'true'); });
		board.addEventListener('dragstart', function (ev) {
			var c = ev.target.closest && ev.target.closest('.sap-task');
			if (!c || c.open) { return; }
			dragged = c;
			c.classList.add('is-dragging');
			ev.dataTransfer.effectAllowed = 'move';
			ev.dataTransfer.setData('text/plain', c.id);
		});
		board.addEventListener('dragend', function () {
			if (dragged) { dragged.classList.remove('is-dragging'); }
			board.querySelectorAll('.is-drop').forEach(function (w) { w.classList.remove('is-drop'); });
			dragged = null;
		});
		board.addEventListener('dragover', function (ev) {
			var w = ev.target.closest('[data-sap-week]');
			if (!w || !dragged) { return; }
			ev.preventDefault();
			board.querySelectorAll('.is-drop').forEach(function (x) { if (x !== w) { x.classList.remove('is-drop'); } });
			w.classList.add('is-drop');
		});
		board.addEventListener('drop', function (ev) {
			var w = ev.target.closest('[data-sap-week]');
			if (!w || !dragged) { return; }
			ev.preventDefault();
			var card = dragged;
			var from = card.closest('[data-sap-week]');
			w.classList.remove('is-drop');
			if (from === w) { return; }
			var id = card.id.replace('task-', '');
			var due = w.getAttribute('data-sap-week');
			var head = w.querySelector('.sap-week-head');
			head.parentNode.insertBefore(card, head.nextSibling);
			var em = w.querySelector('.sap-col-empty'); if (em) { em.hidden = true; }
			post('task/' + id + '/quick', { due_date: due }).then(function (r) {
				toast(due ? 'ددلاین شد ' + r.due : 'ددلاین برداشته شد');
				if (r.state) { var sc = card.querySelector('[data-sap-ti="state"]'); if (sc) { sc.textContent = r.state[0]; sc.className = 'sap-chip sap-task-state ' + r.state[1]; } }
			}).catch(function (e) {
				toast(e.message, true);
				from.querySelector('.sap-week-head').after(card);
			});
		});
	})();
	/* ---- Task quality gate: measured while the task is written, checked again on submit ---- */
	(function () {
		var forms = document.querySelectorAll('form[data-sap-dupcheck]');
		if (!forms.length) { return; }
		var val = function (f, n) { var el = f.elements[n]; return el && !el.disabled ? el.value : ''; };
		forms.forEach(function (f) {
			var box = document.createElement('div');
			box.className = 'sap-quality';
			box.setAttribute('aria-live', 'polite');
			box.hidden = true;
			var sub = f.querySelector('[type=submit]');
			(sub.closest('.sap-form-foot, .sap-brief-bar') || sub).before(box);
			var timer = null, last = null, seq = 0;
			var run = function () {
				var title = val(f, 'title').trim();
				if (title.length < 3) { box.hidden = true; last = null; return Promise.resolve(null); }
				var my = ++seq;
				return post('task/quality', { title: title, notes: val(f, 'notes'), checklist: val(f, 'checklist'), due_date: val(f, 'due_date'), effort: val(f, 'effort'), assignee: val(f, 'assignee'), url: val(f, 'url') }).then(function (q) {
					if (my !== seq) { return last; }
					last = q;
					var tone = q.block ? 'is-bad' : (q.score >= 80 ? 'is-good' : 'is-warn');
					box.className = 'sap-quality ' + tone;
					box.hidden = false;
					box.innerHTML = '<div class="sap-quality-head"><b class="sap-quality-score" style="--p:' + q.score + '%">' + q.score.toLocaleString('fa-IR') + '</b><span><b>' + (q.block ? 'این کار هنوز قابل ثبت نیست' : (q.score >= 80 ? 'تعریف کار شفاف و قابل اندازه‌گیری است' : 'قابل ثبت است؛ بهترش کنید')) + '</b><small>کیفیت تعریف کار: مشخص، قابل اندازه‌گیری، شدنی در زمانش، یک کار، با شرح روشن</small></span></div>' +
						(q.issues.length ? '<ul>' + q.issues.map(function (i) { return '<li class="is-' + i.level + '"><b>' + esc(i.msg) + '</b>' + (i.fix ? '<small>' + esc(i.fix) + '</small>' : '') + '</li>'; }).join('') + '</ul>' : '');
					return q;
				}).catch(function () { return null; });
			};
			var later = function () { clearTimeout(timer); timer = setTimeout(run, 650); };
			f.addEventListener('input', later);
			f.addEventListener('change', later);
			f.addEventListener('submit', function (ev) {
				if (f._qok) { f._qok = false; return; }
				ev.preventDefault();
				ev.stopImmediatePropagation();
				clearTimeout(timer);
				run().then(function (q) {
					if (q && q.block) {
						toast('کار هنوز قابل ثبت نیست؛ موارد قرمز را درست کنید.', true);
						box.scrollIntoView({ behavior: 'smooth', block: 'center' });
						return;
					}
					f._qok = true;
					if (f.requestSubmit) { f.requestSubmit(sub); } else { f.submit(); }
				});
			}, true);
		});
	})();
	/* ---- Services library: import a checklist, edit items ---- */
	(function () {
		document.addEventListener('submit', function (ev) {
			var f = ev.target.closest('[data-sap-svc-form]');
			if (!f) { return; }
			ev.preventDefault();
			var fd = new FormData(f);
			fd.append('do', 'import');
			var b = f.querySelector('[type=submit]');
			busy(b, 'در حال خواندن فایل…');
			api('services', { method: 'POST', body: fd }).then(function (r) { toast(r.msg); setTimeout(function () { location.href = location.pathname + '?s=' + encodeURIComponent(r.id); }, 900); }).catch(function (e) { idle(b); toast(e.message, true); });
		});
		document.addEventListener('change', function (ev) {
			var row = ev.target.closest('[data-sap-svc-item]');
			if (!row || !ev.target.getAttribute('data-f')) { return; }
			var fields = {}; fields[ev.target.getAttribute('data-f')] = ev.target.value;
			var chip = ev.target.closest('.sap-pb-chip');
			if (chip && /^(unit|rep|std)$/.test(ev.target.getAttribute('data-f'))) { chip.classList.toggle('is-set', !!ev.target.value.trim()); }
			post('services', { do: 'item', id: row.closest('[data-sap-svc]').getAttribute('data-sap-svc'), item: row.getAttribute('data-sap-svc-item'), fields: fields }).then(function () { toast('ذخیره شد'); }).catch(function (e) { toast(e.message, true); });
		});
		document.addEventListener('click', function (ev) {
			var rm = ev.target.closest('[data-sap-svc-rm]');
			if (rm) {
				var row = rm.closest('[data-sap-svc-item]');
				post('services', { do: 'item', id: row.closest('[data-sap-svc]').getAttribute('data-sap-svc'), item: row.getAttribute('data-sap-svc-item'), fields: { remove: 1 } }).then(function () { row.remove(); }).catch(function (e) { toast(e.message, true); });
				return;
			}
			var del = ev.target.closest('[data-sap-svc-del]');
			if (del) {
				var sv = del.closest('[data-sap-svc]');
				var nm = sv.querySelector('[data-sap-svc-name]');
				if (!confirm('خدمت «' + (nm ? nm.value : '') + '» حذف شود؟ پروژه‌هایی که از آن ساخته شده‌اند کارهایشان را نگه می‌دارند.')) { return; }
				post('services', { do: 'delete', id: sv.getAttribute('data-sap-svc') }).then(function (r) { toast(r.msg); setTimeout(function () { location.href = location.pathname; }, 600); }).catch(function (e) { toast(e.message, true); });
				return;
			}
			var doc = ev.target.closest('[data-sap-svc]');
			if (!doc) { return; }
			var sid = doc.getAttribute('data-sap-svc');
			var edit = function (op, args, reload) {
				return post('services', { do: 'edit', id: sid, op: op, args: args }).then(function () { if (reload) { location.reload(); } else { toast('ذخیره شد'); } }).catch(function (e) { toast(e.message, true); });
			};
			var fold = ev.target.closest('[data-sap-stage-fold]');
			if (fold) {
				var st = fold.closest('.sap-pb-stage');
				var open = st.classList.toggle('is-folded');
				fold.setAttribute('aria-expanded', open ? 'false' : 'true');
				return;
			}
			var ph = ev.target.closest('[data-sap-phase]');
			if (ph) {
				var op = ph.getAttribute('data-sap-phase');
				var stage = ph.closest('.sap-pb-stage');
				if (op === 'phase_delete' && !confirm('مرحله «' + stage.querySelector('[data-sap-phase-name]').value + '» با همه آیتم‌هایش حذف شود؟')) { return; }
				edit(op, { phase: stage.getAttribute('data-pi'), dir: ph.getAttribute('data-dir') || '' }, true);
				return;
			}
			var mv = ev.target.closest('[data-sap-item-move]');
			if (mv) {
				var li = mv.closest('[data-sap-svc-item]');
				var dir = mv.getAttribute('data-sap-item-move');
				var to = dir === 'up' ? li.previousElementSibling : li.nextElementSibling;
				if (!to) { return; }
				if (dir === 'up') { to.before(li); } else { to.after(li); }
				mv.focus();
				edit('item_move', { item: li.getAttribute('data-sap-svc-item'), dir: dir });
			}
			var sh = ev.target.closest('[data-sap-svc-sheet]');
			if (sh) {
				busy(sh, 'در حال نوشتن در گوگل شیت…');
				post('services', { do: 'sheet', id: sid }).then(function (r) { toast(r.msg); setTimeout(function () { location.reload(); }, 700); }).catch(function (e) { idle(sh); toast(e.message, true); });
			}
		});
		document.addEventListener('change', function (ev) {
			var doc = ev.target.closest('[data-sap-svc]');
			if (!doc) {
				var fi = ev.target.closest(':is(.sap-pb-drop, .sap-ck-drop) input[type=file]');
				if (fi) { var nm = fi.parentNode.querySelector('[data-sap-file-name]'); if (nm) { nm.textContent = fi.files.length ? fi.files[0].name : ''; } fi.closest(':is(.sap-pb-drop, .sap-ck-drop)').classList.toggle('is-picked', !!fi.files.length); }
				return;
			}
			var sid = doc.getAttribute('data-sap-svc');
			if (ev.target.matches('[data-sap-svc-name], [data-sap-svc-desc]')) {
				post('services', { do: 'save', id: sid, name: doc.querySelector('[data-sap-svc-name]').value, desc: doc.querySelector('[data-sap-svc-desc]').value }).then(function () { toast('ذخیره شد'); }).catch(function (e) { toast(e.message, true); });
				return;
			}
			if (ev.target.matches('[data-sap-phase-name]')) {
				post('services', { do: 'edit', id: sid, op: 'phase_rename', args: { phase: ev.target.closest('.sap-pb-stage').getAttribute('data-pi'), name: ev.target.value } }).then(function () { toast('ذخیره شد'); }).catch(function (e) { toast(e.message, true); });
			}
			var row = ev.target.closest('[data-sap-svc-item]');
			if (row && ev.target.matches('[data-f="unit"]')) { row.classList.toggle('is-counted', !!ev.target.value.trim()); }
			if (row && ev.target.matches('[data-f="rep"]')) { row.classList.toggle('is-monthly', !!ev.target.value); }
		});
		// Item notes grow with their lines (a line starting with «-» is a checklist row).
		var grow = function (ta) { ta.style.height = 'auto'; ta.style.height = ta.scrollHeight + 'px'; };
		document.querySelectorAll('textarea.sap-pb-item-n').forEach(grow);
		document.addEventListener('input', function (ev) { if (ev.target.matches('textarea.sap-pb-item-n')) { grow(ev.target); } });
		document.addEventListener('submit', function (ev) {
			var add = ev.target.closest('[data-sap-item-add], [data-sap-phase-add]');
			if (!add) { return; }
			ev.preventDefault();
			var doc = add.closest('[data-sap-svc]');
			var stage = add.closest('.sap-pb-stage');
			var b = add.querySelector('[type=submit]');
			busy(b, '…');
			var args = add.hasAttribute('data-sap-phase-add') ? { name: add.name.value } : { phase: stage.getAttribute('data-pi'), t: add.t.value, role: add.role.value };
			post('services', { do: 'edit', id: doc.getAttribute('data-sap-svc'), op: add.hasAttribute('data-sap-phase-add') ? 'phase_add' : 'item_add', args: args }).then(function () { location.reload(); }).catch(function (e) { idle(b); toast(e.message, true); });
		});
	})();

	/* ---- Project charter and the planner ---- */
	(function () {
		var form = document.querySelector('form[data-sap-charter]');
		var pl = document.querySelector('[data-sap-planner]');
		if (!form && !pl) { return; }
		var pid = (form || pl).getAttribute(form ? 'data-sap-charter' : 'data-sap-planner');
		var collect = function () {
			var d = { team: {}, uh: {}, services: [] };
			form.querySelectorAll('input[name^="uh["]').forEach(function (h) { d.uh[h.name.slice(3, -1)] = h.value; });
			['start', 'months', 'hours', 'goal', 'extras', 'client', 'out'].forEach(function (k) { var el = form.elements[k]; d[k] = el ? el.value : ''; });
			form.querySelectorAll('select[name^="team["]').forEach(function (s) { d.team[s.name.slice(5, -1)] = s.value; });
			form.querySelectorAll('[data-sap-csvc]').forEach(function (box) {
				if (!box.querySelector('[data-sap-csvc-on]').checked) { return; }
				var sv = { sid: box.getAttribute('data-sap-csvc'), off: [], qty: {}, done: {} };
				box.querySelectorAll('[data-sap-citem]').forEach(function (c) { if (!c.checked) { sv.off.push(c.getAttribute('data-sap-citem')); } });
				box.querySelectorAll('[data-sap-cdone][aria-pressed="true"]').forEach(function (b) { sv.done[b.getAttribute('data-sap-cdone')] = b.getAttribute('data-note') || ''; });
				box.querySelectorAll('[data-sap-cqty]').forEach(function (q) { if (q.value) { sv.qty[q.getAttribute('data-sap-cqty')] = q.value; } });
				d.services.push(sv);
			});
			return d;
		};
		if (form) {
			var phaseState = function (fs) {
				var all = fs.querySelector('[data-sap-cphase-all]');
				var items = fs.querySelectorAll('[data-sap-citem]');
				var n = Array.prototype.filter.call(items, function (c) { return c.checked; }).length;
				all.checked = n === items.length;
				all.indeterminate = n > 0 && n < items.length;
			};
			form.querySelectorAll('.sap-svc-phase').forEach(phaseState);
			// One hours row per chosen person (several roles, one row); typed values are kept.
			var syncPeople = function () {
				var list = form.querySelector('[data-sap-uh-list]');
				if (!list) { return; }
				var keep = {}, seen = [];
				list.querySelectorAll('input').forEach(function (h) { keep[h.name.slice(3, -1)] = h.value; });
				var def = (form.querySelector('[data-sap-uh-default]') || {}).value || 30;
				var rows = '';
				form.querySelectorAll('select[name^="team["]').forEach(function (s) {
					s.closest('.sap-team-slot').classList.toggle('is-empty', s.value === '0');
					if (s.value === '0' || seen.indexOf(s.value) > -1) { return; }
					seen.push(s.value);
					rows += '<label class="sap-uh-row" data-uid="' + esc(s.value) + '"><span>' + esc(s.options[s.selectedIndex].text) + '</span><span class="sap-input-unit"><input type="number" name="uh[' + esc(s.value) + ']" min="1" max="60" value="' + esc(keep[s.value] || def) + '"><em>ساعت</em></span></label>';
				});
				list.innerHTML = rows;
				form.querySelector('.sap-uh-empty').hidden = seen.length > 0;
			};
			var showBody = function (box, open) {
				var body = box.querySelector('.sap-svc-pick-body');
				var b = box.querySelector('[data-sap-csvc-open]');
				body.hidden = !open;
				b.setAttribute('aria-expanded', open ? 'true' : 'false');
				b.textContent = open ? 'بستن جزئیات' : 'جزئیات';
			};
			// «Done before»: the item stays in the service but is not planned again.
			var setDone = function (b, on, note) {
				b.setAttribute('aria-pressed', on ? 'true' : 'false');
				b.textContent = on ? 'انجام شده' : 'قبلاً انجام شده؟';
				if (note !== undefined) { b.setAttribute('data-note', note); }
				b.closest('li').classList.toggle('is-prior', on);
			};
			form.addEventListener('click', function (ev) {
				var ob = ev.target.closest('[data-sap-csvc-open]');
				if (ob) { var box = ob.closest('[data-sap-csvc]'); showBody(box, box.querySelector('.sap-svc-pick-body').hidden); return; }
				var db = ev.target.closest('[data-sap-cdone]');
				if (db) { setDone(db, db.getAttribute('aria-pressed') !== 'true'); return; }
				var pd = ev.target.closest('[data-sap-cphase-done]');
				if (pd) {
					ev.preventDefault();
					var bs = pd.closest('.sap-svc-phase').querySelectorAll('[data-sap-cdone]');
					var all = Array.prototype.every.call(bs, function (b) { return b.getAttribute('aria-pressed') === 'true'; });
					bs.forEach(function (b) { setDone(b, !all); });
					return;
				}
				var find = ev.target.closest('[data-sap-prior-find]');
				if (find) {
					var list = form.querySelector('[data-sap-prior-list]');
					busy(find, 'در حال گشتن در کارهای پروژه…');
					post('charter/' + pid, { do: 'match' }).then(function (r) {
						idle(find);
						list.hidden = false;
						if (!r.items.length) { list.innerHTML = '<p class="sap-muted sap-small">کاری در اکشن پلن این پروژه پیدا نشد که با آیتم‌های خدمات بخواند.</p>'; return; }
						list.innerHTML = '<p class="sap-small">این آیتم‌ها در کارهای فعلی پروژه هستند. تیک‌خورده‌ها «قبلاً انجام شده» می‌شوند و دوباره کار برایشان ساخته نمی‌شود:</p>' + r.items.map(function (x) {
							return '<label class="sap-check"><input type="checkbox" checked data-key="' + esc(x.key) + '" data-why="' + esc(x.why) + '"> <span><b>' + esc(x.t) + '</b><small>' + esc(x.why) + '</small></span></label>';
						}).join('') + '<button type="button" class="sap-btn is-small is-primary" data-sap-prior-apply>علامت زدن و ذخیره</button>';
					}).catch(function (e) { idle(find); toast(e.message, true); });
					return;
				}
				var ap = ev.target.closest('[data-sap-prior-apply]');
				if (ap) {
					ap.closest('[data-sap-prior-list]').querySelectorAll('input[data-key]:checked').forEach(function (c) {
						var k = c.getAttribute('data-key').split(':');
						var b = form.querySelector('[data-sap-csvc="' + k[0] + '"] [data-sap-cdone="' + k.slice(1).join(':') + '"]');
						if (b) { setDone(b, true, c.getAttribute('data-why')); }
					});
					form.requestSubmit();
				}
			});
			form.addEventListener('change', function (ev) {
				var on = ev.target.closest('[data-sap-csvc-on]');
				if (on) { var box = on.closest('[data-sap-csvc]'); box.classList.toggle('is-on', on.checked); showBody(box, on.checked); return; }
				var pa = ev.target.closest('[data-sap-cphase-all]');
				if (pa) { pa.closest('.sap-svc-phase').querySelectorAll('[data-sap-citem]').forEach(function (c) { c.checked = pa.checked; }); return; }
				var it = ev.target.closest('[data-sap-citem]');
				if (it) { phaseState(it.closest('.sap-svc-phase')); return; }
				if (ev.target.matches('select[name^="team["]')) { syncPeople(); }
			});
			form.addEventListener('submit', function (ev) {
				ev.preventDefault();
				var b = form.querySelector('.sap-dossier-save');
				busy(b, 'در حال ذخیره…');
				post('charter/' + pid, { do: 'save', charter: collect() }).then(function (r) { toast(r.msg); setTimeout(function () { location.reload(); }, 700); }).catch(function (e) { idle(b); toast(e.message, true); });
			});
		}
		if (!pl) { return; }
		var qs = pl.querySelector('[data-sap-plan-qs]');
		var state = pl.querySelector('[data-sap-plan-state]');
		var faN = function (n) { return Number(n || 0).toLocaleString('fa-IR'); };
		// The interview: what the planner understood, items that look done, the next questions.
		var render = function (r) {
			var h = '';
			if (r.understanding) {
				h += '<div class="sap-brief is-live"><h3>برداشت برنامه‌ریز تا اینجا</h3><p>' + esc(r.understanding).replace(/\n/g, '<br>') + '</p>' + (r.tips && r.tips.length ? '<ul>' + r.tips.map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('') + '</ul>' : '') + '</div>';
			}
			h += '<form class="sap-iv" data-sap-plan-answers data-round="' + esc(r.round) + '">';
			if (r.already && r.already.length) {
				h += '<fieldset class="sap-iv-prior"><legend>به نظر قبلاً انجام شده‌اند؛ دوباره برنامه‌ریزی نشوند؟</legend>' + r.already.map(function (a) {
					return '<label class="sap-check"><input type="checkbox" checked data-key="' + esc(a.key) + '" data-why="' + esc(a.why) + '"> <span><b>' + esc(a.t) + '</b><small>' + esc(a.why) + '</small></span></label>';
				}).join('') + '</fieldset>';
			}
			var asks = (r.questions || []).filter(function (q) { return q.kind !== 'info'; });
			(r.questions || []).forEach(function (q, i) {
				h += '<div class="sap-iv-q' + (q.kind === 'info' ? ' is-info' : '') + '" data-id="' + esc(q.id) + '" data-q="' + esc(q.q) + '" data-kind="' + esc(q.kind) + '">';
				h += '<b>' + esc(q.q) + '</b>' + (q.why ? '<small>' + esc(q.why) + '</small>' : '');
				if (q.kind === 'number') { h += '<input type="number" min="0" name="a" aria-label="' + esc(q.q) + '">'; }
				if (q.kind === 'text') { h += '<textarea name="a" rows="2" placeholder="' + esc(q.ph || '') + '" aria-label="' + esc(q.q) + '"></textarea>'; }
				if (q.kind === 'choice') {
					h += '<div class="sap-iv-opts">' + (q.options || []).map(function (o) {
						return '<label class="sap-iv-opt"><input type="' + (q.multi ? 'checkbox' : 'radio') + '" name="o' + i + '" value="' + esc(o) + '"><span>' + esc(o) + '</span></label>';
					}).join('') + '</div><input type="text" name="a" placeholder="' + esc(q.ph || 'توضیح بیشتر (اختیاری)') + '" aria-label="' + esc(q.q + ' — توضیح') + '">';
				}
				h += '</div>';
			});
			if (asks.length || (r.already && r.already.length)) {
				h += '<div class="sap-iv-foot"><button type="submit" class="sap-btn is-primary" data-next="1">' + (asks.length ? 'ثبت و ادامه گفت‌وگو' : 'ثبت') + '</button>' + (r.round > 1 ? '<button type="submit" class="sap-btn is-ghost">کافی است؛ ثبت و رفتن به برنامه</button>' : '') + '</div>';
			}
			if (!asks.length) {
				h += '<p class="sap-alert is-good sap-small">برنامه‌ریز اطلاعات کافی دارد. «ساخت پیش‌نمایش» را بزنید.</p>';
			}
			h += '</form>';
			qs.innerHTML = h;
			pl.querySelectorAll('.sap-brief:not(.is-live)').forEach(function (x) { x.hidden = !!r.understanding; });
			state.textContent = 'دور ' + faN(r.round) + ' گفت‌وگو';
		};
		var askRound = function (b) {
			if (b) { busy(b, 'برنامه‌ریز در حال خواندن پروژه…'); }
			state.textContent = 'برنامه‌ریز در حال خواندن پروژه و جواب‌ها…';
			return post('charter/' + pid, { do: 'questions' }).then(function (r) { if (b) { idle(b); } render(r); qs.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }).catch(function (e) { if (b) { idle(b); } state.textContent = ''; toast(e.message, true); });
		};
		pl.addEventListener('click', function (ev) {
			var ask = ev.target.closest('[data-sap-plan-ask]');
			if (ask) { askRound(ask); return; }
			var run = ev.target.closest('[data-sap-plan-run]');
			if (run) {
				busy(run, 'در حال برنامه‌ریزی…');
				var step = function (n) {
					post('charter/' + pid, { do: 'plan', step: n }).then(function (r) {
						state.textContent = r.msg + ' (' + Math.min(r.step, r.of).toLocaleString('fa-IR') + ' از ' + r.of.toLocaleString('fa-IR') + ' فاز)';
						if (r.done) { toast('پیش‌نمایش برنامه آماده شد.'); setTimeout(function () { location.reload(); }, 600); return; }
						step(r.step);
					}).catch(function (e) { idle(run); state.textContent = ''; toast(e.message, true); });
				};
				step(0);
				return;
			}
			var mk = ev.target.closest('[data-sap-plan-create]');
			if (mk) {
				busy(mk, 'در حال ساخت کارها…');
				post('charter/' + pid, { do: 'create' }).then(function (r) { toast(r.msg); setTimeout(function () { location.reload(); }, 900); }).catch(function (e) { idle(mk); toast(e.message, true); });
				return;
			}
			var rb = pl.querySelector('[data-sap-rebuild]');
			if (ev.target.closest('[data-sap-plan-rebuild]')) { rb.hidden = false; rb.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); return; }
			if (ev.target.closest('[data-sap-rebuild-no]')) { rb.hidden = true; return; }
			var go = ev.target.closest('[data-sap-rebuild-go]');
			if (go) {
				busy(go, 'در حال پاک کردن و ساخت…');
				post('charter/' + pid, { do: 'rebuild', keep: rb.querySelector('[data-sap-rebuild-keep]').checked ? 1 : 0 }).then(function (r) { toast(r.msg); setTimeout(function () { location.reload(); }, 1100); }).catch(function (e) { idle(go); toast(e.message, true); });
			}
		});
		pl.addEventListener('submit', function (ev) {
			var f = ev.target.closest('[data-sap-plan-answers]');
			if (!f) { return; }
			ev.preventDefault();
			var next = ev.submitter && ev.submitter.getAttribute('data-next');
			var ans = [];
			f.querySelectorAll('.sap-iv-q[data-id]').forEach(function (q) {
				var picked = Array.prototype.map.call(q.querySelectorAll('.sap-iv-opt input:checked'), function (o) { return o.value; }).join('، ');
				var a = q.querySelector('[name=a]');
				var v = a ? a.value.trim() : '';
				v = picked && v ? picked + ' — ' + v : (picked || v);
				if (v) { ans.push({ id: q.getAttribute('data-id'), q: q.getAttribute('data-q'), a: v }); }
			});
			var prior = Array.prototype.map.call(f.querySelectorAll('.sap-iv-prior input:checked'), function (c) { return { key: c.getAttribute('data-key'), why: c.getAttribute('data-why') }; });
			var b = ev.submitter || f.querySelector('[type=submit]');
			busy(b, 'در حال ثبت…');
			post('charter/' + pid, { do: 'answer', answers: ans, prior: prior, round: f.getAttribute('data-round') }).then(function (r) {
				if (next && f.querySelector('.sap-iv-q:not(.is-info)')) { toast(r.msg); askRound(null); return; }
				toast(r.msg + ' حالا «ساخت پیش‌نمایش» را بزنید.');
				setTimeout(function () { location.reload(); }, 900);
			}).catch(function (e) { idle(b); toast(e.message, true); });
		});
		pl.addEventListener('change', function (ev) {
			var li = ev.target.closest('[data-sap-ptask]');
			if (!li) { return; }
			var on = li.querySelector('[data-sap-ptask-on]').checked;
			var wk = li.querySelector('[data-sap-ptask-week]');
			li.classList.toggle('is-off', !on);
			post('charter/' + pid, { do: 'toggle', id: li.getAttribute('data-sap-ptask'), on: on ? 1 : 0, week: wk ? wk.value : null }).catch(function (e) { toast(e.message, true); });
		});
	})();

	// Week board: open on this week (scroll the board only, never the page).
	(function () {
		var now = document.querySelector('[data-sap-weeks] .sap-week.is-now');
		var wrap = now && now.closest('.sap-board-wrap');
		if (!wrap || location.hash) { return; }
		var w = wrap.getBoundingClientRect(), r = now.getBoundingClientRect();
		wrap.scrollLeft += (r.left + r.width / 2) - (w.left + w.width / 2);
	})();
	/* ---- Work standards: picker in task forms, the grid on a task ---- */
	(function () {
		var fa = function (v) { return String(v).replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }).replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }); };		var sync = function (box) {
			var sel = box.querySelector('[data-sap-std-select]');
			var unit = sel.options[sel.selectedIndex].getAttribute('data-unit');
			box.querySelector('[data-sap-std-units]').hidden = !unit;
			box.querySelector('[data-sap-std-unit]').textContent = unit || '';
		};
		// None / a ready checklist / items by hand: one at a time.
		var mode = function (ck, m) {
			ck.setAttribute('data-mode', m);
			ck.querySelectorAll('[data-sap-ckf-mode]').forEach(function (r) { r.checked = r.value === m; });
			ck.querySelectorAll('[data-pane]').forEach(function (p) { p.hidden = p.getAttribute('data-pane') !== m; });
			var tg = ck.querySelector('[data-sap-check-toggle]');
			if (tg && tg.checked !== (m === 'hand')) { tg.checked = m === 'hand'; tg.dispatchEvent(new Event('change', { bubbles: true })); }
			var box = ck.querySelector('[data-sap-std-field]');
			if (box && m !== 'ready') { box.querySelector('[data-sap-std-select]').value = ''; sync(box); }
		};
		window.sapCkfMode = mode;
		document.addEventListener('change', function (ev) {
			var r = ev.target.closest('[data-sap-ckf-mode]');
			if (r) {
				var ck = r.closest('[data-sap-ckf]');
				ck._manual = true;
				mode(ck, r.value);
				if (r.value === 'ready') { ck.querySelector('[data-sap-std-select]').focus(); }
				return;
			}
			var box = ev.target.closest('[data-sap-std-field]');
			if (box && ev.target.matches('[data-sap-std-select]')) { box.closest('[data-sap-ckf]')._manual = true; sync(box); }
		});
		// The title suggests the checklist and the count: «آپلود ۳۶ محصول».
		document.addEventListener('input', function (ev) {
			if (ev.target.name !== 'title') { return; }
			var form = ev.target.form;
			var ck = form && form.querySelector('[data-sap-ckf]');
			var box = ck && ck.querySelector('[data-sap-std-field]');
			if (!box || ck._manual || ck.getAttribute('data-mode') === 'hand') { return; }
			var t = fa(ev.target.value), bare = t.replace(/\d+(\s*عدد)?/g, ' ').replace(/\s+/g, ' ').trim(), best = null, len = 0;
			var sel = box.querySelector('[data-sap-std-select]');
			Array.prototype.forEach.call(sel.options, function (o) {
				(o.getAttribute('data-match') || '').split(',').forEach(function (m) { m = m.trim(); if (m && (t.indexOf(m) > -1 || bare.indexOf(m) > -1) && m.length > len) { best = o; len = m.length; } });
			});
			mode(ck, best ? 'ready' : 'none');
			sel.value = best ? best.value : '';
			if (best && best.getAttribute('data-unit')) {
				var n = t.match(/(\d+)/);
				if (n) { box.querySelector('[name="work_n"]').value = n[1]; }
			}
			sync(box);
		});

		// Hints: hidden until asked for, and the choice is kept.
		var hints = function (g) {
			var on = false;
			try { on = localStorage.getItem('sapWgHints') === '1'; } catch (e) {}
			g.classList.toggle('show-hints', on);
			var hb = g.querySelector('[data-sap-wg-hints]');
			if (hb) { hb.setAttribute('aria-pressed', on ? 'true' : 'false'); }
		};
		document.querySelectorAll('[data-sap-work]').forEach(hints);
		document.addEventListener('sap:content', function (ev) { ev.detail.querySelectorAll('[data-sap-work]').forEach(hints); });
		document.addEventListener('click', function (ev) {
			var hb = ev.target.closest('[data-sap-wg-hints]');
			if (!hb) { return; }
			try { localStorage.setItem('sapWgHints', hb.getAttribute('aria-pressed') === 'true' ? '0' : '1'); } catch (e) {}
			document.querySelectorAll('[data-sap-work]').forEach(hints);
		});
		var send = function (grid, d, b) {
			d.html = 1;
			if (b) { b.disabled = true; }
			return post('task/' + grid.getAttribute('data-sap-work') + '/work', d).then(function (r) {
				if (r.html !== undefined) {
					var wrap = document.createElement('div');
					wrap.innerHTML = r.html;
					var next = wrap.firstElementChild;
					if (next) {
						// Keep the units that were open; a unit just finished hands over to the next one to do.
						var open = Array.prototype.map.call(grid.querySelectorAll('.sap-wg-unit[open]'), function (u) { return u.getAttribute('data-row'); });
						if (open.length || grid.querySelector('.sap-wg-unit')) {
							next.querySelectorAll('.sap-wg-unit').forEach(function (u) { u.open = open.indexOf(u.getAttribute('data-row')) > -1; });
							var cur = next.querySelector('.sap-wg-unit[data-row="' + d.row + '"]');
							if (cur && cur.classList.contains('is-ok') && (d.do === 'tick' || d.do === 'all')) {
								cur.open = false;
								var todo = next.querySelector('.sap-wg-unit:not(.is-ok):not(.is-locked)');
								if (todo) { todo.open = true; }
							}
						}
						hints(next);
						grid.replaceWith(next);
					} else { grid.remove(); }
				}
				if (d.do !== 'tick' && d.do !== 'link' && d.do !== 'name') { toast(r.msg); }
				return r;
			}).catch(function (e) { if (b) { b.disabled = false; } toast(e.message, true); });
		};
		document.addEventListener('click', function (ev) {
			var b = ev.target.closest('[data-sap-wg]');
			if (!b || b.tagName === 'INPUT') { return; }
			var grid = b.closest('[data-sap-work]');
			var tr = b.closest('[data-row]');
			var d = { do: b.getAttribute('data-sap-wg'), row: tr ? tr.getAttribute('data-row') : -1, step: b.getAttribute('data-step') || '' };
			if (d.do === 'tick') { d.on = b.getAttribute('aria-pressed') !== 'true'; }
			if (d.do === 'all') { d.on = !!b.getAttribute('data-on'); }
			if (d.do === 'flag' || d.do === 'sample_back') {
				var note = window.prompt('چه چیزی باید اصلاح شود؟');
				if (!note || !note.trim()) { return; }
				d.note = note.trim();
			}
			if (d.do === 'remove' && !confirm('چک‌لیست از این کار برداشته شود؟ تیک‌ها و لینک‌های ثبت‌شده پاک می‌شوند.')) { return; }
			send(grid, d, b);
		});
		document.addEventListener('change', function (ev) {
			var el = ev.target.closest('[data-sap-wg]');
			if (!el) { return; }
			var grid = el.closest('[data-sap-work]');
			var tr = el.closest('[data-row]');
			var d = { do: el.getAttribute('data-sap-wg'), row: tr ? tr.getAttribute('data-row') : -1, step: el.getAttribute('data-step') || '' };
			if (el.type === 'checkbox') { d.on = el.checked; }
			if (d.do === 'link') { d.url = el.value.trim(); }
			if (d.do === 'name') { d.n = el.value.trim(); }
			send(grid, d);
		});
		document.addEventListener('submit', function (ev) {
			var f = ev.target.closest('[data-sap-wg-rows]');
			if (!f) { return; }
			ev.preventDefault();
			send(f.closest('[data-sap-work]'), { do: 'rows', n: f.n.value, names: f.names.value }, f.querySelector('[type=submit]'));
		});
	})();

	/* ---- Work checklists page ---- */
	(function () {
		var upload = function (fd, b) {
			fd.append('do', 'save');
			if (b) { busy(b, '…'); }
			return api('standards', { method: 'POST', body: fd }).then(function (r) { toast(r.msg); setTimeout(function () { location.href = location.pathname + '?s=' + encodeURIComponent(r.id); }, 600); }).catch(function (e) { if (b) { idle(b); } toast(e.message, true); });
		};
		document.addEventListener('submit', function (ev) {
			var f = ev.target.closest('[data-sap-std-form]');
			if (!f) { return; }
			ev.preventDefault();
			var fd = new FormData(f);
			if (f.file && f.file.files.length) { fd.delete('items'); }
			upload(fd, f.querySelector('[type=submit]'));
		});
		var doc = document.querySelector('[data-sap-std]');
		if (!doc) { return; }
		var id = doc.getAttribute('data-sap-std');
		var save = function (f) { return post('standards', Object.assign({ do: 'save', id: id }, f)).then(function () { toast('ذخیره شد'); }).catch(function (e) { toast(e.message, true); }); };
		var step = function (op, args, reload) { return post('standards', { do: 'step', id: id, op: op, args: args }).then(function () { if (reload) { location.reload(); } else { toast('ذخیره شد'); } }).catch(function (e) { toast(e.message, true); }); };
		doc.addEventListener('change', function (ev) {
			var el = ev.target;
			if (el.matches('[data-sap-std-replace]')) {
				if (!el.files.length) { return; }
				var fd = new FormData();
				fd.append('id', id);
				fd.append('name', doc.querySelector('[data-sap-std-f="name"]').value);
				fd.append('file', el.files[0]);
				upload(fd);
				return;
			}
			var f = el.getAttribute('data-sap-std-f');
			if (f) {
				var o = {};
				o[f] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value;
				if (f === 'unit') { save(o).then(function () { location.reload(); }); } else { save(o); }
				return;
			}
			var li = el.closest('[data-sap-std-step]');
			if (li && el.getAttribute('data-k')) {
				var a = { step: li.getAttribute('data-sap-std-step') };
				a[el.getAttribute('data-k')] = el.value;
				step('set', a);
			}
		});
		doc.addEventListener('click', function (ev) {
			var b = ev.target.closest('[data-sap-std-op]');
			if (!b) { return; }
			var li = b.closest('[data-sap-std-step]');
			var op = b.getAttribute('data-sap-std-op');
			if (op === 'req' && li) {
				var opt = b.getAttribute('aria-pressed') !== 'true';				b.setAttribute('aria-pressed', opt ? 'true' : 'false');
				b.textContent = opt ? 'اختیاری' : 'اجباری';
				li.classList.toggle('is-opt', opt);
				step('set', { step: li.getAttribute('data-sap-std-step'), req: opt ? 0 : 1 });
			} else if (op === 'move' && li) {
				var dir = b.getAttribute('data-dir');
				var to = dir === 'up' ? li.previousElementSibling : li.nextElementSibling;
				if (!to) { return; }
				if (dir === 'up') { to.before(li); } else { to.after(li); }
				b.focus();
				step('move', { step: li.getAttribute('data-sap-std-step'), dir: dir });
			} else if (op === 'remove' && li) {
				li.remove();
				step('remove', { step: li.getAttribute('data-sap-std-step') });
			} else if (op === 'delete') {
				if (!confirm('این چک‌لیست حذف شود؟ کارهایی که از آن ساخته شده‌اند چک‌لیستشان را نگه می‌دارند.')) { return; }
				post('standards', { do: 'delete', id: id }).then(function (r) { toast(r.msg); setTimeout(function () { location.href = location.pathname; }, 600); }).catch(function (e) { toast(e.message, true); });
			} else if (op === 'pull' || op === 'sheet') {
				busy(b, '…');
				post('standards', { do: op, id: id }).then(function (r) { toast(r.msg); setTimeout(function () { location.reload(); }, 800); }).catch(function (e) { idle(b); toast(e.message, true); });
			}
		});
		var add = doc.querySelector('[data-sap-std-add]');
		add.addEventListener('submit', function (ev) {
			ev.preventDefault();
			if (!add.t.value.trim()) { return; }
			step('add', { t: add.t.value }, true);
		});
		add.t.addEventListener('paste', function (ev) {
			var txt = (ev.clipboardData || window.clipboardData).getData('text');
			if (txt.indexOf('\n') === -1) { return; }
			ev.preventDefault();
			step('add', { t: txt }, true);
		});
	})();
})();
