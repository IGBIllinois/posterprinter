<?php
//////////////////////////////////////////////////////
//
//  Poster Printer - image.php
//  Serves poster thumbnail / full-size preview images.
//
//  The client never supplies a filesystem path. It names
//  either a saved order (order_id + key, authorized the
//  same way status.php is) or the staged order held in the
//  current session (during review, before the order is
//  saved). The server builds the path from known-safe
//  components and confirms it resolves inside the posters
//  directory, so "../" traversal is not possible.
//
//////////////////////////////////////////////////////

require_once 'includes/main.inc.php';

$size = (($_GET['size'] ?? 'thumb') === 'full') ? 'full' : 'thumb';

// Serve a jpeg only if $path resolves to a real file inside posters/.
function serve_poster_image($path): void
{
    $base = realpath(dirname(__DIR__) . '/' . settings::get_poster_dir());
    $real = (is_string($path) && $path !== '') ? realpath($path) : false;
    if ($base !== false && $real !== false
        && strncmp($real, $base . DIRECTORY_SEPARATOR, strlen($base) + 1) === 0
        && is_file($real)) {
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($real));
        readfile($real);
    }
    exit;
}

// --- Saved order: authorized by the per-order key (status page is bookmarkable, no session). ---
if (isset($_GET['order_id'], $_GET['key']) && is_numeric($_GET['order_id'])) {
    $order = new order($db, (int) $_GET['order_id']);
    if ($order->get_key() && hash_equals((string) $order->get_key(), (string) $_GET['key'])) {
        serve_poster_image($size === 'full' ? $order->get_fullsize() : $order->get_thumbnail());
    }
    exit;
}

// --- Staged order during review: authorized by the active session. ---
if (isset($_GET['staged'])) {
    $session = new \IGBIllinois\session(settings::get_session_name());
    $sid = $_GET['session'] ?? '';
    if ($sid !== '' && $sid === $session->get_session_id()
        && $_SERVER['REMOTE_ADDR'] == $session->get_var('ipaddress')) {
        $staged = $session->get_var('poster_order');
        if ($staged && !empty($staged['posterFileTmpName'])) {
            $stem = pathinfo(basename($staged['posterFileTmpName']), PATHINFO_FILENAME);
            $name = ($size === 'full' ? 'fullsize_' : 'thumb_') . $stem . '.jpg';
            serve_poster_image(poster::get_tmp_path() . '/' . $name);
        }
    }
    exit;
}

exit;
?>
