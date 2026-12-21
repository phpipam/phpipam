<?php

/**
 *  Generate XLS file for Subnets
 ************************************/

// include required scripts
require_once __DIR__.'/../../../../functions/functions.php';
require_once __DIR__.'/../../../../functions/PEAR/Spreadsheet/Excel/Writer.php';

// Don't corrupt output with php errors!
disable_php_errors();

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database);
$Tools = new Tools($Database);
$Subnets = new Subnets($Database);
$Sections = new Sections($Database);

// verify that user is logged in
$User->check_user_session();
// admin check
$User->is_admin();

// validate csrf cookie
if ($User->Crypto->csrf_validate($GET->csrf) === false) {
    $content = _('Invalid CSRF cookie');

    header('Cache-Control: private');
    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="'.'error_message.txt'.'"');
    header('Content-Length: '.strlen($content));

    print $content;
    exit();
}

// Won't check per subnet/section rights since this is an admin section, where the admin user has full access

// fetch all sections
$all_sections = $Sections->fetch_all_sections();

// Lets do some reordering to show slaves!
if ($all_sections !== false) {
    foreach ($all_sections as $s) {
        if ($s->masterSection == '0') {
            // it is master
            $s->class = 'master';
            $sectionssorted[] = $s;
            // check for slaves
            foreach ($all_sections as $ss) {
                if ($ss->masterSection == $s->id) {
                    $ss->class = 'slave';
                    $sectionssorted[] = $ss;
                }
            }
        }
    }

    // set new array
    $sections_sorted = @$sectionssorted;
}

// get all custom fields
$custom_fields = $Tools->fetch_custom_fields('subnets');

// Create a workbook
$today = date('Ymd');
$filename = $today.'_phpipam_subnets_export.xls';
$workbook = new Spreadsheet_Excel_Writer;
$workbook->setVersion(8);

// formatting headers
$format_header = &$workbook->addFormat();
$format_header->setBold();
$format_header->setColor('black');
$format_header->setSize(12);
$format_header->setAlign('left');

// formatting content
$format_text = &$workbook->addFormat();

// Create a worksheet
$worksheet_name = 'Subnets';
$worksheet = &$workbook->addWorksheet($worksheet_name);
$worksheet->setInputEncoding('utf-8');

$curRow = 0;
$curColumn = 0;

// write headers
// importable columns use the import field names (untranslated) so the import auto-matches them
if ($GET->section == 'on') {
    $worksheet->write($curRow, $curColumn, _('Section'), $format_header);
    $curColumn++;
}

if ($GET->subnet == 'on') {
    $worksheet->write($curRow, $curColumn, _('Subnet'), $format_header);
    $curColumn++;
}

if ($GET->description == 'on') {
    $worksheet->write($curRow, $curColumn, _('Description'), $format_header);
    $curColumn++;
}

if ($GET->VLAN == 'on') {
    $worksheet->write($curRow, $curColumn, _('VLAN'), $format_header);
    $curColumn++;
    $worksheet->write($curRow, $curColumn, _('Domain'), $format_header);
    $curColumn++;
}

if ($GET->VRF == 'on') {
    $worksheet->write($curRow, $curColumn, _('VRF'), $format_header);
    $curColumn++;
}

if ($GET->device == 'on') {
    $worksheet->write($curRow, $curColumn, _('Device'), $format_header);
    $curColumn++;
}

if ($GET->device == 'on') {
    $worksheet->write($curRow, $curColumn, _('Device'), $format_header);
    $curColumn++;
}

if ($GET->master == 'on') {
    $worksheet->write($curRow, $curColumn, _('Master Subnet'), $format_header);
    $curColumn++;
}

if ($GET->requests == 'on') {
    $worksheet->write($curRow, $curColumn, _('Requests'), $format_header);
    $curColumn++;
}

if ($GET->hostscheck == 'on') {
    $worksheet->write($curRow, $curColumn, _('Host check'), $format_header);
    $curColumn++;
}

if ($GET->discover == 'on') {
    $worksheet->write($curRow, $curColumn, _('Discover'), $format_header);
    $curColumn++;
}

if ($GET->showName == 'on') {
    $worksheet->write($curRow, $curColumn, _('Show name'), $format_header);
    $curColumn++;
}

// custom fields
if (is_array($custom_fields)) {
    foreach ($custom_fields as $myField) {
        // set temp name - replace space with three ___
        $myField['nameTemp'] = str_replace(' ', '___', (string) $myField['name']);

        if ($GET->{$myField['nameTemp']} == 'on') {
            $worksheet->write($curRow, $curColumn, $myField['name'], $format_header);
            $curColumn++;
        }
    }
}

$curColumn = 0;
$curRow++;

// write Subnet entries for the selected sections
if ($all_sections !== false) {
    foreach ($all_sections as $section) {
        // cast
        $section = (array) $section;
        $section['url_name'] = urlencode((string) $section['id']);

        if ($GET->{'exportSection__'.$section['url_name']} == 'on') {
            // get all subnets in section
            $section_subnets = $Subnets->fetch_section_subnets($section['id']);

            if (! is_array($section_subnets)) {
                continue;
            }

            foreach ($section_subnets as $subnet) {
                $subnet = (array) $subnet;

                if ($GET->section == 'on') {
                    $worksheet->write($curRow, $curColumn, $section['name'], $format_text);
                    $curColumn++;
                }

                if ($GET->subnet == 'on') {
                    $subnet_text = '';
                    if ($subnet['isFolder']) {
                        $subnet_text = $subnet['description'].' (folder)';
                    } else {
                        $subnet_text = $subnet['ip'].'/'.$subnet['mask'];
                    }

                    $worksheet->write($curRow, $curColumn, $subnet_text, $format_text);
                    $curColumn++;
                }

                if ($GET->description == 'on') {
                    $worksheet->write($curRow, $curColumn, $subnet['description'], $format_text);
                    $curColumn++;
                }

                if ($GET->VLAN == 'on') {
                    // get VLAN
                    $vlan = (array) $Tools->fetch_object('vlans', 'vlanId', $subnet['vlanId']);
                    // no VLAN exports as an empty cell, so it can't be mistaken for a VLAN named NA
                    $vlan = array_merge(['number' => '', 'domainId' => null], $vlan);

                    $worksheet->write($curRow, $curColumn, $vlan['number'], $format_text);
                    $curColumn++;
                    // VLAN Domain
                    $vlan_domain = (array) $Tools->fetch_object('vlanDomains', 'id', $vlan['domainId']);
                    $vlan_domain = array_merge(['name' => ''], $vlan_domain);

                    $worksheet->write($curRow, $curColumn, $vlan_domain['name'], $format_text);
                    $curColumn++;
                }

                if ($GET->VRF == 'on') {
                    // get vrf
                    if (! empty($subnet['vrfId'])) {
                        $vrf = (array) $Tools->fetch_object('vrf', 'vrfId', $subnet['vrfId']);
                        $worksheet->write($curRow, $curColumn, $vrf['name'], $format_text);
                    } else {
                        $worksheet->write($curRow, $curColumn, '', $format_text);
                    }

                    $curColumn++;
                }

                if ($GET->device == 'on') {
                    // get device hostname
                    $hostname = '';
                    if (! empty($subnet['device'])) {
                        $device = $Tools->fetch_object('devices', 'id', $subnet['device']);
                        if ($device !== false) {
                            $hostname = $device->hostname;
                        }
                    }

                    $worksheet->write($curRow, $curColumn, $hostname, $format_text);
                    $curColumn++;
                }

                if ($GET->master == 'on') {
                    // get master subnet
                    // zet - could optimize here and reference the already loaded subnets, with the help of a dictionary variable
                    $masterSubnet = ($subnet['masterSubnetId'] == 0 || empty($subnet['masterSubnetId'])) ? false : true;
                    if ($masterSubnet) {
                        $master = (array) $Subnets->fetch_subnet(null, $subnet['masterSubnetId']);
                        if ($master['isFolder']) {
                            $worksheet->write($curRow, $curColumn, $master['description'].' [folder]', $format_text);
                        } else {
                            $worksheet->write($curRow, $curColumn, $master['ip'].'/'.$master['mask'], $format_text);
                        }
                    } else {
                        $worksheet->write($curRow, $curColumn, '/', $format_text);
                    }

                    $curColumn++;
                }

                if ($GET->requests == 'on') {
                    $worksheet->write($curRow, $curColumn, $subnet['allowRequests'], $format_text);
                    $curColumn++;
                }

                if ($GET->hostscheck == 'on') {
                    $worksheet->write($curRow, $curColumn, $subnet['pingSubnet'], $format_text);
                    $curColumn++;
                }

                if ($GET->discover == 'on') {
                    $worksheet->write($curRow, $curColumn, $subnet['discoverSubnet'], $format_text);
                    $curColumn++;
                }

                if ($GET->showName == 'on') {
                    $worksheet->write($curRow, $curColumn, (int) $subnet['showName'], $format_text);
                    $curColumn++;
                }

                // custom fields, per subnet
                if (is_array($custom_fields)) {
                    foreach ($custom_fields as $myField) {
                        // set temp name - replace space with three ___
                        $myField['nameTemp'] = str_replace(' ', '___', (string) $myField['name']);

                        if ($GET->{$myField['nameTemp']} == 'on') {
                            $worksheet->write($curRow, $curColumn, $subnet[$myField['name']], $format_text);
                            $curColumn++;
                        }
                    }
                }

                // reset row count
                $curColumn = 0;
                $curRow++;
            }
        }
    }
}

// new line
$curRow++;

// write section sheet
if ($GET->exportSections == 'on') {
    // Create a worksheet
    $worksheet_sections = &$workbook->addWorksheet('Sections');
    $worksheet_sections->setInputEncoding('utf-8');

    $curRow = 0;
    $curColumn = 0;

    // write headers
    $worksheet_sections->write($curRow, $curColumn, _('Name'), $format_header);
    $curColumn++;
    $worksheet_sections->write($curRow, $curColumn, _('Description'), $format_header);
    $curColumn++;
    $worksheet_sections->write($curRow, $curColumn, _('Parent'), $format_header);
    $curColumn++;

    $curRow++;
    $curColumn = 0;

    foreach ($sections_sorted as $section) {
        // cast
        $section = (array) $section;
        $section['url_name'] = urlencode((string) $section['id']);

        if ($GET->{'exportSection__'.$section['url_name']} == 'on') {
            $worksheet_sections->write($curRow, $curColumn, $section['name'], $format_text);
            $curColumn++;
            $worksheet_sections->write($curRow, $curColumn, $section['description'], $format_text);
            $curColumn++;
            // master Section
            if ($section['masterSection'] != 0) {
                // get section details
                $ssec = $Admin->fetch_object('sections', 'id', $section['masterSection']);
                $worksheet_sections->write($curRow, $curColumn, $ssec->name, $format_text);
                $curColumn++;
            } else {
                $worksheet_sections->write($curRow, $curColumn, '/', $format_text);
                $curColumn++;
            }
        }

        $curRow++;
        $curColumn = 0;
    }
}

// sending HTTP headers
$workbook->send($filename);

// Let's send the file
$workbook->close();
