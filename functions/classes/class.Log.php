<?php

/**
 *  phpIPAM log class
 *
 *
 *  It will log to any of:
 *      * internal database;
 *      * file;
 *      * syslog;
 */
class Logging extends Common_functions
{
    /**
     * log_type
     *
     * @var mixed
     */
    protected $log_type;

    /**
     * log_command
     *
     * (default value: null)
     *
     * @var mixed
     */
    protected $log_command;

    /**
     * log_details
     *
     * (default value: null)
     *
     * @var mixed
     */
    protected $log_details;

    /**
     * Syslog facility
     *
     * @var mixed
     */
    protected $syslog_facility;

    /**
     * syslog_priority
     *
     * @var mixed
     */
    protected $syslog_priority;

    /**
     * log severity
     *
     *  0: informational
     *  1: warning
     *  2: error
     *
     * (default value: 0)
     *
     * @var int
     */
    protected $log_severity = 0;

    /**
     * New object (changed)
     *
     * @var mixed
     */
    protected $object_new;

    /**
     * Old object (before change)
     *
     * @var mixed
     */
    protected $object_old;

    /**
     * Original Object (before logging modifications)
     *
     * @var mixed
     */
    protected $object_orig;

    /**
     * object_type
     *
     * @var mixed
     */
    public $object_type;

    /**
     * Object action
     *
     *  add, edit, delete
     *
     * @var mixed
     */
    public $object_action;

    /**
     * Result - success, failure
     *
     * @var mixed
     */
    public $object_result;

    /**
     * mail_changelog
     *
     * @var mixed
     */
    public $mail_changelog;

    /**
     * log_username
     *
     * (default value: null)
     *
     * @var mixed
     */
    protected $log_username;

    /**
     * user details
     *
     * @var mixed
     */
    public $user;

    /**
     * id of user
     *
     * (default value: null)
     *
     * @var mixed
     */
    protected $user_id;

    /**
     * Changelog keys for nicer display fo changelog
     *
     * @var mixed
     */
    public $changelog_keys = [
        'section' => [
            'id' => 'index',
            'name' => 'Subnet name',
            'description' => 'Description',
            'masterSection' => 'Parent section index',
            'strictMode' => 'Enforce strict checks',
            'subnetOrdering' => 'Order of subnets',
            'order' => 'Order of display',
            'showVLAN' => 'Show VLANs in side menu',
            'showVRF' => 'Show VRF in side menu',
            'showSupernetOnly' => 'Show only supernets',
        ],
        'subnet' => [
            'id' => 'Subnet id',
            'subnet' => 'Subnet',
            'masterSubnetId' => 'Master subnet',
            'mask' => 'Netmask',
            'sectionId' => 'Section',
            'description' => 'Description',
            'firewallAddressObject' => 'Firewall object index',
            'vrfId' => 'VRF',
            'vlanId' => 'VLAN',
            'showName' => 'Show name instead of subnet',
            'device' => 'Device',
            'pingSubnet' => 'ICMP check for online hosts',
            'discoverSubnet' => 'Discover new hosts for this subnet',
            'allowRequests' => 'Allow IP requests for subnet',
            'DNSrecursive' => 'Create recursive PowerDNS records',
            'DNSrecords' => 'Show PowerDNS records',
            'nameserverId' => 'Nameserver',
            'scanAgent' => 'Scan agent index',
            'isFolder' => 'Object is folder',
            'isFull' => 'Subnet is marked as full',
            'isPool' => 'Subnet is marked as a pool',
            'state' => 'Subnet state index',
            'NAT' => 'NAT object index',
            'threshold' => 'Usage alert threshold',
            'linked_subnet' => 'Linked IPv6 subnet',
            'location' => 'Subnet location',
            'lastScan' => 'Last scan date',
        ],
        'folder' => [
            'id' => 'Folder id',
            'masterSubnetId' => 'Master folder index',
            'sectionId' => 'Section index',
            'description' => 'Description',
            'isFolder' => 'Object is folder',
        ],
        'address' => [
            'id' => 'Address id',
            'subnetId' => 'Subnet',
            'ip_addr' => 'IP address',
            'is_gateway' => 'Address is subnet gateway',
            'description' => 'Description',
            'hostname' => 'Hostname',
            'mac' => 'MAC address',
            'owner' => 'Address owner',
            'state' => 'Address state index',
            'switch' => 'Device',
            'port' => 'Port',
            'note' => 'Note',
            'lastSeen' => 'Device last online',
            'excludePing' => 'Exclude from ICMP check',
            'PTRignore' => 'Dont create PTR records',
            'PTR' => 'PTR object index',
            'NAT' => 'NAT object index',
            'firewallAddressObject' => 'Firewall object index',
            'location' => 'Address location',
            'section' => 'Section',
        ],
    ];

    /**
     * Addresses object
     *
     * @var Addresses
     */
    protected $Addresses;

    /**
     * Sections object
     *
     * @var Sections
     */
    protected $Sections;

    /**
     * Subnets object
     *
     * @var Subnets
     */
    protected $Subnets;

    /**
     * Tools object
     *
     * @var Tools
     */
    protected $Tools;

    /**
     * __construct function.
     *
     * @param  mixed  $settings  (default: null)
     */
    public function __construct(Database_PDO $database, $settings = null)
    {
        parent::__construct();

        // Save database object
        $this->Database = $database;
        // Result
        $this->Result = new Result;
        // User
        $this->log_username = $this->get_user_name();

        // settings
        if ($settings === null || $settings === false) {
            $this->get_settings(); // assigns $this->settings internally
        } else {
            $this->settings = (object) $settings;
        }

        // set log type
        $this->set_log_type();
    }

    /**
     * Get user name to log
     *
     * @return string|null
     */
    private function get_user_name()
    {
        if (PHP_SAPI === 'cli') {
            return null;
        }

        return $_SESSION['ipamusername'] ?? null;
    }

    /**
     * Sets log type based on phpipam settings
     *
     *  available options:
     *      Database (default)
     *      syslog
     *
     * @return void
     */
    private function set_log_type()
    {
        // check settings
        $this->log_type = $this->settings->log;
    }

    /**
     * Gets id of active user
     *
     * @return void
     */
    private function get_active_user_id()
    {
        // cache
        if ($this->user_id === null) {
            // null
            $user_id = null;
            if (! isset($_SESSION['ipamusername'])) {
                // when API calls subnet_create we get:
                // Error: SQLSTATE[23000]: Integrity constraint violation: 1048 Column 'cuser' cannot be null
                // so let's get a user_id
                if (array_key_exists('HTTP_PHPIPAM_TOKEN', $_SERVER)) {
                    $admin = new Admin($this->Database, false);
                    $token = $admin->fetch_object('users', 'token', $_SERVER['HTTP_PHPIPAM_TOKEN']);
                    if ($token === false) {
                        $this->user_id = null;
                    } else {
                        $user_id = $token;
                    }
                } else {
                    $this->user_id = null;
                }
            } else {
                try {
                    $user_id = $this->Database->getObjectQuery('users', 'select * from `users` where `username` = ? limit 1', [$_SESSION['ipamusername']]);
                } catch (Exception $e) {
                    $this->Result->warn('danger', _('Database error: ').$e->getMessage());
                }
            }

            // save id
            $this->user_id = is_object($user_id) ? $user_id->id : null;
            // save user
            $this->user = $user_id;
        }
    }

    /**
     * write log function
     *
     * @param  mixed  $command
     * @param  mixed  $details  (default: NULL)
     * @param  int  $severity  (default: 0)
     * @param  mixed  $username  (default: NULL)
     * @return void
     */
    public function write($command, $details = null, $severity = 0, $username = null)
    {
        // save provided values
        $this->log_command = $command;
        $this->log_details = $details;
        $this->log_severity = $severity;
        $this->log_username = $username ?? $this->log_username;

        // validate
        ! is_null($this->log_command) ?: $this->Result->warn('danger', _('Invalid log command'));

        // execute
        if ($this->log_type == 'syslog') {
            $this->syslog_write();
        } elseif ($this->log_type == 'both') {
            $this->database_write_log();
            $this->syslog_write();
        } else {
            $this->database_write_log();
        }
    }

    /**
     *  @syslog log methods
     *  --------------------------------
     */

    /**
     * Generates new syslog message
     *
     *      # > syslogd example:
     *
     *      # phpipam syslog messages setup
     *      # user.alert;user.warning;user.debug            /var/log/messages
     *      auth.alert;auth.warning;auth.debug              /var/log/auth.log
     *
     *      # log all phpipam messages
     *      !phpipam
     *      *.*                                             /var/log/phpipam.log
     *      !*
     *
     *      # changelog
     *      !phpipam-changelog
     *      *.*                                             /var/log/phpipam-changelog.log
     *      !*
     *
     *      # > rsyslog example
     *      auth.alert;auth.warning;auth.debug              /var/log/auth.log
     *      if $programname == 'phpipam' then /var/log/phpipam.log
     *      if $programname == 'phpipam-changelog' then /var/log/phpipam-changelog.log
     *
     * @return void
     */
    private function syslog_write()
    {
        // set facility
        $this->syslog_set_facility();
        // set priority
        $this->syslog_set_priority();
        // format details
        $this->syslog_format_details();

        // add username if present
        $username = $this->log_username !== null ? $this->log_username.' | ' : '';

        // open syslog and write log
        openlog('phpipam', LOG_NDELAY | LOG_PID, $this->syslog_facility);
        syslog($this->syslog_priority, $this->get_user_ip().' | '.$username.$this->log_command.' | '.$this->log_details);

        // close
        closelog();
    }

    /**
     * Sets facility for syslog
     *
     * @return void
     */
    private function syslog_set_facility()
    {
        // for windows we can only use LOG_USER
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $facility = 'LOG_USER';
        } else {
            // login, logout
            if (
                strpos((string) $this->log_command, 'login') > 0 ||
                strpos((string) $this->log_command, 'logged out') > 0
            ) {
                $facility = 'LOG_AUTH';
            } else {
                $facility = 'LOG_USER';
            }
        }

        // save
        $this->syslog_facility = constant($facility);
    }

    /**
     * Sets priority
     *
     * @return void
     */
    private function syslog_set_priority()
    {
        // init
        $priorities = [];
        // definitions
        $priorities[] = 'LOG_EMERG';
        $priorities[] = 'LOG_ALERT';
        $priorities[] = 'LOG_CRIT';
        $priorities[] = 'LOG_ERR';
        $priorities[] = 'LOG_WARNING';
        $priorities[] = 'LOG_NOTICE';
        $priorities[] = 'LOG_INFO';
        $priorities[] = 'LOG_DEBUG';
        // set
        if ($this->log_severity == '2') {
            $priority = 'LOG_ALERT';
        } elseif ($this->log_severity == '1') {
            $priority = 'LOG_WARNING';
        } else {
            $priority = 'LOG_DEBUG';
        }

        // set
        $this->syslog_priority = constant($priority);
    }

    /**
     * Reformat syslog details
     *
     * @return void
     */
    private function syslog_format_details()
    {
        // replace <br>
        $this->log_details = str_replace('<br>', ',', (string) $this->log_details);
        $this->log_details = str_replace('<hr>', ',', (string) $this->log_details);
        // replace spaces
        $this->log_details = trim($this->log_details, ',');
    }

    /**
     * Writes changelog to syslog
     *
     * @param  mixed  $changelog
     * @return void
     */
    private function syslog_write_changelog($changelog)
    {
        // fetch user id
        $this->get_active_user_id();
        // set update id based on action
        if ($this->object_action == 'add') {
            $obj_id = $this->object_new['id'];
        } else {
            $obj_id = $this->object_old['id'];
        }

        // format
        $changelog = str_replace('<br>', ',', (string) $changelog);
        $changelog = str_replace('<hr>', ',', (string) $changelog);

        // formulate
        $log = [];
        if (isset($changelog)) {
            if (is_array($changelog)) {
                foreach ($changelog as $k => $l) {
                    $log[] = "$k: $l";
                }
            }

            // open syslog and write log
            openlog('phpipam-changelog', LOG_NDELAY | LOG_PID, LOG_USER);
            syslog(LOG_DEBUG, "changelog | $this->log_username | $this->object_type | $obj_id | $this->object_action | ".date('Y-m-d H:i:s').' | '.implode(', ', $log));
            // close
            closelog();
        }
    }

    /**
     *  @database log methods
     *  --------------------------------
     */

    /**
     * Writes log to local database
     *
     * @return bool
     */
    private function database_write_log()
    {
        // set values
        $values = [
            'command' => $this->log_command,
            'severity' => $this->log_severity,
            'date' => $this->Database->toDate(),
            'username' => $this->log_username,
            'ipaddr' => $this->get_user_ip(),
            'details' => $this->log_details,
        ];
        // null empty values
        $values = $this->reformat_empty_array_fields($values, null);
        $values = $this->strip_input_tags($values);

        // execute
        try {
            $this->Database->insertObject('logs', $values);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // ok
        return true;
    }

    /**
     * fetches logs for specified parameters
     *
     * @param  mixed  $logCount
     * @param  mixed  $direction  (default: NULL)
     * @param  mixed  $lastId  (default: NULL)
     * @param  mixed  $highestId  (default: NULL)
     * @param  mixed  $informational  (default: Off)
     * @param  mixed  $notice  (default: Off)
     * @param  mixed  $warning  (default: Off)
     * @return array|false
     */
    public function fetch_logs($logCount, $direction = null, $lastId = null, $highestId = null, $informational = 'off', $notice = 'off', $warning = 'off')
    {

        // check for lastId - must be numeric
        if (! is_numeric($logCount)) {
            $this->Result->die('danger', _('Invalid logcount value'));

            return false;
        }

        if ($direction !== null) {
            if (! in_array($direction, ['next', 'prev', ''])) {
                $this->Result->die('danger', _('Invalid direction'));

                return false;
            }
        }

        // query
        $query = [];               // query
        $query_severities = [];    // severities
        $params = [];              // sql bind parameters

        $query[] = 'select * from (';
        $query[] = 'select * from logs ';
        $query[] = 'where (';
        // severities
        if ($informational == 'on') {
            $query_severities[] = '`severity` = 0';
        }

        if ($notice == 'on') {
            $query_severities[] = '`severity` = 1';
        }

        if ($warning == 'on') {
            $query_severities[] = '`severity` = 2';
        }

        // join severities
        $query[] = implode(' or ', $query_severities);
        $query[] = ')';

        // direction
        if (($direction == 'next') && ($lastId != $highestId)) {
            $query[] = 'and `id` < :lastId';
            $query[] = "order by `id` desc limit $logCount";
            $params['lastId'] = $lastId;
        } elseif ($direction == 'prev' && $lastId != $highestId) {
            $query[] = 'and `id` > :lastId';
            $query[] = "order by `id` asc limit $logCount";
            $params['lastId'] = $lastId;
        } else {
            $query[] = "order by `id` desc limit $logCount";
        }

        $query[] = ') as test ';
        $query[] = "order by `id` desc limit $logCount ;";

        // fetch
        try {
            $logs = $this->Database->getObjectsQuery('logs', implode("\n", $query), $params);
        } catch (Exception $exception) {
            $this->Result->warn('danger', $exception->getMessage());

            return false;
        }

        // return results
        return $logs;
    }

    /**
     * Returns highest (last) log id
     *
     * @return void
     */
    public function log_fetch_highest_id()
    {
        // fetch
        try {
            $id = $this->Database->getObjectQuery('logs', 'select id from logs order by id desc limit 1;');
        } catch (Exception $exception) {
            $this->Result->warn('danger', $exception->getMessage());

            return false;
        }

        // return result
        return $id->id;
    }

    /**
     *  @changelog methods
     *  --------------------------------
     */

    /**
     * Write new changelog to db or send to syslog
     *
     * @param  string  $object_type
     * @param  string  $action
     * @param  string  $result
     * @param  array  $old  (default: array())
     * @param  array  $new  (default: array())
     * @param  bool  $mail_changelog  (default: true)
     * @return bool|null
     */
    public function write_changelog($object_type, $action, $result, $old = [], $new = [], $mail_changelog = true)
    {
        // set values
        $this->object_type = $object_type;
        $this->object_action = $action;
        $this->object_result = $result;
        $this->mail_changelog = $mail_changelog;
        // cast diff objects as array
        $this->object_old = (array) $old;       // new object
        $this->object_new = (array) $new;       // old object
        // Save original unmodified values to construct URLs.
        $this->object_orig = ($action == 'add') ? $this->object_new : $this->object_old;

        // validate - if object should write changelog or not
        if ($this->changelog_validate_object() === false) {
            return true;
        }

        // folder
        if (
            (isset($this->object_new['isFolder']) && $this->object_new['isFolder'] == '1') ||
            (isset($this->object_old['isFolder']) && $this->object_old['isFolder'] == '1')
        ) {
            $this->object_type = 'folder';
        }

        // make sure we have settings
        $this->get_settings();

        // webhook does not depend on enableChangelog
        $this->send_webhook((array) $old, (array) $new);

        // default log
        $log = [];

        // check if syslog globally enabled and write log
        if ($this->settings->enableChangelog == 1) {
            // get user details and initialize required objects
            if (! is_object($this->Addresses)) {
                $this->Addresses = new Addresses($this->Database);
            }

            if (! is_object($this->Subnets)) {
                $this->Subnets = new Subnets($this->Database);
            }

            if (! is_object($this->Sections)) {
                $this->Sections = new Sections($this->Database);
            }

            if (! is_object($this->Tools)) {
                $this->Tools = new Tools($this->Database);
            }

            // unset unneeded values and format
            $this->changelog_unset_unneeded_values();

            // calculate diff
            if ($action == 'edit') {
                $log = $this->changelog_calculate_edit_diff();
            } elseif ($action == 'add') {
                // format
                $this->changelog_reformat_add_diff();
                // booleans
                foreach ($this->object_new as $k => $v) {
                    $this->object_new[$k] = $this->changelog_make_booleans($k, $v);
                }

                $log['details'] = '<br>'.$this->array_to_log($this->object_new, true);
            } elseif ($action == 'delete') {
                // format
                $this->changelog_reformat_delete_diff();
                // booleans
                foreach ($this->object_old as $k => $v) {
                    $this->changelog_make_booleans($k, $v);
                }

                $log['details'] = '<br>'.$this->array_to_log($this->object_old, true);
            } elseif ($action == 'truncate') {
                $log['truncate'] = _('Subnet truncated');
            } elseif ($action == 'resize') {
                $log['resize'] = _('Subnet resized');
                $log['mask'] = $this->object_old['mask'].'/'.$this->object_new['mask'];
            } elseif ($action == 'perm_change') {
                $log = $this->changelog_format_permission_change();
            }

            // if change happened write it!
            if (is_array($log) && $log != []) {
                // reformat null
                foreach ($log as $k => $v) {
                    $log[$k] = str_replace(': <br>', ': / <br>', (string) $v);
                }

                // execute
                if ($this->log_type == 'syslog') {
                    $this->syslog_write_changelog($log);
                } elseif ($this->log_type == 'both') {
                    $this->changelog_write_to_db($log);
                    $this->syslog_write_changelog($log);
                } else {
                    $this->changelog_write_to_db($log);
                }
            }
        } else {
            // not enabled
            return true;
        }

        return null;
    }

    /**
     * Send the change to $webhook_url from config.php as a JSON POST request
     *
     * Requests are sent synchronously and not retried. After a failure no more
     * webhooks are sent in this request, so a dead receiver cannot stall a large import.
     *
     * @param  array  $old
     * @param  array  $new
     * @return void
     */
    private function send_webhook($old, $new)
    {
        static $failed = false;

        $url = Config::ValueOf('webhook_url');
        if (is_blank($url) || $failed) {
            return;
        }

        $tables = ['ip_addr' => 'ipaddresses', 'subnet' => 'subnets', 'folder' => 'subnets', 'section' => 'sections'];
        $id = (int) ($new['id'] ?? $old['id'] ?? 0);

        // $old and $new may only have some of the fields, send complete rows
        $row = $this->object_action == 'delete' ? null : (array) $this->Database->getObject($tables[$this->object_type], $id);
        if ($this->object_action == 'add') {
            $old = null;
        } elseif ($row !== null) {
            $old = array_merge($row, array_intersect_key($old, $row));
            // saved without changes
            if ($old === $row) {
                return;
            }
        }

        $this->get_active_user_id();

        $body = json_encode([
            'object' => $this->object_type,
            'action' => $this->object_action,
            'id' => $id,
            'user' => $this->user->username ?? null,
            'time' => date('c'),
            'old' => $this->format_webhook_object($old),
            'new' => $this->format_webhook_object($row),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        $headers = ['Content-Type: application/json', 'User-Agent: phpIPAM'];
        $secret = Config::ValueOf('webhook_secret');
        if (! is_blank($secret)) {
            // same header and format as GitHub, many receivers can verify it
            $headers[] = 'X-Hub-Signature-256: sha256='.hash_hmac('sha256', $body, (string) $secret);
        }

        $response = $this->curl_fetch_url($url, $headers, 3, $body);
        if ($response['result_code'] < 200 || $response['result_code'] > 299) {
            $failed = true;
            // the URL may contain credentials, do not log it
            $this->write(_('Webhook'), _('Failed to send webhook').': HTTP '.$response['result_code'].' '.$response['error_msg'], 2);
        }
    }

    /**
     * Undo HTML escaping and use dotted IP addresses
     *
     * @param  array|null  $object
     * @return array|null
     */
    private function format_webhook_object($object)
    {
        if ($object === null) {
            return null;
        }

        // added to addresses by the GUI, not a column
        unset($object['section']);

        foreach ($object as $k => $v) {
            if (is_string($v)) {
                $object[$k] = unescape_input($v);
            }
        }

        foreach (['ip_addr', 'subnet'] as $k) {
            if (! is_blank($object[$k] ?? null)) {
                $object[$k] = $this->transform_address($object[$k], 'dotted');
            }
        }

        return $object;
    }

    /**
     * Writes changelog to database
     *
     * @param  mixed  $changelog
     * @return void
     */
    private function changelog_write_to_db($changelog)
    {
        // log to array
        $changelog = str_replace('<br>', "\r\n", (string) $this->array_to_log($changelog, true));
        // fetch user id
        $this->get_active_user_id();

        // null and from cli, set admin user
        if ($this->user === null && PHP_SAPI == 'cli') {
            $this->user_id = 1;
        }

        // if user is not specified, don't write changelog
        if (! isset($this->user) || $this->user == false || $this->user == null) {
            return true;
        }

        // set update id based on action
        if ($this->object_action == 'add') {
            $obj_id = $this->object_new['id'];
        } else {
            $obj_id = $this->object_old['id'];
        }

        // set object type
        $object_type = $this->object_type == 'folder' ? 'subnet' : $this->object_type;

        // if required values are missing, don't save changelog
        if (is_null($obj_id) || $obj_id == 'NULL') {
            return false;
        }

        // set values
        $values = [
            'ctype' => $object_type,
            'coid' => $obj_id,
            'cuser' => $this->user_id,
            'caction' => $this->object_action,
            'cresult' => $this->object_result,
            'cdate' => date('Y-m-d H:i:s'),
            'cdiff' => $changelog,
        ];
        // null empty values
        $values = $this->reformat_empty_array_fields($values, null);

        // execute
        try {
            $this->Database->insertObject('changelog', $values);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // mail
        if ($this->mail_changelog && ! is_blank($changelog)) {
            $this->changelog_send_mail($changelog);
        }

        // ok
        return true;
    }

    /**
     * Checks if object should write changelog
     *
     * @return bool
     */
    private function changelog_validate_object()
    {
        // set valid objects
        $objects = [
            'ip_addr',
            'subnet',
            'folder',
            'section',
        ];

        // check
        return in_array($this->object_type, $objects);
    }

    /**
     * Formats values on creation
     *
     * @return void
     */
    private function changelog_reformat_add_diff()
    {
        foreach ($this->object_new as $k => $v) {
            // tag change
            if ($k == 'state') {
                $this->object_new[$k] = $this->changelog_format_tag_diff($k, $v);
            } elseif ($k == 'sectionId') {
                // section change
                $this->object_new[$k] = $this->changelog_format_section_diff($k, $v);
            } elseif ($k == 'section') {
                // section change
                $this->object_new[$k] = $this->changelog_format_section_diff($k, $v);
            } elseif ($k == 'subnetId') {
                // master subnet change
                $this->object_new[$k] = $this->changelog_format_master_subnet_diff($k, $v);
            } elseif ($k == 'masterSubnetId') {
                // master subnet change
                $this->object_new[$k] = $this->changelog_format_master_subnet_diff($k, $v);
            } elseif ($k == 'switch') {
                // device change
                $this->object_new[$k] = $this->changelog_format_device_diff($k, $v);
            } elseif ($k == 'device') {
                // device change
                $this->object_new[$k] = $this->changelog_format_device_diff($k, $v);
            } elseif ($k == 'vlanId') {
                // vlan
                $this->object_new[$k] = $this->changelog_format_vlan_diff($k, $v);
            } elseif ($k == 'vrfId') {
                // vrf
                $this->object_new[$k] = $this->changelog_format_vrf_diff($k, $v);
            } elseif ($k == 'location') {
                // location
                $this->object_new[$k] = $this->changelog_format_location_diff($k, $v);
            } elseif ($k == 'masterSection') {
                // master section change
                $this->object_new[$k] = $this->changelog_format_master_section_diff($k, $v);
            } elseif ($k == 'permissions') {
                // permission change
                $this->object_new[$k] = $this->changelog_format_permission_diff($k);
            } elseif ($k == 'nameserverId') {
                // nameserver index
                $this->object_new[$k] = $this->changelog_format_ns_diff($k, $v);
            }
        }
    }

    /**
     * Formats values on delete
     *
     * @return void
     */
    private function changelog_reformat_delete_diff()
    {
        foreach ($this->object_old as $k => $v) {
            // tag change
            if ($k == 'state') {
                $this->object_old[$k] = $this->changelog_format_tag_diff($k, $v);
            } elseif ($k == 'section') {
                // section change
                $this->object_old[$k] = $this->changelog_format_section_diff($k, $v);
            } elseif ($k == 'sectionId') {
                // section change
                $this->object_old[$k] = $this->changelog_format_section_diff($k, $v);
            } elseif ($k == 'subnetId') {
                // subnet change
                $this->object_old[$k] = $this->changelog_format_master_subnet_diff($k, $v);
            } elseif ($k == 'masterSubnetId') {
                // master subnet change
                $this->object_old[$k] = $this->changelog_format_master_subnet_diff($k, $v);
            } elseif ($k == 'switch') {
                // device change
                $this->object_old[$k] = $this->changelog_format_device_diff($k, $v);
            } elseif ($k == 'device') {
                // device change
                $this->object_old[$k] = $this->changelog_format_device_diff($k, $v);
            } elseif ($k == 'vlanId') {
                // vlan
                $this->object_old[$k] = $this->changelog_format_vlan_diff($k, $v);
            } elseif ($k == 'vrfId') {
                // vrf
                $this->object_old[$k] = $this->changelog_format_vrf_diff($k, $v);
            } elseif ($k == 'location') {
                // location
                $this->object_old[$k] = $this->changelog_format_location_diff($k, $v);
            } elseif ($k == 'masterSection') {
                // master section change
                $this->object_old[$k] = $this->changelog_format_master_section_diff($k, $v);
            } elseif ($k == 'permissions') {
                // permission change
                $this->object_old[$k] = $this->changelog_format_permission_diff($k);
            } elseif ($k == 'nameserverId') {
                // nameserver index
                $this->object_old[$k] = $this->changelog_format_ns_diff($k, $v);
            }
        }
    }

    /**
     * Calculate possible changes on edit
     *
     * @return array
     */
    private function changelog_calculate_edit_diff()
    {
        // old object - checkboxes that are not present, set them as 0
        foreach ($this->object_old as $k => $v) {
            if (! isset($this->object_new[$k]) && $v == '1') {
                $this->object_new[$k] = 0;
            }
        }

        foreach ($this->object_new as $k => $v) {
            if (! isset($this->object_old[$k]) && $v == '1') {
                $this->object_old[$k] = 0;
            }
        }

        // ip address - old needs to be transformed to dotted format
        if (isset($this->object_old['ip_addr'])) {
            $this->object_old['ip_addr'] = $this->Subnets->transform_address($this->object_old['ip_addr'], 'dotted');
        }

        if (isset($this->object_new['ip_addr'])) {
            $this->object_new['ip_addr'] = $this->Subnets->transform_address($this->object_new['ip_addr'], 'dotted');
        }

        $log = [];
        // check each value
        foreach ($this->object_new as $k => $v) {
            // change
            if ($this->object_old[$k] != $v && ($this->object_old[$k] != str_replace("\'", "'", (string) $v))) {
                // empty
                if (is_blank(@$this->object_old[$k])) {
                    $this->object_old[$k] = 'NULL';
                }

                if (is_blank(@$v)) {
                    $v = 'NULL';
                }

                // tag change
                if ($k == 'state') {
                    $v = $this->changelog_format_tag_diff($k, $v);
                } elseif ($k == 'sectionIdNew') {
                    // section change
                    $v = $this->changelog_format_section_diff($k, $v);
                } elseif ($k == 'sectionId') {
                    // section change
                    $v = $this->changelog_format_section_diff($k, $v);
                } elseif ($k == 'subnet') {
                    // subnet change
                    $v = $this->changelog_format_master_subnet_diff($k, $v);
                } elseif ($k == 'masterSubnetId') {
                    // master subnet change
                    $v = $this->changelog_format_master_subnet_diff($k, $v);
                } elseif ($k == 'switch') {
                    // device change
                    $v = $this->changelog_format_device_diff($k, $v);
                } elseif ($k == 'device') {
                    // device change
                    $v = $this->changelog_format_device_diff($k, $v);
                } elseif ($k == 'vlanId') {
                    // vlan
                    $v = $this->changelog_format_vlan_diff($k, $v);
                } elseif ($k == 'vrfId') {
                    // vrf
                    $v = $this->changelog_format_vrf_diff($k, $v);
                } elseif ($k == 'location') {
                    // location
                    $v = $this->changelog_format_location_diff($k, $v);
                } elseif ($k == 'masterSection') {
                    // master section change
                    $v = $this->changelog_format_master_section_diff($k, $v);
                } elseif ($k == 'permissions') {
                    // permission change
                    $v = $this->changelog_format_permission_diff($k);
                } elseif ($k == 'nameserverId') {
                    // nameserver index
                    $v = $this->changelog_format_ns_diff($k, $v);
                }

                // make booleans
                $v = $this->changelog_make_booleans($k, $v);
                // set log
                if ($k !== 'id') {
                    $log["$k"] = $this->object_old[$k]." => $v";
                }
            }
        }

        // result
        return $log;
    }

    /**
     * Removes unneeded values from changelog based on log type
     *
     * @return void
     */
    private function changelog_unset_unneeded_values()
    {
        // remove ip address fields
        if ($this->object_type == 'ip_addr') {
            unset(
                $this->object_new['subnet'],
                $this->object_new['type'],
                $this->object_new['ip_addr_old'],
                $this->object_new['nostrict'],
                $this->object_new['start'],
                $this->object_new['stop'],
                $this->object_new['ip'],
                $this->object_new['subnetvlan'],
                $this->object_new['addressId']
            );
            unset(
                $this->object_old['subnet'],
                $this->object_old['type'],
                $this->object_old['ip_addr_old'],
                $this->object_old['nostrict'],
                $this->object_old['start'],
                $this->object_old['stop'],
                $this->object_old['ip'],
                $this->object_old['subnetvlan'],
                $this->object_old['addressId']
            );
            // remove mac
            if ($this->object_action == 'add') {
                unset($this->object_new['mac_old'], $this->object_new['addressId']);
            }

            // reformat ip
            if (isset($this->object_old['ip_addr'])) {
                $this->object_old['ip_addr'] = $this->Subnets->transform_address($this->object_old['ip_addr'], 'dotted');
            }

            if (isset($this->object_new['ip_addr'])) {
                $this->object_new['ip_addr'] = $this->Subnets->transform_address($this->object_new['ip_addr'], 'dotted');
            }
        } elseif ($this->object_type == 'subnet' || $this->object_type == 'folder') {
            // remove subnet fields
            // remove unneeded values
            unset(
                $this->object_new['subnetId'],
                $this->object_new['vrfIdOld'],
                $this->object_new['permissions'],
                $this->object_new['state'],
                $this->object_new['ip']
            );
            unset(
                $this->object_old['subnetId'],
                $this->object_old['vrfIdOld'],
                $this->object_old['permissions'],
                $this->object_old['state'],
                $this->object_old['ip']
            );

            // folder
            if ($this->object_type == 'folder') {
                unset(
                    $this->object_new['linked_subnet'],
                    $this->object_new['firewallAddressObject'],
                    $this->object_new['vrfId'],
                    $this->object_new['allowRequests'],
                    $this->object_new['vlanId'],
                    $this->object_new['showName'],
                    $this->object_new['device'],
                    $this->object_new['pingSubnet'],
                    $this->object_new['discoverSubnet'],
                    $this->object_new['DNSrecursive'],
                    $this->object_new['DNSrecords'],
                    $this->object_new['nameserverId'],
                    $this->object_new['scanAgent'],
                    $this->object_new['isFull'],
                    $this->object_new['isPool'],
                    $this->object_new['threshold'],
                    $this->object_new['lastScan'],
                    $this->object_new['lastDiscovery']
                );
                unset(
                    $this->object_old['linked_subnet'],
                    $this->object_old['firewallAddressObject'],
                    $this->object_old['vrfId'],
                    $this->object_old['allowRequests'],
                    $this->object_old['vlanId'],
                    $this->object_old['showName'],
                    $this->object_old['device'],
                    $this->object_old['pingSubnet'],
                    $this->object_old['discoverSubnet'],
                    $this->object_old['DNSrecursive'],
                    $this->object_old['DNSrecords'],
                    $this->object_old['nameserverId'],
                    $this->object_old['scanAgent'],
                    $this->object_old['isFull'],
                    $this->object_old['isPool'],
                    $this->object_old['threshold'],
                    $this->object_old['lastScan'],
                    $this->object_old['lastDiscovery']
                );
            }

            // if section does not change
            if (isset($this->object_new['sectionId']) && isset($this->object_new['sectionIdNew']) && $this->object_new['sectionId'] == $this->object_new['sectionIdNew']) {
                unset($this->object_new['sectionIdNew']);
            } else {
                $this->object_old['sectionIdNew'] = $this->object_old['sectionId'] ?? null;
            }

            // transform subnet to IP address format
            if (isset($this->object_new['subnet']) && ! is_blank($this->object_new['subnet'])) {
                $this->object_new['subnet'] = $this->Subnets->transform_address($this->object_new['subnet'], 'dotted');
            }

            if (isset($this->object_old['subnet']) && ! is_blank($this->object_old['subnet'])) {
                $this->object_old['subnet'] = $this->Subnets->transform_address($this->object_old['subnet'], 'dotted');
            }

            // remove subnet/mask for folders
            if (@$this->object_new['isFolder'] == '1') {
                unset($this->object_new['subnet'], $this->object_new['mask']);
            }

            if (@$this->object_old['isFolder'] == '1') {
                unset($this->object_old['subnet'], $this->object_old['mask']);
            }
        } elseif ($this->object_type == 'section') {
            // remove order fields
            unset($this->object_old['order']);
        }

        // common
        unset($this->object_new['action']);
        unset($this->object_new['editDate'], $this->object_old['editDate']);
        unset($this->object_new['csrf_cookie']);
    }

    /**
     * Formats tag from int to nam.
     *
     * @param  string  $k
     * @param  mixed  $v
     * @return mixed
     */
    private function changelog_format_tag_diff($k, $v)
    {
        if (isset($this->object_old[$k])) {
            $this->object_old[$k] = $this->Addresses->address_type_index_to_type($this->object_old[$k]);
        }

        return $this->Addresses->address_type_index_to_type($v);
    }

    /**
     * Formats section if change
     *
     * @param  string  $k
     * @param  mixed  $v
     * @return mixed
     */
    private function changelog_format_section_diff($k, $v)
    {
        // get old and new device
        if (isset($this->object_old[$k]) && $this->object_old[$k] != 'NULL') {
            $section = $this->Sections->fetch_section('id', $this->object_old[$k]);
            $this->object_old[$k] = $section->name.' (id '.$section->id.')';
        }

        if ($v != 'NULL') {
            $section = $this->Sections->fetch_section('id', $v);
            if (is_object($section)) {
                $v = $section->name.' (id '.$section->id.')';
            }
        }

        // result
        return $v;
    }

    /**
     * Formats master subnet if change
     *
     * @param  string  $k
     * @param  mixed  $v
     * @return string
     */
    private function changelog_format_master_subnet_diff($k, $v)
    {
        // Old root or not
        if (isset($this->object_old[$k])) {
            if ($this->object_old[$k] == 0) {
                $this->object_old[$k] = _('Root');
            } else {
                $subnet = $this->Subnets->fetch_subnet('id', $this->object_old[$k]);
                if (is_object($subnet)) {
                    $this->object_old[$k] = ! is_blank($subnet->description) ? $this->Subnets->transform_address($subnet->subnet, 'dotted')."/$subnet->mask [$subnet->description]" : $this->Subnets->transform_address($subnet->subnet, 'dotted').'/'.$subnet->mask;
                    $this->object_old[$k] .= ' (id '.$subnet->id.')';
                }
            }
        }

        // New root or not
        if ($v == 0) {
            $v = _('Root');
        } else {
            $subnet = $this->Subnets->fetch_subnet('id', $v);
            $v = ! is_blank($subnet->description) ? $this->Subnets->transform_address($subnet->subnet, 'dotted')."/$subnet->mask [$subnet->description]" : $this->Subnets->transform_address($subnet->subnet, 'dotted').'/'.$subnet->mask;
            $v .= ' (id '.$subnet->id.')';
        }

        // result
        return $v;
    }

    /**
     * Format device if change
     *
     * @param  string  $k
     * @param  mixed  $v
     * @return mixed
     */
    private function changelog_format_device_diff($k, $v)
    {
        // old none
        if (is_null($this->object_old) || ! isset($this->object_old[$k]) || $this->object_old[$k] == 0) {
            $this->object_old[$k] = _('None');
        } elseif ($this->object_old[$k] != 'NULL') {
            $dev = $this->Tools->fetch_object('devices', 'id', $this->object_old[$k]);
            if (is_object($dev)) {
                $this->object_old[$k] = $dev->hostname;
            }
        }

        // new none
        if ($v == 0) {
            $v = _('None');
        }

        if ($v != 'NULL') {
            $dev = $this->Tools->fetch_object('devices', 'id', $v);
            if (is_object($dev)) {
                $v = $dev->hostname;
            }
        }

        // result
        return $v;
    }

    /**
     * Format vlan if change
     *
     * @param  string  $k
     * @param  mixed  $v
     * @return mixed
     */
    private function changelog_format_vlan_diff($k, $v)
    {
        // old none
        if (is_null($this->object_old) || ! isset($this->object_old[$k]) || $this->object_old[$k] == 0) {
            $this->object_old[$k] = _('None');
        } elseif ($this->object_old[$k] != 'NULL') {
            $vlan = $this->Tools->fetch_object('vlans', 'vlanId', $this->object_old[$k]);
            if (is_object($vlan)) {
                $this->object_old[$k] = $vlan->name." [$vlan->number]";
            }
        }

        // new none
        if ($v == 0) {
            $v = _('None');
        } elseif ($v != 'NULL') {
            $vlan = $this->Tools->fetch_object('vlans', 'vlanId', $v);
            if (is_object($vlan)) {
                $v = $vlan->name." [$vlan->number]";
            }
        }

        // result
        return $v;
    }

    /**
     * Format vrf if change
     *
     * @param  string  $k
     * @param  mixed  $v
     * @return mixed
     */
    private function changelog_format_vrf_diff($k, $v)
    {
        // old none
        if (is_null($this->object_old) || ! isset($this->object_old[$k]) || $this->object_old[$k] == 0) {
            $this->object_old[$k] = _('None');
        } elseif ($this->object_old[$k] != 'NULL') {
            $vrf = $this->Tools->fetch_object('vrf', 'vrfId', $this->object_old[$k]);
            if (is_object($vrf)) {
                $this->object_old[$k] = $vrf->name." [$vrf->description]";
            }
        }

        // new none
        if ($v == 0) {
            $v = _('None');
        } elseif ($v != 'NULL') {
            $vrf = $this->Tools->fetch_object('vrf', 'vrfId', $v);
            if (is_object($vrf)) {
                $v = $vrf->name." [$vrf->description]";
            }
        }

        // result
        return $v;
    }

    /**
     * Format NS if change
     *
     * @param  string  $k
     * @param  mixed  $v
     * @return mixed
     */
    private function changelog_format_ns_diff($k, $v)
    {
        // old none
        if (is_null($this->object_old) || ! isset($this->object_old[$k]) || $this->object_old[$k] == 0) {
            $this->object_old[$k] = _('None');
        } elseif ($this->object_old[$k] != 'NULL') {
            $ns = $this->Tools->fetch_object('nameservers', 'id', $this->object_old[$k]);
            if (is_object($ns)) {
                $this->object_old[$k] = $ns->name.' ['.$ns->namesrv1.']';
            }
        }

        // new none
        if ($v == 0) {
            $v = _('None');
        } elseif ($v != 'NULL') {
            $ns = $this->Tools->fetch_object('nameservers', 'id', $v);
            if (is_object($ns)) {
                $v = $ns->name.' ['.$ns->namesrv1.']';
            }
        }

        // result
        return $v;
    }

    /**
     * Format location change
     *
     * @param  string  $k
     * @param  mixed  $v
     * @return mixed
     */
    private function changelog_format_location_diff($k, $v)
    {
        // old none
        if (is_null($this->object_old) || ! isset($this->object_old[$k]) || $this->object_old[$k] == 0) {
            $this->object_old[$k] = _('None');
        } elseif ($this->object_old[$k] != 'NULL') {
            $location = $this->Tools->fetch_object('locations', 'id', $this->object_old[$k]);
            if (is_object($location)) {
                $this->object_old[$k] = ! is_blank($location->description) ? $location->name." [$location->description]" : $location->name;
            }
        }

        // new none
        if ($v == 0) {
            $v = _('None');
        } elseif ($v != 'NULL') {
            $location = $this->Tools->fetch_object('locations', 'id', $v);
            if (is_object($location)) {
                $v = ! is_blank($location->description) ? $location->name." [$location->description]" : $location->name;
            }
        }

        // result
        return $v;
    }

    /**
     * Format master section ifchange
     *
     * @param  string  $k
     * @param  mixed  $v
     * @return mixed
     */
    private function changelog_format_master_section_diff($k, $v)
    {
        // old root
        if (is_null($this->object_old) || ! isset($this->object_old[$k]) || $this->object_old[$k] == 0) {
            $this->object_old[$k] = _('Root');
        } else {
            $section = $this->Sections->fetch_section('id', $this->object_old[$k]);
            $this->object_old[$k] = $section->name;
        }

        // new root
        if ($v == 0) {
            return _('Root');
        }

        $section = $this->Sections->fetch_section('id', $v);

        return $section->name;
    }

    /**
     * Format permissions on change - EDIT
     *
     * @param  string  $k
     * @return string
     */
    private function changelog_format_permission_diff($k)
    {
        // get old and compare
        if (isset($this->object_new['permissions'])) {
            $this->object_new['permissions'] = db_json_decode(str_replace('\\', '', (string) $this->object_new['permissions']), true);      // Remove /
        }

        if (isset($this->object_old['permissions'])) {
            $this->object_old['permissions'] = db_json_decode(str_replace('\\', '', (string) $this->object_old['permissions']), true);      // Remove /
        }

        // Get all groups:
        $groups = (array) $this->Tools->fetch_all_objects('userGroups', 'g_id');
        // rekey
        $out = [];
        foreach ($groups as $g) {
            $out[$g->g_id]['g_name'] = $g->g_name;
        }

        $groups = $out;

        // loop
        $val = [];
        if (is_array($this->object_new['permissions'])) {
            foreach ($this->object_new['permissions'] as $group_id => $p) {
                $val[] = $groups[$group_id]['g_name'].' : '.$this->Subnets->parse_permissions($p);
            }
        }

        $this->object_old[$k] = '';

        // result
        return implode(' ; ', $val);
    }

    /**
     * Make true / false from 0/1
     *
     * @param  mixed  $k
     * @param  mixed  $v
     * @return mixed
     */
    private function changelog_make_booleans($k, $v)
    {
        // init
        $keys = [];
        // list of keys to be changed per object
        $keys['section'] = ['strictMode', 'showVLAN', 'showVRF', 'showSupernetOnly'];
        $keys['subnet'] = ['allowRequests', 'showName', 'pingSubnet', 'discoverSubnet', 'resolveDNS', 'DNSrecursive', 'DNSrecords', 'isFull', 'isPool'];
        $keys['ip_addr'] = ['is_gateway', 'excludePing', 'PTRignore'];

        // check
        if (array_key_exists((string) $this->object_type, $keys)) {
            if (in_array($k, $keys[$this->object_type])) {
                if ($v == '0') {
                    $this->object_old[$k] = 'True';

                    return 'False';
                }

                $this->object_old[$k] = 'False';

                return 'True';
            }

            return $v;
        }

        return $v;
    }

    /**
     * Format permission on permission only change
     *
     * @return array
     */
    private function changelog_format_permission_change()
    {
        // get old and compare
        $this->object_new['permissions_change'] = db_json_decode(str_replace('\\', '', (string) $this->object_new['permissions_change']), true);        // Remove /

        // Get all groups:
        $groups = (array) $this->Tools->fetch_all_objects('userGroups', 'g_id');
        // rekey
        $out = [];
        $log = [];

        foreach ($groups as $g) {
            // save
            $out[$g->g_id]['g_name'] = $g->g_name;
        }

        $groups = $out;

        // reformat
        if ($this->object_new['permissions_change'] != 'null') {
            $new_permissions = db_json_decode($this->object_new['permissions_change']);
            foreach ($new_permissions as $group_id => $p) {
                $log['Permissions'] .= '<br>'.$groups[$group_id]['g_name'].' : '.$this->Subnets->parse_permissions($p);
            }
        }

        // result
        return $log;
    }

    /**
     * fetches all changelogs
     *
     * @param  bool  $filter
     * @param  mixed  $expr
     * @param  int  $limit  (default: 100)
     * @return array|false
     */
    public function fetch_all_changelogs($filter, $expr, $limit = 100)
    {
        // limit check
        if (! is_numeric($limit)) {
            $this->Result->die('danger', _('Invalid limit'));

            return false;
        }

        // begin query
        $subquery_filter1 = '';
        $subquery_filter2 = '';
        if ($filter) {
            /* replace * with % */
            if (substr((string) $expr, 0, 1) == '*') {
                $expr[0] = '%';
            }

            if (substr((string) $expr, -1, 1) == '*') {
                $expr = substr_replace($expr, '%', -1);
            }

            if (substr((string) $expr, 0, 1) != '*' && substr((string) $expr, -1, 1) != '*') {
                $expr = '%'.$expr.'%';
            }

            $subquery_filter1 = 'AND (`coid`=:expr or `ctype`=:expr or `real_name` like :expr or `cdate` like :expr or `cdiff` like :expr or INET_NTOA(`ip_addr`) like :expr)';
            $subquery_filter2 = 'AND (`coid`=:expr or `ctype`=:expr or `real_name` like :expr or `cdate` like :expr or `cdiff` like :expr)';
        }

        $query = "
                    select * from (
                    (select `cid`, `coid`,`ctype`,`real_name`,`caction`,`cresult`,`cdate`,`cdiff`,`ip_addr`,'mask',`sectionId`,`subnetId`,`ipaddresses`.`id` as `tid`,`users`.`id` as `userid`,`subnets`.`isFolder` as `isFolder`,`subnets`.`description` as `sDescription`
                    FROM `changelog`
                    LEFT JOIN `users` ON `users`.`id`=`changelog`.`cuser`
                    LEFT JOIN `ipaddresses` ON `changelog`.`coid`=`ipaddresses`.`id`
                    LEFT JOIN `subnets` ON `subnets`.`id`=`ipaddresses`.`subnetId`
                    where `changelog`.`ctype` = 'ip_addr'
                    $subquery_filter1
                    order by `cid` desc limit $limit)

                    union all

                    (select `cid`, `coid`,`ctype`,`real_name`,`caction`,`cresult`,`cdate`,`cdiff`,`subnet`,`mask`,`sectionId`,'subnetId',`subnets`.`id` as `tid`,`users`.`id` as `userid`,`subnets`.`isFolder` as `isFolder`,`subnets`.`description` as `sDescription`
                    FROM `changelog`
                    LEFT JOIN `users` ON `users`.`id`=`changelog`.`cuser`
                    LEFT JOIN `subnets` ON `subnets`.`id`=`changelog`.`coid`
                    where `changelog`.`ctype` = 'subnet'
                    $subquery_filter2
                    order by `cid` desc limit $limit)

                    union all

                    (select `cid`, `coid`,`ctype`,`real_name`,`caction`,`cresult`,`cdate`,`cdiff`,`name` ,'empty','empty','empty',`sections`.`id` as `tid`,`users`.`id` as `userid`,'empty',`sections`.`description` as `sDescription`
                    FROM `changelog`
                    LEFT JOIN `users` ON `users`.`id`=`changelog`.`cuser`
                    LEFT JOIN `sections` ON `sections`.`id`=`changelog`.`coid`
                    where `changelog`.`ctype` = 'section'
                    $subquery_filter2
                    order by `cid` desc limit $limit)

                    ) as `ips` order by `cid` desc limit $limit;";

        // fetch
        try {
            $logs = $this->Database->getObjectsQuery('changelog', $query, $filter ? ['expr' => $expr] : null);
        } catch (Exception $exception) {
            $this->Result->warn('danger', $exception->getMessage());

            return false;
        }

        // return results
        return $logs;
    }

    /**
     * fetches single changelog
     *
     * @param  int  $id
     * @return object|false
     */
    public function fetch_changelog($id)
    {
        // limit check
        if (! is_numeric($id)) {
            $this->Result->die('danger', _('Invalid ID'));

            return false;
        }

        // set query
        $query = "select * from (
                    select `cid`, `coid`,`ctype`,`real_name`,`caction`,`cresult`,`cdate`,`cdiff`,`ip_addr`,'mask',`sectionId`,`subnetId`,`ipaddresses`.`id` as `tid`,`users`.`id` as `userid`,`subnets`.`isFolder` as `isFolder`,`subnets`.`description` as `sDescription`
                    FROM `changelog`
                    LEFT JOIN `users` ON `users`.`id`=`changelog`.`cuser`
                    LEFT JOIN `ipaddresses` ON `changelog`.`coid`=`ipaddresses`.`id`
                    LEFT JOIN `subnets` ON `subnets`.`id`=`ipaddresses`.`subnetId`
                    where `changelog`.`ctype` = 'ip_addr' and `changelog`.`cid` = :id

                    union all

                    select `cid`, `coid`,`ctype`,`real_name`,`caction`,`cresult`,`cdate`,`cdiff`,`subnet`,`mask`,`sectionId`,'subnetId',`subnets`.`id` as `tid`,`users`.`id` as `userid`,`subnets`.`isFolder` as `isFolder`,`subnets`.`description` as `sDescription`
                    FROM `changelog`
                    LEFT JOIN `users` ON `users`.`id`=`changelog`.`cuser`
                    LEFT JOIN `subnets` ON `subnets`.`id`=`changelog`.`coid`
                    where `changelog`.`ctype` = 'subnet' and `changelog`.`cid` = :id

                    union all

                    select `cid`, `coid`,`ctype`,`real_name`,`caction`,`cresult`,`cdate`,`cdiff`,`name` ,'empty','empty','empty',`sections`.`id` as `tid`,`users`.`id` as `userid`,'empty',`sections`.`description` as `sDescription`
                    FROM `changelog`
                    LEFT JOIN `users` ON `users`.`id`=`changelog`.`cuser`
                    LEFT JOIN `sections` ON `sections`.`id`=`changelog`.`coid`
                    where `changelog`.`ctype` = 'section' and `changelog`.`cid` = :id
                ) as `ips`  order by `cid` desc limit 1;";
        // fetch
        try {
            $logs = $this->Database->getObjectQuery('changelog', $query, ['id' => $id]);
        } catch (Exception $exception) {
            $this->Result->warn('danger', $exception->getMessage());

            return false;
        }

        // return results
        return $logs;
    }

    /**
     * Fetches changelog for addresses in subnet for all slave subnets
     *
     * @param  mixed  $subnetId
     * @param  int  $limit  (default: 50)
     * @return void
     */
    public function fetch_subnet_addresses_changelog_recursive($subnetId, $limit = 50)
    {
        // get all addresses ids
        $ips = [];
        if (! is_object($this->Addresses)) {
            $this->Addresses = new Addresses($this->Database);
        }

        $ips = $this->Addresses->fetch_subnet_addresses_recursive($subnetId, false);

        // fetch changelog for IPs
        if (count($ips) > 0) {
            // query
            $query = 'select
                        `u`.`real_name`,`o`.`id`,`o`.`ip_addr`,`o`.`description`,`o`.`id`,`o`.`subnetId`,`c`.`caction`,`c`.`cresult`,`c`.`cdate`,`c`.`cdiff`
                        from `changelog` as `c`
                        left join `users` as `u` on `c`.`cuser` = `u`.`id`
                        join `ipaddresses` as `o` on `c`.`coid`=`o`.`id`
                        where (';

            $args = [];
            foreach ($ips as $ip) {
                $query .= '`c`.`coid` = ? or ';
                $args[] = $ip->id;
            }

            $query = substr($query, 0, -3);
            $query .= ") and `c`.`ctype` = 'ip_addr' order by `c`.`cid` desc limit $limit;";

            // fetch
            try {
                $logs = $this->Database->getObjectsQuery('changelog', $query, array_filter($args));
            } catch (Exception $e) {
                $this->Result->warn('danger', $e->getMessage());

                return false;
            }

            // return result
            return $logs;
        }

        return false;
    }

    /**
     * fetch changelog entries for specified type entry
     *
     * @param  string  $object_type  ('ip_addr','subnet','section')
     * @param  string  $coid  (objectId from ctype definition)
     * @param  bool  $long  (default: false)
     * @param  int  $limit  (default: 50)
     * @return array|false
     */
    public function fetch_changlog_entries($object_type, $coid, $long = false, $limit = 50)
    {
        // limit check
        if (! is_numeric($limit)) {
            $this->Result->die('danger', _('Invalid limit'));

            return false;
        }

        // change ctype to match table
        switch ($object_type) {
            // ip
            case 'ip_addr':
                $object_typeTable = 'ipaddresses';
                break;
                // section
            case 'section':
                $object_typeTable = 'sections';
                break;
                // subnet
            case 'subnet':
                $object_typeTable = 'subnets';
                break;
                // error
            default:
                $this->Result->die('danger', _('Invalid object type'));

                return false;
        }

        // query
        if ($long) {
            $query = "select *
                        from `changelog` as `c`
                        left join `users` as `u` on `c`.`cuser` = `u`.`id`
                        join `$object_typeTable` as `o` on `c`.`coid`=`o`.`id`
                        where `c`.`coid` = ? and `c`.`ctype` = ? order by `c`.`cid` desc limit $limit;";
        } else {
            $query = "select *
                        from `changelog` as `c`
                        left join `users` as `u` on `c`.`cuser` = `u`.`id`
                        where `c`.`coid` = ? and `c`.`ctype` = ? order by `c`.`cid` desc limit $limit;";
        }

        // fetch
        try {
            $logs = $this->Database->getObjectsQuery('changelog', $query, [$coid, $object_type]);
        } catch (Exception $exception) {
            $this->Result->warn('danger', $exception->getMessage());

            return false;
        }

        // return result
        return $logs;
    }

    /**
     * Fetches changelog entries for all slave subnets recursive
     *
     * @param  mixed  $subnetId
     * @param  int  $limit  (default: 50)
     * @return void
     */
    public function fetch_subnet_slaves_changlog_entries_recursive($subnetId, $limit = 50)
    {
        // limit check
        if (! is_numeric($limit)) {
            $this->Result->die('danger', _('Invalid limit'));

            return false;
        }

        // $subnetId check
        if (! is_numeric($subnetId)) {
            $this->Result->die('danger', _('Invalid subnet Id'));

            return false;
        }

        // fetch all slave subnet ids
        if (! is_object($this->Subnets)) {
            $this->Subnets = new Subnets($this->Database);
        }

        $this->Subnets->reset_subnet_slaves_recursive();
        $this->Subnets->fetch_subnet_slaves_recursive($subnetId);
        // remove master subnet ID
        if (! is_null($this->Subnets->slaves)) {
            $key = array_search($subnetId, $this->Subnets->slaves);
            unset($this->Subnets->slaves[$key]);
            $this->Subnets->slaves = array_unique($this->Subnets->slaves);

            // if some slaves are present get changelog
            if (count($this->Subnets->slaves) > 0) {
                if (! isset($args)) {
                    $args = [];
                }

                // set query
                $query = 'select
                            `u`.`real_name`,`o`.`sectionId`,`o`.`subnet`,`o`.`mask`,`o`.`isFolder`,`o`.`description`,`o`.`id`,`c`.`caction`,`c`.`cresult`,`c`.`cdate`,`c`.`cdiff`  from `changelog` as `c`
                            left join `users` as `u` on `c`.`cuser` = `u`.`id`
                            join `subnets` as `o` on `c`.`coid`=`o`.`id`
                            where (';
                foreach ($this->Subnets->slaves as $slaveId) {

                    $query .= '`c`.`coid` = ? or ';
                    $args[] = $slaveId;                         // set keys
                }

                $query = substr($query, 0, -3);
                $query .= ") and `c`.`ctype` = 'subnet' order by `c`.`cid` desc limit $limit;";

                // fetch
                try {
                    $logs = $this->Database->getObjectsQuery('changelog', $query, $args);
                } catch (Exception $e) {
                    $this->Result->warn('danger', $e->getMessage());

                    return false;
                }

                // return result
                return $logs;
            }
        } else {
            return false;
        }
    }

    /**
     *  @changelog mail methods
     *  --------------------------------
     */

    /**
     * Send mail on new changelog
     *
     * @param  string  $changelog
     * @return bool
     */
    public function changelog_send_mail($changelog)
    {

        // initialize tools class
        if (! is_object($this->Tools)) {
            $this->Tools = new Tools($this->Database);
        }

        // set object
        $obj_details = $this->object_action == 'add' ? $this->object_new : $this->object_old;
        $obj_details = array_merge(['id' => null, 'name' => null, 'description' => null, 'subnet' => null, 'ip_addr' => null, 'mask' => null, 'hostname' => null], (array) $obj_details);

        // change ip_addr
        $this->object_type = str_replace('ip_addr', 'address', (string) $this->object_type);
        $this->object_type = str_replace('ip_range', 'address range', (string) $this->object_type);

        // folder
        if (
            (isset($this->object_new['isFolder']) && $this->object_new['isFolder'] == '1') ||
            (isset($this->object_old['isFolder']) && $this->object_old['isFolder'] == '1')
        ) {
            $this->object_type = 'folder';
        }

        // set subject
        $subject = '';
        if ($this->object_action == 'add') {
            $subject = ucwords($this->object_type).' create notification';
        } elseif ($this->object_action == 'edit') {
            $subject = ucwords($this->object_type).' change notification';
        } elseif ($this->object_action == 'delete') {
            $subject = ucwords($this->object_type).' delete notification';
        }

        // if address we need subnet details !
        // the changelog diff does not always carry the subnet id (eg. resolved hostname)
        $address_subnet = [];
        $subnet_id = $this->object_orig['subnetId'] ?? ($obj_details['subnetId'] ?? null);
        if ($this->object_type == 'address') {
            if (is_null($subnet_id) && ! is_null($obj_details['id'])) {
                $address_row = $this->Tools->fetch_object('ipaddresses', 'id', $obj_details['id']);
                $subnet_id = is_object($address_row) ? $address_row->subnetId : null;
            }

            $address_subnet = (array) $this->Tools->fetch_object('subnets', 'id', $subnet_id);
        }

        // set object details
        $details = '';
        if ($this->object_type == 'section') {
            $details = "<a style='font-family:Helvetica, Verdana, Arial, sans-serif; font-size:12px;color:#a0ce4e;' href='".$this->createURL().create_link('subnets', $obj_details['id'])."'>".$obj_details['name'].'('.$obj_details['description'].') - id '.$obj_details['id'].'</a>';
        } elseif ($this->object_type == 'subnet') {
            $details = "<a style='font-family:Helvetica, Verdana, Arial, sans-serif; font-size:12px;color:#a0ce4e;' href='".$this->createURL().create_link('subnets', $this->object_orig['sectionId'], $obj_details['id'])."'>".$this->Subnets->transform_address($obj_details['subnet'], 'dotted').'/'.$obj_details['mask'].' ('.$obj_details['description'].') - id '.$obj_details['id'].'</a>';
        } elseif ($this->object_type == 'folder') {
            $details = "<a style='font-family:Helvetica, Verdana, Arial, sans-serif; font-size:12px;color:#a0ce4e;' href='".$this->createURL().create_link('folder', $this->object_orig['sectionId'], $obj_details['id'])."'>".$obj_details['description'].' - id '.$obj_details['id'].'</a>';
        } elseif ($this->object_type == 'address') {
            // the subnet may have been removed already, or is not part of the changelog diff
            if (isset($address_subnet['sectionId'], $address_subnet['subnet'], $address_subnet['mask'])) {
                $details = "<a style='font-family:Helvetica, Verdana, Arial, sans-serif; font-size:12px;color:#a0ce4e;' href='".$this->createURL().create_link('subnets', $address_subnet['sectionId'], $subnet_id, 'address-details', $obj_details['id'])."'>".$this->Subnets->transform_address($obj_details['ip_addr'], 'dotted').' ( hostname '.$obj_details['hostname'].', subnet: '.$this->Subnets->transform_address($address_subnet['subnet'], 'dotted').'/'.$address_subnet['mask'].')- id '.$obj_details['id'].'</a>';
            } else {
                $details = $this->Subnets->transform_address($obj_details['ip_addr'], 'dotted').' - id '.$obj_details['id'];
            }
        } elseif ($this->object_type == 'address range') {
            $details = $changelog;
        }

        // remove subnet sectionId
        if ($this->object_type == 'subnet' && $this->object_action == 'edit') {
            unset($obj_details['sectionId']);
        }

        // set content
        $content = [];
        $content[] = "<div style='padding:10px;'>";
        $content[] = '<table>';
        $content[] = "<tr><td colspan='2'>$this->mail_font_style<strong>"._('The following change was made on ipam').':</strong></font></td></tr>';
        $content[] = "<tr><td colspan='2'>&nbsp;</td></tr>";
        $content[] = "<tr><td>$this->mail_font_style Object type:</font><td>$this->mail_font_style".ucwords($this->object_type).'</font></td></tr>';
        $content[] = "<tr><td>$this->mail_font_style Object details:</font><td>$this->mail_font_style_href".$details.'</font></td></tr>';
        $content[] = "<tr><td>$this->mail_font_style User:</font><td>$this->mail_font_style".$this->user->real_name.' ('.$this->user->username.')'.'</font></td></tr>';
        $content[] = "<tr><td>$this->mail_font_style Action:</font><td>$this->mail_font_style".$this->object_action.'</font></td></tr>';
        $content[] = "<tr><td>$this->mail_font_style Date:</font><td>$this->mail_font_style".date('Y-m-d H:i:s').'</font></td></tr>';
        $content[] = "<tr><td colspan='2'><hr style='height:0px;border-top:0px;border-bottom:1px solid #ddd;'></td></tr>";
        $content[] = "<tr><td style='vertical-align:top;'>$this->mail_font_style Changes:</td></tr>";
        $content[] = '<td>';
        // add changelog
        $changelog = str_replace("\r\n", '<br>', $changelog);
        $changelog = array_filter(explode('<br>', $changelog));
        $content[] = '<table>';

        foreach ($changelog as $c) {
            // field
            $field = array_pad(explode(':', $c), 2, '');
            $value = array_pad(explode('=>', $field[1]), 2, '');

            // format field
            $field = trim(str_replace(['[', ']'], '', $field[0]));

            // no isFolder
            if ($field !== 'isFolder') {
                // 'address range' (and any custom type) has no mapping table
                $changelog_keys = $this->changelog_keys[$this->object_type] ?? [];
                if (array_key_exists($field, $changelog_keys)) {
                    $field = $changelog_keys[$field];
                }

                $content[] = '<tr>';
                $content[] = "  <td>$this->mail_font_style<strong> $field</strong>: </font></td>";
                $content[] = "  <td>$this->mail_font_style ".trim($value[0]).' </font></td>';
                if ($this->object_action == 'edit') {
                    $content[] = "  <td>$this->mail_font_style => </font></td>";
                    $content[] = "  <td>$this->mail_font_style ".trim($value[1]).' </font></td>';
                }

                $content[] = '</tr>';
            }
        }

        $content[] = '</table>';

        $content[] = '</font></td></tr>';
        $content[] = '</table>';
        $content[] = '</div>';

        // set plain content
        $content_plain = [];
        $content_plain[] = _('Object type').': '.$this->object_type;
        $content_plain[] = _('Object details').': '.strip_tags($details);
        $content_plain[] = _('User').': '.$this->user->real_name.' ('.$this->user->username.')';
        $content_plain[] = _('Action').': '.$this->object_action;
        $content_plain[] = _('Date').': '.date('Y-m-d H:i:s');
        $content_plain[] = "\r\n--------------------\r\n";
        $content_plain[] = implode("\r\n", (array) $changelog);

        // get all admins and check who to end mail to
        // subnets, addresses - send mail to normal users also
        if ($this->object_type == 'subnet' || $this->object_type == 'address') {
            if ($this->object_type == 'subnet') {
                $recipients = $this->changelog_mail_get_recipients($obj_details['id']);
            } else {
                $recipients = $this->changelog_mail_get_recipients($subnet_id);
            }
        } else {
            $recipients = $this->changelog_mail_get_recipients(false);
        }

        if ($recipients === false) {
            return true;
        }

        // try to send
        try {
            // fetch mailer settings
            $mail_settings = $this->Tools->fetch_object('settingsMail', 'id', 1);

            // initialize mailer
            $phpipam_mail = new phpipam_mail($this->settings, $mail_settings);

            // set content
            $content = $phpipam_mail->generate_message(implode("\r\n", $content));
            $content_plain = implode("\r\n", $content_plain);

            $phpipam_mail->Php_mailer->setFrom($mail_settings->mAdminMail, $mail_settings->mAdminName);
            foreach ($recipients as $r) {
                $phpipam_mail->Php_mailer->addAddress(addslashes(trim((string) $r->email)));
            }

            $phpipam_mail->Php_mailer->Subject = $subject;
            $phpipam_mail->Php_mailer->msgHTML($content);
            $phpipam_mail->Php_mailer->AltBody = $content_plain;
            // send
            $phpipam_mail->Php_mailer->send();
        } catch (PHPMailer\PHPMailer\Exception $e) {
            $this->Result->die('danger', _('Mailer Error').': '.$e->errorMessage());
        } catch (Exception $e) {
            $this->Result->die('danger', _('Mailer Error').': '.$e->getMessage());
        }

        // ok
        return true;
    }
}
