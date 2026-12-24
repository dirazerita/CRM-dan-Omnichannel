/* Widget live chat. Pasang: <script src=".../widget.js" data-id="ID_KANAL" async></script> */
(function () {
    var s = document.currentScript || document.querySelector('script[data-id][src*="widget.js"]');
    if (!s || window.__crmWidget) return;
    window.__crmWidget = true;
    var base = new URL(s.src).origin + new URL(s.src).pathname.replace(/\/widget\.js.*$/, '');
    var id = s.getAttribute('data-id'), open = false, ready = false, wrap = document.createElement('div');
    var root = wrap.attachShadow ? wrap.attachShadow({ mode: 'open' }) : wrap;
    var frame = document.createElement('iframe'), btn = document.createElement('button'), dot = document.createElement('span'), tip = document.createElement('button'), style = document.createElement('style');
    style.textContent = ':host{all:initial}.b,.t,iframe{position:fixed;z-index:2147483000;border:0;font-family:system-ui,sans-serif}.b{bottom:20px;width:58px;height:58px;border-radius:50%;background:#0b6b53;color:#fff;cursor:pointer;box-shadow:0 6px 20px rgba(0,0,0,.25);display:flex;align-items:center;justify-content:center}.b:focus-visible,.t:focus-visible{outline:3px solid #fff;outline-offset:-6px}.d{position:absolute;top:-2px;right:-2px;min-width:20px;height:20px;border-radius:10px;background:#d92d20;font:700 12px/20px system-ui;display:none}.t{bottom:90px;max-width:260px;background:#fff;color:#1a2421;padding:12px 14px;border-radius:14px;box-shadow:0 6px 24px rgba(0,0,0,.18);font-size:14px;line-height:1.45;text-align:left;cursor:pointer;display:none}iframe{bottom:92px;width:380px;height:min(620px,calc(100vh - 112px));border-radius:16px;box-shadow:0 10px 40px rgba(0,0,0,.28);display:none;background:#fff}.on{display:block}@media(max-width:480px){iframe{inset:0!important;width:100%;height:100%;border-radius:0}.b.on{display:none}}';
    var chat = '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-8 8H4l2-3a8 8 0 1 1 15-5Z"/></svg>';
    btn.className = 'b'; btn.type = 'button'; btn.setAttribute('aria-label', 'Buka chat'); btn.innerHTML = chat; dot.className = 'd'; btn.appendChild(dot);
    tip.className = 't'; tip.type = 'button';
    frame.title = 'Live chat'; frame.src = base + '/w/' + encodeURIComponent(id); frame.setAttribute('allow', 'clipboard-write');
    function send(d) { if (ready) frame.contentWindow.postMessage(Object.assign({ crm: 1 }, d), new URL(base || location.href).origin); }
    function page() { send({ page: location.href, title: document.title, referrer: document.referrer }); }
    function toggle(v) { open = v; frame.className = v ? 'on' : ''; btn.className = v ? 'b on' : 'b'; btn.setAttribute('aria-label', v ? 'Tutup chat' : 'Buka chat'); tip.style.display = 'none'; dot.style.display = 'none'; send({ open: v }); }
    btn.onclick = function () { toggle(!open); };
    tip.onclick = function () { toggle(true); };
    addEventListener('message', function (e) {
        if (e.source !== frame.contentWindow || !e.data || !e.data.crm) return;
        var d = e.data;
        if (d.ready) {
            ready = true; page();
            btn.style.background = d.color;
            var side = d.side === 'left' ? 'left' : 'right';
            [btn, tip, frame].forEach(function (x) { x.style[side] = '20px'; });
            btn.style.display = 'flex';
            if (d.proactive && !sessionStorage.crmAjakan) setTimeout(function () { if (!open) { tip.textContent = d.proactive; tip.style.display = 'block'; sessionStorage.crmAjakan = 1; } }, d.delay * 1000);
        }
        if (d.close) toggle(false);
        if (d.unread !== undefined && !open) { dot.textContent = d.unread; dot.style.display = d.unread ? 'block' : 'none'; if (d.unread && d.text) { tip.textContent = d.text; tip.style.display = 'block'; } }
    });
    btn.style.display = 'none';
    [style, frame, tip, btn].forEach(function (x) { root.appendChild(x); });
    (document.body || document.documentElement).appendChild(wrap);
    ['pushState', 'replaceState'].forEach(function (k) { var f = history[k]; history[k] = function () { var r = f.apply(this, arguments); setTimeout(page, 50); return r; }; });
    addEventListener('popstate', page);
    window.CRMChat = { open: function () { toggle(true); }, close: function () { toggle(false); } };
})();
