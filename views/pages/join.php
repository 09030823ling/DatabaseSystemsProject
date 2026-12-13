    <main>
      <h2 class="section-title"><span></span> 參加活動</h2>
      <?php if (!$isLogin): ?>
        <p style="color: var(--text-muted);">請先登入再報名參加活動。</p>
      <?php endif; ?>

      <h3 style="font-size: 18px; color: var(--primary); margin-bottom: 14px;"> 公開活動</h3>
      <?php
      $pubRes = $conn->query("SELECT e.*, o.o_name FROM event e, organizer o WHERE e.o_id = o.o_id AND e.is_public = 1 ORDER BY e.e_date ASC");
      $pubs = [];
      while ($r = $pubRes->fetch_assoc()) $pubs[] = $r;
      ?>
      <?php if (count($pubs) === 0): ?>
        <p style="color: var(--text-muted); margin-bottom: 24px;">目前沒有公開活動。</p>
      <?php else: ?>
      <table class="data-table join-events-table" style="margin-bottom: 28px;">
        <thead><tr><th>活動</th><th>日期</th><th>預計人數</th><th>主辦</th><th>操作</th></tr></thead>
        <tbody>
          <?php foreach ($pubs as $ev): ?>
          <tr>
            <td data-label="活動"><strong><?= htmlspecialchars($ev['e_name']) ?></strong></td>
            <td data-label="日期"><?= $ev['e_date'] ?></td>
            <td data-label="預計人數"><?= $ev['e_p_num'] ?> 人</td>
            <td data-label="主辦"><?= htmlspecialchars($ev['o_name']) ?></td>
            <td data-label="操作">
              <?php if ($isLogin && $myRole === 'participant'): ?>
              <form method="post"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>"><input type="hidden" name="join_e_id" value="<?= htmlspecialchars($ev['e_id']) ?>"><button type="submit" name="join_event" class="btn-primary" style="padding: 7px 14px;">點選參加</button></form>
              <?php else: ?>請先登入<?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>

      <h3 style="font-size: 18px; color: var(--primary); margin-bottom: 14px;"> 私人活動（輸入密鑰 或 輸入主辦名字）</h3>
      <div class="filter-panel">
        <form method="get" action="index.php" class="filter-row">
          <input type="hidden" name="page" value="join">
          <div class="filter-item"><label>密鑰</label><input type="text" name="secret_key" placeholder="6 碼英文字母" maxlength="6" pattern="[A-Za-z]{6}" autocomplete="off" value="<?= htmlspecialchars(strtoupper($_GET['secret_key'] ?? '')) ?>"></div>
          <div class="filter-item"><label>主辦名字</label><input type="text" name="organizer_name" placeholder="例: 組長01" value="<?= htmlspecialchars($_GET['organizer_name'] ?? '') ?>"></div>
          <button type="submit" class="btn-primary">查詢私人活動</button>
        </form>
      </div>
      <?php
      $privs = [];
      $sk = strtoupper(trim($_GET['secret_key'] ?? ''));
      $oname = trim($_GET['organizer_name'] ?? '');
      if ($sk !== '') {
          $s = $conn->prepare("SELECT e.*, o.o_name FROM event e, organizer o WHERE e.o_id = o.o_id AND e.is_public = 0 AND e.secret_key = ? ORDER BY e.e_date ASC");
          $s->bind_param("s", $sk);
          $s->execute();
          $rr = $s->get_result();
          while ($r = $rr->fetch_assoc()) $privs[] = $r;
          $s->close();
      } elseif ($oname !== '') {
          $like = "%" . $oname . "%";
          $s = $conn->prepare("SELECT e.*, o.o_name FROM event e, organizer o WHERE e.o_id = o.o_id AND e.is_public = 0 AND o.o_name LIKE ? ORDER BY e.e_date ASC");
          $s->bind_param("s", $like);
          $s->execute();
          $rr = $s->get_result();
          while ($r = $rr->fetch_assoc()) $privs[] = $r;
          $s->close();
      }
      if ($sk !== '' || $oname !== ''):
      ?>
        <?php if (count($privs) === 0): ?>
          <p style="color: var(--text-muted); margin-bottom: 24px;">沒有找到符合的私人活動，請檢查密鑰或主辦名字。</p>
        <?php else: ?>
        <table class="data-table join-events-table" style="margin-bottom: 28px;">
          <thead><tr><th>活動</th><th>日期</th><th>預計人數</th><th>主辦</th><th>操作</th></tr></thead>
          <tbody>
            <?php foreach ($privs as $ev): ?>
            <tr>
              <td data-label="活動"><strong><?= htmlspecialchars($ev['e_name']) ?></strong></td>
              <td data-label="日期"><?= $ev['e_date'] ?></td>
              <td data-label="預計人數"><?= $ev['e_p_num'] ?> 人</td>
              <td data-label="主辦"><?= htmlspecialchars($ev['o_name']) ?></td>
              <td data-label="操作">
                <?php if ($isLogin && $myRole === 'participant'): ?>
                <form method="post"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>"><input type="hidden" name="join_e_id" value="<?= htmlspecialchars($ev['e_id']) ?>"><button type="submit" name="join_event" class="btn-primary" style="padding: 7px 14px;">點選參加</button></form>
                <?php else: ?>請先登入<?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($isLogin): ?>
      <h3 style="font-size: 18px; color: var(--primary); margin-bottom: 14px;"> 我的活動紀錄</h3>
      <?php
      $today = date("Y-m-d");
      $myRes = $conn->prepare("SELECT e.* FROM event e, participant p WHERE e.e_id = p.e_id AND p.user_id = ? ORDER BY e.e_date ASC");
      $myRes->bind_param("s", $myId);
      $myRes->execute();
      $myActs = $myRes->get_result();
      $future = [];
      $past = [];
      while ($a = $myActs->fetch_assoc()) {
          if ($a['e_date'] >= $today) $future[] = $a; else $past[] = $a;
      }
      $myRes->close();
      ?>
      <div class="sub-section">
        <div class="sub-title"><span>🔜 未來要參加的活動</span></div>
        <ul class="item-list">
          <?php if (count($future) === 0): ?><li style="color: var(--text-muted); justify-content: center;">目前沒有未來要參加的活動</li>
          <?php else: foreach ($future as $a): ?>
            <li><span><strong><?= htmlspecialchars($a['e_name']) ?></strong>（<?= $a['e_date'] ?>）</span><span style="color: var(--text-muted);">預計 <?= $a['e_p_num'] ?> 人</span><form method="post" style="display:inline;" onsubmit="return confirm('確定取消報名這場活動嗎？');"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>"><input type="hidden" name="e_id" value="<?= htmlspecialchars($a['e_id']) ?>"><button type="submit" name="leave_event" class="btn-danger" style="padding:4px 10px;">取消報名</button></form></li>
          <?php endforeach; endif; ?>
        </ul>
      </div>
      <div class="sub-section">
        <div class="sub-title"><span>✅ 已經參與過、結束的活動</span></div>
        <ul class="item-list">
          <?php if (count($past) === 0): ?><li style="color: var(--text-muted); justify-content: center;">目前沒有已結束的活動</li>
          <?php else: foreach ($past as $a): ?>
            <li><span><strong><?= htmlspecialchars($a['e_name']) ?></strong>（<?= $a['e_date'] ?>）</span><a href="?page=ratings&e_id=<?= urlencode($a['e_id']) ?>" class="btn-primary" style="padding: 6px 12px;">前往回饋評分</a></li>
          <?php endforeach; endif; ?>
        </ul>
      </div>
      <?php endif; ?>
    </main>

  