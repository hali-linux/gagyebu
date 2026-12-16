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
    // 메모장 등으로 저장할 때 파일 앞에 붙는 BOM(UTF-8 서명)이나 앞뒤 공백이
    // 화면으로 출력되면 로그인 쿠키를 보낼 수 없게 되므로 출력은 버립니다.
    ob_start();
    try {
        $__config = require $__configFile;
    } catch (Throwable $e) {
        ob_end_clean();
        // 오류 메시지에는 비밀번호 일부가 들어갈 수 있어 화면에는 줄 번호만 보여 줍니다.
        $__line = $e instanceof ParseError ? (int) $e->getLine() : 0;
        error_log('[gagyebu] config.php ' . get_class($e) . ' (line ' . $__line . ')');
        render_error_page(500, '설정 파일 오류', 'app/config.php 를 읽지 못했습니다. '
            . ($__line > 0 ? $__line . '번째 줄 근처에 따옴표(\')나 쉼표(,)가 빠지지 않았는지 확인해 주세요.' : '파일 내용을 확인해 주세요.'));
    }
    ob_end_clean();
    if (!is_array($__config)) {
        render_error_page(500, '설정 파일 오류', 'app/config.php 의 내용이 올바르지 않습니다. config.sample.php 를 다시 복사해서 만들어 주세요.');
    }
    $GLOBALS['__APP_CONFIG'] = $__config;
    unset($__config);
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
