import { StreamLanguage, HighlightStyle, syntaxHighlighting } from '@codemirror/language';
import { tags } from '@lezer/highlight';
import { autocompletion } from '@codemirror/autocomplete';

const COLON_KEYWORDS = new Set([
    'local', 'global', 'set', 'if', 'else', 'elseif', 'foreach', 'while', 'for', 'do',
    'return', 'break', 'continue', 'error', 'put', 'len', 'typeof', 'toarray', 'tostr',
    'tonum', 'find', 'pick', 'append', 'remove', 'time', 'date', 'resolve', 'execute',
    'environment', 'terminal', 'delay', 'beep', 'log', 'onerror', 'retry', 'cancel',
    'nothing', 'deserialize', 'serialize', 'rndnum', 'rndstr', 'timestamp', 'tobool',
    'toip', 'toip6', 'tosec', 'totime', 'tolf', 'tocrlf', 'from',
]);

const WORD_KEYWORDS = new Set([
    'add', 'set', 'remove', 'print', 'enable', 'disable', 'move', 'find', 'get', 'edit',
    'export', 'import', 'unset', 'comment', 'and', 'or', 'not', 'in', 'as', 'to', 'from',
    'about', 'expected', 'if', 'else', 'foreach', 'while', 'do', 'for', 'return',
    'local', 'global', 'value-list', 'append', 'where', 'once', 'detail', 'terse', 'raw',
    'proplist', 'file', 'follow', 'without-paging', 'count-only', 'interval',
]);

const BOOLS = new Set(['yes', 'no', 'true', 'false']);

const MENUS = [
    '/ip', '/ip address', '/ip arp', '/ip dhcp-client', '/ip dhcp-server', '/ip dhcp-server lease',
    '/ip dhcp-server network', '/ip dns', '/ip dns static', '/ip firewall', '/ip firewall address-list',
    '/ip firewall filter', '/ip firewall mangle', '/ip firewall nat', '/ip firewall raw',
    '/ip pool', '/ip route', '/ip service', '/ip smb', '/ipv6', '/ipv6 address', '/ipv6 firewall',
    '/ipv6 route', '/interface', '/interface bridge', '/interface bridge port', '/interface bridge vlan',
    '/interface ethernet', '/interface list', '/interface l2tp-server', '/interface ovpn-server',
    '/interface pppoe-client', '/interface vlan', '/interface wireguard', '/interface wireless',
    '/interface wireless security-profiles', '/system', '/system clock', '/system identity',
    '/system logging', '/system note', '/system package', '/system reboot', '/system reset-configuration',
    '/system scheduler', '/system script', '/system backup', '/user', '/user group', '/queue',
    '/queue simple', '/queue tree', '/tool', '/tool netwatch', '/tool ping', '/tool traceroute',
    '/tool email', '/snmp', '/snmp community', '/log', '/log print', '/file', '/certificate',
    '/routing', '/routing bgp', '/routing ospf', '/ppp', '/ppp secret', '/radius', '/mpls',
];

const PROPS = [
    'chain', 'action', 'src-address', 'dst-address', 'src-address-list', 'dst-address-list',
    'protocol', 'dst-port', 'src-port', 'in-interface', 'out-interface', 'in-interface-list',
    'out-interface-list', 'comment', 'disabled', 'address', 'network', 'gateway', 'name',
    'new-name', 'password', 'profile', 'group', 'place-before', 'connection-state',
    'connection-mark', 'packet-mark', 'routing-mark', 'limit', 'time', 'interval', 'on-event',
    'policy', 'target', 'type', 'interface', 'bridge', 'ssid', 'mode', 'frequency',
    'security-profile', 'distance', 'check-gateway', 'pref-src', 'local-address',
    'remote-address', 'dns-server', 'lease-time', 'rate-limit', 'max-limit', 'burst-limit',
    'priority', 'queue', 'log', 'log-prefix', 'jump-target', 'reject-with', 'tcp-flags',
    'src-mac-address', 'ttl', 'passthrough', 'connection-nat-state', 'port', 'addresses',
];

const FUNCTIONS = [
    ':local', ':global', ':set', ':if', ':else', ':elseif', ':foreach', ':while', ':for',
    ':do', ':return', ':break', ':continue', ':put', ':log', ':delay', ':error', ':len',
    ':typeof', ':toarray', ':tostr', ':tonum', ':find', ':pick', ':append', ':remove',
    ':time', ':date', ':resolve', ':execute', ':environment', ':terminal', ':beep',
    ':onerror', ':retry', ':cancel', ':nothing', ':deserialize', ':serialize', ':rndnum',
    ':rndstr', ':timestamp', ':tobool', ':toip', ':toip6', ':tosec', ':totime', ':tolf',
];

function isMenuStart(stream) {
    const before = stream.string.slice(0, stream.pos);
    const trimmed = before.replace(/[ \t]+$/, '');
    if (trimmed === '') return true;
    const last = trimmed.charAt(trimmed.length - 1);
    return last === ';' || last === '{' || last === '[' || last === '(';
}

export const routerosLanguage = StreamLanguage.define({
    name: 'routeros',
    languageData: {
        commentTokens: { line: '#' },
        closeBrackets: { brackets: ['(', '[', '{', '"'] },
    },
    token(stream) {
        if (stream.eatSpace()) return null;
        const ch = stream.peek();

        // Comment to end of line.
        if (ch === '#') {
            stream.skipToEnd();
            return 'comment';
        }

        // Double-quoted string with backslash escapes.
        if (ch === '"') {
            stream.next();
            let escaped = false;
            while (!stream.eol()) {
                const c = stream.next();
                if (escaped) { escaped = false; continue; }
                if (c === '\\') { escaped = true; continue; }
                if (c === '"') break;
            }
            return 'string';
        }

        // Variable: $name, $"quoted name", $0.
        if (ch === '$') {
            stream.next();
            if (stream.peek() === '"') {
                stream.next();
                while (!stream.eol()) {
                    const c = stream.next();
                    if (c === '\\') { stream.next(); continue; }
                    if (c === '"') break;
                }
                return 'variableName';
            }
            stream.match(/^[A-Za-z0-9_]+/);
            return 'variableName';
        }

        // Command keyword such as :local, :if, :foreach.
        if (ch === ':') {
            const m = stream.match(/^:[A-Za-z][A-Za-z0-9-]*/);
            if (m) {
                const word = m[0].slice(1).toLowerCase();
                return COLON_KEYWORDS.has(word) ? 'keyword' : 'atom';
            }
            stream.next();
            return 'punctuation';
        }

        // IPv4 / CIDR, MAC and IPv6 addresses.
        if (/[0-9A-Fa-f]/.test(ch)) {
            if (stream.match(/^(?:\d{1,3}\.){3}\d{1,3}(?:\/\d{1,2})?\b/)) return 'atom';
            if (stream.match(/^[0-9A-Fa-f]{2}(?::[0-9A-Fa-f]{2}){5}\b/)) return 'atom';
            if (stream.match(/^(?:[0-9A-Fa-f]{1,4}:){2,7}[0-9A-Fa-f]{1,4}(?:\/\d{1,3})?\b/)) return 'atom';
            if (stream.match(/^::(?:[0-9A-Fa-f]{1,4})?(?:\/\d{1,3})?\b/)) return 'atom';
            if (stream.match(/^(?:0x[0-9A-Fa-f]+|\d+(?:\.\d+)?)(?:[KMGTPkmgtp]?[bB]?|[smhdw])?/)) return 'number';
        }

        // Menu path such as /ip, /interface, /system.
        if (ch === '/' && isMenuStart(stream)) {
            if (stream.match(/^\/[A-Za-z0-9_-]+/)) return 'typeName';
        }

        // Word: keyword, boolean or property key (word followed by =).
        if (/[A-Za-z_]/.test(ch)) {
            const m = stream.match(/^[A-Za-z_][A-Za-z0-9_-]*/);
            if (m) {
                const word = m[0].toLowerCase();
                const rest = stream.string.slice(stream.pos);
                if (/^\s*=[^=]/.test(rest) || /^\s*=$/.test(rest)) return 'propertyName';
                if (WORD_KEYWORDS.has(word)) return 'keyword';
                if (BOOLS.has(word)) return 'bool';
                return null;
            }
        }

        // Operators.
        if (stream.match(/^(?:==|!=|<=|>=|&&|\|\||[=<>!+\-*\/%])/)) return 'operator';

        // Brackets and separators.
        if (stream.match(/^[()[\]{},;]/)) return 'punctuation';

        stream.next();
        return null;
    },
});

// One Dark inspired palette tuned for the NCC dark UI.
export const routerosHighlight = HighlightStyle.define([
    { tag: tags.comment, color: '#6b7280', fontStyle: 'italic' },
    { tag: tags.keyword, color: '#ff7b72', fontWeight: '600' },
    { tag: tags.string, color: '#a5d6ff' },
    { tag: tags.number, color: '#79c0ff' },
    { tag: tags.atom, color: '#56d4dd' },
    { tag: tags.variableName, color: '#ffa657' },
    { tag: tags.propertyName, color: '#d2a8ff' },
    { tag: tags.typeName, color: '#7ee787', fontWeight: '600' },
    { tag: tags.bool, color: '#79c0ff', fontWeight: '600' },
    { tag: tags.operator, color: '#ff7b72' },
    { tag: tags.punctuation, color: '#8b949e' },
    { tag: tags.invalid, color: '#f85149' },
]);

function routerosCompletions(context) {
    const word = context.matchBefore(/[A-Za-z_$:/][A-Za-z0-9_$:/.-]*/);
    if (!word || (word.from === word.to && !context.explicit)) return null;
    const options = [];
    for (const label of FUNCTIONS) options.push({ label, type: 'keyword', boost: 2 });
    for (const label of MENUS) options.push({ label, type: 'class', boost: 2 });
    for (const label of PROPS) options.push({ label, type: 'property', detail: 'property' });
    for (const label of [...WORD_KEYWORDS, ...BOOLS]) options.push({ label, type: 'text' });
    return { from: word.from, options, validFor: /^[A-Za-z0-9_$:/.-]*$/ };
}

export const routerosSupport = [
    routerosLanguage,
    syntaxHighlighting(routerosHighlight),
    autocompletion({ override: [routerosCompletions], activateOnTyping: true, maxRenderedOptions: 40 }),
];
