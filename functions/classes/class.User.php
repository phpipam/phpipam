<?php

//
// needed for radius auth
//
use Dapphp\Radius\Radius;

interface User_interface
{
    /**
     * The active user record, e.g. the row from the `users` table.
     *
     * @return object|false
     */
    public function get_user();

    /**
     * Checks if current user is admin or not
     *
     * @param  bool  $die  (default: true)
     * @return string|bool
     */
    public function is_admin($die = true);

    /**
     * Check if 2fa is required for user
     *
     * @return bool
     */
    public function twofa_required();
}

/**
 *  User class to work with current user, authentication etc
 */
class User extends Common_functions implements User_interface
{
    const ACCESS_NONE = 0;

    const ACCESS_R = 1;

    const ACCESS_RW = 2;

    const ACCESS_RWA = 3;

    const TOTP_SECRET_LEN = 32;     // Use power of 2 for App compatibility

    /**
     * Current username
     *
     * @var string
     */
    public $username;

    /**
     * flag if user is authenticated
     *
     * (default value: false)
     *
     * @var bool
     */
    protected $authenticated = false;

    /**
     * timeout flag - is timeout reached
     *
     * (default value: false)
     *
     * @var bool
     */
    protected $timeout = false;

    /**
     * user details
     *
     * (default value: null)
     *
     * @var object
     */
    public $user;

    /**
     * flag if user is admin
     *
     * (default value: false)
     *
     * @var bool
     */
    protected $isadmin = false;

    /**
     * limit for IP block - after how many attempts user is blocked
     *
     * (default value: 5)
     *
     * @var int
     */
    public $blocklimit = 5;

    /**
     * authentication method id for user
     *
     * (default value: 1)
     *
     * @var int
     */
    private $authmethodid = 1;

    /**
     * authentication method type
     *
     * (default value: "local")
     *
     * @var string
     */
    private $authmethodtype = 'local';

    /**
     * @var bool
     */
    private $twofa = false;

    /**
     * ldap is used flag
     *
     * (default value: false)
     *
     * @var bool
     */
    private $ldap = false;

    /**
     * Users IP address
     *
     * @var mixed
     */
    private $ip;

    /**
     * Set allowed themes
     *
     * @var array
     */
    public $themes = ['white', 'dark'];

    /**
     * (json) parameters for authentication
     *
     * @var mixed
     */
    protected $authmethodparams;

    /**
     * Cryptographic functions
     *
     * @var Crypto
     */
    public $Crypto;

    /**
     * __construct function.
     *
     * @param  bool  $api  (default: false)
     */
    public function __construct(Database_PDO $database, $api = false)
    {
        parent::__construct();

        // Save database object
        $this->Database = $database;
        // set api
        $this->api = $api;
        // initialize Result
        $this->Result = new Result;

        // get settings
        $this->get_settings();

        // Log object
        $this->Log = new Logging($this->Database, $this->settings);

        // initialize Crypto
        $this->Crypto = new Crypto;
        $this->Crypto->set_user($this);

        if (PHP_SAPI !== 'cli') {
            // register new session
            $this->register_session();
            // check timeout
            $this->check_timeout();
            // set authenticated flag
            $this->is_authenticated();
            // get users IP address
            $this->block_get_ip();
            // set theme
            $this->set_user_theme();
        }
    }

    /**
     * @session management functions
     * ------------------------------
     */

    /**
     * registers new session
     *
     * @return void
     */
    private function register_session()
    {
        // not for api
        if ($this->api !== true) {
            if (! isset($_SESSION)) {
                // set session name
                $this->set_session_name();
                // set default params
                $this->set_session_ini_params();
                // register session
                $this->start_session();
            }
        }
    }

    /**
     * Start session - files or use database handler
     *
     * @return void
     */
    private function start_session()
    {
        // check if database should be set for sessions
        if (Config::ValueOf('session_storage') == 'database' && $this->settings->dbversion >= 3) {
            new Session_DB($this->Database);
        } else {
            // local
            session_start();
        }

        // Re-set HTTP session cookie with mandatory samesite=Strict attribute.
        // php native support for samesite is >=php7.3

        $session_name = session_name();
        $session_id = session_id();
        $session_lifetime = ini_get('session.cookie_lifetime');
        $session_use_cookies = ini_get('session.use_cookies');

        if ($session_use_cookies && is_string($session_id) && ! is_blank($session_id)) {
            setcookie_samesite($session_name, $session_id, $session_lifetime, true, $this->isHttps());
        }
    }

    /**
     * sets session name if specified in config file
     *
     * @return void
     */
    private function set_session_name()
    {
        $sessname = Config::ValueOf('phpsessname', 'phpipam');
        // check old name
        $old_name = session_name();
        if ($sessname != $old_name) {
            // save
            session_name($sessname);
        }
    }

    /**
     * Default session parameters for phpipam - MAX
     *
     *  gc_maxlifetime  : time for server to keep data parameters for (at least 24 hours)
     *  cookie_lifetime : time for client browser to keep cookies
     *
     * @return void
     */
    private function set_session_ini_params()
    {
        if (! isset($_SESSION)) {
            ini_set('session.gc_maxlifetime', 86400);
            ini_set('session.cookie_lifetime', 86400);
        }
    }

    /**
     * saves parameters to session after authentication succeeds
     *
     * @return void
     */
    private function write_session_parameters()
    {
        // not for api
        if ($this->api !== true) {
            // Avoid session ID fixation attacks
            session_regenerate_id(true);

            $_SESSION['ipamusername'] = $this->user->username;
            $_SESSION['ipamlanguage'] = $this->fetch_lang_details();
            $_SESSION['lastactive'] = time();
            // 2fa required ?
            if (isset($this->twofa) && $this->twofa) {
                $_SESSION['2fa_required'] = true;
            }
        }
    }

    /**
     * Update users language
     *
     * @return void
     */
    public function update_session_language()
    {
        // not for api
        if ($this->api !== true) {
            // update user object
            $this->fetch_user_details($this->username, true);
            $_SESSION['ipamlanguage'] = $this->fetch_lang_details();
        }
    }

    /**
     * Checks if user is authenticated - session is set
     *
     * @return bool
     */
    public function is_authenticated()
    {
        // if checked for subpages first check if $user is array
        if (! is_array($this->user)) {
            if (isset($_SESSION['ipamusername']) && (string) $_SESSION['ipamusername'] !== '') {
                // save username
                $this->username = $_SESSION['ipamusername'];
                // check for timeout
                if ($this->timeout === true) {
                    $this->authenticated = false;
                } else {
                    // fetch user profile and save it
                    $this->fetch_user_details($this->username);

                    $this->authenticated = true;
                    $this->reset_inactivity_time();
                    $this->update_activity_time();
                    // bind language
                    set_ui_language();
                }
            }
        }

        // return
        return $this->authenticated;
    }

    /**
     * Return the active user record
     *
     * @return object|false
     */
    public function get_user()
    {
        return $this->user;
    }

    /**
     * Check if 2fa is required for user
     *
     * @return bool
     */
    public function twofa_required()
    {
        return isset($_SESSION['2fa_required']);
    }

    /**
     * Checks if current user is admin or not
     *
     * @param  bool  $die  (default: true)
     * @return string|bool
     */
    public function is_admin($die = true)
    {
        if ($this->isadmin) {
            return true;
        }

        if ($die) {
            $this->Result->die('danger', _('Administrator level privileges required'));
        } else {
            return false;
        }

        return null;
    }

    /**
     * checks if user is authenticated, if not redirects to login page
     *
     * @param  bool  $redirect  (default: true)
     * @return string|false
     */
    public function check_user_session($redirect = true, $ignore_2fa = false)
    {
        // set url
        $url = $this->createURL();
        // not authenticated
        if ($this->authenticated === false) {
            // error print for AJAX
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] == 'XMLHttpRequest') {
                // for AJAX always check origin
                $this->check_referrer();
                // kill session
                $this->logout();
                // error
                $this->Result->die('danger', _('Please login first')."!<hr><a class='btn btn-sm btn-default' href='".$url.create_link('login')."'>"._('Login').'</a>', true);
                exit();
            }

            // timeout
            if ($this->timeout) {
                // set redirect cookie
                $this->set_redirect_cookie();
                // redirect
                if ($redirect) {
                    header('Location:'.$url.create_link('login', 'timeout'));
                }

                exit();
            }

            // set redirect cookie
            $this->set_redirect_cookie();
            // redirect
            if ($redirect) {
                header('Location:'.$url.create_link('login'));
            }

            exit();
        }

        // authenticated, do we need to do 2fa ?
        if (isset($_SESSION['2fa_required']) && $ignore_2fa !== true) {
            header('Location:'.$url.create_link('2fa'));
            exit();
        }

        // disabled
        if ($this->user->disabled == 'Yes') {
            header('Location:'.$url.create_link('login'));
            exit();
        }

        return true;
    }

    /**
     * Sets UI theme for user
     *
     * @return void
     */
    private function set_user_theme()
    {
        // set default theme if field is missing
        if (! isset($this->settings->theme)) {
            $this->settings->theme = 'dark';
        }

        // set user
        if (is_object($this->user)) {
            // use default theme from general settings
            if (! isset($this->user->theme) || @$this->user->theme == '') {
                $this->user->ui_theme = $this->settings->theme;
            } else {
                $this->user->ui_theme = $this->user->theme;
            }

            // validate
            if (! in_array($this->user->ui_theme, $this->themes)) {
                $this->user->ui_theme = 'white';
            }
        }
    }

    /**
     * Check if users timeout expired
     *     if yes set timeout flag
     *
     * @return void
     */
    private function check_timeout()
    {
        // session set
        if (isset($_SESSION['lastactive'])) {
            if (! is_blank($this->settings->inactivityTimeout) && (time() - @$_SESSION['lastactive']) > $this->settings->inactivityTimeout) {
                $this->timeout = true;
                unset($_SESSION['lastactive']);
            }
        }
    }

    /**
     * resets inactivity time after each successful login
     *
     * @return void
     */
    private function reset_inactivity_time()
    {
        if ($this->timeout !== true) {
            $_SESSION['lastactive'] = time();
        }
    }

    /**
     * Reads and validates redirect cookie
     *
     * @return string|false
     */
    public function get_redirect_cookie()
    {
        if (! isset($_COOKIE['phpipamredirect'])) {
            return false;
        }

        $urlpath = $_COOKIE['phpipamredirect'];

        if (! is_string($urlpath) || is_blank($urlpath) || ! filter_var('https://ipam/'.$urlpath, FILTER_VALIDATE_URL, FILTER_FLAG_PATH_REQUIRED)) {
            return false;
        }

        // ignore login / logout
        if (strpos($urlpath, 'login') !== false || strpos($urlpath, 'logout') !== false) {
            return false;
        }

        return $urlpath;
    }

    /**
     * Saves redirect cookie if session times out
     *
     * @return void
     */
    private function set_redirect_cookie()
    {
        // save current redirect value
        if (isset($_SERVER['SCRIPT_URL'])) {
            if (
                in_array($_SERVER['SCRIPT_URL'], ['/login/', 'logout', '?page=login', '?page=logout', 'index.php?page=login', 'index.php?page=logout', '/', '%2f'])
            ) {
                return;
            }
        }

        if (Config::ValueOf('trust_x_forwarded_headers') === true && isset($_SERVER['HTTP_X_FORWARDED_URI'])) {
            $uri = $_SERVER['HTTP_X_FORWARDED_URI'];
        } elseif (isset($_SERVER['REQUEST_URI'])) {
            $uri = $_SERVER['REQUEST_URI'];
        } else {
            return;
        }

        setcookie_samesite('phpipamredirect', preg_replace('/^\/+/', '/', (string) $uri), 120, true, $this->isHttps());
    }

    /**
     * Checks if system is in maintaneance mode and exits if it is
     *
     * @param  bool  $is_popup  (default: false)
     * @return void
     */
    public function check_maintaneance_mode($is_popup = false)
    {
        if ($this->settings->maintaneanceMode == '1' && $this->user->username != 'Admin') {
            if ($is_popup) {
                $this->Result->die('warning', "<i class='fa fa-info'></i> "._('System is running in maintenance mode').' !', true);
            } else {
                $this->Result->die('warning text-center nomargin', "<i class='fa fa-info'></i> "._('System is running in maintenance mode').' !');
            }
        }
    }

    /**
     * Sets maintaneance mode
     *
     * @param  bool  $on  (default: false)
     */
    public function set_maintaneance_mode($on = false)
    {
        // set mode status
        $maintaneance_mode = $on ? '1' : '0';
        // execute
        try {
            $this->Database->updateObject('settings', ['id' => 1, 'maintaneanceMode' => $maintaneance_mode], 'id');
        } catch (Exception $exception) {
        }

        // the settings row is read through the cache
        $this->cache_reset();
    }

    /**
     * Migrate resolve_subnets from config.php to database
     * for versions older than 1.31
     *
     *
     * @return void
     */
    public function migrate_resolve_subnets()
    {
        // read config.php
        $config = Config::ValueOf('config');

        // check for array and values
        if (! isset($config['resolve_subnets']) || ! is_array($config['resolve_subnets']) || count($config['resolve_subnets']) == 0) {
            return;
        }

        foreach ($config['resolve_subnets'] as $subnetId) {
            $update = ['id' => $subnetId, 'resolveDNS' => 1];
            // update
            try {
                $this->Database->updateObject('subnets', $update);
            } catch (Exception $e) {
            }
        }

        // the cached subnet rows still carry the old resolveDNS flag
        $this->cache_reset();

        // print that is can be deleted
        $this->Result->warn('warning', '$config[resolve_subnets] '._('was migrated to database. It can be deleted from config.php'));
    }

    /**
     * @miscellaneous methods
     * ------------------------------
     */

    /**
     * Checks AJAX loaded pages for proper origin
     *
     * @return void
     */
    private function check_referrer()
    {
        if ((! isset($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH'] != 'XMLHttpRequest') && ($_SERVER['HTTP_ORIGIN'] != $_SERVER['HTTP_HOST'])) {
            // write log and die
            $this->Log->write('referrer_check', _('Page not referred properly'), 0);
            $this->Result->die('danger', _('Page not referred properly'));
        }
    }

    /**
     * fetches default language
     *
     * @return object
     */
    public function get_default_lang()
    {
        try {
            $lang = $this->Database->findObject('lang', 'l_id', $this->settings->defaultLang);
        } catch (Exception $exception) {
            $this->debugging ?: $this->Result->warn('danger', _('Database error: ').$exception->getMessage());
        }

        return $lang;
    }

    /**
     * Sets available authentication methods
     *
     *    Can be extended by reading set properties from set field options
     *
     * @return array
     */
    public function fetch_available_auth_method_types()
    {
        $types = ['AD', 'LDAP', 'NetIQ', 'Radius', 'SAML2'];

        if ($this->settings->dbversion >= 49) {
            $types[] = 'OIDC';
        }

        return $types;
    }

    /**
     * Sets available $_SERVER HTTP authentication types
     *
     * @return array
     */
    public function fetch_available_server_http_auth_vars()
    {
        return ['PHP_AUTH_USER', 'AUTH_USER', 'LOGON_USER', 'REMOTE_USER'];
    }

    /**
     * @favourite methods
     * ------------------------------
     */

    /**
     * Fetches details for users favourite subnets
     *
     * @return array
     */
    public function fetch_favourite_subnets()
    {
        if (is_blank($this->user->favourite_subnets)) {
            return [];
        }

        // store to array
        $subnets = explode(';', (string) $this->user->favourite_subnets);
        $subnets = array_filter($subnets);

        $fsubnets = [];
        // fetch details for each subnet
        foreach ($subnets as $id) {
            $query = 'select `su`.`id`, `su`.`id` as `subnetId`,`se`.`id` as `sectionId`, `subnet`, `mask`,`isFull`,`su`.`description`,`se`.`description` as `section`, `vlanId`, `isFolder`
                     from `subnets` as `su`, `sections` as `se` where `su`.`id` = ? and `su`.`sectionId` = `se`.`id` limit 1;';

            try {
                $fsubnet = $this->Database->getObjectQuery('subnets', $query, [$id]);
            } catch (Exception $e) {
                $this->Result->warn('danger', _('Error: ').$e->getMessage());

                return [];
            }

            // out array if sql was able to retrieve info for the favourite
            if (is_object($fsubnet)) {
                $fsubnets[] = (array) $fsubnet;
            }
        }

        return $fsubnets;
    }

    /**
     * Edit users favourites
     *
     * @param  mixed  $action
     * @param  mixed  $subnetId
     * @return bool
     */
    public function edit_favourite($action, $subnetId)
    {
        // execute
        if ($action == 'remove') {
            return $this->remove_favourite($subnetId);
        }

        if ($action == 'add') {
            return $this->add_favourite($subnetId);
        }

        return false;
    }

    /**
     * Remove subnet from user favourite subnets
     *
     * @param  mixed  $subnetId
     * @return bool
     */
    private function remove_favourite($subnetId)
    {
        // set old favourite subnets
        $old_favourites = explode(';', (string) $this->user->favourite_subnets);
        // set new
        $new_favourites = implode(';', array_diff($old_favourites, [$subnetId]));
        // update
        try {
            $this->Database->updateObject('users', ['favourite_subnets' => $new_favourites, 'id' => $this->user->id], 'id');
        } catch (Exception $exception) {
            return false;
        }

        // user rows are read through the cache by the admin and group pages
        $this->cache_reset();

        return true;
    }

    /**
     * Add subnet to user favourite subnets
     *
     * @param  int  $subnetId
     * @return bool
     */
    private function add_favourite($subnetId)
    {
        // set old favourite subnets
        $old_favourites = explode(';', (string) $this->user->favourite_subnets);
        $old_favourites = is_array($old_favourites) ? $old_favourites : [];
        // set new
        $new_favourites = implode(';', array_merge([$subnetId], $old_favourites));
        // update
        try {
            $this->Database->updateObject('users', ['favourite_subnets' => $new_favourites, 'id' => $this->user->id], 'id');
        } catch (Exception $exception) {
            return false;
        }

        // user rows are read through the cache by the admin and group pages
        $this->cache_reset();

        return true;
    }

    /**
     * Checks if subnet is in users favourite subnets
     *
     * @param  int  $subnetId
     * @return bool
     */
    public function is_subnet_favourite($subnetId)
    {
        // check if in array
        $subnets = explode(';', (string) $this->user->favourite_subnets);
        $subnets = array_filter($subnets);

        // result
        return in_array($subnetId, $subnets);
    }

    /**
     * Checks if folder is favourite - alias for is subnet favourite
     *
     * @param  mixed  $subnetId
     * @return bool
     */
    public function is_folder_favourite($subnetId)
    {
        return $this->is_subnet_favourite($subnetId);
    }

    /**
     * @authentication functions
     * -------------------------------
     */

    /**
     * Logout the current user
     *
     * @return void
     */
    public function logout()
    {
        $this->authenticated = false;
        $this->user = null;
        $this->username = null;

        $_SESSION = [];

        if (ini_get('session.use_cookies') && ! headers_sent()) {
            setcookie_samesite(session_name(), '', -86400, true, $this->isHttps());
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /**
     * Check if HTTP username exists
     *
     * @param  string  $username
     * @return bool
     */
    public function is_valid_http_user($username)
    {
        if (! is_string($username) || $username === '') {
            return false;
        }

        try {
            $user = $this->Database->findObject('users', 'username', $username);
        } catch (Exception $exception) {
            return false;
        }

        if (! is_object($user)) {
            return false;
        }

        return $user->authMethod == 2;
    }

    /**
     * Main function for authenticating users
     *
     *    > tries to fetch user details from database by username
     *    > sets authentication method and checks validity
     *    > authenticates
     *
     * @param  string  $username
     * @param  string  $password
     * @param  bool|string  $sso  false: password login
     *                            true|'SAML2': user asserted by a validated SAML2 response
     *                            'OIDC': user asserted by a validated OpenID Connect ID token
     * @return void
     */
    public function authenticate($username, $password, $sso = false)
    {
        // legacy callers pass true for SAML2
        if ($sso === true) {
            $sso = 'SAML2';
        }

        // first we need to check if username exists
        if ($sso === 'OIDC') {
            // identity comes from the ID token only, never from an existing session
            $this->reset_authentication_state();
            $this->fetch_user_details($username, true);
        } else {
            $this->fetch_user_details($username);
        }

        // set method type if set, otherwise presume local auth
        $this->authmethodid = ! is_blank(@$this->user->authMethod) ? $this->user->authMethod : 1;

        // 2fa
        if ($this->user->{'2fa'}) {
            $this->twofa = true;
        }

        // get authentication method details
        $this->get_auth_method_type();

        // set method name variable
        $authmethodtype = $this->authmethodtype;

        if ($sso === 'SAML2') {
            $authmethodtype = 'auth_SAML2';
        } elseif ($sso === 'OIDC') {
            $this->check_oidc_auth_method($username);
        } elseif ($sso !== false) {
            $this->Result->die('danger', _('Error: Invalid authentication method'));
        }

        if ($authmethodtype == 'auth_SAML2' && $sso !== 'SAML2') {
            $this->Result->die('danger', _('Please use')." <a href='".create_link('saml2')."'>"._('login').'</a>!');
        }

        if ($authmethodtype == 'auth_OIDC' && $sso !== 'OIDC') {
            // password or API login attempt for an account that must use the identity provider
            $this->block_ip();
            $this->log_failed_access($username);
            $this->Log->write(_('User login'), _('Password login attempted for OIDC account'), 1, $username);
            if ($this->api) {
                $this->Result->die('danger', _('Invalid username or password'));
            }

            $this->Result->die('danger', _('Please use')." <a href='".create_link('oidc')."'>"._('OIDC login').'</a>!');
        }

        // authenticate
        switch ($authmethodtype) {
            case 'auth_local':
                $this->auth_local($username, $password);
                break;
            case 'auth_AD':
                $this->auth_AD($username, $password);
                break;
            case 'auth_http':
                $this->auth_http($username);
                break;
            case 'auth_LDAP':
                $this->auth_LDAP($username, $password);
                break;
            case 'auth_NetIQ':
                $this->auth_NetIQ($username, $password);
                break;
            case 'auth_Radius':
                $this->auth_Radius($username, $password);
                break;
            case 'auth_SAML2':
                $this->auth_SAML2($username);
                break;
            case 'auth_OIDC':
                $this->auth_OIDC($username);
                break;
            default:
                $this->Log->write(_('User login'), _('Error: Invalid authentication method'), 2);
                $this->Result->die('danger', _('Error: Invalid authentication method'));
        }
    }

    /**
     * tries to fetch user details from database by username if not already existing locally
     *
     * @param  string  $username
     * @param  bool  $force
     * @return void
     */
    public function fetch_user_details($username, $force = false)
    {
        // only if not already active
        if (! is_object($this->user) || $force) {
            try {
                $user = $this->Database->findObject('users', 'username', $username);
            } catch (Exception $e) {
                $this->Result->die('danger', _('Error: ').$e->getMessage());
            }

            if (! is_object($user)) {
                $this->block_ip();
                $this->log_failed_access($username);
                $this->Log->write(_('User login'), _('Invalid username'), 2, $username);
                $this->Result->die('danger', _('Invalid username or password'));
            }

            // admin?
            if ($user->role == 'Administrator') {
                $this->isadmin = true;
            }

            $this->user = $user;

            // register permissions
            $this->register_user_module_permissions();
        }
    }

    /**
     * Fetch all languages from database.
     *
     * @return array
     */
    public function fetch_langs()
    {
        try {
            $langs = $this->Database->getObjects('lang', 'l_id');
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // return
        return $langs;
    }

    /**
     * fetches language details from database
     *
     * @return string
     */
    private function fetch_lang_details()
    {
        // fetch from db
        try {
            $lang = $this->Database->findObject('lang', 'l_id', $this->user->lang);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // return code
        return $lang->l_code;
    }

    /**
     * Fetches name and details of authentication method (local, AD, LDAP, ...) from DB and saves them to var
     *
     * @return void
     */
    private function get_auth_method_type()
    {
        try {
            $method = $this->Database->getObject('usersAuthMethod', $this->authmethodid);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Error: ').$exception->getMessage());
        }

        // save method name if existing
        if ($method !== false) {
            $this->authmethodtype = 'auth_'.$method->type;
            $this->authmethodparams = $method->params;
        }
    }

    /**
     * Return HTTP authenticated user e.g $_SERVER['PHP_AUTH_USER']
     *
     * @return string
     */
    public function fetch_http_auth_user()
    {
        $auth_method = $this->fetch_object('usersAuthMethod', 'id', 2);
        if (! is_object($auth_method)) {
            return '';
        }

        $auth_method->params = db_json_decode($auth_method->params);
        $server_var = $auth_method->params->server_var ?? 'PHP_AUTH_USER';
        if (! in_array($server_var, $this->fetch_available_server_http_auth_vars())) {
            $server_var = 'PHP_AUTH_USER';
        }

        $prefix = (string) ($auth_method->params->prefix ?? '');
        $user_name = (string) ($_SERVER[$server_var] ?? '');

        if ($prefix !== '' &&
            strlen($user_name) > strlen($prefix) &&
            substr($user_name, 0, strlen($prefix)) === $prefix
        ) {
            $user_name = substr($user_name, strlen($prefix));
        }

        return $user_name;
    }

    /**
     * local user authentication method, authenticates users through local DB entry
     * we provide user object from DB, and username/password entered by users
     *
     * @param  mixed  $username
     * @param  mixed  $password
     * @return void
     */
    private function auth_local($username, $password)
    {
        // auth ok
        if (hash_equals($this->user->password, crypt((string) $password, (string) $this->user->password))) {
            // check login restrictions for authenticated user
            $this->check_login_restrictions($username);

            // save to session
            $this->write_session_parameters();

            $this->Result->warn('success', _('Login successful'));
            $this->Log->write(_('User login'), _('User').' '.$this->user->real_name.' '._('logged in'), 0, $username);

            // write last logintime
            $this->update_login_time();

            // remove possible blocked IP
            $this->block_remove_entry();
        } else {
            // auth failed
            // add blocked count
            $this->block_ip();
            $this->log_failed_access($username);

            $this->Log->write(_('User login'), _('Invalid username or password'), 2, $username);

            // apache
            if ($this->fetch_http_auth_user() !== '' && $this->api !== true) {
                $this->show_http_login();
            } else {
                $this->Result->die('danger', _('Invalid username or password'));
            }
        }
    }

    /**
     * HTTP REMOTE_USER authentication, the user is already authenticated
     * by the web server so just create the session
     *
     * @param  mixed  $username
     * @return void
     */
    public function auth_http($username)
    {
        if ((string) $username === $this->fetch_http_auth_user()) {
            // check login restrictions for authenticated user
            $this->check_login_restrictions($username);

            // save to session
            $this->write_session_parameters();

            $this->Log->write(_('User login'), _('User').' '.$this->user->real_name.' '._('logged in'), 0, $username);
            $this->Result->warn('success', _('Login successful'));

            // write last logintime
            $this->update_login_time();

            // remove possible blocked IP
            $this->block_remove_entry();
        } else {
            // add blocked count
            $this->block_ip();
            $this->log_failed_access($username);

            $this->Log->write(_('User login'), _('Invalid auth_http attempt'), 2, $username);
            $this->Result->die('danger', _('Invalid username or password'));
        }
    }

    /**
     * Shows login prompt for apache logins
     *
     * @return void
     */
    private function show_http_login()
    {
        header('WWW-Authenticate: Basic realm="phpIPAM authentication"');
        header('HTTP/1.0 401 Unauthorized');
        print 'Authentication failed';
        exit;
    }

    /**
     * Connect to a directory given our auth method settings
     *
     *Connect using adLDAP
     *
     * @param  mixed  $authparams
     * @return adLDAP object
     */
    private function directory_connect($authparams)
    {
        // adLDAP script
        require_once __DIR__.'/../adLDAP/src/adLDAP.php';
        $dirparams = [];
        $dirparams['base_dn'] = @$authparams['base_dn'];
        $dirparams['ad_port'] = @$authparams['ad_port'];
        $dirparams['account_suffix'] = @$authparams['account_suffix'];
        $dirparams['domain_controllers'] = explode(';', str_replace(' ', '', (string) $authparams['domain_controllers']));
        // set ssl and tls separate for ldap and AD
        if ($this->ldap) {
            // set ssl and tls
            $dirparams['use_ssl'] = false;
            $dirparams['use_tls'] = false;
            // Support the pre-1.2 auth settings as well as the current version
            // TODO: remove legacy support at some point
            if ($authparams['ldap_security'] == 'tls' || ! empty($authparams['use_tls'])) {
                $dirparams['use_tls'] = true;
            } elseif ($authparams['ldap_security'] == 'ssl' || ! empty($authparams['use_ssl'])) {
                $dirparams['use_ssl'] = true;
            }

            if (isset($authparams['admin_username']) && isset($authparams['admin_password'])) {
                $dirparams['admin_username'] = $authparams['adminUsername'];
                $dirparams['admin_password'] = $authparams['adminPassword'];
            }
        } else {
            $dirparams['use_ssl'] = @$authparams['use_ssl'];
            $dirparams['use_tls'] = @$authparams['use_tls'];
        }

        // open connection
        try {
            // Initialize adLDAP
            $dirconn = new adLDAP($dirparams);
        } catch (adLDAPException $adldapException) {
            $this->Log->write(_('Directory connection error'), _('Failed to connect').': '.$adldapException->getMessage(), 2);
            $this->Result->die('danger', _('Error: ').$adldapException->getMessage());
        }

        return $dirconn;
    }

    /**
     *    Authenticate against a directory
     *
     *    Authenticates users against a directory - AD or LDAP
     *    Using library > adLDAP - LDAP Authentication with PHP for Active Directory
     *    http://adldap.sourceforge.net
     *
     * @param  array  $authparams
     * @param  string  $username
     * @param  string  $password
     * @return void
     */
    private function directory_authenticate($authparams, $username, $password)
    {
        // set method
        $method = $this->ldap ? 'LDAP' : 'AD';
        // connect
        $adldap = $this->directory_connect($authparams);

        // authenticate
        try {
            if ($adldap->authenticate($username, $password)) {
                // check login restrictions for authenticated user
                $this->check_login_restrictions($username);

                // save to session
                $this->write_session_parameters();

                $this->Log->write($method.' '._('login'), _('User').' '.$this->user->real_name.' '._('logged in via').' '.$method, 0, $username);
                $this->Result->warn('success', $method.' '._('Login successful'));

                // write last logintime
                $this->update_login_time();
                // remove possible blocked IP
                $this->block_remove_entry();
            } else {
                // add blocked count
                $this->block_ip();
                $this->log_failed_access($username);
                $this->Log->write($method.' '._('login'), _('User').' '.$username.' '._('failed to authenticate against').' '.$method, 1, $username);
                $this->Result->die('danger', _('Invalid username or password'));
            }
        } catch (adLDAPException $adldapException) {
            $this->Log->write(_('Error'), _('Something went wrong during auth: ').$adldapException->getMessage(), 2, $username);
            $this->Result->die('danger', _('Error: ').$adldapException->getMessage());
        }
    }

    /**
     * AD (Active directory) authentication function
     *
     *
     * @param  mixed  $username
     * @param  mixed  $password
     * @return void
     */
    private function auth_AD($username, $password)
    {
        // parse settings for LDAP connection and store them to array
        $authparams = db_json_decode($this->authmethodparams, true);
        // authenticate
        $this->directory_authenticate($authparams, $username, $password);
    }

    /**
     *    LDAP authentication
     *    same as AD authentication, only set the LDAP flag to true
     *
     * @param  mixed  $username
     * @param  mixed  $password
     * @return void
     */
    private function auth_LDAP($username, $password)
    {
        // parse settings for LDAP connection and store them to array
        $authparams = db_json_decode($this->authmethodparams, true);
        $this->ldap = true;                            // set ldap flag

        // set uid
        if (! empty($authparams['uid_attr'])) {
            $udn = $authparams['uid_attr'].'='.$username;
        } else {
            $udn = 'uid='.$username;
        }

        // set DN
        if (! empty($authparams['users_base_dn'])) {
            $udn = $udn.','.$authparams['users_base_dn'];
        } else {
            $udn = $udn.','.$authparams['base_dn'];
        }

        // authenticate
        $this->directory_authenticate($authparams, $udn, $password);
    }

    /**
     * NetIQ authentication
     * same as AD authentication, only add cn= before username
     *
     * @param  mixed  $username
     * @param  mixed  $password
     * @return void
     */
    private function auth_NetIQ($username, $password)
    {
        $this->auth_AD('cn='.$username, $password);
    }

    /**
     * Authenticates user on radius server
     *
     * GH: https://github.com/dapphp/radius
     *
     * @param  mixed  $username
     * @param  mixed  $password
     * @return void
     */
    private function auth_Radius($username, $password)
    {
        // decode radius parameters
        $params = db_json_decode($this->authmethodparams);

        // init client
        $client = new Radius;
        // set params
        $client->setServer($params->hostname)
            ->setSecret($params->secret)
            ->setRadiusSuffix($params->suffix)
            ->setAuthenticationPort($params->port)
            ->setTimeout($params->timeout)
            ->setNasIpAddress(gethostbyname(gethostname()))
            ->setAttribute(32, 'login');

        // debug?
        if ($this->debugging) {
            $client->setDebug(true);
        }

        // pap
        if (! isset($params->authProtocol) || @$params->authProtocol == 'pap') {
            $authenticated = $client->accessRequest($username, $password);
        } elseif ($params->authProtocol == 'chap') {
            // chap-md5
            $client->setChapPassword($password);
            $authenticated = $client->accessRequest($username);
        } elseif ($params->authProtocol == 'mschapv1') {
            // mschapv1
            $client->setMSChapPassword($password);
            $authenticated = $client->accessRequest($username);
        } elseif ($params->authProtocol == 'mschapv2') {
            // mschapv2
            $authenticated = $client->accessRequestEapMsChapV2($username, $password);
        } else {
            // fault
            $this->Result->die('danger', _('Invalid radius authentication method'));
        }

        // authenticate user
        if ($authenticated === true) {
            // check login restrictions for authenticated user
            $this->check_login_restrictions($username);
            // save to session
            $this->write_session_parameters();

            $this->Log->write(_('Radius login'), _('User').' '.$this->user->real_name.' '._('logged in via radius'), 0, $username);
            $this->Result->warn('success', _('Radius login successful'));

            // write last logintime
            $this->update_login_time();
            // remove possible blocked IP
            $this->block_remove_entry();
        } else {
            // add blocked count
            $this->block_ip();
            $this->log_failed_access($username);
            $this->Log->write(_('Radius login'), _('Failed to authenticate user on radius server'), 2, $username);
            $this->Result->die('danger', _('Invalid username or password'));
            // debug ?
            if ($this->debugging) {
                print "<pre style='width:700px;margin:auto;margin-top:10px;'>";
                print 'Access-Request failed with error '.$client->getErrorMessage().' ('.$client->getErrorCode().')';
                print '</pre>';
            }
        }
    }

    /**
     * SAML2 auth
     *
     * @param  mixed  $username
     * @return void
     */
    private function auth_SAML2($username)
    {
        // check login restrictions for authenticated user
        $this->check_login_restrictions($username);

        // save to session
        $this->write_session_parameters();

        $this->Log->write(_('SAML2 login'), _('User').' '.$this->user->real_name.' '._('logged in via SAML2'), 0, $username);
        $this->Result->warn('success', _('SAML2 login successful'));

        // write last logintime
        $this->update_login_time();
        // remove possible blocked IP
        $this->block_remove_entry();
    }

    /**
     * OpenID Connect auth
     *
     * The caller has already verified the ID token and mapped it to $username.
     *
     * @param  string  $username
     * @return void
     */
    private function auth_OIDC($username)
    {
        // check login restrictions for authenticated user
        $this->check_login_restrictions($username);

        // save to session
        $this->write_session_parameters();

        $this->Log->write(_('OIDC login'), _('User').' '.$this->user->real_name.' '._('logged in via OIDC'), 0, $username);
        $this->Result->warn('success', _('OIDC login successful'));

        // write last logintime
        $this->update_login_time();
        // remove possible blocked IP
        $this->block_remove_entry();
    }

    /**
     * Refuse an OIDC login unless the account is assigned to the OIDC authentication method
     *
     * Stops a verified ID token for "Admin" or any other local or directory
     * account from logging in as that account.
     *
     * @param  string  $username
     * @return void
     */
    private function check_oidc_auth_method($username)
    {
        $oidc = $this->fetch_object('usersAuthMethod', 'type', 'OIDC');

        if ($this->authmethodtype !== 'auth_OIDC' || ! is_object($oidc) || (int) $this->authmethodid !== (int) $oidc->id) {
            $this->block_ip();
            $this->log_failed_access($username);
            $this->Log->write(_('OIDC login'), _('User is not configured for OIDC authentication'), 2, $username);
            $this->Result->die('danger', _('User is not configured for OIDC authentication'));
        }
    }

    /**
     * Forget any previously authenticated user before a new identity is established
     *
     * Clears the session as well, so state such as an earlier user switch
     * or a pending 2FA prompt cannot carry over to the new user.
     *
     * @return void
     */
    private function reset_authentication_state()
    {
        $this->authenticated = false;
        $this->user = null;
        $this->username = null;
        $this->isadmin = false;
        $this->twofa = false;

        if ($this->api !== true && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
        }
    }

    /**
     * Check for any login restrictions after user has authenticated
     *
     * @param  string  $username
     * @return void
     */
    private function check_login_restrictions($username = '')
    {
        // is account disabled ?
        if ($this->user->disabled == 'Yes') {
            $this->log_failed_access($username);
            $this->Log->write(_('login'), _('User account is disabled'), 2, $username);
            $this->Result->die('danger', _('User account is disabled'));
        } elseif ($this->settings->dbversion >= 40 && $this->settings->{'passkeys'} == '1') {
            // is passkey login enforced ?
            if ($this->user->passkey_only == 1) {
                // check passkeys
                $user_passkeys = $this->get_user_passkeys($this->user->id);

                // make sure it has passkeys configured
                if (count($user_passkeys) > 0) {
                    $this->log_failed_access($username);
                    $this->Log->write(_('Passkey login'), _('Passkey required for login'), 2, $username);
                    $this->Result->die('danger', _('Only passkey authentication is possible for this account'));
                }
            }
        }
    }

    /**
     * Process succesfull passkey auth
     *
     * @param  string  $credentialId
     * @param  string  $encodedCredential
     * @param  string  $keyId
     * @return bool
     */
    public function auth_passkey($credentialId = '', $encodedCredential = '', $keyId = '')
    {
        // save passkey
        $this->update_passkey($credentialId, $encodedCredential);

        // get user details from authenticated user_id
        $this->fetch_passkey_user_details();

        // failure
        if (! isset($this->user->username)) {
            header('HTTP/1.1 500 Cannot fetch credentials from userid');
            throw new Exception('Cannot fetch credentials from userid');
        }

        // set session parameters
        $_SESSION['ipamusername'] = $this->user->username;
        $_SESSION['ipamlanguage'] = $this->fetch_lang_details();
        $_SESSION['keyId'] = $keyId;
        $_SESSION['lastactive'] = time();

        // remove passkey temp session user id
        $this->clear_passkey_user_id();

        // save to session
        $this->write_session_parameters();
        // log
        $this->Log->write(_('User login'), _('User').' '.$this->user->real_name.' '._('logged in'), 0);

        // write last logintime
        $this->update_login_time();

        // remove possible blocked IP
        $this->block_remove_entry();

        // ok
        return true;
    }

    /* @passkeys -------------------- */

    /**
     * Fetch user details based on passkey ID
     *
     * @return void
     */
    private function fetch_passkey_user_details()
    {
        try {
            $user = $this->Database->getObject('users', $this->get_passkey_user_id());

            if (! is_null($user)) {
                $this->user = $user;
            } else {
                header('HTTP/1.1 404 Not found');
                $this->block_ip();
                $this->Log->write(_('User login'), _('Failed passkey login'), 2, $this->get_passkey_user_id());
            }
        } catch (Exception $exception) {
            header('HTTP/1.1 500 '.$exception->getMessage());

            return;
        }
    }

    /**
     * Get passkeys for user
     *
     * @param  bool  $user_id
     * @return array
     */
    public function get_user_passkeys($user_id = false)
    {
        // set userId
        $user_id = $user_id === false ? $this->user->id : $user_id;
        try {
            return $this->Database->findObjects('passkeys', 'user_id', $user_id);
        } catch (Exception $exception) {
            ! $this->debugging ?: $this->Result->warn('danger', $exception->getMessage());
        }
    }

    /**
     * Get passkey for user based on key_id
     *
     * @param  bool  $keyId
     * @return object|null
     */
    public function get_user_passkey_by_keyId($keyId = false)
    {
        try {
            return $this->Database->findObject('passkeys', 'keyId', $keyId);
        } catch (Exception $exception) {
            ! $this->debugging ?: $this->Result->warn('danger', $exception->getMessage());
        }
    }

    /**
     * Save new passkey
     *
     * @param  string  $credential
     * @param  string  $credentialId
     * @param  string  $keyId
     * @return bool
     */
    public function save_passkey($credential = '', $credentialId = null, $keyId = null)
    {
        try {
            $this->Database->insertObject('passkeys', ['user_id' => $this->user->id, 'credentialId' => $credentialId, 'credential' => $credential, 'keyId' => $keyId, 'created' => date('Y-m-d H:i:s')]);

            // passkeys are read through the cache by administration/users
            $this->cache_reset();

            // ok
            return true;
        } catch (Exception $exception) {
            header('HTTP/1.1 500 '.$exception->getMessage());
            throw $exception;
        }
    }

    /**
     * Rename passkey
     *
     * @param  int  $id
     * @param  string  $comment
     * @return bool
     */
    public function rename_passkey($id = 0, $comment = '')
    {
        try {
            $this->Database->updateObject('passkeys', ['id' => $id, 'comment' => $comment]);

            // passkeys are read through the cache by administration/users
            $this->cache_reset();

            return true;
        } catch (Exception $exception) {
            $this->debugging ?: $this->Result->warn('danger', _('Database error: ').$exception->getMessage());

            return false;
        }
    }

    /**
     * Delete passkey
     *
     * @param  int  $id
     * @return bool
     */
    public function delete_passkey($id = 0)
    {
        try {
            $this->Database->deleteObject('passkeys', $id);

            // passkeys are read through the cache by administration/users
            $this->cache_reset();

            return true;
        } catch (Exception $exception) {
            $this->debugging ?: $this->Result->warn('danger', _('Database error: ').$exception->getMessage());

            return false;
        }
    }

    /**
     * Update passkey on succesfull login
     *
     * @param  string  $credentialId
     * @param  string  $updated_credential
     * @return bool
     */
    public function update_passkey($credentialId = '', $updated_credential = '')
    {
        try {
            $this->Database->updateObject('passkeys', ['credentialId' => $credentialId, 'credential' => $updated_credential, 'used' => date('Y-m-d H:i:s')], 'credentialId');

            // passkeys are read through the cache by administration/users
            $this->cache_reset();

            // ok
            return true;
        } catch (Exception $exception) {
            header('HTTP/1.1 500 '.$exception->getMessage());

            return false;
        }
    }

    /**
     * Save authneitcation user id to session
     *
     * @param  int  $userid
     */
    public function set_passkey_user_id($userid = 0)
    {
        $_SESSION['passkey_user_id'] = $userid;
    }

    /**
     * Return user id
     *
     * @return int
     */
    public function get_passkey_user_id()
    {
        return $_SESSION['passkey_user_id'];
    }

    /**
     * Remove temporary clear_passkey_user_id
     *
     * @return void
     */
    public function clear_passkey_user_id()
    {
        unset($_SESSION['passkey_user_id']);
    }

    /**
     *    @crypt functions
     *    ------------------------------
     */

    /**
     *    function to crypt user pass, randomly generates salt. Use sha256 if possible, otherwise Blowfish or md5 as fallback
     *
     *        types:
     *            CRYPT_MD5 == 1           (Salt starting with $1$, 12 characters )
     *            CRYPT_BLOWFISH == 1        (Salt starting with $2a$. The two digit cost parameter: 09. 22 characters )
     *            CRYPT_SHA256 == 1        (Salt starting with $5$rounds=5000$, 16 character salt.)
     *            CRYPT_SHA512 == 1        (Salt starting with $6$rounds=5000$, 16 character salt.)
     *
     * @param  mixed  $input
     * @return string
     */
    public function crypt_user_pass($input)
    {
        // initialize salt
        $salt = '';
        // set possible salt characters in array
        $salt_chars = array_merge(range('A', 'Z'), range('a', 'z'), range(0, 9));
        // loop to create salt
        for ($i = 0; $i < 22; $i++) {
            $salt .= $salt_chars[array_rand($salt_chars)];
        }

        // get prefix
        $prefix = $this->detect_crypt_type();

        // return crypted variable
        return crypt((string) $input, $prefix.$salt);
    }

    /**
     *    this function will detect highest crypt type to use for system
     *
     * @return string
     */
    private function detect_crypt_type()
    {
        if (CRYPT_SHA512 == 1) {
            return '$6$rounds=3000$';
        }

        if (CRYPT_SHA256 == 1) {
            return '$5$rounds=3000$';
        }

        if (CRYPT_BLOWFISH == 1) {
            return '$2y$'.str_pad(random_int(4, 31), 2, 0, STR_PAD_LEFT).'$';
        }

        if (CRYPT_MD5 == 1) {
            return '$5$rounds=3000$';
        }

        $this->Result->die('danger', _('No crypt types supported'));

        return null;
    }

    /**
     * Returns crypt type used to encrypt password
     *
     * @return string
     */
    public function return_crypt_type()
    {
        if (CRYPT_SHA512 == 1) {
            return 'CRYPT_SHA512';
        }

        if (CRYPT_SHA256 == 1) {
            return 'CRYPT_SHA256';
        }

        if (CRYPT_BLOWFISH == 1) {
            return 'CRYPT_BLOWFISH';
        }

        if (CRYPT_MD5 == 1) {
            return 'CRYPT_MD5';
        }

        return _('No crypt types supported');
    }

    /**
     * Updates users password
     *
     * @param  mixed  $password
     * @return void
     */
    public function update_user_pass($password)
    {
        try {
            $this->Database->updateObject('users', ['password' => $this->crypt_user_pass($password), 'passChange' => 'No', 'id' => $this->user->id], 'id');
        } catch (Exception $exception) {
            $this->Result->die('danger', $exception->getMessage());
        }

        // user rows are read through the cache by the admin and group pages
        $this->cache_reset();

        $this->Result->warn('success', _('Hi').', '.$this->user->real_name.', '._('your password was updated').". <a class='btn btn-sm btn-default' href='".create_link('dashboard')."'>Dashboard</a>");
    }

    /**
     *    @updating user methods
     *    ------------------------------
     */

    /**
     * User self update method
     */
    public function self_update(Params $post): bool
    {
        // remove theme
        if ($post->theme == 'default') {
            $post->theme = '';
        }

        // set items to update
        $items = [
            'real_name' => $post->real_name,
            'mailNotify' => $post->mailNotify == 'Yes' ? 'Yes' : 'No',
            'mailChangelog' => $post->mailChangelog == 'Yes' ? 'Yes' : 'No',
            'email' => $this->validate_email($post->email) ? $post->email : '',
            'lang' => $post->lang,
            'id' => $this->user->id,
            // display
            'compressOverride' => $post->compressOverride,
            'hideFreeRange' => $this->verify_checkbox($post->hideFreeRange),
            'menuType' => $this->verify_checkbox($post->menuType),
            'menuCompact' => $this->verify_checkbox($post->menuCompact),
            'theme' => $post->theme,
            '2fa' => $this->verify_checkbox($post->{'2fa'}),
            'passkey_only' => $this->verify_checkbox($post->passkey_only),
        ];
        if (! is_blank($post->password1)) {
            $items['password'] = $this->crypt_user_pass($post->password1);
        }

        // prepare log file
        $log = $this->array_to_log($post->as_array());

        // update
        try {
            $this->Database->updateObject('users', $items);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());
            $this->Log->write(_('User self update'), _('User self update failed').'!<br>'.$log, 2);

            return false;
        }

        // user rows are read through the cache by the admin and group pages
        $this->cache_reset();

        // update language
        $this->update_session_language();

        // ok, update log table
        $this->Log->write(_('User self update'), _('User self update succeeded').'!', 0);

        return true;
    }

    /**
     * User self update widgets.
     *
     * @param  mixed  $widgets
     * @return bool
     */
    public function self_update_widgets($widgets)
    {
        // update
        try {
            $this->Database->updateObject('users', ['widgets' => $widgets, 'id' => $this->user->id]);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // user rows are read through the cache by the admin and group pages
        $this->cache_reset();

        // ok, update log table
        return true;
    }

    /**
     * Updates last users login time
     *
     * @return bool
     */
    public function update_login_time()
    {
        // fix for older versions
        if ($this->settings->version != '1.1') {
            // update
            try {
                $this->Database->updateObject('users', ['lastLogin' => date('Y-m-d H:i:s'), 'id' => $this->user->id]);
            } catch (Exception $e) {
                $this->Result->warn('danger', _('Error: ').$e->getMessage());

                return false;
            }
        }

        return null;
    }

    /**
     * Updates last users activity time
     *
     * @return void
     */
    public function update_activity_time()
    {
        // update
        try {
            $this->Database->updateObject('users', ['lastActivity' => date('Y-m-d H:i:s'), 'id' => $this->user->id]);
        } catch (Exception $exception) {
        }
    }

    /**
     *    @blocking IP functions
     *    ------------------------------
     */

    /**
     * sets limit for failed login attempts
     *
     * @param  int  $limit
     * @return void
     */
    public function set_block_limit($limit)
    {
        $this->blocklimit = $limit;
    }

    /**
     * checks if IP is blocked and returns count for entries
     *
     * @return int|false
     */
    public function block_check_ip()
    {
        // first purge
        $this->purge_blocked_entries();
        $this->block_get_ip();
        // set date and query
        $query = 'SELECT count FROM `loginAttempts` WHERE `ip` = ? AND `datetime` > DATE_SUB(NOW(), INTERVAL 5 MINUTE); ';
        // fetch
        try {
            $cnt = $this->Database->getObjectQuery('loginAttempts', $query, [$this->ip]);
        } catch (Exception $exception) {
            ! $this->debugging ?: $this->Result->warn('danger', $exception->getMessage());
        }

        // verify
        return (is_object($cnt) && $cnt->count) > 0 ? $cnt->count : false;
    }

    /**
     * adds new IP to block or updates count if already present
     *
     * @return bool
     */
    public function block_ip()
    {
        // validate IP
        if (! filter_var($this->ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        // first check if already in
        if ($this->block_check_ip()) {
            $this->block_update_count();
        } else {
            // if not in add first entry
            $this->block_add_entry();
        }

        return null;
    }

    /**
     * sets IP address to block
     * needed for proxy access to block end user not whole proxy
     *
     * @return void
     */
    private function block_get_ip()
    {
        $this->ip = $this->get_user_ip();
    }

    /**
     * purges login attempts more than 5 minutes old (since last attempt)
     *
     * @return void
     */
    private function purge_blocked_entries()
    {
        // set date 5 min ago and query
        $query = 'DELETE FROM `loginAttempts` WHERE `datetime` < DATE_SUB(NOW(), INTERVAL 5 MINUTE); ';
        try {
            $this->Database->runQuery($query);
        } catch (Exception $exception) {
            ! $this->debugging ?: $this->Result->warn('danger', $exception->getMessage());
        }
    }

    /**
     * updates existing log attempt count
     *
     * @return void
     */
    private function block_update_count()
    {
        // query
        $query = 'UPDATE `loginAttempts` SET `count`=`count`+1 WHERE `ip` = ?; ';
        try {
            $this->Database->runQuery($query, [$this->ip]);
        } catch (Exception $exception) {
            ! $this->debugging ?: $this->Result->warn('danger', $exception->getMessage());
        }
    }

    /**
     * adds new IP entry to block with count 1
     *
     * @return void
     */
    private function block_add_entry()
    {
        try {
            $this->Database->insertObject('loginAttempts', ['ip' => $this->ip, 'count' => 1]);
        } catch (Exception $exception) {
            ! $this->debugging ?: $this->Result->warn('danger', $exception->getMessage());
        }
    }

    /**
     * removes blocked IP entry if it exists on successful login
     *
     * @return void
     */
    private function block_remove_entry()
    {
        try {
            $this->Database->deleteRow('loginAttempts', 'ip', $this->ip);
        } catch (Exception $exception) {
            ! $this->debugging ?: $this->Result->warn('danger', $exception->getMessage());
        }
    }

    /**
     * log failed accesses, for further processing by tools like Fail2Ban
     *
     * @param  string  $username
     * @return void
     */
    private function log_failed_access($username)
    {
        $log_msg = Config::ValueOf('failed_access_message');

        if (! is_string($username) || ! is_string($log_msg) || is_blank($log_msg)) {
            return;
        }

        $log_msg = str_replace('%u', $username, $log_msg);
        error_log($log_msg, 4);
    }

    /* @users and groups -------------------- */

    /**
     * From json {"2":"2","3":"1"}, get user list + perm
     *
     * @param  string  $json
     * @return array
     */
    public function get_user_permissions_from_json($json)
    {
        // Check cache
        $cached_item = $this->cache_check('get_user_permissions_from_json', 'id', $json);
        if (is_object($cached_item)) {
            return $cached_item->result;
        }

        $groups = [];
        foreach ((array) db_json_decode($json, true) as $group_id => $perm) {
            $group_details = $this->groups_parse([$group_id]);
            // the group itself can be missing if it was deleted after being granted access
            $group = $group_details[$group_id] ?? [];

            $tmp = [];
            $tmp['group_id'] = $group_id;
            $tmp['permission'] = $perm;
            $tmp['name'] = $group['g_name'] ?? null;
            $tmp['desc'] = $group['g_desc'] ?? null;
            $tmp['members'] = $group['members'] ?? [];

            $groups[] = $tmp;
        }

        // Cache results to avoid repeat database queries.
        $this->cache_write('get_user_permissions_from_json', 'id', (object) ['id' => $json, 'result' => $groups]);

        return $groups;
    }

    /**
     * Parse user groups
     *
     *  input:  array of group ids
     *  output: array of groups ( "id"=>array($group) )
     *
     * @param  array  $group_ids
     * @return array
     */
    private function groups_parse($group_ids)
    {
        $out = [];

        if (is_array($group_ids)) {
            foreach ($group_ids as $g_id) {
                // group details
                $group = $this->fetch_object('userGroups', 'g_id', $g_id);
                if (is_object($group)) {
                    $out[$group->g_id] = (array) $group;
                    $members = $this->fetch_multiple_objects('users', 'groups', "%\"$g_id\"%", 'real_name', true, true, ['username']);
                    // a group without members yields false, not an empty array
                    $out[$group->g_id]['members'] = is_array($members) ? $members : [];
                }
            }
        }

        return $out;
    }

    /**
     * Get l2domain access permissions for the provided user
     *
     * Result can be the following:
     *     - 0 : no access
     *     - 1 : read-only
     *     - 2 ; read-write
     *     - 3 : admin
     *
     * @param  object  $user
     * @param  object  $l2domain
     * @return int
     */
    private function get_l2domain_permissions($user, $l2domain)
    {
        if ($user->role == 'Administrator') {
            return 3;
        }

        // Default l2domain is assigned to all sections
        if ($l2domain->id == 1) {
            $sections_ids = [];
            $all_sections = $this->fetch_all_objects('sections');
            if (is_array($all_sections)) {
                foreach ($all_sections as $section) {
                    $sections_ids[] = $section->id;
                }
            }

            $valid_sections = implode(';', $sections_ids);
        } else {
            $valid_sections = $l2domain->permissions;
        }

        // Fetch the bound sections once: their permissions are part of the cache key too.
        $sections = [];
        foreach (empty($valid_sections) ? [] : explode(';', (string) $valid_sections) as $id) {
            $section = $this->fetch_object('sections', 'id', $id);
            if (is_object($section)) {
                $sections[$id] = $section;
            }
        }

        $section_permissions = [];
        foreach ($sections as $id => $section) {
            $section_permissions[] = $id.':'.($section->permissions ?? '');
        }

        // same as Subnets::check_permission(): the sorted group ids identify the user
        $groups = array_keys((array) db_json_decode($user->groups ?? null, true));
        sort($groups);

        $cache_key = $this->cache_key($user->id, $user->role, implode(',', $groups), $valid_sections, implode(';', $section_permissions));

        $cached_item = $this->cache_check('l2domain_permissions', 'id', $cache_key);
        if (is_object($cached_item)) {
            return $cached_item->result;
        }

        if ($sections === []) {
            $this->cache_write('l2domain_permissions', 'id', (object) ['id' => $cache_key, 'result' => 0]);

            return 0;
        }

        $max_permission = 0;

        foreach ($sections as $section) {
            // Get Section permissions
            $sectionP = db_json_decode($section->permissions, true);

            // ok, user has section access, check also for any higher access from subnet
            if (! is_array($sectionP)) {
                continue;
            }

            foreach ($sectionP as $sk => $sp) {
                // check each group if user is in it and if so check for permissions for that group
                foreach ($groups as $uk) {
                    if ($uk == $sk) {
                        if ($sp > $max_permission) {
                            $max_permission = $sp;
                        }
                    }
                }
            }
        }

        // return result
        $this->cache_write('l2domain_permissions', 'id', (object) ['id' => $cache_key, 'result' => $max_permission]);

        return $max_permission;
    }

    /**
     * Check if user has l2domain permissions for specific access level
     *
     * @param  object  $user
     * @param  object  $l2domain
     * @param  int  $required_level
     * @param  bool  $die
     * @param  bool  $popup
     * @return bool
     */
    public function check_l2domain_permissions($user, $l2domain, $required_level = 1, $die = true, $popup = false)
    {
        // check if valid
        $valid = $this->get_l2domain_permissions($user, $l2domain) >= $required_level;
        // return or die ?
        if ($die === true && ! $valid) {
            $this->Result->die('danger', _('You do not have permissions to access this object'), $popup);
        }

        return (bool) $valid;
    }

    /**
     * Register use module permissions from json
     *
     * @return void
     */
    private function register_user_module_permissions()
    {
        // decode
        $permissions = db_json_decode($this->user->module_permissions, true);
        // check for each module
        foreach ($this->get_modules_with_permissions() as $m) {
            if (! is_array($permissions)) {
                $this->user->{'perm_'.$m} = 0;
            } elseif (array_key_exists((string) $m, $permissions)) {
                $this->user->{'perm_'.$m} = $permissions[$m];
            } else {
                $this->user->{'perm_'.$m} = 0;
            }
        }
    }

    /**
     * Get module permissions for user
     *
     * Result can be the following:
     *     - 0 : no access
     *     - 1 : read-only
     *     - 2 ; read-write
     *     - 3 : admin
     *
     * @param  string  $module_name
     * @return int
     */
    public function get_module_permissions($module_name = '')
    {
        if (! in_array($module_name, $this->get_modules_with_permissions())) {
            return User::ACCESS_NONE;
        }

        if ($this->is_admin(false)) {
            return User::ACCESS_RWA;
        }

        if (! is_object($this->user) || ! property_exists($this->user, 'perm_'.$module_name)) {
            return User::ACCESS_NONE;
        }

        return $this->user->{'perm_'.$module_name};
    }

    /**
     * Check if user has module permissions for specific access level
     *
     * @param  string  $module_name
     * @param  int  $required_level
     * @param  bool  $die
     * @param  bool  $popup
     * @return bool
     */
    public function check_module_permissions($module_name = '', $required_level = User::ACCESS_R, $die = true, $popup = false)
    {
        // check if valid
        $valid = $this->get_module_permissions($module_name) >= $required_level;
        // return or die ?
        if ($die === true && ! $valid) {
            $this->Result->die('danger', _('You do not have permissions to access this module'), $popup);
        }

        return (bool) $valid;
    }

    /**
     * Get available modules
     *
     * @return array
     */
    public function get_modules_with_permissions_prefix_perm()
    {
        $this->get_settings();

        $perm_names = [];

        if ($this->settings->enableCircuits == 1) {
            $perm_names['perm_circuits'] = 'Circuits';
        }

        if ($this->settings->enableCustomers == 1) {
            $perm_names['perm_customers'] = 'Customers';
        }

        $perm_names['perm_devices'] = 'Devices';

        if ($this->settings->enableDHCP == 1) {
            $perm_names['perm_dhcp'] = 'DHCP';
        }

        if ($this->settings->enableFirewallZones == 1) {
            $perm_names['perm_fwzones'] = 'Firewall Zones';
        }

        $perm_names['perm_l2dom'] = 'L2 Domains';

        if ($this->settings->enableLocations == 1) {
            $perm_names['perm_locations'] = 'Locations';
        }

        if ($this->settings->enableNAT == 1) {
            $perm_names['perm_nat'] = 'NAT';
        }

        if ($this->settings->enablePowerDNS == 1) {
            $perm_names['perm_pdns'] = 'PowerDNS';
        }

        if ($this->settings->enablePSTN == 1) {
            $perm_names['perm_pstn'] = 'PSTN';
        }

        if ($this->settings->enableRACK == 1) {
            $perm_names['perm_racks'] = 'Racks';
        }

        if ($this->settings->enableRouting == 1) {
            $perm_names['perm_routing'] = 'Routing';
        }

        if ($this->settings->enableVaults == 1) {
            $perm_names['perm_vaults'] = 'Vaults';
        }

        $perm_names['perm_vlan'] = 'VLANs';

        if ($this->settings->enableVRF == 1) {
            $perm_names['perm_vrf'] = 'VRFs';
        }

        return $perm_names;
    }

    /**
     * Return array of all modules with permissions
     *
     * @return array
     */
    public function get_modules_with_permissions()
    {
        $modules = array_keys($this->get_modules_with_permissions_prefix_perm());

        // remove perm_ prefix
        return str_replace('perm_', '', $modules);
    }

    /**
     * Prints permission badge
     *
     * @param  int  $level
     * @return string
     */
    public function print_permission_badge($level)
    {
        // null level
        if (is_null($level)) {
            $level = 0;
        }

        // return
        return $level == '0' ? "<span class='badge badge1 badge5 alert-danger'>"._($this->parse_permissions($level)).'</span>' : "<span class='badge badge1 badge5 alert-success'>"._($this->parse_permissions($level)).'</span>';
    }

    /**
     * Stops script execution if demo flag is set.
     * This is used to simplify updating of phpipam demo page
     *
     * Store below to config.php:
     *     define('IS_DEMO', true);
     *
     * @param  bool  $popup
     * @return bool
     */
    public function is_demo($popup = false)
    {
        ! defined('IS_DEMO') ?: $this->Result->die('danger', '<h4>Demo website !</h4><hr>This script is disabled in demo page!', $popup);
    }
}

/**
 * Fake User object for install/scripts
 */
class FakeUser implements User_interface
{
    /**
     * Settings object
     *
     * @var object
     */
    public $settings;

    /**
     * Pseudo user record.  There is no session behind it, so it grants the
     * access of an administrator: scripts and installers run with full rights.
     *
     * @var object
     */
    public $user;

    /**
     * __construct function.
     *
     * @param  bool  $prettyLinks
     */
    public function __construct($prettyLinks)
    {
        $this->settings = new StdClass;
        $this->settings->prettyLinks = $prettyLinks ? 'Yes' : 'No';
        $this->settings->theme = 'dark';

        // role is read by Subnets::check_permission() and Sections::check_permission()
        $this->user = new StdClass;
        $this->user->id = 0;
        $this->user->username = '__FakeUserClass__';
        $this->user->role = 'Administrator';
        $this->user->groups = null;
    }

    /**
     * Return the pseudo user record
     *
     * @return object
     */
    public function get_user()
    {
        return $this->user;
    }

    /**
     * There is no session to check, so always report an administrator.
     *
     * @param  bool  $die  (default: true)
     * @return bool
     */
    public function is_admin($die = true)
    {
        return true;
    }

    /**
     * A fake user never has a pending second factor.
     *
     * @return bool
     */
    public function twofa_required()
    {
        return false;
    }
}
