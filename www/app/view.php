<?php
/**
 * 화면 출력 도우미 (레이아웃, 아이콘, 공통 조각)
 *
 * 보안 정책(CSP)상 HTML 의 style="..." 속성을 쓰지 않습니다.
 * 막대 길이·카테고리 색처럼 동적인 스타일은 style_class() 로 클래스를 만들고,
 * 페이지 <head> 의 nonce 가 붙은 <style> 블록에 모아서 출력합니다.
 */
defined('APP_ROOT') || exit;

/* ---------------------------------------------------------------
 * 동적 스타일
 * ------------------------------------------------------------- */

function style_rule(string $selector, string $declarations): void
{
    $GLOBALS['__STYLES'][$selector] = $declarations;
}

/** 선언문으로 고유 클래스를 만들어 돌려줍니다. 예) style_class('width:42%') → "s1a2b3c4" */
function style_class(string $declarations): string
{
    $class = 's' . substr(md5($declarations), 0, 8);
    $GLOBALS['__STYLES']['.' . $class] = $declarations;
    return $class;
}

function pct(float $value): string
{
    return round(max(0, min(100, $value)), 2) . '%';
}

function styles_block(): string
{
    $rules = $GLOBALS['__STYLES'] ?? [];
    if (!$rules) {
        return '';
    }
    $css = '';
    foreach ($rules as $selector => $decl) {
        $css .= $selector . '{' . $decl . '}';
    }
    return '<style nonce="' . h(csp_nonce()) . '">' . $css . '</style>';
}

function safe_color(string $hex): string
{
    return preg_match('/^#[0-9A-Fa-f]{6}$/', $hex) ? strtoupper($hex) : '#64748B';
}

function register_category_styles(): void
{
    $list = categories(true);
    $list[] = uncategorized();
    foreach ($list as $c) {
        $color = safe_color((string) $c['color']);
        style_rule('.cat-' . (int) $c['id'], '--cat:' . $color . ';--cat-soft:' . hex_to_rgba($color, 0.14) . ';--cat-soft-d:' . hex_to_rgba($color, 0.26));
    }
}

/* ---------------------------------------------------------------
 * 아이콘 (24px 라인 아이콘)
 * ------------------------------------------------------------- */

function icon(string $name, string $class = 'ic'): string
{
    static $paths = [
        'home' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/>',
        'list' => '<path d="M9 6h12M9 12h12M9 18h12"/><path d="M4 6h.01M4 12h.01M4 18h.01"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'tag' => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><path d="M7.5 7.5h.01"/>',
        'settings' => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
        'receipt' => '<path d="M5 3h14v18l-2.5-1.5L14 21l-2-1.5L10 21l-2.5-1.5L5 21z"/><path d="M9 8h6M9 12h6M9 16h3"/>',
        'camera' => '<path d="M14.5 4h-5L7.5 6.5H4a2 2 0 0 0-2 2V18a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8.5a2 2 0 0 0-2-2h-3.5z"/><circle cx="12" cy="13" r="3.5"/>',
        'image' => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/>',
        'chevron-left' => '<path d="m15 18-6-6 6-6"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'chevron-up' => '<path d="m18 15-6-6-6 6"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'trash' => '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'edit' => '<path d="M17 3a2.85 2.85 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'x' => '<path d="M18 6 6 18M6 6l12 12"/>',
        'cloud' => '<path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'lock' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'users' => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0"/><path d="M16 3.13a4 4 0 0 1 0 7.75M22 21a7 7 0 0 0-4-6.3"/>',
        'wallet' => '<path d="M19 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-3"/><path d="M21 9h-5a3 3 0 0 0 0 6h5z"/><path d="M16 12h.01"/>',
        'arrow-up' => '<path d="M12 19V5M5 12l7-7 7 7"/>',
        'arrow-down' => '<path d="M12 5v14M19 12l-7 7-7-7"/>',
        'paperclip' => '<path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off' => '<path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.4 10.4 0 0 1 12 5c6.5 0 10 7 10 7a13.2 13.2 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.5 13.5 0 0 0 2 12s3.5 7 10 7a9.7 9.7 0 0 0 5.39-1.61"/><path d="m2 2 20 20"/>',
        'external' => '<path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'alert' => '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/><path d="M12 9v4M12 17h.01"/>',
        'info' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
        'copy' => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        'filter' => '<path d="M22 3H2l8 9.46V19l4 2v-8.54Z"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
        'link' => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
        'unlink' => '<path d="m18.84 12.25 1.72-1.71a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="m5.17 11.75-1.71 1.71a5 5 0 0 0 7.07 7.07l1.71-1.71"/><path d="M8 2v3M2 8h3M16 22v-3M22 16h-3"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="M7 16v-4M12 16V8M17 16v-7"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>',
        'moon' => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'monitor' => '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>',
        'eye-closed' => '<path d="m2 2 20 20"/>',
    ];
    return '<svg class="' . h($class) . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . ($paths[$name] ?? '') . '</svg>';
}

/**
 * 앱 로고 (hali-budget Gagyebu)
 * 밝은 화면용·어두운 화면용 두 장을 두고 CSS 로 하나만 보여 줍니다 (설정 → 화면 테마를 따르도록).
 */
function brand_logo(string $class = 'brand-logo'): string
{
    $v = '?v=' . APP_VERSION;
    $img = function (string $file, string $variant) use ($class, $v) {
        return '<img class="' . h($class) . ' ' . $variant . '" src="assets/img/' . $file . $v . '" width="646" height="148" alt="hali-budget Gagyebu">';
    };
    return $img('logo.svg', 'logo-l') . $img('logo-dark.svg', 'logo-d');
}

/* ---------------------------------------------------------------
 * 레이아웃
 * ------------------------------------------------------------- */

/** 페이지 시작: 이후 출력은 버퍼에 모았다가 page_end() 에서 레이아웃으로 감쌉니다. */
function page_start(string $title, string $active = '', array $opts = []): void
{
    $GLOBALS['__PAGE'] = ['title' => $title, 'active' => $active, 'opts' => $opts];
    ob_start();
}

function page_end(): void
{
    $content = (string) ob_get_clean();
    $page = $GLOBALS['__PAGE'] ?? ['title' => '', 'active' => '', 'opts' => []];
    $user = defined('APP_INSTALLING') ? null : current_user();
    if ($user) {
        register_category_styles();
        echo layout_app($page['title'], $page['active'], $content, $user, $page['opts']);
    } else {
        echo layout_auth($page['title'], $content);
    }
}

function html_head(string $title): string
{
    $v = APP_VERSION;
    $full = $title !== '' ? $title . ' · ' . app_name() : app_name();
    $theme = ui_theme();
    $themeColor = $theme === ''
        ? '<meta name="theme-color" content="#F4F2ED" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#141318" media="(prefers-color-scheme: dark)">'
        : '<meta name="theme-color" content="' . ($theme === 'dark' ? '#141318' : '#F4F2ED') . '">';
    return '<!DOCTYPE html>
<html lang="ko" class="no-js"' . ($theme !== '' ? ' data-theme="' . $theme . '"' : '') . '>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
' . $themeColor . '
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="' . h(app_name()) . '">
<meta name="format-detection" content="telephone=no">
<title>' . h($full) . '</title>
<link rel="icon" href="assets/img/icon.svg?v=' . $v . '" type="image/svg+xml">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png?v=' . $v . '">
<link rel="manifest" href="manifest.php">
<link rel="stylesheet" href="assets/fonts/pretendard/pretendard.css?v=' . $v . '">
<link rel="stylesheet" href="assets/css/app.css?v=' . $v . '">
' . styles_block() . '
<script src="assets/js/app.js?v=' . $v . '" defer></script>
</head>';
}

function nav_items(): array
{
    return [
        'home' => ['index.php', '홈', 'home'],
        'expenses' => ['expenses.php', '지출 내역', 'list'],
        'add' => ['expense.php', '기록', 'plus'],
        'categories' => ['categories.php', '카테고리', 'tag'],
        'settings' => ['settings.php', '설정', 'settings'],
    ];
}

function layout_app(string $title, string $active, string $content, array $user, array $opts): string
{
    $nav = nav_items();
    $side = '';
    foreach ($nav as $key => [$href, $label, $ic]) {
        if ($key === 'add') {
            continue;
        }
        $cur = $key === $active ? ' aria-current="page"' : '';
        $side .= '<a class="side-link" href="' . h($href) . '"' . $cur . '>' . icon($ic) . '<span>' . h($label) . '</span></a>';
    }
    $tabs = '';
    foreach ($nav as $key => [$href, $label, $ic]) {
        $cur = $key === $active ? ' aria-current="page"' : '';
        if ($key === 'add') {
            $tabs .= '<a class="tab tab-add" href="' . h($href) . '"' . $cur . ' aria-label="지출 기록하기"><span class="tab-add-btn">' . icon('plus') . '</span></a>';
            continue;
        }
        $short = $key === 'expenses' ? '내역' : $label;
        $tabs .= '<a class="tab" href="' . h($href) . '"' . $cur . '>' . icon($ic) . '<span>' . h($short) . '</span></a>';
    }

    $initial = h(str_cut((string) $user['display_name'], 1));
    $backHref = $opts['back'] ?? '';
    $topLeft = $backHref !== ''
        ? '<a class="icon-btn" href="' . h($backHref) . '" aria-label="뒤로">' . icon('chevron-left') . '</a><h1 class="top-title">' . h($title) . '</h1>'
        : ($active === 'home'
            ? '<a class="brand brand-top" href="index.php">' . brand_logo() . '</a>'
              . '<h1 class="top-title desktop-only">안녕하세요, ' . h($user['display_name']) . '님</h1>'
            : '<h1 class="top-title">' . h($title) . '</h1>');
    $topActions = $opts['actions'] ?? '';
    $showAdd = $active !== 'add';

    return html_head($title) . '
<body class="layout-app page-' . h($active ?: 'none') . '">
<a class="skip-link" href="#main">본문 바로가기</a>
<div class="shell">
  <aside class="sidebar" aria-label="주 메뉴">
    <a class="brand" href="index.php">' . brand_logo() . '</a>
    <a class="btn btn-primary btn-block side-add" href="expense.php">' . icon('plus') . '<span>지출 기록하기</span></a>
    <nav class="side-nav">' . $side . '</nav>
    <div class="side-user">
      <span class="avatar" aria-hidden="true">' . $initial . '</span>
      <span class="side-user-name">' . h($user['display_name']) . '<small>' . (is_admin($user) ? '관리자' : '구성원') . '</small></span>
      <form method="post" action="logout.php">' . csrf_field() . '<button class="icon-btn" type="submit" aria-label="로그아웃" title="로그아웃">' . icon('logout') . '</button></form>
    </div>
  </aside>
  <div class="main-col">
    <header class="topbar">
      <div class="topbar-left">' . $topLeft . '</div>
      <div class="topbar-right">' . $topActions
        . ($showAdd ? '<a class="btn btn-primary btn-sm top-add" href="expense.php">' . icon('plus') . '<span>지출 기록</span></a>' : '')
        . '<a class="avatar avatar-link" href="settings.php" aria-label="설정 · ' . h($user['display_name']) . '">' . $initial . '</a>
      </div>
    </header>
    <main id="main" class="content" tabindex="-1">
' . flashes_html() . $content . '
    </main>
  </div>
</div>
<nav class="tabbar" aria-label="하단 메뉴">' . $tabs . '</nav>
<div class="tip" role="tooltip" hidden></div>
</body>
</html>';
}

function layout_auth(string $title, string $content): string
{
    return html_head($title) . '
<body class="layout-auth">
<main id="main" class="auth">
  <div class="auth-brand">' . brand_logo('brand-logo brand-logo-lg') . '</div>
  ' . flashes_html() . $content . '
  <p class="auth-foot">' . (is_https() ? icon('lock', 'ic ic-xs') . ' 안전한 연결(HTTPS)' : icon('alert', 'ic ic-xs') . ' 암호화되지 않은 연결입니다. SSL(HTTPS)을 적용해 주세요.') . '</p>
</main>
</body>
</html>';
}

/** 오류 페이지를 출력하고 종료 (DB 가 없어도 동작해야 함) */
function render_error_page(int $code, string $title, string $message, string $detail = ''): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: text/html; charset=UTF-8');
    }
    $GLOBALS['__STYLES'] = [];
    $body = '<section class="auth-card error-card">
      <div class="error-code">' . (int) $code . '</div>
      <h1 class="auth-title">' . h($title) . '</h1>
      <p class="muted">' . h($message) . '</p>'
      . ($detail !== '' ? '<pre class="error-detail">' . h($detail) . '</pre>' : '') . '
      <div class="btn-row"><a class="btn btn-primary" href="index.php">' . icon('home') . '<span>홈으로</span></a></div>
    </section>';
    $html = html_head($title) . '
<body class="layout-auth">
<main id="main" class="auth">
  <div class="auth-brand">' . brand_logo('brand-logo brand-logo-lg') . '</div>
  ' . $body . '
</main>
</body>
</html>';
    echo $html;
    exit;
}

function flashes_html(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }
    $out = '';
    foreach (take_flashes() as $f) {
        $type = in_array($f['type'], ['success', 'error', 'warning', 'info'], true) ? $f['type'] : 'info';
        $ic = ['success' => 'check', 'error' => 'alert', 'warning' => 'alert', 'info' => 'info'][$type];
        $out .= '<div class="flash flash-' . $type . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">'
            . icon($ic) . '<span>' . h($f['message']) . '</span>'
            . '<button type="button" class="flash-close" aria-label="닫기" data-dismiss>' . icon('x') . '</button></div>';
    }
    return $out !== '' ? '<div class="flashes">' . $out . '</div>' : '';
}

/* ---------------------------------------------------------------
 * 공통 조각
 * ------------------------------------------------------------- */

function category_chip(array $cat, string $extra = ''): string
{
    $icon = trim((string) ($cat['icon'] ?? ''));
    if ($icon === '') {
        $icon = str_cut((string) $cat['name'], 1);
    }
    return '<span class="chip cat-' . (int) $cat['id'] . ($extra !== '' ? ' ' . h($extra) : '') . '" aria-hidden="true">' . h($icon) . '</span>';
}

/** 월 이동 ◀ 2026년 12월 ▶ */
function month_switcher(string $ym, string $page, array $params = []): string
{
    $link = function (string $m) use ($page, $params) {
        return $page . '?' . http_build_query(array_merge($params, ['m' => $m]));
    };
    $isCurrent = $ym === date('Y-m');
    return '<div class="month-switch">
      <a class="icon-btn" href="' . h($link(month_shift($ym, -1))) . '" aria-label="이전 달">' . icon('chevron-left') . '</a>
      <form method="get" action="' . h($page) . '" class="month-form">'
        . hidden_inputs($params) . '
        <label class="month-label">
          <span>' . h(month_label($ym)) . '</span>' . icon('chevron-down', 'ic ic-xs') . '
          <input type="month" name="m" value="' . h($ym) . '" data-autosubmit aria-label="월 선택">
        </label>
      </form>
      <a class="icon-btn" href="' . h($link(month_shift($ym, 1))) . '" aria-label="다음 달">' . icon('chevron-right') . '</a>'
      . (!$isCurrent ? '<a class="pill-link" href="' . h($link(date('Y-m'))) . '">이번 달</a>' : '') . '
    </div>';
}

function hidden_inputs(array $params): string
{
    $out = '';
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null || $v === 0) {
            continue;
        }
        $out .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    }
    return $out;
}

/** 지출 한 줄 */
function expense_row(array $e, bool $showDate = false): string
{
    $cat = expense_category($e);
    $title = $e['merchant'] !== '' ? $e['merchant'] : $cat['name'];
    $sub = [$cat['name'], payment_label((string) $e['payment_method'])];
    if ($showDate) {
        array_unshift($sub, date_label($e['spent_on']));
    }
    if ($e['memo'] !== '') {
        $sub[] = str_cut($e['memo'], 40);
    }
    $meta = '';
    if (!empty($e['receipt_file_id'])) {
        $meta .= '<span class="tx-receipt" title="영수증 첨부">' . icon('paperclip', 'ic ic-xs') . '<span class="sr-only">영수증 있음</span></span>';
    }
    if (!empty($e['author_name'])) {
        $meta .= '<span class="tx-author">' . h($e['author_name']) . '</span>';
    }
    return '<a class="tx" id="e' . (int) $e['id'] . '" href="expense.php?id=' . (int) $e['id'] . '">'
        . category_chip($cat)
        . '<span class="tx-main"><span class="tx-title">' . h($title) . '</span><span class="tx-sub">' . h(implode(' · ', $sub)) . '</span></span>'
        . '<span class="tx-side"><span class="tx-amt">' . h(won((int) $e['amount'])) . '</span>'
        . ($meta !== '' ? '<span class="tx-meta">' . $meta . '</span>' : '')
        . '</span></a>';
}

/** 달력 칸 금액: 좁은 칸에 들어가도록 100만 원 이상은 "125만"처럼 줄입니다. */
function cal_amount(int $n): string
{
    return $n >= 1000000 ? won_compact($n) : number_format($n);
}

/**
 * 소비 캘린더 (일요일 시작)
 *
 * @param array $byDay   [일 => ['count' => 건수, 'sum' => 합계]]
 * @param int   $selected 선택된 날 (0 = 없음)
 * @param array $params  날짜 링크에 유지할 쿼리 (m, 필터)
 */
function spend_calendar(string $ym, array $byDay, int $selected, array $params): string
{
    $days = days_in_month($ym);
    $first = (int) date('w', strtotime($ym . '-01'));
    $today = date('Y-m-d');
    $max = 0;
    foreach ($byDay as $v) {
        $max = max($max, (int) $v['sum']);
    }

    $out = '<div class="cal" data-cal><div class="cal-head" aria-hidden="true">';
    foreach (['일', '월', '화', '수', '목', '금', '토'] as $i => $w) {
        $out .= '<span class="cal-wd' . ($i === 0 ? ' is-sun' : ($i === 6 ? ' is-sat' : '')) . '">' . $w . '</span>';
    }
    $out .= '</div><div class="cal-grid">' . str_repeat('<span class="cal-blank" aria-hidden="true"></span>', $first);

    for ($d = 1; $d <= $days; $d++) {
        $date = sprintf('%s-%02d', $ym, $d);
        $w = ($first + $d - 1) % 7;
        $info = $byDay[$d] ?? null;
        $label = date_label($date);
        $cls = 'cal-day' . ($w === 0 ? ' is-sun' : ($w === 6 ? ' is-sat' : ''));
        if ($date === $today) {
            $cls .= ' is-today';
        } elseif ($date > $today) {
            $cls .= ' is-future';
        }
        if ($d === $selected) {
            $cls .= ' is-selected';
        }
        $aria = $label . ($date === $today ? ' 오늘' : '');
        $body = '<span class="cal-num">' . $d . '</span>';
        if ($info) {
            // 하루 합계를 이 달 최고액 대비 4단계로 옅게 칠합니다 (많이 쓴 날이 한눈에 보이도록)
            $lv = $max > 0 ? (int) ceil((int) $info['sum'] / $max * 4) : 1;
            $cls .= ' has-spend lv' . max(1, min(4, $lv));
            $aria .= ', ' . (int) $info['count'] . '건 ' . won((int) $info['sum']);
            $body .= '<span class="cal-cnt">' . (int) $info['count'] . '건</span>'
                . '<span class="cal-amt">' . h(cal_amount((int) $info['sum'])) . '</span>';
        } else {
            $aria .= ', 지출 없음';
        }
        $href = 'expenses.php?' . http_build_query(array_merge($params, ['view' => 'cal', 'day' => $d]));
        $out .= '<a class="' . $cls . '" href="' . h($href) . '" data-day="' . $d . '" data-date="' . $date . '"'
            . ' data-label="' . h($label) . '" aria-label="' . h($aria) . '"' . ($d === $selected ? ' aria-current="true"' : '') . '>'
            . $body . '</a>';
    }
    $cells = $first + $days;
    $out .= str_repeat('<span class="cal-blank" aria-hidden="true"></span>', (7 - $cells % 7) % 7) . '</div>';

    if ($max > 0) {
        $out .= '<div class="cal-foot"><span class="cal-legend" aria-hidden="true">적게 <i class="lv1"></i><i class="lv2"></i><i class="lv3"></i><i class="lv4"></i> 많이</span>'
            . '<span>하루 최대 <strong>' . h(won($max)) . '</strong></span></div>';
    }
    return $out . '</div>';
}

/**
 * 보기 전환 버튼 묶음 (목록/달력, 달력/그래프)
 * @param array $items [[켜짐 여부, 주소, 아이콘, 설명], ...]
 */
function view_toggle(array $items, string $aria = '보기 방식'): string
{
    $out = '<nav class="view-toggle" aria-label="' . h($aria) . '">';
    foreach ($items as $it) {
        [$on, $href, $ic, $label] = $it;
        $out .= '<a class="vt-item' . ($on ? ' is-active' : '') . '" href="' . h($href) . '" title="' . h($label) . '" aria-label="' . h($label) . '"'
            . ($on ? ' aria-current="page"' : '') . '>' . icon($ic) . '</a>';
    }
    return $out . '</nav>';
}

function empty_state(string $title, string $desc, string $actions = '', string $ic = 'receipt'): string
{
    return '<div class="empty"><div class="empty-ic">' . icon($ic) . '</div><h3>' . h($title) . '</h3><p>' . h($desc) . '</p>'
        . ($actions !== '' ? '<div class="btn-row center">' . $actions . '</div>' : '') . '</div>';
}

/** 차트 눈금: 최댓값을 덮는 깔끔한 간격 → [위끝, 간격] */
function chart_ticks(int $max, int $count = 4): array
{
    if ($max <= 0) {
        return [1, 1];
    }
    $rough = $max / $count;
    $mag = pow(10, floor(log10($rough)));
    $step = $mag * 10;
    foreach ([1, 2, 2.5, 5, 10] as $m) {
        if ($m * $mag >= $rough) {
            $step = $m * $mag;
            break;
        }
    }
    $step = max(1, (int) round($step));
    $top = (int) (ceil($max / $step) * $step);
    return [$top, $step];
}

/** 폼 필드 오류 메시지 */
function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<p class="field-error" role="alert">' . icon('alert', 'ic ic-xs') . h($errors[$key]) . '</p>' : '';
}
