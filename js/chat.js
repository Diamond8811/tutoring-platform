// /js/chat.js — нативный AJAX чат: отправка + polling новых сообщений

(function () {
  const root = document.querySelector('[data-chat-root]');
  if (!root) return;

  const myId = Number(root.dataset.myId);
  const withId = Number(root.dataset.withId);

  const list = document.getElementById('chatMessages');
  const scrollBox = document.getElementById('chatScroll');
  const form = document.getElementById('chatForm');
  const textarea = document.getElementById('chatBody');
  const csrfInput = document.querySelector('#chatForm input[name="csrf_token"]');
  const sendBtn = document.getElementById('chatSendBtn');

  if (!myId || !withId || !list || !scrollBox || !form || !textarea || !csrfInput) return;

  let lastId = Number(root.dataset.lastId || 0);
  let polling = true;

  function escapeHtml(str) {
    return String(str)
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }

  function isNearBottom() {
    return (scrollBox.scrollHeight - (scrollBox.scrollTop + scrollBox.clientHeight)) < 120;
  }

  function appendMessage(m) {
    const isMe = Number(m.sender_id) === myId;

    const div = document.createElement('div');
    div.className = 'bubble' + (isMe ? ' me' : '');
    div.dataset.msgId = String(m.id);

    const body = escapeHtml(m.body).replace(/\n/g, '<br>');
    const time = escapeHtml(m.time_label || '');

    div.innerHTML = `${body}<span class="time">${time}${isMe ? ' · доставлено' : ''}</span>`;
    list.appendChild(div);

    lastId = Math.max(lastId, Number(m.id));
  }

  async function poll() {
    if (!polling) return;

    try {
      const url = `${root.dataset.pollUrl}?with=${encodeURIComponent(withId)}&after_id=${encodeURIComponent(lastId)}`;
      const res = await fetch(url, { credentials: 'same-origin' });
      const data = await res.json();

      if (data && data.ok && Array.isArray(data.messages) && data.messages.length) {
        const near = isNearBottom();
        data.messages.forEach(appendMessage);
        if (near) {
          scrollBox.scrollTop = scrollBox.scrollHeight;
        }
      }
    } catch (e) {
      // тихо игнорируем (например, если сервер перезапускается)
    } finally {
      setTimeout(poll, 3500);
    }
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();

    const body = textarea.value.trim();
    if (!body) return;

    sendBtn && (sendBtn.disabled = true);

    try {
      const fd = new FormData();
      fd.append('csrf_token', csrfInput.value);
      fd.append('with', String(withId));
      fd.append('body', body);

      const res = await fetch(root.dataset.sendUrl, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
      });

      const data = await res.json();
      if (!data || !data.ok) {
        alert((data && data.error) ? data.error : 'Не удалось отправить сообщение');
        return;
      }

      const near = true;
      appendMessage(data.message);

      textarea.value = '';
      textarea.focus();

      if (near) scrollBox.scrollTop = scrollBox.scrollHeight;
    } catch (err) {
      alert('Не удалось отправить сообщение. Попробуйте ещё раз.');
    } finally {
      sendBtn && (sendBtn.disabled = false);
    }
  });

  // автоскролл при входе
  scrollBox.scrollTop = scrollBox.scrollHeight;

  // запуск polling
  poll();
})();