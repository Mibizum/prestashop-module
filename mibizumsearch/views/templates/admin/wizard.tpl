{*
 * Mibizum Search install wizard.
 * @license MIT
 *}
<div class="panel" id="mibizum-wizard" data-state="{$mibizum_state|escape:'htmlall':'UTF-8'}">
    <h3><i class="icon-magic"></i> {l s='Set up Mibizum Search' mod='mibizumsearch'}</h3>

    {* Step: intro *}
    <div class="mibizum-step" data-step="intro">
        <p>{l s='This wizard will connect this store' mod='mibizumsearch'} (<strong>{$mibizum_domain|escape:'htmlall':'UTF-8'}</strong>) {l s='to Mibizum: create or sign in to your account, get the keys, and run the first index.' mod='mibizumsearch'}</p>
        <p class="text-muted">{l s='The storefront widget is configured separately, from the module settings.' mod='mibizumsearch'}</p>
        <button type="button" class="btn btn-primary" id="mibizum-start">{l s='Continue' mod='mibizumsearch'}</button>
        <a class="btn btn-default" href="{$mibizum_config_url|escape:'html':'UTF-8'}">{l s='Configure manually' mod='mibizumsearch'}</a>
        <button type="button" class="btn btn-link" id="mibizum-later">{l s='Later' mod='mibizumsearch'}</button>
    </div>

    {* Step: account + key provisioning (hosted) *}
    <div class="mibizum-step" data-step="account" style="display:none;">
        <p>{l s='Sign in or create your Mibizum account. When the keys are issued they are saved here, encrypted.' mod='mibizumsearch'}</p>
        {* The frame is hidden until the setup service signals it is ready, so a
           blocked or missing page never shows a raw browser error. *}
        <div id="mibizum-connecting" style="padding:24px;text-align:center;color:#777;">
            <i class="icon-refresh icon-spin"></i> {l s='Connecting to the setup service...' mod='mibizumsearch'}
        </div>
        <div id="mibizum-frame-wrap" style="display:none;">
            <iframe id="mibizum-frame" src="{$mibizum_iframe_url|escape:'html':'UTF-8'}" style="width:100%;height:520px;border:1px solid #ccc;border-radius:4px;"></iframe>
            <p class="text-muted" style="margin-top:10px;">{l s='If this does not load, you can' mod='mibizumsearch'} <a href="{$mibizum_config_url|escape:'html':'UTF-8'}">{l s='configure manually' mod='mibizumsearch'}</a>.</p>
        </div>
        <div id="mibizum-frame-fallback" class="alert alert-warning" style="display:none;">
            <p>{l s='The setup service could not be loaded right now.' mod='mibizumsearch'}</p>
            <a class="btn btn-primary" href="{$mibizum_config_url|escape:'html':'UTF-8'}">{l s='Configure manually' mod='mibizumsearch'}</a>
            <button type="button" class="btn btn-default" id="mibizum-retry">{l s='Retry' mod='mibizumsearch'}</button>
        </div>
    </div>

    {* Step: indexing (native) *}
    <div class="mibizum-step" data-step="indexing" style="display:none;">
        <p>{l s='Connection saved. Indexing your catalog in the background.' mod='mibizumsearch'}</p>
        <div class="progress">
            <div class="progress-bar progress-bar-success" id="mibizum-bar" role="progressbar" style="width:0%;">0%</div>
        </div>
        <p class="text-muted" id="mibizum-index-status"></p>
    </div>

    {* Step: done *}
    <div class="mibizum-step" data-step="done" style="display:none;">
        <div class="alert alert-success">{l s='All set. Your search now uses the Mibizum engine.' mod='mibizumsearch'}</div>
        <a class="btn btn-primary" href="{$mibizum_config_url|escape:'html':'UTF-8'}">{l s='Go to settings' mod='mibizumsearch'}</a>
    </div>
</div>

<script type="text/javascript">
(function () {
    var AJAX = '{$mibizum_ajax_url|escape:'javascript':'UTF-8'}';
    var ORIGIN = '{$mibizum_origin|escape:'javascript':'UTF-8'}';
    var root = document.getElementById('mibizum-wizard');

    function call(action, data, cb) {
        data = data || {};
        data.ajax = 1;
        data.action = action;
        var pairs = [];
        for (var k in data) { if (data.hasOwnProperty(k)) { pairs.push(encodeURIComponent(k) + '=' + encodeURIComponent(data[k])); } }
        var xhr = new XMLHttpRequest();
        xhr.open('POST', AJAX, true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.onreadystatechange = function () {
            if (xhr.readyState === 4) {
                var r = {};
                try { r = JSON.parse(xhr.responseText); } catch (e) { r = { success: false }; }
                cb(r);
            }
        };
        xhr.send(pairs.join('&'));
    }

    function show(step) {
        var steps = root.querySelectorAll('.mibizum-step');
        for (var i = 0; i < steps.length; i++) {
            steps[i].style.display = (steps[i].getAttribute('data-step') === step) ? '' : 'none';
        }
    }

    function poll() {
        call('Stats', {}, function (r) {
            var indexed = (r.indexed === null || typeof r.indexed === 'undefined') ? 0 : parseInt(r.indexed, 10);
            var pending = parseInt(r.pending, 10) || 0;
            var total = indexed + pending;
            var pct = total > 0 ? Math.round((indexed / total) * 100) : (pending === 0 ? 100 : 0);
            var bar = document.getElementById('mibizum-bar');
            if (bar) { bar.style.width = pct + '%'; bar.textContent = pct + '%'; }
            var st = document.getElementById('mibizum-index-status');
            if (st) { st.textContent = indexed + ' indexed, ' + pending + ' pending'; }
            if (pending > 0) { setTimeout(poll, 2000); } else { call('SetState', { state: 'done' }, function () {}); show('done'); }
        });
    }

    function startIndex() {
        show('indexing');
        call('StartIndex', {}, function () { poll(); });
    }

    // Account step: the hosted setup service signals it is alive with any
    // postMessage. If nothing arrives, it is unreachable (for example the page
    // does not exist yet), so we show a clear manual fallback instead of an
    // empty frame.
    var saasResponded = false;
    var accountTimer = null;

    function box(id) { return document.getElementById(id); }

    function showFallback() {
        if (box('mibizum-connecting')) { box('mibizum-connecting').style.display = 'none'; }
        if (box('mibizum-frame-wrap')) { box('mibizum-frame-wrap').style.display = 'none'; }
        if (box('mibizum-frame-fallback')) { box('mibizum-frame-fallback').style.display = ''; }
    }

    function revealFrame() {
        if (box('mibizum-connecting')) { box('mibizum-connecting').style.display = 'none'; }
        if (box('mibizum-frame-fallback')) { box('mibizum-frame-fallback').style.display = 'none'; }
        if (box('mibizum-frame-wrap')) { box('mibizum-frame-wrap').style.display = ''; }
    }

    function enterAccount() {
        show('account');
        saasResponded = false;
        // Show only the "connecting" message; the iframe stays hidden until the
        // setup service answers, so a blocked or missing page is never visible.
        if (box('mibizum-connecting')) { box('mibizum-connecting').style.display = ''; }
        if (box('mibizum-frame-wrap')) { box('mibizum-frame-wrap').style.display = 'none'; }
        if (box('mibizum-frame-fallback')) { box('mibizum-frame-fallback').style.display = 'none'; }
        if (accountTimer) { clearTimeout(accountTimer); }
        accountTimer = setTimeout(function () { if (!saasResponded) { showFallback(); } }, 4000);
    }

    window.addEventListener('message', function (ev) {
        if (ev.origin !== ORIGIN) { return; }
        // Any message from the setup service means it loaded: reveal the frame.
        saasResponded = true;
        revealFrame();
        var d = ev.data || {};
        if (d.type === 'mibizum:keys') {
            call('SaveKeys', {
                indexer_key: d.indexer_key || '',
                search_key: d.search_key || '',
                data_source_slug: d.data_source_slug || ''
            }, function (r) {
                if (r.success) { startIndex(); }
            });
        }
    }, false);

    var startBtn = document.getElementById('mibizum-start');
    if (startBtn) { startBtn.addEventListener('click', function () { call('SetState', { state: 'account' }, function () {}); enterAccount(); }); }
    var laterBtn = document.getElementById('mibizum-later');
    if (laterBtn) { laterBtn.addEventListener('click', function () { call('SetState', { state: 'dismissed' }, function () { window.location.href = '{$mibizum_config_url|escape:'javascript':'UTF-8'}'; }); }); }
    var retryBtn = document.getElementById('mibizum-retry');
    if (retryBtn) { retryBtn.addEventListener('click', function () { var f = document.getElementById('mibizum-frame'); if (f) { f.src = f.src; } enterAccount(); }); }

    // Resume at the saved state.
    var saved = root.getAttribute('data-state');
    if (saved === 'account') { enterAccount(); }
    else if (saved === 'indexing') { startIndex(); }
    else if (saved === 'done') { show('done'); }
    else { show('intro'); }
})();
</script>
