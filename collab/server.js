'use strict';

/**
 * NCC collaborative script editor service.
 *
 * - Listens on 127.0.0.1 only (Caddy proxies /collab/ to this process).
 * - Authenticates every WebSocket with a short-lived HMAC token issued by PHP.
 * - Syncs each script as a Yjs document over the standard y-websocket protocol.
 * - Seeds rooms from the git working tree and persists unsaved state on disk.
 * - Never writes to the git repository; saving is done by NCC's PHP API.
 */

const http = require('http');
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const { WebSocketServer } = require('ws');
const Y = require('yjs');
const syncProtocol = require('y-protocols/sync');
const awarenessProtocol = require('y-protocols/awareness');
const encoding = require('lib0/encoding');
const decoding = require('lib0/decoding');

const HOST = process.env.COLLAB_HOST || '127.0.0.1';
const PORT = parseInt(process.env.COLLAB_PORT || '8787', 10);
const SECRET = process.env.COLLAB_SECRET || '';
const REPO_DIR = process.env.SCRIPTS_REPO || '/var/lib/ncc/scripts';
const STATE_DIR = process.env.COLLAB_STATE_DIR || '/var/lib/ncc/collab-state';
const ALLOWED_ORIGINS = (process.env.COLLAB_ORIGIN || '')
    .split(',')
    .map((origin) => origin.trim())
    .filter(Boolean);
const NAME_RE = /^[A-Za-z0-9][A-Za-z0-9_-]{0,62}\.rsc$/;

const MSG_SYNC = 0;
const MSG_AWARENESS = 1;
const MSG_QUERY_AWARENESS = 3;

if (!SECRET) {
    console.error('COLLAB_SECRET is required');
    process.exit(1);
}
fs.mkdirSync(STATE_DIR, { recursive: true, mode: 0o750 });

function b64urlDecode(s) {
    s = s.replace(/-/g, '+').replace(/_/g, '/');
    while (s.length % 4) s += '=';
    return Buffer.from(s, 'base64');
}

function verifyToken(token, room) {
    if (!token || typeof token !== 'string' || !token.includes('.')) return null;
    const idx = token.indexOf('.');
    const payloadPart = token.slice(0, idx);
    const sigPart = token.slice(idx + 1);
    const expected = crypto.createHmac('sha256', SECRET).update(payloadPart).digest();
    let given;
    try { given = b64urlDecode(sigPart); } catch (e) { return null; }
    if (given.length !== expected.length || !crypto.timingSafeEqual(given, expected)) return null;
    let payload;
    try { payload = JSON.parse(b64urlDecode(payloadPart).toString('utf8')); } catch (e) { return null; }
    if (!payload || payload.s !== room) return null;
    if (payload.e !== 1) return null;
    if (typeof payload.u !== 'number' || typeof payload.n !== 'string' || payload.n === '') return null;
    if (typeof payload.exp !== 'number' || payload.exp < Math.floor(Date.now() / 1000)) return null;
    return payload;
}

/** @type {Map<string, Room>} */
const rooms = new Map();

class Room {
    constructor(name) {
        this.name = name;
        this.doc = new Y.Doc();
        this.awareness = new awarenessProtocol.Awareness(this.doc);
        this.awareness.setLocalState(null);
        this.conns = new Set();
        this.saveTimer = null;
        this.destroyed = false;

        this.loadInitial();

        this.updateHandler = (update, origin) => {
            if (origin === 'init') return;
            this.schedulePersist();
            const encoder = encoding.createEncoder();
            encoding.writeVarUint(encoder, MSG_SYNC);
            syncProtocol.writeUpdate(encoder, update);
            const msg = encoding.toUint8Array(encoder);
            for (const conn of this.conns) {
                if (conn !== origin && conn.readyState === 1) {
                    try { conn.send(msg); } catch (e) {}
                }
            }
        };
        this.doc.on('update', this.updateHandler);

        this.awarenessHandler = ({ added, updated, removed }, origin) => {
            const changed = added.concat(updated, removed);
            if (origin && origin._awarenessIds) {
                for (const id of added) origin._awarenessIds.add(id);
                for (const id of updated) origin._awarenessIds.add(id);
                for (const id of removed) origin._awarenessIds.delete(id);
            }
            if (changed.length === 0) return;
            const encoder = encoding.createEncoder();
            encoding.writeVarUint(encoder, MSG_AWARENESS);
            encoding.writeVarUint8Array(encoder, awarenessProtocol.encodeAwarenessUpdate(this.awareness, changed));
            const msg = encoding.toUint8Array(encoder);
            for (const conn of this.conns) {
                if (conn.readyState === 1) {
                    try { conn.send(msg); } catch (e) {}
                }
            }
        };
        this.awareness.on('update', this.awarenessHandler);
    }

    loadInitial() {
        const stateFile = path.join(STATE_DIR, this.name + '.bin');
        const repoFile = path.join(REPO_DIR, this.name);
        let stateMtime = 0;
        let repoMtime = 0;
        try { stateMtime = fs.statSync(stateFile).mtimeMs; } catch (e) {}
        try { repoMtime = fs.statSync(repoFile).mtimeMs; } catch (e) {}
        try {
            if (stateMtime > 0 && stateMtime >= repoMtime) {
                const buf = fs.readFileSync(stateFile);
                Y.applyUpdate(this.doc, new Uint8Array(buf), 'init');
                return;
            }
            if (repoMtime > 0) {
                const text = fs.readFileSync(repoFile, 'utf8');
                this.doc.getText('content').insert(0, text);
            }
        } catch (e) {
            console.error('room load failed for', this.name, e.message);
        }
    }

    schedulePersist() {
        if (this.saveTimer) return;
        this.saveTimer = setTimeout(() => {
            this.saveTimer = null;
            this.persist();
        }, 500);
    }

    persist() {
        try {
            const data = Buffer.from(Y.encodeStateAsUpdate(this.doc));
            const target = path.join(STATE_DIR, this.name + '.bin');
            const tmp = target + '.tmp-' + process.pid;
            fs.writeFileSync(tmp, data, { mode: 0o640 });
            fs.renameSync(tmp, target);
        } catch (e) {
            console.error('persist failed for', this.name, e.message);
        }
    }

    addConn(ws) {
        this.conns.add(ws);
        ws._awarenessIds = new Set();
        // Sync step 1
        {
            const encoder = encoding.createEncoder();
            encoding.writeVarUint(encoder, MSG_SYNC);
            syncProtocol.writeSyncStep1(encoder, this.doc);
            ws.send(encoding.toUint8Array(encoder));
        }
        // Current awareness states (including other clients)
        const states = this.awareness.getStates();
        if (states.size > 0) {
            const encoder = encoding.createEncoder();
            encoding.writeVarUint(encoder, MSG_AWARENESS);
            encoding.writeVarUint8Array(encoder, awarenessProtocol.encodeAwarenessUpdate(this.awareness, Array.from(states.keys())));
            ws.send(encoding.toUint8Array(encoder));
        }
    }

    setSaved(info) {
        try {
            // Local awareness starts as null; setLocalStateField would be a no-op.
            const current = this.awareness.getLocalState() || {};
            this.awareness.setLocalState({
                ...current,
                saved: {
                    by: String(info && info.by || ''),
                    commit: String(info && info.commit || ''),
                    ts: Date.now(),
                },
            });
        } catch (e) {}
    }

    removeConn(ws) {
        this.conns.delete(ws);
        const ids = ws._awarenessIds ? Array.from(ws._awarenessIds) : [];
        if (ids.length > 0) {
            awarenessProtocol.removeAwarenessStates(this.awareness, ids, null);
        }
        if (this.conns.size === 0) this.schedulePersist();
    }

    handleMessage(ws, message) {
        try {
            const encoder = encoding.createEncoder();
            const decoder = decoding.createDecoder(message);
            const messageType = decoding.readVarUint(decoder);
            if (messageType === MSG_SYNC) {
                encoding.writeVarUint(encoder, MSG_SYNC);
                syncProtocol.readSyncMessage(decoder, encoder, this.doc, ws);
                if (encoding.length(encoder) > 1) {
                    ws.send(encoding.toUint8Array(encoder));
                }
            } else if (messageType === MSG_AWARENESS) {
                const update = decoding.readVarUint8Array(decoder);
                awarenessProtocol.applyAwarenessUpdate(this.awareness, update, ws);
            } else if (messageType === MSG_QUERY_AWARENESS) {
                const ids = Array.from(this.awareness.getStates().keys());
                encoding.writeVarUint(encoder, MSG_AWARENESS);
                encoding.writeVarUint8Array(encoder, awarenessProtocol.encodeAwarenessUpdate(this.awareness, ids));
                ws.send(encoding.toUint8Array(encoder));
            }
        } catch (e) {
            console.error('message error in room', this.name, e.message);
        }
    }

    destroy() {
        this.destroyed = true;
        if (this.saveTimer) { clearTimeout(this.saveTimer); this.saveTimer = null; }
        this.persist();
        this.doc.off('update', this.updateHandler);
        this.awareness.off('update', this.awarenessHandler);
        try { this.awareness.destroy(); } catch (e) {}
        try { this.doc.destroy(); } catch (e) {}
    }
}

function getRoom(name) {
    let room = rooms.get(name);
    if (!room) {
        room = new Room(name);
        rooms.set(name, room);
    }
    return room;
}

function invalidateRoom(name) {
    const room = rooms.get(name);
    if (room) {
        for (const ws of room.conns) {
            try { ws.close(4001, 'Script changed'); } catch (e) {}
        }
        room.destroy();
        rooms.delete(name);
    }
    try { fs.unlinkSync(path.join(STATE_DIR, name + '.bin')); } catch (e) {}
}

function roomsSummary() {
    const out = {};
    for (const [name, room] of rooms) {
        const users = [];
        const seen = new Set();
        for (const state of room.awareness.getStates().values()) {
            if (!state || !state.user || !state.user.name || seen.has(state.user.name)) continue;
            seen.add(state.user.name);
            users.push({
                name: state.user.name,
                color: /^#[0-9a-f]{6}$/i.test(state.user.color || '') ? state.user.color : '',
            });
        }
        if (users.length > 0) out[name] = users;
    }
    return out;
}

function internalAuthorized(req) {
    const given = req.headers['x-collab-secret'] || '';
    const a = Buffer.from(String(given));
    const b = Buffer.from(SECRET);
    return a.length === b.length && crypto.timingSafeEqual(a, b);
}

const server = http.createServer((req, res) => {
    if (req.method === 'GET' && req.url === '/healthz') {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ status: 'ok', rooms: rooms.size }));
        return;
    }
    if (req.method === 'POST' && (req.url === '/internal/invalidate' || req.url === '/internal/saved' || req.url === '/internal/rooms' || req.url === '/internal/revoke')) {
        if (!internalAuthorized(req)) {
            res.writeHead(403); res.end('forbidden'); return;
        }
        let body = '';
        req.on('data', (chunk) => { body += chunk; if (body.length > 4096) req.destroy(); });
        req.on('end', () => {
            if (req.url === '/internal/rooms') {
                res.writeHead(200, { 'Content-Type': 'application/json' });
                res.end(JSON.stringify({ ok: true, rooms: roomsSummary() }));
                return;
            }
            try {
                const data = JSON.parse(body || '{}');
                if (req.url === '/internal/revoke') {
                    const user = Number(data.user);
                    if (!Number.isInteger(user) || user <= 0) {
                        res.writeHead(400); res.end('bad request'); return;
                    }
                    const exceptSid = typeof data.except_sid === 'string' ? data.except_sid : '';
                    const onlySid = typeof data.sid === 'string' ? data.sid : '';
                    for (const room of rooms.values()) {
                        for (const ws of room.conns) {
                            if (ws._userId !== user) continue;
                            if (exceptSid && ws._sid === exceptSid) continue;
                            if (onlySid && ws._sid !== onlySid) continue;
                            try { ws.close(4003, 'Session revoked'); } catch (e) {}
                        }
                    }
                    res.writeHead(200, { 'Content-Type': 'application/json' });
                    res.end(JSON.stringify({ ok: true }));
                    return;
                }
                if (typeof data.script === 'string' && NAME_RE.test(data.script)) {
                    if (req.url === '/internal/invalidate') {
                        invalidateRoom(data.script);
                    } else {
                        const room = rooms.get(data.script);
                        if (room) room.setSaved({ by: data.by, commit: data.commit });
                    }
                    res.writeHead(200, { 'Content-Type': 'application/json' });
                    res.end(JSON.stringify({ ok: true }));
                    return;
                }
            } catch (e) {}
            res.writeHead(400); res.end('bad request');
        });
        return;
    }
    res.writeHead(404); res.end('not found');
});

const wss = new WebSocketServer({ noServer: true, maxPayload: 2 * 1024 * 1024 });

server.on('upgrade', (req, socket, head) => {
    const url = new URL(req.url, 'http://localhost');
    const prefix = '/collab/ws/';
    if (!url.pathname.startsWith(prefix)) {
        socket.write('HTTP/1.1 404 Not Found\r\n\r\n'); socket.destroy(); return;
    }
    if (ALLOWED_ORIGINS.length && !ALLOWED_ORIGINS.includes(req.headers.origin)) {
        socket.write('HTTP/1.1 403 Forbidden\r\n\r\n'); socket.destroy(); return;
    }
    let roomName;
    try { roomName = decodeURIComponent(url.pathname.slice(prefix.length)); } catch (e) { roomName = ''; }
    if (!NAME_RE.test(roomName)) {
        socket.write('HTTP/1.1 400 Bad Request\r\n\r\n'); socket.destroy(); return;
    }
    const payload = verifyToken(url.searchParams.get('token'), roomName);
    if (!payload) {
        socket.write('HTTP/1.1 401 Unauthorized\r\n\r\n'); socket.destroy(); return;
    }
    wss.handleUpgrade(req, socket, head, (ws) => {
        ws._user = payload.n;
        ws._userId = payload.u;
        ws._sid = typeof payload.sid === 'string' ? payload.sid : '';
        ws._tokenExp = payload.exp;
        wss.emit('connection', ws, req, roomName);
    });
});

wss.on('connection', (ws, req, roomName) => {
    const room = getRoom(roomName);
    ws._awarenessIds = new Set();
    const remainingMs = Math.max(0, (ws._tokenExp * 1000) - Date.now());
    const expiryTimer = setTimeout(() => {
        try { ws.close(4002, 'Token expired'); } catch (e) {}
    }, remainingMs);
    expiryTimer.unref();
    room.addConn(ws);
    ws.on('message', (data) => {
        const message = data instanceof Uint8Array ? data : new Uint8Array(data);
        room.handleMessage(ws, message);
    });
    ws.on('close', () => {
        clearTimeout(expiryTimer);
        room.removeConn(ws);
    });
    ws.on('error', () => {
        clearTimeout(expiryTimer);
        try { ws.terminate(); } catch (e) {}
    });
});

// WebSocket keepalive so dead NAT connections do not linger.
const pingTimer = setInterval(() => {
    for (const ws of wss.clients) {
        if (ws.isAlive === false) { try { ws.terminate(); } catch (e) {} continue; }
        ws.isAlive = false;
        try { ws.ping(); } catch (e) {}
    }
}, 30000);
wss.on('connection', (ws) => {
    ws.isAlive = true;
    ws.on('pong', () => { ws.isAlive = true; });
});

function shutdown() {
    clearInterval(pingTimer);
    for (const [name] of rooms) invalidateRoom(name);
    server.close(() => process.exit(0));
    setTimeout(() => process.exit(0), 2000).unref();
}
process.on('SIGTERM', shutdown);
process.on('SIGINT', shutdown);

server.listen(PORT, HOST, () => {
    console.log(`ncc-collab listening on ${HOST}:${PORT}`);
});
