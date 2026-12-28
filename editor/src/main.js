import {
    EditorView, keymap, lineNumbers, highlightActiveLineGutter, highlightSpecialChars,
    drawSelection, dropCursor, rectangularSelection, crosshairCursor, highlightActiveLine,
} from '@codemirror/view';
import { EditorState, Compartment } from '@codemirror/state';
import { defaultKeymap, history, historyKeymap, indentWithTab } from '@codemirror/commands';
import { searchKeymap, highlightSelectionMatches } from '@codemirror/search';
import { bracketMatching, indentOnInput } from '@codemirror/language';
import { closeBrackets, closeBracketsKeymap, completionKeymap } from '@codemirror/autocomplete';
import * as Y from 'yjs';
import { WebsocketProvider } from 'y-websocket';
import { yCollab, ySyncAnnotation, yUndoManagerKeymap } from 'y-codemirror.next';
import { routerosSupport } from './routeros.js';

export const COLORS = [
    '#58a6ff', '#3fb950', '#d29922', '#f778ba', '#a371f7', '#39c5cf',
    '#f85149', '#db6d28', '#7ee787', '#bc8cff',
];

export function colorFor(name) {
    let hash = 0;
    const text = String(name || '');
    for (let i = 0; i < text.length; i++) hash = ((hash << 5) - hash + text.charCodeAt(i)) | 0;
    return COLORS[Math.abs(hash) % COLORS.length];
}

const FONT_FAMILY = "'JetBrains Mono', 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace";

const editorTheme = EditorView.theme({
    '&': {
        backgroundColor: '#0b0f17',
        color: '#d6deeb',
        height: '100%',
        fontSize: 'var(--editor-font-size, 13.5px)',
    },
    '.cm-content': {
        caretColor: '#7dd3fc',
        fontFamily: FONT_FAMILY,
        padding: '10px 0',
    },
    '.cm-scroller': {
        overflow: 'auto',
        fontFamily: FONT_FAMILY,
        lineHeight: '1.65',
    },
    '.cm-line': { padding: '0 10px 0 6px' },
    '.cm-gutters': {
        backgroundColor: '#0b0f17',
        color: '#3f4a5c',
        border: 'none',
        borderRight: '1px solid #1c2330',
        fontFamily: FONT_FAMILY,
        fontSize: '0.92em',
    },
    '.cm-lineNumbers .cm-gutterElement': { padding: '0 10px 0 12px', minWidth: '38px' },
    '.cm-activeLine': { backgroundColor: 'rgba(88, 166, 255, 0.07)' },
    '.cm-activeLineGutter': { backgroundColor: 'rgba(88, 166, 255, 0.10)', color: '#9fb6d4' },
    '.cm-selectionBackground, &.cm-focused .cm-selectionBackground, ::selection': {
        backgroundColor: 'rgba(56, 139, 253, 0.34)',
    },
    '&.cm-focused > .cm-scroller > .cm-selectionLayer .cm-selectionBackground': {
        backgroundColor: 'rgba(56, 139, 253, 0.34)',
    },
    '.cm-cursor, .cm-dropCursor': { borderLeftColor: '#7dd3fc', borderLeftWidth: '2px' },
    '&.cm-focused .cm-matchingBracket': {
        backgroundColor: 'rgba(125, 211, 252, 0.16)',
        outline: '1px solid rgba(125, 211, 252, 0.45)',
        borderRadius: '3px',
    },
    '.cm-nonmatchingBracket': { color: '#f85149' },
    '.cm-selectionMatch': { backgroundColor: 'rgba(210, 153, 34, 0.22)' },
    '.cm-panels': {
        backgroundColor: '#10151f',
        color: '#d6deeb',
        borderColor: '#1f2836',
    },
    '.cm-panels.cm-panels-top': { borderBottom: '1px solid #1f2836' },
    '.cm-search': { padding: '6px 8px', gap: '4px', fontFamily: 'inherit', fontSize: '.8rem' },
    '.cm-search input, .cm-search button': {
        backgroundColor: '#0b0f17',
        color: '#d6deeb',
        border: '1px solid #2a3444',
        borderRadius: '5px',
        padding: '2px 7px',
        fontSize: '.78rem',
    },
    '.cm-search button:hover': { backgroundColor: '#1a2433' },
    '.cm-search label': { fontSize: '.74rem', color: '#9aa4b2' },
    '.cm-searchMatch': { backgroundColor: 'rgba(210, 153, 34, 0.30)' },
    '.cm-searchMatch.cm-searchMatch-selected': { backgroundColor: 'rgba(248, 81, 73, 0.42)' },
    '.cm-tooltip': {
        backgroundColor: '#10151f',
        color: '#d6deeb',
        border: '1px solid #2a3444',
        borderRadius: '7px',
        boxShadow: '0 10px 28px rgba(0,0,0,.45)',
        overflow: 'hidden',
    },
    '.cm-tooltip-autocomplete > ul': { fontFamily: FONT_FAMILY, fontSize: '.8rem', maxHeight: '15em' },
    '.cm-tooltip-autocomplete > ul > li': { padding: '2px 8px' },
    '.cm-tooltip-autocomplete > ul > li[aria-selected]': {
        backgroundColor: '#1f6feb',
        color: '#fff',
    },
    '.cm-completionDetail': { color: '#8b949e', fontStyle: 'normal', marginLeft: '8px' },
    '.cm-ySelectionInfo': {
        color: '#fff',
        fontSize: '11px',
        fontWeight: '600',
        padding: '1px 5px',
        borderRadius: '4px 4px 4px 0',
        fontFamily: 'inherit',
    },
}, { dark: true });

function baseExtensions(ctx) {
    // Together, undo must come from Yjs: the editor's own history would also take back what others typed.
    const { updateListener, onSaveRequest, wrapCompartment, together = false } = ctx;
    return [
        lineNumbers(),
        highlightActiveLineGutter(),
        highlightSpecialChars(),
        together ? [] : history(),
        drawSelection(),
        dropCursor(),
        EditorState.allowMultipleSelections.of(true),
        indentOnInput(),
        bracketMatching(),
        closeBrackets(),
        rectangularSelection(),
        crosshairCursor(),
        highlightActiveLine(),
        highlightSelectionMatches(),
        EditorState.tabSize.of(4),
        keymap.of([
            ...closeBracketsKeymap,
            ...defaultKeymap,
            ...searchKeymap,
            ...(together ? yUndoManagerKeymap : historyKeymap),
            ...completionKeymap,
            indentWithTab,
            {
                key: 'Mod-s',
                preventDefault: true,
                run: () => { if (onSaveRequest) onSaveRequest(); return true; },
            },
        ]),
        ...routerosSupport,
        editorTheme,
        wrapCompartment.of([]),
        updateListener,
    ];
}

export function initScriptEditor(opts) {
    const {
        container, initialContent = '', wsUrl = '', name = '', token = '',
        refreshToken = null,
        user = 'unknown', onStatus = () => {}, onMode = () => {}, onPresence = () => {},
        onSaveRequest = null, onSaved = () => {}, onChat = () => {}, onReload = () => {},
        onChange = () => {}, onCursor = () => {},
    } = opts;

    if (!container) throw new Error('Editor container is missing');

    let view = null;
    let provider = null;
    let ydoc = null;
    let awareness = null;
    let ytext = null;
    let ychat = null;
    let destroyed = false;
    let mode = 'starting';
    let lastSavedTs = null;
    let typingTimer = null;
    let lastTypingSent = 0;
    let tokenTimer = null;
    const wrapCompartment = new Compartment();

    const ctx = {
        wrapCompartment,
        onSaveRequest: () => { if (onSaveRequest) onSaveRequest(); },
        updateListener: EditorView.updateListener.of((update) => {
            if (update.docChanged) {
                const remote = update.transactions.length > 0 &&
                    update.transactions.every((tr) => !!tr.annotation(ySyncAnnotation));
                onChange({ remote });
                if (!remote && mode === 'collab' && awareness && !destroyed) {
                    const now = Date.now();
                    if (now - lastTypingSent > 400) {
                        lastTypingSent = now;
                        awareness.setLocalStateField('typing', now);
                    }
                    if (typingTimer) clearTimeout(typingTimer);
                    typingTimer = setTimeout(() => {
                        typingTimer = null;
                        if (awareness && !destroyed) awareness.setLocalStateField('typing', 0);
                    }, 1800);
                }
            }
            if (update.selectionSet || update.docChanged) {
                const sel = update.state.selection;
                const head = sel.main.head;
                const line = update.state.doc.lineAt(head);
                let selected = 0;
                for (const range of sel.ranges) selected += Math.abs(range.to - range.from);
                onCursor({ line: line.number, column: head - line.from + 1, selected });
            }
        }),
    };

    function mountStandalone(content) {
        if (destroyed) return;
        mode = 'local';
        onMode(mode);
        view = new EditorView({
            state: EditorState.create({
                doc: content || '',
                extensions: baseExtensions(ctx),
            }),
            parent: container,
        });
        onCursor({ line: 1, column: 1, selected: 0 });
    }

    function teardownCollab() {
        if (typingTimer) { clearTimeout(typingTimer); typingTimer = null; }
        if (tokenTimer) { clearInterval(tokenTimer); tokenTimer = null; }
        try { if (provider) provider.destroy(); } catch (e) {}
        try { if (ydoc) ydoc.destroy(); } catch (e) {}
        provider = null;
        ydoc = null;
        awareness = null;
        ytext = null;
        ychat = null;
    }

    function connect() {
        try {
            ydoc = new Y.Doc();
            ytext = ydoc.getText('content');
            ychat = ydoc.getArray('chat');
            provider = new WebsocketProvider(wsUrl, name, ydoc, {
                params: { token },
                disableBc: true,
                connect: true,
            });
            if (refreshToken) {
                // Refresh the signed token well before it expires so reconnects
                // always present a valid credential.
                tokenTimer = setInterval(async () => {
                    if (destroyed || !provider) return;
                    try {
                        const next = await refreshToken();
                        if (next && provider && !destroyed) provider.params = { token: next };
                    } catch (e) {}
                }, 240000);
            }
            awareness = provider.awareness;
            const color = colorFor(user);
            awareness.setLocalStateField('user', {
                name: user,
                color,
                colorLight: color + '33',
            });

            const undoManager = new Y.UndoManager(ytext);
            const collabExt = yCollab(ytext, awareness, { undoManager });

            view = new EditorView({
                state: EditorState.create({ extensions: [...baseExtensions({ ...ctx, together: true }), collabExt] }),
                parent: container,
            });

            const emitChat = () => {
                if (destroyed || !ychat) return;
                onChat(ychat.toArray().map((m) => (m && typeof m === 'object' ? m : null)).filter(Boolean));
            };
            ychat.observe(emitChat);
            emitChat();

            let settled = false;
            const fallbackTimer = setTimeout(() => {
                if (settled || destroyed) return;
                settled = true;
                try { if (view) view.destroy(); } catch (e) {}
                view = null;
                teardownCollab();
                onPresence([]);
                onChat([]);
                onStatus('offline');
                mountStandalone(initialContent);
            }, 4000);

            provider.on('status', (ev) => {
                if (destroyed) return;
                if (ev.status === 'connected') {
                    settled = true;
                    clearTimeout(fallbackTimer);
                    mode = 'collab';
                    onMode(mode);
                }
                onStatus(ev.status);
            });
            provider.on('sync', (isSynced) => {
                if (isSynced) {
                    settled = true;
                    clearTimeout(fallbackTimer);
                    if (mode !== 'collab') { mode = 'collab'; onMode(mode); }
                }
            });
            provider.on('connection-close', (event) => {
                if (destroyed) return;
                if (event && event.code === 4001) {
                    onStatus('reloading');
                    onReload();
                    return;
                }
                if (event && event.code === 4002 && refreshToken) {
                    try { provider.disconnect(); } catch (e) {}
                    onStatus('connecting');
                    refreshToken().then((next) => {
                        if (destroyed || !provider || !next) return;
                        provider.params = { token: next };
                        provider.connect();
                    }).catch(() => onStatus('error'));
                    return;
                }
                if (event && event.code === 4003) {
                    try { provider.disconnect(); } catch (e) {}
                    if (tokenTimer) { clearInterval(tokenTimer); tokenTimer = null; }
                    mode = 'local';
                    onMode('local');
                    onStatus('offline');
                    return;
                }
                if (mode === 'collab') onStatus('disconnected');
            });
            provider.on('connection-error', () => {
                if (!destroyed && mode === 'collab') onStatus('error');
            });

            awareness.on('change', () => {
                if (destroyed || !awareness) return;
                const users = [];
                const seen = new Set();
                let saved = null;
                for (const [clientId, state] of awareness.getStates()) {
                    if (!state) continue;
                    if (state.saved && typeof state.saved.ts === 'number') {
                        if (!saved || state.saved.ts > saved.ts) saved = state.saved;
                    }
                    if (state.user && state.user.name && !seen.has(state.user.name)) {
                        seen.add(state.user.name);
                        users.push({
                            clientId,
                            name: state.user.name,
                            color: /^#[0-9a-f]{6}$/i.test(state.user.color || '') ? state.user.color : colorFor(state.user.name),
                            typing: !!(state.typing && Date.now() - state.typing < 2500),
                            self: clientId === awareness.clientID,
                        });
                    }
                }
                users.sort((a, b) => (a.self ? -1 : b.self ? 1 : a.name.localeCompare(b.name)));
                onPresence(users);
                if (saved) {
                    if (lastSavedTs === null) {
                        // First snapshot only tells us the last saved commit; it is
                        // not a new save, so the page must not treat it as clean.
                        lastSavedTs = saved.ts;
                        onSaved(saved, { initial: true });
                    } else if (saved.ts !== lastSavedTs) {
                        lastSavedTs = saved.ts;
                        onSaved(saved, { initial: false });
                    }
                }
            });
        } catch (e) {
            try { if (view) view.destroy(); } catch (err) {}
            view = null;
            teardownCollab();
            onStatus('offline');
            mountStandalone(initialContent);
        }
    }

    if (wsUrl && token) connect();
    else mountStandalone(initialContent);

    return {
        getContent() {
            return view ? view.state.doc.toString() : '';
        },
        focus() {
            if (view) view.focus();
        },
        isCollab() {
            return mode === 'collab';
        },
        setContent(text) {
            if (!view || mode === 'collab') return false;
            view.dispatch({ changes: { from: 0, to: view.state.doc.length, insert: text || '' } });
            return true;
        },
        setWrap(enabled) {
            if (!view) return;
            view.dispatch({
                effects: wrapCompartment.reconfigure(enabled ? EditorView.lineWrapping : []),
            });
        },
        setFontSize(px) {
            const size = Math.max(10, Math.min(24, Number(px) || 13.5));
            container.style.setProperty('--editor-font-size', size + 'px');
            return size;
        },
        jumpToUser(clientId) {
            if (!view || !awareness || !ydoc || !ytext) return false;
            const state = awareness.getStates().get(clientId);
            if (!state || !state.cursor) return false;
            try {
                const rel = state.cursor.head || state.cursor.anchor;
                if (!rel) return false;
                const abs = Y.createAbsolutePositionFromRelativePosition(
                    Y.createRelativePositionFromJSON(rel), ydoc
                );
                if (!abs || abs.type !== ytext) return false;
                const pos = Math.max(0, Math.min(abs.index, view.state.doc.length));
                view.dispatch({ effects: EditorView.scrollIntoView(pos, { y: 'center' }) });
                return true;
            } catch (e) {
                return false;
            }
        },
        sendChat(text) {
            const clean = String(text || '').replace(/\s+$/, '').slice(0, 500);
            if (!clean || !ychat || !ydoc || mode !== 'collab') return false;
            const color = colorFor(user);
            ydoc.transact(() => {
                ychat.push([{ id: Math.random().toString(36).slice(2), user, color, text: clean, ts: Date.now() }]);
                if (ychat.length > 100) ychat.delete(0, ychat.length - 100);
            });
            return true;
        },
        destroy() {
            destroyed = true;
            if (typingTimer) { clearTimeout(typingTimer); typingTimer = null; }
            if (view) { try { view.destroy(); } catch (e) {} }
            teardownCollab();
        },
    };
}

window.NCCScriptEditor = { init: initScriptEditor };
