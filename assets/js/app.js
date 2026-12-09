// =====================================================================================
// Pickleball Court Scheduling System – page scripts (no libraries)
// Every block checks that its elements exist, so this one file is safe on every page.
// =====================================================================================


// ---------- Mobile navigation (public pages: top bar) ----------
(function () {
  var toggle = document.getElementById('navToggle');
  var menu = document.getElementById('navMenu');
  if (!toggle || !menu) return;

  toggle.addEventListener('click', function () {
    var open = menu.classList.toggle('open');
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
})();


// ---------- Sidebar (logged-in pages): slides in on phones and tablets ----------
(function () {
  var opener = document.querySelector('[data-side-open]');
  if (!opener) return;

  var setOpen = function (open) {
    document.documentElement.classList.toggle('side-is-open', open);
    opener.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
      var first = document.querySelector('#side .side-nav a');
      if (first) first.focus();
    }
  };
  opener.addEventListener('click', function () { setOpen(true); });
  document.querySelectorAll('[data-side-close]').forEach(function (b) {
    b.addEventListener('click', function () { setOpen(false); opener.focus(); });
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && document.documentElement.classList.contains('side-is-open')) setOpen(false);
  });

  // Court switcher: close when clicking elsewhere
  var sw = document.querySelector('details.switcher');
  if (sw) {
    document.addEventListener('click', function (ev) {
      if (sw.open && !sw.contains(ev.target)) sw.open = false;
    });
  }
})();


// ---------- Dismissible alerts and notifications ----------
document.addEventListener('click', function (ev) {
  var x = ev.target.closest('.alert-x');
  if (x) x.closest('.alert').remove();
});

// Success notifications fade out by themselves; errors stay until closed
document.querySelectorAll('.toast').forEach(function (t) {
  if (!t.classList.contains('success') && !t.classList.contains('info')) return;
  setTimeout(function () {
    t.classList.add('leaving');
    setTimeout(function () { t.remove(); }, 400);
  }, 6000);
});


// ---------- Show / hide password ----------
document.querySelectorAll('.pw-toggle').forEach(function (b) {
  b.addEventListener('click', function () {
    var input = document.getElementById(b.dataset.target);
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    b.setAttribute('aria-pressed', show ? 'true' : 'false');
    b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  });
});


// ---------- Confirm before risky actions: <form data-confirm="Are you sure?"> ----------
// Uses a styled dialog when the browser supports it, otherwise the normal confirm() box.
(function () {
  var dlg = document.getElementById('confirmDlg');

  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (f.dataset.confirmed === '1') {
        f.dataset.confirmed = '';
        return;
      }
      ev.preventDefault();
      ev.stopImmediatePropagation();

      var submitter = ev.submitter || f.querySelector('button:not([type=button])');
      var go = function () {
        f.dataset.confirmed = '1';
        if (f.requestSubmit) f.requestSubmit(submitter || undefined);
        else f.submit();
      };

      if (!dlg || typeof dlg.showModal !== 'function') {
        if (confirm(f.dataset.confirm)) go();
        return;
      }

      document.getElementById('confirmMsg').textContent = f.dataset.confirm;
      var ok = document.getElementById('confirmOk');
      var danger = submitter && submitter.classList.contains('red');
      ok.className = 'btn' + (danger ? ' red' : '');
      ok.textContent = submitter ? submitter.textContent.trim() : 'Confirm';
      dlg.classList.toggle('danger', !!danger);
      closeMenus();

      dlg.returnValue = '';
      dlg.onclose = function () {
        if (dlg.returnValue === 'ok') go();
      };
      dlg.showModal();
      document.querySelector('#confirmDlg button[value=cancel]').focus();
    }, true);
  });
})();


// ---------- Loading state: the pressed button shows a spinner, and the form cannot be sent twice ----------
// (The button keeps its name/value, so the server still receives it.)
document.addEventListener('submit', function (ev) {
  var form = ev.target;
  if (ev.defaultPrevented || form.method === 'dialog' || (form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;

  if (form.dataset.busy === '1') {      // second click / Enter while the first send is still running
    ev.preventDefault();
    return;
  }
  var b = ev.submitter || form.querySelector('button:not([type=button])');
  setTimeout(function () {
    if (ev.defaultPrevented) return;
    form.dataset.busy = '1';
    form.classList.add('is-sending');
    if (b) {
      b.classList.add('is-busy');
      b.setAttribute('aria-busy', 'true');
    }
  }, 0);
});

// Coming back with the browser's Back button: buttons work again
window.addEventListener('pageshow', function (ev) {
  if (!ev.persisted) return;
  document.querySelectorAll('form[data-busy]').forEach(function (f) {
    f.dataset.busy = '';
    f.classList.remove('is-sending');
  });
  document.querySelectorAll('.is-busy').forEach(function (b) {
    b.classList.remove('is-busy');
    b.removeAttribute('aria-busy');
  });
});


// ---------- Tabs: <div data-tabs> with <button data-tab="x"> and <section data-panel="x"> ----------
// data-tabs-hash remembers the open tab in the address (#courts), so a reload or a link opens it again.
function activateTab(root, name, focus) {
  var buttons = Array.prototype.filter.call(root.querySelectorAll('[data-tab]'), function (b) { return b.closest('[data-tabs]') === root; });
  var panels = Array.prototype.filter.call(root.querySelectorAll('[data-panel]'), function (p) { return p.closest('[data-tabs]') === root; });
  if (!buttons.some(function (b) { return b.dataset.tab === name; })) return false;

  buttons.forEach(function (b) {
    var on = b.dataset.tab === name;
    b.setAttribute('aria-selected', on ? 'true' : 'false');
    b.tabIndex = on ? 0 : -1;
    if (on && focus) b.focus();
  });
  panels.forEach(function (p) { p.hidden = p.dataset.panel !== name; });
  if (root.hasAttribute('data-tabs-hash') && history.replaceState) {
    history.replaceState(null, '', '#' + name);
  }
  return true;
}

document.querySelectorAll('[data-tabs]').forEach(function (root) {
  var buttons = Array.prototype.filter.call(root.querySelectorAll('[data-tab]'), function (b) { return b.closest('[data-tabs]') === root; });
  buttons.forEach(function (b, i) {
    b.id = b.id || 'tab-' + Math.random().toString(36).slice(2, 8);
    b.addEventListener('click', function () { activateTab(root, b.dataset.tab); });
    b.addEventListener('keydown', function (ev) {
      var step = {ArrowRight: 1, ArrowLeft: -1}[ev.key];
      if (!step) return;
      ev.preventDefault();
      var next = buttons[(i + step + buttons.length) % buttons.length];
      activateTab(root, next.dataset.tab, true);
    });
  });

  var fromHash = root.hasAttribute('data-tabs-hash') && location.hash ? location.hash.slice(1) : '';
  var start = fromHash && buttons.some(function (b) { return b.dataset.tab === fromHash; }) ? fromHash : root.dataset.tabInitial;
  if (!start || !activateTab(root, start)) {
    var sel = buttons.filter(function (b) { return b.getAttribute('aria-selected') === 'true'; })[0] || buttons[0];
    if (sel) {
      var keepHash = root.hasAttribute('data-tabs-hash');
      root.removeAttribute('data-tabs-hash');      // do not write a hash for the default tab
      activateTab(root, sel.dataset.tab);
      if (keepHash) root.setAttribute('data-tabs-hash', '');
    }
  }
});

// A link to "#courts" on the same page opens that tab
window.addEventListener('hashchange', function () {
  document.querySelectorAll('[data-tabs-hash]').forEach(function (root) { activateTab(root, location.hash.slice(1)); });
});


// ---------- Popups: <dialog class="modal"> opened by <button data-modal-open="id"> ----------
// * data-fill='{"name":"value"}' fills the form fields first (e.g. the Edit Court popup of one court)
// * data-modal-tab="rates" opens that tab of the popup
// * data-open-on-load opens it when the page loads (the server found an error in it)
// Clicks inside or outside never close a popup. Cancel and X close it (and undo unsaved typing);
// Esc closes it too, but asks first when something was changed.
(function () {
  var modals = document.querySelectorAll('dialog.modal:not(#confirmDlg)');
  if (!modals.length) return;
  var supported = typeof modals[0].showModal === 'function';

  function lockScroll() {
    document.documentElement.classList.toggle('modal-open', !!document.querySelector('dialog.modal[open]'));
  }

  function open(dlg, trigger) {
    var form = dlg.querySelector('form');
    if (trigger && trigger.dataset.fill && form) {
      try {
        var data = JSON.parse(trigger.dataset.fill);
        Object.keys(data).forEach(function (k) {
          var el = form.elements[k];
          if (el) el.value = data[k];
        });
      } catch (e) { /* ignore bad data */ }
    }
    if (trigger && trigger.dataset.modalTab) {
      var tabs = dlg.querySelector('[data-tabs]');
      if (tabs) activateTab(tabs, trigger.dataset.modalTab);
    }
    if (form) form.dataset.dirty = '';
    if (supported) dlg.showModal(); else dlg.setAttribute('open', '');
    lockScroll();
    var first = dlg.querySelector('.modal-body [aria-invalid=true], .modal-body input:not([type=hidden]):not([type=file]):not(.sr):not(:disabled), .modal-body select, .modal-body textarea');
    if (first && !trigger) first.focus();
    else if (first) setTimeout(function () { first.focus({preventScroll: true}); }, 30);
  }

  function close(dlg, reset) {
    var form = dlg.querySelector('form');
    if (reset && form && form.dataset.dirty === '1') {
      form.reset();
      form.querySelectorAll('[data-preview]').forEach(function (inp) {
        var img = document.getElementById(inp.dataset.preview);
        if (img && img.dataset.orig) img.src = img.dataset.orig;
      });
      form.querySelectorAll('[data-hours], [data-toggle-group]').forEach(function (x) { x.dispatchEvent(new Event('change', {bubbles: true})); });
    }
    if (form) form.dataset.dirty = '';
    if (dlg.open) dlg.close();
    dlg.removeAttribute('open');
    lockScroll();
  }

  modals.forEach(function (dlg) {
    var form = dlg.querySelector('form');
    if (form) {
      form.addEventListener('input', function () { form.dataset.dirty = '1'; });
      form.addEventListener('change', function () { form.dataset.dirty = '1'; });
      // remember the original photo previews, so Cancel can put them back
      form.querySelectorAll('[data-preview]').forEach(function (inp) {
        var img = document.getElementById(inp.dataset.preview);
        if (img) img.dataset.orig = img.src;
      });
    }
    dlg.querySelectorAll('[data-modal-close]').forEach(function (b) {
      b.addEventListener('click', function () { close(dlg, true); });
    });
    dlg.addEventListener('cancel', function (ev) {          // Esc
      ev.preventDefault();
      if (form && form.dataset.dirty === '1' && !confirm('Discard the changes in this form?')) return;
      close(dlg, true);
    });
    dlg.addEventListener('close', lockScroll);
    if (dlg.hasAttribute('data-open-on-load')) open(dlg, null);
  });

  document.addEventListener('click', function (ev) {
    var t = ev.target.closest('[data-modal-open]');
    if (!t) return;
    var dlg = document.getElementById(t.dataset.modalOpen);
    if (!dlg) return;
    ev.preventDefault();
    closeMenus();
    open(dlg, t);
  });
})();


// ---------- Forms with tabs: checked before sending; the first wrong field's tab is opened ----------
// Tabs that contain a wrong field get a red dot. (Without JavaScript the browser's own checks run.)
document.querySelectorAll('form').forEach(function (form) {
  var root = form.querySelector('[data-tabs]');
  if (!root) return;
  form.noValidate = true;
  form.addEventListener('submit', function (ev) {
    var bad = Array.prototype.filter.call(form.elements, function (el) {
      return el.willValidate && !el.disabled && !el.checkValidity();
    });
    root.querySelectorAll('[data-tab]').forEach(function (b) {
      var has = bad.some(function (el) { var p = el.closest('[data-panel]'); return p && p.dataset.panel === b.dataset.tab; });
      b.classList.toggle('has-error', has);
    });
    if (!bad.length) return;
    ev.preventDefault();
    ev.stopImmediatePropagation();
    var panel = bad[0].closest('[data-panel]');
    if (panel) activateTab(panel.closest('[data-tabs]'), panel.dataset.panel);
    bad[0].reportValidity();
  }, true);
});


// ---------- Choice boxes: <div data-toggle-group> radios with data-shows="boxId" ----------
// Shows the box of the chosen radio, hides the others; fields with data-required-when="boxId"
// are required only while their box is shown.
document.querySelectorAll('[data-toggle-group]').forEach(function (group) {
  var radios = group.querySelectorAll('input[type=radio][data-shows]');
  var sync = function () {
    radios.forEach(function (r) {
      var box = document.getElementById(r.dataset.shows);
      if (!box) return;
      box.hidden = !r.checked;
      document.querySelectorAll('[data-required-when="' + r.dataset.shows + '"]').forEach(function (f) { f.required = r.checked; });
    });
  };
  group.addEventListener('change', sync);
  sync();
});


// ---------- Action menus (⋯): <div class="menu"><button data-menu> + <div class="menu-list"> ----------
// The list is positioned on screen (fixed), so it is never cut off by a scrolling table.
// While open, the list is moved to <body> so no card or table can cover it; it goes back when closed.
function closeMenus(except) {
  document.querySelectorAll('.menu-list:not([hidden])').forEach(function (l) {
    if (l === except) return;
    l.hidden = true;
    if (l._btn) {
      l._btn.setAttribute('aria-expanded', 'false');
      l._btn.parentNode.appendChild(l);
    }
  });
}

document.addEventListener('click', function (ev) {
  var btn = ev.target.closest('[data-menu]');
  if (!btn) {
    if (!ev.target.closest('.menu-list')) closeMenus();
    return;
  }
  var list = btn._list || (btn._list = btn.parentNode.querySelector('.menu-list'));
  list._btn = btn;
  var opening = list.hidden;
  closeMenus(opening ? null : undefined);
  if (!opening) return;
  list.hidden = false;
  btn.setAttribute('aria-expanded', 'true');
  document.body.appendChild(list);

  var r = btn.getBoundingClientRect();
  list.style.top = '0px';
  list.style.left = '0px';
  var w = list.offsetWidth, h = list.offsetHeight;
  var top = r.bottom + 6;
  if (top + h > window.innerHeight - 8) top = Math.max(8, r.top - h - 6);
  list.style.top = top + 'px';
  list.style.left = Math.max(8, Math.min(window.innerWidth - w - 8, r.right - w)) + 'px';
  var first = list.querySelector('.menu-item');
  if (first) first.focus();
});
document.addEventListener('keydown', function (ev) {
  if (ev.key !== 'Escape') return;
  var open = document.querySelector('.menu-list:not([hidden])');
  if (open) {
    closeMenus();
    if (open._btn) open._btn.focus();
  }
});
window.addEventListener('scroll', function (ev) {
  if (ev.target.closest && ev.target.closest('.menu-list')) return;
  closeMenus();
}, true);
window.addEventListener('resize', function () { closeMenus(); });


// ---------- "Generate" password button on the Add Pickleball Court & Court Admin form ----------
(function () {
  var gen = document.getElementById('genPw');
  if (!gen) return;

  gen.addEventListener('click', function () {
    var chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    var r = new Uint32Array(10);
    var out = '';
    crypto.getRandomValues(r);
    for (var i = 0; i < r.length; i++) out += chars[r[i] % chars.length];

    var pw = document.getElementById('pw');
    pw.value = out;
    pw.type = 'text';
  });
})();


// ---------- Add Pickleball Court form: suggest the Court Admin name from the court name ----------
// (e.g. "ARD" -> "ARD Administrator") until the Main Admin types their own name.
(function () {
  var adminName = document.getElementById('adminName');
  var venueName = adminName && adminName.form && adminName.form.querySelector('[name=venue_name]');
  if (!venueName || !adminName) return;

  var auto = adminName.value === '';
  adminName.addEventListener('input', function () {
    auto = adminName.value === '';
  });
  venueName.addEventListener('input', function () {
    if (auto) adminName.value = venueName.value.trim() ? venueName.value.trim() + ' Administrator' : '';
  });
})();


// ---------- Registration: tell the player right away when the two passwords do not match ----------
(function () {
  var pw1 = document.getElementById('pw_password');
  var pw2 = document.getElementById('pw_confirm_password');
  if (!pw1 || !pw2) return;

  var msg = document.getElementById('pwMatch');
  var check = function () {
    var bad = pw2.value !== '' && pw1.value !== pw2.value;
    pw2.setCustomValidity(bad ? 'Passwords do not match.' : '');
    if (msg) msg.hidden = !bad;
  };
  pw1.addEventListener('input', check);
  pw2.addEventListener('input', check);
})();


// ---------- Image file checks shared by the uploads below ----------
function imageFileError(input, file) {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return 'Please choose a JPG, JPEG, PNG or WebP image.';
  if (input.dataset.max && file.size > +input.dataset.max) {
    return 'This file is too large. The limit is ' + Math.round(input.dataset.max / 1048576) + ' MB.';
  }
  return '';
}

// Shows an error message at the top of the page (used where the file input itself is hidden)
function showPageError(text) {
  var box = document.createElement('div');
  box.className = 'alert error';
  box.setAttribute('role', 'alert');
  box.innerHTML = '<div></div><button type="button" class="alert-x" aria-label="Dismiss">×</button>';
  box.firstChild.textContent = text;
  box.querySelector('.alert-x').addEventListener('click', function () { box.remove(); });

  var head = document.querySelector('.page-head');
  if (head) head.insertAdjacentElement('afterend', box);
  else document.body.prepend(box);
  box.scrollIntoView({behavior: 'smooth', block: 'center'});
}


// ---------- Plain image uploads (e.g. payment screenshot): preview and size/type check ----------
document.querySelectorAll('input[type=file][data-max]:not([data-crop])').forEach(function (inp) {
  var preview = inp.dataset.preview && document.getElementById(inp.dataset.preview);
  if (preview) preview.dataset.orig = preview.src;

  inp.addEventListener('change', function () {
    var f = inp.files && inp.files[0];
    inp.setCustomValidity('');
    if (!f) {
      if (preview) preview.src = preview.dataset.orig || preview.dataset.default;
      return;
    }
    var msg = imageFileError(inp, f);
    if (msg) {
      inp.setCustomValidity(msg);
      inp.reportValidity();
      return;
    }
    if (preview) preview.src = URL.createObjectURL(f);
  });
});


// ---------- Labels used as buttons (Upload Cover Photo, Upload Court Logo): Enter / Space opens the file picker ----------
document.querySelectorAll('label[role=button][for]').forEach(function (l) {
  l.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter' || ev.key === ' ') {
      ev.preventDefault();
      var target = document.getElementById(l.getAttribute('for'));
      if (target) target.click();
    }
  });
});


// ---------- Facebook-style photo cropper: <input type="file" data-crop="profile|cover"> ----------
// Choose a photo -> drag to reposition, zoom with the slider (or mouse wheel / arrow keys) -> Save.
// The cropped image replaces the chosen file and the form is submitted. The server checks the file again.
// Without <dialog> / canvas support the original file is uploaded and the server crops it to the centre.
(function () {
  var inputs = document.querySelectorAll('input[type=file][data-crop]');
  var dlg = document.getElementById('cropDlg');
  if (!inputs.length) return;

  var COVER_RATIO = 2.7;
  var OUTPUT = {
    profile: {w: 600, ratio: 1, title: 'Adjust court logo'},
    cover: {w: 1640, ratio: COVER_RATIO, title: 'Adjust cover photo'}
  };

  var canSupport = dlg && typeof dlg.showModal === 'function' && !!window.HTMLCanvasElement && typeof DataTransfer === 'function';

  var stage, canvas, ctx, zoomInput;
  var job = null;     // {input, file, img, kind, cw, ch, base, zoom, ox, oy}

  if (canSupport) {
    stage = document.getElementById('cropStage');
    canvas = document.getElementById('cropCanvas');
    ctx = canvas.getContext('2d');
    zoomInput = document.getElementById('cropZoom');
    canvas.tabIndex = 0;
    canvas.setAttribute('aria-label', 'Photo preview. Drag or use the arrow keys to reposition.');
  }

  function scale() {
    return job.base * job.zoom;
  }

  // Keep the photo covering the whole frame
  function clamp() {
    var w = job.img.naturalWidth * scale();
    var h = job.img.naturalHeight * scale();
    job.ox = Math.min(0, Math.max(job.cw - w, job.ox));
    job.oy = Math.min(0, Math.max(job.ch - h, job.oy));
  }

  function draw() {
    clamp();
    ctx.clearRect(0, 0, job.cw, job.ch);
    ctx.fillStyle = '#11151B';
    ctx.fillRect(0, 0, job.cw, job.ch);
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(job.img, job.ox, job.oy, job.img.naturalWidth * scale(), job.img.naturalHeight * scale());
  }

  // Zoom around the centre of the frame
  function setZoom(z) {
    z = Math.max(1, Math.min(4, z));
    var cx = job.cw / 2, cy = job.ch / 2;
    var u = (cx - job.ox) / scale(), v = (cy - job.oy) / scale();
    job.zoom = z;
    job.ox = cx - u * scale();
    job.oy = cy - v * scale();
    zoomInput.value = z;
    draw();
  }

  function open(input, file) {
    var kind = input.dataset.crop === 'profile' ? 'profile' : 'cover';
    var img = new Image();

    img.onload = function () {
      document.getElementById('cropTitle').textContent = OUTPUT[kind].title;
      stage.classList.toggle('round', kind === 'profile');
      stage.classList.toggle('wide', kind === 'cover');
      dlg.showModal();

      // Canvas in device pixels for a sharp preview
      var dpr = window.devicePixelRatio || 1;
      var cssW = stage.clientWidth;
      var cssH = cssW / OUTPUT[kind].ratio;
      canvas.style.width = cssW + 'px';
      canvas.style.height = cssH + 'px';
      canvas.width = Math.round(cssW * dpr);
      canvas.height = Math.round(cssH * dpr);

      job = {
        input: input, file: file, img: img, kind: kind, dpr: dpr,
        cw: canvas.width, ch: canvas.height,
        base: Math.max(canvas.width / img.naturalWidth, canvas.height / img.naturalHeight),
        zoom: 1, ox: 0, oy: 0
      };
      job.ox = (job.cw - img.naturalWidth * job.base) / 2;
      job.oy = (job.ch - img.naturalHeight * job.base) / 2;
      zoomInput.value = 1;
      draw();
      canvas.focus();
    };
    img.onerror = function () {
      input.value = '';
      showPageError('This image could not be opened. Please choose another JPG, PNG or WebP file.');
    };
    img.src = URL.createObjectURL(file);
  }

  function cancel() {
    if (job) job.input.value = '';
    job = null;
    if (dlg.open) dlg.close();
  }

  function save() {
    if (!job) return;
    var j = job;
    var spec = OUTPUT[j.kind];

    // Output size: the fixed size, but never larger than the visible part of the original (no upscaling)
    var visibleW = j.cw / scale();
    var outW = Math.max(200, Math.round(Math.min(spec.w, visibleW)));
    var outH = Math.round(outW / spec.ratio);
    var k = outW / j.cw;

    var out = document.createElement('canvas');
    out.width = outW;
    out.height = outH;
    var octx = out.getContext('2d');
    octx.imageSmoothingQuality = 'high';
    octx.drawImage(j.img, j.ox * k, j.oy * k, j.img.naturalWidth * scale() * k, j.img.naturalHeight * scale() * k);

    var type = j.file.type === 'image/png' ? 'image/png' : 'image/jpeg';
    var ext = type === 'image/png' ? 'png' : 'jpg';

    out.toBlob(function (blob) {
      if (!blob) {
        showPageError('The photo could not be prepared. Please try another image.');
        cancel();
        return;
      }
      var dt = new DataTransfer();
      dt.items.add(new File([blob], j.kind + '.' + ext, {type: type}));
      j.input.files = dt.files;

      var preview = j.input.dataset.preview && document.getElementById(j.input.dataset.preview);
      if (preview) preview.src = URL.createObjectURL(blob);

      job = null;
      dlg.close();
      document.getElementById('cropSave').classList.remove('is-busy');

      // In a popup form (data-crop-submit="0") the photo waits for the Save button
      if (j.input.dataset.cropSubmit === '0') {
        j.input.dispatchEvent(new Event('change', {bubbles: true}));
        return;
      }
      var form = j.input.form;
      form.classList.add('is-saving');
      if (form.requestSubmit) form.requestSubmit();
      else form.submit();
    }, type, 0.9);
  }

  // ---- File chosen ----
  inputs.forEach(function (input) {
    input.addEventListener('change', function (ev) {
      if (!ev.isTrusted) return;             // our own "cropped photo ready" event
      var f = input.files && input.files[0];
      if (!f) return;

      var msg = imageFileError(input, f);
      if (msg) {
        input.value = '';
        showPageError(msg);
        return;
      }

      if (!canSupport) {
        // Old browser: upload the original, the server crops it to the centre
        if (input.dataset.cropSubmit === '0') {
          var prev = input.dataset.preview && document.getElementById(input.dataset.preview);
          if (prev) prev.src = URL.createObjectURL(f);
          return;
        }
        if (input.form.requestSubmit) input.form.requestSubmit();
        else input.form.submit();
        return;
      }
      if (job) return;    // a cropped file is being saved
      open(input, f);
    });
  });

  if (!canSupport) return;

  // ---- Dialog buttons ----
  document.getElementById('cropCancel').addEventListener('click', cancel);
  document.getElementById('cropSave').addEventListener('click', save);
  dlg.addEventListener('cancel', function (ev) {
    ev.preventDefault();
    cancel();
  });

  // ---- Zoom ----
  zoomInput.addEventListener('input', function () {
    if (job) setZoom(+zoomInput.value);
  });
  canvas.addEventListener('wheel', function (ev) {
    if (!job) return;
    ev.preventDefault();
    setZoom(job.zoom * (ev.deltaY < 0 ? 1.08 : 1 / 1.08));
  }, {passive: false});

  // ---- Drag to reposition (mouse, pen and touch) ----
  var drag = null;
  canvas.addEventListener('pointerdown', function (ev) {
    if (!job) return;
    drag = {x: ev.clientX, y: ev.clientY};
    canvas.setPointerCapture(ev.pointerId);
    canvas.classList.add('dragging');
  });
  canvas.addEventListener('pointermove', function (ev) {
    if (!job || !drag) return;
    job.ox += (ev.clientX - drag.x) * job.dpr;
    job.oy += (ev.clientY - drag.y) * job.dpr;
    drag = {x: ev.clientX, y: ev.clientY};
    draw();
  });
  ['pointerup', 'pointercancel'].forEach(function (name) {
    canvas.addEventListener(name, function () {
      drag = null;
      canvas.classList.remove('dragging');
    });
  });

  // ---- Arrow keys move the photo, + / - zoom ----
  canvas.addEventListener('keydown', function (ev) {
    if (!job) return;
    var step = 12 * job.dpr;
    var moves = {ArrowLeft: [step, 0], ArrowRight: [-step, 0], ArrowUp: [0, step], ArrowDown: [0, -step]};
    if (moves[ev.key]) {
      ev.preventDefault();
      job.ox += moves[ev.key][0];
      job.oy += moves[ev.key][1];
      draw();
    } else if (ev.key === '+' || ev.key === '=') {
      setZoom(job.zoom * 1.08);
    } else if (ev.key === '-') {
      setZoom(job.zoom / 1.08);
    }
  });
})();


// ---------- Payment method: show the GCash instructions or the Cash note ----------
(function () {
  var radios = document.querySelectorAll('input[name=payment_method]');
  var gcash = document.getElementById('gcash-box');
  var cash = document.getElementById('cash-box');
  if (!radios.length) return;

  var sync = function () {
    var chosen = document.querySelector('input[name=payment_method]:checked');
    var value = chosen ? chosen.value : '';
    if (gcash) gcash.hidden = value !== 'gcash';
    if (cash) cash.hidden = value !== 'cash';
  };
  radios.forEach(function (r) { r.addEventListener('change', sync); });
  sync();
})();


// ---------- Copy Number buttons: <button data-copy="09171234567"> ----------
document.querySelectorAll('[data-copy]').forEach(function (b) {
  var label = b.innerHTML;

  var done = function (ok) {
    b.textContent = ok ? 'Copied!' : 'Select and copy';
    b.classList.toggle('copied', ok);
    setTimeout(function () {
      b.innerHTML = label;
      b.classList.remove('copied');
    }, 1800);
  };

  b.addEventListener('click', function () {
    var text = b.dataset.copy;
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function () { done(true); }, function () { done(fallback(text)); });
    } else {
      done(fallback(text));
    }
  });

  // Older browsers / plain http on a LAN address
  function fallback(text) {
    var t = document.createElement('textarea');
    t.value = text;
    t.setAttribute('readonly', '');
    t.style.position = 'fixed';
    t.style.opacity = '0';
    document.body.appendChild(t);
    t.select();
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    t.remove();
    return ok;
  }
});


// ---------- Tournament form: courts chosen by players cannot be unticked ----------
document.querySelectorAll('input[type=checkbox][data-locked]').forEach(function (c) {
  c.addEventListener('change', function () {
    if (!c.checked) {
      c.checked = true;
      showPageError('Players already chose this court, so it cannot be removed from the tournament.');
    }
  });
});


// ---------- Opening hours fields (<div data-hours>): closing time is not used when open 24 hours ----------
document.querySelectorAll('[data-hours]').forEach(function (box) {
  var m24 = box.querySelector('input[name=mode][value="24h"]');
  var cl = box.querySelector('select[name=close_hour]');
  var op = box.querySelector('select[name=open_hour]');
  var hint = box.querySelector('[data-close-hint]');
  if (!m24 || !cl || !op) return;

  var sync = function () {
    cl.disabled = m24.checked;
    if (hint) {
      hint.textContent = m24.checked
        ? 'Not used: bookings can start at any hour and run past midnight.'
        : (+cl.value <= +op.value ? 'Closes the next day (after midnight).' : '');
    }
  };
  box.addEventListener('change', sync);
  sync();
});



// ---------- Step-by-step popup form: <form data-wizard> with <section data-step="1..n"> ----------
// Previous / Next move between steps; Next checks the fields of the current step first.
// Create Open Play: step 2 asks the server which courts are free for the chosen date and time
// (data-availability), step 4 shows a summary built from the answers. The server checks everything again.
document.querySelectorAll('form[data-wizard]').forEach(function (form) {
  var steps = Array.prototype.slice.call(form.querySelectorAll('[data-step]'));
  var dots = form.querySelectorAll('[data-step-dot]');
  var dlg = form.closest('dialog');
  var prev = dlg.querySelector('[data-prev]'), next = dlg.querySelector('[data-next]'), finish = dlg.querySelector('[data-finish]');
  var body = form.querySelector('.modal-body');
  var avail = null, availKey = '', current = 1;
  form.noValidate = true;

  var $ = function (sel) { return form.querySelector(sel); };
  var val = function (name) { var el = form.elements[name]; return el ? el.value : ''; };
  var clock = function (h) { h = +h; return ((h % 12) || 12) + ':00 ' + (h < 12 ? 'AM' : 'PM'); };
  var peso = function (n) { return '₱' + Number(n).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };

  function show(n) {
    current = n;
    steps.forEach(function (s) { s.hidden = +s.dataset.step !== n; });
    dots.forEach(function (d) {
      var k = +d.dataset.stepDot;
      d.classList.toggle('done', k < n);
      d.classList.toggle('on', k === n);
    });
    prev.hidden = n === 1;
    next.hidden = n === steps.length;
    finish.hidden = n !== steps.length;
    if (body) body.scrollTop = 0;
    if (n === 2) loadAvailability();
    if (n === steps.length) review();
  }

  // Native checks for the fields of one step, plus the extra rules of that step
  function stepValid(n) {
    var section = steps[n - 1];
    var bad = Array.prototype.filter.call(section.querySelectorAll('input, select, textarea'), function (el) {
      return el.willValidate && !el.disabled && !el.checkValidity();
    });
    if (bad.length) { bad[0].reportValidity(); return false; }

    if (n === 1 && val('start_hour') !== '' && val('start_hour') === val('end_hour')) {
      var end = form.elements.end_hour;
      end.setCustomValidity('The end time must be different from the start time.');
      end.reportValidity();
      end.setCustomValidity('');
      return false;
    }
    if (n === 2) {
      var chosen = form.querySelector('input[name=court]:checked');
      if (!chosen || chosen.disabled) {
        var first = form.querySelector('input[name=court]:not(:disabled)');
        if (first) { first.setCustomValidity('Please choose an available court.'); first.reportValidity(); first.setCustomValidity(''); }
        return false;
      }
      if (avail && avail.clash) { alertIn(section, avail.clash); return false; }
    }
    return true;
  }

  function alertIn(section, text) {
    var box = section.querySelector('.wizard-alert');
    if (!box) {
      box = document.createElement('div');
      box.className = 'alert error wizard-alert';
      box.setAttribute('role', 'alert');
      section.prepend(box);
    }
    box.textContent = text;
  }

  // ---- Step 2: free courts for the chosen time ----
  function loadAvailability() {
    var key = [val('date'), val('start_hour'), val('end_hour')].join('|');
    var status = form.querySelector('[data-avail-status]');
    if (key === availKey && avail) return;
    availKey = key;
    form.querySelectorAll('input[name=court]').forEach(function (r) { r.disabled = true; });
    status.textContent = 'Checking which courts are free…';
    status.className = 'muted small';
    var url = form.dataset.availability + '?date=' + encodeURIComponent(val('date')) + '&start=' + val('start_hour')
      + '&end=' + val('end_hour') + '&start_hour=' + val('start_hour') + '&end_hour=' + val('end_hour');
    fetch(url, {credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (data) {
      avail = data;
      if (data.error) { status.textContent = data.error; status.className = 'alert error small-alert'; return; }
      var free = 0;
      form.querySelectorAll('[data-court-opt]').forEach(function (lab) {
        var info = data.courts[lab.dataset.courtOpt] || {free: false, reason: 'Not available'};
        var radio = lab.querySelector('input');
        radio.disabled = !info.free;
        if (!info.free && radio.checked) radio.checked = false;
        lab.classList.toggle('off', !info.free);
        lab.querySelector('[data-court-note]').textContent = info.free ? peso(info.total) + ' rental' : info.reason;
        lab.dataset.total = info.total || 0;
        if (info.free) free++;
      });
      form.querySelectorAll('.op-venue').forEach(function (v) {
        v.classList.toggle('none-free', !v.querySelector('input[name=court]:not(:disabled)'));
      });
      status.className = data.clash ? 'alert error small-alert' : 'muted small';
      status.textContent = data.clash ? data.clash + ' Choose another time in step 1.'
        : free + ' court' + (free === 1 ? '' : 's') + ' free on ' + data.label + '. Courts that are closed or booked at that time cannot be chosen.';
      if (current === steps.length) review();
    }).catch(function () {
      availKey = '';
      status.className = 'alert error small-alert';
      status.textContent = 'Could not check the courts. Please try again.';
    });
  }

  // Search courts by name or location
  var search = form.querySelector('[data-court-search]');
  if (search) {
    search.addEventListener('input', function () {
      var q = search.value.trim().toLowerCase(), shown = 0;
      form.querySelectorAll('.op-venue').forEach(function (v) {
        var hit = !q || v.dataset.search.indexOf(q) !== -1;
        v.hidden = !hit;
        if (hit) shown++;
      });
      form.querySelector('[data-search-empty]').hidden = shown > 0;
    });
    search.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') ev.preventDefault(); });
  }

  // ---- Step 4: summary ----
  function review() {
    var set = function (k, text) { form.querySelectorAll('[data-review="' + k + '"]').forEach(function (el) { el.textContent = text; }); };
    var s = +val('start_hour'), e = +val('end_hour');
    var d = val('date') ? new Date(val('date') + 'T00:00:00') : null;
    set('name', val('name'));
    set('when', (d ? d.toLocaleDateString('en-US', {weekday: 'short', month: 'short', day: 'numeric', year: 'numeric'}) : '') + ', '
      + clock(s) + ' – ' + clock(e) + (e <= s ? ' (next day)' : ''));
    var c = form.querySelector('input[name=court]:checked');
    set('court', c ? c.dataset.venueName + ' · ' + c.dataset.courtName + ' (' + c.dataset.location + ')' : '—');
    var lab = c ? c.closest('[data-court-opt]') : null;
    set('rental', lab ? peso(lab.dataset.total) : '—');
    set('players', (val('max_participants') || '—') + ' players max');
    var skill = form.querySelector('input[name=skill_level]:checked');
    set('fee', (+val('registration_fee') > 0 ? peso(val('registration_fee')) + ' per player' : 'Free') + ' · ' + (skill ? skill.parentNode.textContent.trim() : ''));

    // Court rental by GCash only when that court has a GCash account
    var vid = c ? c.closest('[data-venue]').dataset.venue : null;
    var gc = avail && vid && avail.venues[vid] ? avail.venues[vid].gcash : null;
    var gRadio = form.querySelector('[data-gcash-radio]');
    gRadio.disabled = !gc;
    if (!gc && gRadio.checked) { gRadio.checked = false; gRadio.dispatchEvent(new Event('change', {bubbles: true})); }
    form.querySelector('[data-no-gcash]').hidden = !!gc;
    form.querySelectorAll('[data-gc]').forEach(function (el) { el.textContent = gc ? gc[el.dataset.gc] : ''; });
  }

  // ---- Buttons ----
  next.addEventListener('click', function () { if (stepValid(current)) show(current + 1); });
  prev.addEventListener('click', function () { show(current - 1); });
  form.querySelectorAll('[data-goto]').forEach(function (b) {
    b.addEventListener('click', function () { show(+b.dataset.goto); });
  });
  // Enter in a field moves to the next step instead of sending the form early
  form.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter' && ev.target.tagName === 'INPUT' && current < steps.length) {
      ev.preventDefault();
      next.click();
    }
  });
  // Changing the date or time asks for the free courts again
  ['date', 'start_hour', 'end_hour'].forEach(function (n) {
    if (form.elements[n]) form.elements[n].addEventListener('change', function () { availKey = ''; });
  });
  form.addEventListener('submit', function (ev) {
    for (var n = 1; n <= steps.length; n++) {
      if (!stepValid(n)) {
        ev.preventDefault();
        ev.stopImmediatePropagation();
        if (n !== current) show(n);
        return;
      }
    }
  }, true);

  // Cancel / X clears the popup: start again at step 1
  form.addEventListener('reset', function () {
    setTimeout(function () { availKey = ''; avail = null; show(1); }, 0);
  });

  show(Math.min(Math.max(+form.dataset.startStep || 1, 1), steps.length));
  if (current >= 2) loadAvailability();
});
