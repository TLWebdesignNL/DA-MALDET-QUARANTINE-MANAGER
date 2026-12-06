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
    echo '<div class="alert ' . ($ok ? 'alert-success' : 'alert-danger') . '" role="alert">' . h($_GET['flash']) . '</div>';
}

function mqm_nav($active)
{
    $tabs = ['' => 'Quarantine', 'exceptions.html' => 'Exceptions', 'log.html' => 'Log'];
    echo '<ul class="nav nav-tabs mb-4">';
    foreach ($tabs as $page => $label) {
        $cls = $page === $active ? 'nav-link active' : 'nav-link';
        echo '<li class="nav-item"><a class="' . $cls . '" href="' . h(MQM_BASE . ($page !== '' ? '/' . $page : '')) . '">' . h($label) . '</a></li>';
    }
    echo '</ul>';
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
    echo '<div class="alert alert-danger" role="alert">' . h($res['error'] ?? 'Unknown error.') . '</div>';
}
