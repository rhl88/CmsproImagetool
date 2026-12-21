/*!
 * 在线图片压缩工具（CMSPRO 应用 cmspro.imagetool 前台脚本）
 *
 * 全部处理在浏览器本地完成：图片不上传服务器，压缩结果通过 Blob 下载。
 * 依赖的编码器（AVIF / JXL / GIF / APNG）由应用 Assets/js/vendor/ 本地提供，
 * 路径通过 window.IMAGETOOL_ASSET_BASE 注入，不引用任何外部 CDN。
 */
(function () {
  'use strict';

  /* ============================================================
     基础工具
     ============================================================ */
  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  function clamp(n, a, b) { return Math.max(a, Math.min(b, n)); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); }
  function escAttr(s) { return esc(s); }

  var ICON_CIRCLE = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-circle size-2 fill-current text-current"><circle cx="12" cy="12" r="10"></circle></svg>';
  var ICON_X = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg>';
  var ICON_DL = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3.5 w-3.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" x2="12" y1="15" y2="3"></line></svg>';
  var ICON_IMAGE_PH = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"></rect><circle cx="9" cy="9" r="2"></circle><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"></path></svg>';
  var ICON_LINK = '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path>';
  var ICON_UNLINK = '<path d="M15 7h2a5 5 0 0 1 0 10h-2m-6 0H7A5 5 0 0 1 7 7h2"></path>';

  /* ============================================================
     默认配置（由后台「前台工具」设置项注入）与运行状态
     ============================================================ */
  var CFG = window.IMAGETOOL_CONFIG || {};
  var ASSET_BASE = String(window.IMAGETOOL_ASSET_BASE || '').replace(/\/+$/, '') || '/apps/cmspro.imagetool/js/vendor';
  var FORMATS = ['jpeg', 'png', 'avif', 'jxl', 'webp', 'gif', 'webp animated', 'apng'];

  var items = [];
  var seq = 0;
  var busyLabel = '';
  var state = {
    format: 'jpeg',
    quality: 75,
    resizeEnabled: false,
    resizeMode: 'ratio',
    scalePercent: '100',
    customW: '',
    customH: '',
    keepRatio: false,
    busy: false
  };

  var fileArea, startBtn, clearBtn, downloadBtn;

  /* 把后台注入的默认值收敛为合法状态 */
  function initStateFromConfig() {
    state.format = FORMATS.indexOf(CFG.format) >= 0 ? CFG.format : 'jpeg';
    var q = parseInt(CFG.quality, 10);
    state.quality = clamp(isFinite(q) ? q : 75, 50, 100);
    state.resizeEnabled = CFG.resizeEnabled === true || CFG.resizeEnabled === 1 || CFG.resizeEnabled === '1';
    state.resizeMode = CFG.resizeMode === 'custom' ? 'custom' : 'ratio';
    var sc = parseInt(CFG.scale, 10);
    state.scalePercent = String(clamp(isFinite(sc) && sc > 0 ? sc : 100, 1, 500));
    var w = parseInt(CFG.width, 10);
    var h = parseInt(CFG.height, 10);
    state.customW = (isFinite(w) && w > 0) ? String(clamp(w, 1, 9999)) : '';
    state.customH = (isFinite(h) && h > 0) ? String(clamp(h, 1, 9999)) : '';
  }

  /* ============================================================
     通用格式化
     ============================================================ */
  function fmtBytes(n) {
    if (!isFinite(n) || n < 0) return '—';
    if (n < 1024) return n + ' B';
    if (n < 1024 * 1024) return (n / 1024).toFixed(n < 10240 ? 1 : 0) + ' KB';
    return (n / 1024 / 1024).toFixed(2) + ' MB';
  }

  function savingsBadge(diff) {
    // diff > 0 表示变小，diff < 0 表示变大
    var pct = diff * 100;
    if (Math.abs(pct) < 0.05) return '<span class="badge badge-same">大小相近</span>';
    if (pct > 0) return '<span class="badge badge-save">节省 ' + (pct >= 10 ? Math.round(pct) : pct.toFixed(1)) + '%</span>';
    return '<span class="badge badge-grow">增大 ' + (Math.abs(pct) >= 10 ? Math.round(Math.abs(pct)) : Math.abs(pct).toFixed(1)) + '%</span>';
  }

  function toast(msg) {
    var box = $('#toast-box');
    if (!box) return;
    var el = document.createElement('div');
    el.className = 'toast';
    el.textContent = msg;
    box.appendChild(el);
    while (box.children.length > 3) box.removeChild(box.firstChild);
    setTimeout(function () {
      el.style.transition = 'opacity .2s ease';
      el.style.opacity = '0';
      setTimeout(function () { el.remove(); }, 220);
    }, 2600);
  }

  /* ============================================================
     设置：格式
     ============================================================ */
  function applyFormatUI() {
    $$('.fmt-radio').forEach(function (btn) {
      var on = btn.value === state.format;
      btn.setAttribute('aria-checked', on ? 'true' : 'false');
      btn.setAttribute('data-state', on ? 'checked' : 'unchecked');
      btn.innerHTML = on ? '<span data-state="checked" class="flex items-center justify-center">' + ICON_CIRCLE + '</span>' : '';
    });
  }

  function setFormat(fmt) {
    if (state.busy) return;
    state.format = fmt;
    applyFormatUI();
    onSettingsChanged();
  }

  /* ============================================================
     设置：质量滑块（50–100）
     ============================================================ */
  function applyQualityUI() {
    var q = state.quality;
    var pct = (q - 50) / 50 * 100;
    $('#quality-range').style.right = (100 - pct) + '%';
    $('#quality-thumb-wrap').style.left = 'calc(' + pct + '% + 0px)';
    $('#quality-thumb').setAttribute('aria-valuenow', String(q));
    $('#quality-value').textContent = q + '%';
  }

  function setQuality(q, silent) {
    if (!silent && state.busy) return;
    q = clamp(Math.round(q), 50, 100);
    var changed = q !== state.quality;
    state.quality = q;
    applyQualityUI();
    if (changed && !silent) onSettingsChanged();
  }

  /* ============================================================
     设置：尺寸（按比例缩放 / 自定义尺寸）
     ============================================================ */
  function parseScale() {
    var n = parseFloat(state.scalePercent);
    return isFinite(n) && n > 0 ? n : 100;
  }

  function applyScaleUI(skipInput) {
    var v = clamp(Math.round(parseScale()), 1, 500);
    var ratio = clamp((v - 10) / 190, 0, 1);
    $('#scale-range').style.right = (100 - ratio * 100) + '%';
    $('#scale-thumb-wrap').style.left = 'calc(' + (ratio * 100) + '% + 0px)';
    $('#scale-thumb').setAttribute('aria-valuenow', String(v));
    if (!skipInput) $('#scale-percent').value = String(v);
    $$('.chip[data-scale]').forEach(function (b) {
      b.setAttribute('aria-pressed', Number(b.dataset.scale) === v ? 'true' : 'false');
    });
  }

  function setScalePercent(val) {
    if (state.busy) { applyScaleUI(); return; }
    state.scalePercent = String(val);
    applyScaleUI();
    onSettingsChanged();
  }

  function applyResizeUI() {
    var sw = $('#resize-enabled');
    var thumb = sw.querySelector('[data-slot="switch-thumb"]');
    sw.setAttribute('aria-checked', state.resizeEnabled ? 'true' : 'false');
    sw.setAttribute('data-state', state.resizeEnabled ? 'checked' : 'unchecked');
    thumb.setAttribute('data-state', state.resizeEnabled ? 'checked' : 'unchecked');
    $('#resize-panel').hidden = !state.resizeEnabled;
    $$('.seg-btn').forEach(function (b) {
      b.setAttribute('aria-selected', b.dataset.resizeMode === state.resizeMode ? 'true' : 'false');
    });
    $('#panel-ratio').hidden = state.resizeMode !== 'ratio';
    $('#panel-custom').hidden = state.resizeMode !== 'custom';
    var lock = $('#ratio-lock');
    lock.setAttribute('data-locked', state.keepRatio ? 'true' : 'false');
    lock.setAttribute('aria-pressed', state.keepRatio ? 'true' : 'false');
    lock.setAttribute('title', state.keepRatio ? '已锁定宽高比（点击解除）' : '锁定宽高比');
    lock.setAttribute('aria-label', lock.getAttribute('title'));
    $('#ratio-lock-icon').innerHTML = state.keepRatio ? ICON_LINK : ICON_UNLINK;
    applyScaleUI();
  }

  /* 计算某张图片的输出尺寸 */
  function computeTargetSize(w0, h0) {
    if (!state.resizeEnabled) return [w0, h0];
    if (state.resizeMode === 'ratio') {
      var p = clamp(parseScale(), 1, 500) / 100;
      return [Math.max(1, Math.round(w0 * p)), Math.max(1, Math.round(h0 * p))];
    }
    var W = parseInt(state.customW, 10) || 0;
    var H = parseInt(state.customH, 10) || 0;
    W = clamp(W, 0, 9999);
    H = clamp(H, 0, 9999);
    if (!W && !H) return [w0, h0];
    if (state.keepRatio) {
      if (W && H) {
        var s = Math.min(W / w0, H / h0);
        return [Math.max(1, Math.round(w0 * s)), Math.max(1, Math.round(h0 * s))];
      }
      if (W) return [W, Math.max(1, Math.round(H * h0 / w0))];
      return [Math.max(1, Math.round(W * w0 / h0)), H];
    }
    if (W && H) return [W, H];
    if (W) return [W, Math.max(1, Math.round(W * h0 / w0))];
    return [Math.max(1, Math.round(H * w0 / h0)), H];
  }

  /* 设置变更：已有压缩结果失效，回到“待压缩” */
  function onSettingsChanged() {
    if (state.busy) return;
    var changed = false;
    for (var i = 0; i < items.length; i++) {
      var it = items[i];
      if (it.status === 'done' && it.result) {
        URL.revokeObjectURL(it.result.url);
        it.result = null;
        it.status = 'pending';
        it.progress = 0;
        changed = true;
      } else if (it.status === 'error' && !it.fatal) {
        it.status = 'pending';
        it.error = '';
        changed = true;
      }
    }
    if (changed) renderFileArea();
    updateButtons();
  }

  /* ============================================================
     滑块绑定（指针拖拽 + 键盘）
     ============================================================ */
  function bindSlider(sliderEl, trackEl, getVal, setVal, min, max, step) {
    var dragging = false;
    function valFromEvent(e) {
      var r = trackEl.getBoundingClientRect();
      if (!r.width) return getVal();
      var ratio = clamp((e.clientX - r.left) / r.width, 0, 1);
      return Math.round((min + ratio * (max - min)) / step) * step;
    }
    sliderEl.addEventListener('pointerdown', function (e) {
      if (e.button !== undefined && e.button !== 0) return;
      dragging = true;
      try { sliderEl.setPointerCapture(e.pointerId); } catch (_) { }
      setVal(valFromEvent(e));
      e.preventDefault();
    });
    sliderEl.addEventListener('pointermove', function (e) {
      if (dragging) setVal(valFromEvent(e));
    });
    function end(e) {
      if (!dragging) return;
      dragging = false;
      try { sliderEl.releasePointerCapture(e.pointerId); } catch (_) { }
    }
    sliderEl.addEventListener('pointerup', end);
    sliderEl.addEventListener('pointercancel', end);
    var thumb = sliderEl.querySelector('[role="slider"]');
    if (thumb) {
      thumb.addEventListener('keydown', function (e) {
        var v = getVal();
        if (e.key === 'ArrowRight' || e.key === 'ArrowUp') v += step;
        else if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') v -= step;
        else if (e.key === 'Home') v = min;
        else if (e.key === 'End') v = max;
        else return;
        e.preventDefault();
        setVal(clamp(v, min, max));
      });
    }
  }

  /* ============================================================
     文件添加 / 删除 / 清空
     ============================================================ */
  function isImageFile(f) {
    if (f.type && /^image\//.test(f.type)) return true;
    return /\.(jpe?g|jfif|png|apng|webp|avif|jxl|gif|bmp|svg|tiff?)$/i.test(f.name || '');
  }

  function decodeImage(file) {
    if (typeof createImageBitmap === 'function') {
      return createImageBitmap(file).catch(function () { return decodeWithImg(file); });
    }
    return decodeWithImg(file);
  }

  function decodeWithImg(file) {
    return new Promise(function (resolve, reject) {
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        var w = img.naturalWidth, h = img.naturalHeight;
        // 转成 ImageBitmap，便于统一释放与绘制
        if (typeof createImageBitmap === 'function') {
          createImageBitmap(img).then(function (bmp) {
            URL.revokeObjectURL(url);
            resolve(bmp);
          }).catch(function () {
            URL.revokeObjectURL(url);
            resolve(img);
          });
        } else {
          resolve(img);
        }
      };
      img.onerror = function () {
        URL.revokeObjectURL(url);
        reject(new Error('无法解码该图片'));
      };
      img.src = url;
    });
  }

  function reportDecodeError(item) {
    item.fatal = true;
    item.status = 'error';
    item.error = '无法读取该图片（当前浏览器不支持此格式）';
    if (items.indexOf(item) !== -1) {
      renderFileArea();
      updateButtons();
    }
  }

  function addOne(file) {
    var item = {
      id: ++seq,
      file: file,
      name: file.name || 'image',
      size: file.size || 0,
      status: 'pending',
      error: '',
      fatal: false,
      result: null,
      width: 0,
      height: 0,
      progress: 0,
      thumbUrl: null
    };
    if (!/\.jxl$/i.test(item.name) && file.type !== 'image/jxl') {
      try { item.thumbUrl = URL.createObjectURL(file); } catch (_) { item.thumbUrl = null; }
    }
    items.push(item);
    decodeImage(file).then(function (bmp) {
      item.width = bmp.width || bmp.naturalWidth || 0;
      item.height = bmp.height || bmp.naturalHeight || 0;
      if (bmp && typeof bmp.close === 'function') { try { bmp.close(); } catch (_) { } }
      if (items.indexOf(item) !== -1 && item.status === 'pending') renderFileArea();
    }).catch(function () {
      reportDecodeError(item);
    });
    return item;
  }

  function addFiles(fileList) {
    if (state.busy) { toast('正在压缩中，请稍候…'); return; }
    var files = Array.prototype.slice.call(fileList || []);
    if (!files.length) return;
    var imgs = files.filter(isImageFile);
    if (imgs.length < files.length) toast('已跳过 ' + (files.length - imgs.length) + ' 个非图片文件');
    if (!imgs.length) return;
    imgs.forEach(function (f) { addOne(f); });
    renderFileArea();
    updateButtons();
  }

  function clearItems() {
    items.forEach(function (it) {
      if (it.thumbUrl) { try { URL.revokeObjectURL(it.thumbUrl); } catch (_) { } }
      if (it.result) { try { URL.revokeObjectURL(it.result.url); } catch (_) { } }
    });
    items.length = 0;
  }

  function findItem(id) {
    for (var i = 0; i < items.length; i++) if (items[i].id === id) return items[i];
    return null;
  }

  function removeItem(id) {
    if (state.busy) return;
    for (var i = 0; i < items.length; i++) {
      if (items[i].id === id) {
        var it = items[i];
        if (it.thumbUrl) { try { URL.revokeObjectURL(it.thumbUrl); } catch (_) { } }
        if (it.result) { try { URL.revokeObjectURL(it.result.url); } catch (_) { } }
        items.splice(i, 1);
        break;
      }
    }
    renderFileArea();
    updateButtons();
  }

  /* ============================================================
     文件列表渲染
     ============================================================ */
  function renderItem(it) {
    var thumb = it.thumbUrl
      ? '<img src="' + escAttr(it.thumbUrl) + '" alt="" loading="lazy">'
      : ICON_IMAGE_PH;
    var origMeta = it.width && it.height
      ? '原始：' + it.width + '×' + it.height + (it.size ? ' · ' + fmtBytes(it.size) : '')
      : '原始：' + fmtBytes(it.size);
    var statusHtml = '';
    var progressHtml = '';
    if (it.status === 'pending') {
      statusHtml = '<span class="status-pending">待压缩</span>';
    } else if (it.status === 'working') {
      statusHtml = '<span class="status-working"><i class="spin"></i>压缩中…</span>';
      progressHtml = '<div class="progress"><i style="width:' + clamp(it.progress, 5, 100) + '%"></i></div>';
    } else if (it.status === 'error') {
      statusHtml = '<span class="status-error">' + esc(it.error || '压缩失败') + '</span>';
    }
    var side = '';
    if (it.status === 'done' && it.result) {
      var r = it.result;
      var diff = it.size > 0 ? (1 - r.size / it.size) : 0;
      side += '<div class="file-result">→ <b>' + r.width + '×' + r.height + '</b> · <b>' + fmtBytes(r.size) + '</b><br>' + savingsBadge(diff) + '</div>';
      if (!state.busy) {
        side += '<button type="button" class="btn-sm" data-dl="' + it.id + '" title="下载压缩后的图片">' + ICON_DL + '下载</button>';
      }
    }
    if (!state.busy) {
      side += '<button type="button" class="icon-btn" data-rm="' + it.id + '" aria-label="移除" title="移除">' + ICON_X + '</button>';
    }
    return '<div class="file-item" data-id="' + it.id + '">' +
      '<div class="file-thumb">' + thumb + '</div>' +
      '<div class="file-main">' +
        '<div class="file-name" title="' + escAttr(it.name) + '">' + esc(it.name) + '</div>' +
        '<div class="file-meta"><span>' + origMeta + '</span>' + statusHtml + '</div>' +
        progressHtml +
      '</div>' +
      '<div class="file-side">' + side + '</div>' +
    '</div>';
  }

  function renderFileArea() {
    if (!fileArea) return;
    if (!items.length) { fileArea.innerHTML = ''; return; }
    var done = items.filter(function (i) { return i.status === 'done' && i.result; });
    var origAll = items.reduce(function (s, i) { return s + (i.size || 0); }, 0);
    var right;
    if (done.length) {
      var origDone = done.reduce(function (s, i) { return s + i.size; }, 0);
      var newDone = done.reduce(function (s, i) { return s + i.result.size; }, 0);
      var diff = origDone > 0 ? (1 - newDone / origDone) : 0;
      right = '<span class="muted">已压缩 ' + done.length + '/' + items.length + ' 张 · 原始 ' + fmtBytes(origDone) + ' → 压缩后 ' + fmtBytes(newDone) + ' ' + savingsBadge(diff) + '</span>';
    } else {
      right = '<span class="muted">原始总计 ' + fmtBytes(origAll) + '</span>';
    }
    var html = '<div class="file-summary" style="margin-bottom:12px"><span>已选择 <b>' + items.length + '</b> 张图片</span>' + right + '</div>';
    html += '<div class="file-list">';
    for (var i = 0; i < items.length; i++) html += renderItem(items[i]);
    html += '</div>';
    fileArea.innerHTML = html;
  }

  function updateButtons() {
    var busy = state.busy;
    startBtn.disabled = busy || items.length === 0;
    clearBtn.disabled = busy || items.length === 0;
    var hasDone = items.some(function (i) { return i.status === 'done' && i.result; });
    downloadBtn.disabled = busy || !hasDone;
    startBtn.textContent = busy ? busyLabel : '开始压缩';
  }

  /* ============================================================
     压缩核心：尺寸计算、绘制、各格式编码
     ============================================================ */
  function drawResized(src, sw, sh, tw, th, flatten) {
    // 大幅缩小时逐级减半，避免一次性缩小造成的锯齿
    var cur = src, cw = sw, ch = sh;
    while (cw >= tw * 2 && ch >= th * 2 && cw > 2 && ch > 2) {
      cw = Math.max(tw, Math.floor(cw / 2));
      ch = Math.max(th, Math.floor(ch / 2));
      var tmp = document.createElement('canvas');
      tmp.width = cw; tmp.height = ch;
      var tctx = tmp.getContext('2d');
      tctx.imageSmoothingEnabled = true;
      tctx.imageSmoothingQuality = 'high';
      tctx.drawImage(cur, 0, 0, cw, ch);
      cur = tmp;
    }
    var canvas = document.createElement('canvas');
    canvas.width = tw; canvas.height = th;
    var ctx = canvas.getContext('2d');
    if (flatten) {
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, tw, th);
    }
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(cur, 0, 0, tw, th);
    return canvas;
  }

  function canvasToBlob(canvas, type, quality) {
    return new Promise(function (resolve) {
      canvas.toBlob(function (blob) { resolve(blob || null); }, type, quality);
    });
  }

  var codecCache = {};
  function loadEsm(key, path) {
    if (!codecCache[key]) {
      codecCache[key] = import(ASSET_BASE + path).catch(function (err) {
        delete codecCache[key];
        throw new Error('编码器加载失败，请刷新页面后重试（' + (err && err.message ? err.message : '资源加载错误') + '）');
      });
    }
    return codecCache[key];
  }

  /* 各格式编码器均由应用本地 Assets/js/vendor/ 提供 */
  var CODECS = {
    avif: '/jsquash/avif/avif.js',
    jxl: '/jsquash/jxl/jxl.js',
    gifenc: '/gifenc.js',
    upng: '/upng.js'
  };

  async function encodeCanvas(canvas, format, quality) {
    var q = clamp(quality, 1, 100) / 100;
    var blob;
    if (format === 'jpeg') {
      blob = await canvasToBlob(canvas, 'image/jpeg', q);
      if (!blob) throw new Error('JPG 编码失败');
      return { blob: blob, ext: 'jpg' };
    }
    if (format === 'png') {
      blob = await canvasToBlob(canvas, 'image/png');
      if (!blob) throw new Error('PNG 编码失败');
      return { blob: blob, ext: 'png' };
    }
    if (format === 'webp' || format === 'webp animated') {
      blob = await canvasToBlob(canvas, 'image/webp', q);
      if (!blob || !/webp/.test(blob.type)) throw new Error('当前浏览器不支持 WEBP 编码');
      return { blob: blob, ext: 'webp' };
    }
    if (format === 'avif') {
      var actx = canvas.getContext('2d');
      var aimg = actx.getImageData(0, 0, canvas.width, canvas.height);
      var amod = await loadEsm('avif', CODECS.avif);
      var aenc = amod.default || amod.encode;
      var abuf = await aenc(aimg, { quality: Math.round(q * 100), speed: 6 });
      return { blob: new Blob([abuf], { type: 'image/avif' }), ext: 'avif' };
    }
    if (format === 'jxl') {
      var jctx = canvas.getContext('2d');
      var jimg = jctx.getImageData(0, 0, canvas.width, canvas.height);
      var jmod = await loadEsm('jxl', CODECS.jxl);
      var jenc = jmod.default || jmod.encode;
      var jbuf = await jenc(jimg, { quality: Math.round(q * 100), effort: 5 });
      return { blob: new Blob([jbuf], { type: 'image/jxl' }), ext: 'jxl' };
    }
    if (format === 'gif') {
      var gctx = canvas.getContext('2d');
      var gimg = gctx.getImageData(0, 0, canvas.width, canvas.height);
      var gmod = await loadEsm('gifenc', CODECS.gifenc);
      var palette = gmod.quantize(gimg.data, 256, { format: 'rgb565' });
      var index = gmod.applyPalette(gimg.data, palette, 'rgb565');
      var gif = gmod.GIFEncoder();
      gif.writeFrame(index, canvas.width, canvas.height, { palette: palette });
      gif.finish();
      var gbytes = gif.bytes();
      return { blob: new Blob([gbytes], { type: 'image/gif' }), ext: 'gif' };
    }
    if (format === 'apng') {
      var pctx = canvas.getContext('2d');
      var pimg = pctx.getImageData(0, 0, canvas.width, canvas.height);
      var pmod = await loadEsm('upng', CODECS.upng);
      var U = pmod.default || pmod;
      var colors = quality >= 100 ? 0 : Math.max(2, Math.round(256 * quality / 100));
      var png = U.encode([pimg.data.buffer], canvas.width, canvas.height, colors);
      return { blob: new Blob([png], { type: 'image/apng' }), ext: 'apng' };
    }
    throw new Error('不支持的输出格式');
  }

  function outputName(origName, ext) {
    var base = String(origName || 'image').replace(/\.[^.\\/]+$/, '');
    if (!base) base = 'image';
    return base + '.' + ext;
  }

  async function compressItem(it) {
    var bmp = await decodeImage(it.file);
    var w0 = bmp.width || bmp.naturalWidth || 0;
    var h0 = bmp.height || bmp.naturalHeight || 0;
    if (!w0 || !h0) throw new Error('无法读取图片尺寸');
    it.width = w0; it.height = h0;
    var target = computeTargetSize(w0, h0);
    var tw = target[0], th = target[1];
    if (tw > 16384 || th > 16384 || tw * th > 260000000) {
      throw new Error('目标尺寸过大（' + tw + '×' + th + '），请调小尺寸');
    }
    it.progress = 35;
    renderFileArea();
    var fmt = state.format;
    var canvas = drawResized(bmp, w0, h0, tw, th, fmt === 'jpeg');
    if (bmp && typeof bmp.close === 'function') { try { bmp.close(); } catch (_) { } }
    it.progress = 60;
    renderFileArea();
    var out = await encodeCanvas(canvas, fmt, state.quality);
    // 主动释放画布内存
    canvas.width = 0; canvas.height = 0;
    it.progress = 92;
    renderFileArea();
    if (!out || !out.blob || out.blob.size === 0) throw new Error('编码失败');
    it.result = {
      blob: out.blob,
      url: URL.createObjectURL(out.blob),
      size: out.blob.size,
      width: tw,
      height: th,
      ext: out.ext,
      name: outputName(it.name, out.ext)
    };
  }

  async function startCompression() {
    if (state.busy) return;
    if (!items.length) { toast('请先选择图片'); return; }
    for (var i = 0; i < items.length; i++) {
      var it0 = items[i];
      if (it0.result) { try { URL.revokeObjectURL(it0.result.url); } catch (_) { } it0.result = null; }
      it0.error = '';
      it0.progress = 0;
      it0.status = 'pending';
    }
    state.busy = true;
    var total = items.length, ok = 0, fail = 0;
    busyLabel = '压缩中…';
    renderFileArea();
    updateButtons();
    for (var idx = 0; idx < total; idx++) {
      var it = items[idx];
      if (items.indexOf(it) === -1) continue;
      busyLabel = total > 1 ? ('压缩中… ' + (idx + 1) + '/' + total) : '压缩中…';
      startBtn.textContent = busyLabel;
      it.status = 'working';
      it.progress = 10;
      renderFileArea();
      try {
        await compressItem(it);
        it.status = 'done';
        it.progress = 100;
        ok++;
      } catch (err) {
        if (window.console && console.error) console.error('[compress]', it.name, err);
        it.status = 'error';
        it.error = (err && err.message) ? err.message : '压缩失败';
        fail++;
      }
      renderFileArea();
      // 让出主线程，保证进度可刷新
      await new Promise(function (r) { setTimeout(r, 0); });
    }
    state.busy = false;
    renderFileArea();
    updateButtons();
    if (fail === 0) toast('压缩完成：' + ok + ' 张图片已处理');
    else if (ok > 0) toast('压缩完成：成功 ' + ok + ' 张，失败 ' + fail + ' 张');
    else toast('压缩失败，请查看图片下方的错误信息');
  }

  /* ============================================================
     下载：单张 / ZIP 打包
     ============================================================ */
  function downloadBlob(blob, filename) {
    var a = document.createElement('a');
    var url = URL.createObjectURL(blob);
    a.href = url;
    a.download = filename;
    a.style.display = 'none';
    document.body.appendChild(a);
    a.click();
    setTimeout(function () {
      try { a.remove(); } catch (_) { }
      try { URL.revokeObjectURL(url); } catch (_) { }
    }, 10000);
  }

  var CRC_TABLE = (function () {
    var t = new Uint32Array(256);
    for (var n = 0; n < 256; n++) {
      var c = n;
      for (var k = 0; k < 8; k++) c = (c & 1) ? (0xEDB88320 ^ (c >>> 1)) : (c >>> 1);
      t[n] = c >>> 0;
    }
    return t;
  })();

  function crc32(u8) {
    var c = 0xFFFFFFFF;
    for (var i = 0; i < u8.length; i++) c = CRC_TABLE[(c ^ u8[i]) & 0xFF] ^ (c >>> 8);
    return (c ^ 0xFFFFFFFF) >>> 0;
  }

  function makeZip(entries) {
    var enc = new TextEncoder();
    var now = new Date();
    var dosTime = ((now.getHours() & 31) << 11) | ((now.getMinutes() & 63) << 5) | ((now.getSeconds() >> 1) & 31);
    var dosDate = (((now.getFullYear() - 1980) & 127) << 9) | (((now.getMonth() + 1) & 15) << 5) | (now.getDate() & 31);
    var localParts = [], centralParts = [], offset = 0;
    for (var i = 0; i < entries.length; i++) {
      var en = entries[i];
      var nameBytes = enc.encode(en.name);
      var crc = crc32(en.data);
      var size = en.data.length;
      var lh = new Uint8Array(30 + nameBytes.length);
      var lv = new DataView(lh.buffer);
      lv.setUint32(0, 0x04034b50, true);
      lv.setUint16(4, 20, true);
      lv.setUint16(6, 0x0800, true);
      lv.setUint16(8, 0, true);
      lv.setUint16(10, dosTime, true);
      lv.setUint16(12, dosDate, true);
      lv.setUint32(14, crc, true);
      lv.setUint32(18, size, true);
      lv.setUint32(22, size, true);
      lv.setUint16(26, nameBytes.length, true);
      lv.setUint16(28, 0, true);
      lh.set(nameBytes, 30);
      localParts.push(lh, en.data);
      var ch = new Uint8Array(46 + nameBytes.length);
      var cv = new DataView(ch.buffer);
      cv.setUint32(0, 0x02014b50, true);
      cv.setUint16(4, 20, true);
      cv.setUint16(6, 20, true);
      cv.setUint16(8, 0x0800, true);
      cv.setUint16(10, 0, true);
      cv.setUint16(12, dosTime, true);
      cv.setUint16(14, dosDate, true);
      cv.setUint32(16, crc, true);
      cv.setUint32(20, size, true);
      cv.setUint32(24, size, true);
      cv.setUint16(28, nameBytes.length, true);
      cv.setUint16(30, 0, true);
      cv.setUint16(32, 0, true);
      cv.setUint16(34, 0, true);
      cv.setUint16(36, 0, true);
      cv.setUint32(38, 0, true);
      cv.setUint32(42, offset, true);
      ch.set(nameBytes, 46);
      centralParts.push(ch);
      offset += lh.length + size;
    }
    var centralSize = 0;
    for (var j = 0; j < centralParts.length; j++) centralSize += centralParts[j].length;
    var eocd = new Uint8Array(22);
    var ev = new DataView(eocd.buffer);
    ev.setUint32(0, 0x06054b50, true);
    ev.setUint16(4, 0, true);
    ev.setUint16(6, 0, true);
    ev.setUint16(8, entries.length, true);
    ev.setUint16(10, entries.length, true);
    ev.setUint32(12, centralSize, true);
    ev.setUint32(16, offset, true);
    ev.setUint16(20, 0, true);
    return new Blob(localParts.concat(centralParts, [eocd]), { type: 'application/zip' });
  }

  async function downloadAll() {
    var done = items.filter(function (i) { return i.status === 'done' && i.result; });
    if (!done.length) return;
    if (done.length === 1) {
      downloadBlob(done[0].result.blob, done[0].result.name);
      return;
    }
    try {
      toast('正在打包 ' + done.length + ' 张图片…');
      var used = {}, files = [];
      for (var i = 0; i < done.length; i++) {
        var it = done[i];
        var data = new Uint8Array(await it.result.blob.arrayBuffer());
        var name = it.result.name;
        var m = name.match(/\.[^.]+$/);
        var ext = m ? m[0] : '';
        var base = ext ? name.slice(0, -ext.length) : name;
        var k = 1;
        while (used[name.toLowerCase()]) { name = base + ' (' + (k++) + ')' + ext; }
        used[name.toLowerCase()] = true;
        files.push({ name: name, data: data });
      }
      var zip = makeZip(files);
      downloadBlob(zip, 'compressed-images.zip');
      toast('已打包下载 ' + files.length + ' 张图片');
    } catch (err) {
      if (window.console && console.error) console.error('[zip]', err);
      toast('打包失败：' + (err && err.message ? err.message : '未知错误'));
    }
  }

  /* ============================================================
     初始化与事件绑定
     ============================================================ */
  function init() {
    fileArea = $('#file-area');
    startBtn = $('#start-btn');
    clearBtn = $('#clear-btn');
    downloadBtn = $('#download-btn');

    /* --- 先套用后台注入的默认参数，再绑定交互 --- */
    initStateFromConfig();
    applyFormatUI();
    applyQualityUI();
    $('#custom-width').value = state.customW;
    $('#custom-height').value = state.customH;
    applyResizeUI();

    /* --- 格式 --- */
    var formatGroup = $('#format-group');
    formatGroup.addEventListener('click', function (e) {
      var btn = e.target.closest('.fmt-radio');
      if (btn) { setFormat(btn.value); return; }
      var label = e.target.closest('label[for]');
      if (label) {
        var target = document.getElementById(label.getAttribute('for'));
        if (target && target.classList.contains('fmt-radio')) setFormat(target.value);
      }
    });

    /* --- 质量滑块 --- */
    bindSlider($('#quality-slider'), $('#quality-track'), function () { return state.quality; }, function (v) { setQuality(v); }, 50, 100, 1);
    $$('.q-preset').forEach(function (b) {
      b.addEventListener('click', function () { setQuality(Number(b.dataset.q)); });
    });

    /* --- 尺寸开关 --- */
    $('#resize-enabled').addEventListener('click', function () {
      if (state.busy) return;
      state.resizeEnabled = !state.resizeEnabled;
      applyResizeUI();
      onSettingsChanged();
    });

    /* --- 尺寸模式 --- */
    $$('.seg-btn').forEach(function (b) {
      b.addEventListener('click', function () {
        if (state.busy) return;
        if (state.resizeMode === b.dataset.resizeMode) return;
        state.resizeMode = b.dataset.resizeMode;
        applyResizeUI();
        onSettingsChanged();
      });
    });

    /* --- 按比例缩放 --- */
    bindSlider($('#scale-slider'), $('#scale-track'), function () { return clamp(Math.round(parseScale()), 10, 200); }, function (v) {
      setScalePercent(clamp(Math.round(v), 10, 200));
    }, 10, 200, 1);
    var scaleInput = $('#scale-percent');
    scaleInput.addEventListener('input', function () {
      if (state.busy) { applyScaleUI(); return; }
      state.scalePercent = scaleInput.value;
      applyScaleUI(true);
      onSettingsChanged();
    });
    scaleInput.addEventListener('change', function () {
      var n = parseFloat(scaleInput.value);
      if (!isFinite(n)) n = 100;
      n = clamp(Math.round(n), 1, 500);
      state.scalePercent = String(n);
      scaleInput.value = String(n);
      applyScaleUI();
      onSettingsChanged();
    });
    $$('.chip[data-scale]').forEach(function (b) {
      b.addEventListener('click', function () { setScalePercent(Number(b.dataset.scale)); });
    });

    /* --- 自定义尺寸 --- */
    var wInput = $('#custom-width'), hInput = $('#custom-height');
    function bindDimInput(input, key) {
      input.addEventListener('input', function () {
        if (state.busy) return;
        state[key] = input.value;
        onSettingsChanged();
      });
      input.addEventListener('change', function () {
        var n = parseInt(input.value, 10);
        if (!isFinite(n) || n <= 0) { input.value = ''; state[key] = ''; }
        else { n = clamp(n, 1, 9999); input.value = String(n); state[key] = String(n); }
        onSettingsChanged();
      });
    }
    bindDimInput(wInput, 'customW');
    bindDimInput(hInput, 'customH');
    $('#ratio-lock').addEventListener('click', function () {
      if (state.busy) return;
      state.keepRatio = !state.keepRatio;
      applyResizeUI();
      onSettingsChanged();
    });

    /* --- 文件选择 & 拖放 --- */
    var dz = $('#dropzone'), fileInput = $('#file-input');
    dz.addEventListener('click', function () { if (!state.busy) fileInput.click(); });
    dz.addEventListener('keydown', function (e) {
      if ((e.key === 'Enter' || e.key === ' ') && !state.busy) { e.preventDefault(); fileInput.click(); }
    });
    fileInput.addEventListener('change', function () { addFiles(fileInput.files); fileInput.value = ''; });
    ['dragenter', 'dragover'].forEach(function (ev) {
      dz.addEventListener(ev, function (e) { e.preventDefault(); e.stopPropagation(); dz.classList.add('dropzone-drag'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      dz.addEventListener(ev, function (e) { e.preventDefault(); e.stopPropagation(); dz.classList.remove('dropzone-drag'); });
    });
    dz.addEventListener('drop', function (e) {
      var dt = e.dataTransfer;
      if (dt && dt.files && dt.files.length) addFiles(dt.files);
    });
    window.addEventListener('dragover', function (e) {
      if (e.dataTransfer && e.dataTransfer.types && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') !== -1) e.preventDefault();
    });
    window.addEventListener('drop', function (e) {
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) { e.preventDefault(); addFiles(e.dataTransfer.files); }
    });

    /* --- 文件列表操作（事件委托） --- */
    fileArea.addEventListener('click', function (e) {
      var dl = e.target.closest('[data-dl]');
      if (dl) {
        var it = findItem(Number(dl.getAttribute('data-dl')));
        if (it && it.result) downloadBlob(it.result.blob, it.result.name);
        return;
      }
      var rm = e.target.closest('[data-rm]');
      if (rm) { removeItem(Number(rm.getAttribute('data-rm'))); }
    });

    /* --- 主按钮 --- */
    startBtn.addEventListener('click', function () { startCompression(); });
    clearBtn.addEventListener('click', function () {
      if (state.busy) return;
      clearItems();
      renderFileArea();
      updateButtons();
    });
    downloadBtn.addEventListener('click', function () { downloadAll(); });

    updateButtons();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();