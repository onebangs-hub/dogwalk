<?php
/** 도그워크(DogWalk) 관리자 - 강아지 음악방: 유튜브에서 찾아 칸마다 담고, 순서·켜기/끄기를 정한다 */
require __DIR__ . '/_layout.php';
require_once DW_ROOT . '/inc/mroom.php';
$cats = mroom_cats();
$curCat = isset($cats[get('cat')]) ? get('cat') : key($cats);

/** 곡 하나를 칸에 담는다. 이미 있으면 그대로 둔다 */
function mroom_add($cat, $v)
{
    if (val('SELECT 1 FROM dw_mroom WHERE cat = ? AND yt_id = ?', array($cat, $v['id']))) { return false; }
    $sort = 1 + (int)val('SELECT MAX(sort) FROM dw_mroom WHERE cat = ?', array($cat));
    q('INSERT INTO dw_mroom (cat, yt_id, title, channel, secs, sort, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?)',
        array($cat, $v['id'], mb_substr($v['title'], 0, 200), mb_substr($v['channel'], 0, 120), (int)$v['secs'], $sort, now()));
    return true;
}

if (is_post()) {
    $act = post('act'); $cat = isset($cats[post('cat')]) ? post('cat') : $curCat; $back = 'mroom.php?cat=' . rawurlencode($cat);
    if ($act === 'save') {
        save_settings_from_post(array('mroom_on' => array('bool'), 'mroom_name' => array('text', 14), 'mroom_cats' => array('text', 1000)));
        if (setting('mroom_name', '') === '') { set_setting('mroom_name', '강아지 음악방'); }
        $k = trim((string)post('yt_api_key'));
        if ($k !== '' && strpos($k, '•') === false) { set_setting('yt_api_key', mb_substr($k, 0, 80)); }
        if (isset($_POST['yt_key_clear'])) { set_setting('yt_api_key', ''); }
        flash('음악방 설정을 저장했습니다.');
        $back = 'mroom.php';
    } elseif ($act === 'add') {                                  // 검색 결과에서 담기 (정보는 유튜브에서 다시 확인)
        $id = yt_id_from(post('yt'));
        $info = $id !== '' ? yt_videos(array($id)) : array();
        if (isset($info['error'])) { $info = array(); }
        $v = isset($info[$id]) ? $info[$id] : ($id !== '' ? yt_oembed($id) : array('error' => '영상 ID 가 맞지 않습니다.'));
        if (isset($v['error'])) { flash($v['error'], 'warn'); }
        elseif (empty($v['embed'])) { flash('이 영상은 다른 사이트에서 틀 수 없게 막혀 있어 담지 않았습니다.', 'warn'); }
        else { flash(mroom_add($cat, $v) ? '[' . $cats[$cat] . ']에 "' . mb_substr($v['title'], 0, 40) . '"을(를) 담았습니다.' : '이미 이 칸에 있는 영상입니다.', 'ok'); }
        $back = 'mroom.php?' . http_build_query(array('cat' => $cat, 'q' => post('q')));
    } elseif ($act === 'add_url') {                              // 주소 붙여넣기: 키가 없어도 된다 (여러 줄 가능)
        $n = 0; $bad = array();
        foreach (array_slice(preg_split('/[\s,]+/', (string)post('urls')), 0, 30) as $s) {
            if (trim($s) === '') { continue; }
            $id = yt_id_from($s);
            if ($id === '') { $bad[] = mb_substr($s, 0, 30) . ' (주소 아님)'; continue; }
            $info = trim((string)setting('yt_api_key', '')) !== '' ? yt_videos(array($id)) : array();
            if (isset($info['error'])) { $info = array(); }
            $v = isset($info[$id]) ? $info[$id] : yt_oembed($id);
            if (isset($v['error']) || empty($v['embed'])) { $bad[] = $id . ' (' . (isset($v['error']) ? $v['error'] : '퍼가기 막힘') . ')'; continue; }
            if (mroom_add($cat, $v)) { $n++; }
        }
        flash('[' . $cats[$cat] . ']에 ' . $n . '곡을 담았습니다.' . ($bad ? ' 담지 못한 것: ' . implode(', ', $bad) : ''), $bad ? 'warn' : 'ok');
    } elseif ($act === 'list') {                                 // 순서·켜기 한꺼번에 저장
        foreach ((array)(isset($_POST['sort']) ? $_POST['sort'] : array()) as $id => $s) {
            q('UPDATE dw_mroom SET sort = ?, is_active = ? WHERE id = ?', array(clampi($s, -999, 9999), isset($_POST['on'][$id]) ? 1 : 0, (int)$id));
        }
        flash('목록을 저장했습니다.');
    } elseif ($act === 'move') {
        $to = isset($cats[post('to')]) ? post('to') : '';
        $r = row('SELECT * FROM dw_mroom WHERE id = ?', array((int)post('id')));
        if ($r && $to !== '' && !val('SELECT 1 FROM dw_mroom WHERE cat = ? AND yt_id = ?', array($to, $r['yt_id']))) {
            q('UPDATE dw_mroom SET cat = ?, sort = ? WHERE id = ?', array($to, 1 + (int)val('SELECT MAX(sort) FROM dw_mroom WHERE cat = ?', array($to)), $r['id']));
            flash('[' . $cats[$to] . '](으)로 옮겼습니다.');
        } else { flash('옮기지 못했습니다. 그 칸에 이미 같은 영상이 있을 수 있어요.', 'warn'); }
    } elseif ($act === 'delete') {
        q('DELETE FROM dw_mroom WHERE id = ?', array((int)post('id')));
        flash('목록에서 뺐습니다.');
    }
    back($back);
}

$key = trim((string)setting('yt_api_key', ''));
$q = mb_substr(get('q'), 0, 80);
$res = $q !== '' && $key !== '' ? yt_search($q) : array();
$err = isset($res['error']) ? $res['error'] : '';
if ($err !== '') { $res = array(); }
$have = array();
foreach (rows('SELECT yt_id FROM dw_mroom WHERE cat = ?', array($curCat)) as $r) { $have[$r['yt_id']] = true; }
$list = rows('SELECT * FROM dw_mroom WHERE cat = ? ORDER BY sort, id', array($curCat));
$counts = array();
foreach (rows('SELECT cat, COUNT(*) n FROM dw_mroom GROUP BY cat') as $r) { $counts[$r['cat']] = (int)$r['n']; }
$sugg = array('강아지 음악', '강아지 분리불안 음악', '강아지 수면 음악', 'music for dogs', 'relaxing music for dogs', 'dog calming music', '강아지 클래식', '반려견 힐링 음악');

admin_head('강아지 음악방', 'mroom.php', '유튜브에서 강아지가 좋아할 음악을 찾아 칸마다 담아 두면, 회원은 <a href="' . h(url('mroom.php')) . '" target="_blank">음악방</a>에서 골라 듣습니다. 재생은 유튜브 플레이어로 하므로 광고가 나올 수 있고, 영상 주인이 퍼가기를 막으면 재생되지 않습니다.');
?>
<style>
.mr-tabs { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px; }
.mr-tabs a { padding: 7px 14px; border-radius: 999px; border: 1px solid #d5dbe2; text-decoration: none; color: #1c2430; font-size: 13px; }
.mr-tabs a.on { background: #141413; border-color: #141413; color: #fff; }
.mr-res { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; }
.mr-res .it { border: 1px solid #e3e7ec; border-radius: 10px; overflow: hidden; display: flex; flex-direction: column; }
.mr-res .th { position: relative; aspect-ratio: 16/9; background: #000; cursor: pointer; }
.mr-res .th img, .mr-res .th iframe { width: 100%; height: 100%; object-fit: cover; display: block; border: 0; }
.mr-res .th span { position: absolute; right: 6px; bottom: 6px; background: rgba(0,0,0,.75); color: #fff; font-size: 11px; padding: 1px 5px; border-radius: 4px; }
.mr-res .th i { position: absolute; inset: 0; display: grid; place-items: center; color: #fff; font-style: normal; font-size: 13px; font-weight: 700; background: rgba(0,0,0,.25); opacity: 0; transition: opacity .15s; }
.mr-res .th:hover i { opacity: 1; }
.mr-res .bd { padding: 8px 10px 10px; display: flex; flex-direction: column; gap: 6px; flex: 1; font-size: 13px; }
.mr-res .bd b { font-weight: 600; line-height: 1.35; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.mr-res .bd small { color: #7a8493; }
.mr-res form { margin-top: auto; display: flex; gap: 6px; }
.mr-res .got { margin-top: auto; color: #15803d; font-size: 12px; font-weight: 600; }
.mr-sugg { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 6px; }
.mr-sugg a { font-size: 12px; padding: 3px 10px; border-radius: 999px; background: #f1f4f7; color: #3d4654; text-decoration: none; }
.mr-list img { width: 96px; border-radius: 6px; display: block; }
.mr-list td { vertical-align: middle; }
.mr-list input[type=number] { width: 70px; }
</style>

<div class="grid g2">
<div class="card"><h2>설정</h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="save">
    <div class="row">
      <label class="check"><input type="checkbox" name="mroom_on" <?php echo setting('mroom_on', '1') === '1' ? 'checked' : ''; ?>> 음악방 열기</label>
      <label>메뉴 이름<input name="mroom_name" maxlength="14" value="<?php echo h(setting('mroom_name', '강아지 음악방')); ?>"></label>
    </div>
    <label>칸(카테고리) <small>한 줄에 하나씩 "코드|이름" (코드는 영문). 코드를 바꾸면 그 칸에 담은 곡이 안 보이니, 이름만 바꾸세요.</small>
      <textarea name="mroom_cats" style="min-height:96px"><?php echo h(setting('mroom_cats', '')); ?></textarea></label>
    <label>YouTube Data API 키 <small>검색에만 씁니다 (주소 붙여넣기는 키 없이 됨). Google Cloud 콘솔 &gt; API 및 서비스 &gt; YouTube Data API v3 사용 설정 &gt; 사용자 인증 정보 &gt; API 키. 키를 웹사이트(dogwalk.kr) 제한 대신 "API 제한: YouTube Data API v3"로 묶어 두세요 (서버에서 부르므로).</small>
      <input name="yt_api_key" autocomplete="off" placeholder="<?php echo $key !== '' ? '저장됨 ••••' . h(substr($key, -4)) . ' (바꿀 때만 입력)' : 'AIza...'; ?>"></label>
    <?php if ($key !== ''): ?><label class="check"><input type="checkbox" name="yt_key_clear"> 저장된 키 지우기</label><?php endif; ?>
    <div><button class="b pri">저장</button></div>
  </form>
</div>
<div class="card"><h2>주소로 담기 <small class="hint">키 없이도 됩니다</small></h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="add_url">
    <label>담을 칸<select name="cat"><?php foreach ($cats as $c => $n): ?><option value="<?php echo h($c); ?>" <?php echo $c === $curCat ? 'selected' : ''; ?>><?php echo h($n); ?></option><?php endforeach; ?></select></label>
    <label>유튜브 주소 <small>여러 개는 줄을 바꿔 붙여 넣으세요 (한 번에 30개까지). 쇼츠·짧은 주소(youtu.be)도 됩니다.</small>
      <textarea name="urls" style="min-height:96px" placeholder="https://www.youtube.com/watch?v=..."></textarea></label>
    <div><button class="b pri">담기</button></div>
  </form>
</div>
</div>

<div class="card"><h2>유튜브에서 찾기 <small class="hint">같은 검색어는 하루 동안 저장해 두고 다시 써서, 하루 검색 한도(약 100번)를 아낍니다</small></h2>
  <?php if ($key === ''): ?><p class="flash warn">검색하려면 위에서 YouTube Data API 키를 먼저 넣어 주세요. 키가 없어도 "주소로 담기"는 됩니다.</p><?php endif; ?>
  <form method="get" class="f" style="grid-template-columns:1fr auto auto;align-items:end">
    <label>검색어<input name="q" value="<?php echo h($q); ?>" placeholder="예: 강아지 분리불안 음악"></label>
    <label>담을 칸<select name="cat"><?php foreach ($cats as $c => $n): ?><option value="<?php echo h($c); ?>" <?php echo $c === $curCat ? 'selected' : ''; ?>><?php echo h($n); ?></option><?php endforeach; ?></select></label>
    <button class="b pri">찾기</button>
  </form>
  <div class="mr-sugg"><?php foreach ($sugg as $s): ?><a href="?<?php echo h(http_build_query(array('q' => $s, 'cat' => $curCat))); ?>"><?php echo h($s); ?></a><?php endforeach; ?></div>
  <?php if ($err !== ''): ?><p class="flash warn" style="margin-top:12px"><?php echo h($err); ?></p><?php endif; ?>
  <?php if ($res): ?>
  <p class="hint" style="margin:14px 0 8px">그림을 누르면 여기서 바로 들어 볼 수 있어요. 다른 사이트에서 틀 수 없는 영상은 빼고 보여 줍니다.</p>
  <div class="mr-res">
    <?php foreach ($res as $v): ?>
    <div class="it">
      <div class="th" data-yt="<?php echo h($v['id']); ?>"><img src="<?php echo h(yt_thumb($v['id'])); ?>" alt="" loading="lazy"><?php if ($v['secs']): ?><span><?php echo h(yt_len_txt($v['secs'])); ?></span><?php elseif (!empty($v['live'])): ?><span>실시간</span><?php endif; ?><i>▶ 미리 듣기</i></div>
      <div class="bd"><b><?php echo h($v['title']); ?></b><small><?php echo h($v['channel']); ?></small>
        <?php if (isset($have[$v['id']])): ?><span class="got">✓ [<?php echo h($cats[$curCat]); ?>]에 담김</span>
        <?php else: ?><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="act" value="add"><input type="hidden" name="yt" value="<?php echo h($v['id']); ?>"><input type="hidden" name="q" value="<?php echo h($q); ?>">
          <select name="cat" style="flex:1"><?php foreach ($cats as $c => $n): ?><option value="<?php echo h($c); ?>" <?php echo $c === $curCat ? 'selected' : ''; ?>><?php echo h($n); ?></option><?php endforeach; ?></select><button class="b sm pri">담기</button></form><?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php elseif ($q !== '' && $err === ''): ?><p class="empty">찾은 영상이 없습니다.</p><?php endif; ?>
</div>

<div class="card"><h2>담아 둔 곡</h2>
  <div class="mr-tabs"><?php foreach ($cats as $c => $n): ?><a href="?cat=<?php echo h($c); ?>" class="<?php echo $c === $curCat ? 'on' : ''; ?>"><?php echo h($n); ?> <?php echo isset($counts[$c]) ? $counts[$c] : 0; ?></a><?php endforeach; ?></div>
  <form method="post" id="listForm"><?php echo csrf_field(); ?><input type="hidden" name="act" value="list"><input type="hidden" name="cat" value="<?php echo h($curCat); ?>"></form>
  <div class="table-wrap"><table class="mr-list">
  <thead><tr><th>영상</th><th>제목 · 채널</th><th>길이</th><th>재생</th><th>순서</th><th>보이기</th><th>관리</th></tr></thead><tbody>
  <?php foreach ($list as $r): ?>
  <tr>
    <td><a href="https://www.youtube.com/watch?v=<?php echo h($r['yt_id']); ?>" target="_blank" rel="noopener"><img src="<?php echo h(yt_thumb($r['yt_id'])); ?>" alt="" loading="lazy"></a></td>
    <td><b><?php echo h($r['title']); ?></b><br><small class="hint"><?php echo h($r['channel']); ?></small></td>
    <td><?php echo h(yt_len_txt($r['secs'])) ?: '-'; ?></td>
    <td><?php echo nf($r['plays']); ?></td>
    <td><input type="number" form="listForm" name="sort[<?php echo (int)$r['id']; ?>]" value="<?php echo (int)$r['sort']; ?>"></td>
    <td><input type="checkbox" form="listForm" name="on[<?php echo (int)$r['id']; ?>]" <?php echo $r['is_active'] ? 'checked' : ''; ?>></td>
    <td style="white-space:nowrap">
      <form method="post" style="display:inline-flex;gap:4px"><?php echo csrf_field(); ?><input type="hidden" name="act" value="move"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>"><input type="hidden" name="cat" value="<?php echo h($curCat); ?>">
        <select name="to"><?php foreach ($cats as $c => $n): if ($c === $curCat) { continue; } ?><option value="<?php echo h($c); ?>"><?php echo h($n); ?></option><?php endforeach; ?></select><button class="b sm">옮기기</button></form>
      <form method="post" style="display:inline"><?php echo csrf_field(); ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>"><input type="hidden" name="cat" value="<?php echo h($curCat); ?>"><button class="b sm danger" data-confirm="이 곡을 목록에서 뺄까요?">빼기</button></form>
    </td>
  </tr>
  <?php endforeach; if (!$list): ?><tr><td colspan="7" class="empty">이 칸에 담은 곡이 없습니다. 위에서 찾거나 주소를 붙여 넣어 담아 주세요.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($list): ?><p style="margin-top:12px"><button class="b pri" form="listForm">순서 · 보이기 저장</button> <small class="hint">순서는 작은 숫자가 위에 옵니다.</small></p><?php endif; ?>
</div>
<script>
document.querySelectorAll('[data-confirm]').forEach(function (b) { b.addEventListener('click', function (e) { if (!confirm(b.getAttribute('data-confirm'))) e.preventDefault(); }); });
document.querySelectorAll('.mr-res .th').forEach(function (t) {
  t.addEventListener('click', function () {                     // 미리 듣기: 누른 칸만 유튜브 플레이어로 바꾼다
    document.querySelectorAll('.mr-res .th iframe').forEach(function (f) { var p = f.parentNode; f.remove(); p.querySelectorAll('img,span,i').forEach(function (e) { e.style.display = ''; }); });
    t.querySelectorAll('img,span,i').forEach(function (e) { e.style.display = 'none'; });
    var f = document.createElement('iframe');
    f.src = 'https://www.youtube.com/embed/' + t.getAttribute('data-yt') + '?autoplay=1&rel=0&playsinline=1';
    f.allow = 'autoplay; encrypted-media; picture-in-picture'; f.allowFullscreen = true;
    t.appendChild(f);
  });
});
</script>
<?php admin_foot();
