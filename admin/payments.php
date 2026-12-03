<?php
require __DIR__ . '/_layout.php';
require DW_ROOT . '/inc/kcp.php';
if (is_post()) {
    $act = post('act');
    if ($act === 'config') {
        save_settings_from_post(array('kcp_enabled' => array('bool'), 'kcp_mode' => array('enum', array('test', 'real')), 'kcp_site_cd' => array('text', 20), 'kcp_site_name' => array('text', 40), 'refund_note' => array('text', 1000)));
        if (trim(post('kcp_cert')) !== '') { set_setting('kcp_cert', trim($_POST['kcp_cert'])); }
        if (trim(post('kcp_prikey')) !== '') { set_setting('kcp_prikey', trim($_POST['kcp_prikey'])); }
        if (post('kcp_prikey_pw') !== '') { set_setting('kcp_prikey_pw', $_POST['kcp_prikey_pw']); }
        if (isset($_POST['clear_keys'])) { set_setting('kcp_cert', ''); set_setting('kcp_prikey', ''); set_setting('kcp_prikey_pw', ''); }
        flash('결제 설정을 저장했습니다.');
    } elseif ($act === 'products') {
        $out = array(); $am = isset($_POST['amount']) ? (array)$_POST['amount'] : array(); $pt = isset($_POST['points']) ? (array)$_POST['points'] : array();
        foreach ($am as $i => $a) { if ((int)$a >= 100 && isset($pt[$i]) && (int)$pt[$i] > 0) { $out[] = array((int)$a, (int)$pt[$i]); } }
        set_setting('products', json_encode($out)); flash('충전 상품을 저장했습니다.');
    } elseif ($act === 'cancel') {
        $p = row('SELECT p.*, u.points upoints, u.username FROM dw_payments p JOIN dw_users u ON u.id = p.user_id WHERE p.id = ?', array((int)post('id')));
        if (!$p || $p['status'] !== 'paid') { flash('취소할 수 있는 결제가 아닙니다.', 'warn'); }
        elseif ((int)$p['upoints'] < (int)$p['points'] && !isset($_POST['force'])) { flash($p['username'] . ' 회원이 충전한 포인트를 이미 써서 회수할 수 없습니다. (보유 ' . nf($p['upoints']) . 'P)', 'warn'); }
        else {
            $res = kcp_cancel($p['tno'], cut(post('reason'), 50) ?: '관리자 취소');
            if (isset($res['res_cd']) && $res['res_cd'] === '0000') {
                q("UPDATE dw_payments SET status = 'cancelled', cancelled_at = ?, res_msg = ? WHERE id = ?", array(now(), '관리자 취소', $p['id']));
                $take = min((int)$p['points'], (int)$p['upoints']);
                $bal = $take > 0 ? add_points($p['user_id'], -$take, 'cancel', '충전 취소 ' . $p['order_no']) : (int)$p['upoints'];
                require_once DW_ROOT . '/inc/notify.php';
                notify_user($p['user_id'], 'cancel', array('포인트' => nf($take) . 'P', '금액' => nf($p['amount']) . '원', '주문번호' => $p['order_no'], '잔액' => nf($bal) . 'P', '일시' => date('Y-m-d H:i'), '링크' => full_url('mypage.php')));
                flash($p['order_no'] . ' 결제를 취소하고 ' . nf($take) . 'P를 회수했습니다.');
            } else { flash('KCP 취소 실패: ' . (isset($res['res_msg']) ? $res['res_msg'] : '') . ' (' . (isset($res['res_cd']) ? $res['res_cd'] : '') . ')', 'warn'); }
        }
    }
    back('payments.php');
}
$today = date('Y-m-d 00:00:00'); $month = date('Y-m-01 00:00:00');
$k = array(row("SELECT COUNT(*) c, COALESCE(SUM(amount),0) a, COALESCE(SUM(points),0) p FROM dw_payments WHERE status='paid' AND paid_at >= ?", array($today)),
    row("SELECT COUNT(*) c, COALESCE(SUM(amount),0) a, COALESCE(SUM(points),0) p FROM dw_payments WHERE status='paid' AND paid_at >= ?", array($month)),
    row("SELECT COUNT(*) c, COALESCE(SUM(amount),0) a, COALESCE(SUM(points),0) p FROM dw_payments WHERE status='paid'"));
$st = get('status'); $page = max(1, (int)get('page', 1)); $per = 30; $where = '1'; $arg = array();
if (in_array($st, array('paid', 'cancelled', 'failed', 'ready'), true)) { $where = 'p.status = ?'; $arg[] = $st; }
$total = (int)val("SELECT COUNT(*) FROM dw_payments p WHERE $where", $arg);
$list = rows("SELECT p.*, u.username, u.nickname FROM dw_payments p JOIN dw_users u ON u.id = p.user_id WHERE $where ORDER BY p.id DESC LIMIT " . (($page - 1) * $per) . ", $per", $arg);
$products = kcp_products(); $S = settings_all(); $sn = array('paid' => array('결제 완료', 'ok'), 'cancelled' => array('취소', 'no'), 'failed' => array('실패', ''), 'ready' => array('진행 중', ''));
admin_head('결제 (포인트 충전)', 'payments.php', '회원이 NHN KCP로 결제하고 포인트를 충전한 내역입니다. 사이트 코드·인증서·개인키는 이 화면에서 넣고 DB에 보관합니다.');
?>
<div class="kpis"><?php foreach (array('오늘 결제', '이번 달', '전체 (취소 제외)') as $i => $n): ?><div class="kpi"><span><?php echo $n; ?></span><b><?php echo nf($k[$i]['a']); ?>원</b><em><?php echo nf($k[$i]['c']); ?>건 · <?php echo nf($k[$i]['p']); ?>P</em></div><?php endforeach; ?></div>
<div class="grid g2">
<div class="card"><h2>설정 점검</h2>
  <ul class="check-list"><?php foreach (kcp_checklist() as $c): ?><li><span><?php echo h($c[0]); ?></span><span><?php echo badge($c[1] ? '확인' : '점검', $c[1] ? 'ok' : 'no'); ?></span><span><?php echo h($c[2]); ?></span></li><?php endforeach; ?></ul>
  <h3>KCP 연결 정보</h3>
  <form method="post" class="f" autocomplete="off"><?php echo csrf_field(); ?><input type="hidden" name="act" value="config">
    <label class="check"><input type="checkbox" name="kcp_enabled" <?php echo $S['kcp_enabled'] === '1' ? 'checked' : ''; ?>> 포인트 충전(결제) 사용 <small>(끄면 회원 화면의 충전 버튼이 사라집니다)</small></label>
    <div class="row"><label>모드<select name="kcp_mode"><option value="test" <?php echo $S['kcp_mode'] === 'test' ? 'selected' : ''; ?>>시험 (test)</option><option value="real" <?php echo $S['kcp_mode'] === 'real' ? 'selected' : ''; ?>>실결제 (real)</option></select></label>
      <label>사이트 코드<input type="text" name="kcp_site_cd" maxlength="20" value="<?php echo h($S['kcp_site_cd']); ?>"></label><label>상점 이름 <small>(영문 권장)</small><input type="text" name="kcp_site_name" maxlength="40" value="<?php echo h($S['kcp_site_name']); ?>"></label></div>
    <label>서버 인증서 (PEM) <small><?php echo $S['kcp_cert'] !== '' ? '저장됨 · 바꿀 때만 붙여 넣기' : 'KCP에서 받은 인증서 파일 내용을 그대로 붙여 넣기'; ?></small><textarea name="kcp_cert" class="mono" placeholder="-----BEGIN CERTIFICATE-----"></textarea></label>
    <label>개인키 (PEM) <small><?php echo $S['kcp_prikey'] !== '' ? '저장됨 · 바꿀 때만 붙여 넣기' : '결제 취소에 씁니다'; ?></small><textarea name="kcp_prikey" class="mono" placeholder="-----BEGIN ENCRYPTED PRIVATE KEY-----"></textarea></label>
    <label>개인키 비밀번호 <small><?php echo $S['kcp_prikey_pw'] !== '' ? '저장됨 · 바꿀 때만 입력' : ''; ?></small><input type="password" name="kcp_prikey_pw" autocomplete="new-password"></label>
    <label>충전 안내 · 취소(환불) 규정 <small>(충전 화면에 그대로 보입니다)</small><textarea name="refund_note"><?php echo h($S['refund_note']); ?></textarea></label>
    <label class="check"><input type="checkbox" name="clear_keys"> 저장된 인증서·개인키 지우기</label>
    <div><button class="b pri">저장</button></div></form>
</div>
<div class="card"><h2>충전 상품</h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="products">
    <table><thead><tr><th>결제 금액 (원)</th><th>충전 포인트 (P)</th><th>원당 포인트</th></tr></thead><tbody>
    <?php for ($i = 0; $i < 8; $i++): $p = isset($products[$i]) ? $products[$i] : null; ?>
    <tr><td><input type="number" name="amount[]" min="0" step="100" value="<?php echo $p ? $p[0] : ''; ?>" placeholder="예: 5000"></td><td><input type="number" name="points[]" min="0" value="<?php echo $p ? $p[1] : ''; ?>" placeholder="예: 550"></td><td><?php echo $p ? round($p[1] / $p[0], 3) : ''; ?></td></tr>
    <?php endfor; ?></tbody></table>
    <p class="hint">금액 100원 이상, 포인트 1 이상인 줄만 저장됩니다. 비운 줄은 지워집니다.</p>
    <div><button class="b pri">상품 저장</button></div></form>
</div></div>
<div class="card"><div class="card-head"><h2>결제 내역</h2><span>전체 <?php echo nf($total); ?>건</span></div>
  <div class="toolbar"><form method="get"><select name="status"><option value="">모든 상태</option><?php foreach ($sn as $key => $v): ?><option value="<?php echo $key; ?>" <?php echo $st === $key ? 'selected' : ''; ?>><?php echo $v[0]; ?></option><?php endforeach; ?></select><button class="b">보기</button></form></div>
  <div class="table-wrap"><table><thead><tr><th>일시</th><th>주문번호</th><th>회원</th><th class="num">금액</th><th class="num">포인트</th><th>수단</th><th>상태</th><th>KCP 거래번호</th><th>결과</th><th>관리</th></tr></thead><tbody>
  <?php foreach ($list as $p): ?><tr><td><?php echo h(substr($p['paid_at'] ?: $p['created_at'], 0, 16)); ?></td><td><?php echo h($p['order_no']); ?></td><td><?php echo h($p['username'] . ' ' . $p['nickname']); ?></td>
    <td class="num"><?php echo nf($p['amount']); ?>원</td><td class="num"><?php echo nf($p['points']); ?>P</td><td><?php echo h($p['method'] ?: '-'); ?></td><td><?php echo badge($sn[$p['status']][0], $sn[$p['status']][1]); ?></td>
    <td><?php echo h($p['tno'] ?: '-'); ?></td><td class="wrap"><?php echo h($p['res_msg']); ?><?php echo $p['cancelled_at'] ? ' · ' . h(substr($p['cancelled_at'], 0, 16)) : ''; ?></td>
    <td><?php if ($p['status'] === 'paid'): ?><form method="post" class="acts" data-confirm="<?php echo h($p['order_no'] . ' 결제 ' . nf($p['amount']) . "원을 취소(환불)할까요?\n충전한 포인트를 회수합니다."); ?>"><?php echo csrf_field(); ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>"><input type="text" name="reason" placeholder="취소 사유" style="width:120px"><label class="check"><input type="checkbox" name="force"> 포인트를 써도 취소</label><button class="b sm danger">취소</button></form><?php endif; ?></td></tr>
  <?php endforeach; if (!$list): ?><tr><td colspan="10" class="empty">결제 내역이 없습니다.</td></tr><?php endif; ?>
  </tbody></table></div><?php echo pager($total, $per, $page, array('status' => $st)); ?></div>
<?php admin_foot();
