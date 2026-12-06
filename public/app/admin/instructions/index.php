<?php
if (! isset($User)) {
    exit();
}

/**
 *  Script to write instructions for users
 ******************************************/

// verify that user is logged in
$User->check_user_session();
// admin check
$User->is_admin();

// create csrf token
$csrf = $User->Crypto->csrf_session_token();

// default
if (! isset($GET->subnetId)) {
    $GET->subnetId = 1;
}

// validate
if ($GET->subnetId == 1 || $GET->subnetId == 2) {
    // fetch instructions
    $instructions = $Tools->parsedown_instructions($GET->subnetId, false);

    // set params
    if ($GET->subnetId == 1) {
        $title = _('Edit user instructions');
    } else {
        $title = _('Edit IP request instructions');
    }

    // count rows
    $rowcount = substr_count($instructions, "\n");
    $rowcount++;

    // max rowcount
    if ($rowcount < 18) {
        $rowcount = 18;
    }
    ?>

    <ul class="nav nav-tabs" style="margin-bottom: 30px;">
        <li role="presentation" <?php if ($GET->subnetId == 1) {
            print "class='active'";
        } ?>><a href="<?php print create_link('administration', 'instructions', 1); ?>"><?php print _('User instructions'); ?></a></li>
        <li role="presentation" <?php if ($GET->subnetId == 2) {
            print "class='active'";
        } ?>><a href="<?php print create_link('administration', 'instructions', 2); ?>"><?php print _('IP request instructions'); ?></a></li>
    </ul>

    <!-- title -->
    <h4><?php print _($title); ?> : <a href="https://www.markdownguide.org/cheat-sheet/" target="_blank" rel="noopener noreferrer"><?php print _('Markdown Cheat Sheet'); ?></a></h4>
    <hr>


    <!-- form -->
    <form name="instructions" id="instructionsForm">

        <textarea style="width:100%;" name="instructions" id="instructions" rows="<?php print $rowcount; ?>"><?php print escape_input($instructions); ?></textarea>
        <input type="hidden" name="csrf_cookie" value="<?php print $csrf; ?>">
        <input type="hidden" name="id" value="<?php print escape_input($GET->subnetId); ?>">

        <!-- preview, submit -->
        <br>
        <div style="text-align:right;">
            <input type="button" class="btn btn-sm btn-default" id="preview" value="<?php print _('preview'); ?>">
            <input type="submit" class="btn btn-sm btn-default" value="<?php print _('Save instructions'); ?>">
        </div>
    </form>


    <!-- result holder -->
    <div class="instructionsResult"></div>

    <!-- preview holder -->
    <div class="instructionsPreview"></div>
    <?php
} else {
    $Result->show('danger', _('Invalid ID'), false);
}
