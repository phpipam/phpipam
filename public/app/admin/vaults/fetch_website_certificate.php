<?php

/**
 * Script to fetch website certificate
 *************************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database, false);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// check maintaneance mode
$User->check_maintaneance_mode(true);

function die_with_error($msg)
{
    exit(_('Error').': '.$msg);
}

function php_error_handler($errno, $errstr)
{
    exit(_('Error').': '.$errstr);
}

// make sure user has access. Fetching a certificate from a website only returns
// the public chain to the form, it writes nothing, so ACCESS_R is enough;
// storing it as a vault item goes through edit-item-certificate-result.php (ACCESS_RW).
if ($User->get_module_permissions('vaults') < User::ACCESS_R) {
    die_with_error(_('Insufficient privileges'));
}

// this opens an outbound socket to a caller-supplied URL, so require the CSRF
// token that the certificate popup renders into its form.
if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    die_with_error(_('Invalid CSRF cookie'));
}

// parse the url : only http/https, and connect to the parsed host so path/query cannot steer the transport
$parts = parse_url((string) $POST->website);
if ($parts === false || ! isset($parts['host']) || isset($parts['user'])) {
    die_with_error(_('Invalid URL'));
}
if (! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
    die_with_error(_('Invalid URL'));
}

$transport = ($parts['scheme'] === 'https') ? 'ssl://' : 'tcp://';
$port = $parts['port'] ?? (($parts['scheme'] === 'https') ? 443 : 80);
$website = $transport.$parts['host'].':'.$port;

// create context : verification is on unless the caller explicitly asks for an unverified fetch
$unverified = filter_var($POST->unverified, FILTER_VALIDATE_BOOLEAN);
$options = [
    'ssl' => ['capture_peer_cert_chain' => true,
        'verify_peer' => ! $unverified,
        'verify_peer_name' => ! $unverified,
    ],
];
$g = stream_context_create($options);

// stream_socket_client may create PHP WARNINGS before socket is created and $errstr is set
set_error_handler('php_error_handler');
$r = stream_socket_client($website, $errno, $errstr, 30, STREAM_CLIENT_CONNECT, $g);
restore_error_handler();

// check
if ($r === false && is_blank($errstr)) {
    die_with_error(_('Unable to establish socket connection'));
} elseif (! is_blank($errstr)) {
    die_with_error($errstr);
} else {
    // get
    $cont = stream_context_get_params($r);

    // export
    $chain = $cont['options']['ssl']['peer_certificate_chain'];
    if (! is_array($chain)) {
        die_with_error(_('Could not fetch certificate chain'));
    }

    $certchain = '';
    foreach ($chain as $c) {
        if (openssl_x509_export($c, $certinfo) === false) {
            die_with_error(_('Could not fetch certificate chain'));
        }

        $certchain .= $certinfo;
    }

    // print
    print base64_encode($certchain);
}
