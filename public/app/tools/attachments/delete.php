<?php

require_once __DIR__.'/common.php';
attachment_post();

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false) {
    attachment_error(_('Invalid attachment ID'));
}

try {
    $Attachments = new Attachments($Database, $User);
    $attachment = $Attachments->delete($id);
} catch (AttachmentException $exception) {
    attachment_error($exception->getMessage());
} catch (Throwable $exception) {
    error_log('phpIPAM: attachment deletion failed');
    attachment_error(_('Unable to delete attachment'), 500);
}

attachment_return($attachment->object_type, (int) $attachment->object_id);
