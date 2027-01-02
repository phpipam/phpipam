<?php

/**
 * phpIPAM class with common functions, used in all other classes
 *
 * @author: Miha Petkovsek <miha.petkovsek@gmail.com>
 */
class Common_functions
{
    /**
     * from api flag
     *
     * (default value: false)
     *
     * @var bool
     */
    public $api = false;

    /**
     * settings
     *
     * (default value: null)
     *
     * @var mixed
     */
    public $settings;

    /**
     * User object
     *
     * (default value: null)
     *
     * @var User|null
     */
    protected $User;

    /**
     * If Jdon validation error occurs it will be saved here
     *
     * (default value: false)
     *
     * @var bool
     */
    public $json_error = false;

    /**
     * Default font
     *
     * (default value: "<font face='Helvetica, Verdana, Arial, sans-serif' style='font-size:12px)
     *
     * @var string
     */
    public $mail_font_style = "<font face='Helvetica, Verdana, Arial, sans-serif' style='font-size:12px;color:#333;'>";

    /**
     * Default font
     *
     * (default value: "<font face='Helvetica, Verdana, Arial, sans-serif' style='font-size:12px)
     *
     * @var string
     */
    public $mail_font_style_light = "<font face='Helvetica, Verdana, Arial, sans-serif' style='font-size:11px;color:#777;'>";

    /**
     * Default font for links
     *
     * (default value: "<font face='Helvetica, Verdana, Arial, sans-serif' style='font-size:12px)
     *
     * @var string
     */
    public $mail_font_style_href = "<font face='Helvetica, Verdana, Arial, sans-serif' style='font-size:12px;color:#a0ce4e;'>";

    /**
     * Database
     *
     * @var Database_PDO
     */
    protected $Database;

    /**
     * Result
     *
     * @var Result
     */
    public $Result;

    /**
     * Log
     *
     * @var Logging
     */
    public $Log;

    /**
     * Net_IPv4
     *
     * @var Net_IPv4
     */
    protected $Net_IPv4;

    /**
     * Net_IPv6
     *
     * @var Net_IPv6
     */
    protected $Net_IPv6;

    /**
     * (array) IP address types from Addresses object
     *
     * (default value: null)
     *
     * @var mixed
     */
    public $address_types;

    /**
     * NET_DNS object
     *
     * @var Net_DNS2_Resolver
     */
    protected $DNS2;

    /**
     * debugging flag
     *
     * @var bool
     */
    protected $debugging;

    /**
     * Cache mac vendor objects
     *
     * @var array|null
     */
    private $mac_address_vendors;

    /**
     * __construct function
     */
    public function __construct()
    {
        // debugging
        $this->set_debugging(Config::ValueOf('debugging'));
    }

    /**
     *  @version handling
     *  --------------------------------
     */

    /**
     * Compare dotted version numbers 1.21.0 <=> 1.4.10
     *
     * @param  mixed  $verA
     * @param  mixed  $verB
     * @return int
     */
    public function cmp_version_strings($verA, $verB)
    {
        $a = array_pad(explode('.', (string) $verA), 3, 0);
        $b = array_pad(explode('.', (string) $verB), 3, 0);

        if ($a[0] != $b[0]) {
            return $a[0] < $b[0] ? -1 : 1;          // 1.x.y is less than 2.x.y
        }

        if (strcmp((string) $a[1], (string) $b[1]) != 0) {
            return strcmp((string) $a[1], (string) $b[1]); // 1.21.y is less than 1.3.y
        }

        if ($a[2] != $b[2]) {
            return $a[2] < $b[2] ? -1 : 1;          // 1.4.9 is less than 1.4.10
        }

        return 0;
    }

    /**
     * Fetch mysql version info
     *
     * @return string
     */
    public function fetch_mysql_version()
    {
        // fetch
        try {
            $result = $this->Database->getObjectQuery('no_html_escape', "SELECT VERSION() AS 'version';");
        } catch (Exception $exception) {
            return '';
        }

        return is_object($result) ? $result->version : '';
    }

    /**
     *  @general fetch methods
     *  --------------------------------
     */

    /**
     * Fetch all objects from specified table in database
     *
     * @param  mixed  $table
     * @param  mixed  $sortField  (default:id)
     * @param mixed bool (default:true)
     * @return false|array
     */
    public function fetch_all_objects($table = null, $sortField = 'id', $sortAsc = true)
    {
        // null table
        if (is_null($table) || is_blank($table)) {
            return false;
        }

        $cache_key = $this->cache_key($table, $sortField, $sortAsc);

        $cached_item = $this->cache_check('fetch_all_objects', 'id', $cache_key);
        if (is_object($cached_item)) {
            return $cached_item->result;
        }

        // fetch
        try {
            $res = $this->Database->getObjects($table, $sortField, $sortAsc);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // save
        if (is_array($res)) {
            foreach ($res as $r) {
                $this->cache_write($table, null, $r);
            }
        }

        // result
        $result = (is_array($res) && $res != []) ? $res : false;
        $this->cache_write('fetch_all_objects', 'id', (object) ['id' => $cache_key, 'result' => $result]);

        return $result;
    }

    /**
     * Fetches specified object specified table in database
     *
     * @param  mixed  $table
     * @param  mixed  $method
     * @param  mixed  $value
     * @return object|false
     */
    public function fetch_object($table, $method, $value)
    {
        // checks
        if (! is_string($table)) {
            return false;
        }

        if (is_blank($table)) {
            return false;
        }

        if (is_null($method)) {
            return false;
        }

        if (is_null($value)) {
            return false;
        }

        if ($value === 0) {
            return false;
        }

        // null method
        $table = $this->Database->escape($table);
        $method = is_null($method) ? 'id' : $this->Database->escape($method);

        // check cache
        $cached_item = $this->cache_check($table, $method, $value);
        if (is_object($cached_item)) {
            return $cached_item;
        }

        $query = "SELECT * FROM `$table` WHERE `$method` = :method LIMIT 1;";
        try {
            $res = $this->Database->getObjectQuery($table, $query, ['method' => $value]);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // save to cache array
        $this->cache_write($table, $method, $res);

        return is_object($res) ? $res : false;
    }

    /**
     * Fetches multiple objects in specified table in database
     *
     *  doesn't cache
     *
     * @param  mixed  $table
     * @param  mixed  $field
     * @param  mixed  $value
     * @param  string  $sortField  (default: 'id')
     * @param  bool  $sortAsc  (default: true)
     * @param  bool  $like  (default: false)
     * @param  array|mixed  $result_fields  (default: *)
     * @return array|false
     */
    public function fetch_multiple_objects($table, $field, $value, $sortField = 'id', $sortAsc = true, $like = false, $result_fields = '*')
    {
        // null table
        if (is_null($table) || is_blank($table)) {
            return false;
        }

        try {
            $res = $this->Database->findObjects($table, $field, $value, $sortField, $sortAsc, $like, false, $result_fields);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // save to cache
        if ($result_fields === '*' && is_array($res)) { // Only cache objects containing all fields
            foreach ($res as $r) {
                $this->cache_write($table, null, $r);
            }
        }

        // result
        return (is_array($res) && $res != []) ? $res : false;
    }

    /**
     * Count objects in database.
     *
     * @param  mixed  $table
     * @param  mixed  $field
     * @param  mixed  $val  (default: null)
     * @param  bool  $like  (default: false)
     * @return int
     */
    public function count_database_objects($table, $field, $val = null, $like = false)
    {
        // if null
        try {
            $cnt = $this->Database->numObjectsFilter($table, $field, $val, $like);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        return $cnt;
    }

    /**
     * Count all objects in database.
     *
     * @param  string  $table
     * @param  string  $field
     * @return array|false
     */
    public function count_all_database_objects($table, $field)
    {
        try {
            $cnt = $this->Database->getGroupBy($table, $field);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        return $cnt;
    }

    /**
     * Returns table schema information
     *
     * @param  string  $tableName
     * @return array
     */
    public function getTableSchemaByField($tableName)
    {
        $results = [];

        if (! is_string($tableName)) {
            return $results;
        }

        $tableName = $this->Database->escape($tableName);

        $cache_key = $this->cache_key($tableName);

        $cached_item = $this->cache_check('getTableSchemaByField', 'id', $cache_key);
        if (is_object($cached_item)) {
            return $cached_item->result;
        }

        try {
            $query = 'SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?;';
            $schema = $this->Database->getObjectsQuery('no_html_escape', $query, [$this->Database->dbname, $tableName]);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return $results;
        }

        if (is_array($schema)) {
            foreach ($schema as $col) {
                $results[$col->COLUMN_NAME] = $col;
            }
        }

        $this->cache_write('getTableSchemaByField', 'id', (object) ['id' => $cache_key, 'result' => $results]);

        return $results;
    }

    /**
     * Get all admins that are set to receive changelog
     *
     * @param  bool|mixed  $subnetId
     * @return array|false
     */
    public function changelog_mail_get_recipients($subnetId = false)
    {
        // fetch all users with mailNotify
        $notification_users = $this->fetch_multiple_objects('users', 'mailChangelog', 'Yes', 'id', true);
        // recipients array
        $recipients = [];
        // any ?
        if (is_array($notification_users)) {
            if (count($notification_users) > 0) {
                // if subnetId is set check who has permissions
                if (isset($subnetId)) {
                    foreach ($notification_users as $u) {
                        // inti object
                        $Subnets = new Subnets($this->Database);
                        // check permissions
                        $subnet_permission = $Subnets->check_permission($u, $subnetId);
                        // if 3 than add
                        if ($subnet_permission == 3) {
                            $recipients[] = $u;
                        }
                    }
                } else {
                    foreach ($notification_users as $u) {
                        if ($u->role == 'Administrator') {
                            $recipients[] = $u;
                        }
                    }
                }
            }

            return count($recipients) > 0 ? $recipients : false;
        }

        return false;
    }

    /**
     * fetches settings from database
     *
     * @return object|false
     */
    public function get_settings()
    {
        if (is_object($this->settings)) {
            return $this->settings;
        }

        // fetch_object results are cached in $Database->cache.
        $settings = new Params($this->fetch_object('settings', 'id', 1));

        if (! is_object($settings)) {
            return false;
        }

        // default dbversion for older releases
        if (! property_exists($settings, 'dbversion')) {
            $settings->dbversion = 0;
        }

        // save
        $this->settings = $settings;

        return $this->settings;
    }

    /**
     * Current session user.
     * The User object is created only once per object, and only if it is really needed.
     *
     * @return mixed
     */
    protected function get_session_user()
    {
        if (! isset($this->User)) {
            $this->User = new User($this->Database);
        }

        return $this->User->user;
    }

    /**
     * Discard every cached read result.
     *
     * @return void
     */
    public function cache_reset()
    {
        if (is_object($this->Database)) {
            $this->Database->reset_cache();
        }
    }

    /**
     * Build a cache key from the values a cached result was derived from.
     *
     * @param  mixed  $parts
     * @return string
     */
    protected function cache_key(...$parts)
    {
        $key = (string) json_encode($parts);

        return openssl_digest($key, 'sha256', false);
    }

    /**
     * Write result to cache.
     *
     * @param  string  $table
     * @param  string  $identifier
     * @param  mixed  $object
     * @return void
     */
    protected function cache_write($table, $identifier, $object)
    {
        if (! is_object($object)) {
            return;
        }

        // Exclude exceptions from caching
        if ($this->cache_check_exceptions($table)) {
            return;
        }

        if (is_null($identifier)) {
            $identifier = $this->cache_set_identifier($table);
        }

        if (! property_exists($object, $identifier)) {
            return;
        }

        $id = $object->{$identifier};
        if (is_null($id)) {
            return;
        }

        // add ip ?
        $ip_check = $this->cache_check_add_ip($table);
        if ($ip_check !== false) {
            $object->ip = $this->transform_address($object->{$ip_check}, 'dotted');
        }

        // save
        $this->Database->cache[$table][$identifier][$id] = clone $object;
    }

    /**
     * Check if caching is not needed
     *
     * @param  mixed  $table
     * @return bool
     */
    protected function cache_check_exceptions($table)
    {
        $exceptions = [
            'firewallZoneSubnet' => 1,
            'circuitsLogicalMapping' => 1,
            'php_sessions' => 1];

        // check
        return isset($exceptions[$table]);
    }

    /**
     * Check if ip is to be added to result
     *
     * @param  mixed  $table
     * @return bool|mixed
     */
    protected function cache_check_add_ip($table)
    {
        $ip_tables = ['subnets' => 'subnet', 'ipaddresses' => 'ip_addr'];

        // check
        return array_key_exists((string) $table, $ip_tables) ? $ip_tables[$table] : false;
    }

    /**
     * Set identifier for table - exceptions.
     *
     * @param  string  $table
     * @return string
     */
    protected function cache_set_identifier($table)
    {
        // Tables with different primary keys
        $mapings = [
            'api' => 'app_id',
            'userGroups' => 'g_id',
            'lang' => 'l_id',
            'vlans' => 'vlanId',
            'vrf' => 'vrfId',
            'changelog' => 'cid',
            'widgets' => 'wid',
            'deviceTypes' => 'tid',
            'nominatim_cache' => 'sha256'];

        return $mapings[$table] ?? 'id';
    }

    /**
     * Checks if object already exists in cache..
     *
     * @param  string  $table
     * @param  string  $identifier
     * @param  mixed  $id
     * @return object|false
     */
    protected function cache_check($table, $identifier, $id)
    {
        // check if cache is already set, otherwise return false
        if (isset($this->Database->cache[$table][$identifier][$id])) {
            return clone $this->Database->cache[$table][$identifier][$id];
        }

        return false;
    }

    /**
     * Sets debugging
     *
     * @param  bool  $debug  (default: false)
     * @return bool
     */
    public function set_debugging($debug = false)
    {
        $this->debugging = $debug == true;
    }

    /**
     * Gets debugging
     *
     * @return bool
     */
    public function get_debugging()
    {
        return $this->debugging;
    }

    /**
     * Initializes PEAR Net IPv4 object
     *
     * @return void
     */
    public function initialize_pear_net_IPv4()
    {
        // initialize NET object
        if (! is_object($this->Net_IPv4)) {
            require_once __DIR__.'/../PEAR/Net/IPv4.php';
            // initialize object
            $this->Net_IPv4 = new Net_IPv4;
        }
    }

    /**
     * Initializes PEAR Net IPv6 object
     *
     * @return void
     */
    public function initialize_pear_net_IPv6()
    {
        // initialize NET object
        if (! is_object($this->Net_IPv6)) {
            require_once __DIR__.'/../PEAR/Net/IPv6.php';
            // initialize object
            $this->Net_IPv6 = new Net_IPv6;
        }
    }

    /**
     * Initializes PEAR Net IPv6 object
     *
     * @return void
     */
    public function initialize_pear_net_DNS2()
    {
        // initialize NET object
        if (! is_object($this->DNS2)) {
            require_once __DIR__.'/../PEAR/Net/DNS2.php';
            // initialize object
            $this->DNS2 = new Net_DNS2_Resolver(['timeout' => 2]);
        }
    }

    /**
     * Strip tags from array or field to protect from XSS
     *
     * @param  array|string  $input
     * @return array|string
     */
    public function strip_input_tags($input)
    {
        if (is_array($input)) {
            foreach ($input as $k => $v) {
                if (is_array($v)) {
                    $input[$k] = $this->strip_input_tags($v);

                    continue;
                }

                $input[$k] = is_null($v) ? null : strip_tags((string) $v);
            }

            // stripped array
            return $input;
        }

        // not array
        return is_null($input) ? null : strip_tags($input);
    }

    /**
     * Changes empty array fields to specified character
     *
     * @param  array|object  $fields
     * @param  string  $char  (default: "/")
     * @return array
     */
    public function reformat_empty_array_fields($fields, $char = '/')
    {
        $out = [];
        // loop
        foreach ($fields as $k => $v) {
            if (is_array($v)) {
                $out[$k] = $v;
            } else {
                if (is_null($v) || is_blank($v)) {
                    $out[$k] = $char;
                } else {
                    $out[$k] = $v;
                }
            }
        }

        // result
        return $out;
    }

    /**
     * Removes empty array fields
     *
     * @param  array  $fields
     * @return array
     */
    public function remove_empty_array_fields($fields)
    {
        // init
        $out = [];
        // loop
        if (is_array($fields)) {
            foreach ($fields as $k => $v) {
                if (! is_null($v) && ! is_blank($v)) {
                    $out[$k] = $v;
                }
            }
        }

        // result
        return $out;
    }

    /**
     * Detect the encoding used for a string and convert to UTF-8
     *
     * @param  string  $string
     * @return string
     */
    public function convert_encoding_to_UTF8($string)
    {
        // convert encoding if necessary
        return mb_convert_encoding($string, 'UTF-8', mb_detect_encoding($string, 'ASCII, UTF-8, ISO-8859-1, auto', true));
    }

    /**
     * Function to verify checkbox if 0 length
     *
     * @param  mixed  $field
     * @return int|mixed
     */
    public function verify_checkbox($field)
    {
        return (! isset($field) || is_blank($field)) ? 0 : escape_input($field);
    }

    /**
     * identify ip address type - ipv4 or ipv6
     *
     * @param  mixed  $address
     * @return mixed IP version
     */
    public function identify_address($address)
    {
        // dotted representation
        if (strpos((string) $address, ':') !== false) {
            return 'IPv6';
        }

        if (strpos((string) $address, '.') !== false) {
            return 'IPv4';
        }

        // numeric representation
        if (is_numeric($address)) {
            if ($address <= Subnets::MAX_DECIMAL_IPv4) {
                return 'IPv4'; // Subnets::MAX_DECIMAL_IPv4 = '255.255.255.255'
            }

            return 'IPv6';
        }

        // decimal representation
        if (strlen((string) $address) < 12) {
            return 'IPv4';
        }

        return 'IPv6';
    }

    /**
     * Alias of identify_address_format function
     *
     * @param  mixed  $address
     * @return mixed
     */
    public function get_ip_version($address)
    {
        return $this->identify_address($address);
    }

    /**
     * Transforms array to log format
     *
     * @param  mixed  $logs
     * @param  bool  $changelog
     * @return mixed
     */
    public function array_to_log($logs, $changelog = false)
    {
        $result = '';

        if (! is_array($logs)) {
            return $result;
        }

        foreach ($logs as $key => $req) {
            // ignore __ and PHPSESSID
            if (substr((string) $key, 0, 2) == '__' || substr((string) $key, 0, 9) == 'PHPSESSID' || substr((string) $key, 0, 4) == 'pass' || $key == 'plainpass' || $key == 'values') {
                continue;
            }

            // NOTE The colon character ":" is reserved as it used in array_to_log for implode/explode.
            // Replace colon (U+003A) with alternative characters.
            // Using JSON encode/decode would be more appropriate but we need to maintain backwards compatibility with historical changelog/logs data in the database.
            if ($req == 'mac') {
                $req = strtr($req, ':', '-'); // Mac-addresses, replace Colon U+003A with hyphen U+002D
            }

            if (is_string($req) && strpos($req, ':') !== false) {
                $req = strtr($req, ':', '.'); // Default, replace Colon U+003A with Full Stop U+002E.
            }

            $result .= ($changelog === true) ? "[$key]: $req<br>" : ' '.$key.': '.$req.'<br>';
        }

        return $result;
    }

    /**
     * Transforms seconds to hms
     *
     * @param  mixed  $sec
     * @param  bool  $padHours  (default: false)
     * @return mixed
     */
    public function sec2hms($sec, $padHours = false)
    {
        // holds formatted string
        $hms = '';

        // get the number of hours
        $hours = intval($sec / 3600);

        // add to $hms, with a leading 0 if asked for
        $hms .= ($padHours)
              ? str_pad($hours, 2, '0', STR_PAD_LEFT).':'
              : $hours.':';

        // get the seconds
        $minutes = intval($sec / 60) % 60;

        // then add to $hms (with a leading 0 if needed)
        $hms .= str_pad($minutes, 2, '0', STR_PAD_LEFT).':';

        // seconds
        $seconds = intval($sec) % 60;

        // add to $hms, again with a leading 0 if needed
        $hms .= str_pad($seconds, 2, '0', STR_PAD_LEFT);

        // return hms
        return $hms;
    }

    /**
     * Shortens text to max chars
     *
     * @param  mixed  $text
     * @param  int  $chars  (default: 25)
     * @return mixed
     */
    public function shorten_text($text, $chars = 25)
    {
        if (is_blank($text)) {
            return '';
        }

        // minimum length = 8
        if ($chars < 8) {
            $chars = 8;
        }

        // count input text size
        $origLen = mb_strlen((string) $text);
        // cut unwanted chars
        if ($origLen > $chars) {
            return mb_substr((string) $text, 0, $chars - 3).'...';
        }

        return $text;
    }

    /**
     * Reformats MAC address to requested format
     *
     * @param  mixed  $mac
     * @param  string  $format  (default: 1)
     *                          1 : 00:66:23:33:55:66
     *                          2 : 00-66-23-33-55-66
     *                          3 : 0066.2333.5566
     *                          4 : 006623335566
     * @return string
     */
    public function reformat_mac_address($mac, $format = 1)
    {
        // strip al tags first
        $mac = strtolower(str_replace([':', '.', '-'], '', (string) $mac));
        // format 4
        if ($format == 4) {
            return $mac;
        }

        // format 3
        if ($format == 3) {
            $mac = str_split($mac, 4);
            $mac = implode('.', $mac);
        } elseif ($format == 2) {
            // format 2
            $mac = str_split($mac, 2);
            $mac = implode('-', $mac);
        } else {
            // format 1
            $mac = str_split($mac, 2);
            $mac = implode(':', $mac);
        }

        // return
        return $mac;
    }

    /**
     * Return port number used to access the site
     *
     * @return int
     */
    private function httpPort()
    {
        if (Config::ValueOf('trust_x_forwarded_headers') === true) {
            // If only HTTP_X_FORWARDED_PROTO='https' is set assume port=443. Override if required by setting HTTP_X_FORWARDED_PORT
            if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && ! isset($_SERVER['HTTP_X_FORWARDED_PORT'])) {
                return ($_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https') ? 443 : 80;
            }

            if (isset($_SERVER['HTTP_X_FORWARDED_PORT']) && is_numeric($_SERVER['HTTP_X_FORWARDED_PORT'])) {
                return $_SERVER['HTTP_X_FORWARDED_PORT'];
            }
        }

        if (isset($_SERVER['SERVER_PORT']) && is_numeric($_SERVER['SERVER_PORT'])) {
            return $_SERVER['SERVER_PORT'];
        }

        return 80;
    }

    /**
     * Returns true if site is accessed with https
     *
     * @return bool
     */
    public function isHttps()
    {
        if (Config::ValueOf('trust_x_forwarded_headers') === true) {
            if (isset($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
                return $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https';
            }

            if (isset($_SERVER['HTTP_X_FORWARDED_SSL']) && $_SERVER['HTTP_X_FORWARDED_SSL'] == 'on') {
                return true;
            }
        }

        if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') {
            return true;
        }

        return $this->httpPort() == 443;
    }

    /**
     * Get IP address of connected user
     *
     * @return string|null
     */
    public function get_user_ip()
    {
        if (PHP_SAPI === 'cli') {
            return null;
        }

        if (Config::ValueOf('trust_x_forwarded_headers') === true) {
            if (isset($_SERVER['HTTP_X_FORWARDED_FOR']) && filter_var($_SERVER['HTTP_X_FORWARDED_FOR'], FILTER_VALIDATE_IP)) {
                return $_SERVER['HTTP_X_FORWARDED_FOR'];
            }
        }

        if (isset($_SERVER['REMOTE_ADDR']) && filter_var($_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP)) {
            return $_SERVER['REMOTE_ADDR'];
        }

        return null;
    }

    /**
     * Create URL for base
     *
     * @return string
     */
    public function createURL()
    {
        $proto = $this->isHttps() ? 'https' : 'http';

        if (Config::ValueOf('trust_x_forwarded_headers') === true && isset($_SERVER['HTTP_X_FORWARDED_HOST'])) {
            $url = $_SERVER['HTTP_X_FORWARDED_HOST'];
        } elseif (isset($_SERVER['HTTP_HOST'])) {
            $url = $_SERVER['HTTP_HOST'];
        } elseif (isset($_SERVER['SERVER_NAME'])) {
            $url = $_SERVER['SERVER_NAME'];
        } else {
            $url = 'localhost';
        }

        $host = parse_url("$proto://$url", PHP_URL_HOST) ?: 'localhost';
        $host = urlencode($host);

        $port = $this->httpPort();

        if (($proto == 'http' && $port == 80) || ($proto == 'https' && $port == 443)) {
            return "$proto://$host";
        }

        return "$proto://$host:$port";
    }

    /**
     * Creates links from text fields if link is present
     *
     *  source: https://css-tricks.com/snippets/php/find-urls-in-text-make-links/
     *
     * @param  string  $text
     * @param  string  $field_type
     * @return string
     */
    public function create_links($text, $field_type = 'varchar')
    {
        if (! is_string($text)) {
            return $text;
        }

        // create links only for varchar fields
        if (strpos($field_type, 'varchar') !== false) {
            // regular expression
            $reg_exUrl = "#((http|https|ftp|ftps|telnet|ssh|rdp)://\S+[^\s.,>)\];'\"!?])#";

            // Check if there is a url in the text, make the urls hyper links
            $text = preg_replace($reg_exUrl, "<a href='$0' target='_blank'>$0</a>", $text);
        }

        // return text
        return $text;
    }

    /**
     * Sets valid actions
     *
     * @return string[]
     */
    private function get_valid_actions()
    {
        return [
            'add',
            'all-add',
            'edit',
            'all-edit',
            'delete',
            'truncate',
            'split',
            'resize',
            'move',
            'remove',
            'assign',
        ];
    }

    /**
     * Validate posted action on scripts
     *
     * @param  bool  $popup
     * @return mixed|bool
     */
    public function validate_action($popup = true)
    {
        $action = $_POST['action'] ?? '';
        $valid_actions = $this->get_valid_actions();

        if (! in_array($action, $valid_actions)) {
            $this->Result->die('danger', _('Invalid action!'), $popup);
        }
    }

    /**
     * Safely translate $_POST['action'] for print()
     *
     * @return string
     */
    public function get_post_action()
    {
        if (isset($_POST['action'])) {
            $action = $_POST['action'];
            $valid_actions = $this->get_valid_actions();

            if (in_array($action, $valid_actions)) {
                return escape_input(ucwords(_((string) $action)));
            }

            return _('Invalid $_POST action');
        }

        return '';
    }

    /**
     * Validates email address.
     *
     * @param  mixed  $email
     * @return bool
     */
    public function validate_email($email)
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL);
    }

    /**
     * Validate hostname
     *
     * @param  mixed  $hostname
     * @param  bool  $permit_root_domain
     * @return bool|mixed
     */
    public function validate_hostname($hostname = '', $permit_root_domain = true)
    {
        // null hostname is invalid
        if (is_null($hostname)) {
            return false;
        }

        // first validate hostname
        $valid = (preg_match("/^([a-z_\d](-*[a-z_\d])*)(\.([a-z_\d](-*[a-z_\d])*))*$/i", $hostname)    // valid chars check
                && preg_match('/^.{1,253}$/', $hostname)                                        // overall length check
                && preg_match("/^[^\.]{1,63}(\.[^\.]{1,63})*$/", $hostname));
        // length of each label
        // if it fails return immediately
        if (! $valid) {
            return $valid;
        }

        if ($permit_root_domain) {
            return $valid;
        }

        if (strpos((string) $hostname, '.') !== false) {
            return $valid;
        }

        return false;
    }

    /**
     * Validates IP address
     *
     * @param  mixed  $ip
     * @return bool
     */
    public function validate_ip($ip)
    {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * Validates MAC address
     *
     * @param  mixed  $mac
     * @return bool
     */
    public function validate_mac($mac)
    {
        // first put it to common format (1)
        $mac = $this->reformat_mac_address($mac);
        // we permit empty
        if (is_blank($mac)) {
            return true;
        }

        return preg_match('/^([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})$/', $mac) == 1;
    }

    /**
     * Validates json from provided string.
     *
     * @param  mixed  $string
     * @return mixed
     */
    public function validate_json_string($string)
    {
        // try to decode
        db_json_decode($string);
        // check for error
        $parse_result = json_last_error_msg();
        // save possible error
        if ($parse_result !== 'No error') {
            $this->json_error = $parse_result;
        }

        // return true / false
        return json_last_error() == JSON_ERROR_NONE;
    }

    /**
     * Validate a postal code.
     *
     * https://gist.github.com/mpezzi/1171590
     *
     * @return bool
     */
    public function validate_postcode($value = '', $country = 'united kingdom')
    {
        // to lower
        $country = strtolower((string) $country);
        // set regexes
        $country_regex = [
            'united kingdom' => '/^([A-Z][A-HJ-Y]?[0-9][A-Z0-9]? ?[0-9][A-Z]{2}|GIR ?0A{2})$/i',
            'isle of man' => '/\\A\\bIM[0-9][0-9]? [0-9][A-Z][A-Z]\\b\\z/i',
            'england' => '/^([A-Z][A-HJ-Y]?[0-9][A-Z0-9]? ?[0-9][A-Z]{2}|GIR ?0A{2})$/i',
            'canada' => '/\\A\\b[ABCEGHJKLMNPRSTVXY][0-9][A-Z][ ]?[0-9][A-Z][0-9]\\b\\z/i',
            'italy' => '/^[0-9]{5}$/i',
            'deutschland' => '/^[0-9]{5}$/i',
            'germany' => '/^[0-9]{5}$/i',
            'belgium' => '/^[1-9]{1}[0-9]{3}$/i',
            'united states' => '/\\A\\b[0-9]{5}(?:-[0-9]{4})?\\b\\z/i',
            'default' => '/^[0-9]/i',
        ];

        // check for country
        if (isset($country_regex[$country])) {
            return preg_match($country_regex[$country], (string) $value);
        }

        // default
        return preg_match($country_regex['default'], (string) $value);
    }

    /**
     * Transforms ipv6 to nt
     *
     * @param  mixed  $ipv6
     * @return mixed
     */
    public function ip2long6($ipv6)
    {
        if ($ipv6 == '.255.255.255') {
            return false;
        }

        $ip_n = inet_pton($ipv6);
        $bits = 15; // 16 x 8 bit = 128bit
        $ipv6long = '';

        while ($bits >= 0) {
            $bin = sprintf('%08b', (ord($ip_n[$bits])));
            $ipv6long = $bin.$ipv6long;
            $bits--;
        }

        return gmp_strval(gmp_init($ipv6long, 2), 10);
    }

    /**
     * Transforms int to ipv4
     *
     * @param  mixed  $ipv4long
     * @return mixed
     */
    private function long2ip4($ipv4long)
    {
        if (PHP_INT_SIZE == 4) {
            // As of php7.1 long2ip() no longer accepts strings.
            // Convert unsigned int IPv4 to signed integer.
            $ipv4long = (int) ($ipv4long + 0);
        }

        return long2ip((int) $ipv4long);
    }

    /**
     * Transforms int to ipv6
     *
     * @param  mixed  $ipv6long
     * @return mixed
     */
    private function long2ip6($ipv6long)
    {
        $hex = sprintf('%032s', gmp_strval(gmp_init($ipv6long, 10), 16));
        $ipv6 = implode(':', str_split($hex, 4));

        // compress result
        return inet_ntop(inet_pton($ipv6));
    }

    /**
     * Identifies IP address format
     *
     *  0 = decimal
     *  1 = dotted
     *
     * @param  mixed  $address
     * @return mixed decimal or dotted
     */
    public function identify_address_format($address)
    {
        return is_numeric($address) ? 'decimal' : 'dotted';
    }

    /**
     * Transforms IP address to required format
     *
     *  format can be decimal (1678323323) or dotted (10.10.0.0)
     *
     * @param  mixed  $address
     * @param  string  $format  (default: "dotted")
     * @return mixed requested format
     */
    public function transform_address($address, $format = 'dotted')
    {
        // no change
        if ($this->identify_address_format($address) == $format) {
            return $address;
        }

        if ($this->identify_address_format($address) == 'dotted') {
            return $this->transform_to_decimal($address);
        }

        return $this->transform_to_dotted($address);
    }

    /**
     * Transform IP address from decimal to dotted (167903488 -> 10.2.1.0)
     *
     * @param  mixed  $address
     * @return mixed dotted format
     */
    public function transform_to_dotted($address)
    {
        if ($this->identify_address($address) == 'IPv4') {
            return $this->long2ip4($address);
        }

        return $this->long2ip6($address);
    }

    /**
     * Transform IP address from dotted to decimal (10.2.1.0 -> 167903488)
     *
     * @param  mixed  $address
     * @return int IP address
     */
    public function transform_to_decimal($address)
    {
        if ($this->identify_address($address) == 'IPv4') {
            return sprintf('%u', ip2long($address));
        }

        return $this->ip2long6($address);
    }

    /**
     * Returns array of address types
     *
     * @return void
     */
    protected function get_addresses_types()
    {
        // from cache
        if ($this->address_types == null) {
            // fetch
            $types = $this->fetch_all_objects('ipTags', 'id');
            if (! is_array($types)) {
                return;
            }

            // save to array
            $types_out = [];
            foreach ($types as $t) {
                $types_out[$t->id] = (array) $t;
            }

            // save to cache
            $this->address_types = $types_out;
        }
    }

    /**
     * Translates address type from index (int) to type
     *
     *  e.g.: 0 > offline
     *
     * @param  mixed  $index
     * @return mixed
     */
    protected function translate_address_type($index)
    {
        return $this->address_types[$index]['type'] ?? 'Used';
    }

    /**
     * Returns text representation of json errors
     *
     * @param  mixed  $error_int
     * @return mixed
     */
    public function json_error_decode($error_int)
    {
        // init
        $error = [];
        // error definitions
        $error[0] = 'JSON_ERROR_NONE';
        $error[1] = 'JSON_ERROR_DEPTH';
        $error[2] = 'JSON_ERROR_STATE_MISMATCH';
        $error[3] = 'JSON_ERROR_CTRL_CHAR';
        $error[4] = 'JSON_ERROR_SYNTAX';
        $error[5] = 'JSON_ERROR_UTF8';
        $error[6] = 'JSON_ERROR_RECURSION';
        $error[7] = 'JSON_ERROR_INF_OR_NAN';
        $error[8] = 'JSON_ERROR_UNSUPPORTED_TYPE';
        $error[9] = 'JSON_ERROR_INVALID_PROPERTY_NAME';
        $error[10] = 'JSON_ERROR_UTF16';

        return $error[$error_int] ?? 'JSON_ERROR_UNKNOWN';
    }

    /**
     * Download URL via CURL
     *
     * @param  string  $url
     * @param  array|bool  $headers  (default:false)
     * @param  int  $timeout  (default:30)
     * @param  string|null  $post  send a POST request with this body (default:null)
     */
    public function curl_fetch_url($url, $headers = false, $timeout = 30, $post = null)
    {
        $result = ['result' => false, 'result_code' => 503, 'error_msg' => ''];

        if (Config::ValueOf('offline_mode')) {
            $result['error_msg'] = _('Internet access disabled in config.php');

            return $result;
        }

        try {
            $curl = curl_init();
            curl_setopt($curl, CURLOPT_URL, $url);
            curl_setopt($curl, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($curl, CURLOPT_MAXREDIRS, 4);
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_FAILONERROR, true);
            curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, $timeout);
            if (is_array($headers)) {
                curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
            }

            if ($post !== null) {
                curl_setopt($curl, CURLOPT_POSTFIELDS, $post);
                curl_setopt($curl, CURLOPT_FOLLOWLOCATION, false);
                curl_setopt($curl, CURLOPT_TIMEOUT, $timeout);
            }

            // configure proxy settings
            if (Config::ValueOf('proxy_enabled') == true) {
                curl_setopt($curl, CURLOPT_PROXY, Config::ValueOf('proxy_server'));
                curl_setopt($curl, CURLOPT_PROXYPORT, Config::ValueOf('proxy_port'));
                if (Config::ValueOf('proxy_use_auth') == true) {
                    curl_setopt($curl, CURLOPT_PROXYUSERPWD, Config::ValueOf('proxy_user').':'.Config::ValueOf('proxy_pass'));
                }
            }

            $result['result'] = curl_exec($curl);
            $result['result_code'] = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $result['error_msg'] = curl_error($curl);

            if (PHP_VERSION_ID < 80500) {
                // phpcs:ignore
                curl_close($curl);
                // phpcs:ignore
            }
        } catch (Exception $exception) {
            $result['error_msg'] = $exception->getMessage();
        }

        return $result;
    }

    /**
     * Updates location to latlng from address
     *
     * @param  mixed  $id
     * @param  mixed  $lat
     * @param  mixed  $lng
     * @return bool
     */
    public function update_latlng($id, $lat, $lng)
    {
        // execute
        try {
            $this->Database->updateObject('locations', ['id' => $id, 'lat' => $lat, 'long' => $lng], 'id');
        } catch (Exception $exception) {
            return false;
        }

        return true;
    }

    /**
     * Creates form input field for custom fields.
     *
     * @param  mixed  $field
     * @param  mixed  $object
     * @param  mixed  $timepicker_index
     * @param  bool  $disabled
     * @param  string  $set_delimiter
     * @param  string  $nameSuffix
     * @return array
     */
    public function create_custom_field_input($field, $object, $timepicker_index, $disabled = false, $set_delimiter = '', $nameSuffix = '')
    {
        // make sure it is array
        $field = (array) $field;
        $object = (object) $object;

        // disabled
        $disabled_text = $disabled ? 'readonly' : '';
        // replace spaces with |
        $field['nameNew'] = str_replace(' ', '___', (string) $field['name']);
        // required
        $required = $field['Null'] == 'NO' ? '*' : '';
        // set default value if adding new object
        if (! property_exists($object, $field['name'])) {
            $object->{$field['name']} = $field['Default'];
        }

        // set, enum
        if (substr((string) $field['type'], 0, 3) == 'set' || substr((string) $field['type'], 0, 4) == 'enum') {
            $html = $this->create_custom_field_input_set_enum($field, $object, $disabled_text, $set_delimiter, $nameSuffix);
        } elseif ($field['type'] == 'date' || $field['type'] == 'datetime') {
            // date and time picker
            $html = $this->create_custom_field_input_date($field, $object, $timepicker_index, $disabled_text, $nameSuffix);
        } elseif ($field['type'] == 'tinyint(1)') {
            // boolean
            $html = $this->create_custom_field_input_boolean($field, $object, $disabled_text, $nameSuffix);
        } elseif ($field['type'] == 'text') {
            // text
            $html = $this->create_custom_field_input_textarea($field, $object, $disabled_text, $nameSuffix);
        } else {
            // default - input field
            $html = $this->create_custom_field_input_input($field, $object, $disabled_text, $nameSuffix);
        }

        // result
        return [
            'required' => $required,
            'field' => implode("\n", $html),
            'timepicker_index' => $timepicker_index,
        ];
    }

    /**
     * Creates form input field for set and enum values
     *
     * @param  mixed  $field
     * @param  mixed  $object
     * @param  string  $disabled_text
     * @param  string  $set_delimiter
     * @param  string  $nameSuffix
     * @return array
     */
    private function create_custom_field_input_set_enum($field, $object, $disabled_text, $set_delimiter = '', $nameSuffix = '')
    {
        $html = [];
        // parse values
        $field['type'] = trim(substr((string) $field['type'], 0, -1));
        $tmp = substr($field['type'], 0, 3) == 'set' ? explode(',', str_replace(['set(', "'"], '', $field['type'])) : explode(',', str_replace(['enum(', "'"], '', $field['type']));
        // null
        if ($field['Null'] != 'NO') {
            array_unshift($tmp, '');
        }

        $html[] = "<select name='$field[nameNew]$nameSuffix' class='form-control input-sm input-w-auto' rel='tooltip' data-placement='right' title='$field[Comment]' $disabled_text>";
        foreach ($tmp as $v) {
            // set selected
            $selected = $v == $object->{$field['name']} ? "selected='selected'" : '';
            // parse delimiter
            if (is_blank($set_delimiter)) {
                // save
                $html[] = "<option value='$v' $selected>$v</option>";
            } else {
                // explode by delimiter
                $tmp2 = explode($set_delimiter, $v);
                // reset selected
                $selected = $tmp2[0] == $object->{$field['name']} ? "selected='selected'" : '';
                // save
                $html[] = "<option value='$tmp2[0]' $selected>$tmp2[1]</option>";
            }
        }

        $html[] = '</select>';

        // result
        return $html;
    }

    /**
     * Creates form input field for date fields.
     *
     * @param  mixed  $field
     * @param  mixed  $object
     * @param  mixed  $timepicker_index
     * @param  string  $disabled_text
     * @param  string  $nameSuffix
     * @return array
     */
    private function create_custom_field_input_date($field, $object, &$timepicker_index, $disabled_text, $nameSuffix = '')
    {
        $html = [];
        // just for first
        if ($timepicker_index == 0) {
            $html[] = '<link rel="stylesheet" type="text/css" href="css/bootstrap/bootstrap-datetimepicker.min.css?v='.SCRIPT_PREFIX.'">';
            $html[] = '<script src="js/bootstrap-datetimepicker.min.js?v='.SCRIPT_PREFIX.'"></script>';
            $html[] = '<script>';
            $html[] = '$(document).ready(function() {';
            // date only
            $html[] = '    $(".datepicker").datetimepicker( {pickDate: true, pickTime: false, pickSeconds: false });';
            // date + time
            $html[] = '    $(".datetimepicker").datetimepicker( { pickDate: true, pickTime: true } );';
            $html[] = '})';
            $html[] = '</script>';
        }

        $timepicker_index++;

        // set size
        if ($field['type'] == 'date') {
            $size = 10;
            $class = 'datepicker';
            $format = 'yyyy-MM-dd';
        } else {
            $size = 19;
            $class = 'datetimepicker';
            $format = 'yyyy-MM-dd';
        }

        // field
        if (! isset($object->{$field['name']})) {
            $html[] = ' <input type="text" class="'.$class.' form-control input-sm input-w-auto" data-format="'.$format.'" name="'.$field['nameNew'].$nameSuffix.'" maxlength="'.$size.'" rel="tooltip" data-placement="right" title="'.$field['Comment'].'" '.$disabled_text.'>'."\n";
        } else {
            $html[] = ' <input type="text" class="'.$class.' form-control input-sm input-w-auto" data-format="'.$format.'" name="'.$field['nameNew'].$nameSuffix.'" maxlength="'.$size.'" value="'.$object->{$field['name']}.'" rel="tooltip" data-placement="right" title="'.$field['Comment'].'" '.$disabled_text.'>'."\n";
        }

        // result
        return $html;
    }

    /**
     * Creates form input field for boolean fields.
     *
     * @param  mixed  $field
     * @param  mixed  $object
     * @param  string  $disabled_text
     * @param  string  $nameSuffix
     * @return array
     */
    private function create_custom_field_input_boolean($field, $object, $disabled_text, $nameSuffix = '')
    {
        $html = [];
        $html[] = "<select name='$field[nameNew]$nameSuffix' class='form-control input-sm input-w-auto' rel='tooltip' data-placement='right' title='$field[Comment]' $disabled_text>";
        $tmp = [0 => 'No', 1 => 'Yes'];
        // null
        if ($field['Null'] != 'NO') {
            $tmp[2] = '';
        }

        foreach ($tmp as $k => $v) {
            if (is_blank($object->{$field['name']}) && $k == 2) {
                $html[] = "<option value='$k' selected='selected'>"._($v).'</option>';
            } elseif ($k == $object->{$field['name']}) {
                $html[] = "<option value='$k' selected='selected'>"._($v).'</option>';
            } else {
                $html[] = "<option value='$k'>"._($v).'</option>';
            }
        }

        $html[] = '</select>';

        // result
        return $html;
    }

    /**
     * Creates form input field for text fields.
     *
     * @param  mixed  $field
     * @param  mixed  $object
     * @param  string  $disabled_text
     * @param  string  $nameSuffix
     * @return array
     */
    private function create_custom_field_input_textarea($field, $object, $disabled_text, $nameSuffix = '')
    {
        return [' <textarea class="form-control input-sm" name="'.$field['nameNew'].$nameSuffix.'" placeholder="'.$this->print_custom_field_name($field['name']).'" rowspan=3 rel="tooltip" data-placement="right" title="'.$field['Comment'].'" '.$disabled_text.'>'.$object->{$field['name']}.'</textarea>'."\n"];
    }

    /**
     * Creates form input field for date fields.
     *
     * @param  mixed  $field
     * @param  mixed  $object
     * @param  string  $disabled_text
     * @param  string  $nameSuffix
     * @return array
     */
    private function create_custom_field_input_input($field, $object, $disabled_text, $nameSuffix = '')
    {
        $html = [];
        // max length
        $maxlength = 100;
        if (strpos((string) $field['type'], 'varchar') !== false) {
            $maxlength = str_replace(['varchar', '(', ')'], '', (string) $field['type']);
        }

        if (strpos((string) $field['type'], 'int') !== false) {
            $maxlength = str_replace(['int', '(', ')'], '', (string) $field['type']);
        }

        // print
        $html[] = ' <input type="text" class="form-control input-sm" name="'.$field['nameNew'].$nameSuffix.'" placeholder="'.$this->print_custom_field_name($field['name']).'" value="'.$object->{$field['name']}.'" size="30" rel="tooltip" data-placement="right" maxlength="'.$maxlength.'" title="'.$field['Comment'].'" '.$disabled_text.'>'."\n";

        // result
        return $html;
    }

    /**
     * Prints custom field
     *
     *
     * @param  string  $type
     * @param  string  $value
     * @param  string  $delimiter
     * @return void
     */
    public function print_custom_field($type, $value, $delimiter = false, $replacement = false)
    {
        // create links
        $value = $this->create_links($value, $type);

        // delimiter ?
        if ($delimiter !== false && $replacement !== false) {
            $value = str_replace($delimiter, (string) $replacement, $value);
        }

        // booleans
        if ($type == 'tinyint(1)') {
            if ($value == '1') {
                print _('Yes');
            } elseif (is_blank($value)) {
                print '/';
            } else {
                print _('No');
            }
        } elseif ($type == 'text') {
            // text
            if (! is_blank($value)) {
                print "<i class='fa fa-gray fa-comment' rel='tooltip' data-container='body' data-html='true' title='".str_replace("\n", '<br>', $value)."'>";
            } else {
                print '';
            }
        } else {
            print $value;
        }
    }

    /**
     * Print custom field name, strip out custom_ prefix
     *
     *
     * @param  string  $name
     * @return string
     */
    public function print_custom_field_name($name)
    {
        return strpos($name, 'custom_') === 0 ? _(substr($name, 7)) : _($name);
    }

    /**
     * Creates image link to rack.
     *
     * @param  int  $rackId
     * @param  int  $deviceId
     * @param  bool  $is_back
     * @return string
     */
    public function create_rack_link($rackId, $deviceId, $is_back = false)
    {
        $rackId = filter_var($rackId, FILTER_VALIDATE_INT);
        $deviceId = filter_var($deviceId, FILTER_VALIDATE_INT);
        $is_back = filter_var($is_back, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';

        if ($rackId === false) {
            return '';
        }

        if ($deviceId === false) {
            return $this->createURL().BASE."app/tools/racks/draw_rack.php?rackId=$rackId&is_back=$is_back";
        }

        return $this->createURL().BASE."app/tools/racks/draw_rack.php?rackId=$rackId&deviceId=$deviceId&is_back=$is_back";
    }

    /**
     * Show MAC address and vendor details
     *
     * @param  string  $mac
     * @return string
     */
    public function show_mac_and_vendor($mac)
    {
        // Check if MAC decoding is enabled
        $this->get_settings();
        if (is_object($this->settings) && $this->settings->decodeMAC) {
            $vendor = $this->get_mac_address_vendor_details($mac);

            if (! empty($vendor)) {
                return _('MAC').': '.escape_input($mac).'<hr>'._('Vendor').': '.escape_input($vendor);
            }
        }

        return _('MAC').': '.escape_input($mac);
    }

    /**
     * Get MAC address vendor details
     *
     * https://www.macvendorlookup.com/vendormacs-xml-download
     *
     * @param  string  $mac
     * @param  string  &$prefix
     * @return string
     */
    public function get_mac_address_vendor_details($mac, &$prefix = null)
    {
        if (strlen($mac) < 4 || ! $this->validate_mac($mac)) {
            return '';
        }

        if (empty($this->mac_address_vendors)) {
            // Generated from vendorMac.xml
            // Unique MAC address: 51316
            // Updated: 05 April 2024
            $data = file_get_contents(__DIR__.'/../vendormacs.json');
            if (is_string($data)) {
                $this->mac_address_vendors = json_decode($data, true);
            }
        }

        // Find longest prefix match in $this->mac_address_vendors array (max 9)
        $search_mac = substr($this->reformat_mac_address($mac, 4), 0, 9);

        while (! is_blank($search_mac)) {
            if (isset($this->mac_address_vendors[$search_mac])) {
                $prefix = implode(':', str_split(strtoupper($search_mac), 2));

                return $this->mac_address_vendors[$search_mac];
            }

            $search_mac = substr($search_mac, 0, -1);
        }

        return '';
    }

    /**
     * Read user supplied permissions ($_POST) and calculate deltas from old_permissions
     *
     * @param  array  $post_permissions
     * @param  array  $old_permissions
     * @return array
     */
    public function get_permission_changes($post_permissions, $old_permissions)
    {
        $new_permissions = [];
        $removed_permissions = [];
        $changed_permissions = [];

        // set new posted permissions
        foreach ($post_permissions as $key => $val) {
            if (substr((string) $key, 0, 5) == 'group') {
                if ($val != '0') {
                    $new_permissions[substr((string) $key, 5)] = $val;
                }
            }
        }

        // calculate diff
        if (is_array($old_permissions)) {
            foreach ($old_permissions as $k1 => $p1) {
                // if there is no permission in new, than remove old
                // if change than save
                if (! array_key_exists($k1, $new_permissions)) {
                    $removed_permissions[$k1] = 0;
                } elseif ($old_permissions[$k1] !== $new_permissions[$k1]) {
                    $changed_permissions[$k1] = $new_permissions[$k1];
                }
            }
        } else {
            $old_permissions = [];  // fix for adding
        }

        // add also new groups if available
        if (is_array($new_permissions)) {
            foreach ($new_permissions as $k1 => $p1) {
                if (! array_key_exists($k1, $old_permissions)) {
                    $changed_permissions[$k1] = $new_permissions[$k1];
                }
            }
        }

        return [$removed_permissions, $changed_permissions, $new_permissions];
    }

    /**
     * Parse subnet permissions to user readable format
     *
     * @param  mixed  $permissions
     * @return string
     */
    public function parse_permissions($permissions)
    {
        switch ($permissions) {
            case 0:
                $r = _('No access');
                break;
            case 1:
                $r = _('Read');
                break;
            case 2:
                $r = _('Write');
                break;
            case 3:
                $r = _('Admin');
                break;
            default:
                $r = _('error');
        }

        return $r;
    }

    /**
     *  @breadcrumbs functions
     * ------------------------
     */

    /**
     * print_breadcrumbs function.
     *
     * @param  mixed  $Section
     * @param  mixed  $Subnet
     * @param  mixed  $req
     * @param  mixed  $Address  (default: null)
     * @return void
     */
    public function print_breadcrumbs($Section, $Subnet, $req, $Address = null)
    {
        // subnets
        if ($req['page'] == 'subnets') {
            $this->print_subnet_breadcrumbs($Subnet, $req, $Address);
        } elseif ($req['page'] == 'folder') {
            // folders
            $this->print_folder_breadcrumbs($Section, $Subnet, $req);
        } elseif ($req['page'] == 'tools') {
            // tools
            $this->print_tools_breadcrumbs($req);
        }
    }

    /**
     * Print address breadcrumbs
     *
     * @param  mixed  $Subnet
     * @param  mixed  $req
     * @param  mixed  $Address
     * @return void
     */
    private function print_subnet_breadcrumbs($Subnet, $req, $Address)
    {
        if (isset($req['subnetId'])) {
            // get all parents
            $parents = $Subnet->fetch_parents_recursive($req['subnetId']);

            print "<ul class='breadcrumb'>";
            // remove root - 0
            // array_shift($parents);

            // section details
            $section = (array) $this->fetch_object('sections', 'id', $req['section']);

            // section name
            print "    <li><a href='".create_link('subnets', $section['id'])."'>$section[name]</a> <span class='divider'></span></li>";

            // all parents
            foreach ($parents as $parent) {
                $subnet = (array) $Subnet->fetch_subnet('id', $parent);
                if ($subnet['isFolder'] == 1) {
                    print "    <li><a href='".create_link('folder', $section['id'], $parent)."'><i class='icon-folder-open icon-gray'></i> $subnet[description]</a> <span class='divider'></span></li>";
                } else {
                    print "    <li><a href='".create_link('subnets', $section['id'], $parent)."'>$subnet[description] ($subnet[ip]/$subnet[mask])</a> <span class='divider'></span></li>";
                }
            }

            // parent subnet
            $subnet = (array) $Subnet->fetch_subnet('id', $req['subnetId']);
            // ip set
            if (isset($req['ipaddrid'])) {
                $ip = (array) $Address->fetch_address('id', $req['ipaddrid']);
                print "    <li><a href='".create_link('subnets', $section['id'], $subnet['id'])."'>$subnet[description] ($subnet[ip]/$subnet[mask])</a> <span class='divider'></span></li>";
                print "    <li class='active'>$ip[ip]</li>";           // IP address
            } else {
                print "    <li class='active'>$subnet[description] ($subnet[ip]/$subnet[mask])</li>";      // active subnet
            }

            print '</ul>';
        }
    }

    /**
     * Print folder breadcrumbs
     *
     * @param  Sections  $Section
     * @param  Subnets  $Subnet
     * @param  mixed  $req
     * @return void
     */
    private function print_folder_breadcrumbs($Section, $Subnet, $req)
    {
        if (isset($req['subnetId'])) {
            // get all parents
            $parents = $Subnet->fetch_parents_recursive($req['subnetId']);
            print "<ul class='breadcrumb'>";
            // remove root - 0
            array_shift($parents);

            // section details
            $section = (array) $Section->fetch_section(null, $req['section']);

            // section name
            print "    <li><a href='".create_link('subnets', $section['id'])."'>$section[name]</a> <span class='divider'></span></li>";

            // all parents
            foreach ($parents as $parent) {
                $parent = (array) $parent;
                $subnet = (array) $Subnet->fetch_subnet(null, $parent[0]);
                if ($subnet['isFolder'] == '1') {
                    print "    <li><a href='".create_link('folder', $section['id'], $parent[0])."'><i class='icon-folder-open icon-gray'></i> $subnet[description]</a> <span class='divider'></span></li>";
                } else {
                    print "    <li><a href='".create_link('subnets', $section['id'], $parent[0])."'><i class='icon-folder-open icon-gray'></i> $subnet[description]</a> <span class='divider'></span></li>";
                }
            }

            // parent subnet
            $subnet = (array) $Subnet->fetch_subnet(null, $req['subnetId']);
            print "    <li>$subnet[description]</li>";                                                                     // active subnet
            print '</ul>';
        }
    }

    /**
     * Prints tools breadcrumbs
     *
     * @param  mixed  $req
     * @return void
     */
    private function print_tools_breadcrumbs($req)
    {
        print "<ul class='breadcrumb'>";
        print "    <li><a href='".create_link('tools')."'>"._('Tools')."</a> <span class='divider'></span></li>";
        if (! isset($req['subnetId'])) {
            print "    <li class='active'>$req[section]</li>";
        } else {
            print "    <li class='active'><a href='".create_link('tools', $req['section'])."'>$req[section]</a> <span class='divider'></span></li>";

            // pstn
            if ($_GET['section'] == 'pstn-prefixes') {
                // get all parents
                $Tools = new Tools($this->Database);
                $parents = $Tools->fetch_prefix_parents_recursive($req['subnetId']);
                // all parents
                foreach ($parents as $parent) {
                    $prefix = $this->fetch_object('pstnPrefixes', 'id', $parent);
                    print "    <li><a href='".create_link('tools', $req['section'], $parent)."'><i class='icon-folder-open icon-gray'></i> $prefix->name</a> <span class='divider'></span></li>";
                }

                $prefix = $this->fetch_object('pstnPrefixes', 'id', $req['subnetId']);
                print "    <li class='active'>$prefix->name</li>";
            }
        }

        print '</ul>';
    }

    /**
     * Print documentation link
     *
     * @param  string  $doc  document path/file
     * @return void
     */
    public function print_doc_link($doc)
    {
        print "<a style='float:right' target=_ href='".create_link("tools/documentation/$doc")."'>"._('Documentation')." <i class='fa fa-book'></i></a>";
    }

    /**
     * Prints site title
     *
     * @param  mixed  $get
     * @return string
     */
    public function get_site_title($get)
    {
        // remove html tags
        $get = $this->strip_input_tags($get);
        // init
        $title = [];
        $title[] = $this->settings->siteTitle;

        // page
        if (isset($get['page'])) {
            // dashboard
            if ($get['page'] == 'dashboard') {
                return $this->settings->siteTitle.' '._('Dashboard');
            }

            // install, upgrade
            if (in_array($get['page'], ['temp_share', 'request_ip', 'opensearch'])) {
                $title[] = ucwords(escape_input($get['page']));
            } elseif ($get['page'] == 'subnets' || $get['page'] == 'folder') {
                // sections, subnets
                // subnets
                $title[] = _('Subnets');

                // section
                if (isset($get['section'])) {
                    $se = $this->fetch_object('sections', 'id', $get['section']);
                    if ($se !== false) {
                        $title[] = $se->name;
                    }
                }

                // subnet
                if (isset($get['subnetId'])) {
                    $sn = $this->fetch_object('subnets', 'id', $get['subnetId']);
                    if ($sn !== false) {
                        if ($sn->isFolder) {
                            $title[] = $sn->description;
                        } else {
                            $sn->description = ! is_blank($sn->description) ? ' ('.$sn->description.')' : '';
                            $title[] = $this->transform_address($sn->subnet, 'dotted').'/'.$sn->mask.$sn->description;
                        }
                    }
                }

                // ip address
                if (isset($get['ipaddrid'])) {
                    $ip = $this->fetch_object('ipaddresses', 'id', $get['ipaddrid']);
                    if ($ip !== false) {
                        $title[] = $this->transform_address($ip->ip_addr, 'dotted');
                    }
                }
            } elseif ($get['page'] == 'tools' || $get['page'] == 'administration') {
                // tools, admin
                $title[] = ucwords(escape_input($get['page']));
                // subpage
                if (isset($get['section'])) {
                    if (in_array($get['section'], ['vlan', 'vlans', 'vrf'])) {
                        $title[] = strtoupper(escape_input($get['section']));
                    } else {
                        $title[] = ucwords(escape_input($get['section']));
                    }
                }

                if (isset($get['subnetId'])) {
                    // vlan domain
                    if ($get['section'] == 'vlan' || $get['section'] == 'vlans') {
                        $vd = $this->fetch_object('vlanDomains', 'id', $get['subnetId']);
                        if (is_object($vd)) {
                            $title[] = $vd->name._(' domain');
                        }

                        if (isset($get['sPage'])) {
                            $vlan = $this->fetch_object('vlans', 'vlanId', $get['sPage']);
                            if (is_object($vlan)) {
                                $title[] = $vlan->name;
                            }
                        }
                    } elseif ($get['section'] == 'vrf') {
                        $vrf = $this->fetch_object('vrf', 'vrfId', $get['subnetId']);
                        if (is_object($vrf)) {
                            $title[] = $vrf->name;
                        }
                    } elseif ($get['section'] == 'devices') {
                        $sec = $this->fetch_object('devices', 'id', $get['subnetId']);
                        if (is_object($sec)) {
                            $title[] = $sec->hostname;
                        }
                    } elseif ($get['section'] == 'racks') {
                        $rack = $this->fetch_object('racks', 'id', $get['subnetId']);
                        if (is_object($rack)) {
                            $location = $this->fetch_object('locations', 'id', $rack->location);
                            if (is_object($location)) {
                                $title[] = $location->name;
                            }

                            $title[] = $rack->name;
                        }
                    } elseif ($get['section'] == 'locations') {
                        $location = $this->fetch_object('locations', 'id', $get['subnetId']);
                        if (is_object($location)) {
                            $title[] = $location->name;
                        }
                    } elseif ($get['section'] == 'circuits') {
                        if (isset($get['sPage'])) {
                            if ($get['subnetId'] == 'logical') {
                                $circuit = $this->fetch_object('circuitsLogical', 'id', $get['sPage']);
                                if (is_object($circuit)) {
                                    $title[] = $circuit->logical_cid;
                                }
                            } elseif ($get['subnetId'] == 'providers') {
                                $provider = $this->fetch_object('circuitProviders', 'id', $get['sPage']);
                                if (is_object($provider)) {
                                    $title[] = $provider->name;
                                }
                            }
                        } else {
                            $circuit = $this->fetch_object('circuits', 'id', $get['subnetId']);
                            if (is_object($circuit)) {
                                $title[] = $circuit->cid;
                            }
                        }
                    } elseif ($get['section'] == 'pstn-prefixes') {
                        $prefix = $this->fetch_object('pstnPrefixes', 'id', $get['subnetId']);
                        if (is_object($prefix)) {
                            $title[] = $prefix->name;
                        }
                    } elseif ($get['section'] == 'vaults') {
                        $vault = $this->fetch_object('vaults', 'id', $get['subnetId']);
                        if (is_object($vault)) {
                            $title[] = $vault->name;
                        }
                    } elseif ($get['section'] == 'routing') {
                        $title[] = ucwords(escape_input($get['subnetId']));
                        if ($get['subnetId'] == 'bgp') {
                            if (isset($get['sPage'])) {
                                $peer = $this->fetch_object('routing_bgp', 'id', $get['sPage']);
                                if (is_object($peer)) {
                                    $title[] = $peer->peer_name;
                                }
                            }
                        }
                    } elseif ($get['section'] == 'nat') {
                        $nat = $this->fetch_object('nat', 'id', $get['subnetId']);
                        if (is_object($nat)) {
                            $title[] = $nat->name;
                        }
                    } else {
                        $title[] = ucwords(escape_input($get['subnetId']));
                    }
                }
            } else {
                $title[] = ucwords(escape_input($get['page']));
            }
        }

        // return title
        return implode(' / ', $title);
    }

    /**
     * Print action wrapper
     *
     * Provided items can have following items:
     *     type: link, divider, header
     *     text: text to print
     *     href: ''
     *     class: classes to be added to item
     *     dataparams: params to be added (e.g. data-deviceid='0')
     *     icon: name for icon
     *     visible: where it should be visible
     *
     *
     * @param  string  $compress
     * @param  array  $items  [array of items]
     * @param  bool  $left_align
     * @param  bool  $print_text
     * @return string
     */
    public function print_actions($compress = '1', $items = [], $left_align = false, $print_text = false)
    {
        if (count($items) > 0) {
            return $compress == '1' ? $this->print_actions_dropdown($items, $left_align, $print_text) : $this->print_actions_buttons($items);
        }

        return '';
    }

    /**
     * Prints action dropdown
     *
     * @param  array  $items  [array of items]
     * @param  bool  $left_align
     * @param  bool  $print_text
     * @return string
     */
    private function print_actions_dropdown($items = [], $left_align = false, $print_text = false)
    {
        // init
        $html = [];
        // alignment
        $alignment = $left_align ? 'dropdown-menu-left' : 'dropdown-menu-right';
        // text
        $action_text = $print_text ? " <i class='fa fa-cogs'></i> "._('Actions').' ' : " <i class='fa fa-cogs'></i> ";

        $html[] = "<div class='dropdown'>";
        $html[] = "  <button class='btn btn-xs btn-default dropdown-toggle ' type='button' id='dropdownMenu' data-toggle='dropdown' aria-haspopup='true' aria-expanded='true' rel='tooltip' title='"._('Actions')."'> ".$action_text." <span class='caret'></span></button>";
        $html[] = "  <ul class='dropdown-menu $alignment' aria-labelledby='dropdownMenu'>";

        // loop items
        foreach ($items as $i) {
            $i = array_merge(['class' => null, 'dataparams' => null], $i);

            // visible
            if (isset($i['visible'])) {
                if ($i['visible'] != 'dropdown') {
                    continue;
                }
            }

            // title
            if ($i['type'] == 'header') {
                $html[] = "   <li class='dropdown-header'>".($i['text']).'</li>';
            } elseif ($i['type'] == 'divider') {
                // separator
                $html[] = "   <li role='separator' class='divider'></li>";
            } else {
                // item
                $html[] = "   <li><a class='$i[class]' href='$i[href]' $i[dataparams]><i class='fa fa-$i[icon]'></i> ".$i['text'].'</a></li>';
            }
        }

        // remove last divider if present
        if (strpos(end($html), 'divider') !== false) {
            array_pop($html);
        }

        // end
        $html[] = ' </ul>';
        $html[] = '</div>';

        // result
        return implode("\n", $html);
    }

    /**
     * Prints icons btn-group
     *
     * @param  array  $items  [array of items]
     * @return string
     */
    private function print_actions_buttons($items = [])
    {
        // init
        $html = [];
        // structure
        $html[] = " <div class='btn-group'>";
        // irems
        foreach ($items as $i) {
            // visible
            if (isset($i['visible'])) {
                if ($i['visible'] != 'buttons') {
                    continue;
                }
            }

            // save only links
            if ($i['type'] == 'link') {
                $html[] = " <a href='$i[href]' class='btn btn-xs btn-default $i[class]' $i[dataparams] rel='tooltip' title='".$i['text']."'><i class='fa fa-$i[icon]'></i></a>";
            }
        }

        // end
        $html[] = ' </div>';

        // result
        return implode("\n", $html);
    }
}
