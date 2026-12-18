<?php

/**
 * Issue an ALTCHA proof-of-work challenge for the login form.
 *
 * The widget fetches this when it is shown (only after repeated failed logins) and solves it in
 * the browser; login_check.php verifies the posted payload.
 */

require_once __DIR__.'/../../../functions/functions.php';

// Don't corrupt the JSON response with php errors!
disable_php_errors();

// Create a user $_SESSION to bind the challenge to
$Database = new Database_PDO;
$User = new User($Database);

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

print json_encode((new Altcha_challenge)->create_challenge(), JSON_UNESCAPED_SLASHES);
