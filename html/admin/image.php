<?php
//////////////////////////////////////////////////////
//
//  Poster Printer - admin/image.php
//  Serves poster preview images to logged-in staff.
//
//  Behind the admin login. The client names an order by id
//  and a size; the server builds the path from known-safe
//  components and confirms it resolves inside posters/, so
//  "../" traversal is not possible.
//
//////////////////////////////////////////////////////

require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

$size = (($_GET['size'] ?? 'thumb') === 'full') ? 'full' : 'thumb';

if (isset($_GET['order_id']) && is_numeric($_GET['order_id'])) {
    $order = new order($db, (int) $_GET['order_id']);
    $path  = $size === 'full' ? $order->get_fullsize() : $order->get_thumbnail();

    $base = realpath(dirname(__DIR__, 2) . '/' . settings::get_poster_dir());
    $real = (is_string($path) && $path !== '') ? realpath($path) : false;
    if ($base !== false && $real !== false
        && strncmp($real, $base . DIRECTORY_SEPARATOR, strlen($base) + 1) === 0
        && is_file($real)) {
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($real));
        readfile($real);
    }
}
exit;
?>
