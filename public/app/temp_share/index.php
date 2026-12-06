<?php
// verify php build
require __DIR__.'/../../../functions/checks/check_php_build.php';     // check for support for PHP modules and database connection
// fetch settings
$settings = $Tools->get_settings();
?>

<!DOCTYPE HTML>
<html lang="en">

<head>
    <base href="<?php print $url.BASE; ?>">

    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <meta http-equiv="Cache-Control" content="no-cache, must-revalidate">

    <meta name="Description" content="">
    <meta name="title" content="<?php print $settings->siteTitle; ?>">
    <meta name="robots" content="noindex, nofollow">
    <meta http-equiv="X-UA-Compatible" content="IE=9" >

    <meta name="viewport" content="width=device-width, initial-scale=0.7, maximum-scale=1, user-scalable=no">

    <!-- chrome frame support -->
    <meta http-equiv="X-UA-Compatible" content="chrome=1">

    <!-- title -->
    <title><?php print $settings->siteTitle; ?></title>

    <!-- css -->
    <link rel="stylesheet" type="text/css" href="css/bootstrap/bootstrap.min.css?v=<?php print SCRIPT_PREFIX; ?>">
    <link rel="stylesheet" type="text/css" href="css/bootstrap/bootstrap-custom.css?v=<?php print SCRIPT_PREFIX; ?>">
    <link rel="stylesheet" type="text/css" href="css/font-awesome/font-awesome.min.css?v=<?php print SCRIPT_PREFIX; ?>">
    <link rel="shortcut icon" href="css/images/favicon.png">
    <?php
    // no application session on a share link, so fall back to the site theme
    $ui_theme = $User->user->ui_theme ?? $User->settings->theme;
if ($ui_theme != 'white') {
    print '<link rel="stylesheet" type="text/css" href="css/bootstrap/bootstrap-custom-'.$ui_theme.'.css?v='.SCRIPT_PREFIX.'">';
}
?>

    <!-- js -->
    <script src="js/jquery-3.7.1.min.js?v=<?php print SCRIPT_PREFIX; ?>"></script>
    <script src="js/bootstrap.min.js?v=<?php print SCRIPT_PREFIX; ?>"></script>
    <script src="js/bootstrap.custom.js?v=<?php print SCRIPT_PREFIX; ?>"></script>
    <script>
    $(document).ready(function(){
         if ($("[rel=tooltip]").length) { $("[rel=tooltip]").tooltip(); }
    });
    </script>
    <!--[if lt IE 9]>
    <script src="js/dieIE.js"></script>
    <![endif]-->
</head>

<!-- body -->
<body>

<!-- wrapper -->
<div class="wrapper">

<!-- loader -->
<div class="loading"><?php print _('Loading'); ?>...<br><i class="fa fa-spinner fa-spin"></i></div>

<!-- header -->
<div class="row" id="header">
    <div class="col-xs-12">
        <div class="hero-unit" style="padding:20px;margin-bottom:10px;">
            <a href="<?php print create_link($GET->page, $GET->section); ?>"><?php print $settings->siteTitle; ?></a>
            <p class="muted"><?php print _('Temporary share'); ?></p>
        </div>
    </div>
</div>

<!-- page sections / menu -->
<div class="content" class="text-right">
<div id="sections_overlay">
    <div class="navbar" id="menu">
    <nav class="navbar navbar-default" id="menu-navbar" role="navigation">
    <div class="collapse navbar-collapse" id="menu-collapse">
        <ul class="nav navbar-nav sections pull-right">
            <li><a href="<?php print create_link('login'); ?>"><i class='fa fa-user'></i> <?php print _('Login'); ?></a></li>
        </ul>
    </div>
    </nav>
    </div>
</div>
</div>

<?php
// decode objects
$temp_objects = db_json_decode($settings->tempAccess);
// check
$temp_objects = ! is_null($temp_objects) ? (array) $temp_objects : [];
// set width
$max_width = (($temp_objects[$GET->section]->type ?? '') == 'ipaddresses' || isset($GET->subnetId)) ? 'max-width:700px' : '';
?>

<!-- content -->
<div class="content_overlay">
<div class="container" id="mainContainer" style="margin-top: 15px; <?php print $max_width; ?>">

    <?php
    // disabled
    if ($settings->tempShare != 1) {
        $Result->warn('danger', _('Temporary sharing disabled'));
    }
    // none
    elseif (! is_array($temp_objects)) {
        $Log->write(_('Temporary share access'), $GET->section, 2);
        $Result->warn('danger', _('Invalid share key')."! <a href='".create_link('login')."' class='btn btn-sm btn-default'>Login</a>");
    }
    // try to fetch object
    elseif (! array_key_exists((string) $GET->section, $temp_objects)) {
        $Log->write(_('Temporary share access'), $GET->section, 2);
        $Result->warn('danger', _('Invalid share key')."! <a href='".create_link('login')."' class='btn btn-sm btn-default'>Login</a>");
    }
    // ok, include script
    else {
        // check if expired
        if (time() > $temp_objects[$GET->section]->validity) {
            $Log->write(_('Temporary share access'), $GET->section, 2);
            $Result->warn('danger', _('Share expired').'!');
        } else {
            // log
            $Log->write(_('Temporary share access'), $GET->section, 0);

            if ($temp_objects[$GET->section]->type == 'subnets') {
                // address?
                if (isset($GET->subnetId)) {
                    $address = $Addresses->fetch_address(null, $GET->subnetId);
                    if (! is_object($address) || $address->subnetId != $temp_objects[$GET->section]->id) {
                        $Result->die('danger', _('Invalid ID'));
                    }
                    unset($address);

                    include __DIR__.'/address.php';
                } else {
                    include __DIR__.'/subnet.php';
                }
            } else {
                // set object
                $object = $temp_objects[$GET->section];

                // fetch address
                $address = (array) $Addresses->fetch_address(null, $object->id);
                // fetch subnet
                $subnet = (array) $Subnets->fetch_subnet(null, $address['subnetId']);

                include __DIR__.'/address.php';
            }
        }

        // write validity
        print '<hr>';
        $Result->warn('info', '<strong>Notification</strong><hr>'._('Share expires on ').date('Y-m-d H:i:s', $temp_objects[$GET->section]->validity));
    }
?>

</div>
</div>

<!-- Base for IE -->
<div class="iebase hidden"><?php print BASE; ?></div>

<!-- pusher -->
<div class="pusher"></div>

<!-- end wrapper -->
</div>

<!-- weather prettyLinks are user, for JS! -->
<div id="prettyLinks" style="display:none"><?php print $settings->prettyLinks; ?></div>

<!-- Page footer -->
<div class="footer"><?php require __DIR__.'/../footer.php'; ?></div>

<!-- end body -->
</body>
</html>
