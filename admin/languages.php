<?php
require __DIR__ . '/_layout.php';
$presets = array('en' => array('English', '영어'), 'ja' => array('日本語', '일본어'), 'zh-CN' => array('简体中文', '중국어(간체)'), 'zh-TW' => array('繁體中文', '중국어(번체)'), 'vi' => array('Tiếng Việt', '베트남어'),
    'th' => array('ไทย', '태국어'), 'id' => array('Bahasa Indonesia', '인도네시아어'), 'ms' => array('Bahasa Melayu', '말레이어'), 'tl' => array('Filipino', '필리핀어'), 'mn' => array('Монгол', '몽골어'),
    'ru' => array('Русский', '러시아어'), 'es' => array('Español', '스페인어'), 'fr' => array('Français', '프랑스어'), 'de' => array('Deutsch', '독일어'), 'it' => array('Italiano', '이탈리아어'),
    'pt' => array('Português', '포르투갈어'), 'ar' => array('العربية', '아랍어'), 'hi' => array('हिन्दी', '힌디어'), 'tr' => array('Türkçe', '터키어'), 'uz' => array('Oʻzbek', '우즈베크어'));
if (is_post()) {
    $act = post('act'); $code = post('code');
    if ($act === 'toggle_all') { set_setting('translate_enabled', setting('translate_enabled') === '1' ? '0' : '1'); flash('번역 기능을 ' . (setting('translate_enabled') === '1' ? '켰습니다.' : '껐습니다.')); }
    elseif ($act === 'add') {
        $c = post('preset') !== '' ? post('preset') : post('custom_code'); $label = cut(post('label'), 40);
        if (!preg_match('/^[a-zA-Z]{2,3}(-[a-zA-Z]{2,4})?$/', $c) || $c === 'ko') { flash('언어 코드를 확인해 주세요. (예: en, zh-CN)', 'warn'); }
        else { if ($label === '') { $label = isset($presets[$c]) ? $presets[$c][0] : $c; }
            q('INSERT INTO dw_languages (code, label, name_ko, sort, visible) VALUES (?, ?, ?, ?, 1) ON DUPLICATE KEY UPDATE label = VALUES(label)', array($c, $label, isset($presets[$c]) ? $presets[$c][1] : null, (int)val('SELECT COALESCE(MAX(sort),0) + 10 FROM dw_languages'))); flash($label . ' 언어를 추가했습니다.'); }
    } elseif (row('SELECT 1 FROM dw_languages WHERE code = ?', array($code))) {
        if ($act === 'save') { q('UPDATE dw_languages SET label = ?, sort = ? WHERE code = ?', array(cut(post('label'), 40) ?: $code, clampi(post('sort'), 0, 9999), $code)); flash('저장했습니다.'); }
        elseif ($act === 'toggle') { q('UPDATE dw_languages SET visible = 1 - visible WHERE code = ?', array($code)); flash('보이기 상태를 바꿨습니다.'); }
        elseif ($act === 'delete') { q('DELETE FROM dw_languages WHERE code = ?', array($code)); flash('삭제했습니다.'); }
    }
    back('languages.php');
}
$list = rows('SELECT * FROM dw_languages ORDER BY sort, code'); $on = setting('translate_enabled') === '1'; $have = array(); foreach ($list as $l) { $have[$l['code']] = 1; }
admin_head('언어(번역) 관리', 'languages.php', '사이트 위쪽에 언어 버튼이 생기고, 방문자가 언어를 고르면 화면 글자가 그 언어로 바뀌어 보입니다. 번역은 구글 번역이 자동으로 합니다(원래 글은 한국어). 기계 번역이라 어색한 표현이 있을 수 있습니다. 3D 화면의 그림은 그대로이고, 관리자 화면은 번역되지 않습니다.');
?>
<div class="grid g2">
<div class="card"><h2>번역 기능 <?php echo $on ? badge('켜짐', 'ok') : badge('꺼짐', 'no'); ?></h2>
  <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="act" value="toggle_all"><button class="b <?php echo $on ? '' : 'pri'; ?>"><?php echo $on ? '끄기' : '켜기'; ?></button></form>
  <p class="hint">끄면 언어 버튼이 사라지고 모두 한국어로 보입니다.</p></div>
<div class="card"><h2>언어 추가</h2>
  <form method="post" class="inline"><?php echo csrf_field(); ?><input type="hidden" name="act" value="add">
    <label>언어<select name="preset"><?php foreach ($presets as $c => $p): if (isset($have[$c])) { continue; } ?><option value="<?php echo $c; ?>"><?php echo h($p[1] . ' — ' . $p[0] . ' (' . $c . ')'); ?></option><?php endforeach; ?><option value="">직접 입력</option></select></label>
    <label>언어 코드 <small>(직접 입력일 때)</small><input type="text" name="custom_code" maxlength="10" placeholder="예: nl"></label>
    <label>보일 이름 <small>(비우면 기본)</small><input type="text" name="label" maxlength="40"></label><button class="b pri">추가</button></form></div>
</div>
<div class="card"><h2>등록된 언어</h2><div class="table-wrap"><table><thead><tr><th>이름 · 코드</th><th>순서</th><th>보이기</th><th>관리</th></tr></thead><tbody>
<tr><td><b>한국어</b> <span class="hint">ko · 원래 언어(항상 맨 앞)</span></td><td>-</td><td>항상</td><td></td></tr>
<?php foreach ($list as $l): ?>
<tr><td colspan="2"><form method="post" class="inline" style="flex-wrap:nowrap"><?php echo csrf_field(); ?><input type="hidden" name="code" value="<?php echo h($l['code']); ?>"><input type="hidden" name="act" value="save">
  <input type="text" name="label" value="<?php echo h($l['label']); ?>" maxlength="40" style="max-width:200px"><span class="hint"><?php echo h($l['code'] . ' · ' . $l['name_ko']); ?></span>
  <input type="number" name="sort" value="<?php echo (int)$l['sort']; ?>" style="max-width:90px"><button class="b sm">저장</button></form></td>
  <td><?php echo $l['visible'] ? badge('보임', 'ok') : badge('숨김', 'no'); ?></td>
  <td><form method="post" class="acts"><?php echo csrf_field(); ?><input type="hidden" name="code" value="<?php echo h($l['code']); ?>"><button class="b sm" name="act" value="toggle"><?php echo $l['visible'] ? '숨기기' : '보이기'; ?></button><button class="b sm danger" name="act" value="delete" data-confirm="<?php echo h($l['label'] . ' 언어를 삭제할까요?'); ?>">삭제</button></form></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php admin_foot();
