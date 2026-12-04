<?php
/** 도그워크(DogWalk) 관리자 - 애견신문: 네이버 API 키, 면(검색어), 호 만들기, 기사 숨기기·1면 고르기 */
require __DIR__ . '/_layout.php';
require_once DW_ROOT . '/inc/news.php';
$day = preg_match('/^\d{4}-\d{2}-\d{2}$/', get('d')) ? get('d') : date('Y-m-d');

if (is_post()) {
    $act = post('act'); $back = 'news.php?d=' . (preg_match('/^\d{4}-\d{2}-\d{2}$/', post('d')) ? post('d') : $day);
    if ($act === 'save') {
        save_settings_from_post(array('news_on' => array('bool'), 'news_name' => array('text', 14), 'news_sections' => array('text', 1000), 'news_per_sec' => array('int', 3, 30)));
        if (setting('news_name', '') === '') { set_setting('news_name', '애견신문'); }
        $st = post('news_start');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $st)) { set_setting('news_start', $st); }
        foreach (array('news_id', 'news_secret') as $k) { $v = trim((string)post($k)); if ($v !== '' && strpos($v, '•') === false) { set_setting($k, mb_substr($v, 0, 80)); } }
        if (isset($_POST['news_key_clear'])) { set_setting('news_id', ''); set_setting('news_secret', ''); }
        flash('애견신문 설정을 저장했습니다.');
        $back = 'news.php';
    } elseif ($act === 'build') {                       // 한 호 다시 모으기 (있는 기사는 그대로, 새 기사만 더한다)
        @set_time_limit(120);
        $d = post('d'); $r = news_build($d);
        flash($r['error'] !== '' ? '기사를 모으지 못했습니다: ' . $r['error'] : '제' . news_no($d) . '호(' . $d . ')에 새 기사 ' . $r['added'] . '건을 실었습니다.', $r['error'] !== '' ? 'warn' : 'ok');
    } elseif ($act === 'build_all') {                   // 첫 호부터 어제까지 아직 안 만든 호를 모두
        @set_time_limit(300);
        $n = 0; $made = 0; $err = '';
        for ($t = strtotime(news_start()); $t <= time(); $t += 86400) {
            $d = date('Y-m-d', $t);
            if ((int)val('SELECT v FROM dw_settings WHERE k = ?', array('news_built_' . $d)) && $d !== date('Y-m-d')) { continue; }
            $r = news_build($d); $n++; $made += $r['added'];
            if ($r['error'] !== '') { $err = $r['error']; break; }
        }
        flash($err !== '' ? '만드는 중 멈췄습니다: ' . $err : $n . '개 호를 만들어 기사 ' . $made . '건을 실었습니다.', $err !== '' ? 'warn' : 'ok');
    } elseif ($act === 'hide' || $act === 'show') {
        q('UPDATE dw_news SET hidden = ? WHERE id = ?', array($act === 'hide' ? 1 : 0, (int)post('id')));
    } elseif ($act === 'pick') {                        // 1면 머리기사로
        $r = row('SELECT day FROM dw_news WHERE id = ?', array((int)post('id')));
        if ($r) { q('UPDATE dw_news SET pick = 0 WHERE day = ?', array($r['day'])); q('UPDATE dw_news SET pick = 1 WHERE id = ?', array((int)post('id'))); flash('1면 머리기사로 정했습니다.'); }
    } elseif ($act === 'delete_day') {
        $n = q('DELETE FROM dw_news WHERE day = ?', array(post('d')))->rowCount();
        q('DELETE FROM dw_settings WHERE k = ?', array('news_built_' . post('d')));
        flash($n . '건을 지웠습니다. [이 호 다시 모으기]로 새로 만들 수 있어요.');
    }
    back($back);
}

$list = rows('SELECT * FROM dw_news WHERE day = ? ORDER BY section, pub_at DESC', array($day));
$days = rows('SELECT day, COUNT(*) n, SUM(hidden) h FROM dw_news GROUP BY day ORDER BY day DESC LIMIT 60');
$idSet = trim((string)setting('news_id', '')) !== '';
admin_head('애견신문', 'news.php', '네이버 뉴스 검색 API 로 반려견 기사를 모아 하루 한 호씩 <a href="' . h(url('news.php')) . '" target="_blank">애견신문</a>을 만듭니다. 오늘 호는 한 시간마다 새 기사가 더해지고, 지난 호는 하루가 끝나면 그대로 남습니다. 기사 제목·요약만 싣고 원문은 언론사 링크로 보냅니다.');
?>
<div class="grid g2">
<div class="card"><h2>설정</h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="save">
    <div class="row">
      <label class="check"><input type="checkbox" name="news_on" <?php echo setting('news_on', '1') === '1' ? 'checked' : ''; ?>> 애견신문 열기</label>
      <label>신문 이름<input name="news_name" maxlength="14" value="<?php echo h(setting('news_name', '애견신문')); ?>"></label>
      <label>첫 호 날짜<input type="date" name="news_start" value="<?php echo h(news_start()); ?>"></label>
      <label>면마다 하루 기사 수<input type="number" name="news_per_sec" min="3" max="30" value="<?php echo (int)setting('news_per_sec', '10'); ?>"></label>
    </div>
    <label>면(섹션)과 검색어 <small>한 줄에 "면 이름|검색어1,검색어2" (검색어는 면마다 4개까지)</small>
      <textarea name="news_sections" style="min-height:96px"><?php echo h(setting('news_sections', '')); ?></textarea></label>
    <div class="row">
      <label>API HUB Client ID<input name="news_id" autocomplete="off" placeholder="<?php echo $idSet ? '저장됨 (바꿀 때만 입력)' : ''; ?>"></label>
      <label>API HUB Client Secret<input name="news_secret" autocomplete="off" placeholder="<?php echo trim((string)setting('news_secret', '')) !== '' ? '저장됨 ••••' : ''; ?>"></label>
    </div>
    <p class="hint">네이버 클라우드 플랫폼 콘솔 &gt; <b>NAVER API HUB</b> &gt; 신청하기 &gt; Application 등록 &gt; <b>뉴스 검색</b> 선택 &gt; 인증 정보에서 Client ID / Secret 복사. (developers.naver.com 의 예전 키는 쓸 수 없습니다.)</p>
    <?php if ($idSet): ?><label class="check"><input type="checkbox" name="news_key_clear"> 저장된 키 지우기</label><?php endif; ?>
    <div><button class="b pri">저장</button></div>
  </form>
</div>
<div class="card"><h2>호 만들기</h2>
  <?php if (!news_ready()): ?><p class="flash warn">네이버 Client ID / Secret 을 먼저 넣어 주세요.</p><?php endif; ?>
  <form method="post" class="f" style="grid-template-columns:1fr auto;align-items:end"><?php echo csrf_field(); ?><input type="hidden" name="act" value="build">
    <label>날짜<input type="date" name="d" value="<?php echo h($day); ?>" min="<?php echo h(news_start()); ?>" max="<?php echo date('Y-m-d'); ?>"></label>
    <button class="b pri">이 호 다시 모으기</button>
  </form>
  <form method="post" style="margin-top:10px"><?php echo csrf_field(); ?><input type="hidden" name="act" value="build_all"><button class="b">첫 호부터 빠진 호 모두 만들기</button>
    <small class="hint">네이버 검색은 최신순으로 검색어마다 1,000건까지만 거슬러 가서, 기사가 많은 검색어는 며칠 전 기사를 다 못 찾을 수 있어요.</small></form>
  <h3 style="margin:16px 0 6px;font-size:14px">만든 호</h3>
  <div class="mr-tabs" style="display:flex;flex-wrap:wrap;gap:6px">
    <?php foreach ($days as $d): ?><a class="b sm<?php echo $d['day'] === $day ? ' pri' : ''; ?>" href="?d=<?php echo h($d['day']); ?>">제<?php echo news_no($d['day']); ?>호 <?php echo h(substr($d['day'], 5)); ?> · <?php echo (int)$d['n']; ?>건</a><?php endforeach; ?>
    <?php if (!$days): ?><span class="hint">아직 만든 호가 없습니다.</span><?php endif; ?>
  </div>
</div>
</div>

<div class="card"><h2>제<?php echo news_no($day); ?>호 (<?php echo h($day); ?>) 기사 <small class="hint"><a href="<?php echo h(url('news.php?d=' . $day)); ?>" target="_blank">신문으로 보기</a></small></h2>
  <div class="table-wrap"><table>
  <thead><tr><th>면</th><th>제목 · 요약</th><th>언론사</th><th>시각</th><th>관리</th></tr></thead><tbody>
  <?php foreach ($list as $r): ?>
  <tr style="<?php echo $r['hidden'] ? 'opacity:.45' : ''; ?>">
    <td><?php echo h($r['section']); ?><?php echo $r['pick'] ? '<br><b style="color:#cf4500">1면</b>' : ''; ?></td>
    <td><a href="<?php echo h($r['link']); ?>" target="_blank" rel="noopener"><b><?php echo h($r['title']); ?></b></a><br><small class="hint"><?php echo h(mb_substr($r['descr'], 0, 90)); ?></small></td>
    <td><?php echo h($r['press']); ?></td><td><?php echo h(substr($r['pub_at'], 11, 5)); ?></td>
    <td style="white-space:nowrap">
      <form method="post" style="display:inline"><?php echo csrf_field(); ?><input type="hidden" name="d" value="<?php echo h($day); ?>"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
        <button class="b sm" name="act" value="<?php echo $r['hidden'] ? 'show' : 'hide'; ?>"><?php echo $r['hidden'] ? '보이기' : '숨기기'; ?></button>
        <?php if (!$r['hidden'] && !$r['pick']): ?><button class="b sm" name="act" value="pick">1면으로</button><?php endif; ?></form>
    </td>
  </tr>
  <?php endforeach; if (!$list): ?><tr><td colspan="5" class="empty">이 호에 실린 기사가 없습니다.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($list): ?><form method="post" style="margin-top:10px"><?php echo csrf_field(); ?><input type="hidden" name="act" value="delete_day"><input type="hidden" name="d" value="<?php echo h($day); ?>"><button class="b sm danger" onclick="return confirm('이 호의 기사를 모두 지울까요?')">이 호 비우기</button></form><?php endif; ?>
</div>
<?php admin_foot();
