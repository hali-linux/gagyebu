<?php
/**
 * 가계부 설정 파일 (샘플)
 *
 * 1) 이 파일을 같은 폴더(app/)에 "config.php" 라는 이름으로 복사합니다.
 * 2) 아래 값들을 내 호스팅 환경에 맞게 채웁니다.
 * 3) 브라우저에서 https://내도메인/install.php 에 접속해 설치를 마칩니다.
 *
 * config.php 에는 비밀번호와 비밀키가 들어가므로 절대 GitHub 등에 올리지 마세요.
 * (.gitignore 에 이미 등록되어 있습니다.)
 */
defined('APP_ROOT') || exit;

return [
    // 화면 상단에 보이는 가계부 이름
    'app_name' => '우리집 가계부',

    // 사이트 주소 (마지막 / 없이). 하위 폴더에 설치했다면 폴더 이름까지 적습니다.
    //   예) https://mydomain.com
    //   예) https://mydomain.com/gagyebu
    // 구글 로그인 연동(Redirect URI)에 그대로 쓰이므로 정확해야 합니다.
    'base_url' => 'https://example.com',

    // HTTPS(SSL) 강제 이동. SSL 인증서를 적용했다면 반드시 true 로 두세요.
    // (SSL 적용 전 테스트할 때만 잠시 false)
    'force_https' => true,

    'timezone' => 'Asia/Seoul',

    // 암호화 비밀키: 영문+숫자 무작위 32자 이상.
    // 비워 두고 install.php 에 접속하면 무작위 키를 만들어 보여 줍니다.
    // 한 번 정한 뒤에는 바꾸지 마세요. (바꾸면 구글 드라이브를 다시 연결해야 합니다)
    'app_key' => '',

    // MySQL(MariaDB) 접속 정보: 호스팅 관리 화면에서 확인할 수 있습니다.
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => '',
        'user' => '',
        'pass' => '',
    ],

    // 구글 드라이브 연동 (Google Cloud Console 에서 발급한 OAuth 클라이언트)
    // 발급 방법은 README.md 의 "구글 드라이브 연동" 항목을 보세요.
    'google' => [
        'client_id' => '',
        'client_secret' => '',
        // 내 드라이브에 만들어질 영수증 폴더 이름 (그 아래에 2026-01 처럼 월별 폴더가 생깁니다)
        'folder_name' => '가계부 영수증',
    ],

    // 영수증 파일 최대 크기(MB). 사진은 올리기 전에 브라우저에서 자동으로 줄여서 보냅니다.
    'upload_max_mb' => 10,

    // 아무 동작이 없으면 자동 로그아웃되는 시간(분)
    'session_idle_minutes' => 120,

    // "로그인 상태 유지"를 체크했을 때 유지되는 기간(일)
    'remember_days' => 30,

    // 오류 내용을 화면에 표시할지 여부 (운영 중에는 반드시 false)
    'debug' => false,
];
