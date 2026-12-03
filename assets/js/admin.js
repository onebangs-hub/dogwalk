/* 도그워크 관리자: 확인 창(화면 안 레이어), 모바일 메뉴, 수정 창 */
(function () {
  var layer = document.getElementById('dwLayer'), pending = null;
  document.addEventListener('submit', function (e) {
    var f = e.target, btn = e.submitter, msg = (btn && btn.getAttribute('data-confirm')) || f.getAttribute('data-confirm');
    if (!msg || f.__ok) return;
    e.preventDefault(); pending = { form: f, btn: btn };
    document.getElementById('dwLayerMsg').textContent = msg; layer.classList.remove('hidden');
  }, true);
  document.getElementById('dwNo').addEventListener('click', function () { layer.classList.add('hidden'); pending = null; });
  document.getElementById('dwYes').addEventListener('click', function () {
    layer.classList.add('hidden');
    if (!pending) return;
    var f = pending.form, b = pending.btn; f.__ok = true;
    if (b && b.name) { var h = document.createElement('input'); h.type = 'hidden'; h.name = b.name; h.value = b.value; f.appendChild(h); }
    f.submit();
  });
  var mb = document.getElementById('menuBtn');
  if (mb) mb.addEventListener('click', function () { document.getElementById('menu').classList.toggle('open'); });
  // data-open="#id" 버튼은 해당 수정 영역을 펼친다
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-open]');
    if (t) { var el = document.querySelector(t.getAttribute('data-open')); if (el) { el.classList.toggle('hidden'); if (!el.classList.contains('hidden')) el.scrollIntoView({ block: 'nearest' }); } }
    var ins = e.target.closest('[data-insert]');
    if (ins) { var ta = document.getElementById(ins.getAttribute('data-insert')); if (ta) { var s = ta.selectionStart || ta.value.length; ta.value = ta.value.slice(0, s) + ins.textContent + ta.value.slice(ta.selectionEnd || s); ta.focus(); ta.dispatchEvent(new Event('input')); } }
  });
  // 알림톡 템플릿 미리 보기
  document.querySelectorAll('textarea[data-preview]').forEach(function (ta) {
    var out = document.getElementById(ta.getAttribute('data-preview')), vars = JSON.parse(ta.getAttribute('data-vars') || '{}');
    var paint = function () { out.textContent = ta.value.replace(/#\{([^}]+)\}/g, function (m, k) { return vars[k] !== undefined ? vars[k] : m; }) || '(내용 없음)'; };
    ta.addEventListener('input', paint); paint();
  });
})();
