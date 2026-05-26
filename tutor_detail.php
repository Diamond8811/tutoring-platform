<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

$base = defined('BASE_PATH') ? BASE_PATH : '';

$tutorId = (int)get_param('id', '0');
if ($tutorId <= 0) {
    set_flash('error', 'Некорректный идентификатор репетитора.');
    redirect('tutors.php');
}

$me = current_user($pdo);
$myId = $me ? (int)$me['id'] : 0;
$isStudent = $me && ($me['role'] === 'student');

// Репетитор + профиль
$stmt = $pdo->prepare("
  SELECT
    u.id,
    u.full_name,
    u.avatar_url,
    tp.subject,
    tp.headline,
    tp.bio,
    tp.city,
    tp.price_per_hour,
    tp.experience_years,
    tp.education,
    tp.lessons_format
  FROM users u
  INNER JOIN tutor_profiles tp ON tp.user_id = u.id
  WHERE u.id = ? AND u.role = 'tutor'
  LIMIT 1
");
$stmt->execute([$tutorId]);
$tutor = $stmt->fetch();

if (!$tutor) {
    set_flash('warning', 'Репетитор не найден.');
    redirect('tutors.php');
}

$pageTitle = $tutor['full_name'] . ' — ' . $tutor['subject'];

$ratingSummary = get_tutor_rating_summary($pdo, $tutorId);

// Отзывы
$reviewsStmt = $pdo->prepare("
  SELECT
    r.id, r.rating, r.review_text, r.created_at,
    s.full_name AS student_name,
    s.avatar_url AS student_avatar
  FROM reviews r
  INNER JOIN users s ON s.id = r.student_id
  WHERE r.tutor_id = ?
  ORDER BY r.created_at DESC
");
$reviewsStmt->execute([$tutorId]);
$reviews = $reviewsStmt->fetchAll();

function format_format_label($fmt)
{
  if ($fmt === 'online') return 'Онлайн';
  if ($fmt === 'offline') return 'Офлайн';
  return 'Смешанный';
}

// Избранное
$isFav = false;
if ($isStudent) {
    $favStmt = $pdo->prepare("SELECT 1 FROM favorites WHERE student_id = ? AND tutor_id = ? LIMIT 1");
    $favStmt->execute([$myId, $tutorId]);
    $isFav = (bool)$favStmt->fetch();
}

// Расписание
$availability = get_tutor_availability($pdo, $tutorId);
$hasAvailability = !empty($availability);

// Можно ли оставить отзыв
$canReview = false;
if ($isStudent && $me && $myId !== $tutorId) {
    $canReview = can_student_review_tutor($pdo, $myId, $tutorId);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = post_param('action');

    // toggle_favorite
    if ($action === 'toggle_favorite') {
        if (!$me) {
            set_flash('warning', 'Войдите, чтобы добавлять в избранное.');
            redirect('login.php');
        }
        if (!$isStudent) {
            set_flash('warning', 'Избранное доступно только ученикам.');
            redirect('tutor_detail.php?id=' . $tutorId);
        }
        if ($myId === $tutorId) {
            set_flash('warning', 'Нельзя добавлять себя в избранное.');
            redirect('tutor_detail.php?id=' . $tutorId);
        }

        $exists = $pdo->prepare("SELECT 1 FROM favorites WHERE student_id = ? AND tutor_id = ? LIMIT 1");
        $exists->execute([$myId, $tutorId]);

        if ($exists->fetch()) {
            $del = $pdo->prepare("DELETE FROM favorites WHERE student_id = ? AND tutor_id = ?");
            $del->execute([$myId, $tutorId]);
            set_flash('info', 'Удалено из избранного.');
        } else {
            $ins = $pdo->prepare("INSERT INTO favorites (student_id, tutor_id) VALUES (?, ?)");
            $ins->execute([$myId, $tutorId]);
            set_flash('success', 'Добавлено в избранное.');
        }
        redirect('tutor_detail.php?id=' . $tutorId);
    }

    // add_review (только после approved/completed)
    if ($action === 'add_review') {
        if (!$me) {
            set_flash('warning', 'Чтобы оставить отзыв, нужно войти.');
            redirect('login.php');
        }
        if (!is_student($me)) $errors[] = 'Отзывы могут оставлять только ученики.';
        if ($myId === $tutorId) $errors[] = 'Нельзя оставлять отзыв самому себе.';

        if (!$errors && !can_student_review_tutor($pdo, $myId, $tutorId)) {
            $errors[] = 'Оставить отзыв можно после подтверждения занятия (статус заявки: «Подтверждена» или «Завершена»).';
        }

        $rating = normalize_rating($_POST['rating'] ?? 5);
        $review_text = post_param('review_text');

        if (mb_strlen($review_text) < 10) $errors[] = 'Текст отзыва должен быть минимум 10 символов.';

        if (!$errors) {
            $exists = $pdo->prepare("SELECT id FROM reviews WHERE tutor_id = ? AND student_id = ? LIMIT 1");
            $exists->execute([$tutorId, $myId]);

            if ($exists->fetch()) {
                $errors[] = 'Вы уже оставляли отзыв этому репетитору.';
            } else {
                $ins = $pdo->prepare("
                  INSERT INTO reviews (tutor_id, student_id, rating, review_text)
                  VALUES (?, ?, ?, ?)
                ");
                $ins->execute([$tutorId, $myId, $rating, $review_text]);

                set_flash('success', 'Спасибо! Отзыв добавлен.');
                redirect('tutor_detail.php?id=' . $tutorId);
            }
        }
    }

    // booking (учитываем расписание + конфликт по approved)
    if ($action === 'booking') {
        if (!$me) {
            set_flash('warning', 'Чтобы отправить заявку, нужно войти.');
            redirect('login.php');
        }
        if (!is_student($me)) $errors[] = 'Отправлять заявки могут только ученики.';
        if ($myId === $tutorId) $errors[] = 'Нельзя отправить заявку самому себе.';

        $dtLocal = (string)($_POST['requested_datetime'] ?? '');
        $message = post_param('message');

        $dtLocal = str_replace('T', ' ', $dtLocal);
        $dt = DateTime::createFromFormat('Y-m-d H:i', $dtLocal);

        if (!$dt) {
            $errors[] = 'Выберите корректные дату и время.';
        } else {
            $requested = $dt->format('Y-m-d H:i:s');

            if ($dt <= new DateTime()) $errors[] = 'Дата занятия должна быть в будущем.';

            if (!$errors && tutor_has_availability($pdo, $tutorId)) {
                if (!is_within_tutor_availability($pdo, $tutorId, $dt)) {
                    $errors[] = 'Выбранное время не входит в расписание репетитора. Пожалуйста, выберите другой слот.';
                }
            }

            if (!$errors && tutor_has_time_conflict($pdo, $tutorId, $requested)) {
                $errors[] = 'На это время уже есть подтверждённое занятие. Выберите другое время.';
            }
        }

        if (mb_strlen($message) > 500) $errors[] = 'Комментарий слишком длинный (макс. 500 символов).';

        if (!$errors) {
            $pdo->beginTransaction();

            $ins = $pdo->prepare("
              INSERT INTO lesson_requests (tutor_id, student_id, requested_datetime, message, status, created_at)
              VALUES (?, ?, ?, ?, 'pending', NOW())
            ");
            $ins->execute([$tutorId, $myId, $requested, ($message !== '' ? $message : null)]);
            $requestId = (int)$pdo->lastInsertId();

            add_request_status_history($pdo, $requestId, null, 'pending', $myId, 'Создание заявки');

            $pdo->commit();

            set_flash('success', 'Заявка отправлена! Следите за статусом в разделе «Заявки».');
            redirect('dashboard.php');
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-top: 18px;">
  <div class="container">

    <?php if ($errors): ?>
      <div class="flash error" style="margin-bottom: 14px;">
        <div>
          <p class="flash-title">Проверьте данные</p>
          <p class="flash-text" style="margin-top:6px;"><?= e(implode(' ', $errors)) ?></p>
        </div>
      </div>
    <?php endif; ?>

    <div class="detail-head">
      <div class="grid" style="gap: 18px;">
        <div class="card padded no-hover">
          <div class="detail-title">
            <div class="detail-photo">
              <img
                src="<?= e($tutor['avatar_url'] ?: '') ?>"
                alt="<?= e($tutor['full_name']) ?>"
                onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode((string)$tutor['full_name']) ?>&background=4361EE&color=fff&size=256';"
              >
            </div>

            <div style="min-width:0;">
              <h1 style="margin:0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                <?= e($tutor['full_name']) ?>
              </h1>

              <div class="tutor-meta" style="margin-top: 10px;">
                <span class="badge badge-primary"><i class="fa-solid fa-book"></i> <?= e($tutor['subject']) ?></span>
                <span class="badge"><i class="fa-solid fa-location-dot"></i> <?= e($tutor['city']) ?></span>
                <span class="badge"><i class="fa-solid fa-video"></i> <?= e(format_format_label((string)$tutor['lessons_format'])) ?></span>
              </div>

              <div style="margin-top: 10px;">
                <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                  <?= $ratingSummary['count'] > 0 ? render_stars((float)$ratingSummary['avg']) : '<span class="tiny">Пока нет отзывов</span>' ?>
                  <span class="tiny">
                    <?= $ratingSummary['count'] > 0
                      ? e(number_format((float)$ratingSummary['avg'], 1, ',', ' ')) . ' · ' . (int)$ratingSummary['count'] . ' отзывов'
                      : '—'
                    ?>
                  </span>
                </div>
              </div>
            </div>
          </div>

          <hr class="soft">

          <div class="grid grid-2">
            <div class="card soft padded no-hover" style="border-radius:18px;">
              <div class="tiny">Цена</div>
              <div style="font-weight:900; margin-top:6px;"><?= e(number_format((float)$tutor['price_per_hour'], 0, ',', ' ')) ?> ₽/час</div>
            </div>
            <div class="card soft padded no-hover" style="border-radius:18px;">
              <div class="tiny">Опыт</div>
              <div style="font-weight:900; margin-top:6px;"><?= (int)$tutor['experience_years'] ?> лет</div>
            </div>
            <div class="card soft padded no-hover" style="border-radius:18px;">
              <div class="tiny">Заголовок</div>
              <div style="font-weight:800; margin-top:6px;"><?= e($tutor['headline']) ?></div>
            </div>
            <div class="card soft padded no-hover" style="border-radius:18px;">
              <div class="tiny">Образование</div>
              <div style="font-weight:800; margin-top:6px;"><?= e($tutor['education'] ?: 'Не указано') ?></div>
            </div>
          </div>

          <div style="height:14px;"></div>
          <h2 style="margin:0; font-size:1.2rem; letter-spacing:-0.2px;">О преподавателе</h2>
          <p class="muted" style="margin:10px 0 0; white-space:pre-line;"><?= e($tutor['bio']) ?></p>
        </div>

        <div class="card padded no-hover">
          <div class="flex align-center justify-between" style="flex-wrap: wrap;">
            <div>
              <h2 style="margin:0; font-size: 1.2rem; letter-spacing:-0.2px;">Отзывы</h2>
              <div class="tiny" style="margin-top: 6px;">Оставить отзыв можно после подтверждения занятия</div>
            </div>
            <span class="badge badge-primary">
              <i class="fa-solid fa-star"></i> <?= e(number_format((float)$ratingSummary['avg'], 1, ',', ' ')) ?>
            </span>
          </div>

          <div style="height: 14px;"></div>

          <?php if (!$reviews): ?>
            <div class="card soft padded no-hover" style="border-radius: 18px;">
              <div class="tiny">Пока нет отзывов.</div>
            </div>
          <?php else: ?>
            <div class="grid" style="gap: 12px;">
              <?php foreach ($reviews as $r): ?>
                <div class="review-item">
                  <div class="review-top">
                    <div class="flex align-center" style="gap: 10px;">
                      <div class="avatar" style="width: 36px; height: 36px; border-radius: 14px;">
                        <img
                          src="<?= e($r['student_avatar'] ?: '') ?>"
                          alt="<?= e($r['student_name']) ?>"
                          onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode((string)$r['student_name']) ?>&background=E9EEF8&color=1F2A44&size=256';"
                        >
                      </div>
                      <div>
                        <p class="review-author"><?= e($r['student_name']) ?></p>
                        <div class="tiny"><?= e(date('d.m.Y H:i', strtotime((string)$r['created_at']))) ?></div>
                      </div>
                    </div>
                    <div style="font-weight:800;"><?= render_stars((float)$r['rating']) ?></div>
                  </div>
                  <p class="review-text"><?= e($r['review_text']) ?></p>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <div style="height: 16px;"></div>

          <div class="card soft padded no-hover" style="border-radius: 18px;">
            <div style="font-weight: 900; letter-spacing:-0.2px;">Оставить отзыв</div>
            <div class="tiny" style="margin-top: 6px;">
              <?php if (!$me): ?>
                Войдите в аккаунт ученика.
              <?php elseif (!$isStudent): ?>
                Отзывы доступны только ученикам.
              <?php elseif ($myId === $tutorId): ?>
                Нельзя оставить отзыв себе.
              <?php elseif (!$canReview): ?>
                Отзыв доступен после подтверждённой/завершённой заявки.
              <?php else: ?>
                Оцените занятие и напишите отзыв.
              <?php endif; ?>
            </div>

            <div style="height: 12px;"></div>

            <?php if ($me && $isStudent && $myId !== $tutorId && $canReview): ?>
              <form class="form" method="post" action="">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_review">

                <div>
                  <label class="label">Оценка</label>
                  <div class="flex align-center" style="gap: 10px; flex-wrap: wrap;">
                    <div id="ratingStars" class="stars" style="font-size: 1.2rem;">
                      <i data-val="1" class="fa-regular fa-star" role="button" tabindex="0" aria-label="1"></i>
                      <i data-val="2" class="fa-regular fa-star" role="button" tabindex="0" aria-label="2"></i>
                      <i data-val="3" class="fa-regular fa-star" role="button" tabindex="0" aria-label="3"></i>
                      <i data-val="4" class="fa-regular fa-star" role="button" tabindex="0" aria-label="4"></i>
                      <i data-val="5" class="fa-regular fa-star" role="button" tabindex="0" aria-label="5"></i>
                    </div>
                    <input type="hidden" name="rating" id="ratingInput" value="5">
                    <span class="tiny" id="ratingLabel">5/5</span>
                  </div>
                </div>

                <div>
                  <label class="label" for="review_text">Текст отзыва</label>
                  <textarea class="textarea" id="review_text" name="review_text" required></textarea>
                </div>

                <div class="form-actions">
                  <button class="btn btn-primary" type="submit"><i class="fa-solid fa-paper-plane"></i> Отправить</button>
                </div>
              </form>
            <?php else: ?>
              <?php if (!$me): ?>
                <a class="btn btn-primary" href="<?= $base ?>/login.php"><i class="fa-solid fa-right-to-bracket"></i> Войти</a>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <aside class="detail-aside">
        <div class="card padded no-hover">
          <div class="flex align-center justify-between" style="flex-wrap: wrap;">
            <div>
              <div style="font-weight: 900; letter-spacing:-0.2px;">Записаться на занятие</div>
              <div class="tiny" style="margin-top: 6px;">
                <?= $hasAvailability ? 'Выберите один из ближайших слотов или задайте время вручную.' : 'Репетитор ещё не указал расписание — выберите удобное время.' ?>
              </div>
            </div>
            <span class="badge badge-primary"><i class="fa-solid fa-calendar-check"></i> Заявка</span>
          </div>

          <?php if ($hasAvailability): ?>
            <div class="slots-wrap" id="nearestSlots" aria-label="Ближайшие слоты">
              <div class="slots-empty" id="nearestSlotsLoading">Загружаем ближайшие слоты…</div>
            </div>
          <?php endif; ?>

          <div style="height: 12px;"></div>

          <?php if (!$me): ?>
            <a class="btn btn-primary btn-block" href="<?= $base ?>/login.php">
              <i class="fa-solid fa-right-to-bracket"></i> Войти для записи
            </a>
          <?php elseif (!$isStudent): ?>
            <div class="card soft padded no-hover" style="border-radius: 18px;">
              <div class="tiny">Запись доступна только ученикам.</div>
            </div>
          <?php elseif ($myId === $tutorId): ?>
            <div class="card soft padded no-hover" style="border-radius: 18px;">
              <div class="tiny">Нельзя записаться к себе.</div>
            </div>
          <?php else: ?>
            <form class="form" method="post" action="">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="booking">

              <div>
                <label class="label" for="requested_datetime">Дата и время</label>
                <input class="input" id="requested_datetime" name="requested_datetime" type="datetime-local" required>
                <div class="help">Можно выбрать слот выше — поле заполнится автоматически.</div>
              </div>

              <div>
                <label class="label" for="message">Комментарий</label>
                <textarea class="textarea" id="message" name="message" placeholder="Цель, уровень, пожелания (необязательно)"></textarea>
              </div>

              <button class="btn btn-primary btn-block" type="submit">
                <i class="fa-solid fa-paper-plane"></i> Отправить заявку
              </button>
            </form>

            <div style="height: 12px;"></div>

            <a class="btn btn-outline btn-block" href="<?= $base ?>/messages.php?with=<?= (int)$tutorId ?>">
              <i class="fa-regular fa-comments"></i> Написать сообщение
            </a>

            <div style="height: 12px;"></div>

            <form method="post" action="">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle_favorite">
              <button type="submit" class="btn btn-outline btn-block">
                <i class="<?= $isFav ? 'fa-solid' : 'fa-regular' ?> fa-heart"></i>
                <?= $isFav ? 'В избранном' : 'В избранное' ?>
              </button>
            </form>
          <?php endif; ?>

          <hr class="soft">
          <a class="btn btn-outline btn-block" href="<?= $base ?>/tutors.php">
            <i class="fa-solid fa-arrow-left"></i> Назад в каталог
          </a>
        </div>
      </aside>
    </div>
  </div>
</section>

<script>
  // Рейтинг
  (function () {
    const wrap = document.getElementById('ratingStars');
    const input = document.getElementById('ratingInput');
    const label = document.getElementById('ratingLabel');
    if (!wrap || !input || !label) return;

    const stars = Array.prototype.slice.call(wrap.querySelectorAll('i[data-val]'));
    function paint(val) {
      stars.forEach(s => {
        const n = Number(s.dataset.val);
        s.classList.remove('fa-solid', 'fa-regular');
        s.classList.add(n <= val ? 'fa-solid' : 'fa-regular');
      });
      input.value = String(val);
      label.textContent = val + '/5';
    }
    wrap.addEventListener('click', (e) => {
      const el = e.target.closest('i[data-val]');
      if (!el) return;
      paint(Number(el.dataset.val));
    });
    paint(5);
  })();

  // Ближайшие слоты (API -> кнопки -> заполняем datetime-local)
  (function () {
    const nearestWrap = document.getElementById('nearestSlots');
    const loading = document.getElementById('nearestSlotsLoading');
    const dt = document.getElementById('requested_datetime');
    if (!nearestWrap || !dt) return;

    const apiUrl = <?= json_encode($base . '/api/tutor_slots.php?tutor_id=' . (int)$tutorId . '&days=14&duration=60&step=60&max=30') ?>;

    function escapeHtml(s) {
      return String(s).replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;').replaceAll("'","&#039;");
    }

    fetch(apiUrl, { credentials: 'same-origin' })
      .then(r => r.json())
      .then(data => {
        if (!data || !data.ok) throw new Error('API error');
        if (!Array.isArray(data.slots) || data.slots.length === 0) {
          if (loading) loading.textContent = 'Нет доступных слотов на ближайшие дни.';
          return;
        }

        nearestWrap.innerHTML = '';
        data.slots.forEach(day => {
          const box = document.createElement('div');
          box.className = 'slot-day';

          const title = document.createElement('div');
          title.className = 'slot-day-title';
          title.innerHTML = `
            <div class="date">${escapeHtml(day.weekday_label)} · ${escapeHtml(day.date)}</div>
            <div class="sub">выберите время</div>
          `;
          box.appendChild(title);

          const grid = document.createElement('div');
          grid.className = 'slot-grid';

          (day.items || []).forEach(item => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'slot-pill';
            btn.innerHTML = `<i class="fa-regular fa-clock"></i>${escapeHtml(item.label)}`;
            btn.addEventListener('click', () => {
              dt.value = item.value;
              dt.focus();
              // лёгкий визуальный сигнал
              dt.style.boxShadow = 'var(--ring), 0 16px 40px rgba(15, 23, 42, 0.10)';
              setTimeout(() => dt.style.boxShadow = '', 450);
            });
            grid.appendChild(btn);
          });

          box.appendChild(grid);
          nearestWrap.appendChild(box);
        });
      })
      .catch(() => {
        if (loading) loading.textContent = 'Не удалось загрузить слоты. Попробуйте обновить страницу.';
      });
  })();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>