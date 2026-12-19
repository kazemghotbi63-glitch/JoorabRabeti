(function () {
  'use strict';
  function initStoryAdmin() {
    document.querySelectorAll('.story-admin-page .story-file-input').forEach(function (input) {
      input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        if (!file) return;
        var box = input.closest('.story-media-box');
        var preview = box && box.querySelector('.story-preview');
        if (!preview) return;
        var isVideo = file.type.indexOf('video/') === 0 || /\.(mp4|m4v|webm|ogv|ogg|mov|3gp|mpeg|mpg|mkv|avi|wmv|flv|ts|m2ts)$/i.test(file.name);
        if (input.name === 'media_file') {
          var select = input.closest('form').querySelector('select[name="media_type"]');
          if (select) select.value = isVideo ? 'video' : 'image';
        }
        Array.prototype.forEach.call(preview.querySelectorAll('[data-preview-url]'), function (oldNode) {
          URL.revokeObjectURL(oldNode.getAttribute('data-preview-url'));
        });
        var url = URL.createObjectURL(file);
        var node;
        if (isVideo && input.name === 'media_file') {
          node = document.createElement('video');
          node.controls = true;
          node.muted = true;
          node.playsInline = true;
          node.preload = 'metadata';
        } else {
          node = document.createElement('img');
          node.alt = 'پیش‌نمایش فایل انتخاب‌شده';
        }
        node.src = url;
        node.setAttribute('data-preview-url', url);
        preview.replaceChildren(node);
      });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initStoryAdmin, { once: true });
  else initStoryAdmin();
})();
