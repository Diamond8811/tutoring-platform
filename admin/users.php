<?php
$pageTitle = 'Пользователи';
require_once __DIR__ . '/includes/header.php';

$errors = [];

$q = get_param('q', '');
$role = get_param('role', '');
$active = get_param('active', '');
$admin = get_param('admin', '');
$page = (int)get_param('page', '1');
if ($page < 1) $page = 1;

$limit = 20;
$offset = ($page - 1) * $limit;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_csrf();
  $action = post_param('action');
  $uid = (int)($_POST['user_id'] ?? 0);

  if ($uid <= 0) {
    $errors[] = 'Некорректный user_id.';
  } else {
    $meId = (int)current_user_id();

    if ($action === 'toggle_active') {
      if ($uid === $meId) $errors[] = 'Нельзя изменить активность для самого себя.';
      $set = (int)($_POST['set_active'] ?? 1);
      if (!$errors) {
        $pdo->prepare("UPDATE users SET is_active=? WHERE id=?")->execute([$set ? 1 : 0, $uid]);
        set_flash('success', $set ? 'Пользователь разблокирован.' : 'Пользователь заблокирован.');
        redirect('admin/users.php');
      }
    }

    if ($action === 'make_admin') {
      $pdo->prepare("INSERT INTO admins (user_id) VALUES (?) ON DUPLICATE KEY UPDATE created_at=created_at")->execute([$uid]);
      set_flash('success', 'Права администратора выданы.');
      redirect('admin/users.php');
    }

    if ($action === 'remove_admin') {
      $cnt = (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn();
      if ($uid === $meId && $cnt <= 1) {
        $errors[] = 'Нельзя снять права: вы единственный администратор.';
      } else {
        $pdo->prepare("DELETE FROM admins WHERE user_id=?")->execute([$uid]);
        set_flash('info', 'Права администратора сняты.');
        redirect('admin/users.php');
      }
    }

    if ($action === 'delete_user') {
      if ($uid === $meId) $errors[] = 'Нельзя удалить самого себя.';

      // нельзя удалить последнего админа
      $isAdm = (int)$pdo->prepare("SELECT COUNT(*) FROM admins WHERE user_id=?")
                        ->execute([$uid]) ?: 0;
      $adminsCount = (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn();
      if ($adminsCount <= 1) {
        $st = $pdo->prepare("SELECT 1 FROM admins WHERE user_id=? LIMIT 1");
        $st->execute([$uid]);
        if ($st->fetch()) $errors[] = 'Нельзя удалить последнего администратора.';
      }

      if (!$errors) {
        $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$uid]);
        set_flash('info', 'Пользователь удалён (каскадное удаление зависимостей).');
        redirect('admin/users.php');
      }
    }
  }
}

// filters
$where = [];
$params = [];

if ($q !== '') {
  $where[] = "(u.full_name LIKE ? OR u.email LIKE ?)";
  $like = '%' . $q . '%';
  $params[] = $like; $params[] = $like;
}
if ($role !== '' && in_array($role, ['tutor','student'], true)) {
  $where[] = "u.role = ?";
  $params[] = $role;
}
if ($active !== '' && in_array($active, ['0','1'], true)) {
  $where[] = "u.is_active = ?";
  $params[] = (int)$active;
}
if ($admin !== '' && in_array($admin, ['0','1'], true)) {
  $where[] = ($admin === '1') ? "a.user_id IS NOT NULL" : "a.user_id IS NULL";
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM users u LEFT JOIN admins a ON a.user_id=u.id $whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $limit));

$listSql = "
  SELECT
    u.id, u.role, u.full_name, u.email, u.is_active, u.created_at,
    CASE WHEN a.user_id IS NULL THEN 0 ELSE 1 END AS is_admin
  FROM users u
  LEFT JOIN admins a ON a.user_id = u.id
  $whereSql
  ORDER BY u.created_at DESC
  LIMIT $limit OFFSET $offset
";
$listStmt = $pdo->prepare($listSql);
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
          <h1 style="margin:0; font-size:1.55rem; letter-spacing:-0.2px;">Пользователи</h1>
          <div class="tiny" style="margin-top:6px;">Фильтры · блокировка · админы · удаление</div>
        </div>
        <span class="badge badge-primary"><i class="fa-solid fa-database"></i> <?= (int)$total ?></span>
      </div>

      <div style="height:14px;"></div>

      <form class="admin-filters" method="get" action="">
        <div>
          <label class="label">Поиск</label>
          <input class="input" name="q" value="<?= e($q) ?>" placeholder="Имя или email">
        </div>
        <div>
          <label class="label">Роль</label>
          <select class="select" name="role">
            <option value="">Все</option>
            <option value="student" <?= $role==='student'?'selected':'' ?>>student</option>
            <option value="tutor" <?= $role==='tutor'?'selected':'' ?>>tutor</option>
          </select>
        </div>
        <div>
          <label class="label">Активность</label>
          <select class="select" name="active">
            <option value="">Все</option>
            <option value="1" <?= $active==='1'?'selected':'' ?>>Активные</option>
            <option value="0" <?= $active==='0'?'selected':'' ?>>Заблокированные</option>
          </select>
        </div>
        <div>
          <label class="label">Админ</label>
          <select class="select" name="admin">
            <option value="">Все</option>
            <option value="1" <?= $admin==='1'?'selected':'' ?>>Только админы</option>
            <option value="0" <?= $admin==='0'?'selected':'' ?>>Не админы</option>
          </select>
        </div>

        <div style="grid-column:1 / -1;">
          <div class="form-actions" style="justify-content:space-between;">
            <a class="btn btn-sm btn-outline" href="<?= $base ?>/admin/users.php"><i class="fa-solid fa-rotate-left"></i> Сброс</a>
            <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-filter"></i> Применить</button>
          </div>
        </div>
      </form>
    </div>

    <div class="card padded no-hover admin-table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>ID</th><th>Роль</th><th>Имя</th><th>Email</th><th>Статус</th><th>Admin</th><th style="text-align:right;">Действия</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $u): ?>
          <tr>
            <td>#<?= (int)$u['id'] ?></td>
            <td><?= e($u['role']) ?></td>
            <td><?= e($u['full_name']) ?></td>
            <td><?= e($u['email']) ?></td>
            <td>
              <?= ((int)$u['is_active'] === 1)
                ? '<span class="badge badge-success">Активен</span>'
                : '<span class="badge badge-danger">Заблокирован</span>' ?>
            </td>
            <td>
              <?= ((int)$u['is_admin'] === 1)
                ? '<span class="badge badge-primary"><i class="fa-solid fa-user-shield"></i> Да</span>'
                : '<span class="badge">Нет</span>' ?>
            </td>
            <td style="text-align:right;">
              <div class="flex" style="justify-content:flex-end;flex-wrap:wrap;">

                <?php if ((int)$u['is_active'] === 1): ?>
                  <form method="post" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                    <input type="hidden" name="set_active" value="0">
                    <button class="btn btn-sm btn-danger" type="submit">Блок</button>
                  </form>
                <?php else: ?>
                  <form method="post" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                    <input type="hidden" name="set_active" value="1">
                    <button class="btn btn-sm btn-primary" type="submit">Разблок</button>
                  </form>
                <?php endif; ?>

                <?php if ((int)$u['is_admin'] === 0): ?>
                  <form method="post" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="make_admin">
                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                    <button class="btn btn-sm btn-outline" type="submit">Сделать админом</button>
                  </form>
                <?php else: ?>
                  <form method="post" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="remove_admin">
                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                    <button class="btn btn-sm btn-outline" type="submit">Снять админа</button>
                  </form>
                <?php endif; ?>

                <form method="post" action="" onsubmit="return confirm('Удалить пользователя? Удалятся и связанные данные.');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_user">
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <button class="btn btn-sm btn-outline" type="submit">Удалить</button>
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
          <a class="btn btn-sm btn-outline <?= $page<=1?'disabled':'' ?>" href="<?= $page<=1?'#':($base.'/admin/users.php?'.qp(['page'=>$page-1])) ?>" onclick="<?= $page<=1?'return false;':'' ?>">Назад</a>
          <a class="btn btn-sm btn-outline <?= $page>=$totalPages?'disabled':'' ?>" href="<?= $page>=$totalPages?'#':($base.'/admin/users.php?'.qp(['page'=>$page+1])) ?>" onclick="<?= $page>=$totalPages?'return false;':'' ?>">Вперёд</a>
        </div>
      </div>
      <style>.btn.disabled{opacity:.55;pointer-events:none;}</style>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>