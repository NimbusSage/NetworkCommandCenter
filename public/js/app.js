/**
 * NetworkCommandCenter - Core JavaScript
 */

const NCC = {
    csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || '',

    /**
     * Make an authenticated API request
     */
    async api(url, method = 'GET', data = null) {
        const opts = {
            method,
            headers: {
                'X-CSRF-Token': this.csrfToken,
                'Accept': 'application/json',
            },
        };

        if (data && method !== 'GET') {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(data);
        }

        const res = await fetch(url, opts);
        if (!res.ok) {
            const err = await res.json().catch(() => ({ error: `HTTP ${res.status}` }));
            throw new Error(err.error || `Request failed: ${res.status}`);
        }
        return res.json();
    },

    /**
     * Show/hide spinner overlay
     */
    spinner(show, message = 'Processing...') {
        let overlay = document.getElementById('spinner-overlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'spinner-overlay';
            overlay.className = 'spinner-overlay';
            overlay.innerHTML = `
                <div class="spinner-border text-primary" style="width:3rem;height:3rem" role="status"></div>
                <div class="spinner-message"></div>
            `;
            document.body.appendChild(overlay);
        }
        overlay.querySelector('.spinner-message').textContent = message;
        overlay.classList.toggle('active', show);
    },

    /**
     * Show a toast notification
     */
    toast(message, type = 'info') {
        const container = document.getElementById('toast-container') || (() => {
            const el = document.createElement('div');
            el.id = 'toast-container';
            el.style.cssText = 'position:fixed;top:1rem;right:1rem;z-index:10000;display:flex;flex-direction:column;gap:0.5rem;';
            document.body.appendChild(el);
            return el;
        })();

        const colors = { success: '#28a745', error: '#dc3545', info: '#0d6efd', warn: '#ffc107' };
        const toast = document.createElement('div');
        toast.style.cssText = `background:${colors[type] || colors.info};color:#fff;padding:0.75rem 1.25rem;border-radius:6px;font-size:0.9rem;box-shadow:0 4px 12px rgba(0,0,0,0.3);max-width:400px;opacity:0;transition:opacity 0.3s;`;
        toast.textContent = message;
        container.appendChild(toast);

        requestAnimationFrame(() => toast.style.opacity = '1');
        setTimeout(() => {
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 300);
        }, 4000);
    },

    /**
     * Append to a log output element
     */
    log(elementId, message, level = 'info') {
        const el = document.getElementById(elementId);
        if (!el) return;
        const span = document.createElement('span');
        span.className = `log-${level}`;
        span.textContent = `[${new Date().toLocaleTimeString()}] ${message}\n`;
        el.appendChild(span);
        el.scrollTop = el.scrollHeight;
    },

    /**
     * Copy text to clipboard
     */
    async copyToClipboard(text) {
        try {
            await navigator.clipboard.writeText(text);
            this.toast('Copied to clipboard', 'success');
        } catch {
            // Fallback
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.cssText = 'position:fixed;opacity:0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            ta.remove();
            this.toast('Copied to clipboard', 'success');
        }
    },
};

// Sidebar toggle for mobile
document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.getElementById('sidebar-toggle');
    const sidebar = document.getElementById('sidebar');
    if (toggle && sidebar) {
        toggle.addEventListener('click', () => sidebar.classList.toggle('open'));
        document.addEventListener('click', (e) => {
            if (sidebar.classList.contains('open') && !sidebar.contains(e.target) && e.target !== toggle) {
                sidebar.classList.remove('open');
            }
        });
    }
});
