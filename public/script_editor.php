<?php
/**
 * Scripting Portal editor — collaborative CodeMirror 6 + Yjs editor with
 * RouterOS syntax highlighting, live presence, team chat and git history.
 * Requires scripts.edit.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/scripts_helpers.php';
require_auth();
require_permission('scripts.edit');

$name = (string)($_GET['name'] ?? '');
if (!script_name_valid($name)) {
    header('Location: /scripts.php');
    exit;
}
$db = get_db();
$stmt = $db->prepare('SELECT * FROM scripts WHERE name = :n LIMIT 1');
$stmt->bindValue(':n', $name, SQLITE3_TEXT);
$meta = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
if (!$meta) {
    header('Location: /scripts.php');
    exit;
}
$content = scripts_read_current($name);
if ($content === null) {
    header('Location: /scripts.php');
    exit;
}
$canPublish = user_can('scripts.publish');
$url = scripts_public_base_url() . '/scripts/' . rawurlencode($name);

$page_title = 'Scripting Portal — ' . $name;
require_once __DIR__ . '/../includes/header.php';
?>
<style>
.editor-page {
    display: flex; flex-direction: column;
    height: calc(100vh - 128px); min-height: 560px;
    gap: .65rem;
}
.editor-topbar {
    display: flex; align-items: center; gap: .55rem; flex-wrap: wrap;
    padding: .6rem .8rem;
    background: linear-gradient(180deg, #171e2b 0%, #121824 100%);
    border: 1px solid #253043; border-radius: 12px;
    box-shadow: 0 8px 22px rgba(0, 0, 0, .28);
}
.editor-back {
    width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center;
    border-radius: 8px; border: 1px solid #2a3648; color: #9fb0c8; background: #0e141e;
    transition: all .15s ease;
}
.editor-back:hover { color: #fff; border-color: #3d5170; background: #162032; }
.editor-file { display: flex; align-items: center; gap: .5rem; min-width: 0; }
.editor-file-icon { color: #58a6ff; font-size: 1rem; }
.editor-title {
    font-family: 'JetBrains Mono', 'SFMono-Regular', Consolas, Menlo, monospace;
    font-weight: 700; color: #e6edf3; font-size: .92rem;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.editor-sub { font-size: .68rem; color: #7d8aa0; margin-top: 1px; }
.conn-badge {
    font-size: .68rem; font-weight: 600; letter-spacing: .01em;
    display: inline-flex; align-items: center; gap: .3rem;
    padding: .28rem .55rem; border-radius: 999px;
}
.presence-list { display: flex; align-items: center; gap: .15rem; margin-left: .2rem; }
.presence-avatar {
    position: relative; width: 28px; height: 28px; border-radius: 50%;
    border: 2px solid #121824; margin-left: -6px; padding: 0;
    background: var(--avatar, #58a6ff); color: #0b0f17;
    font-size: .64rem; font-weight: 800; letter-spacing: .01em;
    display: inline-flex; align-items: center; justify-content: center;
    cursor: pointer; transition: transform .12s ease, box-shadow .12s ease;
}
.presence-avatar:first-child { margin-left: 0; }
.presence-avatar:hover { transform: translateY(-2px) scale(1.06); z-index: 2; box-shadow: 0 4px 12px rgba(0, 0, 0, .45); }
.presence-avatar.is-self { border-color: #e6edf3; cursor: default; }
.presence-avatar.is-self:hover { transform: none; box-shadow: none; }
.presence-avatar.is-typing::after {
    content: ''; position: absolute; right: -2px; bottom: -2px;
    width: 9px; height: 9px; border-radius: 50%;
    background: #7ee787; border: 2px solid #121824;
    animation: typingPulse 1s ease-in-out infinite;
}
@keyframes typingPulse { 0%, 100% { opacity: 1; } 50% { opacity: .35; } }
.editor-message { width: 200px; }
.editor-actions { display: flex; align-items: center; gap: .4rem; flex-wrap: wrap; }
.editor-actions .btn { display: inline-flex; align-items: center; gap: .35rem; }
#btn-save { min-width: 86px; justify-content: center; }
#btn-save .save-dot {
    width: 7px; height: 7px; border-radius: 50%; background: #ffd166; display: none;
}
#btn-save.is-dirty .save-dot { display: inline-block; }
.editor-main {
    flex: 1; display: flex; min-height: 0;
    border: 1px solid #253043; border-radius: 12px; overflow: hidden;
    background: #0b0f17; box-shadow: 0 12px 30px rgba(0, 0, 0, .32);
}
.editor-pane { flex: 1; min-width: 0; display: flex; flex-direction: column; min-height: 0; }
.editor-container { flex: 1; min-height: 0; overflow: hidden; }
.editor-container .cm-editor { height: 100%; }
.editor-container .cm-editor.cm-focused { outline: none; }
.editor-container .cm-scroller::-webkit-scrollbar { width: 11px; height: 11px; }
.editor-container .cm-scroller::-webkit-scrollbar-thumb { background: #263143; border-radius: 8px; border: 3px solid #0b0f17; }
.editor-container .cm-scroller::-webkit-scrollbar-thumb:hover { background: #35455e; }
.editor-statusbar {
    display: flex; align-items: center; gap: .85rem; flex-wrap: wrap;
    padding: .34rem .75rem; background: #0e141e; border-top: 1px solid #1c2534;
    font-size: .7rem; color: #8697ae; font-family: 'JetBrains Mono', 'SFMono-Regular', Consolas, monospace;
}
.editor-statusbar .sb-item { display: inline-flex; align-items: center; gap: .3rem; }
.editor-statusbar .sb-mode { font-weight: 700; }
.editor-statusbar .sb-mode.live { color: #3fb950; }
.editor-statusbar .sb-mode.local { color: #8b949e; }
.editor-statusbar .sb-sep { width: 1px; height: 12px; background: #243042; }
.editor-statusbar .sb-saved.is-dirty { color: #ffd166; }
.editor-statusbar .sb-saved.is-saved { color: #3fb950; }
.sb-btn {
    background: transparent; border: 1px solid transparent; color: #8697ae;
    padding: .05rem .4rem; border-radius: 5px; font: inherit; font-size: .68rem;
    display: inline-flex; align-items: center; gap: .3rem; cursor: pointer;
}
.sb-btn:hover { color: #d6deeb; background: #162030; }
.sb-btn.is-active { color: #58a6ff; border-color: #243a5e; background: rgba(56, 139, 253, .12); }
.editor-sidebar {
    width: 330px; flex: 0 0 330px; border-left: 1px solid #253043; background: #0e131c;
    display: flex; flex-direction: column; min-height: 0;
}
.editor-sidebar-tabs {
    display: flex; border-bottom: 1px solid #1e2836; padding: .35rem .4rem 0; gap: .15rem;
}
.editor-sidebar-tab {
    flex: 1; background: transparent; border: none; color: #7d8aa0;
    font-size: .76rem; font-weight: 600; padding: .45rem .5rem;
    border-bottom: 2px solid transparent; cursor: pointer;
    display: inline-flex; align-items: center; justify-content: center; gap: .35rem;
}
.editor-sidebar-tab:hover { color: #d6deeb; }
.editor-sidebar-tab.is-active { color: #e6edf3; border-bottom-color: #58a6ff; }
.tab-badge {
    min-width: 17px; padding: 0 .3rem; border-radius: 999px;
    background: #f85149; color: #fff; font-size: .62rem; font-weight: 700; line-height: 16px;
}
.editor-sidebar-pane { flex: 1; display: flex; flex-direction: column; min-height: 0; }
.sidebar-pane-head {
    padding: .5rem .7rem; border-bottom: 1px solid #1a2331; font-size: .72rem; color: #7d8aa0;
    display: flex; justify-content: space-between; align-items: center;
}
.sidebar-scroll { flex: 1; overflow: auto; padding: .3rem .5rem; }
.hist-row { padding: .55rem .45rem; border-bottom: 1px solid #182231; font-size: .78rem; }
.hist-row:last-child { border-bottom: none; }
.hist-row:hover { background: rgba(88, 166, 255, .05); border-radius: 6px; }
.hist-sub { color: #7d8aa0; font-size: .69rem; margin-top: 2px; }
.chat-scroll { flex: 1; overflow: auto; padding: .65rem .7rem; display: flex; flex-direction: column; gap: .55rem; }
.chat-empty { color: #6b788c; font-size: .76rem; text-align: center; padding: 1.2rem .5rem; }
.chat-msg { display: flex; gap: .5rem; align-items: flex-start; }
.chat-avatar {
    width: 24px; height: 24px; border-radius: 50%; flex: 0 0 24px;
    display: inline-flex; align-items: center; justify-content: center;
    color: #0b0f17; font-size: .58rem; font-weight: 800; margin-top: 1px;
}
.chat-body { min-width: 0; flex: 1; }
.chat-meta { display: flex; align-items: baseline; gap: .4rem; font-size: .72rem; }
.chat-name { font-weight: 700; }
.chat-time { color: #6b788c; font-size: .64rem; }
.chat-text { font-size: .79rem; color: #c9d1d9; line-height: 1.45; word-break: break-word; white-space: pre-wrap; }
.chat-compose { border-top: 1px solid #1e2836; padding: .55rem .6rem; display: flex; gap: .4rem; }
.chat-compose input { flex: 1; font-size: .78rem; }
.chat-note { font-size: .7rem; color: #6b788c; padding: .45rem .7rem; border-top: 1px solid #1e2836; }
.hist-preview {
    background: #0b0f17; border: 1px solid #253043; border-radius: 8px; padding: .85rem;
    font-family: 'JetBrains Mono', 'SFMono-Regular', Consolas, Menlo, monospace;
    font-size: .78rem; color: #d6deeb; max-height: 60vh; overflow: auto; white-space: pre; margin: 0;
}
@media (max-width: 991px) {
    .editor-sidebar { display: none; width: 100%; flex: 1 1 auto; border-left: none; border-top: 1px solid #253043; }
    .editor-page.sidebar-open .editor-pane { display: none; }
    .editor-page.sidebar-open .editor-sidebar { display: flex; }
    .editor-sidebar:not(.d-none) { display: flex; }
}
</style>

<div class="content-wrapper editor-page" id="editor-page">
    <div class="editor-topbar">
        <a href="/scripts.php" class="editor-back" title="Back to Scripting Portal"><i class="fa-solid fa-arrow-left"></i></a>
        <div class="editor-file">
            <i class="fa-solid fa-file-code editor-file-icon"></i>
            <div>
                <div class="editor-title"><?= htmlspecialchars($name) ?></div>
                <div class="editor-sub">MikroTik RouterOS script · Scripting Portal</div>
            </div>
        </div>
        <span id="enabled-badge" class="badge bg-<?= (int)$meta['enabled'] === 1 ? 'success' : 'secondary' ?>"><?= (int)$meta['enabled'] === 1 ? 'Enabled' : 'Disabled' ?></span>
        <span id="conn-badge" class="badge bg-secondary conn-badge"><i class="fa-solid fa-circle-notch fa-spin"></i>Connecting</span>
        <div id="presence-list" class="presence-list"></div>
        <div class="ms-auto editor-actions">
            <input type="text" id="editor-message" class="form-control form-control-sm editor-message" maxlength="200" placeholder="Commit message (optional)">
            <button class="btn btn-sm btn-primary" id="btn-save" onclick="ED.save()" title="Save (Ctrl+S)">
                <span class="save-dot"></span><i class="fa-solid fa-floppy-disk"></i><span>Save</span>
            </button>
            <button class="btn btn-sm btn-outline-secondary" id="btn-history-toggle" onclick="ED.toggleSidebar('history')" title="History">
                <i class="fa-solid fa-clock-rotate-left"></i>
            </button>
            <button class="btn btn-sm btn-outline-secondary position-relative" id="btn-chat-toggle" onclick="ED.toggleSidebar('chat')" title="Team chat">
                <i class="fa-solid fa-comments"></i>
                <span id="chat-badge-top" class="tab-badge d-none">0</span>
            </button>
            <?php if ($canPublish): ?>
                <button class="btn btn-sm btn-outline-<?= (int)$meta['enabled'] === 1 ? 'warning' : 'success' ?>" id="btn-enable" onclick="ED.toggleEnabled()" title="<?= (int)$meta['enabled'] === 1 ? 'Disable script' : 'Enable script' ?>">
                    <i class="fa-solid fa-<?= (int)$meta['enabled'] === 1 ? 'pause' : 'play' ?>"></i>
                </button>
            <?php endif; ?>
            <button class="btn btn-sm btn-outline-secondary" onclick="ED.copyUrl()" title="Copy fetch URL"><i class="fa-solid fa-copy"></i></button>
        </div>
    </div>

    <div class="editor-main">
        <div class="editor-pane">
            <div id="editor-container" class="editor-container"></div>
            <div class="editor-statusbar">
                <span class="sb-item sb-mode local" id="status-mode">Starting…</span>
                <span class="sb-sep"></span>
                <span class="sb-item" id="status-pos">Ln 1, Col 1</span>
                <span class="sb-item d-none" id="status-sel"></span>
                <span class="sb-sep"></span>
                <span class="sb-item"><i class="fa-solid fa-code"></i>RouterOS</span>
                <span class="sb-sep"></span>
                <span class="sb-item sb-saved" id="status-saved">Ready</span>
                <span class="ms-auto d-flex align-items-center gap-1">
                    <button type="button" class="sb-btn" id="btn-wrap" onclick="ED.toggleWrap()" title="Toggle line wrap"><i class="fa-solid fa-text-width"></i>Wrap</button>
                    <button type="button" class="sb-btn" onclick="ED.fontSize(-1)" title="Smaller text"><i class="fa-solid fa-minus"></i>A</button>
                    <button type="button" class="sb-btn" onclick="ED.fontSize(1)" title="Larger text">A<i class="fa-solid fa-plus"></i></button>
                </span>
            </div>
        </div>
        <aside id="editor-sidebar" class="editor-sidebar">
            <div class="editor-sidebar-tabs">
                <button type="button" class="editor-sidebar-tab is-active" id="tab-history" onclick="ED.showTab('history')">
                    <i class="fa-solid fa-clock-rotate-left"></i>History
                </button>
                <button type="button" class="editor-sidebar-tab" id="tab-chat" onclick="ED.showTab('chat')">
                    <i class="fa-solid fa-comments"></i>Team chat
                    <span id="chat-badge" class="tab-badge d-none">0</span>
                </button>
            </div>
            <div class="editor-sidebar-pane" id="pane-history">
                <div class="sidebar-pane-head">
                    <span>Commits</span>
                    <button class="btn btn-sm btn-link p-0 text-decoration-none" style="font-size:.72rem" onclick="ED.loadHistory()">Refresh</button>
                </div>
                <div class="sidebar-scroll" id="history-list"><div class="text-muted small p-2">Loading…</div></div>
            </div>
            <div class="editor-sidebar-pane d-none" id="pane-chat">
                <div class="sidebar-pane-head">
                    <span>Team chat</span>
                    <span style="font-size:.66rem">Only people in this script can see it</span>
                </div>
                <div class="chat-scroll" id="chat-list"></div>
                <form class="chat-compose" id="chat-form" onsubmit="ED.submitChat(event)">
                    <input type="text" id="chat-input" class="form-control form-control-sm" maxlength="500" placeholder="Message the team…" autocomplete="off">
                    <button type="submit" class="btn btn-sm btn-primary" id="chat-send"><i class="fa-solid fa-paper-plane"></i></button>
                </form>
            </div>
        </aside>
    </div>
</div>

<!-- Version preview modal -->
<div class="modal fade" id="version-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content" style="background:#121824;border:1px solid #253043">
      <div class="modal-header" style="border-bottom:1px solid #253043">
        <h6 class="modal-title" id="version-modal-title">Version</h6>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <pre class="hist-preview" id="version-preview">Loading…</pre>
      </div>
      <div class="modal-footer" style="border-top:1px solid #253043">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-sm btn-outline-primary d-none" id="btn-load-version" onclick="ED.loadVersionIntoEditor()"><i class="fa-solid fa-download me-1"></i>Load into editor</button>
        <?php if ($canPublish): ?>
        <button type="button" class="btn btn-sm btn-warning d-none" id="btn-restore-version" onclick="ED.restoreVersion()"><i class="fa-solid fa-rotate-left me-1"></i>Restore as new commit</button>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script src="/js/script-editor.bundle.js"></script>
<script>
const EDITOR_CONFIG = {
    name: <?= json_encode($name) ?>,
    content: <?= json_encode($content) ?>,
    user: <?= json_encode(get_current_user_name()) ?>,
    canPublish: <?= $canPublish ? 'true' : 'false' ?>,
    url: <?= json_encode($url) ?>,
    updatedBy: <?= json_encode((string)($meta['updated_by'] ?? '')) ?>,
    updatedAt: <?= json_encode((string)($meta['updated_at'] ?? '')) ?>,
    csrf: document.querySelector('meta[name="csrf-token"]')?.content || '',
};

const ED = {
    editor: null,
    csrf: EDITOR_CONFIG.csrf,
    lastSavedContent: EDITOR_CONFIG.content,
    lastSavedInfo: { by: EDITOR_CONFIG.updatedBy, commit: '', at: EDITOR_CONFIG.updatedAt },
    selectedHash: '',
    enabled: <?= (int)$meta['enabled'] === 1 ? 'true' : 'false' ?>,
    presence: [],
    activeTab: 'history',
    chatMessages: [],
    unread: 0,
    chatSeen: 0,
    wrap: false,
    fontSizePx: 13.5,
    saving: false,
    reloading: false,

    esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },
    js(v) { return this.esc(JSON.stringify(String(v ?? ''))); },

    initials(name) {
        const parts = String(name || '').trim().split(/[\s._-]+/).filter(Boolean);
        if (!parts.length) return '?';
        if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
        return (parts[0][0] + parts[1][0]).toUpperCase();
    },

    colorFor(name) {
        const colors = ['#58a6ff', '#3fb950', '#d29922', '#f778ba', '#a371f7', '#39c5cf', '#f85149', '#db6d28', '#7ee787', '#bc8cff'];
        let hash = 0;
        for (let i = 0; i < String(name || '').length; i++) hash = ((hash << 5) - hash + String(name).charCodeAt(i)) | 0;
        return colors[Math.abs(hash) % colors.length];
    },

    async api(action, body, method = 'GET') {
        const opts = { method, headers: {} };
        if (method === 'POST') {
            opts.headers['Content-Type'] = 'application/json';
            opts.headers['X-CSRF-Token'] = this.csrf;
            opts.body = JSON.stringify(body || {});
        }
        const parts = String(action).split('&');
        let url = '/api/scripts.php?action=' + encodeURIComponent(parts.shift());
        if (parts.length) url += '&' + parts.join('&');
        const r = await fetch(url, opts);
        const d = await r.json().catch(() => ({}));
        if (!r.ok || d.error) throw new Error(d.error || 'Request failed.');
        return d;
    },

    setConn(html, cls) {
        const b = document.getElementById('conn-badge');
        b.className = 'badge conn-badge ' + cls;
        b.innerHTML = html;
    },

    setMode(text, cls) {
        const el = document.getElementById('status-mode');
        el.textContent = text;
        el.className = 'sb-item sb-mode ' + cls;
    },

    renderPresence(users) {
        this.presence = users || [];
        const el = document.getElementById('presence-list');
        el.innerHTML = this.presence.map(u => {
            const tip = `${u.name}${u.self ? ' (you)' : ''}${u.typing ? ' · typing…' : ''}${u.self ? '' : ' · click to jump to cursor'}`;
            const color = /^#[0-9a-f]{6}$/i.test(u.color || '') ? u.color : this.colorFor(u.name);
            return `<button type="button" class="presence-avatar${u.self ? ' is-self' : ''}${u.typing ? ' is-typing' : ''}" style="--avatar:${this.esc(color)}" title="${this.esc(tip)}" onclick="ED.jumpTo(${Number(u.clientId)})">${this.esc(this.initials(u.name))}</button>`;
        }).join('');
    },

    jumpTo(clientId) {
        if (!this.editor || !this.editor.jumpToUser) return;
        if (this.editor.jumpToUser(clientId)) {
            document.getElementById('editor-container').classList.add('peek');
        } else {
            NCC.toast('That user has no cursor position right now.', 'info');
        }
    },

    updateSaveUi() {
        const dirty = this.editor && this.editor.getContent() !== this.lastSavedContent;
        const btn = document.getElementById('btn-save');
        btn.classList.toggle('is-dirty', !!dirty);
        const el = document.getElementById('status-saved');
        if (dirty) {
            el.textContent = 'Unsaved changes';
            el.className = 'sb-item sb-saved is-dirty';
        } else {
            const info = this.lastSavedInfo || {};
            const parts = [];
            if (info.by) parts.push('by ' + info.by);
            if (info.commit) parts.push('· ' + info.commit);
            el.textContent = parts.length ? 'Saved ' + parts.join(' ') : 'Saved';
            el.className = 'sb-item sb-saved is-saved';
        }
        // Offer the commit-message box when there are changes.
        const msg = document.getElementById('editor-message');
        if (msg) msg.placeholder = dirty ? 'Commit message (optional)' : 'No unsaved changes';
    },

    updateCursor(pos) {
        document.getElementById('status-pos').textContent = `Ln ${pos.line}, Col ${pos.column}`;
        const sel = document.getElementById('status-sel');
        if (pos.selected > 0) {
            sel.textContent = `${pos.selected} selected`;
            sel.classList.remove('d-none');
        } else {
            sel.classList.add('d-none');
        }
    },

    async fetchCollabToken() {
        const d = await this.api('collab_token&name=' + encodeURIComponent(EDITOR_CONFIG.name), {}, 'POST');
        return d && d.token ? d.token : '';
    },

    async init() {
        let wsUrl = '';
        let token = '';
        try {
            token = await this.fetchCollabToken();
            if (token) {
                wsUrl = (location.protocol === 'https:' ? 'wss://' : 'ws://') + location.host + '/collab/ws';
            }
        } catch (e) { /* fall back to local editor */ }

        this.editor = window.NCCScriptEditor.init({
            container: document.getElementById('editor-container'),
            initialContent: EDITOR_CONFIG.content,
            wsUrl,
            name: EDITOR_CONFIG.name,
            token,
            refreshToken: () => this.fetchCollabToken(),
            user: EDITOR_CONFIG.user,
            onStatus: (s) => {
                if (s === 'connected') {
                    this.setConn('<i class="fa-solid fa-users"></i>Live collaboration', 'bg-success');
                    this.setMode('Live collaboration', 'live');
                } else if (s === 'connecting') {
                    this.setConn('<i class="fa-solid fa-circle-notch fa-spin"></i>Connecting', 'bg-secondary');
                    this.setMode('Connecting…', 'local');
                } else if (s === 'disconnected' || s === 'error') {
                    this.setConn('<i class="fa-solid fa-plug-circle-xmark"></i>Reconnecting', 'bg-warning text-dark');
                    this.setMode('Reconnecting…', 'local');
                } else if (s === 'reloading') {
                    this.setConn('<i class="fa-solid fa-rotate"></i>Reloading', 'bg-info');
                } else if (s === 'offline') {
                    this.setConn('<i class="fa-solid fa-user"></i>Editing alone', 'bg-secondary');
                    this.setMode('Editing alone', 'local');
                }
            },
            onMode: (m) => {
                if (m === 'local') {
                    this.setConn('<i class="fa-solid fa-user"></i>Editing alone', 'bg-secondary');
                    this.setMode('Editing alone', 'local');
                    const input = document.getElementById('chat-input');
                    if (input) { input.disabled = true; input.placeholder = 'Live collaboration is offline'; }
                } else if (m === 'collab') {
                    this.setMode('Live collaboration', 'live');
                    const input = document.getElementById('chat-input');
                    if (input) { input.disabled = false; input.placeholder = 'Message the team…'; }
                }
                setTimeout(() => this.updateSaveUi(), 0);
            },
            onPresence: (users) => this.renderPresence(users),
            onCursor: (pos) => this.updateCursor(pos),
            onChange: () => this.updateSaveUi(),
            onSaveRequest: () => this.save(),
            onSaved: (saved, meta) => {
                this.lastSavedInfo = { by: saved.by, commit: saved.commit, at: '' };
                if (!meta || !meta.initial) {
                    this.lastSavedContent = this.editor ? this.editor.getContent() : this.lastSavedContent;
                    if (saved.by && saved.by !== EDITOR_CONFIG.user) {
                        NCC.toast(`${saved.by} saved this script${saved.commit ? ' (' + saved.commit + ')' : ''}`, 'info');
                    }
                    this.loadHistory();
                }
                this.updateSaveUi();
            },
            onChat: (messages) => this.renderChat(messages),
            onReload: () => {
                if (this.reloading) return;
                this.reloading = true;
                NCC.toast('The script changed. Reloading…', 'info');
                setTimeout(() => location.reload(), 800);
            },
        });

        this.updateSaveUi();
        window.addEventListener('beforeunload', (e) => {
            if (this.editor && this.editor.getContent() !== this.lastSavedContent) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        this.showTab('history');
        if (window.innerWidth < 992) {
            document.getElementById('editor-sidebar').classList.add('d-none');
        }
        this.loadHistory();
    },

    async save() {
        if (!this.editor || this.saving) return;
        const btn = document.getElementById('btn-save');
        const content = this.editor.getContent();
        if (!content.trim()) { NCC.toast('The script is empty.', 'warn'); return; }
        if (content === this.lastSavedContent) {
            NCC.toast('No changes to save.', 'info');
            return;
        }
        this.saving = true;
        btn.disabled = true;
        try {
            const d = await this.api('save', {
                name: EDITOR_CONFIG.name,
                content,
                message: document.getElementById('editor-message').value.trim(),
            }, 'POST');
            if (d.changed) {
                this.lastSavedContent = content;
                this.lastSavedInfo = { by: EDITOR_CONFIG.user, commit: d.commit || '', at: '' };
                document.getElementById('editor-message').value = '';
                NCC.toast('Saved as ' + d.commit, 'success');
                this.loadHistory();
            } else {
                this.lastSavedContent = content;
                NCC.toast(d.message || 'No changes to save.', 'info');
            }
            this.updateSaveUi();
        } catch (e) {
            NCC.toast('Save failed: ' + e.message, 'danger');
        } finally {
            this.saving = false;
            btn.disabled = false;
        }
    },

    toggleSidebar(tab) {
        const sb = document.getElementById('editor-sidebar');
        const page = document.getElementById('editor-page');
        if (window.innerWidth < 992) {
            if (sb.classList.contains('d-none')) {
                sb.classList.remove('d-none');
                page.classList.add('sidebar-open');
                this.showTab(tab || this.activeTab);
            } else if (this.activeTab === tab) {
                sb.classList.add('d-none');
                page.classList.remove('sidebar-open');
            } else {
                this.showTab(tab || this.activeTab);
            }
            return;
        }
        // Desktop: if collapsed, open it; if open, toggle active tab.
        if (sb.style.display === 'none') {
            sb.style.display = '';
            page.classList.remove('sidebar-open');
            this.showTab(tab || this.activeTab);
            return;
        }
        if (this.activeTab === tab) {
            sb.style.display = 'none';
        } else {
            this.showTab(tab);
        }
    },

    showTab(tab) {
        this.activeTab = tab;
        document.getElementById('pane-history').classList.toggle('d-none', tab !== 'history');
        document.getElementById('pane-chat').classList.toggle('d-none', tab !== 'chat');
        document.getElementById('tab-history').classList.toggle('is-active', tab === 'history');
        document.getElementById('tab-chat').classList.toggle('is-active', tab === 'chat');
        document.getElementById('btn-history-toggle').classList.toggle('is-active', false);
        if (tab === 'chat') {
            this.unread = 0;
            this.updateChatBadges();
            document.getElementById('chat-input')?.focus();
            this.scrollChat();
        } else {
            this.loadHistory();
        }
    },

    renderChat(messages) {
        this.chatMessages = messages || [];
        const box = document.getElementById('chat-list');
        if (!box) return;
        if (!this.chatMessages.length) {
            box.innerHTML = '<div class="chat-empty"><i class="fa-solid fa-comments me-1"></i>No messages yet. Say hello to whoever is editing.</div>';
        } else {
            box.innerHTML = this.chatMessages.map(m => {
                const color = /^#[0-9a-f]{6}$/i.test(m.color || '') ? m.color : this.colorFor(m.user);
                const time = m.ts ? new Date(m.ts).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
                return `<div class="chat-msg">
                    <span class="chat-avatar" style="background:${this.esc(color)}">${this.esc(this.initials(m.user))}</span>
                    <div class="chat-body">
                        <div class="chat-meta"><span class="chat-name" style="color:${this.esc(color)}">${this.esc(m.user)}</span><span class="chat-time">${this.esc(time)}</span></div>
                        <div class="chat-text">${this.esc(m.text)}</div>
                    </div>
                </div>`;
            }).join('');
        }
        // Count new messages from other users.
        const count = this.chatMessages.length;
        if (count > this.chatSeen) {
            const fresh = this.chatMessages.slice(this.chatSeen);
            const self = EDITOR_CONFIG.user;
            const tabActive = this.activeTab === 'chat' && !document.getElementById('pane-chat').classList.contains('d-none') && document.getElementById('editor-sidebar').style.display !== 'none' && !document.getElementById('editor-sidebar').classList.contains('d-none');
            if (!tabActive) {
                for (const m of fresh) if (m.user !== self) this.unread++;
            }
        }
        this.chatSeen = count;
        this.updateChatBadges();
        if (this.activeTab === 'chat') this.scrollChat();
    },

    scrollChat() {
        const box = document.getElementById('chat-list');
        if (box) box.scrollTop = box.scrollHeight;
    },

    updateChatBadges() {
        for (const id of ['chat-badge', 'chat-badge-top']) {
            const el = document.getElementById(id);
            if (!el) continue;
            el.textContent = this.unread > 99 ? '99+' : String(this.unread);
            el.classList.toggle('d-none', this.unread === 0);
        }
    },

    submitChat(ev) {
        ev.preventDefault();
        const input = document.getElementById('chat-input');
        const text = input.value.trim();
        if (!text || !this.editor) return;
        if (this.editor.sendChat(text)) {
            input.value = '';
        } else {
            NCC.toast('Team chat needs live collaboration.', 'warn');
        }
    },

    toggleWrap() {
        this.wrap = !this.wrap;
        if (this.editor && this.editor.setWrap) this.editor.setWrap(this.wrap);
        document.getElementById('btn-wrap').classList.toggle('is-active', this.wrap);
    },

    fontSize(delta) {
        this.fontSizePx = Math.max(11, Math.min(22, this.fontSizePx + delta));
        if (this.editor && this.editor.setFontSize) this.editor.setFontSize(this.fontSizePx);
    },
};

Object.assign(ED, {
    async toggleEnabled() {
        const next = !this.enabled;
        try {
            await this.api('set_enabled', { name: EDITOR_CONFIG.name, enabled: next }, 'POST');
            this.enabled = next;
            const badge = document.getElementById('enabled-badge');
            badge.className = 'badge bg-' + (next ? 'success' : 'secondary');
            badge.textContent = next ? 'Enabled' : 'Disabled';
            const btn = document.getElementById('btn-enable');
            if (btn) {
                btn.className = 'btn btn-sm btn-outline-' + (next ? 'warning' : 'success');
                btn.innerHTML = `<i class="fa-solid fa-${next ? 'pause' : 'play'}"></i>`;
                btn.title = next ? 'Disable script' : 'Enable script';
            }
            NCC.toast(next ? 'Script enabled' : 'Script disabled', 'success');
        } catch (e) { NCC.toast(e.message, 'danger'); }
    },

    async loadHistory() {
        const box = document.getElementById('history-list');
        if (!box) return;
        try {
            const d = await this.api('history&name=' + encodeURIComponent(EDITOR_CONFIG.name));
            const h = d.history || [];
            if (!h.length) { box.innerHTML = '<div class="text-muted small p-2">No commits yet.</div>'; return; }
            box.innerHTML = h.map(c => `
                <div class="hist-row">
                    <div class="d-flex justify-content-between gap-1 align-items-start">
                        <div style="min-width:0">
                            <div class="text-light" style="word-break:break-word">${this.esc(c.subject)}</div>
                            <div class="hist-sub">${this.esc(c.author)} · ${this.esc((c.date || '').replace('T', ' ').slice(0, 19))} UTC <span class="badge bg-secondary ms-1" style="font-family:monospace;font-size:.62rem">${this.esc(c.short)}</span></div>
                        </div>
                        <button class="btn btn-sm btn-outline-secondary" style="padding:.05rem .35rem" onclick="ED.viewVersion(${this.js(c.hash)}, ${this.js(c.short)})" title="View"><i class="fa-solid fa-eye"></i></button>
                    </div>
                </div>`).join('');
        } catch (e) {
            box.innerHTML = `<div class="text-danger small p-2">${this.esc(e.message)}</div>`;
        }
    },

    async viewVersion(hash, short) {
        this.selectedHash = hash;
        document.getElementById('version-modal-title').textContent = 'Version ' + short;
        document.getElementById('version-preview').textContent = 'Loading…';
        document.getElementById('btn-load-version').classList.add('d-none');
        document.getElementById('btn-restore-version')?.classList.add('d-none');
        new bootstrap.Modal('#version-modal').show();
        try {
            const d = await this.api('version&name=' + encodeURIComponent(EDITOR_CONFIG.name) + '&hash=' + encodeURIComponent(hash));
            document.getElementById('version-preview').textContent = d.content;
            document.getElementById('btn-load-version').classList.remove('d-none');
            document.getElementById('btn-restore-version')?.classList.remove('d-none');
        } catch (e) {
            document.getElementById('version-preview').textContent = 'Error: ' + e.message;
        }
    },

    loadVersionIntoEditor() {
        if (!this.editor) return;
        if (this.editor.isCollab()) {
            NCC.toast('In live collaboration, use "Restore as new commit" to apply an older version.', 'info');
            return;
        }
        const text = document.getElementById('version-preview').textContent;
        if (!this.editor.setContent(text)) {
            NCC.toast('Could not load the version into the editor.', 'danger');
            return;
        }
        this.updateSaveUi();
        bootstrap.Modal.getInstance(document.getElementById('version-modal')).hide();
        NCC.toast('Version loaded into the editor. Save to keep it.', 'info');
    },

    async restoreVersion() {
        if (!this.selectedHash) return;
        if (!confirm('Restore this version as a new commit? Open editors will reload with the restored content.')) return;
        try {
            const d = await this.api('restore', { name: EDITOR_CONFIG.name, hash: this.selectedHash }, 'POST');
            bootstrap.Modal.getInstance(document.getElementById('version-modal')).hide();
            if (d.changed) {
                NCC.toast('Version restored. Reloading…', 'success');
                setTimeout(() => location.reload(), 500);
            } else {
                NCC.toast(d.message || 'That version is already current.', 'info');
            }
        } catch (e) { NCC.toast(e.message, 'danger'); }
    },

    copyUrl() {
        navigator.clipboard.writeText(EDITOR_CONFIG.url).then(() => NCC.toast('Fetch URL copied', 'success'))
            .catch(() => prompt('Fetch URL', EDITOR_CONFIG.url));
    },
});

document.addEventListener('DOMContentLoaded', () => ED.init());
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
