<?php
$pageTitle = 'Заявки';
require_once __DIR__ . '/includes/header.php';

$errors = [];

$status = get_param('status', '');
$q = get_param('q', '');
$page = (int)get_param('page', '1'); if ($page < 1) $page = 1;

$limit = 20;
$offset = ($page - 1) * $limit;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_csrf();

  if (post_param('action') === 'set_status') {
    $rid = (int)($_POST['request_id'] ?? 0);
    $newStatus = post_param('new_status');

    if ($rid <= 0) $errors[] = 'Некорректный request_id.';
    if (!in_array($newStatus, ['pending','approved','declined','completed','cancelled'], true)) $errors[] = 'Некорректный статус.';

    if (!$errors) {
      $st = $pdo->prepare("SELECT status FROM lesson_requests WHERE id=? LIMIT 1");
      $st->execute([$rid]);
      $old = $st->fetchColumn();

      if ($old === false) {
        $errors[] = 'Заявка не найдена.';
      } else {
        $pdo->prepare("UPDATE lesson_requests SET status=?, updated_at=NOW() WHERE id=?")->execute([$newStatus, $rid]);
        add_request_status_history($pdo, $rid, (string)$old, $newStatus, (int)current_user_id(), 'Изменено администратором');
        set_flash('success', 'Статус изменён.');
        redirect('admin/requests.php');
      }
    }
  }
}

$where = [];
$params = [];

if ($status !== '' && in_array($status, ['pending','approved','declined','completed','cancelled'], true)) {
  $where[] = "lr.status = ?";
  $params[] = $status;
}
if ($q !== '') {
  $where[] = "(t.full_name LIKE ? OR s.full_name LIKE ?)";
  $like = '%' . $q . '%';
  $params[] = $like; $params[] = $like;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("
  SELECT COUNT(*)
  FROM lesson_requests lr
  INNER JOIN users t ON t.id = lr.tutor_id
  INNER JOIN users s ON s.id = lr.student_id
  $whereSql
");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $limit));

$listStmt = $pdo->prepare("
  SELECT
    lr.id, lr.status, lr.requested_datetime, lr.created_at,
    t.full_name AS tutor_name,
    s.full_name AS student_name
  FROM lesson_requests lr
  INNER JOIN users t ON t.id = lr.tutor_id
  INNER JOIN users s ON s.id = lr.student_id
  $whereSql
  ORDER BY lr.created_at DESC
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
          <h1 style="margin:0; font-size:1.55rem; letter-spacing:-0.2px;">Заявки</h1>
          <div class="tiny" style="margin-top:6px;">Фильтрация и смена статуса (с историей)</div>
        </div>
        <span class="badge badge-primary"><i class="fa-regular fa-calendar"></i> <?= (int)$total ?></span>
      </div>

      <div style="height:14px;"></div>

      <form class="admin-filters" method="get" action="">
        <div>
          <label class="label">Статус</label>
          <select class="select" name="status">
            <option value="">Все</option>
            <?php foreach (['pending','approved','declined','completed','cancelled'] as $st): ?>
              <option value="<?= $st ?>" <?= $status===$st?'selected':'' ?>><?= $st ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div style="grid-column: span 3;">
          <label class="label">Поиск (ученик/репетитор)</label>
          <input class="input" name="q" value="<?= e($q) ?>" placeholder="например: Анна или Ирина">
        </div>

        <div style="grid-column: 1 / -1;">
          <div class="form-actions" style="justify-content:space-between;">
            <a class="btn btn-sm btn-outline" href="<?= $base ?>/admin/requests.php"><i class="fa-solid fa-rotate-left"></i> Сброс</a>
            <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-filter"></i> Применить</button>
          </div>
        </div>
      </form>
    </div>

    <div class="card padded no-hover admin-table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>ID</th><th>Ученик</th><th>Репетитор</th><th>Дата</th><th>Статус</th><th style="text-align:right;">Действия</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td>#<?= (int)$r['id'] ?></td>
            <td><?= e($r['student_name']) ?></td>
            <td><?= e($r['tutor_name']) ?></td>
            <td><?= e(date('d.m.Y H:i', strtotime((string)$r['requested_datetime']))) ?></td>
            <td><span class="badge badge-primary"><?= e($r['status']) ?></span></td>
            <td style="text-align:right;">
              <div class="flex" style="justify-content:flex-end;flex-wrap:wrap;">
                <a class="btn btn-sm btn-outline" href="<?= $base ?>/request_detail.php?id=<?= (int)$r['id'] ?>">
                  <i class="fa-solid fa-timeline"></i> История
                </a>

                <form method="post" action="">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="set_status">
                  <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                  <select class="select" name="new_status" style="padding:9px 12px;border-radius:14px;">
                    <?php foreach (['pending','approved','declined','completed','cancelled'] as $st): ?>
                      <option value="<?= $st ?>" <?= $r['status']===$st?'selected':'' ?>><?= $st ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button class="btn btn-sm btn-primary" type="submit">OK</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>

      <hr class="soft">

      <div class="flex justify-between align-center" style="flex-wrap:wrap;">
        <div class="tiny">Страница <b><?= (int)$page ?></b> из <b><?= (int)$totalPages ?></b></div>
        <div class="flex" style="flex-wrap:wrap;">
          <a class="btn btn-sm btn-outline <?= $page<=1?'disabled':'' ?>" href="<?= $page<=1?'#':($base.'/admin/requests.php?'.qp(['page'=>$page-1])) ?>" onclick="<?= $page<=1?'return false;':'' ?>">Назад</a>
          <a class="btn btn-sm btn-outline <?= $page>=$totalPages?'disabled':'' ?>" href="<?= $page>=$totalPages?'#':($base.'/admin/requests.php?'.qp(['page'=>$page+1])) ?>" onclick="<?= $page>=$totalPages?'return false;':'' ?>">Вперёд</a>
        </div>
      </div>
      <style>.btn.disabled{opacity:.55;pointer-events:none;}</style>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>