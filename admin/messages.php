<?php
$pageTitle = 'Сообщения';
require_once __DIR__ . '/includes/header.php';

$errors = [];

$q = get_param('q', '');
$page = (int)get_param('page', '1'); if ($page < 1) $page = 1;

$limit = 30;
$offset = ($page - 1) * $limit;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_csrf();
  if (post_param('action') === 'delete_message') {
    $mid = (int)($_POST['message_id'] ?? 0);
    if ($mid > 0) {
      $pdo->prepare("DELETE FROM messages WHERE id=?")->execute([$mid]);
      set_flash('info', 'Сообщение удалено.');
      redirect('admin/messages.php');
    } else {
      $errors[] = 'Некорректный message_id.';
    }
  }
}

$where = [];
$params = [];
if ($q !== '') {
  $where[] = "(m.body LIKE ? OR s.full_name LIKE ? OR r.full_name LIKE ?)";
  $like = '%' . $q . '%';
  $params[] = $like; $params[] = $like; $params[] = $like;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("
  SELECT COUNT(*)
  FROM messages m
  INNER JOIN users s ON s.id = m.sender_id
  INNER JOIN users r ON r.id = m.receiver_id
  $whereSql
");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $limit));

$listStmt = $pdo->prepare("
  SELECT
    m.id, m.body, m.sent_at,
    s.full_name AS sender_name,
    r.full_name AS receiver_name
  FROM messages m
  INNER JOIN users s ON s.id = m.sender_id
  INNER JOIN users r ON r.id = m.receiver_id
  $whereSql
  ORDER BY m.sent_at DESC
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
          <h1 style="margin:0; font-size:1.55rem; letter-spacing:-0.2px;">Сообщения</h1>
          <div class="tiny" style="margin-top:6px;">Поиск и удаление сообщений</div>
        </div>
        <span class="badge badge-primary"><i class="fa-regular fa-comments"></i> <?= (int)$total ?></span>
      </div>

      <div style="height:14px;"></div>

      <form class="form" method="get" action="">
        <div>
          <label class="label">Поиск</label>
          <input class="input" name="q" value="<?= e($q) ?>" placeholder="Текст / отправитель / получатель">
        </div>
        <div class="form-actions" style="justify-content:space-between;">
          <a class="btn btn-sm btn-outline" href="<?= $base ?>/admin/messages.php"><i class="fa-solid fa-rotate-left"></i> Сброс</a>
          <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Найти</button>
        </div>
      </form>
    </div>

    <div class="card padded no-hover admin-table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>ID</th><th>От</th><th>Кому</th><th>Текст</th><th>Дата</th><th style="text-align:right;">Действия</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $m): ?>
          <tr>
            <td>#<?= (int)$m['id'] ?></td>
            <td><?= e($m['sender_name']) ?></td>
            <td><?= e($m['receiver_name']) ?></td>
            <td class="tiny"><?= e(mb_strlen((string)$m['body'])>80 ? mb_substr((string)$m['body'],0,80).'…' : (string)$m['body']) ?></td>
            <td class="tiny"><?= e(date('d.m.Y H:i', strtotime((string)$m['sent_at']))) ?></td>
            <td style="text-align:right;">
              <form method="post" action="" onsubmit="return confirm('Удалить сообщение?');" style="display:inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_message">
                <input type="hidden" name="message_id" value="<?= (int)$m['id'] ?>">
                <button class="btn btn-sm btn-danger" type="submit"><i class="fa-solid fa-trash"></i></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>

      <hr class="soft">

      <div class="flex justify-between align-center" style="flex-wrap:wrap;">
        <div class="tiny">Страница <b><?= (int)$page ?></b> из <b><?= (int)$totalPages ?></b></div>
        <div class="flex" style="flex-wrap:wrap;">
          <a class="btn btn-sm btn-outline <?= $page<=1?'disabled':'' ?>" href="<?= $page<=1?'#':($base.'/admin/messages.php?'.qp(['page'=>$page-1])) ?>" onclick="<?= $page<=1?'return false;':'' ?>">Назад</a>
          <a class="btn btn-sm btn-outline <?= $page>=$totalPages?'disabled':'' ?>" href="<?= $page>=$totalPages?'#':($base.'/admin/messages.php?'.qp(['page'=>$page+1])) ?>" onclick="<?= $page>=$totalPages?'return false;':'' ?>">Вперёд</a>
        </div>
      </div>
      <style>.btn.disabled{opacity:.55;pointer-events:none;}</style>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>