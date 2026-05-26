<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

require_login();

$pageTitle = 'Профиль';
$base = defined('BASE_PATH') ? BASE_PATH : '';

$user = current_user($pdo);
if (!$user) {
    $_SESSION = [];
    set_flash('error', 'Сессия устарела. Войдите снова.');
    redirect('login.php');
}

$isTutor = ($user['role'] === 'tutor');
$isStudent = ($user['role'] === 'student');

$errors = [];

/* ===== tutor profile ===== */
$tutorProfile = null;
$ratingSummary = ['avg' => 0.0, 'count' => 0];

if ($isTutor) {
    $stmt = $pdo->prepare("SELECT * FROM tutor_profiles WHERE user_id = ? LIMIT 1");
    $stmt->execute([(int)$user['id']]);
    $tutorProfile = $stmt->fetch();

    if (!$tutorProfile) {
        $pdo->prepare("
            INSERT INTO tutor_profiles (user_id, subject, headline, bio, city, price_per_hour, experience_years, education, lessons_format, updated_at)
            VALUES (?, 'Предмет не указан', 'Индивидуальные занятия', 'Расскажите о себе и формате занятий.', 'Город не указан', 0, 0, NULL, 'mixed', NOW())
        ")->execute([(int)$user['id']]);

        $stmt->execute([(int)$user['id']]);
        $tutorProfile = $stmt->fetch();
    }

    $ratingSummary = get_tutor_rating_summary($pdo, (int)$user['id']);
}

/* =========================
   Helpers: local avatar delete
   ========================= */
function try_delete_old_avatar(?string $oldPath): void
{
    if (!$oldPath) return;

    // удаляем только локальные аватары из /uploads/avatars/
    if (strpos($oldPath, '/uploads/avatars/') === false) return;

    // $oldPath может быть: /tutoring-platform/uploads/avatars/xxx.jpg
    $pos = strpos($oldPath, '/uploads/avatars/');
    $rel = substr($oldPath, $pos + strlen('/uploads/avatars/')); // xxx.jpg
    $rel = basename($rel); // защита от ../

    $full = rtrim(AVATARS_DIR, '/\\') . DIRECTORY_SEPARATOR . $rel;
    if (is_file($full)) {
        @unlink($full);
    }
}

function handle_avatar_upload(array $file, string $basePathForUrl, ?string $oldAvatarUrl): ?string
{
    if (empty($file) || empty($file['tmp_name'])) return null;
    if (!empty($file['error']) && (int)$file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    if ((int)$file['size'] > AVATAR_MAX_BYTES) {
        throw new RuntimeException('Файл слишком большой. Максимум 2 МБ.');
    }

    $tmp = (string)$file['tmp_name'];

    // БЕЗОПАСНАЯ ПРОВЕРКА БЕЗ finfo: используем getimagesize
    $imageInfo = @getimagesize($tmp);
    if ($imageInfo === false) {
        throw new RuntimeException('Файл не является изображением или повреждён.');
    }

    // $imageInfo[2] содержит константу типа изображения (IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP)
    $allowedTypes = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_WEBP => 'webp'
    ];

    $type = $imageInfo[2];
    if (!isset($allowedTypes[$type])) {
        throw new RuntimeException('Недопустимый формат файла. Разрешены JPG, PNG, WEBP.');
    }

    $ext = $allowedTypes[$type];
    $name = 'u' . (int)$_SESSION['user_id'] . '_' . bin2hex(random_bytes(8)) . '.' . $ext;

    $target = rtrim(AVATARS_DIR, '/\\') . DIRECTORY_SEPARATOR . $name;

    if (!move_uploaded_file($tmp, $target)) {
        throw new RuntimeException('Не удалось сохранить файл. Проверьте права на папку uploads/avatars.');
    }

    // удаляем старый локальный аватар
    try_delete_old_avatar($oldAvatarUrl);

    $basePathForUrl = rtrim($basePathForUrl, '/');
    return $basePathForUrl . '/uploads/avatars/' . $name;
}

/* =========================
   Student data blocks
   ========================= */
$studentRequests = [];
$studentFavorites = [];

if ($isStudent) {
    $stmt = $pdo->prepare("
        SELECT
          lr.id,
          lr.status,
          lr.requested_datetime,
          lr.created_at,
          t.id AS tutor_id,
          t.full_name AS tutor_name,
          t.avatar_url AS tutor_avatar,
          tp.subject
        FROM lesson_requests lr
        INNER JOIN users t ON t.id = lr.tutor_id
        INNER JOIN tutor_profiles tp ON tp.user_id = t.id
        WHERE lr.student_id = ?
        ORDER BY lr.created_at DESC
        LIMIT 30
    ");
    $stmt->execute([(int)$user['id']]);
    $studentRequests = $stmt->fetchAll();

    $stmt = $pdo->prepare("
      SELECT
        u.id,
        u.full_name,
        u.avatar_url,
        tp.subject,
        tp.city,
        tp.headline,
        f.created_at
      FROM favorites f
      INNER JOIN users u ON u.id = f.tutor_id
      INNER JOIN tutor_profiles tp ON tp.user_id = u.id
      WHERE f.student_id = ?
      ORDER BY f.created_at DESC
      LIMIT 6
    ");
    $stmt->execute([(int)$user['id']]);
    $studentFavorites = $stmt->fetchAll();
}

/* =========================
   POST actions
   ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = post_param('action');

    // перечитаем актуального пользователя для проверок пароля
    $fresh = current_user($pdo);
    if (!$fresh) {
        set_flash('error', 'Сессия устарела. Войдите снова.');
        redirect('login.php');
    }

    // 1) Сохранить профиль (имя + аватар url + загрузка файла; + tutor fields)
    if ($action === 'save_profile') {
        $full_name = post_param('full_name', (string)$fresh['full_name']);
        $avatar_url = post_param('avatar_url', (string)($fresh['avatar_url'] ?? ''));

        if (mb_strlen($full_name) < 3) $errors[] = 'Имя и фамилия должны быть минимум 3 символа.';
        if ($avatar_url !== '' && !filter_var($avatar_url, FILTER_VALIDATE_URL)) {
            $errors[] = 'Ссылка на аватар должна быть корректным URL (или оставьте пустым).';
        }

        // upload file (если выбран)
        $uploadedAvatarUrl = null;
        try {
            if (!empty($_FILES['avatar_file']) && !empty($_FILES['avatar_file']['tmp_name'])) {
                $uploadedAvatarUrl = handle_avatar_upload($_FILES['avatar_file'], $base, (string)($fresh['avatar_url'] ?? null));
            }
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();

                // если загрузили файл — он приоритетнее avatar_url
                $finalAvatar = $uploadedAvatarUrl ?? ($avatar_url !== '' ? $avatar_url : null);

                $upU = $pdo->prepare("UPDATE users SET full_name = ?, avatar_url = ? WHERE id = ?");
                $upU->execute([$full_name, $finalAvatar, (int)$fresh['id']]);

                if ($isTutor) {
                    $subject = post_param('subject', (string)($tutorProfile['subject'] ?? ''));
                    $headline = post_param('headline', (string)($tutorProfile['headline'] ?? ''));
                    $bio = post_param('bio', (string)($tutorProfile['bio'] ?? ''));
                    $city = post_param('city', (string)($tutorProfile['city'] ?? ''));
                    $education = post_param('education', (string)($tutorProfile['education'] ?? ''));
                    $lessons_format = post_param('lessons_format', (string)($tutorProfile['lessons_format'] ?? 'mixed'));

                    $price_per_hour = post_param('price_per_hour', (string)($tutorProfile['price_per_hour'] ?? '0'));
                    $experience_years = post_param('experience_years', (string)($tutorProfile['experience_years'] ?? '0'));

                    if (mb_strlen($subject) < 2) $errors[] = 'Укажите предмет (минимум 2 символа).';
                    if (mb_strlen($headline) < 8) $errors[] = 'Заголовок профиля должен быть минимум 8 символов.';
                    if (mb_strlen($bio) < 40) $errors[] = 'Описание должно быть минимум 40 символов.';
                    if (mb_strlen($city) < 2) $errors[] = 'Укажите город (минимум 2 символа).';

                    if (!in_array($lessons_format, ['online','offline','mixed'], true)) $errors[] = 'Некорректный формат занятий.';
                    if ($price_per_hour !== '' && (!is_numeric($price_per_hour) || (float)$price_per_hour < 0)) $errors[] = 'Цена должна быть числом (не меньше 0).';
                    if ($experience_years !== '' && (!ctype_digit((string)$experience_years) || (int)$experience_years > 60)) $errors[] = 'Опыт должен быть числом (0–60).';

                    if (!$errors) {
                        $upT = $pdo->prepare("
                            UPDATE tutor_profiles
                            SET subject = ?,
                                headline = ?,
                                bio = ?,
                                city = ?,
                                price_per_hour = ?,
                                experience_years = ?,
                                education = ?,
                                lessons_format = ?,
                                updated_at = NOW()
                            WHERE user_id = ?
                        ");
                        $upT->execute([
                            $subject,
                            $headline,
                            $bio,
                            $city,
                            (float)$price_per_hour,
                            (int)$experience_years,
                            ($education !== '' ? $education : null),
                            $lessons_format,
                            (int)$fresh['id']
                        ]);
                    }
                }

                if ($errors) {
                    $pdo->rollBack();
                } else {
                    $pdo->commit();
                    set_flash('success', 'Профиль сохранён.');
                    redirect('profile.php');
                }
            } catch (Throwable $e) {
                $pdo->rollBack();
                $errors[] = 'Не удалось сохранить изменения. Попробуйте ещё раз.';
            }
        }
    }

    // 2) Смена email (с подтверждением паролем)
    if ($action === 'change_email') {
        $newEmail = post_param('new_email');
        $currentPassword = (string)($_POST['current_password'] ?? '');

        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'Введите корректный новый email.';
        if ($currentPassword === '') $errors[] = 'Введите текущий пароль.';

        if (!$errors && !password_verify($currentPassword, (string)$fresh['password_hash'])) {
            $errors[] = 'Текущий пароль неверный.';
        }

        if (!$errors) {
            $exists = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1");
            $exists->execute([$newEmail, (int)$fresh['id']]);
            if ($exists->fetch()) {
                $errors[] = 'Этот email уже занят.';
            }
        }

        if (!$errors) {
            $upd = $pdo->prepare("UPDATE users SET email = ? WHERE id = ?");
            $upd->execute([$newEmail, (int)$fresh['id']]);
            set_flash('success', 'Email обновлён.');
            redirect('profile.php');
        }
    }

    // 3) Смена пароля
    if ($action === 'change_password') {
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $newPassword2 = (string)($_POST['new_password2'] ?? '');

        if ($currentPassword === '') $errors[] = 'Введите текущий пароль.';
        if (strlen($newPassword) < 6) $errors[] = 'Новый пароль должен быть минимум 6 символов.';
        if ($newPassword !== $newPassword2) $errors[] = 'Новые пароли не совпадают.';

        if (!$errors && !password_verify($currentPassword, (string)$fresh['password_hash'])) {
            $errors[] = 'Текущий пароль неверный.';
        }

        if (!$errors) {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $upd = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $upd->execute([$hash, (int)$fresh['id']]);

            set_flash('success', 'Пароль обновлён.');
            redirect('profile.php');
        }
    }
}

// перечитать после POST/редиректов
$user = current_user($pdo);

if ($isTutor) {
    $stmt = $pdo->prepare("SELECT * FROM tutor_profiles WHERE user_id = ? LIMIT 1");
    $stmt->execute([(int)$user['id']]);
    $tutorProfile = $stmt->fetch();
    $ratingSummary = get_tutor_rating_summary($pdo, (int)$user['id']);
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="container">
    <div class="grid" style="grid-template-columns: 1fr; gap: 18px;">

      <div class="card padded no-hover">
        <div class="flex align-center justify-between" style="flex-wrap: wrap;">
          <div class="flex align-center" style="gap: 14px;">
            <div class="detail-photo" style="width:72px;height:72px;border-radius:22px;">
              <img id="avatarPreview"
                   src="<?= e($user['avatar_url'] ?: ('https://ui-avatars.com/api/?name=' . rawurlencode($user['full_name']) . '&background=4361EE&color=fff&size=256')) ?>"
                   alt="<?= e($user['full_name']) ?>">
            </div>
            <div>
              <h1 style="margin:0; font-size: 1.55rem; letter-spacing:-0.2px;"><?= e($user['full_name']) ?></h1>
              <div class="tutor-meta" style="margin-top: 8px;">
                <span class="badge badge-primary"><i class="fa-solid fa-user-tag"></i> <?= $isTutor ? 'Репетитор' : 'Ученик' ?></span>
                <span class="badge"><i class="fa-solid fa-at"></i> <?= e($user['email']) ?></span>

                <?php if ($isTutor): ?>
                  <span class="badge">
                    <i class="fa-solid fa-star"></i>
                    <?= render_stars((float)$ratingSummary['avg']) ?>
                    <span class="tiny" style="margin-left:6px;">
                      <?= e(number_format((float)$ratingSummary['avg'], 1, ',', ' ')) ?> · <?= (int)$ratingSummary['count'] ?> отзывов
                    </span>
                  </span>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <div class="flex" style="flex-wrap:wrap;">
            <?php if ($isTutor): ?>
              <a class="btn btn-outline btn-sm" href="<?= $base ?>/availability.php"><i class="fa-regular fa-clock"></i> Расписание</a>
              <a class="btn btn-primary btn-sm" href="<?= $base ?>/tutor_detail.php?id=<?= (int)$user['id'] ?>"><i class="fa-solid fa-eye"></i> Публичная страница</a>
            <?php else: ?>
              <a class="btn btn-outline btn-sm" href="<?= $base ?>/favorites.php"><i class="fa-regular fa-heart"></i> Избранное</a>
              <a class="btn btn-primary btn-sm" href="<?= $base ?>/tutors.php"><i class="fa-solid fa-magnifying-glass"></i> Найти репетитора</a>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <?php if ($errors): ?>
        <div class="flash error">
          <div>
            <p class="flash-title">Ошибка</p>
            <p class="flash-text" style="margin-top:6px;"><?= e(implode(' ', $errors)) ?></p>
          </div>
        </div>
      <?php endif; ?>

      <!-- Профиль -->
      <div class="card padded no-hover">
        <div class="flex align-center justify-between" style="flex-wrap:wrap;">
          <div>
            <h2 style="margin:0; font-size:1.25rem; letter-spacing:-0.2px;">Профиль</h2>
            <div class="tiny" style="margin-top:6px;">Имя и аватар отображаются на платформе.</div>
          </div>
          <span class="badge badge-primary"><i class="fa-solid fa-user-pen"></i> Настройки</span>
        </div>

        <div style="height: 14px;"></div>

        <form class="form" method="post" action="" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_profile">

          <div class="form-row">
            <div>
              <label class="label" for="full_name">Имя и фамилия</label>
              <input class="input" id="full_name" name="full_name" type="text" value="<?= e($user['full_name']) ?>" required>
            </div>

            <div>
              <label class="label" for="avatar_url">Аватар (URL, необязательно)</label>
              <input class="input" id="avatar_url" name="avatar_url" type="url" placeholder="https://..."
                     value="<?= e((string)($user['avatar_url'] ?? '')) ?>">
              <div class="help">Если выберете файл ниже — он будет в приоритете.</div>
            </div>
          </div>

          <div>
            <label class="label" for="avatar_file">Загрузить аватар (JPG/PNG/WEBP до 2MB)</label>
            <input class="input" id="avatar_file" name="avatar_file" type="file" accept="image/jpeg,image/png,image/webp">
          </div>

          <?php if ($isTutor): ?>
            <hr class="soft">

            <div class="form-row">
              <div>
                <label class="label" for="subject">Предмет</label>
                <input class="input" id="subject" name="subject" type="text" value="<?= e((string)$tutorProfile['subject']) ?>" required>
              </div>
              <div>
                <label class="label" for="city">Город</label>
                <input class="input" id="city" name="city" type="text" value="<?= e((string)$tutorProfile['city']) ?>" required>
              </div>
            </div>

            <div class="form-row">
              <div>
                <label class="label" for="price_per_hour">Цена за час (₽)</label>
                <input class="input" id="price_per_hour" name="price_per_hour" type="number" min="0" step="50"
                       value="<?= e((string)$tutorProfile['price_per_hour']) ?>">
              </div>
              <div>
                <label class="label" for="experience_years">Опыт (лет)</label>
                <input class="input" id="experience_years" name="experience_years" type="number" min="0" max="60"
                       value="<?= e((string)$tutorProfile['experience_years']) ?>">
              </div>
            </div>

            <div>
              <label class="label" for="headline">Короткий заголовок</label>
              <input class="input" id="headline" name="headline" type="text" value="<?= e((string)$tutorProfile['headline']) ?>" required>
            </div>

            <div>
              <label class="label" for="bio">О себе</label>
              <textarea class="textarea" id="bio" name="bio" required><?= e((string)$tutorProfile['bio']) ?></textarea>
            </div>

            <div class="form-row">
              <div>
                <label class="label" for="education">Образование</label>
                <input class="input" id="education" name="education" type="text" value="<?= e((string)($tutorProfile['education'] ?? '')) ?>">
              </div>
              <div>
                <label class="label" for="lessons_format">Формат занятий</label>
                <?php $fmt = (string)$tutorProfile['lessons_format']; ?>
                <select class="select" id="lessons_format" name="lessons_format" required>
                  <option value="online"  <?= $fmt === 'online' ? 'selected' : '' ?>>Онлайн</option>
                  <option value="offline" <?= $fmt === 'offline' ? 'selected' : '' ?>>Офлайн</option>
                  <option value="mixed"   <?= $fmt === 'mixed' ? 'selected' : '' ?>>Смешанный</option>
                </select>
              </div>
            </div>
          <?php endif; ?>

          <div class="form-actions">
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Сохранить</button>
          </div>
        </form>
      </div>

      <!-- Безопасность -->
      <div class="card padded no-hover">
        <div class="flex align-center justify-between" style="flex-wrap:wrap;">
          <div>
            <h2 style="margin:0; font-size:1.25rem; letter-spacing:-0.2px;">Безопасность</h2>
            <div class="tiny" style="margin-top:6px;">Смена email и пароля с подтверждением.</div>
          </div>
          <span class="badge badge-primary"><i class="fa-solid fa-lock"></i> Аккаунт</span>
        </div>

        <div style="height: 14px;"></div>

        <div class="grid grid-2">
          <div class="card soft padded no-hover" style="border-radius:18px;">
            <div style="font-weight:900;">Сменить email</div>
            <div style="height: 10px;"></div>

            <form class="form" method="post" action="">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="change_email">

              <div>
                <label class="label" for="new_email">Новый email</label>
                <input class="input" id="new_email" name="new_email" type="email" placeholder="new@example.com" required>
              </div>

              <div>
                <label class="label" for="current_password_email">Текущий пароль</label>
                <input class="input" id="current_password_email" name="current_password" type="password" required>
              </div>

              <div class="form-actions" style="justify-content:flex-end;">
                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-envelope"></i> Обновить email</button>
              </div>
            </form>
          </div>

          <div class="card soft padded no-hover" style="border-radius:18px;">
            <div style="font-weight:900;">Сменить пароль</div>
            <div style="height: 10px;"></div>

            <form class="form" method="post" action="">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="change_password">

              <div>
                <label class="label" for="current_password_pass">Текущий пароль</label>
                <input class="input" id="current_password_pass" name="current_password" type="password" required>
              </div>

              <div class="form-row">
                <div>
                  <label class="label" for="new_password">Новый пароль</label>
                  <input class="input" id="new_password" name="new_password" type="password" required>
                </div>
                <div>
                  <label class="label" for="new_password2">Повторите</label>
                  <input class="input" id="new_password2" name="new_password2" type="password" required>
                </div>
              </div>

              <div class="form-actions" style="justify-content:flex-end;">
                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-key"></i> Обновить пароль</button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <?php if ($isStudent): ?>
        <!-- Избранное -->
        <div class="card padded no-hover">
          <div class="flex align-center justify-between" style="flex-wrap:wrap;">
            <div>
              <h2 style="margin:0; font-size:1.25rem; letter-spacing:-0.2px;">Избранное</h2>
              <div class="tiny" style="margin-top:6px;">Быстрый доступ к сохранённым репетиторам</div>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= $base ?>/favorites.php"><i class="fa-regular fa-heart"></i> Открыть</a>
          </div>

          <div style="height:12px;"></div>

          <?php if (!$studentFavorites): ?>
            <div class="card soft padded no-hover" style="border-radius:18px;">
              <div class="tiny">Пока пусто — добавляйте репетиторов из каталога.</div>
            </div>
          <?php else: ?>
            <div class="grid grid-3">
              <?php foreach ($studentFavorites as $t): ?>
                <a class="card tutor-card padded" href="<?= $base ?>/tutor_detail.php?id=<?= (int)$t['id'] ?>">
                  <div class="tutor-top">
                    <div class="tutor-photo">
                      <img src="<?= e($t['avatar_url'] ?: '') ?>" alt="<?= e($t['full_name']) ?>"
                           onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode((string)$t['full_name']) ?>&background=4361EE&color=fff&size=256';">
                    </div>
                    <div style="min-width:0;">
                      <p class="tutor-name" style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= e($t['full_name']) ?></p>
                      <div class="tutor-meta">
                        <span class="badge badge-primary" style="padding:7px 10px;"><i class="fa-solid fa-book"></i> <?= e($t['subject']) ?></span>
                        <span class="badge" style="padding:7px 10px;"><i class="fa-solid fa-location-dot"></i> <?= e($t['city']) ?></span>
                      </div>
                    </div>
                  </div>
                  <p class="tutor-bio" style="margin-top:10px; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden;">
                    <?= e($t['headline']) ?>
                  </p>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

    </div>
  </div>
</section>

<script>
  // 1) preview from url
  (function () {
    const urlInput = document.getElementById('avatar_url');
    const fileInput = document.getElementById('avatar_file');
    const img = document.getElementById('avatarPreview');
    if (!img) return;

    if (urlInput) {
      let t = null;
      urlInput.addEventListener('input', function () {
        clearTimeout(t);
        t = setTimeout(() => {
          const val = urlInput.value.trim();
          if (!val) return;
          img.src = val;
        }, 220);
      });
    }

    // 2) preview from file
    if (fileInput) {
      fileInput.addEventListener('change', function () {
        const f = fileInput.files && fileInput.files[0];
        if (!f) return;
        const url = URL.createObjectURL(f);
        img.src = url;
      });
    }

    img.addEventListener('error', function () {
      // fallback
      img.src = "https://ui-avatars.com/api/?name=" + encodeURIComponent(<?= json_encode((string)$user['full_name'], JSON_UNESCAPED_UNICODE) ?>) + "&background=4361EE&color=fff&size=256";
    });
  })();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>