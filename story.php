<?php
/**
 * 도그워크(DogWalk) - 산책이야기: 칠판 입간판에 쪽지(글 + 사진)를 붙여 다른 보호자와 나눈다. 기기 계정이 있으면 읽고 쓴다.
 *   story.php                 칠판 화면 (embed=1 이면 산책 화면 위에 겹쳐 여는 모양)
 *   GET  story.php?action=list&before=  쪽지 목록 (JSON)
 *   POST story.php?action=post (JSON)   쪽지 붙이기: AI 심사를 통과해야 붙는다
 *   POST story.php?action=del  (JSON)   내 쪽지 떼기 (관리자는 모든 쪽지)
 */
require __DIR__ . '/inc/page.php';
require_once __DIR__ . '/inc/story.php';
$u = device_user();
$embed = get('embed') === '1';
$action = get('action');
$on = setting('story_on', '1') === '1';
$name = setting('story_name', '산책이야기');
$len = clampi(setting('story_len', 200), 20, 500);
$per = 24;

function story_list($before, $per, $u)
{
    $list = rows('SELECT * FROM dw_stories WHERE status = 1 AND id < ? ORDER BY id DESC LIMIT ' . ($per + 1), array($before > 0 ? $before : 4000000000));
    $more = count($list) > $per;
    $out = array();
    foreach (array_slice($list, 0, $per) as $s) { $out[] = story_row($s, $u); }
    return array('items' => $out, 'more' => $more);
}

if ($action !== '') {
    if (!$u) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    if (!$on) { json_out(array('ok' => false, 'msg' => '지금은 산책이야기를 쉬고 있어요.'), 403); }
    if ($action === 'list') { json_out(array('ok' => true) + story_list((int)get('before'), $per, $u)); }
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    csrf_check();
    if (is_pending($u)) { $u = device_user(true); if (!$u) { json_out(array('ok' => false, 'msg' => '잠시 뒤 다시 시도해 주세요.'), 429); } }   // 처음 쪽지를 붙일 때 이 기기의 계정을 만든다
    session_write_close();                                    // 심사를 기다리는 동안 같은 회원의 다른 화면이 멈추지 않게
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) { json_out(array('ok' => false, 'msg' => '잘못된 요청입니다.'), 400); }

    if ($action === 'del') {
        $s = row('SELECT * FROM dw_stories WHERE id = ?', array(isset($in['id']) ? (int)$in['id'] : 0));
        if (!$s || ((int)$s['user_id'] !== (int)$u['id'] && $u['role'] !== 'admin')) { json_out(array('ok' => false, 'msg' => '뗄 수 없는 쪽지입니다.'), 403); }
        if ($s['photo_path']) { @unlink(DW_ROOT . '/' . $s['photo_path']); }
        q('DELETE FROM dw_stories WHERE id = ?', array($s['id']));
        json_out(array('ok' => true));
    }

    if ($action === 'post') {
        $text = story_clean(isset($in['text']) && is_string($in['text']) ? $in['text'] : '', $len);
        if (mb_strlen($text) < 2) { json_out(array('ok' => false, 'msg' => '쪽지에 적을 말을 써 주세요.'), 400); }
        $today = date('Y-m-d 00:00:00');
        $daily = clampi(setting('story_daily', 5), 0, 200);
        if ($daily > 0 && (int)val('SELECT COUNT(*) FROM dw_stories WHERE user_id = ? AND created_at >= ?', array($u['id'], $today)) >= $daily) {
            json_out(array('ok' => false, 'msg' => '오늘은 쪽지를 ' . $daily . '장 모두 붙였어요. 내일 또 붙여 주세요.'), 429);
        }
        if ((int)val('SELECT COUNT(*) FROM dw_story_log WHERE user_id = ? AND created_at >= ?', array($u['id'], $today)) >= max(10, $daily * 4)) {   // 거절된 것까지 센다 (심사 비용 보호)
            json_out(array('ok' => false, 'msg' => '오늘은 더 붙일 수 없어요. 내일 다시 와 주세요.'), 429);
        }
        if (val('SELECT body FROM dw_stories WHERE user_id = ? ORDER BY id DESC LIMIT 1', array($u['id'])) === $text) { json_out(array('ok' => false, 'msg' => '방금 붙인 쪽지와 같은 내용이에요.'), 400); }

        // 사진: 기기에서 고른 사진(브라우저가 줄여서 보낸 JPEG) 또는 내 사진첩의 사진
        $jpeg = null;
        if (isset($in['img']) && is_string($in['img']) && $in['img'] !== '') {
            if (strpos($in['img'], 'data:image/jpeg;base64,') !== 0) { json_out(array('ok' => false, 'msg' => '사진을 읽지 못했습니다.'), 400); }
            $jpeg = base64_decode(substr($in['img'], 23), true);
        } elseif (!empty($in['photo'])) {
            $ph = row('SELECT file_path FROM dw_photos WHERE id = ? AND user_id = ?', array((int)$in['photo'], $u['id']));
            $jpeg = $ph && is_file(DW_ROOT . '/' . $ph['file_path']) ? @file_get_contents(DW_ROOT . '/' . $ph['file_path']) : false;
        }
        if ($jpeg !== null) {
            $info = $jpeg !== false && strlen($jpeg) >= 1000 && strlen($jpeg) <= 3500000 ? @getimagesizefromstring($jpeg) : false;
            if (!$info || $info[2] !== IMAGETYPE_JPEG || $info[0] < 80 || $info[0] > 6000 || $info[1] < 80 || $info[1] > 6000) { json_out(array('ok' => false, 'msg' => '사진을 읽지 못했습니다. 다른 사진으로 해 주세요.'), 400); }
            if (function_exists('imagecreatefromstring') && ($im = @imagecreatefromstring($jpeg))) {     // 긴 쪽을 1280 까지 줄여 다시 저장한다 (촬영 위치 같은 덧붙은 정보도 빠진다)
                $k = min(1, 1280 / max($info[0], $info[1]));
                if ($k < 1) { $sm = imagescale($im, max(1, (int)round($info[0] * $k)), max(1, (int)round($info[1] * $k))); if ($sm) { imagedestroy($im); $im = $sm; } }
                ob_start(); imagejpeg($im, null, 84); $re = ob_get_clean(); imagedestroy($im);
                if (is_string($re) && strlen($re) > 500) { $jpeg = $re; }
            }
        }

        $r = story_review($text, $jpeg);
        q('INSERT INTO dw_story_log (user_id, body, has_photo, ok, why, detail, tok_in, tok_out, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            array($u['id'], $text, $jpeg !== null ? 1 : 0, $r['ok'] ? 1 : 0, $r['why'], mb_substr($r['why'] === 'error' || $r['detail'] !== '' ? $r['detail'] : $r['msg'], 0, 300), $r['in'], $r['out'], now()));
        if (mt_rand(1, 30) === 1) { q('DELETE FROM dw_story_log WHERE created_at < ?', array(date('Y-m-d H:i:s', time() - 86400 * clampi(setting('story_log_days', 30), 1, 365)))); }
        if (!$r['ok']) {
            $why = $r['why'] === 'error' && $u['role'] === 'admin' ? ' [관리자에게만 보임] ' . $r['detail'] : '';
            json_out(array('ok' => false, 'why' => $r['why'], 'msg' => $r['msg'] . $why), $r['why'] === 'error' ? 503 : 422);
        }

        $rel = null;
        if ($jpeg !== null) {
            $dir = DW_ROOT . '/uploads/stories/' . date('Ym');
            if (!is_dir($dir) && !@mkdir($dir, 0775, true)) { json_out(array('ok' => false, 'msg' => 'uploads/stories 폴더를 만들지 못했습니다.'), 500); }
            $file = date('d_His') . '_' . bin2hex(random_bytes(4)) . '.jpg';
            if (@file_put_contents($dir . '/' . $file, $jpeg) === false) { json_out(array('ok' => false, 'msg' => 'uploads/stories 폴더에 쓰기 권한이 없습니다.'), 500); }
            $rel = 'uploads/stories/' . date('Ym') . '/' . $file;
        }
        q('INSERT INTO dw_stories (user_id, nickname, dog_name, body, photo_path, color, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?)',
            array($u['id'], $u['nickname'], (string)$u['dog_name'], $text, $rel, clampi(isset($in['color']) ? $in['color'] : 0, 0, count(story_colors()) - 1), now()));
        $s = row('SELECT * FROM dw_stories WHERE id = ?', array((int)db()->lastInsertId()));
        json_out(array('ok' => true, 'item' => story_row($s, $u)));
    }
    json_out(array('ok' => false, 'msg' => '알 수 없는 요청입니다.'), 400);
}

if (!$u && !$embed) { flash('잠시 뒤 다시 들어와 주세요.', 'warn'); redirect('index.php'); }

$first = $u && $on ? story_list(0, $per, $u) : array('items' => array(), 'more' => false);
$album = array();
if ($u && $on) { foreach (rows('SELECT id, file_path FROM dw_photos WHERE user_id = ? ORDER BY id DESC LIMIT 12', array($u['id'])) as $p) { $album[] = array('id' => (int)$p['id'], 'url' => url($p['file_path'])); } }
$cfg = array('api' => url('story.php'), 'csrf' => csrf_token(), 'len' => $len, 'colors' => story_colors(), 'first' => $first, 'album' => $album);

if ($embed) {
    track_visit('story');
    ?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo h($name); ?></title>
<link rel="stylesheet" href="<?php echo h(asset('assets/css/site.css')); ?>">
</head>
<body class="site sb-embed">
<?php
} else {
    page_head($name, 'story');
}
?>
<link rel="stylesheet" href="<?php echo h(asset('assets/css/story.css')); ?>">
<?php if (!$u): ?>
<p class="sb-off">잠시 뒤 다시 들어와 주세요.</p>
<?php elseif (!$on): ?>
<p class="sb-off">지금은 산책이야기를 쉬고 있어요.</p>
<?php else: ?>
<section class="sb-wrap">
  <div class="sb-sign">
    <div class="sb-board">
      <header class="sb-head">
        <div>
          <h1 class="sb-title"><?php echo h($name); ?></h1>
          <p class="sb-sub">오늘 산책은 어땠나요? 쪽지에 적어 칠판에 붙여 주세요.</p>
        </div>
        <button type="button" class="sb-write" id="sbWrite">+ 쪽지 붙이기</button>
      </header>
      <div class="sb-notes" id="sbNotes"></div>
      <p class="sb-empty hidden" id="sbEmpty">아직 붙은 쪽지가 없어요. 첫 쪽지를 붙여 보세요.</p>
      <button type="button" class="sb-more hidden" id="sbMore">쪽지 더 보기</button>
      <div class="sb-tray" aria-hidden="true"><i></i><i></i><b></b></div>
    </div>
  </div>
  <div class="sb-legs" aria-hidden="true"><i></i><i></i></div>
</section>

<div class="sb-layer hidden" id="sbLayer">
  <form class="sb-form" id="sbForm" autocomplete="off">
    <b class="sb-form-title">새 쪽지</b>
    <textarea id="sbText" maxlength="<?php echo $len; ?>" rows="4" placeholder="산책하며 있었던 일, 우리 강아지 자랑, 다른 보호자에게 건네는 인사를 적어 주세요" required></textarea>
    <div class="sb-row">
      <div class="sb-colors" id="sbColors" role="radiogroup" aria-label="쪽지 색"></div>
      <span class="sb-count"><span id="sbCount">0</span> / <?php echo $len; ?></span>
    </div>
    <div class="sb-photo">
      <img id="sbPrev" class="hidden" alt="붙일 사진">
      <label class="sb-btn">사진 고르기<input type="file" id="sbFile" accept="image/*" hidden></label>
      <button type="button" class="sb-btn<?php echo $album ? '' : ' hidden'; ?>" id="sbAlbumBtn">사진첩에서</button>
      <button type="button" class="sb-btn hidden" id="sbPhotoX">사진 빼기</button>
    </div>
    <div class="sb-album hidden" id="sbAlbum"></div>
    <p class="sb-msg" id="sbMsg" aria-live="polite"></p>
    <div class="sb-acts"><button type="button" class="sb-btn" id="sbCancel">닫기</button><button type="submit" class="sb-btn pri" id="sbSend">붙이기</button></div>
    <p class="sb-rule">광고, 욕설, 개인정보, 산책·반려동물과 관계없는 쪽지는 붙지 않습니다. 붙이기 전에 AI가 글과 사진을 살펴봅니다.</p>
  </form>
</div>
<div class="sb-view hidden" id="sbView"><img alt="쪽지 사진"></div>
<script>window.SB = <?php echo json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script>
(function () {
  'use strict';
  var S = window.SB, $ = function (id) { return document.getElementById(id); };
  var box = $('sbNotes'), last = 0, color = 0, img = '', photo = 0, busy = false;
  function show(el, on) { el.classList.toggle('hidden', !on); }
  function api(action, body) {
    return fetch(S.api + '?action=' + action, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': S.csrf }, body: JSON.stringify(body) })
      .then(function (r) { return r.json(); }, function () { return { ok: false, msg: '연결이 고르지 않아요. 다시 시도해 주세요.' }; });
  }

  /* ---- 쪽지 한 장 ---- */
  function note(it) {
    var n = document.createElement('article');
    n.className = 'sb-note';
    n.style.setProperty('--c', S.colors[it.color] || S.colors[0]);
    n.style.setProperty('--r', (((it.id * 37) % 9) - 4) * 0.7 + 'deg');       // 쪽지마다 조금씩 삐뚤게 (늘 같은 각도)
    if (it.photo) {
      var p = document.createElement('img');
      p.src = it.photo; p.alt = '쪽지 사진'; p.loading = 'lazy';
      p.addEventListener('click', function () { $('sbView').firstChild.src = it.photo; show($('sbView'), true); });
      n.appendChild(p);
    }
    var t = document.createElement('p'); t.textContent = it.body; n.appendChild(t);
    var f = document.createElement('footer'), who = document.createElement('span'), day = document.createElement('time');
    who.textContent = it.nick + (it.dog ? ' · ' + it.dog : ''); day.textContent = it.day;
    f.appendChild(who); f.appendChild(day); n.appendChild(f);
    if (it.mine) {
      var x = document.createElement('button');
      x.type = 'button'; x.className = 'sb-del'; x.textContent = '떼기'; x.title = '이 쪽지 떼기';
      x.addEventListener('click', function () {
        if (x.dataset.sure !== '1') { x.dataset.sure = '1'; x.textContent = '정말 뗄까요?'; setTimeout(function () { x.dataset.sure = ''; x.textContent = '떼기'; }, 3000); return; }
        x.disabled = true;
        api('del', { id: it.id }).then(function (j) { if (j.ok) { n.remove(); show($('sbEmpty'), !box.children.length); } else { x.disabled = false; x.textContent = j.msg || '떼지 못했어요'; } });
      });
      n.appendChild(x);
    }
    return n;
  }
  function add(list, more) {
    list.forEach(function (it) { box.appendChild(note(it)); last = it.id; });
    show($('sbMore'), !!more); show($('sbEmpty'), !box.children.length);
  }
  add(S.first.items, S.first.more);
  $('sbMore').addEventListener('click', function () {
    fetch(S.api + '?action=list&before=' + last, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (j.ok) add(j.items, j.more); });
  });
  $('sbView').addEventListener('click', function () { show($('sbView'), false); });

  /* ---- 쪽지 쓰기 ---- */
  var form = $('sbForm'), text = $('sbText'), msg = $('sbMsg'), prev = $('sbPrev');
  function paint() { form.style.setProperty('--c', S.colors[color]); Array.prototype.forEach.call($('sbColors').children, function (b, i) { b.setAttribute('aria-checked', i === color ? 'true' : 'false'); }); }
  S.colors.forEach(function (c, i) {
    var b = document.createElement('button');
    b.type = 'button'; b.style.background = c; b.setAttribute('role', 'radio'); b.setAttribute('aria-label', '쪽지 색 ' + (i + 1));
    b.addEventListener('click', function () { color = i; paint(); });
    $('sbColors').appendChild(b);
  });
  function setPhoto(src, id, data) { img = data || ''; photo = id || 0; prev.src = src || ''; show(prev, !!src); show($('sbPhotoX'), !!src); show($('sbAlbum'), false); }
  function open() { color = Math.floor(Math.random() * S.colors.length); paint(); msg.textContent = ''; msg.className = 'sb-msg'; show($('sbLayer'), true); text.focus(); }
  function close() { if (!busy) show($('sbLayer'), false); }
  $('sbWrite').addEventListener('click', open);
  $('sbCancel').addEventListener('click', close);
  $('sbLayer').addEventListener('click', function (e) { if (e.target === $('sbLayer')) close(); });
  text.addEventListener('input', function () { $('sbCount').textContent = text.value.length; });
  $('sbPhotoX').addEventListener('click', function () { setPhoto(); $('sbFile').value = ''; });
  $('sbFile').addEventListener('change', function () {
    var f = this.files && this.files[0];
    if (!f) return;
    var url = URL.createObjectURL(f), im = new Image();
    im.onload = function () {                                   // 긴 쪽을 1280 까지 줄여 JPEG 로 보낸다
      var k = Math.min(1, 1280 / Math.max(im.width, im.height)), cv = document.createElement('canvas');
      cv.width = Math.max(1, Math.round(im.width * k)); cv.height = Math.max(1, Math.round(im.height * k));
      var g = cv.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, cv.width, cv.height); g.drawImage(im, 0, 0, cv.width, cv.height);
      var data = cv.toDataURL('image/jpeg', 0.85);
      URL.revokeObjectURL(url);
      setPhoto(data, 0, data);
    };
    im.onerror = function () { URL.revokeObjectURL(url); msg.textContent = '이 사진은 열 수 없어요. 다른 사진으로 해 주세요.'; msg.className = 'sb-msg no'; };
    im.src = url;
  });
  $('sbAlbumBtn').addEventListener('click', function () {
    var a = $('sbAlbum');
    if (!a.children.length) S.album.forEach(function (p) {
      var b = document.createElement('button'), i = document.createElement('img');
      b.type = 'button'; i.src = p.url; i.alt = '사진첩 사진'; i.loading = 'lazy'; b.appendChild(i);
      b.addEventListener('click', function () { setPhoto(p.url, p.id); $('sbFile').value = ''; });
      a.appendChild(b);
    });
    show(a, a.classList.contains('hidden'));
  });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (busy) return;
    var body = text.value.trim();
    if (body.length < 2) { msg.textContent = '쪽지에 적을 말을 써 주세요.'; msg.className = 'sb-msg no'; return; }
    busy = true; $('sbSend').disabled = true; msg.textContent = 'AI가 쪽지를 살펴보고 있어요…'; msg.className = 'sb-msg wait';
    api('post', { text: body, color: color, img: img, photo: photo }).then(function (j) {
      busy = false; $('sbSend').disabled = false;
      if (!j.ok) { msg.textContent = j.msg || '붙이지 못했어요. 다시 시도해 주세요.'; msg.className = 'sb-msg no'; return; }
      box.insertBefore(note(j.item), box.firstChild); show($('sbEmpty'), false);
      text.value = ''; $('sbCount').textContent = '0'; setPhoto(); $('sbFile').value = '';
      show($('sbLayer'), false);
    });
  });
})();
</script>
<?php endif; ?>
<?php
if ($embed) { echo "</body>\n</html>\n"; } else { page_foot(); }
