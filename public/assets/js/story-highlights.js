(function () {
  'use strict';

  function initStoryHighlights() {
    var track = document.querySelector('.r6-stories-track');
    var modal = document.getElementById('r6StoryModal');
    if (!track || !modal || modal.dataset.initialized === '1') return;
    modal.dataset.initialized = '1';

    var stories = Array.prototype.slice.call(track.querySelectorAll('.r6-story'));
    var mediaHost = modal.querySelector('.r6-story-modal-media');
    var titleNode = modal.querySelector('.r6-story-modal-title');
    var progressHost = modal.querySelector('.r6-story-progress');
    var closeButton = modal.querySelector('.r6-story-modal-close');
    var prevButton = modal.querySelector('.r6-story-modal-prev');
    var nextButton = modal.querySelector('.r6-story-modal-next');
    var linkButton = modal.querySelector('.r6-story-modal-link');
    var currentIndex = -1;
    var previousFocus = null;
    var previousOverflow = '';
    var touchStartX = 0;
    var timer = null;
    var startedAt = 0;
    var elapsedBeforePause = 0;
    var imageDuration = 5000;
    var paused = false;
    var currentMedia = null;
    var progressBars = [];
    var videoFallback = null;

    function clearVideoFallback() {
      if (videoFallback && videoFallback.parentNode) videoFallback.parentNode.removeChild(videoFallback);
      videoFallback = null;
    }

    function showManualVideoPlay() {
      if (!currentMedia || currentMedia.tagName !== 'VIDEO' || videoFallback) return;
      videoFallback = document.createElement('button');
      videoFallback.type = 'button';
      videoFallback.className = 'r6-story-video-play';
      videoFallback.textContent = '▶ برای پخش ویدیو لمس کنید';
      videoFallback.addEventListener('click', function (event) {
        event.stopPropagation();
        if (!currentMedia || currentMedia.tagName !== 'VIDEO') return;
        var result = currentMedia.play();
        if (result && typeof result.then === 'function') {
          result.then(clearVideoFallback).catch(function () {
            videoFallback.textContent = 'پخش ویدیو در این مرورگر ممکن نیست';
          });
        }
      });
      mediaHost.appendChild(videoFallback);
    }

    function showVideoPlaybackError() {
      clearVideoFallback();
      videoFallback = document.createElement('div');
      videoFallback.className = 'r6-story-video-error';
      videoFallback.textContent = 'این فرمت یا کدک ویدیو در مرورگر پشتیبانی نمی‌شود؛ MP4 با کدک H.264 یا WebM پیشنهاد می‌شود.';
      mediaHost.appendChild(videoFallback);
    }

    function alignTrack() {
      track.classList.toggle('is-centered', track.scrollWidth <= track.clientWidth + 1);
    }
    alignTrack();
    window.addEventListener('resize', alignTrack, { passive: true });

    function safeHttpUrl(value) {
      value = String(value || '').trim();
      if (!value) return '';
      try {
        var url = new URL(value, window.location.href);
        return (url.protocol === 'http:' || url.protocol === 'https:') ? url.href : '';
      } catch (error) {
        return '';
      }
    }

    function buildProgress() {
      progressHost.replaceChildren();
      progressBars = stories.map(function (_, index) {
        var segment = document.createElement('span');
        segment.className = 'r6-story-progress-segment';
        var fill = document.createElement('i');
        fill.className = 'r6-story-progress-fill';
        segment.appendChild(fill);
        progressHost.appendChild(segment);
        return fill;
      });
      updateProgress(0);
    }

    function updateProgress(fraction) {
      progressBars.forEach(function (bar, index) {
        bar.style.width = index < currentIndex ? '100%' : (index === currentIndex ? (Math.max(0, Math.min(1, fraction)) * 100) + '%' : '0%');
      });
    }

    function clearTimer() {
      if (timer !== null) {
        window.clearInterval(timer);
        timer = null;
      }
    }

    function pausePlayback() {
      if (paused || currentIndex < 0) return;
      paused = true;
      if (currentMedia && currentMedia.tagName === 'VIDEO') currentMedia.pause();
      if (timer !== null) {
        elapsedBeforePause += Date.now() - startedAt;
        clearTimer();
      }
      modal.classList.add('is-paused');
    }

    function resumePlayback() {
      if (!paused || currentIndex < 0) return;
      paused = false;
      modal.classList.remove('is-paused');
      if (currentMedia && currentMedia.tagName === 'VIDEO') {
        var playResult = currentMedia.play();
        if (playResult && typeof playResult.catch === 'function') playResult.catch(showManualVideoPlay);
      } else {
        startImageTimer();
      }
    }

    function updateNavigation() {
      if (prevButton) prevButton.disabled = currentIndex <= 0;
      if (nextButton) nextButton.disabled = currentIndex >= stories.length - 1;
      if (prevButton) prevButton.hidden = stories.length < 2;
      if (nextButton) nextButton.hidden = stories.length < 2;
    }

    function preloadNext(index) {
      var next = stories[index + 1];
      if (!next) return;
      var url = safeHttpUrl(next.dataset.media);
      if (!url) return;
      if (next.dataset.mediaType === 'video') {
        var video = document.createElement('video');
        video.preload = 'metadata';
        video.src = url;
      } else {
        var image = new Image();
        image.src = url;
      }
    }

    function finishCurrentStory() {
      clearTimer();
      if (currentIndex < stories.length - 1) {
        renderStory(currentIndex + 1);
      } else {
        closeStory();
      }
    }

    function startImageTimer() {
      clearTimer();
      startedAt = Date.now();
      timer = window.setInterval(function () {
        var elapsed = elapsedBeforePause + (Date.now() - startedAt);
        var fraction = elapsed / imageDuration;
        updateProgress(fraction);
        if (fraction >= 1) finishCurrentStory();
      }, 50);
    }

    function renderStory(index) {
      if (index < 0 || index >= stories.length) return;
      clearTimer();
      var button = stories[index];
      var type = button.dataset.mediaType === 'video' ? 'video' : 'image';
      var mediaUrl = safeHttpUrl(button.dataset.media);
      var linkUrl = safeHttpUrl(button.dataset.link);
      if (!mediaUrl) {
        if (index < stories.length - 1) renderStory(index + 1);
        else closeStory();
        return;
      }

      currentIndex = index;
      elapsedBeforePause = 0;
      paused = false;
      modal.classList.remove('is-paused');
      currentMedia = null;
      clearVideoFallback();
      mediaHost.replaceChildren();
      if (titleNode) titleNode.textContent = button.dataset.title || '';
      if (linkButton) {
        if (linkUrl) {
          linkButton.href = linkUrl;
          linkButton.hidden = false;
          linkButton.target = '_blank';
          linkButton.rel = 'noopener noreferrer';
        } else {
          linkButton.removeAttribute('href');
          linkButton.hidden = true;
        }
      }

      stories.forEach(function (story, storyIndex) {
        story.classList.toggle('is-seen', storyIndex < index);
        story.classList.toggle('is-current', storyIndex === index);
      });

      var media = document.createElement(type === 'video' ? 'video' : 'img');
      media.src = mediaUrl;
      currentMedia = media;
      if (type === 'video') {
        media.controls = false;
        media.autoplay = true;
        media.muted = true;
        media.playsInline = true;
        media.preload = 'auto';
        media.setAttribute('aria-label', button.dataset.title || 'ویدیوی استوری');
        media.addEventListener('timeupdate', function () {
          if (currentMedia !== media || !media.duration || !isFinite(media.duration)) return;
          updateProgress(media.currentTime / media.duration);
        });
        media.addEventListener('ended', function () {
          if (currentMedia === media) finishCurrentStory();
        });
        media.addEventListener('playing', clearVideoFallback);
        media.addEventListener('error', function () {
          if (currentMedia === media) showVideoPlaybackError();
        });
      } else {
        media.alt = button.dataset.title || 'تصویر استوری';
        media.decoding = 'async';
        media.addEventListener('load', function () {
          if (currentMedia === media && !paused) startImageTimer();
        }, { once: true });
        media.addEventListener('error', function () {
          if (currentMedia === media) finishCurrentStory();
        }, { once: true });
      }
      mediaHost.appendChild(media);
      updateNavigation();
      updateProgress(0);
      preloadNext(index);

      if (type === 'video') {
        var playResult = media.play();
        if (playResult && typeof playResult.catch === 'function') {
          playResult.catch(function () {
            // Some browsers block autoplay even for muted video; provide an explicit play control.
            showManualVideoPlay();
          });
        }
      } else if (media.complete && media.naturalWidth > 0) {
        startImageTimer();
      }
    }

    function openStory(index) {
      if (index < 0 || index >= stories.length) return;
      previousFocus = document.activeElement;
      previousOverflow = document.body.style.overflow;
      modal.hidden = false;
      modal.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
      buildProgress();
      renderStory(index);
      if (closeButton) closeButton.focus();
    }

    function closeStory() {
      if (modal.hidden) return;
      clearTimer();
      if (currentMedia && currentMedia.tagName === 'VIDEO') {
        currentMedia.pause();
        currentMedia.removeAttribute('src');
        currentMedia.load();
      }
      currentMedia = null;
      clearVideoFallback();
      mediaHost.replaceChildren();
      modal.hidden = true;
      modal.setAttribute('aria-hidden', 'true');
      modal.classList.remove('is-paused');
      document.body.style.overflow = previousOverflow;
      currentIndex = -1;
      if (linkButton) {
        linkButton.hidden = true;
        linkButton.removeAttribute('href');
      }
      stories.forEach(function (story) {
        story.classList.remove('is-current');
      });
      if (previousFocus && typeof previousFocus.focus === 'function') previousFocus.focus();
    }

    stories.forEach(function (button, index) {
      button.addEventListener('click', function () { openStory(index); });
    });
    if (closeButton) closeButton.addEventListener('click', closeStory);
    modal.querySelectorAll('[data-story-close]').forEach(function (node) {
      node.addEventListener('click', closeStory);
    });
    if (prevButton) prevButton.addEventListener('click', function () { renderStory(currentIndex - 1); });
    if (nextButton) nextButton.addEventListener('click', function () { renderStory(currentIndex + 1); });

    var stage = modal.querySelector('.r6-story-modal-box');
    var tapZone = modal.querySelector('.r6-story-modal-media');
    if (tapZone) {
      tapZone.addEventListener('click', function (event) {
        if (event.target.closest('a,button,video[controls],.r6-story-video-error')) return;
        var bounds = tapZone.getBoundingClientRect();
        var x = event.clientX - bounds.left;
        if (x < bounds.width * 0.35) renderStory(currentIndex - 1);
        else if (x > bounds.width * 0.65) renderStory(currentIndex + 1);
      });
      tapZone.addEventListener('pointerdown', function (event) {
        if (event.pointerType === 'mouse' && event.button !== 0) return;
        pausePlayback();
      });
      ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (name) {
        tapZone.addEventListener(name, resumePlayback);
      });
    }

    modal.addEventListener('keydown', function (event) {
      if (modal.hidden) return;
      if (event.key === 'Escape') {
        event.preventDefault();
        closeStory();
      } else if (event.key === 'ArrowLeft') {
        event.preventDefault();
        renderStory(currentIndex + 1);
      } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        renderStory(currentIndex - 1);
      } else if (event.key === ' ') {
        event.preventDefault();
        if (paused) resumePlayback(); else pausePlayback();
      } else if (event.key === 'Tab') {
        var focusable = Array.prototype.slice.call(modal.querySelectorAll('button:not([disabled]):not([hidden]), a[href]:not([hidden])'));
        if (!focusable.length) return;
        var first = focusable[0];
        var last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      }
    });

    if (stage) {
      stage.addEventListener('touchstart', function (event) {
        touchStartX = event.changedTouches[0].clientX;
      }, { passive: true });
      stage.addEventListener('touchend', function (event) {
        var delta = event.changedTouches[0].clientX - touchStartX;
        if (Math.abs(delta) < 55) return;
        if (delta < 0) renderStory(currentIndex + 1);
        else renderStory(currentIndex - 1);
      }, { passive: true });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initStoryHighlights, { once: true });
  } else {
    initStoryHighlights();
  }
})();