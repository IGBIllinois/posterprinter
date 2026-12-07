<?php
//////////////////////////////////////////////////////
//
//  csrf.inc.php - CSRF protection helpers for admin forms.
//
//  csrf_field()  returns a hidden token input for a form.
//  csrf_check()  aborts the request if the posted token is
//                missing or does not match the session token.
//  The token is generated once per admin session.
//
//////////////////////////////////////////////////////

function csrf_token($session)
{
    $t = $session->get_var('csrf_token');
    if (!is_string($t) || $t === '') {
        $t = bin2hex(random_bytes(32));
        $session->set_session(array('csrf_token' => $t));
    }
    return $t;
}

function csrf_field($session)
{
    return "<input type='hidden' name='csrf_token' value='"
        . htmlspecialchars(csrf_token($session), ENT_QUOTES) . "'>";
}

function csrf_check($session)
{
    $sent = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    $have = (string) $session->get_var('csrf_token');
    if ($have === '' || !is_string($sent) || !hash_equals($have, $sent)) {
        http_response_code(400);
        exit('Invalid or missing security token. Please go back, reload the page, and try again.');
    }
}
