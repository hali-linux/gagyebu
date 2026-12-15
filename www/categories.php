<?php
/**
 * 카테고리 관리
 */
require __DIR__ . '/app/bootstrap.php';
$user = require_login();

$colors = category_colors();
$errors = [];
$editId = 0;

/** 카테고리 입력값 검사 */
function category_input(array &$errors, int $exceptId = 0): array
{
    $name = str_cut(input('name'), 30);
    $icon = input('icon');
    $color = strtoupper(input('color'));
    if ($name === '') {
        $errors['name'] = '이름을 입력해 주세요.';
    } elseif (str_len($name) > 20) {
        $errors['name'] = '이름은 20자 이내로 입력해 주세요.';
    } elseif (db_value('SELECT id FROM categories WHERE name = ? AND id <> ?', [$name, $exceptId]) !== null) {
        $errors['name'] = '같은 이름의 카테고리가 이미 있어요.';
    }
    if (str_len($icon) > 8 || strlen($icon) > 32) {
        $errors['icon'] = '아이콘은 이모지 1개를 넣어 주세요.';
    }
    if (!preg_match('/^#[0-9A-F]{6}$/', $color)) {
        $color = '#64748B';
    }
    return ['name' => $name, 'icon' => $icon, 'color' => $color];
}

if (is_post()) {
    verify_csrf();
    $action = input('action');
    $id = (int) input('id');
    $cat = $id ? category_find($id) : null;
    if ($action !== 'add' && !$cat) {
        abort(404, '카테고리를 찾을 수 없습니다.');
    }

    switch ($action) {
        case 'add':
            $data = category_input($errors);
            if (!$errors) {
                $max = (int) db_value('SELECT COALESCE(MAX(sort_order), 0) FROM categories');
                db_run('INSERT INTO categories (name, icon, color, sort_order, is_active, created_at) VALUES (?, ?, ?, ?, 1, ?)', [$data['name'], $data['icon'], $data['color'], $max + 10, now()]);
                flash('success', "'{$data['name']}' 카테고리를 추가했어요.");
                redirect('categories.php');
            }
            break;

        case 'update':
            $data = category_input($errors, $id);
            if (!$errors) {
                db_run('UPDATE categories SET name = ?, icon = ?, color = ? WHERE id = ?', [$data['name'], $data['icon'], $data['color'], $id]);
                flash('success', '카테고리를 수정했어요.');
                redirect('categories.php');
            }
            $editId = $id;
            break;

        case 'up':
        case 'down':
            $list = categories(true);
            $ids = array_map('intval', array_column($list, 'id'));
            $pos = array_search($id, $ids, true);
            $swap = $action === 'up' ? $pos - 1 : $pos + 1;
            if ($pos !== false && isset($ids[$swap])) {
                [$ids[$pos], $ids[$swap]] = [$ids[$swap], $ids[$pos]];
                foreach ($ids as $i => $cid) {
                    db_run('UPDATE categories SET sort_order = ? WHERE id = ?', [($i + 1) * 10, $cid]);
                }
            }
            redirect('categories.php#c' . $id);
            break;

        case 'toggle':
            db_run('UPDATE categories SET is_active = 1 - is_active WHERE id = ?', [$id]);
            flash('success', (int) $cat['is_active'] ? "'{$cat['name']}' 카테고리를 숨겼어요. 기존 기록은 그대로 남아요." : "'{$cat['name']}' 카테고리를 다시 사용해요.");
            redirect('categories.php#c' . $id);
            break;

        case 'delete':
            $used = (int) db_value('SELECT COUNT(*) FROM expenses WHERE category_id = ?', [$id]);
            if ($used > 0) {
                flash('error', "이 카테고리로 기록된 지출이 {$used}건 있어 삭제할 수 없어요. 대신 숨기기를 사용해 주세요.");
            } else {
                db_run('DELETE FROM categories WHERE id = ?', [$id]);
                flash('success', "'{$cat['name']}' 카테고리를 삭제했어요.");
            }
            redirect('categories.php');
            break;

        default:
            abort(400, '알 수 없는 요청입니다.');
    }
}

$list = categories(true);
$usage = [];
foreach (db_all('SELECT category_id, COUNT(*) AS cnt FROM expenses WHERE category_id IS NOT NULL GROUP BY category_id') as $r) {
    $usage[(int) $r['category_id']] = (int) $r['cnt'];
}

/** 아이콘 + 색 선택 필드 (추가/수정 공용) */
function category_fields(array $values, array $colors, string $prefix, array $errors): string
{
    ob_start(); ?>
    <div class="cat-form-row">
      <div class="field field-icon">
        <label class="label" for="<?= $prefix ?>-icon">아이콘</label>
        <input class="input input-emoji" id="<?= $prefix ?>-icon" name="icon" value="<?= h($values['icon']) ?>" maxlength="8" placeholder="🙂" autocomplete="off">
      </div>
      <div class="field field-grow">
        <label class="label" for="<?= $prefix ?>-name">이름</label>
        <input class="input" id="<?= $prefix ?>-name" name="name" value="<?= h($values['name']) ?>" maxlength="20" required placeholder="예) 반려동물">
      </div>
    </div>
    <div class="emoji-suggest" data-emoji-target="#<?= $prefix ?>-icon" aria-label="아이콘 추천">
      <?php foreach (category_icon_suggestions() as $em): ?><button type="button" class="emoji-btn" data-emoji="<?= h($em) ?>"><?= h($em) ?></button><?php endforeach; ?>
    </div>
    <fieldset class="field">
      <legend class="label">색상</legend>
      <div class="swatches">
        <?php foreach ($colors as $hex => $label): ?>
          <label class="swatch" title="<?= h($label) ?>">
            <input type="radio" name="color" value="<?= h($hex) ?>"<?= strtoupper($values['color']) === $hex ? ' checked' : '' ?>>
            <span class="<?= style_class('--sw:' . $hex) ?>"><span class="sr-only"><?= h($label) ?></span></span>
          </label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <?= field_error($errors, 'name') . field_error($errors, 'icon') ?>
    <?php
    return (string) ob_get_clean();
}

$addValues = ['name' => '', 'icon' => '', 'color' => '#257DE0'];
if (is_post() && input('action') === 'add') {
    $addValues = ['name' => input('name'), 'icon' => input('icon'), 'color' => strtoupper(input('color'))];
}

page_start('카테고리', 'categories');
?>
<div class="page-intro">
  <p class="muted">지출을 나누는 기준이에요. 순서를 바꾸면 기록 화면에도 같은 순서로 보여요.</p>
</div>

<div class="two-col">
  <section class="card" aria-labelledby="cat-list-title">
    <div class="card-head">
      <h2 class="card-title" id="cat-list-title">카테고리 목록</h2>
      <span class="card-meta"><?= count($list) ?>개</span>
    </div>
    <ul class="cat-list">
      <?php foreach ($list as $i => $c):
          $cid = (int) $c['id'];
          $used = $usage[$cid] ?? 0;
          $active = (int) $c['is_active'] === 1;
          $editing = $editId === $cid; ?>
        <li class="cat-item<?= $active ? '' : ' is-hidden' ?>" id="c<?= $cid ?>">
          <div class="cat-item-row">
            <?= category_chip($c) ?>
            <div class="cat-item-main">
              <strong><?= h($c['name']) ?></strong>
              <small><?= $used > 0 ? number_format($used) . '건 기록' : '기록 없음' ?><?= $active ? '' : ' · 숨김' ?></small>
            </div>
            <div class="cat-item-actions">
              <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>">
                <button class="icon-btn icon-btn-sm" name="action" value="up" aria-label="위로"<?= $i === 0 ? ' disabled' : '' ?>><?= icon('chevron-up') ?></button>
                <button class="icon-btn icon-btn-sm" name="action" value="down" aria-label="아래로"<?= $i === count($list) - 1 ? ' disabled' : '' ?>><?= icon('chevron-down') ?></button>
              </form>
            </div>
          </div>
          <details class="cat-edit"<?= $editing ? ' open' : '' ?>>
            <summary><?= icon('edit', 'ic ic-xs') ?> 수정 · 숨기기</summary>
            <form method="post" class="stack">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="update">
              <input type="hidden" name="id" value="<?= $cid ?>">
              <?= category_fields($editing ? ['name' => input('name'), 'icon' => input('icon'), 'color' => strtoupper(input('color'))] : $c, $colors, 'e' . $cid, $editing ? $errors : []) ?>
              <div class="btn-row">
                <button class="btn btn-primary btn-sm" type="submit"><?= icon('check') ?><span>저장</span></button>
              </div>
            </form>
            <div class="btn-row cat-edit-danger">
              <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="toggle">
                <button class="btn btn-ghost btn-sm" type="submit"><?= icon($active ? 'eye-off' : 'eye') ?><span><?= $active ? '숨기기' : '다시 사용' ?></span></button>
              </form>
              <?php if ($used === 0): ?>
                <form method="post" data-confirm="'<?= h($c['name']) ?>' 카테고리를 삭제할까요?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="delete">
                  <button class="btn btn-danger-ghost btn-sm" type="submit"><?= icon('trash') ?><span>삭제</span></button>
                </form>
              <?php endif; ?>
            </div>
          </details>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="card card-sticky" aria-labelledby="cat-add-title">
    <h2 class="card-title" id="cat-add-title">새 카테고리</h2>
    <form method="post" class="stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <?= category_fields($addValues, $colors, 'new', input('action') === 'add' ? $errors : []) ?>
      <button class="btn btn-primary btn-block" type="submit"><?= icon('plus') ?><span>추가하기</span></button>
    </form>
  </section>
</div>
<?php
page_end();
