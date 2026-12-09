<?php

/**
 * Script to print racks
 ***************************/

// verify that user is logged in
$User->check_user_session();

// verify module permissions
$User->check_module_permissions('racks', User::ACCESS_R, true);

// check that rack support isenabled
if ($User->settings->enableRACK != '1') {
    $Result->warn('danger', _('RACK management disabled.'));
} else {
    // validate integer
    if (! is_numeric($GET->subnetId)) {
        header('Location: '.create_link($GET->page, 'racks'));
        $error = _('Invalid rack Id');
    }
    // init racks object
    $Racks = new phpipam_rack($Database);
    // fetch all racks
    $rack = $Racks->fetch_rack_details($GET->subnetId);
    $rack_devices = $Racks->fetch_rack_devices($GET->subnetId);
    $rack_contents = $Racks->fetch_rack_contents($GET->subnetId);
    $Racks->add_rack_start_print($rack_devices);
    $Racks->add_rack_start_print($rack_contents);

    // rack check
    if ($rack === false) {
        header('Location: '.create_link($GET->page, 'racks'));
        $error = _('Invalid rack Id');
    }

    // get custom fields
    $cfields = $Tools->fetch_custom_fields('racks');
}

// if error set print it, otherwise print rack
if (isset($error)) { ?>
    <h4><?php print _('RACK details'); ?></h4>
    <hr>

    <div class="btn-group">
        <a href='javascript:history.back()' class='btn btn-sm btn-default' style='margin-bottom:10px;'><i class='fa fa-chevron-left'></i> <?php print _('Racks'); ?></a>
    </div>
    <br>
    <?php $Result->warn('danger', $error); ?>
    <?php
} else {
    // customer
    if ($User->settings->enableCustomers == '1' && $User->get_module_permissions('customers') >= User::ACCESS_R) {
        $customer = $Tools->fetch_object('customers', 'id', $rack->customer_id);
    }
    ?>

<h4><?php print _('RACK details'); ?> (<?php print $rack->name; ?>)</h4>
<hr>

<div class="row">

    <!-- details -->
    <div class="col-xs-12 col-md-6">
        <div class="btn-group" style="margin-bottom: 20px;">
            <a href='javascript:history.back()' class='btn btn-sm btn-default' style='margin-bottom:10px;'><i class='fa fa-chevron-left'></i> <?php print _('Racks'); ?></a>
        </div>

        <!-- table -->
        <table class="ipaddress_subnet table-condensed table-auto">

        <tr>
            <th><?php print _('Name'); ?></th>
            <td><?php print $rack->name; ?></td>
        </tr>

        <tr>
            <th><?php print _('Size'); ?></th>
            <td><?php print $rack->size; ?> U</td>
        </tr>

        <tr>
            <th><?php print _('Description'); ?></th>
            <td><?php print $rack->description; ?></td>
        </tr>

        <!-- Location -->
        <?php if ($User->settings->enableLocations == '1') { ?>
        <tr>
            <th><?php print _('Location'); ?></th>
            <td>
            <?php

            // Only show nameservers if defined for subnet
            if (! empty($rack->location) && $rack->location != 0) {
                // fetch recursive nameserver details
                $location2 = $Tools->fetch_object('locations', 'id', $rack->location);
                if ($location2 !== false) {
                    print "<a href='".create_link('tools', 'locations', $rack->location)."'>$location2->name</a>";
                }
            } else {
                print "<span class='text-muted'>/</span>";
            }
            ?>
            </td>
        </tr>
        <?php } ?>

        <!-- row -->
        <tr>
            <th><?php print _('Row'); ?></th>
            <td><?php print $rack->row; ?></td>
        </tr>

        <?php if ($rack->subrack) {
            print '<tr>';
            print ' <th>'._('Subrack').'</th>';
            $parent = $Racks->find_subrack_parent($rack->id);
            if ($parent === false) {
                print ' <td>'._('Orphaned').'</td>';
            } else {
                print ' <td>'._('Inside')." <a href='".create_link('tools', 'racks', $parent->id)."'>".$parent->name.'</a></td>';
            }
            print '</tr>';
        } ?>

        <?php if ($User->settings->enableCustomers == '1' && $User->get_module_permissions('customers') >= User::ACCESS_R) { ?>
        <tr>
            <td colspan='2'><hr></td>
        </tr>
        <tr>
            <th><?php print _('Customer'); ?></th>
            <td>
                <?php
                if ($customer !== false && $User->get_module_permissions('customers') >= User::ACCESS_R) {
                    print $customer->title." <a target='_blank' href='".create_link('tools', 'customers', unescape_input($customer->title))."'><i class='fa fa-external-link'></i></a>";
                }
            ?>
                </td>
        </tr>
        <?php } ?>

        <?php
        // print custom subnet fields if any
        if (count($cfields) > 0) {
            // divider
            print "<tr><td colspan='2'><hr></td></tr>";
            // fields
            foreach ($cfields as $key => $field) {
                $rack->{$key} = str_replace("\n", '<br>', (string) $rack->{$key});
                // create links
                $rack->{$key} = $Tools->create_links($rack->{$key});
                print '<tr>';
                print ' <th>'.$Tools->print_custom_field_name($key).'</th>';
                print " <td style='vertical-align:top;align-content:left;'>".$rack->{$key}.'</td>';
                print '</tr>';
            }
            // divider
            print "<tr><td colspan='2'><hr></td></tr>";
        }

    // action button groups
    if ($User->get_module_permissions('racks') >= User::ACCESS_RW) {
        print '<tr>';
        print " <th style='vertical-align:bottom;align-content:left;'>"._('Actions').'</th>';
        print "<td class='actions'>";

        $links = [];
        // permissions
        if ($User->get_module_permissions('racks') >= User::ACCESS_RW) {
            $links[] = ['type' => 'header', 'text' => _('Manage')];
            $links[] = ['type' => 'link', 'text' => _('Edit rack'), 'href' => '', 'class' => 'editRack', 'dataparams' => " data-action='edit' data-rackid='$rack->id'", 'icon' => 'pencil'];
        }
        if ($User->get_module_permissions('racks') >= User::ACCESS_RWA) {
            $links[] = ['type' => 'link', 'text' => _('Delete rack'), 'href' => '', 'class' => 'editRack', 'dataparams' => " data-action='delete' data-rackid='$rack->id'", 'icon' => 'times'];
        }
        // print links
        print $User->print_actions($User->user->compress_actions, $links, true, true);
        print '</td>';

        print '</tr>';

        // divider
        print "<tr><td colspan='2'><hr></td></tr>";
    }

    // File attachments
    $attachment_type = 'rack';
    $attachment_object_id = $rack->id;
    include __DIR__.'/../attachments/list.php';

    // attached devices
    if ($User->get_module_permissions('devices') >= User::ACCESS_R) {
        print '<tr>';
        print ' <th>'._('Devices').'</th>';
        print " <td style='padding-bottom:20px;'>";

        // devices
        if ($rack_devices === false && $rack_contents === false) {
            print " <span class='text-muted'>"._('Rack is empty').'</span>';
        } else {
            if ($rack_devices === false) {
                $rack_devices = [];
            }
            if ($rack_contents === false) {
                $rack_contents = [];
            }

            // let's make an array where the RU position is the lookup key
            $all_contents = [];
            foreach ($rack_devices as $this_device) {
                if (! isset($all_contents[$this_device->rack_start])) {
                    $all_contents[$this_device->rack_start] = [];
                }
                $all_contents[$this_device->rack_start][] = $this_device;
            }
            foreach ($rack_contents as $this_content) {
                if (! isset($all_contents[$this_content->rack_start])) {
                    $all_contents[$this_content->rack_start] = [];
                }
                $all_contents[$this_content->rack_start][] = $this_content;
            }

            $loops = [];
            $loops[] = ($rack->topDown) ? ['values' => range(1, $rack->size), 'label' => 'Front side'] : ['values' => range($rack->size, 1), 'label' => 'Front side'];
            if ($rack->hasBack) {
                $loops[] = ($rack->topDown) ? ['values' => range($rack->size + 1, 2 * $rack->size), 'label' => 'Back side'] : ['values' => range(2 * $rack->size, $rack->size + 1), 'label' => 'Back side'];
            }

            // find contents that are in invalid positions
            $invalid = [];
            foreach (array_keys($all_contents) as $key) {
                $max = ($rack->hasBack) ? $rack->size * 2 : $rack->size;
                if ($key > $max || $key < 1) {
                    $invalid[] = $key;
                }
            }
            $loops[] = ['values' => $invalid, 'label' => 'Invalid'];

            // iterate through all rack items, front first, then back, following topDown or !topDown order
            $outputCount = 0;
            foreach ($loops as $loop) {
                $prev = false;
                foreach ($loop['values'] as $i) {
                    if (isset($all_contents[$i])) {
                        foreach ($all_contents[$i] as $cur) {
                            $error = '';
                            // detect whether device or content
                            $itemType = (property_exists($cur, 'hostname')) ? 'device' : 'content';
                            // check for collisions, overflows, invalid sizes, invalid locations, etc
                            if (property_exists($cur, 'hostname')) {
                                // if it has a hostname, then it's a device
                                $error = ($Racks->check_device_overlap($rack->id, $cur->rack_start, $cur->rack_size, $cur->rack_deep, $cur->id)) ? 'alert-danger' : $error;
                            } elseif (property_exists($cur, 'name')) {
                                // if it has a name, then it's a content
                                $error = ($Racks->check_device_overlap($rack->id, $cur->rack_start, $cur->rack_size, '0', null, $cur->id)) ? 'alert-danger' : $error;
                            }
                            $error = ($Racks->check_device_overflow($rack->id, $cur->rack_start, $cur->rack_size)) ? 'alert-danger' : $error;
                            $error = ($loop['label'] == 'Invalid') ? 'alert-danger' : $error;
                            $error = (! is_numeric($cur->rack_size)) ? 'alert-danger' : $error;
                            $error = ($cur->rack_size < 1) ? 'alert-danger' : $error;

                            if ($prev === false) {
                                if ($outputCount > 0) {
                                    print '<hr>';
                                } print _($loop['label']).':<br>';
                            }
                            if ($User->get_module_permissions('racks') >= User::ACCESS_RW) {
                                print "<a href='' class='btn btn-xs btn-default btn-danger editRackDevice' data-action='remove' rel='tooltip' data-html='true' data-placement='left' title='"._('Remove')."' data-action='remove' style='margin-bottom:2px;margin-right:5px;' data-rackid='$rack->id' data-deviceid='$cur->id' data-devicetype='{$itemType}' data-csrf='".$User->Crypto->csrf_session_token()."'><i class='fa fa-times'></i></a> ";
                            }
                            print "<span class='badge badge1 badge5 $error' style='margin-bottom:3px;margin-right:5px;'>"._('Position').": $cur->rack_start_print, "._('Size').": $cur->rack_size U</span>";
                            if (isset($cur->hostname)) {
                                print " <a href='".create_link('tools', 'devices', $cur->id)."'>$cur->hostname</a><br>";
                            } else {
                                print " $cur->name<br>";
                            }
                            $prev = $cur;
                            $outputCount += 1;
                        }
                        unset($all_contents[$i]);
                    }
                }
            }

            /*
             * keeping this code here on purpose for comparison in case issues pop up in the next week 2025-03-23
                        reset($rack_devices);
                        reset($rack_contents);
                        $prev = false;
                        $is_back =  false;
                        $error = "";
                        do {
                        if (!($cd = current($rack_devices))) {
                            $cur = current($rack_contents);
                            next($rack_contents);
                            $ctype = 'content';
                        } elseif (!($cc = current($rack_contents))) {
                            $cur = current($rack_devices);
                            next($rack_devices);
                            $ctype = 'device';
                        } else {
                            if ($cd->rack_start < $cc->rack_start) {
                                $cur = $cd;
                                $ctype = 'device';
                                next($rack_devices);
                            } else {
                                $cur = $cc;
                                next($rack_contents);
                                $ctype = 'content';
                            }
                        }
                        if ($cur === false) break; # done here

                        // validate diff
                        if ($prev!==false) {
                            $error = $cur->rack_start < ((int) $prev->rack_start + (int) $prev->rack_size) ? "alert-danger" : "";
                        }

                        // first
                        if($prev===false && $rack->hasBack!="0") {
                            print _("Front side").":<hr>";
                        }

                        // first in back
                        if ($rack->hasBack!="0" && $cur->rack_start>$rack->size && !$is_back) {
                            print "<br>"._("Back side").":<hr>";
                            $is_back = true;
                        }

                        if($User->get_module_permissions ("racks")>=User::ACCESS_RW) {
                            print "<a href='' class='btn btn-xs btn-default btn-danger editRackDevice' data-action='remove' rel='tooltip' data-html='true' data-placement='left' title='"._("Remove")."' data-action='remove' style='margin-bottom:2px;margin-right:5px;' data-rackid='$rack->id' data-deviceid='$cur->id' data-devicetype='$ctype' data-csrf='".$User->Crypto->csrf_session_token()."'><i class='fa fa-times'></i></a> ";
                        }
                        print "<span class='badge badge1 badge5 $error' style='margin-bottom:3px;margin-right:5px;'>"._("Position").": $cur->rack_start_print, "._("Size").": $cur->rack_size U</span>";
                        if ($ctype == 'device') {
                            print " <a href='".create_link("tools", "devices", $cur->id)."'>$cur->hostname</a><br>";
                        } else {
                            print " $cur->name<br>";
                        }

                        # next
                        $prev = $cur;
                        } while ($cur);
            */
        }
        // add / remove device from rack
        if ($User->get_module_permissions('racks') >= User::ACCESS_RW) {
            print '<hr>';
            print " <a href='' class='btn btn-xs btn-default btn-success editRackDevice' data-action='add' data-rackid='$rack->id' data-deviceid='0' data-devicetype='device'><i class='fa fa-plus'></i></a> "._('Add device');
            print '<br>';
            print " <a href='' class='btn btn-xs btn-default btn-success editRackDevice' data-action='add' data-rackid='$rack->id' data-deviceid='0' data-devicetype='content'><i class='fa fa-plus'></i></a> "._('Add custom equipment');
            print '<br>';
            print " <a href='' class='btn btn-xs btn-default btn-success editRackDevice' data-action='add' data-rackid='$rack->id' data-deviceid='0' data-devicetype='subrack'><i class='fa fa-plus'></i></a> "._('Add subrack');
        }
        print '</td>';
        print '</tr>';
    }
    ?>

        <?php if ($User->settings->enableLocations == 1 && ! is_blank($rack->location) && $rack->location != 0) { ?>
        <tr><td colspan='2' style="padding-top:50px !important;"><hr></td></tr>
        <tr>
            <td colspan="2">
                <?php
            if ($User->settings->rackImageFormat == 'svg') {
                print '<object data="'.$Tools->create_rack_link($rack->id, null, false).'" style="width:auto;height:auto;"></object>';
            } else {
                print '<img src="'.$Tools->create_rack_link($rack->id, null, false).'" style="width:200px;">';
            }
            if ($rack->hasBack != '0') {
                if ($User->settings->rackImageFormat == 'svg') {
                    print '<object data="'.$Tools->create_rack_link($rack->id, null, true).'" style="width:auto;height:auto;margin-left:5px;"></object>';
                } else {
                    print '<img src="'.$Tools->create_rack_link($rack->id, null, true).'" style="width:200px;margin-left:5px;">';
                }
            }
            ?>
            </td>
        </tr>
        <?php } ?>

        </table>
    </div>

    <!-- location -->
    <?php if ($User->settings->enableLocations == 1 && ! is_blank($rack->location) && $rack->location != 0) {  ?>
    <div class="col-xs-12 col-md-6">

        <div>
        <h4><?php print _('Location'); ?></h4><hr>
            <?php
            // fake data
            unset($location);
        $location_index = $rack->location;
        $resize = false;
        $height = '500px;';

        include __DIR__.'/../locations/single-location-map.php';
        ?>
        </div>
    </div>
    <?php } ?>

    <!-- image -->
    <?php if (! ($User->settings->enableLocations == 1 && ! is_blank($rack->location) && $rack->location != 0)) { ?>
    <div class="col-xs-12 col-md-6">
        <?php
        if ($rack->hasBack == 1) {
            if ($User->settings->rackImageFormat == 'svg') {
                print '<object data="'.$Tools->create_rack_link($rack->id, null, true).'" style="width:auto;height:auto;margin-left:5px;float:right;"></object>';
            } else {
                print '<img src="'.$Tools->create_rack_link($rack->id, null, true).'" style="width:200px;margin-left:5px;float:right;">';
            }
        }
        if ($User->settings->rackImageFormat == 'svg') {
            print '<object data="'.$Tools->create_rack_link($rack->id, null, false).'" style="width:auto;height:auto;float:right;"></object>';
        } else {
            print '<img src="'.$Tools->create_rack_link($rack->id, null, false).'" style="width:200px;float:right;">';
        }
        ?>
    </div>
    <?php } ?>

</div>


<?php } ?>
