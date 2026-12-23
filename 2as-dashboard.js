/* 2AS-Dashboard: PDF-Seite erst beim Klick in einen Rahmen laden. */
(function () {
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.pdf-toggle') : null;
    if (!btn) return;
    var block = btn.closest('.pdf-block');
    var wrap = block ? block.querySelector('.pdf-frame-wrap') : null;
    if (!wrap) return;

    if (!wrap.firstChild) {
      var frame = document.createElement('iframe');
      frame.className = 'pdf-frame';
      frame.setAttribute('title', btn.getAttribute('data-title') || 'PDF');
      frame.setAttribute('loading', 'lazy');
      frame.src = btn.getAttribute('data-src');
      wrap.appendChild(frame);
    }
    var show = wrap.hidden;
    wrap.hidden = !show;
    btn.textContent = btn.getAttribute(show ? 'data-hide' : 'data-show');
    btn.setAttribute('aria-expanded', show ? 'true' : 'false');
  });
})();
