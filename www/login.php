<?php
require __DIR__ . '/app/bootstrap.php';

$next = safe_next(is_post() ? input('next') : query('next'));
if (current_user()) {
    redirect($next);
}

$error = '';
$username = '';
if (is_post()) {
    verify_csrf();
    $username = input('username');
    $password = (string) ($_POST['password'] ?? '');
    $result = attempt_login($username, $password, !empty($_POST['remember']));
    if ($result === true) {
        redirect($next);
    }
    $error = (string) $result;
}

page_start('로그인');
?>
<section class="auth-card">
  <h1 class="auth-title">로그인</h1>
  <p class="muted">가족만 쓰는 가계부예요. 계정이 없다면 관리자에게 요청하세요.</p>

  <?php if ($error !== ''): ?>
    <div class="note note-error" role="alert"><?= icon('alert') ?><div><?= h($error) ?></div></div>
  <?php endif; ?>

  <form method="post" class="stack" data-busy>
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= h($next) ?>">
    <div class="field">
      <label class="label" for="username">아이디</label>
      <input class="input input-lg" id="username" name="username" value="<?= h($username) ?>" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false">
    </div>
    <div class="field">
      <label class="label" for="password">비밀번호</label>
      <div class="input-group">
        <input class="input input-lg" id="password" name="password" type="password" required autocomplete="current-password">
        <button class="input-addon" type="button" data-toggle-password="#password" aria-label="비밀번호 보기"><?= icon('eye') ?></button>
      </div>
    </div>
    <label class="check">
      <input type="checkbox" name="remember" value="1">
      <span>로그인 상태 유지 (<?= remember_days() ?>일)</span>
    </label>
    <button class="btn btn-primary btn-block btn-lg" type="submit" data-busy-text="확인하는 중…">로그인</button>
  </form>
  <p class="hint center">공용 기기에서는 "로그인 상태 유지"를 체크하지 마세요.</p>
</section>
<?php
page_end();
