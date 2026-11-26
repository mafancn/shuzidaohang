<?php
if(!defined('IN_CRONLITE')) exit();

if(!defined('QIFU_USERNAME_MIN_LENGTH')) define('QIFU_USERNAME_MIN_LENGTH', 6);
if(!defined('QIFU_USERNAME_MAX_LENGTH')) define('QIFU_USERNAME_MAX_LENGTH', 18);
if(!defined('QIFU_PASSWORD_MIN_LENGTH')) define('QIFU_PASSWORD_MIN_LENGTH', 6);
if(!defined('QIFU_PASSWORD_MAX_LENGTH')) define('QIFU_PASSWORD_MAX_LENGTH', 18);

function qifu_is_https(){
    if(!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') return true;
    return isset($_SERVER['SERVER_PORT']) && intval($_SERVER['SERVER_PORT']) === 443;
}

function qifu_username_valid($username){
    if(!is_string($username)) return false;
    $pattern = '/^[A-Za-z0-9]{'.QIFU_USERNAME_MIN_LENGTH.','.QIFU_USERNAME_MAX_LENGTH.'}$/D';
    return preg_match($pattern, $username) === 1;
}

function qifu_username_input_attributes(){
    return 'minlength="'.QIFU_USERNAME_MIN_LENGTH.'" maxlength="'.QIFU_USERNAME_MAX_LENGTH.'" pattern="[A-Za-z0-9]{'.QIFU_USERNAME_MIN_LENGTH.','.QIFU_USERNAME_MAX_LENGTH.'}"';
}

function qifu_username_policy_text(){
    return QIFU_USERNAME_MIN_LENGTH.'-'.QIFU_USERNAME_MAX_LENGTH.' 位英文字母或数字';
}

function qifu_password_valid($password){
    if(!is_string($password)) return false;
    $pattern = '/^[A-Za-z0-9]{'.QIFU_PASSWORD_MIN_LENGTH.','.QIFU_PASSWORD_MAX_LENGTH.'}$/D';
    return preg_match($pattern, $password) === 1;
}

function qifu_password_input_attributes(){
    return 'minlength="'.QIFU_PASSWORD_MIN_LENGTH.'" maxlength="'.QIFU_PASSWORD_MAX_LENGTH.'" pattern="[A-Za-z0-9]{'.QIFU_PASSWORD_MIN_LENGTH.','.QIFU_PASSWORD_MAX_LENGTH.'}"';
}

function qifu_password_policy_text(){
    return QIFU_PASSWORD_MIN_LENGTH.'-'.QIFU_PASSWORD_MAX_LENGTH.' 位英文字母或数字';
}

function qifu_public_http_url($url, &$resolved_ip = null){
    $resolved_ip = null;
    if(!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) return false;
    $parts = parse_url($url);
    if(empty($parts['scheme']) || !in_array(strtolower($parts['scheme']), array('http','https'), true) || empty($parts['host'])) return false;
    $host = trim($parts['host'], '[]');
    $ips = filter_var($host, FILTER_VALIDATE_IP) ? array($host) : @gethostbynamel($host);
    if(!$ips) return false;
    foreach($ips as $ip){
        if(!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    }
    $resolved_ip = $ips[0];
    return true;
}

function qifu_admin_password_verify($password){
    global $conf;
    $hash = isset($conf['admin_pwd_hash']) ? (string)$conf['admin_pwd_hash'] : '';
    if($hash !== '' && password_verify((string)$password, $hash)) return true;
    $legacy = isset($conf['admin_pwd']) ? (string)$conf['admin_pwd'] : '';
    return $legacy !== '' && hash_equals($legacy, (string)$password);
}

function qifu_admin_credentials_verify($username, $password){
    global $conf;
    if(!is_string($username) || !is_string($password)) return false;
    if($username === '' || $password === '' || strlen($username) > 128 || strlen($password) > 4096) return false;
    $stored_username = isset($conf['admin_user']) ? (string)$conf['admin_user'] : '';
    return $stored_username !== ''
        && hash_equals($stored_username, $username)
        && qifu_admin_password_verify($password);
}

function qifu_admin_password_migrate($password){
    global $conf, $CACHE;
    if(!empty($conf['admin_pwd_hash'])) return;
    saveSetting('admin_pwd_hash', password_hash((string)$password, PASSWORD_DEFAULT));
    saveSetting('admin_pwd', '');
    $CACHE->clear();
    $conf = $CACHE->update();
}

function qifu_auth_version(){
    global $conf;
    return isset($conf['admin_auth_version']) ? max(1, intval($conf['admin_auth_version'])) : 1;
}

function qifu_admin_login_session($username){
    // Local preview runtimes can lose the regenerated session file. Keep the
    // identifier there, but rotate CSRF so pre-login tokens cannot be reused.
    if(!defined('QIFU_PREVIEW_SESSION_DB')) session_regenerate_id(true);
    unset($_SESSION['qifu_csrf']);
    qifu_csrf_token();
    $_SESSION['qifu_admin_login_at'] = time();
    $_SESSION['qifu_admin_auth'] = true;
    $_SESSION['qifu_admin_user'] = (string)$username;
    $_SESSION['qifu_admin_version'] = qifu_auth_version();
    $_SESSION['qifu_admin_last_seen'] = time();
    if(defined('QIFU_PREVIEW_AUTH_TOKEN')) qifu_preview_auth_issue($username);
}

function qifu_admin_logout_session(){
    unset($_SESSION['qifu_admin_auth'], $_SESSION['qifu_admin_user'], $_SESSION['qifu_admin_version'], $_SESSION['qifu_admin_last_seen'], $_SESSION['qifu_admin_login_at']);
    unset($_SESSION['qifu_csrf']);
    if(!defined('QIFU_PREVIEW_SESSION_DB')) session_regenerate_id(true);
    if(defined('QIFU_PREVIEW_AUTH_TOKEN')) qifu_preview_auth_clear();
    qifu_csrf_token();
}

if(!defined('QIFU_ADMIN_REMEMBER_LIFETIME')) define('QIFU_ADMIN_REMEMBER_LIFETIME', 2592000);

function qifu_admin_remember_cookie_name(){
    return 'qifu_admin_remember';
}

function qifu_admin_remember_cookie_path(){
    $root = isset($GLOBALS['rootpath']) ? (string)$GLOBALS['rootpath'] : '/';
    $admin = isset($GLOBALS['admin_directory']) ? (string)$GLOBALS['admin_directory'] : 'admin';
    $admin = trim(str_replace('\\', '/', $admin), '/');
    $path = rtrim($root, '/').'/'.($admin === '' ? '' : $admin.'/');
    return $path === '//' ? '/' : $path;
}

function qifu_admin_remember_set_cookie($value, $expires){
    if(headers_sent()) return;
    setcookie(qifu_admin_remember_cookie_name(), (string)$value, array(
        'expires'=>intval($expires),
        'path'=>qifu_admin_remember_cookie_path(),
        'secure'=>qifu_is_https(),
        'httponly'=>true,
        'samesite'=>'Lax'
    ));
}

function qifu_admin_remember_clear_cookie(){
    qifu_admin_remember_set_cookie('', time() - 3600);
    unset($_COOKIE[qifu_admin_remember_cookie_name()]);
}

function qifu_admin_remember_ensure_table(){
    global $DB;
    static $ensured = false;
    if($ensured) return true;
    if($DB->get_row("SHOW TABLES LIKE 'web_admin_tokens'")){
        $ensured = true;
        return true;
    }
    if(defined('SQLITE')){
        $DB->query("CREATE TABLE IF NOT EXISTS web_admin_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, selector TEXT NOT NULL UNIQUE, validator_hash TEXT NOT NULL, username TEXT NOT NULL, auth_version INTEGER NOT NULL DEFAULT 0, expires INTEGER NOT NULL DEFAULT 0, created INTEGER NOT NULL DEFAULT 0, last_used INTEGER NOT NULL DEFAULT 0)");
    }else{
        $DB->query("CREATE TABLE IF NOT EXISTS `web_admin_tokens` (`id` int(11) NOT NULL AUTO_INCREMENT,`selector` char(32) NOT NULL,`validator_hash` char(64) NOT NULL,`username` varchar(191) NOT NULL,`auth_version` int(11) NOT NULL DEFAULT 0,`expires` int(11) NOT NULL DEFAULT 0,`created` int(11) NOT NULL DEFAULT 0,`last_used` int(11) NOT NULL DEFAULT 0,PRIMARY KEY (`id`),UNIQUE KEY `selector` (`selector`),KEY `expires` (`expires`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    $ensured = (bool)$DB->get_row("SHOW TABLES LIKE 'web_admin_tokens'");
    return $ensured;
}

function qifu_admin_remember_parse_cookie(){
    $name = qifu_admin_remember_cookie_name();
    if(!isset($_COOKIE[$name]) || !is_string($_COOKIE[$name])) return null;
    if(!preg_match('/^([a-f0-9]{32}):([a-f0-9]{64})$/D', $_COOKIE[$name], $matches)) return null;
    return array('selector'=>$matches[1], 'validator'=>$matches[2]);
}

function qifu_admin_remember_prune(){
    global $DB;
    if(!qifu_admin_remember_ensure_table()) return;
    $DB->prepared_query('DELETE FROM web_admin_tokens WHERE expires < ?', array(time()));
}

function qifu_admin_remember_issue($username){
    global $DB;
    $username = (string)$username;
    if($username === '' || !qifu_admin_remember_ensure_table()) return false;
    qifu_admin_remember_revoke_current(false);
    qifu_admin_remember_prune();
    try {
        $selector = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
    } catch(Exception $e) {
        return false;
    }
    $now = time();
    $expires = $now + QIFU_ADMIN_REMEMBER_LIFETIME;
    $ok = $DB->prepared_query(
        'INSERT INTO web_admin_tokens (selector,validator_hash,username,auth_version,expires,created,last_used) VALUES (?,?,?,?,?,?,?)',
        array($selector, hash('sha256', $validator), $username, qifu_auth_version(), $expires, $now, $now)
    );
    if(!$ok) return false;
    $cookie_value = $selector.':'.$validator;
    qifu_admin_remember_set_cookie($cookie_value, $expires);
    $_COOKIE[qifu_admin_remember_cookie_name()] = $cookie_value;
    return true;
}

function qifu_admin_remember_validate(){
    global $DB, $conf;
    $parsed = qifu_admin_remember_parse_cookie();
    if(!$parsed || !qifu_admin_remember_ensure_table()) return false;
    $row = $DB->prepared_row('SELECT username,validator_hash,auth_version,expires FROM web_admin_tokens WHERE selector=? LIMIT 1', array($parsed['selector']));
    if(!$row){
        qifu_admin_remember_clear_cookie();
        return false;
    }
    $current_user = isset($conf['admin_user']) ? (string)$conf['admin_user'] : '';
    $valid = intval($row['expires']) >= time()
        && intval($row['auth_version']) === qifu_auth_version()
        && hash_equals((string)$row['username'], $current_user)
        && hash_equals((string)$row['validator_hash'], hash('sha256', $parsed['validator']));
    if(!$valid){
        $DB->prepared_query('DELETE FROM web_admin_tokens WHERE selector=?', array($parsed['selector']));
        qifu_admin_remember_clear_cookie();
        return false;
    }
    $now = time();
    $expires = $now + QIFU_ADMIN_REMEMBER_LIFETIME;
    $DB->prepared_query('UPDATE web_admin_tokens SET last_used=?, expires=? WHERE selector=?', array($now, $expires, $parsed['selector']));
    qifu_admin_remember_set_cookie($parsed['selector'].':'.$parsed['validator'], $expires);
    return $current_user;
}

function qifu_admin_remember_login(){
    $username = qifu_admin_remember_validate();
    if($username === false || $username === '') return false;
    qifu_admin_login_session($username);
    return true;
}

function qifu_admin_remember_revoke_current($clear_cookie = true){
    global $DB;
    $parsed = qifu_admin_remember_parse_cookie();
    if($parsed && qifu_admin_remember_ensure_table()){
        $DB->prepared_query('DELETE FROM web_admin_tokens WHERE selector=?', array($parsed['selector']));
    }
    if($clear_cookie) qifu_admin_remember_clear_cookie();
}

function qifu_admin_remember_revoke_all(){
    global $DB;
    if(qifu_admin_remember_ensure_table()){
        $DB->query('DELETE FROM web_admin_tokens');
    }
    qifu_admin_remember_clear_cookie();
}

function qifu_csrf_token(){
    if(empty($_SESSION['qifu_csrf']) || !is_string($_SESSION['qifu_csrf'])){
        $token = isset($_COOKIE['qifu_csrf']) && is_string($_COOKIE['qifu_csrf']) && preg_match('/^[a-f0-9]{64}$/D', $_COOKIE['qifu_csrf'])
            ? $_COOKIE['qifu_csrf']
            : bin2hex(random_bytes(32));
        $_SESSION['qifu_csrf'] = $token;
        if(!headers_sent()){
            setcookie('qifu_csrf', $token, array(
                'expires'=>0,
                'path'=>'/',
                'secure'=>qifu_is_https(),
                'httponly'=>true,
                'samesite'=>'Strict'
            ));
        }
    }
    return $_SESSION['qifu_csrf'];
}

function qifu_csrf_valid($token){
    if(!is_string($token) || $token === '') return false;
    $expected = qifu_csrf_token();
    if(hash_equals($expected, $token)) return true;
    return isset($_COOKIE['qifu_csrf'])
        && is_string($_COOKIE['qifu_csrf'])
        && hash_equals($_COOKIE['qifu_csrf'], $token);
}

function qifu_csrf_input(){
    return '<input type="hidden" name="_csrf" value="'.htmlspecialchars(qifu_csrf_token(), ENT_QUOTES, 'UTF-8').'">';
}

function qifu_csrf_url($url){
    $join = strpos($url, '?') === false ? '?' : '&';
    return $url.$join.'_csrf='.rawurlencode(qifu_csrf_token());
}

function qifu_require_csrf(){
    $token = isset($_POST['_csrf']) ? $_POST['_csrf'] : (isset($_GET['_csrf']) ? $_GET['_csrf'] : '');
    if($token === '' && isset($_SERVER['HTTP_X_CSRF_TOKEN'])) $token = $_SERVER['HTTP_X_CSRF_TOKEN'];
    if(qifu_csrf_valid($token)) return true;
    http_response_code(403);
    if(defined('DH_JSON_RESPONSE') && DH_JSON_RESPONSE){
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('code'=>0, 'msg'=>'安全令牌已失效，请刷新页面后重试'), JSON_UNESCAPED_UNICODE);
    } else {
        echo '请求已拒绝：安全令牌无效。请返回并刷新页面后重试。';
    }
    exit;
}

function qifu_login_rate_ensure_table(){
    global $DB;
    if(defined('SQLITE')){
        $DB->query("CREATE TABLE IF NOT EXISTS web_login_attempts (identity_hash TEXT PRIMARY KEY, attempts INTEGER NOT NULL DEFAULT 0, first_attempt INTEGER NOT NULL DEFAULT 0, last_attempt INTEGER NOT NULL DEFAULT 0, locked_until INTEGER NOT NULL DEFAULT 0)");
        return;
    }
    $DB->query("CREATE TABLE IF NOT EXISTS web_login_attempts (`identity_hash` char(64) NOT NULL,`attempts` int(11) NOT NULL DEFAULT 0,`first_attempt` int(11) NOT NULL DEFAULT 0,`last_attempt` int(11) NOT NULL DEFAULT 0,`locked_until` int(11) NOT NULL DEFAULT 0,PRIMARY KEY (`identity_hash`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function qifu_login_identities($username){
    $ip = (string)real_ip();
    $user = strtolower((string)$username);
    return array(
        hash('sha256', 'pair|'.$ip.'|'.$user),
        hash('sha256', 'account|'.$user),
        hash('sha256', 'ip|'.$ip),
    );
}

function qifu_login_rate_wait($username){
    global $DB;
    qifu_login_rate_ensure_table();
    $wait = 0;
    foreach(qifu_login_identities($username) as $key){
        $row = $DB->prepared_row('SELECT locked_until FROM web_login_attempts WHERE identity_hash=?', array($key));
        if($row) $wait = max($wait, intval($row['locked_until']) - time());
    }
    return max(0, $wait);
}

function qifu_login_rate_fail($username){
    global $DB;
    qifu_login_rate_ensure_table();
    $now = time();
    foreach(qifu_login_identities($username) as $key){
        $row = $DB->prepared_row('SELECT * FROM web_login_attempts WHERE identity_hash=?', array($key));
        $expired = !$row || $now - intval($row['first_attempt']) > 900;
        $attempts = $expired ? 1 : intval($row['attempts']) + 1;
        $first = $expired ? $now : intval($row['first_attempt']);
        $locked = $attempts >= 5 ? $now + 900 : 0;
        if($row){
            $DB->prepared_query('UPDATE web_login_attempts SET attempts=?,first_attempt=?,last_attempt=?,locked_until=? WHERE identity_hash=?', array($attempts,$first,$now,$locked,$key));
        } else {
            $DB->prepared_query('INSERT INTO web_login_attempts (identity_hash,attempts,first_attempt,last_attempt,locked_until) VALUES (?,?,?,?,?)', array($key,$attempts,$first,$now,$locked));
        }
    }
}

function qifu_login_rate_clear($username){
    global $DB;
    qifu_login_rate_ensure_table();
    foreach(qifu_login_identities($username) as $key){
        $DB->prepared_query('DELETE FROM web_login_attempts WHERE identity_hash=?', array($key));
    }
}

function qifu_safe_image_upload($file, $directory, $prefix, &$error, $max_bytes = 5242880){
    $error = '';
    if(!is_array($file) || !isset($file['error']) || intval($file['error']) !== UPLOAD_ERR_OK){
        $error = '图片上传失败';
        return false;
    }
    if(empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])){
        $error = '上传来源无效';
        return false;
    }
    $size = isset($file['size']) ? intval($file['size']) : 0;
    if($size < 1 || $size > $max_bytes){
        $limit_mb = max(1, (int)ceil($max_bytes / 1048576));
        $error = '图片大小必须在 '.$limit_mb.'MB 以内';
        return false;
    }
    $image = @getimagesize($file['tmp_name']);
    $allowed = array('image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp');
    $mime = $image && isset($image['mime']) ? strtolower($image['mime']) : '';
    if(!isset($allowed[$mime])){
        $error = '文件内容不是受支持的图片';
        return false;
    }
    if(intval($image[0]) < 1 || intval($image[1]) < 1 || intval($image[0]) * intval($image[1]) > 40000000){
        $error = '图片尺寸无效或过大';
        return false;
    }
    if(!is_dir($directory) && !mkdir($directory, 0755, true)){
        $error = '图片目录创建失败';
        return false;
    }
    $safe_prefix = preg_replace('/[^a-z0-9_-]+/i', '_', (string)$prefix);
    $filename = trim($safe_prefix, '_').'_'.bin2hex(random_bytes(12)).'.'.$allowed[$mime];
    $target = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.$filename;
    if(!move_uploaded_file($file['tmp_name'], $target)){
        $error = '图片保存失败';
        return false;
    }
    chmod($target, 0644);
    return $filename;
}
?>
