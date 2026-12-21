<?php

require_once __DIR__.'/common.php';
attachment_post();

$type = $_POST['object_type'] ?? null;
$id = filter_var($_POST['object_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$description = $_POST['description'] ?? '';
if (! is_string($type) || $id === false || ! is_string($description)) {
    attachment_error(_('Invalid attachment request'));
}

try {
    $Attachments = new Attachments($Database, $User);
    $Attachments->upload($type, $id, $_FILES['files'] ?? [], trim($description));
} catch (AttachmentException $exception) {
    attachment_error($exception->getMessage());
} catch (Throwable $exception) {
    error_log('phpIPAM: attachment upload failed');
    attachment_error(_('Unable to save attachments'), 500);
}

attachment_return($type, $id);
