<?php

/*
 * Data import load
 *************************************************/

// include required scripts
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object, if not already set
if (! isset($Database)) {
    $Database = new Database_PDO;
}

if (! isset($User)) {
    $User = new User($Database);
}

if (! isset($Result)) {
    $Result = new Result;
}

if (! isset($Tools)) {
    $Tools = new Tools($Database);
}

// verify that user is logged in, to guard against direct access of page and possible exploits
$User->check_user_session();
// admin check
$User->is_admin();

$expfields = explode('|', (string) $GET->expfields);
$reqfields = explode('|', (string) $GET->reqfields);
if (isset($GET->filetype)) {
    $filetype = $GET->filetype;
} else {
    $Result->show('danger', _('Error: could not read the uploaded file type!'), true, true);
}

// Load colors and icons
include __DIR__.'/import-constants.php';

$hrow = '<td></td>';
$hiddenfields = '';

// read field mapping from previous window
foreach ($expfields as $expfield) {
    if (isset($GET->{'importFields__'.str_replace(' ', '_', trim($expfield))})) {
        $impfield = $GET->{'importFields__'.str_replace(' ', '_', trim($expfield))};
        if (in_array($expfield, $reqfields) && ($impfield == '-')) {
            $Result->show('danger', _('Error: missing required field mapping for expected field').' <b>'.$expfield.'</b>.'._('Please check field matching in previous window.'), true, true);
        } else {
            if ($impfield != '-') {
                $impfields[$impfield] = $expfield;
            }
        }
    } else {
        $Result->show('danger', _('Internal error: missing import field mapping.'), true, true);
    }

    // prepare header row for preview table
    $hrow .= '<th>'.escape_input($expfield).'</th>';
    // prepare select field to transfer to actual import file
    $hiddenfields .= "<input name='importFields__".escape_input(str_replace(' ', '_', trim($expfield)))."' type='hidden' value='".escape_input($impfield)."' style='display:none;'>";
}

// pass csrf token to the actual import file
$hiddenfields .= "<input name='csrf' type='hidden' value='".$User->Crypto->csrf_session_token()."' style='display:none;'>";

$data = [];

// read first row from CSV
if (strtolower((string) $filetype) == 'csv') {
    // open CSV file
    $filehdl = fopen(__DIR__.'/../../admin/import-export/upload/data_import.csv', 'r');

    // read header row
    $row = 0;
    $col = 0;
    $line = fgets($filehdl);
    // set delimiter
    $Tools->set_csv_delimiter($line);
    $row++;
    $line = str_replace(["\r\n", "\r", "\n"], '', (string) $line); // remove line break
    $cols = str_getcsv($line, $Tools->csv_delimiter, '"', '\\');
    foreach ($cols as $val) {
        $col++;
        // map import columns to expected fields as per previous window
        $fieldmap[$col] = trim((string) ($impfields[$val] ?? ''));
        $hcol = $col;
    }

    // read each remaining row into a dictionary with expected fields as keys
    while (($line = fgets($filehdl)) !== false) {
        $row++;
        $col = 0;
        $line = str_replace(["\r\n", "\r", "\n"], '', $line);  // remove line break
        $cols = str_getcsv($line, $Tools->csv_delimiter, '"', '\\');
        $record = [];
        foreach ($cols as $val) {
            $col++;
            if ($col > $hcol) {
                $Result->show('danger', _('Extra column found on line ').$row._(' in CSV file. CSV delimiter used in value field?'), true);
            } else {
                // read each row into a dictionary with expected fields as keys
                $record[$fieldmap[$col]] = trim((string) $val);
            }
        }

        $data[] = $record;
    }

    fclose($filehdl);
}
// read first row from XLS
elseif (strtolower((string) $filetype) == 'xls') {
    // get excel object
    require_once __DIR__.'/../../../../functions/php-excel-reader/excel_reader2.php';     // excel reader 2.21
    $xls = new Spreadsheet_Excel_Reader('upload/data_import.xls', false);
    $sheet = 0;
    $row = 1;

    // map import columns to expected fields as per previous window
    for ($col = 1; $col <= $xls->colcount($sheet); $col++) {
        $fieldmap[$col] = $impfields[$Tools->convert_encoding_to_UTF8($xls->val($row, $col, $sheet))] ?? '';
        $hcol = $col;
    }

    // read each remaining row into a dictionary with expected fields as keys
    for ($row = 2; $row <= $xls->rowcount($sheet); $row++) {
        $record = [];
        for ($col = 1; $col <= $xls->colcount($sheet); $col++) {
            if ($col > $hcol) {
                $Result->show('danger', _('Extra column found on line ').$row._(' in XLS file. Please check input file.'), true);
            } else {
                $record[$fieldmap[$col]] = trim((string) $Tools->convert_encoding_to_UTF8($xls->val($row, $col, $sheet)));
            }
        }

        $data[] = $record;
    }
}

// expected fields not present in the import file are treated as empty
foreach ($data as &$record) {
    foreach ($expfields as $expfield) {
        if (! isset($record[$expfield])) {
            $record[$expfield] = '';
        }
    }
}

unset($record);
