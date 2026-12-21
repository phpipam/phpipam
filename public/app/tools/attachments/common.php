<?php

require_once __DIR__.'/../../../../functions/functions.php';

$Database = new Database_PDO;
$User = new User($Database);
$Result = new Result;
$User->check_user_session();

// Every endpoint uses the same session and permission checks, including downloads.
function attachment_error(string $message, int $status = 400): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: private, no-store');
    exit($message);
}

function attachment_post(): void
{
    global $User;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        attachment_error(_('POST required'), 405);
    }

    $User->check_maintaneance_mode();
    $token = $_POST['csrf_cookie'] ?? null;
    if (! is_string($token) || ! $User->Crypto->csrf_validate($token)) {
        attachment_error(_('Invalid CSRF token'), 403);
    }
}

function attachment_return(string $type, int $id): never
{
    // Do not redirect to an untrusted Referer or client-supplied URL.
    header('Location: '.create_link('tools', $type === 'location' ? 'locations' : 'racks', $id), true, 303);
    exit;
}
