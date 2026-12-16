<?php

// Included inside a location/rack details table; never accept an object from GET.
if (! isset($User, $Database, $attachment_type, $attachment_object_id)) {
    http_response_code(404);
    exit;
}
$User->check_user_session();
if (! Attachments::enabled()) {
    return;
}
try {
    $Attachments = new Attachments($Database, $User);
    $attachments = $Attachments->listing($attachment_type, (int) $attachment_object_id);
} catch (Throwable $throwable) {
    print '<tr><th>'._('Attachments').'</th><td>'._('Attachment storage is unavailable').'</td></tr>';

    return;
}
$module = $attachment_type === 'location' ? 'locations' : 'racks';
$can_write = $User->get_module_permissions($module) >= User::ACCESS_RW;
$csrf = htmlspecialchars($User->Crypto->csrf_session_token(), ENT_QUOTES, 'UTF-8');
?>
<tr>
    <th><?php print _('Attachments'); ?></th>
    <td>
        <link rel="stylesheet" href="<?php print BASE; ?>css/attachments.css">
        <?php if ($attachments === []) { ?>
        <span class="text-muted"><?php print _('No attachments'); ?></span>
        <?php } ?>
        <?php foreach ($attachments as $attachment) { ?>
        <div style="margin-bottom:8px;">
            <a href="<?php print BASE; ?>app/tools/attachments/download.php?id=<?php print (int) $attachment->id; ?>&amp;open=1" target="_blank" rel="noopener noreferrer">
                <?php print htmlspecialchars($attachment->original_filename, ENT_QUOTES, 'UTF-8', false); ?>
            </a>
            <a class="btn btn-xs btn-default" href="<?php print BASE; ?>app/tools/attachments/download.php?id=<?php print (int) $attachment->id; ?>&amp;open=1" target="_blank" rel="noopener noreferrer">
                <i class="fa fa-external-link"></i> <?php print _('Open'); ?>
            </a>
            <a class="btn btn-xs btn-default" href="<?php print BASE; ?>app/tools/attachments/download.php?id=<?php print (int) $attachment->id; ?>">
                <i class="fa fa-download"></i> <?php print _('Download'); ?>
            </a>
            <small class="text-muted">
                (<?php print round($attachment->file_size / 1024, 1); ?> KB)
                <?php print htmlspecialchars($attachment->description, ENT_QUOTES, 'UTF-8', false); ?>
            </small>
            <?php if ($can_write) { ?>
            <form class="attachment-delete" method="post" action="<?php print BASE; ?>app/tools/attachments/delete.php" style="display:inline;" data-confirm="<?php print htmlspecialchars(_('Delete this attachment?'), ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="csrf_cookie" value="<?php print $csrf; ?>">
                <input type="hidden" name="id" value="<?php print (int) $attachment->id; ?>">
                <button type="submit" class="btn btn-xs btn-danger" title="<?php print _('Delete attachment'); ?>">
                    <i class="fa fa-trash"></i> <?php print _('Delete'); ?>
                </button>
            </form>
            <?php } ?>
        </div>
        <?php } ?>
        <?php if ($can_write && extension_loaded('fileinfo')) { ?>
        <hr>
        <form class="attachment-upload" method="post" enctype="multipart/form-data" action="<?php print BASE; ?>app/tools/attachments/upload.php"
              data-count-error="<?php print htmlspecialchars(_('Select no more than 20 files.'), ENT_QUOTES, 'UTF-8'); ?>"
              data-size-error="<?php print htmlspecialchars(_('Each file must be no larger than 20 MB.'), ENT_QUOTES, 'UTF-8'); ?>"
              data-drop-error="<?php print htmlspecialchars(_('Please use the file picker in this browser.'), ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="csrf_cookie" value="<?php print $csrf; ?>">
            <input type="hidden" name="object_type" value="<?php print $attachment_type; ?>">
            <input type="hidden" name="object_id" value="<?php print (int) $attachment_object_id; ?>">
            <div class="attachment-dropzone" role="group" aria-label="<?php print _('Attachment selection'); ?>">
                <p><?php print _('Drag and drop files here, or choose files below.'); ?></p>
                <label>
                    <?php print _('Select attachments'); ?>
                    <input type="file" name="files[]" multiple required accept="image/jpeg,image/png,image/webp,application/pdf">
                </label>
                <p class="text-muted"><?php print _('Dropping files adds to the current selection.'); ?></p>
            </div>
            <ul class="attachment-selected-files" aria-live="polite" aria-label="<?php print _('Selected files'); ?>"></ul>
            <p class="attachment-selection-error text-danger" role="alert"></p>
            <p class="text-muted"><?php print _('JPEG, PNG, WebP or PDF. Maximum 20 files, 20 MB per file.'); ?></p>
            <label>
                <?php print _('Description (optional)'); ?>
                <input type="text" name="description" class="form-control input-sm" maxlength="2000">
            </label>
            <br>
            <button type="submit" class="btn btn-sm btn-success"><i class="fa fa-upload"></i> <?php print _('Upload attachments'); ?></button>
        </form>
        <?php } elseif ($can_write) { ?>
        <p class="text-warning"><?php print _('The PHP fileinfo extension is required for uploads'); ?></p>
        <?php } ?>
    </td>
</tr>
<script src="<?php print BASE; ?>js/attachments.js"></script>
