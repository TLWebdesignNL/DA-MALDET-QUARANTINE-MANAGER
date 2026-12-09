<?php
/*
 * Shared code of the admin pages. The pages run as diradmin; everything that needs root goes through the helper
 * (/usr/local/sbin/da-maldet-quarantine) via the sudoers rule that scripts/install.sh writes.
 */

const MQM_ID     = 'da_maldet_quarantine_manager';
const MQM_BASE   = '/CMD_PLUGINS_ADMIN/' . MQM_ID;
const MQM_HELPER = '/usr/local/sbin/da-maldet-quarantine';
const MQM_SECRET = '/usr/local/directadmin/plugins/' . MQM_ID . '/data/secret.key';
const MQM_KEY_RE = '/^[0-9a-f]{32}$/';

/*
 * Class lists of DirectAdmin's Evolution skin (taken from its own components on DA 1.716), so the pages look like the
 * panel's own; base.php loads the panel's stylesheets. Kept in one place: when a DA update renames something, fix it
 * here. mqm-* classes are this plugin's own (base.php) for what the skin has no class for.
 */
const MQM_UI = [
    'title'          => 'm-0 truncate font-sans text-lg font-medium leading-relaxed md:text-2xl',
    'title-bar'      => 'flex grow items-center gap-2 overflow-hidden sm:border-b',
    'stack'          => 'flex flex-col gap-6',
    'heading'        => 'm-0 text-lg font-medium',
    'muted'          => 'm-0 text-gray-600 dark:text-gray-400',
    'tabs'           => 'route-tabs',
    'tab'            => 'tw-button -tw-button-plain -tw-button-primary -tw-button-xs rounded-md focus:border-0',
    'tab-active'     => 'tw-button -tw-button-outline -tw-button-primary -tw-button-xs rounded-md focus:border-0',
    'table-wrap'     => 'tw-table-wrapper',
    'table'          => 'tw-table m-0 min-w-full border-collapse border-spacing-0 -separators-horizontal -spacing-default -striped-rows -align-left',
    'button'         => 'tw-button -tw-button-solid -tw-button-primary -tw-button-sm rounded-md w-fit',
    'row-button'     => 'tw-button -tw-button-outline -tw-button-primary -tw-button-xs rounded-md w-fit',
    'row-button-dim' => 'tw-button -tw-button-outline -tw-button-neutral -tw-button-xs rounded-md w-fit',
    'row-button-del' => 'tw-button -tw-button-outline -tw-button-danger -tw-button-xs rounded-md w-fit',
    'notice'         => 'flex min-h-16 w-full items-center gap-4 rounded-md px-4 py-2 text-sm font-medium leading-relaxed ring-1',
    'notice-error'   => 'bg-danger-100/50 text-danger-700 ring-danger dark:bg-danger-900/25 dark:text-danger-200',
    'notice-success' => 'bg-safe-100/50 text-safe-700 ring-safe dark:bg-safe-900/25 dark:text-safe-200',
    'notice-info'    => 'bg-primary-100/50 text-primary-700 ring-primary dark:bg-primary-900/25 dark:text-primary-200',
    'notice-warning' => 'mqm-notice-warning ring-1',
    'badge'          => 'inline-flex items-center font-sans font-medium px-2 py-1 gap-2 text-xs rounded-md',
    'badge-neutral'  => 'bg-neutral-100 text-on-surface dark:border dark:border-neutral-700 dark:bg-neutral-900',
    'badge-success'  => 'bg-safe-100 text-safe-800 dark:bg-safe-900/25 dark:text-safe-200',
    'badge-error'    => 'bg-danger-100 text-danger-800 dark:bg-danger-900/25 dark:text-danger-200',
    'badge-warning'  => 'mqm-badge-warning',
    'box'            => 'm-0 rounded border p-4',
    'legend'         => 'px-1 text-lg font-medium',
    'details'        => 'tw-description-list m-0 grid gap-x-8 gap-y-6 sm:grid-cols-2',
    'ok'             => 'text-safe-600',
    'bad'            => 'text-danger-600',
];

/** Class attribute value for one or more MQM_UI keys. */
function ui(...$keys)
{
    return implode(' ', array_map(function ($k) { return MQM_UI[$k]; }, $keys));
}

/** Heroicons (MIT), as the skin uses them in its notices. */
const MQM_ICONS = [
    'success' => 'M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z',
    'error'   => 'M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-5a.75.75 0 01.75.75v4.5a.75.75 0 01-1.5 0v-4.5A.75.75 0 0110 5zm0 10a1 1 0 100-2 1 1 0 000 2z',
    'warning' => 'M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z',
    'info'    => 'M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.25.25 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.25.25 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z',
];

/** A notice like the skin's own; $html is already escaped markup. type: success, error, warning, info. */
function mqm_notice($type, $html)
{
    echo '<div class="' . ui('notice', 'notice-' . $type) . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">'
        . '<svg class="size-8 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" clip-rule="evenodd" d="'
        . MQM_ICONS[$type] . '"/></svg><span class="grow word-break-word">' . $html . '</span></div>';
}

/** A badge; type: neutral, success, error, warning. */
function mqm_badge($type, $text)
{
    return '<span class="' . ui('badge', 'badge-' . $type) . '">' . h($text) . '</span>';
}

/** Page title and tabs; opens the page container that mqm_page_end() closes. */
function mqm_page_start($active)
{
    echo '<div class="mqm-page"><div class="flex flex-col gap-2 pb-4"><div class="' . ui('title-bar') . '">'
        . '<h2 class="' . ui('title') . '">Maldet Quarantine</h2></div></div>';
    echo '<div class="' . ui('stack') . '">';
    mqm_nav($active);
    mqm_flash();
}

function mqm_page_end()
{
    echo '</div></div>';
}

/** DirectAdmin passes GET data in QUERY_STRING and POST data in the POST environment variable. */
function convertEnvToPost()
{
    $_GET = [];
    $qs = getenv('QUERY_STRING');
    if ($qs != '') {
        parse_str(html_entity_decode($qs), $arr);
        foreach ($arr as $k => $v) {
            $_GET[$k] = is_string($v) ? $v : '';   // parse_str already decodes; a second urldecode would turn '+' into ' '
        }
    }
    $_POST = [];
    $ps = getenv('POST');
    if ($ps != '') {
        parse_str(html_entity_decode($ps), $arr);
        foreach ($arr as $k => $v) {
            $_POST[$k] = is_string($v) ? $v : '';
        }
    }
    return $_POST;
}

function h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Run the root helper; always returns an array with 'ok'. */
function mqm(array $args)
{
    if (!function_exists('proc_open')) {
        return ['ok' => false, 'error' => 'proc_open is disabled for /usr/local/bin/php; the plugin cannot reach its helper.'];
    }
    $cmd = array_merge(['/usr/bin/sudo', '-n', MQM_HELPER], array_map('strval', $args));
    $p = @proc_open($cmd, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($p)) {
        return ['ok' => false, 'error' => 'Could not start the helper.'];
    }
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($p);
    $d = json_decode((string) $out, true);
    if (!is_array($d) || !isset($d['ok'])) {
        return ['ok' => false, 'error' => 'The helper did not answer' . (trim((string) $err) !== '' ? ': ' . trim((string) $err) : '')
            . '. Reinstall the plugin so scripts/install.sh can place the helper and its sudo rule.'];
    }
    return $d;
}

function mqm_secret()
{
    $s = @file_get_contents(MQM_SECRET);
    return is_string($s) ? trim($s) : '';
}

/** Form token bound to the action, its target and the logged-in DA user; valid for 30 minutes. */
function mqm_token($action, $target)
{
    $ts = (string) time();
    return $ts . '.' . hash_hmac('sha256', $ts . '|' . $action . '|' . $target . '|' . getenv('USERNAME'), mqm_secret());
}

function mqm_token_ok($token, $action, $target)
{
    $secret = mqm_secret();
    if (strlen($secret) < 32 || !preg_match('/^(\d{9,11})\.([0-9a-f]{64})$/', (string) $token, $m)) {
        return false;
    }
    if (abs(time() - (int) $m[1]) > 1800) {
        return false;
    }
    return hash_equals(hash_hmac('sha256', $m[1] . '|' . $action . '|' . $target . '|' . getenv('USERNAME'), $secret), $m[2]);
}

function mqm_redirect($page, $ok, $message)
{
    $url = MQM_BASE . ($page !== '' ? '/' . $page : '') . '?ok=' . ($ok ? '1' : '0') . '&flash=' . urlencode($message);
    echo '<meta http-equiv="refresh" content="0;url=' . h($url) . '">';
    exit;
}

function mqm_flash()
{
    if (!isset($_GET['flash']) || $_GET['flash'] === '') {
        return;
    }
    $ok = ($_GET['ok'] ?? '') === '1';
    mqm_notice($ok ? 'success' : 'error', h($_GET['flash']));
}

function mqm_nav($active)
{
    $tabs = ['' => 'Quarantine', 'exceptions.html' => 'Exceptions', 'log.html' => 'Log'];
    echo '<nav class="' . ui('tabs') . '">';
    foreach ($tabs as $page => $label) {
        $on = $page === $active;
        echo '<a class="' . ui($on ? 'tab-active' : 'tab') . '"' . ($on ? ' aria-current="page"' : '')
            . ' href="' . h(MQM_BASE . ($page !== '' ? '/' . $page : '')) . '">' . h($label) . '</a>';
    }
    echo '</nav>';
}

function mqm_time($epoch)
{
    return $epoch ? date('Y-m-d H:i', (int) $epoch) : '';
}

function mqm_size($bytes)
{
    $bytes = (int) $bytes;
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $u = ['KB', 'MB', 'GB'];
    $i = -1;
    $v = $bytes;
    do {
        $v /= 1024;
        $i++;
    } while ($v >= 1024 && $i < 2);
    return number_format($v, 1) . ' ' . $u[$i];
}

function mqm_error($res)
{
    mqm_notice('error', h($res['error'] ?? 'Unknown error.'));
}
