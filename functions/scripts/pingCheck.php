<?php

/**
 * This script does the following:
 *      - fetches all subnets that are marked for scanning for host addresses
 *      - For each subnet it fetches all configured IP addresses
 *      - If address is available it will update lastAvailable time in database
 *      - If change happened it will mail change to all admins, that have it enabled in their config
 *
 *  Scan type be used as defined under administration:
 *      - ping
 *      - pear ping
 *      - fping
 *
 *
 *  Fping is new since version 1.2, it will work faster because it has built-in threading
 *  so we are only forking separate subnets
 *
 *
 *  Script must be run from cron, here is a crontab example for 15 minutes scanning:
 *      *\/15 * * * *  /usr/local/bin/php /<sitepath>/functions/scripts/pingCheck.php > /dev/null 2>&1
 *
 *
 *  In case of problems set $scan_debugging to true
 *
 *  Statuses:
 *      0 = online
 *      2 = offline
 */

// include required scripts
require_once __DIR__.'/../functions.php';
require_once __DIR__.'/../classes/class.Thread.php';

$scan_debugging = false;

// initialize objects
$Database = new Database_PDO;
$Subnets = new Subnets($Database);
$Addresses = new Addresses($Database);
$Tools = new Tools($Database);
$Admin = new Admin($Database, false);
$Scan = new Scan($Database);
$DNS = new DNS($Database);
$Result = new Result;

// Set Scan flags
$Scan->ping_set_exit(true);
$Scan->set_debugging($scan_debugging);

// fetch agent
$agent = $Tools->fetch_object('scanAgents', 'id', 1);
// change scan type?
if (@$config['ping_check_method']) {
    $Scan->reset_scan_method($config['ping_check_method']);
}

// Check if scanning has been disabled
if ($Scan->icmp_type == 'none') {
    $Result->show('danger', _('Scanning disabled').' (scanPingType=None)', true, true);
}

// set ping statuses
$statuses = explode(';', (string) $Scan->settings->pingStatus);
$statuses[0] = (int) ($statuses[0] ?? 0);
$statuses[1] = (int) ($statuses[1] ?? 0);

if ($statuses[0] <= 0 || $statuses[1] <= 0 || $statuses[0] >= $statuses[1]) {
    exit("pingCheck-Fatal-Error: Invalid Administration->Settings->Ping status intervals\n");
}

// set mail override flag
if (! isset($config['ping_check_send_mail'])) {
    $config['ping_check_send_mail'] = true;
}

// response for mailing
$address_change = [];          // Array with differences, can be used to email to admins
$update_lastseen = 0;

// set now for whole script
$now = time();
$nowdate = date('Y-m-d H:i:s', $now);

// script can only be run from cli
if (PHP_SAPI != 'cli') {
    exit("pingCheck-Fatal-Error: This script can only be run from cli!\n");
}

// test to see if threading is available
if (! PingThread::available($errmsg)) {
    exit("pingCheck-Fatal-Error: Threading is required for scanning subnets - Error: $errmsg\n");
}

// verify fping / ping path
if ($Scan->icmp_type == 'fping' && ! file_exists($Scan->settings->scanFPingPath)) {
    exit("pingCheck-Fatal-Error: Invalid fping path!\n");
}

if (! file_exists($Scan->settings->scanPingPath)) {
    exit("pingCheck-Fatal-Error: Invalid ping path!\n");
}

// verify date.timezone
if ((string) ini_get('date.timezone') === '') {
    print 'pingCheck-Warning: date.timezone is not set in '.php_ini_loaded_file()."\n";
    print "pingCheck-Warning: Online/Offline calculations may be unreliable due to incorrect local time.\n\n";
}

// first fetch all subnets to be scanned
$scan_subnets = $Subnets->fetch_all_subnets_for_pingCheck(1);
if (empty($scan_subnets)) {
    exit("pingCheck: No subnets are marked for checking status updates\n");
}

if ($scan_debugging) {
    print_r($scan_subnets);
}

$subnets = [];
// fetch all addresses that need to be checked
foreach ($scan_subnets as $s) {
    // set array for fping
    if ($Scan->icmp_type == 'fping') {
        $subnets[] = [
            'id' => $s->id,
            'cidr' => $Subnets->transform_to_dotted($s->subnet).'/'.$s->mask,
            'nsid' => $s->nameserverId,
            'resolveDNS' => $s->resolveDNS,
        ];
    }

    $subnet_addresses = $Addresses->fetch_subnet_addresses($s->id) ?: [];

    foreach ($subnet_addresses as $a) {
        // ignore excludePing
        if ($a->excludePing != 1) {
            // create different array for fping
            if ($Scan->icmp_type == 'fping') {
                $addresses2[$s->id][$a->id] = [
                    'id' => $a->id,
                    'ip_addr' => $a->ip_addr,
                    'description' => $a->description,
                    'hostname' => $a->hostname,
                    'subnetId' => $a->subnetId,
                    'lastSeenOld' => $a->lastSeen,
                    'lastSeen' => $a->lastSeen,
                    'state' => $a->state,
                    'resolveDNS' => $s->resolveDNS,
                    'nsid' => $s->nameserverId,
                ];
                $addresses[$s->id][$a->id] = $a->ip_addr;
            } else {
                $addresses[] = [
                    'id' => $a->id,
                    'ip_addr' => $a->ip_addr,
                    'description' => $a->description,
                    'hostname' => $a->hostname,
                    'subnetId' => $a->subnetId,
                    'lastSeenOld' => $a->lastSeen,
                    'lastSeen' => $a->lastSeen,
                    'state' => $a->state,
                    'resolveDNS' => $s->resolveDNS,
                    'nsid' => $s->nameserverId,
                ];
            }
        }
    }

    // save update time, the fping scan only stamps the subnets it really scanned, below
    if ($Scan->icmp_type != 'fping') {
        $Scan->update_subnet_scantime($s->id, $nowdate);
    }
}

// if none die
if (empty($addresses)) {
    exit("pingCheck: No addresses to check\n");
}

if ($scan_debugging) {
    print "pingCheck: Using $Scan->icmp_type\n--------------------\n\n";
    print_r($addresses);
}

/* scan */
print 'pingCheck: Scanning with Timezone: "'.ini_get('date.timezone').'" from: "'.php_ini_loaded_file()."\"\n";
print 'pingCheck: Alive hosts will be updated with last_seen: '.$nowdate."\n";
print "pingCheck: Administration->Settings->Ping status intervals\n";
print 'pingCheck:   warning: last_seen more than '.(int) $statuses[0].' seconds ago ('.date('Y-m-d H:i:s', $now - (int) $statuses[0]).")\n";
print 'pingCheck:   offline: last_seen more than '.(int) $statuses[1].' seconds ago ('.date('Y-m-d H:i:s', $now - (int) $statuses[1]).")\n";
print 'pingCheck: Scan method: '.$Scan->icmp_type."\n\n";

$z = 0;         // addresses array index

if ($Scan->icmp_type == 'fping') {
    print 'pingCheck: Scan start, '.count($subnets)." subnets\n";

    $Database->resetConn(); // Close database, forked processes inherit and close file handles on exit.

    // different scan for fping
    while ($z < count($subnets)) {
        $threads = [];
        try {
            // run per MAX_THREADS
            for ($i = 0; $i < $Scan->settings->scanMaxThreads; $i++) {
                if (isset($subnets[$z])) {
                    $thread = new PingThread('fping_subnet');
                    $thread->start_fping($subnets[$z]['cidr']);
                    $threads[$z++] = $thread;
                }
            }
        } catch (Exception $e) {
            // We failed to spawn a scanning process.
            print 'pingCheck-Warning: Failed to start scanning pool, spawned '.count($threads).' of '.$Scan->settings->scanMaxThreads."\n";
        }

        if ($threads === []) {
            exit("pingCheck-Fatal-Error: Unable to spawn scanning pool\n");
        }

        // wait for all the threads to finish
        foreach ($threads as $index => $thread) {
            $response = $thread->ipc_recv_data();
            $thread->getExitCode();

            // Scan process died before reporting anything, do not change the state of
            // any host in this subnet
            if (! is_array($response) || ! isset($response['results']) || ! is_array($response['results'])) {
                print 'pingCheck-Warning: fping scan for subnet '.$subnets[$index]['cidr'].' returned no result'."\n";

                continue;
            }

            // fping exit status: 0 = all hosts reachable, 1 = some hosts were
            // unreachable. Only these two mean the subnet was actually scanned.
            // Everything else (invalid arguments, system call failure, usage error,
            // missing or non-executable binary) means we learned nothing about the
            // hosts, so their state must not be changed.
            $retcode = (int) ($response['retval'] ?? -1);
            if ($retcode !== 0 && $retcode !== 1) {
                print 'pingCheck-Warning: fping terminated with return code '.$retcode.' for subnet '.$subnets[$index]['cidr']."\n";

                continue;
            }

            // A usable exit code is not enough on its own, fping must also have reported on
            // the hosts. Not a single host report means we cannot tell a subnet where every
            // host is unreachable from one that was never probed at all (bad arguments, name
            // resolution failure, an output format we do not parse), so nothing is known
            // about its hosts and their state must not be changed.
            $lines = (int) ($response['lines'] ?? 0);
            if ($lines < 1) {
                print 'pingCheck-Warning: fping reported no hosts for subnet '.$subnets[$index]['cidr']."\n";

                continue;
            }

            // Empty result with a normal exit code means the subnet was scanned and no
            // host answered, so those hosts are gone.
            $subnets[$index]['result'] = $response['results'];
        }

        unset($threads);
    }

    $Database->connect();

    // Only the subnets whose fping run produced a usable result were actually scanned
    foreach ($subnets as $s) {
        if (isset($s['result'])) {
            $Scan->update_subnet_scantime($s['id'], $nowdate);
        }
    }

    // now we must remove all non-existing hosts
    foreach ($subnets as $sk => $s) {
        // Only a subnet with a usable fping result can change host state, an empty
        // result with a normal exit code means "scanned, nobody answered".
        if (isset($s['result']) && is_array($s['result']) && is_array($addresses[$s['id']] ?? null)) {
            // loop addresses
            foreach ($addresses[$s['id']] as $ak => $a) {
                // offline host
                if (! in_array($Subnets->transform_to_dotted($a), $subnets[$sk]['result'])) {
                    // new change = null
                    $addresses2[$s['id']][$ak]['lastSeenNew'] = null;
                    // save to out array
                    $address_change[] = $addresses2[$s['id']][$ak];
                } else {
                    // online host
                    // new change = now
                    $addresses2[$s['id']][$ak]['lastSeenNew'] = $nowdate;
                    // save to out array
                    $address_change[] = $addresses2[$s['id']][$ak];
                    // update status
                    if ($Scan->ping_update_lastseen($addresses2[$s['id']][$ak]['id'], $nowdate)) {
                        $update_lastseen++;
                    }
                }

                // resolve hostnames
                if ($subnets[$sk]['resolveDNS'] == '1') {
                    $old_hostname_save = $addresses2[$s['id']][$ak]['hostname'];    // save old hostname to detect change
                    $old_hostname = $config['resolve_emptyonly'] === false ? false : $addresses2[$s['id']][$ak]['hostname'];
                    $hostname = $DNS->resolve_address($Subnets->transform_to_dotted($addresses2[$s['id']][$ak]['ip_addr']), $old_hostname, true, $subnets[$sk]['nsid']);
                    if ($hostname['class'] == 'resolved') {
                        if ($hostname['name'] != $old_hostname_save) {
                            $Addresses->update_address_hostname($Subnets->transform_to_dotted($addresses2[$s['id']][$ak]['ip_addr']), $addresses2[$s['id']][$ak]['id'], $hostname['name']);
                        }
                    }
                }
            }
        }
    }
} else {
    // ping, pear
    print 'pingCheck: Scan start, '.count($addresses)." IPs\n";

    $Database->resetConn(); // Close database, forked processes inherit and close file handles on exit.

    while ($z < count($addresses)) {
        $threads = [];

        try {
            // run per MAX_THREADS
            for ($i = 0; $i < $Scan->settings->scanMaxThreads; $i++) {
                if (isset($addresses[$z])) {
                    $thread = new PingThread('ping_address');
                    $thread->start($Subnets->transform_to_dotted($addresses[$z]['ip_addr']));
                    $threads[$z++] = $thread;
                }
            }
        } catch (Exception $e) {
            // We failed to spawn a scanning process.
            print 'pingCheck-Warning: Failed to start scanning pool, spawned '.count($threads).' of '.$Scan->settings->scanMaxThreads."\n";
        }

        if ($threads === []) {
            exit("pingCheck-Fatal-Error: Unable to spawn scanning pool\n");
        }

        // wait for all the threads to finish
        foreach ($threads as $index => $thread) {
            $code = $thread->getExitCode();

            if ($code === 0) {
                // online -- set new available time
                $addresses[$index]['lastSeenNew'] = $nowdate;
                $address_change[$index] = $addresses[$index];
            } else {
                // offline -- set to offline
                $addresses[$index]['lastSeenNew'] = null;
                $address_change[$index] = $addresses[$index];
            }

            // save exit code for host
            $addresses[$index]['newStatus'] = ($code === 0) ? 0 : 1;
        }

        unset($threads);
    }

    $Database->connect();

    // update all active statuses
    foreach ($addresses as $a) {
        if ($a['newStatus'] == 0) {
            if ($Scan->ping_update_lastseen($a['id'], $nowdate)) {
                $update_lastseen++;
            }
        }

        // resolve hostnames
        if ($a['resolveDNS'] == '1') {
            $old_hostname_save = $a['hostname'];    // save old hostname to detect change
            $old_hostname = $config['resolve_emptyonly'] === false ? false : $a['hostname'];
            $hostname = $DNS->resolve_address($Subnets->transform_to_dotted($a['ip_addr']), $old_hostname, true, $a['nsid']);
            if ($hostname['class'] == 'resolved') {
                if ($hostname['name'] != $old_hostname_save) {
                    $Addresses->update_address_hostname($Subnets->transform_to_dotted($a['ip_addr']), $a['id'], $hostname['name']);
                }
            }
        }
    }
}

/**
 * Now check for diffs - if time change between lastSeenOld and lastSeen > statuses[1]
 */

// loop
foreach ($address_change as $k => $change) {
    // null old - set to epoch time
    if (strtotime((string) $change['lastSeenOld']) === false) {
        $change['lastSeenOld'] = date('Y-m-d H:i:s', 0);
    }

    // set general diffs
    $deviceDiff = $now - strtotime((string) $change['lastSeenOld']);         // now - device last seen
    $agentDiff = $now - strtotime((string) $agent->last_access);            // now - last agent check

    // if now online and old offline send mail
    if ($change['lastSeenNew'] != null && $deviceDiff >= (int) $statuses[1]) {
        $address_change[$k]['oldStatus'] = 2;
        $address_change[$k]['newStatus'] = 0;
        // update tag if not already online
        // tags have different indexes than script exit code is - 1=offline, 2=online
        if ($address_change[$k]['state'] != 2 && $Scan->settings->updateTags == 1 && $Subnets->address_types[$address_change[$k]['state']]['updateTag'] == 1) {
            $Scan->update_address_tag($address_change[$k]['id'], 2, $address_change[$k]['state'], $change['lastSeenOld']);
        }
    } elseif ($change['lastSeenNew'] == null && $deviceDiff >= (int) $statuses[1]) {
        // now offline, and diff > offline period, do checks
        // if not already reported
        if ($deviceDiff <= ((int) $statuses[1] + $agentDiff)) {
            $address_change[$k]['oldStatus'] = 0;
            $address_change[$k]['newStatus'] = 2;
            // update tag if not already offline
            // tags have different indexes than script exit code is - 1=offline, 2=online
            if ($address_change[$k]['state'] != 1 && $Scan->settings->updateTags == 1 && $Subnets->address_types[$address_change[$k]['state']]['updateTag'] == 1) {
                $Scan->update_address_tag($address_change[$k]['id'], 1, $address_change[$k]['state'], $change['lastSeenOld']);
            }
        } else {
            // already reported, check tag
            if ($address_change[$k]['state'] != 1 && $Scan->settings->updateTags == 1 && $Subnets->address_types[$address_change[$k]['state']]['updateTag'] == 1) {
                $Scan->update_address_tag($address_change[$k]['id'], 1, $address_change[$k]['state'], $change['lastSeenOld']);
            }

            // remove from change array
            unset($address_change[$k]);
        }
    } else {
        // remove
        // check tag
        if ($change['lastSeenNew'] != null) {
            // update tag if not already online
            // tags have different indexes than script exit code is - 1=offline, 2=online
            if ($address_change[$k]['state'] != 2 && $Scan->settings->updateTags == 1 && $Subnets->address_types[$address_change[$k]['state']]['updateTag'] == 1) {
                $Scan->update_address_tag($address_change[$k]['id'], 2, $address_change[$k]['state'], $change['lastSeenOld']);
            }
        } else {
            // update tag if not already offline
            // tags have different indexes than script exit code is - 1=offline, 2=online
            if ($address_change[$k]['state'] != 1 && $Scan->settings->updateTags == 1 && $Subnets->address_types[$address_change[$k]['state']]['updateTag'] == 1) {
                $Scan->update_address_tag($address_change[$k]['id'], 1, $address_change[$k]['state'], $change['lastSeenOld']);
            }
        }

        unset($address_change[$k]);
    }
}

// update scan time
$Scan->ping_update_scanagent_checktime(1, $nowdate);
print 'pingCheck: Scan complete: '.count($address_change).' state updates, '.$update_lastseen." last_seen updates\n";

// print change
if ($scan_debugging) {
    print "\n";
    print "pingCheck: Address changes:\n----------\n";
    print_r($address_change);
}

// all done, mail diff?
if ($address_change !== [] && $config['ping_check_send_mail']) {
    // check for recipients
    foreach ($Tools->fetch_multiple_objects('users', 'role', 'Administrator') as $admin) {
        if ($admin->mailNotify == 'Yes') {
            $recepients[] = ['name' => $admin->real_name, 'email' => $admin->email];
        }
    }

    // none?
    if (! isset($recepients)) {
        exit();
    }

    // fake user object, needed for create_link
    $User = new FakeUser($Scan->settings->prettyLinks);

    // try to send
    try {
        // fetch mailer settings
        $mail_settings = $Tools->fetch_object('settingsMail', 'id', 1);
        // initialize mailer
        $phpipam_mail = new phpipam_mail($Scan->settings, $mail_settings);

        // set subject
        $subject = 'phpIPAM IP state change '.$nowdate;

        // html
        $content[] = "<p style='margin-left:10px;'>$Subnets->mail_font_style <font style='font-size:16px;size:16px;'>phpIPAM host changes</font></font></p><br>";

        $content[] = "<table style='margin-left:10px;margin-top:5px;width:auto;padding:0px;border-collapse:collapse;border:1px solid #ccc;'>";
        $content[] = '<tr>';
        $content[] = "  <th style='padding:3px 8px;border:1px solid #ccc;border-bottom:2px solid gray;white-space:nowrap;'>$Subnets->mail_font_style IP</font></th>";
        $content[] = "  <th style='padding:3px 8px;border:1px solid #ccc;border-bottom:2px solid gray;'>$Subnets->mail_font_style Description</font></th>";
        $content[] = "  <th style='padding:3px 8px;border:1px solid #ccc;border-bottom:2px solid gray;'>$Subnets->mail_font_style Hostname</font></th>";
        $content[] = "  <th style='padding:3px 8px;border:1px solid #ccc;border-bottom:2px solid gray;'>$Subnets->mail_font_style Subnet</font></th>";
        $content[] = "  <th style='padding:3px 8px;border:1px solid #ccc;border-bottom:2px solid gray;'>$Subnets->mail_font_style Last seen</font></th>";
        $content[] = "  <th style='padding:3px 8px;border:1px solid #ccc;border-bottom:2px solid gray;'>$Subnets->mail_font_style Status</font></th>";
        $content[] = '</tr>';

        // plain
        $content_plain[] = "phpIPAM host changes \r\n------------------------------";

        // Changes
        foreach ($address_change as $change) {
            // reformat statuses
            if ($change['oldStatus'] == 0) {
                $oldStatus = "<font style='color:#04B486'>Online</font>";
                $newStatus = "<font style='color:#DF0101'>Offline</font>";
            } else {
                $oldStatus = "<font style='color:#DF0101'>Offline</font>";
                $newStatus = "<font style='color:#04B486'>Online</font>";
            }

            // set subnet
            $subnet = $Subnets->fetch_subnet(null, $change['subnetId']);

            // subnet may have been removed while the check was running
            if (! is_object($subnet)) {
                continue;
            }

            // ago
            if (is_null($change['lastSeen']) || $change['lastSeen'] == '1970-01-01 00:00:01' || $change['lastSeen'] == '0000-00-00 00:00:00') {
                $ago = 'never';
            } else {
                $timeDiff = $now - strtotime($change['lastSeen']);

                // reformat
                $lastSeen = date('m/d H:i', strtotime($change['lastSeen']));
                $ago = $lastSeen.' ('.$Tools->sec2hms($timeDiff).' ago)';
            }

            // desc
            $change['description'] = ! is_blank($change['description']) ? "$Subnets->mail_font_style $change[description]</font>" : "$Subnets->mail_font_style / </font>";
            // subnet desc
            $subnet->description = ! is_blank($subnet->description) ? "$Subnets->mail_font_style $subnet->description</font>" : "$Subnets->mail_font_style / </font>";

            // content
            $content[] = '<tr>';
            $content[] = "  <td style='padding:3px 8px;border:1px solid #ccc;'><a href='".rtrim(str_replace((string) BASE, '', (string) $Scan->settings->siteURL), '/').''.create_link('subnets', $subnet->sectionId, $subnet->id)."'>$Subnets->mail_font_style_href ".$Subnets->transform_to_dotted($change['ip_addr']).'</font></a></td>';
            $content[] = "  <td style='padding:3px 8px;border:1px solid #ccc;'>$Subnets->mail_font_style $change[description]</font></td>";
            $content[] = "  <td style='padding:3px 8px;border:1px solid #ccc;'>$Subnets->mail_font_style_href $change[hostname]</font></td>";
            $content[] = "  <td style='padding:3px 8px;border:1px solid #ccc;'><a href='".rtrim(str_replace((string) BASE, '', (string) $Scan->settings->siteURL), '/').''.create_link('subnets', $subnet->sectionId, $subnet->id)."'>$Subnets->mail_font_style_href ".$Subnets->transform_to_dotted($subnet->subnet).'/'.$subnet->mask.'</font></a>'.$subnet->description.'</td>';
            $content[] = "  <td style='padding:3px 8px;border:1px solid #ccc;'>$Subnets->mail_font_style $ago</td>";
            $content[] = "  <td style='padding:3px 8px;border:1px solid #ccc;'>$Subnets->mail_font_style $oldStatus > $newStatus</td>";
            $content[] = '</tr>';

            // plain content
            $content_plain[] = "\t * ".$Subnets->transform_to_dotted($change['ip_addr']).' ('.$Subnets->transform_to_dotted($subnet->subnet).'/'.$subnet->mask.")\r\n \t  ".strip_tags($oldStatus).' => '.strip_tags($newStatus);
        }

        $content[] = '</table>';

        // set content
        $content = $phpipam_mail->generate_message(implode("\r\n", $content));
        $content_plain = implode("\r\n", $content_plain);

        $phpipam_mail->Php_mailer->setFrom($mail_settings->mAdminMail, $mail_settings->mAdminName);
        // add all admins to CC
        foreach ($recepients as $admin) {
            $phpipam_mail->Php_mailer->addAddress(addslashes((string) $admin['email']), addslashes((string) $admin['name']));
        }

        $phpipam_mail->Php_mailer->Subject = $subject;
        $phpipam_mail->Php_mailer->msgHTML($content);
        $phpipam_mail->Php_mailer->AltBody = $content_plain;
        // send
        $phpipam_mail->Php_mailer->send();
    } catch (PHPMailer\PHPMailer\Exception $e) {
        $Result->show_cli('Mailer Error: '.$e->errorMessage(), true);
    } catch (Exception $e) {
        $Result->show_cli('Mailer Error: '.$e->getMessage(), true);
    }
}
