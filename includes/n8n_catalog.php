<?php
/**
 * n8n settings catalog: the single source of truth for what may be
 * configured from Integrations → n8n. The root helper reads the same file
 * (installed at /usr/local/lib/ncc/n8n-settings.json) and validates again,
 * so PHP and Python must agree on every rule. tests/test_n8n_helper.php
 * compares the catalog hash produced by both.
 */

const NCC_N8N_CATALOG_PATH = __DIR__ . '/../deploy/n8n/n8n-settings.json';

/** @return array<string,array> key => entry, in file order */
function n8n_catalog(): array
{
    static $catalog = null;
    if ($catalog !== null) {
        return $catalog;
    }
    $raw = @file_get_contents(NCC_N8N_CATALOG_PATH);
    if ($raw === false) {
        throw new RuntimeException('n8n settings catalog is missing.');
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['settings']) || !is_array($data['settings'])) {
        throw new RuntimeException('n8n settings catalog is malformed.');
    }
    $catalog = [];
    foreach ($data['settings'] as $entry) {
        if (!is_array($entry) || empty($entry['key'])) {
            continue;
        }
        $catalog[(string)$entry['key']] = $entry;
    }
    return $catalog;
}

/** @return array<string,array{label:string,order:int}> */
function n8n_catalog_groups(): array
{
    static $groups = null;
    if ($groups !== null) {
        return $groups;
    }
    $raw = @file_get_contents(NCC_N8N_CATALOG_PATH);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    $out = [];
    if (is_array($data) && isset($data['groups']) && is_array($data['groups'])) {
        foreach ($data['groups'] as $key => $g) {
            $out[(string)$key] = [
                'label' => (string)($g['label'] ?? $key),
                'order' => (int)($g['order'] ?? 100),
            ];
        }
    }
    asort($out, SORT_NUMERIC);
    $groups = $out;
    return $groups;
}

function n8n_catalog_entry(string $key): ?array
{
    $cat = n8n_catalog();
    return $cat[$key] ?? null;
}

/** Ordering for tier gates: safe 0, advanced 1, dangerous 2, locked 99. */
function n8n_catalog_tier_rank(string $tier): int
{
    return ['safe' => 0, 'advanced' => 1, 'dangerous' => 2, 'locked' => 99][$tier] ?? -1;
}

function n8n_catalog_canonical_value($value)
{
    if (is_array($value)) {
        if (array_is_list($value)) {
            return array_map('n8n_catalog_canonical_value', $value);
        }
        ksort($value);
        foreach ($value as $k => $v) {
            $value[$k] = n8n_catalog_canonical_value($v);
        }
    }
    return $value;
}

/**
 * Stable hash over the catalog contents. The Python helper computes the
 * same value from the installed copy; a mismatch means the two disagree
 * about what is allowed and the test suite fails.
 */
function n8n_catalog_hash(): string
{
    $cat = n8n_catalog();
    ksort($cat);
    $cat = n8n_catalog_canonical_value($cat);
    return hash('sha256', json_encode($cat, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

/**
 * Validate and normalize one catalog value. Throws InvalidArgumentException.
 */
function n8n_validate_value(array $entry, $raw): string
{
    $key = (string)($entry['key'] ?? '');
    $label = (string)($entry['label'] ?? $key);
    $type = (string)($entry['type'] ?? '');

    switch ($type) {
        case 'bool':
            if (is_bool($raw)) {
                return $raw ? 'true' : 'false';
            }
            $v = strtolower(trim((string)$raw));
            if (in_array($v, ['1', 'true', 'on', 'yes'], true)) {
                return 'true';
            }
            if (in_array($v, ['0', 'false', 'off', 'no', ''], true)) {
                return 'false';
            }
            throw new InvalidArgumentException("{$label} must be true or false.");

        case 'enum':
            $v = strtolower(trim((string)$raw));
            $values = array_map('strval', (array)($entry['values'] ?? []));
            if (!in_array($v, $values, true)) {
                throw new InvalidArgumentException("{$label} must be one of: " . implode(', ', $values) . '.');
            }
            return $v;

        case 'int':
            if (is_bool($raw) || is_array($raw)) {
                throw new InvalidArgumentException("{$label} must be a whole number.");
            }
            $v = trim((string)$raw);
            if (!preg_match('/^-?\d{1,12}$/', $v)) {
                throw new InvalidArgumentException("{$label} must be a whole number.");
            }
            $n = (int)$v;
            if (isset($entry['min']) && $n < (int)$entry['min']) {
                throw new InvalidArgumentException("{$label} must be at least " . (int)$entry['min'] . '.');
            }
            if (isset($entry['max']) && $n > (int)$entry['max']) {
                throw new InvalidArgumentException("{$label} must be at most " . (int)$entry['max'] . '.');
            }
            return (string)$n;

        case 'text':
            if (!is_string($raw) && !is_numeric($raw)) {
                throw new InvalidArgumentException("{$label} must be text.");
            }
            $v = trim((string)$raw);
            if (strlen($v) > 4096) {
                throw new InvalidArgumentException("{$label} is too long.");
            }
            if (preg_match('/[\x00-\x1F\x7F]/', $v)) {
                throw new InvalidArgumentException("{$label} contains control characters.");
            }
            if (!empty($entry['prefix'])) {
                $prefix = (string)$entry['prefix'];
                if ($v === '' || strncmp($v, $prefix, strlen($prefix)) !== 0 || strpos($v, '..') !== false) {
                    throw new InvalidArgumentException("{$label} must start with {$prefix}.");
                }
            }
            return $v;

        case 'json':
        case 'node_list':
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                if (!is_array($decoded)) {
                    throw new InvalidArgumentException("{$label} must be a JSON list.");
                }
                $raw = $decoded;
            }
            if (!is_array($raw) || !array_is_list($raw)) {
                throw new InvalidArgumentException("{$label} must be a list.");
            }
            if (count($raw) > 64) {
                throw new InvalidArgumentException("{$label} has too many entries.");
            }
            $out = [];
            $known = $type === 'node_list' ? array_map('strval', (array)($entry['known_nodes'] ?? [])) : null;
            foreach ($raw as $item) {
                if (!is_string($item)) {
                    throw new InvalidArgumentException("{$label} entries must be text.");
                }
                $item = trim($item);
                if ($type === 'node_list') {
                    if (!in_array($item, $known, true)) {
                        throw new InvalidArgumentException("{$label} contains an unknown node type: {$item}");
                    }
                } elseif (!preg_match('/^[A-Za-z0-9@._\/-]{1,160}$/', $item)) {
                    throw new InvalidArgumentException("{$label} contains an invalid entry.");
                }
                if (!in_array($item, $out, true)) {
                    $out[] = $item;
                }
            }
            return json_encode($out, JSON_UNESCAPED_SLASHES);

        default:
            throw new InvalidArgumentException("{$label} has an unsupported type.");
    }
}

/**
 * Validate a map of catalog settings at or below $minTier.
 * Returns key => normalized string. Throws InvalidArgumentException.
 */
function n8n_validate_settings(array $in, string $minTier = 'safe'): array
{
    $cat = n8n_catalog();
    $minRank = n8n_catalog_tier_rank($minTier);
    $out = [];
    foreach ($in as $key => $raw) {
        $key = (string)$key;
        if (!isset($cat[$key])) {
            throw new InvalidArgumentException("Unknown n8n setting: {$key}");
        }
        $entry = $cat[$key];
        $tier = (string)($entry['tier'] ?? 'locked');
        $rank = n8n_catalog_tier_rank($tier);
        if ($tier === 'locked' || $rank > $minRank) {
            throw new InvalidArgumentException("{$entry['label']} cannot be changed here.");
        }
        $out[$key] = n8n_validate_value($entry, $raw);
    }
    return $out;
}
