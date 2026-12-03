<?php
/** 광고판: 배경마다 세울 개수를 정하고, 칸마다 사진과 링크 주소를 넣는다 */
require __DIR__ . '/_layout.php';
$AD_MAX = 8;
$courses = rows('SELECT * FROM dw_courses ORDER BY sort, id');

if (is_post()) {
    $act = post('act');
    if ($act === 'counts') {
        $n = isset($_POST['n']) && is_array($_POST['n']) ? $_POST['n'] : array();
        foreach ($courses as $c) {
            $v = isset($n[$c['id']]) ? clampi($n[$c['id']], 0, $AD_MAX) : 0;
            if ($v !== (int)$c['ad_count']) { q('UPDATE dw_courses SET ad_count = ? WHERE id = ?', array($v, $c['id'])); }
        }
        flash('배경마다 세울 광고판 수를 저장했습니다.');
    } elseif ($act === 'contact') {
        $u = post('ad_contact_url');
        if ($u !== '' && !ad_url_ok($u)) { flash('광고문의 링크는 http:// 또는 https:// 로 시작해야 합니다.', 'warn'); }
        else { set_setting('ad_contact_url', $u); }
        set_setting('ad_contact', cut(post('ad_contact'), 60));
        flash('광고문의 안내를 저장했습니다.');
    } elseif ($act === 'ad_save' || $act === 'ad_clear') {
        $cid = (int)post('cid'); $slot = clampi(post('slot'), 1, $AD_MAX);
        $c = row('SELECT * FROM dw_courses WHERE id = ?', array($cid));
        $cur = $c ? row('SELECT * FROM dw_ads WHERE course_id = ? AND slot = ?', array($cid, $slot)) : null;
        if (!$c) { flash('배경을 찾지 못했습니다.', 'warn'); }
        elseif ($act === 'ad_clear') {
            if ($cur) { remove_upload($cur['image_path']); q('DELETE FROM dw_ads WHERE id = ?', array($cur['id'])); }
            flash($c['name'] . ' ' . $slot . '번 광고판을 비웠습니다. 이제 광고문의로 나옵니다.');
        } else {
            $link = post('link_url'); $title = cut(post('title'), 60);
            $img = $cur ? $cur['image_path'] : '';
            $ok = true;
            if ($link !== '' && !ad_url_ok($link)) { flash('링크 주소는 http:// 또는 https:// 로 시작하는 290자 이내 주소여야 합니다.', 'warn'); $ok = false; }
            if ($ok && !empty($_FILES['image']['name'])) {
                $up = upload_to('image', 'uploads/ads', array('jpg', 'jpeg', 'png', 'webp'), 8);
                if (!$up[0]) { flash($up[1], 'warn'); $ok = false; }
                elseif (!@getimagesize(DW_ROOT . '/' . $up[1])) { remove_upload($up[1]); flash('이미지 파일이 아닙니다.', 'warn'); $ok = false; }
                else { remove_upload($img); $img = $up[1]; }
            }
            if ($ok) {
                if ($cur) { q('UPDATE dw_ads SET title = ?, image_path = ?, link_url = ?, is_active = 1 WHERE id = ?', array($title, $img, $link, $cur['id'])); }
                else { q('INSERT INTO dw_ads (course_id, slot, title, image_path, link_url, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, ?)', array($cid, $slot, $title, $img, $link, now())); }
                flash($c['name'] . ' ' . $slot . '번 광고판을 저장했습니다.');
            }
        }
    }
    back('ads.php' . ($act === 'ad_save' || $act === 'ad_clear' ? '?id=' . (int)post('cid') : ''));
}
$ads = array();
foreach (rows('SELECT * FROM dw_ads ORDER BY course_id, slot') as $a) { $ads[(int)$a['course_id']][(int)$a['slot']] = $a; }
$total = 0;
foreach ($courses as $c) { $total += (int)$c['ad_count']; }
$pick = null;                                            // 아래에서 내용을 고치는 배경 (한 번에 하나만 본다)
$want = (int)get('id');
foreach ($courses as $c) {
    if ((int)$c['ad_count'] < 1) { continue; }
    if ((int)$c['id'] === $want) { $pick = $c; break; }
    if ($pick === null) { $pick = $c; }
}
admin_head('광고판', 'ads.php', '배경(코스)마다 산책로 옆에 세우는 광고판입니다. 배경마다 몇 개를 세울지 정하고, 광고판마다 사진과 링크 주소를 넣습니다. <b>사진을 넣은 광고판</b>은 그 사진이 보이고, 누르면 링크가 <b>새 창</b>으로 열립니다. <b>비어 있는 광고판</b>에는 "광고문의"가 나옵니다. 사진은 가로가 세로의 2배(예: 1200 × 600)일 때 잘리지 않고 꽉 찹니다.');
?>
<div class="card"><h2>배경마다 세울 광고판 수</h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="counts">
    <div class="table-wrap"><table><thead><tr><th>배경(코스)</th><th>종류</th><th>공개</th><th class="num">광고판 수 (0~<?php echo $AD_MAX; ?>)</th><th class="num">사진 넣은 칸</th><th>관리</th></tr></thead><tbody>
    <?php foreach ($courses as $c): $filled = 0; if (isset($ads[$c['id']])) { foreach ($ads[$c['id']] as $a) { if (model_file_ok($a['image_path'])) { $filled++; } } } ?>
    <tr><td><b><?php echo h($c['name']); ?></b></td><td><?php echo $c['bg_type'] === 'custom' ? badge('만든 배경', 'adm') : badge('한강', ''); ?></td>
      <td><?php echo $c['is_active'] ? badge('공개', 'ok') : badge('비공개', 'no'); ?></td>
      <td class="num"><input type="number" name="n[<?php echo (int)$c['id']; ?>]" min="0" max="<?php echo $AD_MAX; ?>" value="<?php echo (int)$c['ad_count']; ?>" style="max-width:90px"></td>
      <td class="num"><?php echo $filled; ?> / <?php echo (int)$c['ad_count']; ?></td>
      <td><?php if ((int)$c['ad_count'] > 0): ?><a class="b sm<?php echo $pick && (int)$pick['id'] === (int)$c['id'] ? '' : ' pri'; ?>" href="ads.php?id=<?php echo (int)$c['id']; ?>">광고 넣기</a><?php endif; ?></td></tr>
    <?php endforeach; if (!$courses): ?><tr><td colspan="6" class="empty">먼저 [배경·코스]에서 코스를 만들어 주세요.</td></tr><?php endif; ?>
    </tbody></table></div>
    <p class="hint">0으로 두면 그 배경에는 광고판이 서지 않습니다. 광고판은 산책로를 따라 고르게 나뉘어 섭니다 (한강 코스는 잔디밭 앞쪽, 만든 배경은 길 양옆에 번갈아).</p>
    <div><button class="b pri">광고판 수 저장</button></div></form>
</div>
<div class="card"><h2>광고문의 안내</h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="contact">
    <div class="row">
      <label>광고문의 아래에 적을 글 <small>비어 있는 광고판에 "광고문의"와 함께 작게 나옵니다 (전화번호, 이메일 등)</small>
        <input type="text" name="ad_contact" maxlength="60" value="<?php echo h(setting('ad_contact')); ?>" placeholder="예: 02-0000-0000"></label>
      <label>광고문의 링크 주소 <small>비어 있는 광고판을 눌렀을 때 새 창으로 열 주소 (비우면 눌러도 열리지 않습니다)</small>
        <input type="url" name="ad_contact_url" maxlength="290" value="<?php echo h(setting('ad_contact_url')); ?>" placeholder="https://"></label>
    </div>
    <div><button class="b pri">저장</button></div></form>
</div>
<?php if ($pick): $n = (int)$pick['ad_count']; ?>
<div class="card"><h2><?php echo h($pick['name']); ?> 광고판 <small class="hint"><?php echo $n; ?>개 · 위 표의 [광고 넣기]로 다른 배경을 고릅니다</small></h2>
  <div class="table-wrap"><table><thead><tr><th>번호</th><th>지금 모습</th><th>사진 · 링크 · 광고주</th><th>관리</th></tr></thead><tbody>
  <?php for ($i = 1; $i <= $n; $i++): $a = isset($ads[$pick['id']][$i]) ? $ads[$pick['id']][$i] : null; $has = $a && model_file_ok($a['image_path']); ?>
  <tr><td><b><?php echo $i; ?>번</b></td>
    <td><?php if ($has): ?><img src="<?php echo h(url($a['image_path'])); ?>" alt="" style="width:190px;max-width:38vw;border-radius:8px;display:block"><span class="hint"><?php echo h(basename($a['image_path'])); ?></span>
        <?php else: ?><?php echo badge('광고문의', 'no'); ?> <span class="hint">사진이 없어 "광고문의"가 나옵니다</span><?php endif; ?></td>
    <td><form method="post" enctype="multipart/form-data" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="ad_save"><input type="hidden" name="cid" value="<?php echo (int)$pick['id']; ?>"><input type="hidden" name="slot" value="<?php echo $i; ?>">
      <div class="row">
        <label>사진 <small>jpg, png, webp · 8MB 까지 · 가로:세로 = 2:1 권장<?php echo $has ? ' (새로 고르면 바뀝니다)' : ''; ?></small><input type="file" name="image" accept=".jpg,.jpeg,.png,.webp"></label>
        <label>링크 주소 <small>누르면 새 창으로 열립니다 (비우면 열리지 않습니다)</small><input type="url" name="link_url" maxlength="290" value="<?php echo h($a ? $a['link_url'] : ''); ?>" placeholder="https://"></label>
        <label>광고주 이름 <small>관리용 메모</small><input type="text" name="title" maxlength="60" value="<?php echo h($a ? $a['title'] : ''); ?>"></label>
      </div>
      <div><button class="b pri">저장</button></div></form></td>
    <td><?php if ($a): ?><form method="post" data-confirm="<?php echo h($i . '번 광고판을 비울까요? 사진과 링크가 지워지고 광고문의로 돌아갑니다.'); ?>"><?php echo csrf_field(); ?><input type="hidden" name="cid" value="<?php echo (int)$pick['id']; ?>"><input type="hidden" name="slot" value="<?php echo $i; ?>"><button class="b sm danger" name="act" value="ad_clear">비우기</button></form><?php endif; ?></td></tr>
  <?php endfor; ?>
  </tbody></table></div>
  <p class="hint">사진이 2:1 이 아니면 가운데를 잘라 판에 꽉 채웁니다. 광고판에 넣은 사진은 산책 화면에서 바로 바뀝니다 (화면을 새로 고치면 보입니다).</p>
</div>
<?php elseif (!$total): ?>
<p class="hint">아직 광고판을 세운 배경이 없습니다. 위에서 배경마다 광고판 수를 1개 이상으로 저장하면 광고판 칸이 나타납니다.</p>
<?php endif; admin_foot();
