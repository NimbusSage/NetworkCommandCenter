/* Copy the visible TOTP setup key. Kept in a local file so the setup page
   can run under a strict `script-src 'self'` policy. */
(function () {
    var btn = document.getElementById('copy-setup-key');
    var key = document.getElementById('setup-key');
    if (!btn || !key) return;

    function copied() {
        var old = btn.textContent;
        btn.textContent = 'Copied';
        setTimeout(function () { btn.textContent = old; }, 1500);
    }

    btn.addEventListener('click', function () {
        var secret = key.textContent.replace(/\s+/g, '');
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(secret).then(copied, function () {});
            return;
        }
        var ta = document.createElement('textarea');
        ta.value = secret;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); copied(); } catch (e) {}
        document.body.removeChild(ta);
    });
})();
