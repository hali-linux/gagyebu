<?php
/**
 * 설정: 구글 드라이브 / 월 예산 / 내 계정 / 화면 테마 / 가족 계정(관리자)
 */
require __DIR__ . '/app/bootstrap.php';
$user = require_login();
$admin = is_admin($user);
$drive = GoogleDrive::instance();
$errors = [];
$open = '';

if (is_post()) {
    verify_csrf();
    $action = input('action');
    $uid = (int) $user['id'];

    switch ($action) {
        case 'budget':
            $amount = (int) preg_replace('/[^0-9]/', '', input('budget'));
            if ($amount > 9999999999) {
                $errors['budget'] = '금액이 너무 큽니다.';
                break;
            }
            setting_set('monthly_budget', (string) $amount);
            flash('success', $amount > 0 ? '월 예산을 ' . won($amount) . '으로 정했어요.' : '월 예산을 해제했어요.');
            redirect('settings.php#budget');
            break;

        case 'profile':
            $name = str_cut(input('display_name'), 20);
            if ($name === '') {
                $errors['display_name'] = '이름을 입력해 주세요.';
                break;
            }
            db_run('UPDATE users SET display_name = ? WHERE id = ?', [$name, $uid]);
            flash('success', '이름을 바꿨어요.');
            redirect('settings.php#account');
            break;

        case 'password':
            $current = (string) ($_POST['current_password'] ?? '');
            $new = (string) ($_POST['new_password'] ?? '');
            $confirm = (string) ($_POST['new_password_confirm'] ?? '');
            $open = 'password';
            if (!password_verify($current, $user['password_hash'])) {
                $errors['current_password'] = '현재 비밀번호가 맞지 않아요.';
                break;
            }
            if ($err = validate_password($new, $confirm)) {
                $errors['new_password'] = $err;
                break;
            }
            db_run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $uid]);
            invalidate_other_sessions($uid);
            flash('success', '비밀번호를 바꿨어요. 다른 기기에서는 다시 로그인해야 해요.');
            redirect('settings.php#account');
            break;

        case 'theme':
            // 화면 테마는 계정이 아니라 이 기기(브라우저)에 저장합니다. 스크립트가 꺼진 경우에만 여기로 옵니다.
            set_ui_theme(input('theme'));
            $labels = ['light' => '라이트 테마로', 'dark' => '다크 테마로'];
            flash('success', ($labels[ui_theme()] ?? '기기 설정을 따르도록') . ' 바꿨어요.');
            redirect('settings.php#theme');
            break;

        case 'logout_all':
            invalidate_other_sessions($uid);
            flash('success', '이 기기를 제외한 모든 기기에서 로그아웃했어요.');
            redirect('settings.php#security');
            break;

        case 'user_add':
            if (!$admin) {
                abort(403, '관리자만 사용할 수 있는 기능입니다.');
            }
            $open = 'user_add';
            $username = strtolower(input('username'));
            $display = str_cut(input('display_name'), 20);
            $pw = (string) ($_POST['password'] ?? '');
            if ($err = validate_username($username)) {
                $errors['u_username'] = $err;
            } elseif (db_value('SELECT id FROM users WHERE username = ?', [$username]) !== null) {
                $errors['u_username'] = '이미 있는 아이디예요.';
            }
            if ($display === '') {
                $errors['u_display'] = '이름을 입력해 주세요.';
            }
            if ($err = validate_password($pw, $pw)) {
                $errors['u_password'] = $err;
            }
            if (!$errors) {
                db_run(
                    'INSERT INTO users (username, display_name, password_hash, is_admin, is_active, session_version, created_at) VALUES (?, ?, ?, ?, 1, 1, ?)',
                    [$username, $display, password_hash($pw, PASSWORD_DEFAULT), !empty($_POST['is_admin']) ? 1 : 0, now()]
                );
                flash('success', "'{$display}' 계정을 만들었어요. 아이디와 비밀번호를 직접 전달해 주세요.");
                redirect('settings.php#users');
            }
            break;

        case 'user_toggle':
        case 'user_admin':
        case 'user_reset':
            if (!$admin) {
                abort(403, '관리자만 사용할 수 있는 기능입니다.');
            }
            $target = db_one('SELECT * FROM users WHERE id = ?', [(int) input('user_id')]);
            if (!$target) {
                abort(404, '사용자를 찾을 수 없습니다.');
            }
            $tid = (int) $target['id'];
            if ($tid === $uid && $action !== 'user_reset') {
                flash('error', '내 계정은 여기서 바꿀 수 없어요.');
                redirect('settings.php#users');
            }
            if ($action === 'user_toggle') {
                db_run('UPDATE users SET is_active = 1 - is_active, session_version = session_version + 1 WHERE id = ?', [$tid]);
                db_run('DELETE FROM remember_tokens WHERE user_id = ?', [$tid]);
                flash('success', (int) $target['is_active'] ? "'{$target['display_name']}' 계정을 사용 중지했어요." : "'{$target['display_name']}' 계정을 다시 사용해요.");
            } elseif ($action === 'user_admin') {
                db_run('UPDATE users SET is_admin = 1 - is_admin WHERE id = ?', [$tid]);
                flash('success', "'{$target['display_name']}' 계정의 권한을 바꿨어요.");
            } else {
                $pw = (string) ($_POST['password'] ?? '');
                if ($err = validate_password($pw, $pw)) {
                    flash('error', $err);
                    redirect('settings.php#users');
                }
                db_run('UPDATE users SET password_hash = ?, session_version = session_version + 1 WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $tid]);
                db_run('DELETE FROM remember_tokens WHERE user_id = ?', [$tid]);
                if ($tid === $uid) {
                    invalidate_other_sessions($uid);
                }
                flash('success', "'{$target['display_name']}' 계정의 비밀번호를 바꿨어요.");
            }
            redirect('settings.php#users');
            break;

        default:
            abort(400, '알 수 없는 요청입니다.');
    }
}

$budget = (int) setting_get('monthly_budget', '0');
$users = $admin ? db_all('SELECT * FROM users ORDER BY is_active DESC, id') : [];
$tokenCount = (int) db_value('SELECT COUNT(*) FROM remember_tokens WHERE user_id = ? AND expires_at > ?', [$user['id'], now()]);

page_start('설정', 'settings');
?>
<div class="settings">

  <!-- 구글 드라이브 -->
  <section class="card" id="drive" aria-labelledby="drive-title">
    <div class="card-head">
      <h2 class="card-title" id="drive-title"><?= icon('cloud', 'ic ic-sm') ?> 구글 드라이브 연동</h2>
      <?php if ($drive->isConnected()): ?>
        <span class="badge badge-ok"><?= icon('check', 'ic ic-xs') ?> 연결됨</span>
      <?php elseif ($drive->needsReconnect()): ?>
        <span class="badge badge-warn"><?= icon('alert', 'ic ic-xs') ?> 다시 연결 필요</span>
      <?php else: ?>
        <span class="badge"><?= icon('unlink', 'ic ic-xs') ?> 연결 안 됨</span>
      <?php endif; ?>
    </div>

    <?php if (!$drive->isConfigured()): ?>
      <p class="muted">영수증 사진을 구글 드라이브에 저장하려면 먼저 구글 OAuth 클라이언트를 만들어 <code>app/config.php</code>에 입력해야 해요.</p>
      <ol class="steps">
        <li><a class="link" href="https://console.cloud.google.com/apis/library/drive.googleapis.com" target="_blank" rel="noopener">Google Cloud Console</a>에서 프로젝트를 만들고 <strong>Google Drive API</strong>를 사용 설정</li>
        <li>OAuth 동의 화면 구성 후 <strong>웹 애플리케이션</strong> 유형의 OAuth 클라이언트 ID 만들기</li>
        <li>승인된 리디렉션 URI에 아래 주소를 그대로 등록</li>
        <li>발급된 클라이언트 ID / 보안 비밀번호를 <code>config.php</code>의 <code>google</code> 항목에 입력</li>
      </ol>
      <?php if (!app_key_ok()): ?>
        <div class="note note-warning"><?= icon('alert') ?><div><code>config.php</code>의 <code>app_key</code>(32자 이상)도 설정해야 해요.</div></div>
      <?php endif; ?>
    <?php elseif ($drive->isConnected()): ?>
      <dl class="meta-list">
        <div><dt>계정</dt><dd><?= h($drive->accountEmail() ?: '확인되지 않음') ?></dd></div>
        <div><dt>저장 폴더</dt><dd>
          <?php if ($drive->rootFolderUrl() !== ''): ?>
            <a class="link" href="<?= h($drive->rootFolderUrl()) ?>" target="_blank" rel="noopener"><?= h(config('google.folder_name', '가계부 영수증')) ?> <?= icon('external', 'ic ic-xs') ?></a>
          <?php else: ?>
            <?= h(config('google.folder_name', '가계부 영수증')) ?>
          <?php endif; ?>
        </dd></div>
        <div><dt>연결일</dt><dd><?= h((string) setting_get('google_connected_at', '-')) ?></dd></div>
        <div><dt>권한 범위</dt><dd>이 앱이 만든 파일만 (drive.file)</dd></div>
      </dl>
    <?php else: ?>
      <p class="muted">관리자가 구글 계정을 한 번 연결하면, 가족 모두가 올리는 영수증이 그 계정의 드라이브 <strong><?= h(config('google.folder_name', '가계부 영수증')) ?></strong> 폴더에 월별로 저장돼요. 이 앱은 자신이 만든 파일에만 접근할 수 있어요.</p>
    <?php endif; ?>

    <?php if ($admin): ?>
      <div class="field">
        <label class="label" for="redirect-uri">승인된 리디렉션 URI</label>
        <div class="copy-row">
          <input class="input mono" id="redirect-uri" type="text" value="<?= h($drive->redirectUri()) ?>" readonly>
          <button class="btn btn-ghost" type="button" data-copy="#redirect-uri"><?= icon('copy') ?><span>복사</span></button>
        </div>
      </div>
      <?php if ($drive->isConfigured()): ?>
        <div class="btn-row">
          <form method="post" action="google_connect.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="connect">
            <button class="btn btn-primary" type="submit"><?= icon('link') ?><span><?= $drive->isConnected() ? '다른 계정으로 다시 연결' : '구글 드라이브 연결하기' ?></span></button>
          </form>
          <?php if ($drive->isConnected()): ?>
            <form method="post" action="google_connect.php" data-confirm="구글 드라이브 연결을 해제할까요? 이미 올린 영수증 파일은 드라이브에 그대로 남지만, 다시 연결할 때까지 앱에서 볼 수 없어요.">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="disconnect">
              <button class="btn btn-danger-ghost" type="submit"><?= icon('unlink') ?><span>연결 해제</span></button>
            </form>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    <?php elseif (!$drive->isConnected()): ?>
      <p class="hint">구글 드라이브 연결은 관리자만 할 수 있어요.</p>
    <?php endif; ?>
  </section>

  <!-- 월 예산 -->
  <section class="card" id="budget" aria-labelledby="budget-title">
    <h2 class="card-title" id="budget-title"><?= icon('wallet', 'ic ic-sm') ?> 월 예산</h2>
    <p class="muted">한 달 지출 목표를 정하면 홈 화면에서 얼마나 썼는지 보여 줘요. 0으로 두면 표시하지 않아요.</p>
    <form method="post" class="inline-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="budget">
      <div class="amount-input amount-input-sm">
        <input name="budget" type="text" inputmode="numeric" value="<?= $budget > 0 ? number_format($budget) : '' ?>" placeholder="0" data-amount aria-label="월 예산">
        <span class="amount-unit">원</span>
      </div>
      <button class="btn btn-primary" type="submit">저장</button>
    </form>
    <?= field_error($errors, 'budget') ?>
  </section>

  <!-- 내 계정 -->
  <section class="card" id="account" aria-labelledby="account-title">
    <h2 class="card-title" id="account-title"><?= icon('user', 'ic ic-sm') ?> 내 계정</h2>
    <dl class="meta-list">
      <div><dt>아이디</dt><dd><?= h($user['username']) ?></dd></div>
      <div><dt>권한</dt><dd><?= $admin ? '관리자' : '구성원' ?></dd></div>
      <div><dt>최근 로그인</dt><dd><?= h((string) ($user['last_login_at'] ?? '-')) ?></dd></div>
    </dl>
    <form method="post" class="inline-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="profile">
      <input class="input" name="display_name" value="<?= h($user['display_name']) ?>" maxlength="20" required aria-label="이름(별명)">
      <button class="btn btn-ghost" type="submit">이름 바꾸기</button>
    </form>
    <?= field_error($errors, 'display_name') ?>

    <details class="sub-section"<?= $open === 'password' ? ' open' : '' ?>>
      <summary><?= icon('lock', 'ic ic-xs') ?> 비밀번호 변경</summary>
      <form method="post" class="stack" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <div class="field">
          <label class="label" for="current_password">현재 비밀번호</label>
          <input class="input" id="current_password" name="current_password" type="password" required autocomplete="current-password">
          <?= field_error($errors, 'current_password') ?>
        </div>
        <div class="grid-2">
          <div class="field">
            <label class="label" for="new_password">새 비밀번호</label>
            <input class="input" id="new_password" name="new_password" type="password" required minlength="8" autocomplete="new-password">
          </div>
          <div class="field">
            <label class="label" for="new_password_confirm">새 비밀번호 확인</label>
            <input class="input" id="new_password_confirm" name="new_password_confirm" type="password" required minlength="8" autocomplete="new-password">
          </div>
        </div>
        <p class="hint">8자 이상, 영문과 숫자를 함께 넣어 주세요.</p>
        <?= field_error($errors, 'new_password') ?>
        <div class="btn-row"><button class="btn btn-primary" type="submit">비밀번호 변경</button></div>
      </form>
    </details>
  </section>

  <!-- 화면 테마 -->
  <?php $curTheme = ui_theme() ?: 'auto'; ?>
  <section class="card" id="theme" aria-labelledby="theme-title">
    <h2 class="card-title" id="theme-title"><?= icon('moon', 'ic ic-sm') ?> 화면 테마</h2>
    <form method="post" data-theme-form data-cookie="<?= h(THEME_COOKIE) ?>" data-path="<?= h(cookie_path()) ?>" data-secure="<?= is_https() ? '1' : '0' ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="theme">
      <fieldset class="theme-options">
        <legend class="sr-only">화면 테마 고르기</legend>
        <?php foreach ([
            'auto' => ['monitor', '자동', '기기 설정을 따라요'],
            'light' => ['sun', '라이트', '항상 밝은 화면'],
            'dark' => ['moon', '다크', '항상 어두운 화면'],
        ] as $val => [$ic, $label, $desc]): ?>
          <label class="theme-opt">
            <input type="radio" name="theme" value="<?= $val ?>"<?= $curTheme === $val ? ' checked' : '' ?>>
            <span class="theme-card">
              <span class="theme-prev tp-<?= $val ?>" aria-hidden="true"><i></i><i></i><i></i></span>
              <span class="theme-name"><?= icon($ic, 'ic ic-xs') ?><?= $label ?></span>
              <small><?= $desc ?></small>
            </span>
          </label>
        <?php endforeach; ?>
      </fieldset>
      <p class="hint">이 기기에서만 바뀌어요. 가족은 각자 자기 기기에서 고를 수 있어요.</p>
      <p class="sr-only" aria-live="polite" data-theme-status></p>
      <div class="btn-row theme-submit"><button class="btn btn-primary" type="submit">적용</button></div>
    </form>
  </section>

  <!-- 보안 -->
  <section class="card" id="security" aria-labelledby="security-title">
    <h2 class="card-title" id="security-title"><?= icon('shield', 'ic ic-sm') ?> 로그인 보안</h2>
    <ul class="bullets">
      <li>아무 동작 없이 <?= (int) (session_idle_seconds() / 60) ?>분이 지나면 자동으로 로그아웃돼요.</li>
      <li>비밀번호를 5번 틀리면 15분 동안 로그인이 잠겨요.</li>
      <li>"로그인 상태 유지" 중인 기기: <strong><?= $tokenCount ?>대</strong></li>
    </ul>
    <div class="btn-row">
      <form method="post" data-confirm="이 기기를 제외한 모든 기기에서 로그아웃할까요?">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="logout_all">
        <button class="btn btn-ghost" type="submit"><?= icon('logout') ?><span>다른 기기 모두 로그아웃</span></button>
      </form>
      <form method="post" action="logout.php">
        <?= csrf_field() ?>
        <button class="btn btn-danger-ghost" type="submit"><?= icon('logout') ?><span>로그아웃</span></button>
      </form>
    </div>
  </section>

  <?php if ($admin): ?>
  <!-- 가족 계정 -->
  <section class="card" id="users" aria-labelledby="users-title">
    <div class="card-head">
      <h2 class="card-title" id="users-title"><?= icon('users', 'ic ic-sm') ?> 가족 계정</h2>
      <span class="card-meta"><?= count($users) ?>명</span>
    </div>
    <p class="muted">가계부를 함께 쓸 가족의 계정을 만들어 주세요. 모든 계정이 같은 가계부를 봐요.</p>
    <ul class="user-list">
      <?php foreach ($users as $u):
          $me = (int) $u['id'] === (int) $user['id']; ?>
        <li class="user-item<?= (int) $u['is_active'] ? '' : ' is-hidden' ?>">
          <div class="user-row">
            <span class="avatar" aria-hidden="true"><?= h(str_cut($u['display_name'], 1)) ?></span>
            <div class="user-main">
              <strong><?= h($u['display_name']) ?><?= $me ? ' <small class="muted">(나)</small>' : '' ?></strong>
              <small><?= h($u['username']) ?> · <?= (int) $u['is_admin'] ? '관리자' : '구성원' ?><?= (int) $u['is_active'] ? '' : ' · 사용 중지' ?></small>
            </div>
          </div>
          <?php if (!$me): ?>
          <details class="user-edit">
            <summary aria-label="<?= h($u['display_name']) ?> 계정 관리"><?= icon('settings', 'ic ic-xs') ?> 관리</summary>
            <form method="post" class="inline-form">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="user_reset">
              <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
              <input class="input" name="password" type="password" minlength="8" placeholder="새 비밀번호" required autocomplete="new-password" aria-label="새 비밀번호">
              <button class="btn btn-ghost btn-sm" type="submit">비밀번호 재설정</button>
            </form>
            <div class="btn-row">
              <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="user_admin"><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                <button class="btn btn-ghost btn-sm" type="submit"><?= (int) $u['is_admin'] ? '구성원으로 변경' : '관리자로 변경' ?></button>
              </form>
              <form method="post" data-confirm="<?= (int) $u['is_active'] ? h($u['display_name']) . ' 계정을 사용 중지할까요? 바로 로그아웃돼요.' : h($u['display_name']) . ' 계정을 다시 사용할까요?' ?>"><?= csrf_field() ?><input type="hidden" name="action" value="user_toggle"><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                <button class="btn <?= (int) $u['is_active'] ? 'btn-danger-ghost' : 'btn-ghost' ?> btn-sm" type="submit"><?= (int) $u['is_active'] ? '사용 중지' : '다시 사용' ?></button>
              </form>
            </div>
          </details>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>

    <details class="sub-section"<?= $open === 'user_add' ? ' open' : '' ?>>
      <summary><?= icon('plus', 'ic ic-xs') ?> 가족 계정 추가</summary>
      <form method="post" class="stack" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="user_add">
        <div class="grid-2">
          <div class="field">
            <label class="label" for="u_username">아이디</label>
            <input class="input" id="u_username" name="username" value="<?= $open === 'user_add' ? h(input('username')) : '' ?>" required autocapitalize="none" spellcheck="false" autocomplete="off">
            <?= field_error($errors, 'u_username') ?>
          </div>
          <div class="field">
            <label class="label" for="u_display">이름(별명)</label>
            <input class="input" id="u_display" name="display_name" value="<?= $open === 'user_add' ? h(input('display_name')) : '' ?>" required maxlength="20" placeholder="예) 엄마">
            <?= field_error($errors, 'u_display') ?>
          </div>
        </div>
        <div class="field">
          <label class="label" for="u_password">처음 비밀번호</label>
          <input class="input" id="u_password" name="password" type="password" required minlength="8" autocomplete="new-password">
          <p class="hint">8자 이상, 영문+숫자. 로그인 후 설정에서 직접 바꿀 수 있어요.</p>
          <?= field_error($errors, 'u_password') ?>
        </div>
        <label class="check"><input type="checkbox" name="is_admin" value="1"> <span>관리자 권한 (드라이브 연결·계정 관리)</span></label>
        <div class="btn-row"><button class="btn btn-primary" type="submit"><?= icon('plus') ?><span>계정 만들기</span></button></div>
      </form>
    </details>
  </section>
  <?php endif; ?>

  <!-- 정보 -->
  <section class="card card-quiet" id="about" aria-labelledby="about-title">
    <h2 class="card-title" id="about-title"><?= icon('info', 'ic ic-sm') ?> 앱 정보</h2>
    <dl class="meta-list">
      <div><dt>버전</dt><dd><?= h(APP_VERSION) ?></dd></div>
      <div><dt>PHP</dt><dd><?= h(PHP_VERSION) ?></dd></div>
      <div><dt>업로드 한도</dt><dd><?= h(format_bytes(effective_upload_limit())) ?></dd></div>
      <div><dt>내보내기</dt><dd><a class="link" href="export.php?m=all"><?= icon('download', 'ic ic-xs') ?> 전체 지출 CSV</a></dd></div>
    </dl>
  </section>
</div>
<?php
page_end();
