<?php

require_once __DIR__.'/common.php';

if (! in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    attachment_error(_('GET or HEAD required'), 405);
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false) {
    attachment_error(_('Invalid attachment ID'));
}

try {
    $Attachments = new Attachments($Database, $User);
    $attachment = $Attachments->get($id);
    $file = $Attachments->file($attachment);
    $headers = $Attachments->delivery_headers($attachment, $file, ($_GET['open'] ?? null) === '1');
    $handle = fopen($file, 'rb');
    if ($handle === false) {
        throw new AttachmentException(_('Attachment file is unavailable'));
    }
} catch (AttachmentException $exception) {
    attachment_error(_('Attachment is unavailable or access is denied'), 404);
} catch (Throwable $exception) {
    attachment_error(_('Unable to load attachment'), 500);
}

foreach ($headers as $value) {
    header($value);
}

header('Content-Length: '.fstat($handle)['size']);
session_write_close();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    fpassthru($handle);
}

fclose($handle);
