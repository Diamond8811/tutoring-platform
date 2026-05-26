<?php
$pageTitle = 'Отзывы';
require_once __DIR__ . '/includes/header.php';

$errors = [];

$q = get_param('q', '');
$rating = get_param('rating', '');
$page = (int)get_param('page', '1'); if ($page < 1) $page = 1;
$limit = 20;
$offset = ($page - 1) * $limit;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_csrf();
  if (post_param('action') === 'delete_review') {
    $rid = (int)($_POST['review_id'] ?? 0);
    if ($rid > 0) {
      $pdo->prepare("DELETE FROM reviews WHERE id=?")->execute([$rid]);
      set_flash('info', 'Отзыв удалён.');
      redirect('admin/reviews.php');
    } else {
      $errors[] = 'Некорректный review_id.';
    }
  }
}

$where = [];
$params = [];

if ($q !== '') {
  $where[] = "(t.full_name LIKE ? OR s.full_name LIKE ? OR r.review_text LIKE ?)";
  $like = '%' . $q . '%';
  $params[] = $like; $params[] = $like; $params[] = $like;
}
if ($rating !== '' && ctype_digit($rating) && (int)$rating >= 1 && (int)$rating <= 5) {
  $where[] = "r.rating = ?";
  $params[] = (int)$rating;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("
  SELECT COUNT(*)
  FROM reviews r
  INNER JOIN users t ON t.id = r.tutor_id
  INNER JOIN users s ON s.id = r.student_id
  $whereSql
");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $limit));

$listStmt = $pdo->prepare("
  SELECT
    r.id, r.rating, r.review_text, r.created_at,
    t.full_name AS tutor_name,
    s.full_name AS student_name
  FROM reviews r
  INNER JOIN users t ON t.id = r.tutor_id
  INNER JOIN users s ON s.id = r.student_id
  $whereSql
  ORDER BY r.created_at DESC
  LIMIT $limit OFFSET $offset
");
$listStmt->execute($params);
$rows = $listStmt->fetchAll();

function qp(array $extra = []): string {
  $q = $_GET;
  foreach ($extra as $k => $v) $q[$k] = $v;
  return http_build_query($q);
}
?>

<section class="section" style="padding-top:18px;">
  <?php if ($errors): ?>
    <div class="flash error" style="margin-bottom:14px;">
      <div><p class="flash-title">Ошибка</p><p class="flash-text" style="margin-top:6px;"><?= e(implode(' ', $errors)) ?></p></div>
    </div>
  <?php endif; ?>

  <div class="grid" style="gap:18px;">
    <div class="card padded no-hover">
      <div class="flex justify-between align-center" style="flex-wrap:wrap;">
        <div>
          <h1 style="margin:0; font-size:1.55rem; letter-spacing:-0.2px;">Отзывы</h1>
          <div class="tiny" style="margin-top:6px;">Поиск и модерация</div>
        </div>
        <span class="badge badge-primary"><i class="fa-regular fa-star"></i> <?= (int)$total ?></span>
      </div>

      <div style="height:14px;"></div>

      <form class="admin-filters" method="get" action="">
        <div style="grid-column: span 3;">
          <label class="label">Поиск</label>
          <input class="input" name="q" value="<?= e($q) ?>" placeholder="репетитор / ученик / текст">
        </div>
        <div>
          <label class="label">Оценка</label>
          <select class="select" name="rating">
            <option value="">Любая</option>
            <?php for($i=5;$i>=1;$i--): ?>
              <option value="<?= $i ?>" <?= $rating===(string)$i?'selected':'' ?>><?= $i ?></option>
            <?php endfor; ?>
          </select>
        </div>

        <div style="grid-column: 1 / -1;">
          <div class="form-actions" style="justify-content:space-between;">
            <a class="btn btn-sm btn-outline" href="<?= $base ?>/admin/reviews.php"><i class="fa-solid fa-rotate-left"></i> Сброс</a>
            <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-filter"></i> Применить</button>
          </div>
        </div>
      </form>
    </div>

    <div class="grid" style="gap:12px;">
      <?php foreach ($rows as $r): ?>
        <div class="card padded no-hover">
          <div class="flex justify-between align-center" style="flex-wrap:wrap;">
            <div>
              <div style="font-weight:900;"><?= e($r['student_name']) ?> → <?= e($r['tutor_name']) ?></div>
              <div class="tiny" style="margin-top:6px;"><?= e(date('d.m.Y H:i', strtotime((string)$r['created_at']))) ?></div>
            </div>

            <div class="flex align-center" style="flex-wrap:wrap;">
              <span class="badge badge-primary"><i class="fa-solid fa-star"></i> <?= (int)$r['rating'] ?></span>
              <form method="post" action="" onsubmit="return confirm('Удалить отзыв?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_review">
                <input type="hidden" name="review_id" value="<?= (int)$r['id'] ?>">
                <button class="btn btn-sm btn-danger" type="submit"><i class="fa-solid fa-trash"></i> Удалить</button>
              </form>
            </div>
          </div>

          <div style="margin-top:10px; color:var(--muted); white-space:pre-line;">
            <?= e($r['review_text']) ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="card padded no-hover">
      <div class="flex justify-between align-center" style="flex-wrap:wrap;">
        <div class="tiny">Страница <b><?= (int)$page ?></b> из <b><?= (int)$totalPages ?></b></div>
        <div class="flex" style="flex-wrap:wrap;">
          <a class="btn btn-sm btn-outline <?= $page<=1?'disabled':'' ?>" href="<?= $page<=1?'#':($base.'/admin/reviews.php?'.qp(['page'=>$page-1])) ?>" onclick="<?= $page<=1?'return false;':'' ?>">Назад</a>
          <a class="btn btn-sm btn-outline <?= $page>=$totalPages?'disabled':'' ?>" href="<?= $page>=$totalPages?'#':($base.'/admin/reviews.php?'.qp(['page'=>$page+1])) ?>" onclick="<?= $page>=$totalPages?'return false;':'' ?>">Вперёд</a>
        </div>
      </div>
      <style>.btn.disabled{opacity:.55;pointer-events:none;}</style>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>