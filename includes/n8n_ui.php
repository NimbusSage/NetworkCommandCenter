<?php
/**
 * Server-side rendering helpers for the n8n settings UI.
 *
 * Every control carries data-n8n-key and data-n8n-initial so the client can
 * collect a diff without re-reading the catalog. Values are always escaped.
 */

require_once __DIR__ . '/n8n_catalog.php';

function n8n_ui_esc($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function n8n_ui_tier_badge(string $tier): string
{
    switch ($tier) {
        case 'advanced':
            return '<span class="badge bg-warning text-dark ms-1" style="font-size:.64rem">Advanced</span>';
        case 'dangerous':
            return '<span class="badge bg-danger ms-1" style="font-size:.64rem">Dangerous</span>';
        case 'locked':
            return '<span class="badge bg-secondary ms-1" style="font-size:.64rem">Locked</span>';
        default:
            return '';
    }
}

/**
 * Render one catalog row. Locked entries render a disabled input and their
 * locked_reason; entries above the caller's tier render disabled with a note.
 */
function n8n_render_setting_row(array $entry, string $current, bool $canAdvanced): string
{
    $key = (string)($entry['key'] ?? '');
    $label = (string)($entry['label'] ?? $key);
    $help = (string)($entry['help'] ?? '');
    $type = (string)($entry['type'] ?? 'text');
    $tier = (string)($entry['tier'] ?? 'locked');
    $rank = n8n_catalog_tier_rank($tier);
    $secret = !empty($entry['secret']);
    $default = array_key_exists('default', $entry) ? (string)$entry['default'] : '';
    $locked = $tier === 'locked';
    $needsAdvanced = ($tier === 'advanced' || $tier === 'dangerous') && !$canAdvanced;
    $disabled = $locked || $needsAdvanced;
    $docs = (string)($entry['docs'] ?? '');
    $id = 'n8n-set-' . strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $key));
    $current = (string)$current;

    $disabledAttr = $disabled ? ' disabled' : '';
    $initial = $disabled ? '' : $current;
    $control = '';

    if ($type === 'bool') {
        $val = strtolower(trim($current));
        if ($val === '') {
            $val = strtolower(trim($default)) === 'false' ? 'false' : 'true';
        }
        $control = '<select class="form-select form-select-sm" id="' . n8n_ui_esc($id) . '"'
            . ' data-n8n-key="' . n8n_ui_esc($key) . '" data-n8n-tier="' . n8n_ui_esc($tier) . '"'
            . ' data-n8n-initial="' . n8n_ui_esc($initial) . '"' . $disabledAttr . '>'
            . '<option value="true"' . ($val === 'true' ? ' selected' : '') . '>On (true)</option>'
            . '<option value="false"' . ($val === 'false' ? ' selected' : '') . '>Off (false)</option>'
            . '</select>';
    } elseif ($type === 'enum') {
        $vals = array_map('strval', (array)($entry['values'] ?? []));
        $val = strtolower(trim($current));
        if ($val === '') {
            $val = strtolower(trim($default));
        }
        $opts = '';
        foreach ($vals as $v) {
            $opts .= '<option value="' . n8n_ui_esc($v) . '"' . ($v === $val ? ' selected' : '') . '>'
                . n8n_ui_esc($v) . '</option>';
        }
        $control = '<select class="form-select form-select-sm" id="' . n8n_ui_esc($id) . '"'
            . ' data-n8n-key="' . n8n_ui_esc($key) . '" data-n8n-tier="' . n8n_ui_esc($tier) . '"'
            . ' data-n8n-initial="' . n8n_ui_esc($initial) . '"' . $disabledAttr . '>' . $opts . '</select>';
    } elseif ($type === 'int') {
        $val = $current !== '' ? $current : $default;
        $min = isset($entry['min']) ? ' min="' . (int)$entry['min'] . '"' : '';
        $max = isset($entry['max']) ? ' max="' . (int)$entry['max'] . '"' : '';
        $control = '<input type="number" class="form-control form-control-sm" id="' . n8n_ui_esc($id) . '"'
            . ' data-n8n-key="' . n8n_ui_esc($key) . '" data-n8n-tier="' . n8n_ui_esc($tier) . '"'
            . ' data-n8n-initial="' . n8n_ui_esc($initial) . '" value="' . n8n_ui_esc($initial !== '' ? $initial : $val) . '"'
            . $min . $max . $disabledAttr . '>';
    } elseif ($type === 'json') {
        $val = $current !== '' ? $current : $default;
        $control = '<textarea class="form-control form-control-sm font-monospace" rows="2" id="' . n8n_ui_esc($id) . '"'
            . ' data-n8n-key="' . n8n_ui_esc($key) . '" data-n8n-tier="' . n8n_ui_esc($tier) . '"'
            . ' data-n8n-initial="' . n8n_ui_esc($initial) . '"' . $disabledAttr . '>'
            . n8n_ui_esc($initial !== '' ? $initial : $val) . '</textarea>';
    } elseif ($type === 'node_list') {
        $checked = n8n_node_grid_checked($current !== '' ? $current : $default);
        $control = '<div class="n8n-node-grid" id="' . n8n_ui_esc($id) . '"'
            . ' data-n8n-key="' . n8n_ui_esc($key) . '" data-n8n-tier="' . n8n_ui_esc($tier) . '"'
            . ' data-n8n-type="node_list" data-n8n-initial="' . n8n_ui_esc($initial) . '">';
        foreach ($checked as $node => $on) {
            $control .= '<div class="form-check">'
                . '<input class="form-check-input n8n-node-checkbox" type="checkbox" value="' . n8n_ui_esc($node) . '"'
                . ' id="' . n8n_ui_esc($id . '-' . md5($node)) . '"' . ($on ? ' checked' : '') . $disabledAttr . '>'
                . '<label class="form-check-label small" for="' . n8n_ui_esc($id . '-' . md5($node)) . '">'
                . '<code>' . n8n_ui_esc($node) . '</code></label>'
                . '</div>';
        }
        $control .= '</div>';
    } elseif ($secret || $locked) {
        $control = '<input type="password" class="form-control form-control-sm" id="' . n8n_ui_esc($id) . '"'
            . ' data-n8n-key="' . n8n_ui_esc($key) . '" data-n8n-tier="' . n8n_ui_esc($tier) . '"'
            . ' data-n8n-initial="' . n8n_ui_esc($initial) . '" value="" autocomplete="new-password"'
            . ' placeholder="' . ($locked ? 'Locked' : ($current !== '' ? 'Saved — leave blank to keep' : 'Not set')) . '"'
            . $disabledAttr . '>';
    } else {
        $val = $current !== '' ? $current : $default;
        $placeholder = $default !== '' ? 'Default: ' . $default : '';
        $control = '<input type="text" class="form-control form-control-sm" id="' . n8n_ui_esc($id) . '"'
            . ' data-n8n-key="' . n8n_ui_esc($key) . '" data-n8n-tier="' . n8n_ui_esc($tier) . '"'
            . ' data-n8n-initial="' . n8n_ui_esc($initial) . '" value="' . n8n_ui_esc($initial !== '' ? $initial : $val) . '"'
            . ' placeholder="' . n8n_ui_esc($placeholder) . '" autocomplete="off"' . $disabledAttr . '>';
    }

    $note = '';
    if ($locked) {
        $note = '<div class="form-text text-muted" style="font-size:.72rem">'
            . n8n_ui_esc((string)($entry['locked_reason'] ?? 'Managed by the installer.')) . '</div>';
    } elseif ($needsAdvanced) {
        $note = '<div class="form-text text-muted" style="font-size:.72rem">'
            . 'Requires the advanced n8n permission and second-factor confirmation.</div>';
    }
    $defaultHint = '';
    if (!$locked && $default !== '' && !in_array($type, ['bool'], true)) {
        $defaultHint = ' <span class="text-muted">(default ' . n8n_ui_esc($default) . ')</span>';
    }
    $docsLink = $docs !== ''
        ? ' <a class="small text-muted ms-1" href="' . n8n_ui_esc($docs) . '" target="_blank" rel="noopener noreferrer" title="n8n documentation"><i class="fa-solid fa-up-right-from-square"></i></a>'
        : '';
    $helpHtml = $help !== ''
        ? '<div class="form-text text-muted" style="font-size:.74rem">' . n8n_ui_esc($help) . $defaultHint . '</div>'
        : ($defaultHint !== '' ? '<div class="form-text text-muted" style="font-size:.74rem">' . ltrim($defaultHint) . '</div>' : '');

    return '<div class="mb-3" data-n8n-row="' . n8n_ui_esc($key) . '">'
        . '<label class="form-label small mb-1" for="' . n8n_ui_esc($id) . '">'
        . n8n_ui_esc($label) . n8n_ui_tier_badge($tier) . $docsLink . '</label>'
        . $control
        . $helpHtml
        . $note
        . '</div>';
}

/** Render every catalog row in a group, in catalog order. */
function n8n_render_group(string $group, array $values, bool $canAdvanced): string
{
    $html = '';
    foreach (n8n_catalog() as $key => $entry) {
        if (($entry['group'] ?? '') !== $group) {
            continue;
        }
        $current = array_key_exists($key, $values) ? (string)$values[$key] : '';
        $html .= n8n_render_setting_row($entry, $current, $canAdvanced);
    }
    return $html;
}

/**
 * Which known node types are checked for a NODES_EXCLUDE value.
 * An empty value keeps n8n's two defaults; any non-empty list replaces them.
 *
 * @return array<string,bool>
 */
function n8n_node_grid_checked(string $json): array
{
    $entry = n8n_catalog_entry('NODES_EXCLUDE');
    $known = array_map('strval', (array)($entry['known_nodes'] ?? []));
    $raw = trim($json);
    if ($raw === '') {
        $raw = (string)($entry['default'] ?? '[]');
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        $decoded = [];
    }
    $list = array_map('strval', $decoded);
    $out = [];
    foreach ($known as $node) {
        $out[$node] = in_array($node, $list, true);
    }
    return $out;
}
