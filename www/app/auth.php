<?php
/**
 * 로그인 / 인증
 *
 * - 비밀번호: password_hash() (bcrypt / argon2)
 * - 로그인 시도 제한: 같은 아이디 5회, 같은 IP 20회 실패 시 15분 잠금
 * - "로그인 상태 유지": selector + validator 토큰 (DB 에는 해시만 저장, 사용할 때마다 교체)
 * - 비밀번호 변경 / "모든 기기 로그아웃" 시 session_version 을 올려 기존 세션을 무효화
 */
defined('APP_ROOT') || exit;

const LOGIN_WINDOW_MINUTES = 15;
const LOGIN_MAX_PER_USER = 5;
const LOGIN_MAX_PER_IP = 20;
const REMEMBER_COOKIE = 'GAGYEBU_RM';

/** 현재 로그인한 사용자 (없으면 null) */
function current_user(): ?array
{
    if (array_key_exists('__USER', $GLOBALS)) {
        return $GLOBALS['__USER'];
    }
    $GLOBALS['__USER'] = null;

    $uid = (int) ($_SESSION['uid'] ?? 0);
    if ($uid > 0) {
        $user = db_one('SELECT * FROM users WHERE id = ?', [$uid]);
        if ($user && (int) $user['is_active'] === 1 && (int) $user['session_version'] === (int) ($_SESSION['sv'] ?? -1)) {
            return $GLOBALS['__USER'] = $user;
        }
        unset($_SESSION['uid'], $_SESSION['sv']);
    }

    $user = login_from_remember_cookie();
    return $GLOBALS['__USER'] = $user;
}

/** 로그인이 필요한 페이지 맨 위에서 호출 */
function require_login(): array
{
    $user = current_user();
    if (!$user) {
        $next = current_page();
        redirect('login.php' . ($next !== '' && strpos($next, 'index.php') !== 0 ? '?next=' . rawurlencode($next) : ''));
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if ((int) $user['is_admin'] !== 1) {
        abort(403, '관리자만 사용할 수 있는 기능입니다.');
    }
    return $user;
}

function is_admin(?array $user = null): bool
{
    $user = $user ?? current_user();
    return $user !== null && (int) $user['is_admin'] === 1;
}

/**
 * 아이디/비밀번호 확인 후 로그인
 * @return true|string  성공 시 true, 실패 시 오류 메시지
 */
function attempt_login(string $username, string $password, bool $remember)
{
    $username = str_cut(strtolower(trim($username)), 50);
    if ($username === '' || $password === '') {
        return '아이디와 비밀번호를 입력해 주세요.';
    }

    $wait = login_lock_seconds($username, client_ip());
    if ($wait > 0) {
        return '로그인 시도가 너무 많습니다. 약 ' . max(1, (int) ceil($wait / 60)) . '분 뒤에 다시 시도해 주세요.';
    }

    $user = db_one('SELECT * FROM users WHERE username = ?', [$username]);
    // 아이디가 없어도 비슷한 시간이 걸리도록 더미 해시를 검증 (아이디 존재 여부 노출 방지)
    $hash = $user['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuJ9rP3jT7Gg1pM6Hn1o3cL9c5vYgS1yK';
    $ok = password_verify($password, $hash);

    if (!$user || !$ok || (int) $user['is_active'] !== 1) {
        db_run('INSERT INTO login_attempts (ip, username, attempted_at) VALUES (?, ?, ?)', [client_ip(), $username, now()]);
        if (mt_rand(1, 20) === 1) {
            db_run('DELETE FROM login_attempts WHERE attempted_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
        }
        return '아이디 또는 비밀번호가 올바르지 않습니다.';
    }

    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db_run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    db_run('DELETE FROM login_attempts WHERE username = ?', [$username]);
    login_user($user, $remember);
    return true;
}

/** 잠금이 풀리기까지 남은 초 (0 이면 잠금 아님) */
function login_lock_seconds(string $username, string $ip): int
{
    $since = date('Y-m-d H:i:s', time() - LOGIN_WINDOW_MINUTES * 60);
    $wait = 0;
    $checks = [
        ['username', $username, LOGIN_MAX_PER_USER],
        ['ip', $ip, LOGIN_MAX_PER_IP],
    ];
    foreach ($checks as [$column, $value, $max]) {
        $rows = db_all(
            "SELECT attempted_at FROM login_attempts WHERE {$column} = ? AND attempted_at >= ? ORDER BY attempted_at DESC LIMIT {$max}",
            [$value, $since]
        );
        if (count($rows) >= $max) {
            // 가장 오래된(max번째) 실패 기록이 창 밖으로 나가면 잠금 해제
            $oldest = strtotime($rows[$max - 1]['attempted_at']);
            $wait = max($wait, $oldest + LOGIN_WINDOW_MINUTES * 60 - time());
        }
    }
    return max(0, $wait);
}

function login_user(array $user, bool $remember): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['sv'] = (int) $user['session_version'];
    $_SESSION['login_at'] = time();
    unset($_SESSION['_csrf']);
    db_run('UPDATE users SET last_login_at = ? WHERE id = ?', [now(), $user['id']]);
    if ($remember) {
        issue_remember_token((int) $user['id']);
    }
    $GLOBALS['__USER'] = $user;
}

function logout_user(): void
{
    $cookie = $_COOKIE[REMEMBER_COOKIE] ?? '';
    if (is_string($cookie) && strpos($cookie, ':') !== false) {
        [$selector] = explode(':', $cookie, 2);
        db_run('DELETE FROM remember_tokens WHERE selector = ?', [substr($selector, 0, 24)]);
    }
    clear_remember_cookie();
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => cookie_path(),
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $GLOBALS['__USER'] = null;
}

/** 비밀번호 변경·모든 기기 로그아웃: 다른 세션과 자동 로그인 토큰을 모두 무효화하고 현재 세션만 유지 */
function invalidate_other_sessions(int $userId, bool $keepCurrent = true): void
{
    db_run('UPDATE users SET session_version = session_version + 1 WHERE id = ?', [$userId]);
    db_run('DELETE FROM remember_tokens WHERE user_id = ?', [$userId]);
    if ($keepCurrent && (int) ($_SESSION['uid'] ?? 0) === $userId) {
        $user = db_one('SELECT * FROM users WHERE id = ?', [$userId]);
        $hadRemember = isset($_COOKIE[REMEMBER_COOKIE]);
        if ($user) {
            login_user($user, $hadRemember);
        }
    }
}

/* ---------------------------------------------------------------
 * 로그인 상태 유지 (Remember me)
 * ------------------------------------------------------------- */

function remember_days(): int
{
    return max(1, min(365, (int) config('remember_days', 30)));
}

function issue_remember_token(int $userId): void
{
    $selector = bin2hex(random_bytes(12));   // 24자
    $validator = bin2hex(random_bytes(32));
    $expires = time() + remember_days() * 86400;
    db_run(
        'INSERT INTO remember_tokens (user_id, selector, validator_hash, user_agent, expires_at, created_at) VALUES (?, ?, ?, ?, ?, ?)',
        [$userId, $selector, hash('sha256', $validator), str_cut((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 250), date('Y-m-d H:i:s', $expires), now()]
    );
    setcookie(REMEMBER_COOKIE, $selector . ':' . $validator, [
        'expires' => $expires,
        'path' => cookie_path(),
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[REMEMBER_COOKIE] = $selector . ':' . $validator;
}

function clear_remember_cookie(): void
{
    if (isset($_COOKIE[REMEMBER_COOKIE])) {
        setcookie(REMEMBER_COOKIE, '', [
            'expires' => time() - 3600,
            'path' => cookie_path(),
            'secure' => is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        unset($_COOKIE[REMEMBER_COOKIE]);
    }
}

function login_from_remember_cookie(): ?array
{
    $cookie = $_COOKIE[REMEMBER_COOKIE] ?? '';
    if (!is_string($cookie) || !preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $cookie, $m)) {
        if ($cookie !== '') {
            clear_remember_cookie();
        }
        return null;
    }
    [, $selector, $validator] = $m;
    $token = db_one('SELECT * FROM remember_tokens WHERE selector = ?', [$selector]);
    if (!$token || strtotime($token['expires_at']) < time() || !hash_equals($token['validator_hash'], hash('sha256', $validator))) {
        if ($token) {
            db_run('DELETE FROM remember_tokens WHERE id = ?', [$token['id']]);
        }
        clear_remember_cookie();
        return null;
    }
    $user = db_one('SELECT * FROM users WHERE id = ? AND is_active = 1', [$token['user_id']]);
    db_run('DELETE FROM remember_tokens WHERE id = ?', [$token['id']]);
    if (!$user) {
        clear_remember_cookie();
        return null;
    }
    // 토큰은 한 번 쓰면 새로 교체 (도난 토큰 재사용 방지)
    login_user($user, true);
    return $user;
}

/* ---------------------------------------------------------------
 * 사용자 입력 검증
 * ------------------------------------------------------------- */

function validate_username(string $username): ?string
{
    if (!preg_match('/^[a-z0-9][a-z0-9_.\-]{2,29}$/', $username)) {
        return '아이디는 영문 소문자·숫자·_ . - 로 3~30자여야 합니다.';
    }
    return null;
}

function validate_password(string $password, string $confirm): ?string
{
    if (strlen($password) < 8) {
        return '비밀번호는 8자 이상이어야 합니다.';
    }
    if (strlen($password) > 200) {
        return '비밀번호가 너무 깁니다.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return '비밀번호에는 영문과 숫자를 함께 넣어 주세요.';
    }
    if ($password !== $confirm) {
        return '비밀번호 확인이 일치하지 않습니다.';
    }
    return null;
}
