(() => {
  'use strict';

  const $ = (id) => document.getElementById(id);
  const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (char) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[char]);

  function safeHttpsUrl(value) {
    try {
      const url = new URL(String(value || ''), location.href);
      return url.protocol === 'https:' && url.hostname && !url.username && !url.password ? url : null;
    } catch (_) {
      return null;
    }
  }

  function safeApkUrl(value) {
    const url = safeHttpsUrl(value);
    return url && /\.apk$/i.test(url.pathname) ? url.href : '';
  }

  function formatDate(value) {
    let timestamp = Number(value || 0);
    if (timestamp > 0 && timestamp < 100000000000) timestamp *= 1000;
    if (!timestamp || !Number.isFinite(timestamp)) return '';
    const date = new Date(timestamp);
    if (Number.isNaN(date.getTime())) return '';
    return new Intl.DateTimeFormat('id-ID', {
      day: '2-digit', month: 'short', year: 'numeric'
    }).format(date);
  }

  function inlineMarkdown(value) {
    return escapeHtml(value)
      .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
      .replace(/\*(.+?)\*/g, '<em>$1</em>')
      .replace(/`([^`]+)`/g, '<code>$1</code>');
  }

  function renderChangelog(markdown, versionName, updatedAt) {
    const sections = [];
    let current = null;
    const startSection = (title) => { current = { title, nodes: [] }; };
    const ensureSection = () => {
      if (!current) startSection(versionName ? `v${versionName}` : 'Catatan rilis');
    };
    const flush = () => {
      if (current) sections.push(current);
      current = null;
    };

    String(markdown || '').replace(/\r/g, '').split('\n').forEach((raw) => {
      const line = raw.trim();
      if (!line) return;
      const heading = /^(#{1,3})\s+(.+)$/.exec(line);
      if (heading) {
        flush();
        startSection(heading[2]);
        return;
      }
      const bullet = /^(?:[-*]|\d+\.)\s+(.+)$/.exec(line);
      ensureSection();
      current.nodes.push(bullet
        ? { type: 'li', text: bullet[1] }
        : { type: 'p', text: line });
    });
    flush();

    if (!sections.length) {
      sections.push({
        title: versionName ? `v${versionName}` : 'Catatan rilis',
        nodes: [{ type: 'p', text: 'Belum ada catatan rilis yang diterbitkan.' }]
      });
    }

    const date = formatDate(updatedAt);
    return sections.map((section, index) => {
      const content = [];
      let list = [];
      const closeList = () => {
        if (list.length) content.push(`<ul>${list.map((item) => `<li>${inlineMarkdown(item)}</li>`).join('')}</ul>`);
        list = [];
      };
      section.nodes.forEach((node) => {
        if (node.type === 'li') list.push(node.text);
        else {
          closeList();
          content.push(`<p>${inlineMarkdown(node.text)}</p>`);
        }
      });
      closeList();
      const small = index === 0 && date ? `<small>${escapeHtml(date)}</small>` : '';
      return `<article class="rel rv in"><h3>${escapeHtml(section.title)}${small}</h3>${content.join('')}</article>`;
    }).join('');
  }

  function guardDisabledLink(link) {
    if (link.dataset.disabledGuard === '1') return;
    link.dataset.disabledGuard = '1';
    link.addEventListener('click', (event) => {
      if (link.getAttribute('aria-disabled') === 'true') {
        event.preventDefault();
        event.stopImmediatePropagation();
      }
    });
  }

  function setDownloadLink(id, url, metaId, versionName) {
    const link = $(id);
    if (!link) return;
    guardDisabledLink(link);
    const safeUrl = safeApkUrl(url);
    if (!safeUrl) {
      const bitness = id === 'dl32' ? '32-bit' : '64-bit';
      link.href = '#download';
      link.setAttribute('aria-disabled', 'true');
      link.tabIndex = -1;
      if ($(metaId)) $(metaId).textContent = `Link APK ${bitness} belum valid atau file .apk belum tersedia. Atur URL langsung ke file .apk di panel admin.`;
      return;
    }
    link.href = safeUrl;
    link.removeAttribute('download');
    link.removeAttribute('aria-disabled');
    link.removeAttribute('tabindex');
    if ($(metaId)) $(metaId).textContent = `Unduhan resmi · versi ${versionName || 'terbaru'}`;
  }

  function applyStatus(payload) {
    const update = payload && payload.update && typeof payload.update === 'object' ? payload.update : {};
    const changelog = payload && payload.changelog && typeof payload.changelog === 'object' ? payload.changelog : {};
    const versionName = String(update.versionName || '').trim() || '—';

    ['heroVer', 'dlVer'].forEach((id) => {
      if ($(id)) $(id).textContent = versionName;
    });

    const mainDownload = update.downloadUrl || '';
    setDownloadLink('dl64', update.downloadArm64 || mainDownload, 'meta64', versionName);
    setDownloadLink('dl32', update.downloadArm32 || mainDownload, 'meta32', versionName);

    const updateMessage = $('updateMessage');
    if (updateMessage) {
      updateMessage.textContent = String(update.message || '').trim();
      updateMessage.hidden = !updateMessage.textContent;
    }

    const feed = $('changelogFeed');
    if (feed) feed.innerHTML = renderChangelog(changelog.md, versionName, changelog.updatedAt);
  }

  const requestFeed = (url) => fetch(url, { cache: 'no-store', headers: { Accept: 'application/json' } })
    .then((response) => {
      if (!response.ok) throw new Error(`status ${response.status}`);
      return response.json();
    })
    .then((payload) => {
      if (!payload || payload.ok !== true) throw new Error('feed rilis tidak valid');
      return payload;
    });
  const primary = new URL('https://sanzxcy-music-server.vercel.app/api/app');
  primary.searchParams.set('ts', String(Date.now()));
  requestFeed(primary.href)
    .then(applyStatus)
    .catch(() => {
      applyStatus({
        update: { versionName: '—' },
        changelog: { md: '## Santrix\n\nFeed Vercel belum dapat dimuat. Silakan coba lagi sebentar.', updatedAt: 0 }
      });
    });
})();
