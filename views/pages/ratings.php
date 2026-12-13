    <main>
      <h2 class="section-title"><span>⭐</span> 活動評分</h2>
      <?php
      $rate_e_id = $_GET['e_id'] ?? '';
      if ($rate_e_id === ''):
          $allEv = $conn->query("SELECT * FROM event ORDER BY e_date DESC");
      ?>
        <p style="color: var(--text-muted); margin-bottom: 16px;">請先選一場活動來評分：</p>
        <ul class="item-list">
          <?php while ($ev = $allEv->fetch_assoc()): ?>
            <li><span><strong><?= htmlspecialchars($ev['e_name']) ?></strong>（<?= $ev['e_date'] ?>）</span><a href="?page=ratings&e_id=<?= urlencode($ev['e_id']) ?>" class="btn-primary" style="padding: 6px 12px;">評分</a></li>
          <?php endwhile; ?>
        </ul>
      <?php else:
          $evStmt = $conn->prepare("SELECT * FROM event WHERE e_id = ?");
          $evStmt->bind_param("s", $rate_e_id);
          $evStmt->execute();
          $evRow = $evStmt->get_result()->fetch_assoc();
          $evStmt->close();
          if (!$evRow):
      ?>
        <p style="color: var(--text-muted);">找不到這場活動。</p>
      <?php else:
          $today = date("Y-m-d");
          $isEnded = $evRow['e_date'] < $today;
          $avgStmt = $conn->prepare("SELECT AVG(score) AS avg_s, COUNT(*) AS cnt FROM event_rating WHERE e_id = ?");
          $avgStmt->bind_param("s", $rate_e_id);
          $avgStmt->execute();
          $avgRow = $avgStmt->get_result()->fetch_assoc();
          $avgStmt->close();
      ?>
        <h3 style="font-size: 20px; color: var(--primary);"><?= htmlspecialchars($evRow['e_name']) ?> <span style="font-size:13px; color:var(--text-muted);">(<?= $evRow['e_date'] ?>)</span></h3>
        <?php if (!$isEnded): ?>
          <p style="color: var(--primary); margin: 10px 0;">⚠ 這場活動還沒結束，評分在活動結束後才正式開放，下面是活動評分的預覽，仍可以先看、也可以先留評分。</p>
        <?php endif; ?>
        <p style="color: #b7c9da; margin: 10px 0;">活動平均評分：<strong style="color: var(--primary);"><?= $avgRow['cnt'] > 0 ? number_format($avgRow['avg_s'], 1) . ' / 5（' . $avgRow['cnt'] . ' 人評過）' : '尚無評分' ?></strong></p>

        <div class="filter-panel">
          <h3 style="font-size: 16px; color: var(--primary); margin-bottom: 12px;">活動評分</h3>
          <?php if (!$isLogin): ?><p style="color: var(--text-muted);">請先登入再評分。</p>
          <?php else: ?>
          <form method="post" class="filter-row"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
            <input type="hidden" name="e_id" value="<?= htmlspecialchars($rate_e_id) ?>">
            <div class="filter-item"><label>分數（1-5）</label>
              <select name="score"><option value="5">5 ★★★★★</option><option value="4">4 ★★★★</option><option value="3">3 ★★★</option><option value="2">2 ★★</option><option value="1">1 ★</option></select>
            </div>
            <div class="filter-item" style="flex:1; min-width:260px;"><label>心得 / 建議</label><input type="text" name="comment" placeholder="例: 活動安排很順，遊戲很好玩"></div>
            <button type="submit" name="add_event_rating" class="btn-primary">送出活動評分</button>
          </form>
          <?php endif; ?>
          <?php
          $listStmt = $conn->prepare("SELECT * FROM event_rating WHERE e_id = ? ORDER BY created_at DESC");
          $listStmt->bind_param("s", $rate_e_id);
          $listStmt->execute();
          $listRes = $listStmt->get_result();
          ?>
          <ul class="item-list" style="margin-top: 14px;">
            <?php if ($listRes->num_rows === 0): ?><li style="color: var(--text-muted); justify-content: center;">尚無活動評分</li>
            <?php else: while ($rr = $listRes->fetch_assoc()): ?>
              <li><span><strong><?= htmlspecialchars($rr['user_id']) ?></strong>：<?= htmlspecialchars($rr['comment'] ?? '') ?></span><span style="color: var(--primary);"><?= intval($rr['score']) ?> / 5</span><?php if ($isLogin && $rr['user_id'] === $myId): ?><form method="post" style="display:inline;" onsubmit="return confirm('確定刪除你的評分嗎？');"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>"><input type="hidden" name="r_id" value="<?= intval($rr['r_id']) ?>"><button type="submit" name="delete_event_rating" class="btn-danger" style="padding:4px 10px;">刪除我的評分</button></form><?php endif; ?></li>
            <?php endwhile; endif; ?>
          </ul>
          <?php $listStmt->close(); ?>
        </div>

        <div class="filter-panel">
          <h3 style="font-size: 16px; color: var(--primary); margin-bottom: 12px;">遊戲評分</h3>
          <?php
          $gStmt2 = $conn->prepare("SELECT g.*, eg.v_id, (SELECT v.v_name FROM game_variant v WHERE v.v_id = eg.v_id) AS variant_name FROM game g, event_game eg WHERE g.g_id = eg.g_id AND eg.e_id = ? ORDER BY eg.play_order ASC"); 

          $gStmt2->bind_param("s", $rate_e_id);
          $gStmt2->execute();
          $gRes2 = $gStmt2->get_result();
          $ratedGames = [];
          while ($gg = $gRes2->fetch_assoc()) $ratedGames[] = $gg;
          $gStmt2->close();
          if (count($ratedGames) === 0):
          ?>
            <p style="color: var(--text-muted);">這場活動還沒有安排遊戲。</p>
          <?php else: foreach ($ratedGames as $gg):
              $gaStmt = $conn->prepare("SELECT AVG(score) AS avg_s, COUNT(*) AS cnt FROM game_rating WHERE g_id = ? AND e_id = ?");
              $gaStmt->bind_param("ss", $gg['g_id'], $rate_e_id);
              $gaStmt->execute();
              $gaRow = $gaStmt->get_result()->fetch_assoc();
              $gaStmt->close();
          ?>
            <div class="sub-section">
              <div class="sub-title"><span><?= htmlspecialchars($gg['g_name']) ?>（<?= !empty($gg['variant_name']) ? '變體：' . htmlspecialchars($gg['variant_name']) : '原版' ?>）</span><span style="font-size: 12px; color: var(--text-muted);">平均：<?= $gaRow['cnt'] > 0 ? number_format($gaRow['avg_s'], 1) . ' / 5（' . $gaRow['cnt'] . ' 人）' : '尚無評分' ?></span></div>
              <?php if ($isLogin): ?>
              <form method="post" class="filter-row"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                <input type="hidden" name="g_id" value="<?= htmlspecialchars($gg['g_id']) ?>">
                <input type="hidden" name="e_id" value="<?= htmlspecialchars($rate_e_id) ?>">
                <div class="filter-item"><label>分數（1-5）</label>
                  <select name="score"><option value="5">5 ★★★★★</option><option value="4">4 ★★★★</option><option value="3">3 ★★★</option><option value="2">2 ★★</option><option value="1">1 ★</option></select>
                </div>
                <div class="filter-item" style="flex:1; min-width:260px;"><label>心得 / 建議</label><input type="text" name="comment" placeholder="例: 這個遊戲很適合破冰"></div>
                <button type="submit" name="add_game_rating" class="btn-primary">送出遊戲評分</button>
              </form>
              <?php else: ?><p style="color: var(--text-muted);">請先登入再評分。</p><?php endif; ?>
            </div>
          <?php endforeach; endif; ?>
        </div>
      <?php endif; endif; ?>
    </main>
  