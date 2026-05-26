<?php
$base = defined('BASE_PATH') ? BASE_PATH : '';
?>
  </main>

  <footer class="site-footer">
    <div class="container">
      <div class="footer-grid">
        <div>
          <div class="brand" style="gap: 10px;">
            <span class="brand-mark" aria-hidden="true" style="width:34px;height:34px;border-radius:14px;"></span>
            <div>
              <div style="font-weight: 800; letter-spacing: -0.2px;">EduTutor</div>
              <div class="footer-note">Подбор репетиторов для учебы, экзаменов и навыков</div>
            </div>
          </div>

          <hr class="soft">

          <div class="tiny">
            Выбирайте преподавателя по рейтингу и отзывам, отправляйте заявки на занятия и общайтесь в чате.
          </div>

          <div style="height: 12px;"></div>

          <div class="flex" style="flex-wrap:wrap;">
            <a class="nav-link" href="<?= $base ?>/about.php" style="display:inline-flex; padding:6px 10px;">О сервисе</a>
            <a class="nav-link" href="<?= $base ?>/contacts.php" style="display:inline-flex; padding:6px 10px;">Контакты</a>
            <a class="nav-link" href="<?= $base ?>/privacy.php" style="display:inline-flex; padding:6px 10px;">Политика</a>
            <a class="nav-link" href="<?= $base ?>/terms.php" style="display:inline-flex; padding:6px 10px;">Условия</a>
          </div>
        </div>

        <div style="text-align:right;">
          <div class="badge badge-primary">
            <i class="fa-solid fa-lock"></i>
            Безопасный вход и защита данных
          </div>

          <div style="height:10px;"></div>

          <div class="tiny">
            Поддержка: <a href="mailto:support@edututor.ru">support@edututor.ru</a><br>
            © <?= date('Y') ?> EduTutor. Все права защищены.
          </div>
        </div>
      </div>
    </div>
  </footer>

  <script>
    document.addEventListener('click', function (e) {
      const a = e.target.closest('a.btn');
      if (!a) return;
      a.style.transform = 'translateY(-1px)';
      setTimeout(() => { a.style.transform = ''; }, 160);
    });
  </script>
</body>
</html>