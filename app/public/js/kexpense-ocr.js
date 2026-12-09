/* Kurage 経費精算: 領収書の読み取り（2026-12-10）。
 * 文字を読むのは OSS の OCR（Kurage OCR Work の PaddleOCR。生成AIは使わない）。ここは、読んだ文字から 日付・合計・支払先・登録番号 を規則で拾う。
 * 読み違いがあるので、入れた値は必ず人が確かめる。 */
(function (root) {
  'use strict';

  function norm(s) {
    return String(s || '')
      .replace(/[０-９Ａ-Ｚａ-ｚ]/g, function (c) { return String.fromCharCode(c.charCodeAt(0) - 0xFEE0); })
      .replace(/[￥¥]/g, '\\').replace(/[，､]/g, ',').replace(/[．]/g, '.').replace(/[－―‐]/g, '-').replace(/／/g, '/').replace(/：/g, ':')
      .replace(/[（]/g, '(').replace(/[）]/g, ')').replace(/\u3000/g, ' ');
  }
  /** 日本語の OCR は字の間に空白が入る。数字・漢字の間の空白を詰める */
  function tight(s) { return s.replace(/\s+/g, ''); }

  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function validDate(y, m, d, today) {
    if (m < 1 || m > 12 || d < 1 || d > 31) return null;
    var dt = new Date(y, m - 1, d);
    if (dt.getMonth() !== m - 1) return null;
    var now = today || new Date();
    if (dt > now || (now - dt) > 400 * 86400000) return null;   // 先の日付・1年以上前は読み違いとみなす
    return y + '-' + pad(m) + '-' + pad(d);
  }
  function findDate(lines, today) {
    for (var i = 0; i < lines.length; i++) {
      var t = tight(lines[i]), m;
      if ((m = t.match(/(20\d\d)[年\/.\-](\d{1,2})[月\/.\-](\d{1,2})/))) { var a = validDate(+m[1], +m[2], +m[3], today); if (a) return a; }
      if ((m = t.match(/(?:令和|R)(\d{1,2})[年.\/\-](\d{1,2})[月.\/\-](\d{1,2})/))) { var b = validDate(2018 + (+m[1]), +m[2], +m[3], today); if (b) return b; }
    }
    return null;
  }
  /** 行の中の金額（\1,234・1,234円・1234）。小数点で区切られた 1.000 は 1,000 の読み違いとして扱う */
  function amounts(t) {
    var out = [], re = /\\?(\d{1,3}(?:[,.]\d{3})+|\d{2,7})(?:円|-)?/g, m;
    while ((m = re.exec(t))) { var v = parseInt(m[1].replace(/[,.]/g, ''), 10); if (v > 0 && v < 10000000) out.push(v); }
    return out;
  }
  function findTotal(lines) {
    var keys = [/(?:合計|総計|領収金?額|お買上計|お買上げ計|ご請求額?|お支払い?金?額?|運賃計?|料金)/, /計/];
    var skip = /(小計|内消費税|消費税等?|対象|お預|預り|お釣|釣り|釣銭|ポイント|点数|電話|TEL|登録番号|No\.|番号)/i;
    for (var k = 0; k < keys.length; k++) {
      for (var i = 0; i < lines.length; i++) {
        var t = tight(lines[i]);
        if (!keys[k].test(t) || skip.test(t)) continue;
        var a = amounts(t.replace(/\d{1,2}:\d{2}/g, ''));
        if (!a.length && i + 1 < lines.length && !skip.test(tight(lines[i + 1]))) a = amounts(tight(lines[i + 1]));   // 金額が次の行にある形
        if (a.length) return a[a.length - 1];
      }
    }
    // 「合計」の字が読めなかったとき: \ か 円 の付いた金額のうち一番大きいもの（お預り・お釣りの行は除く）
    var best = null;
    lines.forEach(function (l) {
      var t = tight(l);
      if (skip.test(t)) return;
      var re = /\\(\d{1,3}(?:[,.]\d{3})+|\d{2,7})|(\d{1,3}(?:[,.]\d{3})+|\d{2,7})円/g, m;
      while ((m = re.exec(t))) { var v = parseInt((m[1] || m[2]).replace(/[,.]/g, ''), 10); if (v > 0 && v < 10000000 && (best === null || v > best)) best = v; }
    });
    return best;
  }
  function findInvoice(lines) {
    for (var i = 0; i < lines.length; i++) { var m = tight(lines[i]).match(/T(\d{13})(?!\d)/); if (m) return 'T' + m[1]; }
    return null;
  }
  function findPayee(lines) {
    var bad = /^(領収書|領収証|レシート|お買上|ありがとう|毎度|いらっしゃいませ|金額|但し?|上記)|(御中|様|殿)$/;
    for (var i = 0; i < Math.min(lines.length, 10); i++) {
      var t = lines[i].replace(/\s+/g, ' ').trim(), c = tight(t);
      if (c.length < 3 || bad.test(c)) continue;
      if (/^[\d\s\-\/:.,()\\]+$/.test(c) || /(電話|TEL|登録番号|〒|\d{2,4}-\d{2,4}-\d{3,4}|[都道府県].+[市区町村])/i.test(c)) continue;
      if (/\d{4}年|\d{1,2}月\d{1,2}日/.test(c)) continue;
      // 漢字・かなの間に入った空白は詰める（英数字の語の間は残す）
      return t.replace(/([^\x00-\x7F])\s+(?=[^\x00-\x7F])/g, '$1').slice(0, 60);
    }
    return null;
  }
  function parse(text, today) {
    var n = norm(text), lines = n.split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
    return { date: findDate(lines, today), total: findTotal(lines), payee: findPayee(lines), invoice_no: findInvoice(lines) };
  }
  root.kxReceiptParse = parse;
  if (typeof module !== 'undefined' && module.exports) { module.exports = { parse: parse }; }
  if (typeof document === 'undefined') return;

  function csrf() { return (document.querySelector('meta[name="csrf-token"]') || {}).content || ''; }
  /** 画像を読み取りのサーバーへ渡し、読み終わるまで2秒おきに聞く（最長90秒） */
  function readText(file, startUrl, jobUrl) {
    var fd = new FormData(); fd.append('file', file);
    return fetch(startUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' } })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok || !j.job) throw new Error(j.error || j.message || '読み取りを始められませんでした。'); return j.job; }); })
      .then(function (job) {
        var t0 = Date.now();
        return new Promise(function (ok, ng) {
          (function ask() {
            fetch(jobUrl + '/' + job, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
              if (j.state === 'done') return ok(j.text || '');
              if (j.state === 'error' || Date.now() - t0 > 90000) return ng(new Error('読み取れませんでした。'));
              setTimeout(ask, 2000);
            }).catch(ng);
          })();
        });
      });
  }

  document.addEventListener('alpine:init', function () {
    root.Alpine.data('kxReceiptOcr', function (path, startUrl, jobUrl) {
      return {
        state: 'idle', msg: '', preview: null,
        init: function () {
          var box = this.$el.parentElement;
          while (box && !box.querySelector('input[type=file], .filepond--root')) box = box.parentElement;
          if (!box) return;
          var self = this;
          box.addEventListener('FilePond:addfile', function (e) {
            var item = e.detail && e.detail.file;
            if (!item || e.detail.error || item.origin !== 1) return;   // 1 = 人がいま選んだファイル（保存済みの表示は読まない）
            self.show(item.file);
            if (startUrl) self.read(item.file);
          });
          box.addEventListener('FilePond:removefile', function () { self.show(null); self.state = 'idle'; self.msg = ''; });
        },
        /** いま付けた画像を、この明細の中に出し続ける（PDF は出さない） */
        show: function (file) {
          if (this.preview) { URL.revokeObjectURL(this.preview); this.preview = null; }
          if (file && /^image\/(jpeg|png|webp)$/.test(file.type)) this.preview = URL.createObjectURL(file);
        },
        read: function (file) {
          var self = this, w = this.$wire;
          if (!file || !/^(image\/(jpeg|png|webp)|application\/pdf)$/.test(file.type)) { this.state = 'skip'; this.msg = 'この形式は読み取れません（読み取れるのは JPEG・PNG・WebP の写真と PDF）。日付と金額は手で入れてください。'; return; }
          this.state = 'busy'; this.msg = '領収書を読み取っています…（10秒ほどかかります。その間もほかの欄を入れられます）';
          readText(file, startUrl, jobUrl).then(function (text) {
            var r = parse(text);
            var got = [], today = new Date(), td = today.getFullYear() + '-' + pad(today.getMonth() + 1) + '-' + pad(today.getDate());
            var cur = function (k) { var v = w.get(path + '.' + k); return v === null || v === undefined ? '' : String(v); };
            if (r.date && (cur('used_on') === '' || cur('used_on').slice(0, 10) === td)) { w.set(path + '.used_on', r.date, false); got.push('使った日 ' + r.date); }
            if (r.total && cur('amount') === '') { w.set(path + '.amount', r.total, false); got.push('金額 ' + r.total.toLocaleString() + '円'); }
            if (r.payee && cur('payee') === '') { w.set(path + '.payee', r.payee, false); got.push('支払先 ' + r.payee); }
            if (r.invoice_no && cur('invoice_no') === '') { w.set(path + '.invoice_no', r.invoice_no, false); got.push('登録番号 ' + r.invoice_no); }
            if (got.length) { self.state = 'done'; self.msg = '読み取って入れました: ' + got.join('／') + '。読み違いがあるので、領収書と見比べて確かめてください。'; w.$commit(); }
            else { self.state = 'none'; self.msg = '読み取れる字が見つかりませんでした（すでに入っている欄は変えません）。手で入れてください。'; }
          }).catch(function (e) { self.state = 'none'; self.msg = ((e && e.message) || '読み取りに失敗しました。') + ' 手で入れてください。'; });
        },
      };
    });
  });
})(typeof window !== 'undefined' ? window : globalThis);
