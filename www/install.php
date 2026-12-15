<?php
/**
 * 설치 마법사
 *  - 서버 환경 점검 → 테이블 생성 → 관리자 계정 생성
 *  - 사용자가 한 명이라도 있으면 더 이상 동작하지 않습니다. (설치 후 파일을 지워도 됩니다)
 */
define('APP_INSTALLING', true);
require __DIR__ . '/app/bootstrap.php';

$checks = [];
$add = function (string $label, $ok, string $detail = '') use (&$checks) {
    $checks[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];
};

$add('PHP 7.4 이상', PHP_VERSION_ID >= 70400, 'PHP ' . PHP_VERSION);
foreach (['pdo_mysql' => 'PDO MySQL', 'curl' => 'cURL', 'openssl' => 'OpenSSL', 'json' => 'JSON'] as $ext => $label) {
    $add($label . ' 확장', extension_loaded($ext), extension_loaded($ext) ? '' : '호스팅사에 확장 설치를 요청하세요');
}
$add('fileinfo 확장 (권장)', extension_loaded('fileinfo') ? true : null, extension_loaded('fileinfo') ? '' : '없어도 동작하지만 파일 형식 검사가 약해집니다');
$add('mbstring 확장 (권장)', extension_loaded('mbstring') ? true : null);
$add('업로드 허용 용량', true, format_bytes(effective_upload_limit()) . ' (사진은 브라우저에서 자동으로 줄여서 올립니다)');

$configExists = is_file(APP_ROOT . '/config.php');
$add('app/config.php', $configExists, $configExists ? '' : 'app/config.sample.php 를 config.php 로 복사해 값을 채워 주세요');

$suggestedKey = '';
$dbOk = false;
$installed = false;
if ($configExists) {
    if (app_key_ok()) {
        $add('암호화 키 (app_key)', true);
    } else {
        $suggestedKey = bin2hex(random_bytes(24));
        $add('암호화 키 (app_key)', false, '아래의 무작위 키를 config.php 의 app_key 에 붙여 넣어 주세요');
    }
    $baseUrl = (string) config('base_url', '');
    $baseOk = (bool) preg_match('#^https?://#', $baseUrl) && strpos($baseUrl, 'example.com') === false;
    $add('사이트 주소 (base_url)', $baseOk, $baseOk ? $baseUrl : 'config.php 의 base_url 을 실제 주소로 바꿔 주세요');
    try {
        db();
        $dbOk = true;
        $version = (string) db_value('SELECT VERSION()');
        $add('데이터베이스 연결', true, $version);
        $installed = db_table_exists('users') && (int) db_value('SELECT COUNT(*) FROM users') > 0;
    } catch (Throwable $e) {
        $add('데이터베이스 연결', false, $e->getMessage());
    }
}

$ready = true;
foreach ($checks as $c) {
    if ($c['ok'] === false) {
        $ready = false;
    }
}

$errors = [];
$form = ['username' => 'admin', 'display_name' => ''];
$done = false;

if (!$installed && $ready && is_post()) {
    $form['username'] = strtolower(input('username'));
    $form['display_name'] = str_cut(input('display_name'), 20);
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');
    $dbPass = (string) ($_POST['db_pass'] ?? '');

    if (!hash_equals((string) config('db.pass', ''), $dbPass)) {
        sleep(1);
        $errors['db_pass'] = 'DB 비밀번호가 config.php 의 값과 다릅니다.';
    }
    if ($err = validate_username($form['username'])) {
        $errors['username'] = $err;
    }
    if ($form['display_name'] === '') {
        $errors['display_name'] = '이름(별명)을 입력해 주세요.';
    }
    if ($err = validate_password($password, $confirm)) {
        $errors['password'] = $err;
    }

    if (!$errors) {
        $pdo = db();
        foreach (require APP_ROOT . '/schema.php' as $sql) {
            $pdo->exec($sql);
        }
        if ((int) db_value('SELECT COUNT(*) FROM users') > 0) {
            $installed = true;
        } else {
            if ((int) db_value('SELECT COUNT(*) FROM categories') === 0) {
                foreach (default_categories() as $i => [$name, $icon, $color]) {
                    db_run('INSERT INTO categories (name, icon, color, sort_order, is_active, created_at) VALUES (?, ?, ?, ?, 1, ?)', [$name, $icon, $color, ($i + 1) * 10, now()]);
                }
            }
            db_run(
                'INSERT INTO users (username, display_name, password_hash, is_admin, is_active, session_version, created_at) VALUES (?, ?, ?, 1, 1, 1, ?)',
                [$form['username'], $form['display_name'], password_hash($password, PASSWORD_DEFAULT), now()]
            );
            setting_set('installed_at', now());
            setting_set('schema_version', '1');
            $done = true;
        }
    }
}

page_start('설치');
?>
<section class="auth-card auth-card-wide">
<?php if ($done): ?>
  <div class="success-badge"><?= icon('check') ?></div>
  <h1 class="auth-title">설치가 끝났어요!</h1>
  <p class="muted">관리자 계정 <strong><?= h($form['username']) ?></strong> 으로 로그인할 수 있습니다.</p>
  <div class="note note-warning"><?= icon('shield') ?><div>보안을 위해 서버에서 <code>install.php</code> 파일을 삭제해 주세요. (남겨 두어도 다시 실행되지는 않습니다)</div></div>
  <a class="btn btn-primary btn-block btn-lg" href="login.php">로그인하러 가기</a>

<?php elseif ($installed): ?>
  <h1 class="auth-title">이미 설치되어 있습니다</h1>
  <p class="muted">보안을 위해 서버에서 <code>install.php</code> 파일을 삭제해 주세요.</p>
  <a class="btn btn-primary btn-block btn-lg" href="login.php">로그인</a>

<?php else: ?>
  <h1 class="auth-title">가계부 설치</h1>
  <p class="muted">서버 환경을 확인하고 관리자 계정을 만듭니다.</p>

  <ul class="checklist">
    <?php foreach ($checks as $c):
        $state = $c['ok'] === true ? 'ok' : ($c['ok'] === null ? 'warn' : 'fail'); ?>
      <li class="check-<?= $state ?>">
        <?= icon($state === 'ok' ? 'check' : 'alert', 'ic ic-sm') ?>
        <span><strong><?= h($c['label']) ?></strong><?php if ($c['detail'] !== ''): ?><small><?= h($c['detail']) ?></small><?php endif; ?></span>
      </li>
    <?php endforeach; ?>
  </ul>

  <?php if ($suggestedKey !== ''): ?>
    <div class="field">
      <label class="label" for="appkey">추천 암호화 키 (app_key)</label>
      <div class="copy-row">
        <input class="input mono" id="appkey" type="text" value="<?= h($suggestedKey) ?>" readonly>
        <button class="btn btn-ghost" type="button" data-copy="#appkey"><?= icon('copy') ?><span>복사</span></button>
      </div>
    </div>
  <?php endif; ?>

  <?php if (!$ready): ?>
    <div class="note note-warning"><?= icon('alert') ?><div>빨간 항목을 해결한 뒤 이 페이지를 새로고침해 주세요.</div></div>
  <?php else: ?>
    <form method="post" class="stack" autocomplete="off" data-busy>
      <h2 class="section-title">관리자 계정 만들기</h2>
      <div class="field">
        <label class="label" for="db_pass">설치 확인용 DB 비밀번호</label>
        <input class="input" id="db_pass" name="db_pass" type="password" required autocomplete="off">
        <p class="hint">config.php 에 입력한 DB 비밀번호를 한 번 더 입력합니다. (설치 화면을 다른 사람이 먼저 쓰지 못하게 막습니다)</p>
        <?= field_error($errors, 'db_pass') ?>
      </div>
      <div class="grid-2">
        <div class="field">
          <label class="label" for="username">아이디</label>
          <input class="input" id="username" name="username" value="<?= h($form['username']) ?>" required autocapitalize="none" spellcheck="false" autocomplete="off">
          <?= field_error($errors, 'username') ?>
        </div>
        <div class="field">
          <label class="label" for="display_name">이름(별명)</label>
          <input class="input" id="display_name" name="display_name" value="<?= h($form['display_name']) ?>" required placeholder="예) 엄마, 아빠" maxlength="20">
          <?= field_error($errors, 'display_name') ?>
        </div>
      </div>
      <div class="grid-2">
        <div class="field">
          <label class="label" for="password">비밀번호</label>
          <input class="input" id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
        </div>
        <div class="field">
          <label class="label" for="password_confirm">비밀번호 확인</label>
          <input class="input" id="password_confirm" name="password_confirm" type="password" required minlength="8" autocomplete="new-password">
        </div>
      </div>
      <p class="hint">8자 이상, 영문과 숫자를 함께 넣어 주세요.</p>
      <?= field_error($errors, 'password') ?>
      <button class="btn btn-primary btn-block btn-lg" type="submit" data-busy-text="설치하는 중…">설치하기</button>
    </form>
  <?php endif; ?>
<?php endif; ?>
</section>
<?php
page_end();
