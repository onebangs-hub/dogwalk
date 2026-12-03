<?php
/**
 * 도그워크(DogWalk) - 산책 사진첩
 *   산책 중 [사진]으로 찍어 올린 사진을 모아 본다. 회원 본인 것만 보이고 지울 수 있다.
 */
require __DIR__ . '/inc/page.php';

$u = current_user();
if (!$u) { flash('로그인하면 사진첩을 쓸 수 있습니다.'); redirect('login.php?to=photos.php'); }

if (is_post()) {
    csrf_check();
    $id = (int)post('del');
    $ph = $id ? row('SELECT * FROM dw_photos WHERE id = ? AND user_id = ?', array($id, $u['id'])) : null;
    if ($ph) {
        @unlink(DW_ROOT . '/' . $ph['file_path']);
        q('DELETE FROM dw_photos WHERE id = ?', array($ph['id']));
        flash('사진을 지웠습니다.');
    }
    redirect('photos.php');
}

$list = rows('SELECT * FROM dw_photos WHERE user_id = ? ORDER BY id DESC LIMIT 60', array($u['id']));
page_head('산책 사진첩', 'photos');
?>
<h1>산책 사진첩</h1>
<p class="lead">산책 중 오른쪽 위 [사진]을 누르면 지금 보이는 화면이 여기에 쌓입니다. 최근 60장까지 보관합니다.</p>

<?php if (!$list): ?>
  <div class="card empty">
    <p>아직 찍은 사진이 없습니다.</p>
    <p><a class="btn btn-primary" href="<?php echo h(url('index.php')); ?>">산책하러 가기</a></p>
  </div>
<?php else: ?>
  <div class="album">
    <?php foreach ($list as $p): ?>
      <figure class="shotcard">
        <a href="<?php echo h(url($p['file_path'])); ?>" target="_blank" rel="noopener">
          <img src="<?php echo h(url($p['file_path'])); ?>" alt="산책 사진" loading="lazy">
        </a>
        <figcaption>
          <b><?php echo h($p['dog_name'] !== '' ? $p['dog_name'] : '강아지'); ?></b>
          <span><?php echo h($p['course_name']); ?></span>
          <small><?php echo h(substr($p['created_at'], 0, 16)); ?> · <?php $dm = (float)$p['distance']; echo h($dm >= 1000 ? number_format($dm / 1000, 2) . ' km' : nf(round($dm)) . ' m'); ?></small>
        </figcaption>
        <div class="shotcard-btns">
          <a class="btn sm" href="<?php echo h(url($p['file_path'])); ?>" download>내려받기</a>
          <form method="post" class="inline" onsubmit="return confirm('이 사진을 지울까요?');">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="del" value="<?php echo (int)$p['id']; ?>">
            <button type="submit" class="btn sm">지우기</button>
          </form>
        </div>
      </figure>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php page_foot(); ?>
