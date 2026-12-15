<?php
/**
 * 공통 부트스트랩: 모든 페이지 맨 위에서 require 합니다.
 *
 *   require __DIR__ . '/app/bootstrap.php';
 *   $user = require_login();
 */
if (PHP_VERSION_ID < 70400) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('이 가계부는 PHP 7.4 이상에서 동작합니다. 호스팅 관리 화면에서 PHP 버전을 올려 주세요.');
}

define('APP_ROOT', __DIR__);
define('APP_VERSION', '1.0.0');

require APP_ROOT . '/helpers.php';
require APP_ROOT . '/db.php';
require APP_ROOT . '/session.php';
require APP_ROOT . '/auth.php';
require APP_ROOT . '/google_drive.php';
require APP_ROOT . '/repo.php';
require APP_ROOT . '/view.php';

$GLOBALS['__APP_CONFIG'] = [];
$__configFile = APP_ROOT . '/config.php';
if (is_file($__configFile)) {
    $GLOBALS['__APP_CONFIG'] = require $__configFile;
} elseif (!defined('APP_INSTALLING')) {
    header('Location: install.php', true, 302);
    exit;
}
unset($__configFile);

date_default_timezone_set((string) config('timezone', 'Asia/Seoul'));
mb_internal_encoding_safe();

error_reporting(E_ALL);
ini_set('display_errors', config('debug') ? '1' : '0');
ini_set('log_errors', '1');

set_exception_handler(function ($e) {
    error_log('[gagyebu] ' . $e);
    $detail = config('debug') ? get_class($e) . ': ' . $e->getMessage() : '';
    if ($e instanceof PDOException) {
        render_error_page(500, '데이터베이스 오류', '데이터베이스에 연결하지 못했거나 처리 중 오류가 발생했습니다.', $detail);
    }
    render_error_page(500, '일시적인 오류', '요청을 처리하는 중 문제가 발생했습니다. 잠시 후 다시 시도해 주세요.', $detail);
});

$GLOBALS['__CSP_NONCE'] = base64_encode(random_bytes(16));
send_security_headers();

if (!defined('APP_INSTALLING')) {
    // HTTPS 강제
    if (config('force_https') && !is_https() && PHP_SAPI !== 'cli') {
        // 호스트 헤더 조작을 막기 위해 설정된 base_url 의 호스트로만 이동
        $host = (string) parse_url((string) config('base_url'), PHP_URL_HOST);
        if ($host === '') {
            $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        }
        header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }
    try {
        session_boot();
    } catch (PDOException $e) {
        // 아직 설치 전(테이블 없음)이면 설치 화면으로 안내
        if ((string) $e->getCode() === '42S02') {
            header('Location: install.php', true, 302);
            exit;
        }
        throw $e;
    }
}
