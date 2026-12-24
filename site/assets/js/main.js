/*
 * makumo.de – two-click YouTube loader
 *
 * Nothing is requested from YouTube until the visitor presses the button.
 * Markup: <div class="video" data-youtube-id="…" data-youtube-title="…"
 *              data-youtube-playlist="…"> (playlist is optional)
 *           … <button data-youtube-load> … <p data-youtube-status>
 */
(() => {
  'use strict';

  // YouTube video IDs are always 11 characters long. A missing or mistyped ID
  // shows a message instead of contacting YouTube.
  const VIDEO_ID = /^[\w-]{11}$/;

  function createPlayer(id, title, playlist) {
    const params = new URLSearchParams({ autoplay: '1', rel: '0' });
    if (playlist) params.set('list', playlist);

    const iframe = document.createElement('iframe');
    iframe.src = `https://www.youtube-nocookie.com/embed/${id}?${params}`;
    iframe.title = title;
    iframe.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
    iframe.allowFullscreen = true;
    // YouTube refuses to play embeds that send no referrer (error 153)
    iframe.referrerPolicy = 'strict-origin-when-cross-origin';
    return iframe;
  }

  document.querySelectorAll('[data-youtube-id]').forEach((video) => {
    const button = video.querySelector('[data-youtube-load]');
    const status = video.querySelector('[data-youtube-status]');
    if (!button) return;

    button.addEventListener('click', () => {
      const { youtubeId, youtubeTitle, youtubePlaylist } = video.dataset;

      if (!VIDEO_ID.test(youtubeId)) {
        if (status) status.textContent = 'Das Video ist noch nicht verfügbar.';
        return;
      }

      const player = createPlayer(youtubeId, youtubeTitle || 'YouTube-Video', youtubePlaylist);
      video.replaceChildren(player);
      // The pressed button is gone, so hand keyboard focus to the player
      player.focus();
    });
  });
})();
