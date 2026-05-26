<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

require_login();

$pageTitle = 'Сообщения';
$base = defined('BASE_PATH') ? BASE_PATH : '';

$me = current_user($pdo);
$myId = (int)$me['id'];

$with = (int)get_param('with', '0');
if ($with === $myId) $with = 0;

// Если диалог не выбран — открыть последний
if ($with <= 0) {
    $lastStmt = $pdo->prepare("
        SELECT CASE WHEN sender_id = ? THEN receiver_id ELSE sender_id END AS partner_id
        FROM messages
        WHERE sender_id = ? OR receiver_id = ?
        ORDER BY sent_at DESC
        LIMIT 1
    ");
    $lastStmt->execute([$myId, $myId, $myId]);
    $row = $lastStmt->fetch();
    if ($row) $with = (int)$row['partner_id'];
}

$search = get_param('search', '');
$searchLike = '%' . $search . '%';

/**
 * ВАЖНО: тут 9 плейсхолдеров "?"
 * - 2 (last_body) + 2 (last_time) + 1 (unread_count) + 2 (IN union) + 2 (search)
 */
$dialogsStmt = $pdo->prepare("
    SELECT
      u.id,
      u.full_name,
      u.avatar_url,

      (SELECT mm.body
       FROM messages mm
       WHERE ((mm.sender_id = ? AND mm.receiver_id = u.id) OR (mm.sender_id = u.id AND mm.receiver_id = ?))
       ORDER BY mm.sent_at DESC
       LIMIT 1) AS last_body,

      (SELECT mm.sent_at
       FROM messages mm
       WHERE ((mm.sender_id = ? AND mm.receiver_id = u.id) OR (mm.sender_id = u.id AND mm.receiver_id = ?))
       ORDER BY mm.sent_at DESC
       LIMIT 1) AS last_time,

      (SELECT COUNT(*)
       FROM messages mm
       WHERE mm.sender_id = u.id AND mm.receiver_id = ? AND mm.is_read = 0) AS unread_count

    FROM users u
    WHERE u.id IN (
      SELECT sender_id FROM messages WHERE receiver_id = ?
      UNION
      SELECT receiver_id FROM messages WHERE sender_id = ?
    )
    AND (? = '' OR u.full_name LIKE ?)
    ORDER BY last_time DESC
");

$dialogsStmt->execute([
    $myId, $myId,           // last_body
    $myId, $myId,           // last_time
    $myId,                  // unread_count
    $myId, $myId,           // IN union
    $search, $searchLike    // search
]);

$dialogs = $dialogsStmt->fetchAll();

// Партнёр диалога
$partner = null;
if ($with > 0) {
    $pStmt = $pdo->prepare("SELECT id, role, full_name, avatar_url FROM users WHERE id = ? LIMIT 1");
    $pStmt->execute([$with]);
    $partner = $pStmt->fetch();

    if (!$partner) {
        set_flash('warning', 'Диалог не найден.');
        redirect('messages.php');
    }
}

$errors = [];

// fallback server-side send (если JS не работает)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = post_param('action');
    if ($action === 'send') {
        if (!$partner) {
            $errors[] = 'Выберите диалог.';
        } else {
            $body = trim((string)($_POST['body'] ?? ''));
            if ($body === '') $errors[] = 'Введите текст сообщения.';
            elseif (mb_strlen($body) > 2000) $errors[] = 'Сообщение слишком длинное (максимум 2000 символов).';

            if (!$errors) {
                $ins = $pdo->prepare("
                    INSERT INTO messages (sender_id, receiver_id, body, is_read, sent_at)
                    VALUES (?, ?, ?, 0, NOW())
                ");
                $ins->execute([$myId, (int)$partner['id'], $body]);
                redirect('messages.php?with=' . (int)$partner['id'] . ($search !== '' ? '&search=' . urlencode($search) : ''));
            }
        }
    }
}

// mark read
if ($partner) {
    $mark = $pdo->prepare("
        UPDATE messages
        SET is_read = 1
        WHERE sender_id = ? AND receiver_id = ? AND is_read = 0
    ");
    $mark->execute([(int)$partner['id'], $myId]);
}

$messages = [];
$lastId = 0;

if ($partner) {
    $msgStmt = $pdo->prepare("
        SELECT id, sender_id, receiver_id, body, is_read, sent_at
        FROM messages
        WHERE (sender_id = ? AND receiver_id = ?)
           OR (sender_id = ? AND receiver_id = ?)
        ORDER BY id ASC
        LIMIT 300
    ");
    $msgStmt->execute([$myId, (int)$partner['id'], (int)$partner['id'], $myId]);
    $messages = $msgStmt->fetchAll();

    foreach ($messages as $m) {
        $mid = (int)$m['id'];
        if ($mid > $lastId) $lastId = $mid;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-top: 18px;">
  <div class="container">

    <?php if ($errors): ?>
      <div class="flash error" style="margin-bottom: 14px;">
        <div>
          <p class="flash-title">Ошибка</p>
          <p class="flash-text" style="margin-top:6px;"><?= e(implode(' ', $errors)) ?></p>
        </div>
      </div>
    <?php endif; ?>

    <div class="card padded no-hover">
      <div class="flex align-center justify-between" style="flex-wrap:wrap;">
        <div>
          <h1 style="margin:0; font-size: 1.55rem; letter-spacing:-0.2px;">Сообщения</h1>
          <div class="tiny" style="margin-top: 6px;">Чат с репетиторами и учениками</div>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= $base ?>/tutors.php">
          <i class="fa-solid fa-magnifying-glass"></i> Найти репетитора
        </a>
      </div>
    </div>

    <div style="height: 14px;"></div>

    <div class="chat-wrap">
      <!-- LEFT -->
      <div class="card padded no-hover chat-list">
        <div class="flex align-center justify-between" style="flex-wrap:wrap;">
          <div style="font-weight:900; letter-spacing:-0.2px;">Диалоги</div>
          <span class="badge badge-primary"><i class="fa-regular fa-comments"></i> <?= count($dialogs) ?></span>
        </div>

        <div style="height: 12px;"></div>

        <!-- Поиск -->
        <form method="get" action="" class="input-icon" style="margin-bottom: 12px;">
          <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
          <input class="input" name="search" type="text" placeholder="Поиск по имени..."
                 value="<?= e($search) ?>" style="padding-left:44px;" autocomplete="off">
          <?php if ($with > 0): ?>
            <input type="hidden" name="with" value="<?= (int)$with ?>">
          <?php endif; ?>
        </form>

        <?php if (!$dialogs): ?>
          <div class="card soft padded no-hover" style="border-radius: 18px;">
            <div class="tiny">Диалогов не найдено<?= $search ? ' для этого запроса' : '' ?>.</div>
          </div>
        <?php else: ?>
          <div class="grid" style="gap: 10px;">
            <?php foreach ($dialogs as $d): ?>
              <?php
                $partnerId = (int)$d['id'];
                $active = ($partner && (int)$partner['id'] === $partnerId);
                $unread = (int)$d['unread_count'];
                $lastTime = $d['last_time'] ? date('d.m H:i', strtotime((string)$d['last_time'])) : '';
                $lastBody = (string)($d['last_body'] ?? '');
                if (mb_strlen($lastBody) > 54) $lastBody = mb_substr($lastBody, 0, 54) . '…';
                $href = $base . '/messages.php?with=' . $partnerId . ($search !== '' ? '&search=' . urlencode($search) : '');
              ?>
              <a class="chat-item" href="<?= e($href) ?>"
                 style="<?= $active ? 'border-color: rgba(67,97,238,0.30); background: rgba(255,255,255,0.82);' : '' ?>">
                <div class="avatar" style="width:44px;height:44px;border-radius:16px;">
                  <img src="<?= e($d['avatar_url'] ?: '') ?>" alt="<?= e($d['full_name']) ?>"
                       onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode((string)$d['full_name']) ?>&background=4361EE&color=fff&size=256';">
                </div>
                <div style="min-width:0; flex:1;">
                  <div style="display:flex; align-items:center; justify-content:space-between; gap:10px;">
                    <div style="font-weight:800; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                      <?= e($d['full_name']) ?>
                    </div>
                    <div class="tiny" style="white-space:nowrap;"><?= e($lastTime) ?></div>
                  </div>
                  <div class="tiny" style="margin-top:4px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                    <?= $lastBody !== '' ? e($lastBody) : '—' ?>
                  </div>
                </div>
                <?php if ($unread > 0): ?>
                  <span class="chat-badge" title="Непрочитанные сообщения"><?= $unread ?></span>
                <?php endif; ?>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- RIGHT -->
      <div class="card padded no-hover"
           data-chat-root
           data-my-id="<?= (int)$myId ?>"
           data-with-id="<?= $partner ? (int)$partner['id'] : 0 ?>"
           data-last-id="<?= (int)$lastId ?>"
           data-send-url="<?= $base ?>/api/messages_send.php"
           data-poll-url="<?= $base ?>/api/messages_poll.php">

        <?php if (!$partner): ?>
          <div class="card soft padded no-hover" style="border-radius: 18px; text-align:center; padding: 26px;">
            <div class="badge badge-primary" style="margin: 0 auto; width: fit-content;">
              <i class="fa-regular fa-paper-plane"></i> Чат
            </div>
            <h2 style="margin: 12px 0 6px; font-size: 1.2rem; letter-spacing:-0.2px;">Выберите диалог слева</h2>
            <div class="tiny">Или начните общение со страницы репетитора.</div>
          </div>
        <?php else: ?>
          <div class="flex align-center justify-between" style="flex-wrap:wrap;">
            <div class="flex align-center" style="gap: 12px;">
              <div class="avatar" style="width:46px;height:46px;border-radius:16px;">
                <img src="<?= e($partner['avatar_url'] ?: '') ?>" alt="<?= e($partner['full_name']) ?>"
                     onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode((string)$partner['full_name']) ?>&background=4361EE&color=fff&size=256';">
              </div>
              <div>
                <div style="font-weight:900; letter-spacing:-0.2px;"><?= e($partner['full_name']) ?></div>
                <div class="tiny"><?= e($partner['role'] === 'tutor' ? 'Репетитор' : 'Ученик') ?></div>
              </div>
            </div>

            <div class="flex" style="flex-wrap:wrap;">
              <?php if ($partner['role'] === 'tutor'): ?>
                <a class="btn btn-outline btn-sm" href="<?= $base ?>/tutor_detail.php?id=<?= (int)$partner['id'] ?>">
                  <i class="fa-solid fa-user"></i> Профиль
                </a>
              <?php endif; ?>
              <a class="btn btn-outline btn-sm" href="<?= $base ?>/dashboard.php">
                <i class="fa-solid fa-calendar-check"></i> Заявки
              </a>
            </div>
          </div>

          <hr class="soft">

          <div id="chatScroll" class="card soft padded no-hover" style="border-radius: 18px; max-height: 520px; overflow:auto;">
            <div id="chatMessages" class="grid" style="gap: 10px;">
              <?php if (!$messages): ?>
                <div class="tiny">Сообщений пока нет. Напишите первое сообщение ниже.</div>
              <?php else: ?>
                <?php foreach ($messages as $m): ?>
                  <?php
                    $isMe = ((int)$m['sender_id'] === $myId);
                    $time = date('d.m H:i', strtotime((string)$m['sent_at']));
                  ?>
                  <div class="bubble <?= $isMe ? 'me' : '' ?>" data-msg-id="<?= (int)$m['id'] ?>">
                    <?= nl2br(e((string)$m['body'])) ?>
                    <span class="time">
                      <?= e($time) ?>
                      <?php if ($isMe): ?> · <?= (int)$m['is_read'] === 1 ? 'прочитано' : 'доставлено' ?><?php endif; ?>
                    </span>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>

          <div style="height: 12px;"></div>

          <form class="form" method="post" action="" id="chatForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="send">

            <div>
              <label class="label" for="chatBody">Сообщение</label>
              <textarea class="textarea" id="chatBody" name="body" placeholder="Напишите сообщение..." required></textarea>
              <div class="help">Можно отправлять в несколько сообщений: цель, уровень, удобное время.</div>
            </div>

            <div class="form-actions">
              <button class="btn btn-primary" type="submit" id="chatSendBtn">
                <i class="fa-solid fa-paper-plane"></i> Отправить
              </button>
            </div>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<script src="<?= $base ?>/js/chat.js"></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>