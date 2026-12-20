/* 우리집 가계부 — 화면 동작 (외부 라이브러리 없음) */
(function () {
  'use strict';

  var root = document.documentElement;
  root.classList.remove('no-js');
  root.classList.add('js');

  function $(sel, ctx) { return (ctx || document).querySelector(sel); }
  function $$(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
  function formatBytes(n) {
    if (n >= 1048576) return (n / 1048576).toFixed(1).replace(/\.0$/, '') + 'MB';
    if (n >= 1024) return Math.round(n / 1024) + 'KB';
    return n + 'B';
  }

  /* ---------------- 화면 테마 (설정 → 자동/라이트/다크) ---------------- */
  (function () {
    var form = $('[data-theme-form]');
    if (!form) return;
    var cookie = form.getAttribute('data-cookie');
    var path = form.getAttribute('data-path') || '/';
    var secure = form.getAttribute('data-secure') === '1';
    var status = $('[data-theme-status]', form);
    var colors = { light: '#F4F2ED', dark: '#141318' };
    var said = { auto: '기기 설정을 따르도록', light: '라이트 테마로', dark: '다크 테마로' };

    // 주소창·상태 표시줄 색 (theme-color) 도 고른 테마에 맞춤
    function setThemeColor(v) {
      var metas = $$('meta[name="theme-color"]');
      var keep = metas[0];
      metas.slice(1).forEach(function (m) { m.parentNode.removeChild(m); });
      if (v === 'auto') {
        keep.content = colors.light; keep.media = '(prefers-color-scheme: light)';
        var d = document.createElement('meta');
        d.name = 'theme-color'; d.content = colors.dark; d.media = '(prefers-color-scheme: dark)';
        keep.parentNode.insertBefore(d, keep.nextSibling);
      } else {
        keep.content = colors[v]; keep.removeAttribute('media');
      }
    }

    form.addEventListener('change', function (e) {
      var t = e.target;
      if (!t || t.name !== 'theme' || !said[t.value]) return;
      var v = t.value;
      root.classList.add('theme-switching');
      if (v === 'auto') root.removeAttribute('data-theme'); else root.setAttribute('data-theme', v);
      // 다음에 여는 페이지도 서버가 같은 테마로 그리도록 쿠키에 저장 (자동이면 지움)
      document.cookie = cookie + '=' + (v === 'auto' ? '' : v) + '; path=' + path + '; max-age=' + (v === 'auto' ? 0 : 31536000) + '; samesite=lax' + (secure ? '; secure' : '');
      setThemeColor(v);
      if (status) status.textContent = said[v] + ' 바꿨어요.';
      requestAnimationFrame(function () { requestAnimationFrame(function () { root.classList.remove('theme-switching'); }); });
    });
  })();

  /* ---------------- 금액 입력: 콤마 + 한글 읽기 ---------------- */
  function koreanAmount(n) {
    if (!n) return '';
    var eok = Math.floor(n / 1e8);
    var man = Math.floor((n % 1e8) / 1e4);
    var rest = n % 1e4;
    var parts = [];
    if (eok) parts.push(eok.toLocaleString('ko-KR') + '억');
    if (man) parts.push(man.toLocaleString('ko-KR') + '만');
    if (rest) parts.push(rest.toLocaleString('ko-KR'));
    return parts.join(' ') + '원';
  }

  function digitsOf(input) { return input.value.replace(/\D/g, ''); }

  function formatAmount(input) {
    var raw = input.value;
    var caret = input.selectionStart == null ? raw.length : input.selectionStart;
    var before = raw.slice(0, caret).replace(/\D/g, '').length;
    var digits = raw.replace(/\D/g, '').replace(/^0+(?=\d)/, '').slice(0, 10);
    var formatted = digits ? Number(digits).toLocaleString('ko-KR') : '';
    input.value = formatted;
    if (document.activeElement === input) {
      var pos = 0, seen = 0;
      while (pos < formatted.length && seen < before) {
        if (/\d/.test(formatted.charAt(pos))) seen++;
        pos++;
      }
      try { input.setSelectionRange(pos, pos); } catch (e) { /* 일부 브라우저 */ }
    }
    updateAmountHint(input);
  }

  function updateAmountHint(input) {
    var form = input.form;
    var hint = form ? $('[data-amount-hint]', form) : null;
    if (!hint) return;
    var n = Number(digitsOf(input) || 0);
    hint.textContent = n >= 10000 ? koreanAmount(n) : '';
  }

  $$('[data-amount]').forEach(function (input) {
    input.addEventListener('input', function () { formatAmount(input); });
    updateAmountHint(input);
  });

  document.addEventListener('click', function (e) {
    var add = e.target.closest('[data-add-amount]');
    if (add) {
      var input = $('[data-amount]', add.form || document);
      if (!input) return;
      var n = Number(digitsOf(input) || 0) + Number(add.getAttribute('data-add-amount'));
      input.value = String(Math.min(n, 9999999999));
      formatAmount(input);
      return;
    }
    var clear = e.target.closest('[data-clear-amount]');
    if (clear) {
      var target = $('[data-amount]', clear.form || document);
      if (target) { target.value = ''; formatAmount(target); target.focus(); }
    }
  });

  /* ---------------- 영수증: 촬영/선택 → 자동 축소 → 미리보기 ---------------- */
  var MAX_SIDE = 2000;
  var QUALITY = 0.85;

  function loadImage(file) {
    return new Promise(function (resolve, reject) {
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () { resolve({ img: img, url: url }); };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('decode')); };
      img.src = url;
    });
  }

  function compressImage(file) {
    if (!/^image\/(jpeg|png|webp|heic|heif)$/i.test(file.type) || !window.HTMLCanvasElement) {
      return Promise.resolve(file);
    }
    return loadImage(file).then(function (loaded) {
      var img = loaded.img;
      var w0 = img.naturalWidth, h0 = img.naturalHeight;
      URL.revokeObjectURL(loaded.url);
      if (!w0 || !h0) return file;
      var scale = Math.min(1, MAX_SIDE / Math.max(w0, h0));
      var isHeic = /hei[cf]/i.test(file.type);
      if (scale === 1 && !isHeic && file.size <= 700 * 1024) return file;
      var canvas = document.createElement('canvas');
      canvas.width = Math.round(w0 * scale);
      canvas.height = Math.round(h0 * scale);
      var ctx = canvas.getContext('2d');
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
      return new Promise(function (resolve) {
        canvas.toBlob(function (blob) {
          if (!blob || (blob.size >= file.size && !isHeic)) { resolve(file); return; }
          var name = (file.name || 'receipt').replace(/\.[^.]+$/, '') + '.jpg';
          try {
            resolve(new File([blob], name, { type: 'image/jpeg', lastModified: Date.now() }));
          } catch (e) {
            resolve(file);
          }
        }, 'image/jpeg', QUALITY);
      });
    }).catch(function () { return file; });
  }

  function setInputFile(input, file) {
    try {
      var dt = new DataTransfer();
      dt.items.add(file);
      input.files = dt.files;
      return true;
    } catch (e) {
      return false;
    }
  }

  $$('[data-receipt]').forEach(function (box) {
    var input = $('input[type="file"]', box);
    var preview = $('[data-receipt-preview]', box);
    var info = $('[data-receipt-info]', box);
    var defaultInfo = info ? info.innerHTML : '';
    var currentUrl = null;
    if (!input) return;

    $$('[data-pick]', box).forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (btn.getAttribute('data-pick') === 'camera') {
          input.setAttribute('accept', 'image/*');
          input.setAttribute('capture', 'environment');
        } else {
          input.setAttribute('accept', 'image/*,application/pdf');
          input.removeAttribute('capture');
        }
        input.click();
      });
    });

    function clearPreview() {
      if (currentUrl) { URL.revokeObjectURL(currentUrl); currentUrl = null; }
      preview.hidden = true;
      preview.textContent = '';
      if (info) info.innerHTML = defaultInfo;
    }

    function showPreview(file, originalSize) {
      clearPreview();
      preview.hidden = false;
      var canShow = /^image\/(jpeg|png|webp|gif)$/i.test(file.type);
      if (canShow) {
        currentUrl = URL.createObjectURL(file);
        var img = document.createElement('img');
        img.alt = '선택한 영수증 미리보기';
        img.src = currentUrl;
        preview.appendChild(img);
      } else {
        var card = document.createElement('div');
        card.className = 'file-card';
        card.textContent = file.name || '영수증 파일';
        preview.appendChild(card);
      }
      var remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'receipt-remove';
      remove.setAttribute('aria-label', '선택 취소');
      remove.innerHTML = '<svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';
      remove.addEventListener('click', function () {
        input.value = '';
        clearPreview();
      });
      preview.appendChild(remove);
      if (info) {
        var text = '선택됨 · ' + formatBytes(file.size);
        if (originalSize && originalSize > file.size) {
          text = '사진을 ' + formatBytes(originalSize) + ' → ' + formatBytes(file.size) + '로 줄였어요. 저장하면 구글 드라이브에 올라가요.';
        } else {
          text += ' · 저장하면 구글 드라이브에 올라가요.';
        }
        info.textContent = text;
      }
    }

    function handleFile(file) {
      if (!file) { clearPreview(); return; }
      if (info) info.textContent = '사진을 준비하는 중…';
      compressImage(file).then(function (out) {
        if (out !== file && !setInputFile(input, out)) out = file;
        showPreview(out, file.size);
        var max = Number(input.getAttribute('data-max') || 0);
        if (max && out.size > max && info) {
          info.textContent = '파일이 너무 커요 (' + formatBytes(out.size) + '). ' + formatBytes(max) + ' 이하로 골라 주세요.';
        }
      });
    }

    input.addEventListener('change', function () {
      handleFile(input.files && input.files[0]);
    });

    // PC: 끌어다 놓기
    ['dragenter', 'dragover'].forEach(function (type) {
      box.addEventListener(type, function (e) { e.preventDefault(); box.classList.add('is-dragover'); });
    });
    ['dragleave', 'drop'].forEach(function (type) {
      box.addEventListener(type, function () { box.classList.remove('is-dragover'); });
    });
    box.addEventListener('drop', function (e) {
      e.preventDefault();
      var file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
      if (file && setInputFile(input, file)) handleFile(file);
    });
  });

  $$('[data-remove-receipt]').forEach(function (cb) {
    var fig = cb.closest('[data-receipt-current]');
    cb.addEventListener('change', function () { if (fig) fig.classList.toggle('is-removed', cb.checked); });
  });

  /* ---------------- 폼: 확인창 / 중복 제출 방지 / 자동 제출 ---------------- */
  var lastSubmitter = null;
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('button[type="submit"], button:not([type])');
    if (btn && btn.form) lastSubmitter = btn;
  }, true);

  document.addEventListener('submit', function (e) {
    var form = e.target;
    var message = form.getAttribute('data-confirm');
    if (message && !window.confirm(message)) {
      e.preventDefault();
      return;
    }
    if (!form.hasAttribute('data-busy')) return;
    if (form.getAttribute('data-submitting')) { e.preventDefault(); return; }
    form.setAttribute('data-submitting', '1');
    var submitter = e.submitter || (lastSubmitter && lastSubmitter.form === form ? lastSubmitter : null);
    if (submitter && submitter.name) {
      var hidden = document.createElement('input');
      hidden.type = 'hidden';
      hidden.name = submitter.name;
      hidden.value = submitter.value;
      form.appendChild(hidden);
    }
    $$('button[type="submit"], button:not([type])', form).forEach(function (b) { b.disabled = true; });
    if (submitter) {
      submitter.classList.add('is-busy');
      var text = submitter.getAttribute('data-busy-text');
      if (text) {
        var span = $('span', submitter);
        if (span) span.textContent = text; else submitter.textContent = text;
      }
    }
  });

  // 뒤로 가기로 돌아왔을 때 버튼 다시 활성화
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return;
    $$('form[data-submitting]').forEach(function (form) {
      form.removeAttribute('data-submitting');
      $$('button', form).forEach(function (b) { b.disabled = false; b.classList.remove('is-busy'); });
    });
  });

  document.addEventListener('change', function (e) {
    var el = e.target;
    if (el.hasAttribute && el.hasAttribute('data-autosubmit') && el.form) {
      if (el.form.requestSubmit) el.form.requestSubmit(); else el.form.submit();
    }
  });

  // 월 선택: 지원 브라우저에서는 달력 열기, 미지원이면 숨김
  $$('.month-label input').forEach(function (inp) {
    if (inp.type !== 'month') { inp.style.display = 'none'; return; }
    inp.addEventListener('click', function () {
      if (typeof inp.showPicker === 'function') {
        try { inp.showPicker(); } catch (err) { /* 무시 */ }
      }
    });
  });

  /* ---------------- 차트 툴팁 ---------------- */
  var tip = $('.tip');
  var tipOwner = null;

  function showTip(el) {
    if (!tip) return;
    tipOwner = el;
    tip.textContent = '';
    var strong = document.createElement('strong');
    strong.textContent = el.getAttribute('data-tip-value') || '';
    var label = document.createElement('span');
    label.textContent = el.getAttribute('data-tip-label') || '';
    tip.appendChild(strong);
    tip.appendChild(label);
    tip.hidden = false;
    var anchor = $('.dc-bar, .rank-bar', el) || el;
    var r = anchor.getBoundingClientRect();
    var x = r.left + r.width / 2;
    var y = r.top;
    if (anchor.classList.contains('rank-bar')) { x = r.right; }
    var half = tip.offsetWidth / 2;
    x = Math.max(half + 8, Math.min(window.innerWidth - half - 8, x));
    if (y - tip.offsetHeight - 16 < 0) y = r.bottom + tip.offsetHeight + 20;
    tip.style.left = x + 'px';
    tip.style.top = y + 'px';
  }

  function hideTip() {
    if (tip) tip.hidden = true;
    tipOwner = null;
  }

  document.addEventListener('pointerover', function (e) {
    if (e.pointerType === 'touch') return;
    var el = e.target.closest('[data-tip-value]');
    if (el) showTip(el); else if (tipOwner) hideTip();
  });
  document.addEventListener('focusin', function (e) {
    var el = e.target.closest && e.target.closest('[data-tip-value]');
    if (el) showTip(el);
  });
  document.addEventListener('focusout', hideTip);
  window.addEventListener('scroll', hideTip, { passive: true });

  // 터치: 막대를 처음 누르면 값 표시, 한 번 더 누르면 그날 내역으로 이동
  document.addEventListener('click', function (e) {
    var col = e.target.closest('.dc-col[data-tip-value]');
    if (!col) { if (tipOwner && e.pointerType !== 'mouse') hideTip(); return; }
    var isTouch = window.matchMedia && window.matchMedia('(hover: none)').matches;
    if (isTouch && tipOwner !== col) {
      e.preventDefault();
      showTip(col);
    }
  });

  /* ---------------- 기타 ---------------- */
  document.addEventListener('click', function (e) {
    var copyBtn = e.target.closest('[data-copy]');
    if (copyBtn) {
      var field = $(copyBtn.getAttribute('data-copy'));
      if (!field) return;
      var label = $('span', copyBtn);
      var done = function () {
        if (label) {
          var old = label.textContent;
          label.textContent = '복사됨';
          setTimeout(function () { label.textContent = old; }, 1600);
        }
      };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(field.value).then(done, function () { field.select(); });
      } else {
        field.select();
        try { document.execCommand('copy'); done(); } catch (err) { /* 무시 */ }
      }
      return;
    }

    var toggle = e.target.closest('[data-toggle-password]');
    if (toggle) {
      var pw = $(toggle.getAttribute('data-toggle-password'));
      if (!pw) return;
      var show = pw.type === 'password';
      pw.type = show ? 'text' : 'password';
      toggle.setAttribute('aria-label', show ? '비밀번호 숨기기' : '비밀번호 보기');
      toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
      return;
    }

    var emoji = e.target.closest('[data-emoji]');
    if (emoji) {
      var wrap = emoji.closest('[data-emoji-target]');
      var target = wrap ? $(wrap.getAttribute('data-emoji-target')) : null;
      if (target) { target.value = emoji.getAttribute('data-emoji'); target.focus(); }
      return;
    }

    var dismiss = e.target.closest('[data-dismiss]');
    if (dismiss) {
      var flash = dismiss.closest('.flash');
      if (flash) flash.remove();
    }
  });

  /* ---------------- 소비 캘린더: 날짜를 누르면 그날 지출 보기 ---------------- */
  (function () {
    var cal = $('[data-cal]');
    var panel = $('[data-cal-panel]');
    if (!cal || !panel) return;
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function select(link, scroll) {
      var day = link.getAttribute('data-day');
      $$('.cal-day.is-selected', cal).forEach(function (el) {
        el.classList.remove('is-selected');
        el.removeAttribute('aria-current');
      });
      link.classList.add('is-selected');
      link.setAttribute('aria-current', 'true');

      var shown = null;
      $$('[data-cal-day]', panel).forEach(function (sec) {
        var on = sec.getAttribute('data-cal-day') === day;
        sec.hidden = !on;
        if (on) shown = sec;
      });
      var empty = $('[data-cal-empty]', panel);
      if (empty) {
        empty.hidden = !!shown;
        if (!shown) {
          $('[data-cal-empty-label]', empty).textContent = link.getAttribute('data-label');
          var add = $('[data-cal-add]', empty);
          if (add) add.setAttribute('href', 'expense.php?date=' + link.getAttribute('data-date'));
          shown = empty;
        }
      }
      var hint = $('[data-cal-hint]', panel);
      if (hint) hint.hidden = true;
      if (window.history && history.replaceState) history.replaceState(null, '', link.getAttribute('href'));

      // 휴대폰에서 아래 목록이 화면 밖이면 보이도록 살짝 내려 줍니다
      if (scroll && shown && shown.getBoundingClientRect().top > window.innerHeight - 140) {
        shown.scrollIntoView({ block: 'nearest', behavior: reduceMotion ? 'auto' : 'smooth' });
      }
    }

    cal.addEventListener('click', function (e) {
      var link = e.target.closest('.cal-day');
      if (!link || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button) return;
      e.preventDefault();
      select(link, true);
    });

    // 저장하고 돌아왔을 때(#e123): 그 지출이 있는 날을 선택하고 그 줄을 보여 줍니다
    var m = /^#e(\d+)$/.exec(location.hash);
    var row = m ? document.getElementById('e' + m[1]) : null;
    var sec = row ? row.closest('[data-cal-day]') : null;
    if (sec) {
      var link = $('.cal-day[data-day="' + sec.getAttribute('data-cal-day') + '"]', cal);
      if (link) select(link, false);
      row.scrollIntoView({ block: 'center' });
    }
  })();

  // 성공 알림은 잠시 뒤 자동으로 닫기
  setTimeout(function () {
    $$('.flash-success, .flash-info').forEach(function (el) {
      el.style.transition = 'opacity .4s ease';
      el.style.opacity = '0';
      setTimeout(function () { el.remove(); }, 450);
    });
  }, 5000);
})();
