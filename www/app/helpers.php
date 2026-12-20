<?php
/**
 * 공통 도우미 함수
 */
defined('APP_ROOT') || exit;

/* ---------------------------------------------------------------
 * 설정
 * ------------------------------------------------------------- */

/** 점(.)으로 구분된 키로 설정값을 읽습니다. 예) config('db.host') */
function config(string $key, $default = null)
{
    $value = $GLOBALS['__APP_CONFIG'] ?? [];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function app_name(): string
{
    $name = trim((string) config('app_name', ''));
    return $name !== '' ? $name : '우리집 가계부';
}

function mb_internal_encoding_safe(): void
{
    if (function_exists('mb_internal_encoding')) {
        mb_internal_encoding('UTF-8');
    }
}

/* ---------------------------------------------------------------
 * 문자열 / 숫자
 * ------------------------------------------------------------- */

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function str_len(string $s): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($s, 'UTF-8');
    }
    return (int) preg_match_all('/./us', $s);
}

function str_cut(string $s, int $length): string
{
    if (str_len($s) <= $length) {
        return $s;
    }
    if (function_exists('mb_substr')) {
        return mb_substr($s, 0, $length, 'UTF-8');
    }
    preg_match('/^.{0,' . $length . '}/us', $s, $m);
    return $m[0] ?? '';
}

/** 앞뒤 공백 제거 + 제어문자 제거 */
function clean_text(string $s): string
{
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
    return trim((string) $s);
}

/** 12000 → "12,000원" */
function won(int $amount): string
{
    return number_format($amount) . '원';
}

function trim_decimal(string $n): string
{
    if (strpos($n, '.') !== false) {
        $n = rtrim(rtrim($n, '0'), '.');
    }
    return $n;
}

/** 차트 축처럼 좁은 곳에 쓰는 짧은 금액 표기: 8,000 / 1.2만 / 35만 / 1.5억 */
function won_compact(int $n): string
{
    if ($n >= 100000000) {
        $v = $n / 100000000;
        return trim_decimal(number_format($v, $v < 10 ? 1 : 0, '.', ',')) . '억';
    }
    if ($n >= 10000) {
        $v = $n / 10000;
        return trim_decimal(number_format($v, $v < 10 ? 1 : 0, '.', ',')) . '만';
    }
    return number_format($n);
}

function format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return trim_decimal(number_format($bytes / 1048576, 1)) . 'MB';
    }
    if ($bytes >= 1024) {
        return round($bytes / 1024) . 'KB';
    }
    return $bytes . 'B';
}

/** "2M", "512K" 같은 php.ini 값 → 바이트 */
function ini_bytes(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }
    $unit = strtolower(substr($value, -1));
    $num = (float) $value;
    switch ($unit) {
        case 'g': $num *= 1024;
        // no break
        case 'm': $num *= 1024;
        // no break
        case 'k': $num *= 1024;
    }
    return (int) $num;
}

/** 실제로 올릴 수 있는 최대 파일 크기 (설정값과 서버 제한 중 작은 값) */
function effective_upload_limit(): int
{
    $limits = [max(1, (int) config('upload_max_mb', 10)) * 1048576];
    foreach (['upload_max_filesize', 'post_max_size'] as $key) {
        $v = ini_bytes((string) ini_get($key));
        if ($v > 0) {
            $limits[] = $v;
        }
    }
    return min($limits);
}

function random_token(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

/** "#E8664A" → "rgba(232,102,74,0.14)" */
function hex_to_rgba(string $hex, float $alpha): string
{
    $hex = ltrim($hex, '#');
    if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
        $hex = '64748B';
    }
    return sprintf(
        'rgba(%d,%d,%d,%s)',
        hexdec(substr($hex, 0, 2)),
        hexdec(substr($hex, 2, 2)),
        hexdec(substr($hex, 4, 2)),
        rtrim(rtrim(number_format($alpha, 2, '.', ''), '0'), '.')
    );
}

/* ---------------------------------------------------------------
 * 요청 / 응답
 * ------------------------------------------------------------- */

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** POST 문자열 값 (앞뒤 공백 제거) */
function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? clean_text($v) : $default;
}

/** GET 문자열 값 (앞뒤 공백 제거) */
function query(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? clean_text($v) : $default;
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function base_url(string $path = ''): string
{
    return rtrim((string) config('base_url', ''), '/') . '/' . ltrim($path, '/');
}

/** 화면 테마 쿠키 이름 (기기마다 따로 저장) */
const THEME_COOKIE = 'GAGYEBU_THEME';

/** 이 기기에서 고른 화면 테마: 'light' | 'dark' | '' (자동 = 기기 설정을 따름) */
function ui_theme(): string
{
    $t = $_COOKIE[THEME_COOKIE] ?? '';
    return $t === 'light' || $t === 'dark' ? $t : '';
}

/** 화면 테마 저장. 자동('')이면 쿠키를 지웁니다. */
function set_ui_theme(string $theme): void
{
    $theme = $theme === 'light' || $theme === 'dark' ? $theme : '';
    setcookie(THEME_COOKIE, $theme, [
        'expires' => $theme === '' ? time() - 3600 : time() + 365 * 86400,
        'path' => cookie_path(),
        'secure' => is_https(),
        'httponly' => false, // 설정 화면에서 새로고침 없이 바로 바꾸려고 스크립트도 씁니다 (비밀 값 아님)
        'samesite' => 'Lax',
    ]);
    if ($theme === '') {
        unset($_COOKIE[THEME_COOKIE]);
    } else {
        $_COOKIE[THEME_COOKIE] = $theme;
    }
}

/** 쿠키 경로: base_url 의 경로 부분 (하위 폴더 설치 지원) */
function cookie_path(): string
{
    $path = (string) parse_url((string) config('base_url', ''), PHP_URL_PATH);
    return rtrim($path, '/') . '/';
}

function redirect(string $to): void
{
    header('Location: ' . $to, true, 303);
    exit;
}

/** 로그인 후 돌아갈 주소: 이 앱의 페이지만 허용 (오픈 리다이렉트 방지) */
function safe_next(string $next): string
{
    if ($next !== '' && preg_match('/^[a-z_]+\.php(\?[A-Za-z0-9_\-=&%.]*)?$/', $next)) {
        return $next;
    }
    return 'index.php';
}

function current_page(): string
{
    $page = basename((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH));
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    return $page . ($qs !== '' ? '?' . $qs : '');
}

function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    $nonce = $GLOBALS['__CSP_NONCE'] ?? '';
    // 구글 드라이브 연결 버튼(POST)이 구글 동의 화면으로 이동할 수 있도록 허용
    $auth = parse_url((string) (config('google.endpoints.auth') ?: 'https://accounts.google.com/'));
    $authOrigin = ($auth['scheme'] ?? 'https') . '://' . ($auth['host'] ?? 'accounts.google.com') . (isset($auth['port']) ? ':' . $auth['port'] : '');
    $csp = [
        "default-src 'self'",
        "script-src 'self'",
        "style-src 'self' 'nonce-{$nonce}'",
        "font-src 'self'",
        "img-src 'self' data: blob:",
        "connect-src 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "frame-ancestors 'none'",
        "form-action 'self' {$authOrigin}",
    ];
    header('Content-Security-Policy: ' . implode('; ', $csp));
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
    // 가계부 내용이 공용 PC/프록시 캐시에 남지 않도록
    header('Cache-Control: no-store, max-age=0');
    header('Pragma: no-cache');
}

function csp_nonce(): string
{
    return (string) ($GLOBALS['__CSP_NONCE'] ?? '');
}

/** 오류 페이지를 보여 주고 종료 */
function abort(int $code, string $message): void
{
    $titles = [400 => '잘못된 요청', 403 => '권한 없음', 404 => '찾을 수 없음', 405 => '허용되지 않은 요청', 413 => '파일이 너무 큼', 419 => '보안 토큰 만료'];
    render_error_page($code, $titles[$code] ?? '오류', $message);
}

/* ---------------------------------------------------------------
 * 플래시 메시지 / CSRF
 * ------------------------------------------------------------- */

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $items = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return is_array($items) ? $items : [];
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = random_token(32);
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">';
}

/** 모든 POST 처리 전에 호출: 업로드 용량 초과 + CSRF 토큰 검사 */
function verify_csrf(): void
{
    if (!is_post()) {
        abort(405, '허용되지 않은 요청 방식입니다.');
    }
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        abort(413, '올린 파일이 서버 허용 용량(' . format_bytes(effective_upload_limit()) . ')보다 큽니다. 더 작은 파일로 다시 시도해 주세요.');
    }
    $sent = $_POST['_csrf'] ?? '';
    $token = $_SESSION['_csrf'] ?? '';
    if (!is_string($sent) || !is_string($token) || $token === '' || !hash_equals($token, $sent)) {
        abort(419, '보안 토큰이 만료되었습니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.');
    }
}

/* ---------------------------------------------------------------
 * 날짜 / 월
 * ------------------------------------------------------------- */

function is_valid_month(string $ym): bool
{
    return (bool) preg_match('/^(19|20)\d{2}-(0[1-9]|1[0-2])$/', $ym);
}

function is_valid_date(string $date): bool
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

/** ?m=2026-12 파라미터 (없으면 이번 달) */
function month_param(string $key = 'm'): string
{
    $ym = query($key);
    return is_valid_month($ym) ? $ym : date('Y-m');
}

/** [시작일, 다음 달 1일) */
function month_range(string $ym): array
{
    $start = $ym . '-01';
    $end = date('Y-m-d', strtotime($start . ' +1 month'));
    return [$start, $end];
}

function month_shift(string $ym, int $delta): string
{
    return date('Y-m', strtotime($ym . '-01 ' . ($delta >= 0 ? '+' : '') . $delta . ' month'));
}

function month_label(string $ym): string
{
    [$y, $m] = explode('-', $ym);
    return (int) $y . '년 ' . (int) $m . '월';
}

function days_in_month(string $ym): int
{
    return (int) date('t', strtotime($ym . '-01'));
}

function weekday_ko(string $date): string
{
    $names = ['일', '월', '화', '수', '목', '금', '토'];
    return $names[(int) date('w', strtotime($date))];
}

/** "12월 15일 (월)" */
function date_label(string $date, bool $withYear = false): string
{
    $ts = strtotime($date);
    $label = ($withYear ? date('Y', $ts) . '년 ' : '') . (int) date('n', $ts) . '월 ' . (int) date('j', $ts) . '일';
    return $label . ' (' . weekday_ko($date) . ')';
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

/* ---------------------------------------------------------------
 * 결제수단
 * ------------------------------------------------------------- */

function payment_methods(): array
{
    return [
        'card' => '카드',
        'cash' => '현금',
        'transfer' => '계좌이체',
        'pay' => '간편결제',
        'etc' => '기타',
    ];
}

function payment_label(string $key): string
{
    $methods = payment_methods();
    return $methods[$key] ?? '기타';
}

/* ---------------------------------------------------------------
 * 비밀값 암호화 (구글 토큰 저장용, AES-256-GCM)
 * ------------------------------------------------------------- */

function app_key_ok(): bool
{
    return strlen((string) config('app_key', '')) >= 32;
}

function secret_key(): string
{
    if (!app_key_ok()) {
        throw new RuntimeException('config.php 의 app_key 가 설정되지 않았습니다 (32자 이상).');
    }
    return hash('sha256', 'gagyebu|' . config('app_key'), true);
}

function encrypt_secret(string $plain): string
{
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', secret_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        throw new RuntimeException('암호화에 실패했습니다.');
    }
    return 'v1:' . base64_encode($iv . $tag . $cipher);
}

function decrypt_secret(string $encoded): ?string
{
    if (strpos($encoded, 'v1:') !== 0) {
        return null;
    }
    $raw = base64_decode(substr($encoded, 3), true);
    if ($raw === false || strlen($raw) < 29) {
        return null;
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', secret_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? null : $plain;
}
