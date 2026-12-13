    <main>
      <h2 class="section-title"><span></span> 活動管理</h2>
      <?php
      $organizer = ($myRole === "organizer") ? ensureOrganizer($conn, $myId, $myRole) : null;
      $myOid = $organizer ? $organizer['o_id'] : "";
      ?>
      <div class="organizer-banner">
        <div>
          <?php if ($organizer): ?>
          <span class="hero-tag" style="margin-bottom:6px;">我的活動</span>
          <h3 style="font-size: 22px; color: #edf4fc;">
             主辦人：<?= htmlspecialchars($organizer['o_name']) ?>
            <span style="font-size: 13px; color: var(--text-muted);">(編號：<?= htmlspecialchars($organizer['o_id']) ?>)</span>
          </h3>
          <p style="font-size: 13px; color: #b7c9da; margin-top: 6px;">管理活動、遊戲流程及參加名單。</p>
          <?php elseif ($myRole === "organizer"): ?>
          <span class="hero-tag" style="margin-bottom:6px;">主辦模式</span>
          <h3 style="font-size: 22px; color: #edf4fc;">主辦資料無法載入</h3>
          <p style="font-size: 13px; color: #b7c9da; margin-top: 6px;">請重新整理頁面；若仍無法載入，請聯絡系統管理員。</p>
          <?php else: ?>
          <span class="hero-tag" style="margin-bottom:6px;">活動總覽</span>
          <h3 style="font-size: 22px; color: #edf4fc;"> 公開活動一覽</h3>
          <p style="font-size: 13px; color: #b7c9da; margin-top: 6px;">這裡顯示公開活動與已安排的遊戲。建立、修改、刪除活動是主辦帳號登入後的功能；私人活動請登入後到「參加活動」頁用密鑰或主辦名字查詢。</p>
          <?php endif; ?>
        </div>
        <?php if ($myRole === "organizer"): ?>
        <form method="post" style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; background:rgba(15,23,42,0.6); padding:14px; border-radius:10px; border:1px solid var(--border);"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
          <div>
            <label style="display:block; font-size:12px; color:#b7c9da; margin-bottom:4px;">活動名稱</label>
            <input type="text" name="e_name" placeholder="例: 期末慶功宴" style="width:170px;" required>
          </div>
          <div>
            <label style="display:block; font-size:12px; color:#b7c9da; margin-bottom:4px;">日期</label>
            <input type="date" name="e_date" value="2026-12-30" required>
          </div>
          <div>
            <label style="display:block; font-size:12px; color:#b7c9da; margin-bottom:4px;">預計人數</label>
            <input type="number" name="e_p_num" value="15" min="1" style="width:80px;" required>
          </div>
          <div>
            <label style="display:block; font-size:12px; color:#b7c9da; margin-bottom:4px;">目標時長(分)</label>
            <input type="number" name="target_duration_mins" value="15" min="5" style="width:90px;">
          </div>
          <div>
            <label style="display:block; font-size:12px; color:#b7c9da; margin-bottom:4px;">場地</label>
            <select name="location_type"><option>室內</option><option>室外</option><option>室內/室外</option><option>室外/大禮堂</option></select>
          </div>
          <label style="font-size: 13px; color: #b7c9da;"><input type="checkbox" name="is_public" value="1" checked> 公開活動</label>
          <div>
            <p style="font-size:12px; color:#b7c9da; max-width:220px;">私人活動會自動產生 6 碼英文字母密鑰，建立後顯示於活動卡片。</p>
          </div>
          <button type="submit" name="add_event" class="btn-primary">＋ 建立新活動</button>
        </form>
        <?php else: ?>
        <p style="font-size: 13px; color: var(--text-muted); max-width: 420px;">建立、修改、刪除活動是主辦帳號的功能。請用主辦帳號登入（範例：user01 / 1234）。</p>
        <?php endif; ?>
      </div>

      <div class="two-col-grid">
        <?php
        $evShown = 0;
        if ($myRole === "organizer") {
            $evStmt = $conn->prepare("SELECT * FROM event WHERE o_id = ? ORDER BY e_id ASC");
            $evStmt->bind_param("s", $myOid); $evStmt->execute(); $evQuery = $evStmt->get_result();
        } else {
            $evQuery = $conn->query("SELECT * FROM event WHERE is_public = 1 ORDER BY e_id ASC");
        }
        while ($ev = $evQuery->fetch_assoc()):
            $evShown++;
            $eid = $ev['e_id'];
            $isOwner = ($myRole === "organizer" && $ev['o_id'] === $myOid);
            $gStmt = $conn->prepare("SELECT g.*, eg.v_id, eg.play_order, (SELECT v.v_name FROM game_variant v WHERE v.v_id = eg.v_id) AS variant_name FROM game g, event_game eg WHERE g.g_id = eg.g_id AND eg.e_id = ? ORDER BY eg.play_order ASC, g.g_id ASC"); 

            $gStmt->bind_param("s", $eid);
            $gStmt->execute();
            $gList = $gStmt->get_result();
            $gamesInEvent = [];
            $gameNamesById = [];
            $totalTime = 0;
            while ($gm0 = $gList->fetch_assoc()) {
                $gamesInEvent[] = $gm0;
                $gameNamesById[$gm0['g_id']] = $gm0['g_name'];
                $totalTime += intval($gm0['time']);
            }
            $pStmt = $conn->prepare("SELECT * FROM participant WHERE e_id = ? ORDER BY p_id ASC");
            $pStmt->bind_param("s", $eid);
            $pStmt->execute();
            $pRes = $pStmt->get_result();
            $parts = [];
            while ($pp = $pRes->fetch_assoc()) $parts[] = $pp;
            

            $propStmt = $conn->prepare("SELECT ep.id AS event_prop_id, ep.prop_name, ep.quantity, ep.note, ep.g_id FROM event_prop ep WHERE ep.e_id = ? ORDER BY ep.g_id ASC, ep.id ASC"); 

            $propStmt->bind_param("s", $eid);
            $propStmt->execute();
            $propRes = $propStmt->get_result();
            $eventProps = [];
            while ($pr0 = $propRes->fetch_assoc()) $eventProps[] = $pr0;
        ?>
          <div class="box-card">
            <div class="box-header">
              <div>
                <h3 style="color: var(--primary); font-size: 20px;"><?= htmlspecialchars($ev['e_name']) ?></h3>
                <span style="font-size: 12.5px; color: var(--text-muted);">
                  日期：<?= $ev['e_date'] ?> ｜ 預計人數：<?= $ev['e_p_num'] ?> 人 ｜ 目標時長：<?= intval($ev['target_duration_mins'] ?? 15) ?> 分 ｜ 場地：<?= htmlspecialchars($ev['location_type'] ?? '室內') ?>
                  ｜ <?= intval($ev['is_public']) === 1 ? ' 公開活動' : ' 私人活動' ?>
                  <?php if (intval($ev['is_public']) === 0 && $isOwner): ?> ｜ 密鑰：<?= htmlspecialchars($ev['secret_key'] ?? '') ?><?php endif; ?>
                </span>
              </div>
              <?php if ($isOwner): ?><a href="?page=games&target_event=<?= urlencode($eid) ?>" class="btn-primary" style="padding:7px 14px; font-size:13px;">＋ 去挑遊戲</a><?php endif; ?>
            </div>

            <?php if ($isOwner): ?>
            <details>
              <summary> 修改這場活動</summary>
              <form method="post" style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; margin-top:12px;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                <div><label style="display:block; font-size:12px; color:#b7c9da; margin-bottom:4px;">活動名稱</label><input type="text" name="e_name" value="<?= htmlspecialchars($ev['e_name']) ?>" required></div>
                <div><label style="display:block; font-size:12px; color:#b7c9da; margin-bottom:4px;">日期</label><input type="date" name="e_date" value="<?= $ev['e_date'] ?>" required></div>
                <div><label style="display:block; font-size:12px; color:#b7c9da; margin-bottom:4px;">預計人數</label><input type="number" name="e_p_num" value="<?= $ev['e_p_num'] ?>" min="1" style="width:80px;" required></div>
                <div><label style="display:block; font-size:12px; color:#b7c9da; margin-bottom:4px;">目標時長(分)</label><input type="number" name="target_duration_mins" value="<?= intval($ev['target_duration_mins'] ?? 15) ?>" min="5" style="width:90px;"></div>
                <div><label style="display:block; font-size:12px; color:#b7c9da; margin-bottom:4px;">場地</label><select name="location_type"><?php foreach (['室內','室外','室內/室外','室外/大禮堂'] as $loc): ?><option <?= ($ev['location_type'] ?? '室內') === $loc ? 'selected' : '' ?>><?= $loc ?></option><?php endforeach; ?></select></div>
                <label style="font-size: 13px; color: #b7c9da;"><input type="checkbox" name="is_public" value="1" <?= intval($ev['is_public']) === 1 ? 'checked' : '' ?>> 公開活動</label>
                <p style="font-size:12px; color:#b7c9da; max-width:260px;">私人活動密鑰由系統自動管理；切換公開狀態時會自動產生或停用。</p>
                <button type="submit" name="edit_event" class="btn-primary" style="padding: 8px 14px;">儲存修改</button>
              </form>
              <form method="post" style="margin-top:10px;" onsubmit="return confirm('確定要刪除這場活動嗎？底下的參與人、選的遊戲、評分都會一起刪掉。');"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                <button type="submit" name="delete_event" class="btn-danger">刪除這場活動</button>
              </form>
            </details>
            <?php endif; ?>

            <div class="sub-section" style="margin-top: 16px;">
              <div class="schedule-heading"><h3>已安排遊戲清單</h3><span>總計：<strong><?= count($gamesInEvent) ?></strong> 款</span></div>
              <?php if ($isOwner && count($gamesInEvent) > 0): ?>
              <form method="post" class="schedule-reorder-form" data-list-id="event-games-<?= htmlspecialchars($eid) ?>">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                <div class="schedule-order-inputs"></div>
                <span>拖曳遊戲卡片調整順序</span>
                <button type="submit" name="reorder_event_games" class="btn-primary">儲存遊戲順序</button>
                <span class="schedule-order-status" aria-live="polite"></span>
              </form>
              <?php endif; ?>
              <ul class="schedule-list" id="event-games-<?= htmlspecialchars($eid) ?>">
                <?php foreach ($gamesInEvent as $gameIndex => $gm): ?>
                  <li class="schedule-card" <?php if ($isOwner): ?>data-game-id="<?= htmlspecialchars($gm['g_id']) ?>"<?php endif; ?>>
                    <div class="schedule-main">
                      <?php if ($isOwner): ?><span class="schedule-drag-handle" title="拖曳調整順序" aria-label="拖曳 <?= htmlspecialchars($gm['g_name']) ?> 調整順序">⠿</span><?php endif; ?>
                      <span class="schedule-order">#<?= $gameIndex + 1 ?></span>
                      <div class="schedule-info">
                        <h4><?= htmlspecialchars($gm['g_name']) ?><?= !empty($gm['variant_name']) ? '（' . htmlspecialchars($gm['variant_name']) . '）' : '' ?></h4>
                        <div class="schedule-meta"><span><?= htmlspecialchars($gm['category']) ?></span><span><?= intval($gm['p_min']) ?>–<?= intval($gm['p_max']) ?> 人</span><span><?= intval($gm['time']) ?> 分鐘</span></div>
                      </div>
                    </div>
                    <?php if ($isOwner): ?>
                    <details class="schedule-editor">
                      <summary aria-label="編輯 <?= htmlspecialchars($gm['g_name']) ?>" title="編輯遊戲安排"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 3 5 5M4 20l4-1 13-13a2 2 0 0 0-3-3L5 16l-1 4Z"/></svg></summary>
                      <div class="schedule-edit-panel">
                        <h5>編輯遊戲安排</h5>
                    <div class="schedule-edit-fields">
                      <form method="post" style="display:flex; gap:8px; flex-wrap:wrap; align-items:flex-end; margin-top:10px;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                        <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                        <input type="hidden" name="g_id" value="<?= htmlspecialchars($gm['g_id']) ?>">
                        <div><label style="display:block;font-size:12px;color:#b7c9da;">玩哪一版？原版還是變體</label>
                        <select name="assign_v_id"><option value="" <?= empty($gm['v_id']) ? 'selected' : '' ?>>原版：<?= htmlspecialchars($gm['g_name']) ?></option>
                        <?php $vs = $conn->prepare("SELECT v_id, v_name, has_prop FROM game_variant WHERE g_id = ? ORDER BY v_id ASC"); $vs->bind_param("s", $gm['g_id']); $vs->execute(); $vr = $vs->get_result(); while ($vv = $vr->fetch_assoc()): ?><option value="<?= htmlspecialchars($vv['v_id']) ?>" <?= ($gm['v_id'] ?? '') === $vv['v_id'] ? 'selected' : '' ?>>變體：<?= htmlspecialchars($vv['v_name']) ?>（<?= intval($vv['has_prop']) === 1 ? '需要道具' : '不需道具' ?>）</option><?php endwhile; $vs->close(); ?>
                        </select></div>
                        <button type="submit" name="update_event_game" class="btn-primary" style="padding: 8px 14px;">儲存安排</button>
                      </form>
                    </div>
                    <details>
                      <summary>新增其他玩法</summary>
                      <form method="post" style="display:flex; gap:8px; flex-wrap:wrap; margin-top:10px;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                        <input type="hidden" name="base_g_id" value="<?= htmlspecialchars($gm['g_id']) ?>">
                        
                        <input type="text" name="v_name" placeholder="變體名稱" style="flex:1; min-width:160px;" required>
                        <input type="text" name="v_rules" placeholder="改寫規則" style="flex:1; min-width:200px;" required>
                        <label style="font-size: 13px; color: #b7c9da;"><input type="checkbox" name="has_prop" value="1"> 需要道具</label>
                        <button type="submit" name="add_variant" class="btn-primary" style="padding: 8px 14px; background: var(--purple);">儲存變體</button>
                      </form>
                    </details>
                      <form method="post" style="display:inline;" onsubmit="return confirm('確定把這個遊戲從活動移除嗎？自動帶入的道具也會清掉。');"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                        <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                        <input type="hidden" name="g_id" value="<?= htmlspecialchars($gm['g_id']) ?>">
                        <button type="submit" name="remove_game_from_event" class="btn-danger" style="padding: 4px 10px;">移除</button>
                      </form>
                      </div>
                    </details>
                    <?php endif; ?>
                  </li>
                <?php endforeach; ?>
                <?php if (!$gamesInEvent): ?><li class="schedule-empty">尚未安排遊戲，可點擊「去挑遊戲」開始安排。</li><?php endif; ?>
              </ul>
              <div style="text-align: right; font-size: 12.5px; color: var(--text-muted);"> 預估遊戲總時長：<strong style="color: var(--primary);"><?= $totalTime ?> 分鐘</strong></div>
            </div>

            <div class="sub-section">
              <div class="sub-title"><span> 這場活動需要的道具</span><span style="font-size: 12px; color: var(--text-muted);">共 <?= count($eventProps) ?> 項</span></div>
              <ul class="item-list">
                <?php if (count($eventProps) > 0): ?>
                  <?php foreach ($eventProps as $ep): ?>
                    <li>
                      <span><strong><?= htmlspecialchars($ep['prop_name']) ?></strong> <span style="color: var(--text-muted);">(用在 <?= htmlspecialchars($gameNamesById[$ep['g_id']] ?? '未指定遊戲') ?>，數量 <?= intval($ep['quantity']) ?><?= $ep['note'] !== '' ? '，備註：' . htmlspecialchars($ep['note']) : '' ?>)</span></span>
                      <?php if ($isOwner): ?>
                      <span style="display:flex; gap:6px; flex-wrap:wrap;">
                        <form method="post" style="display:flex; gap:6px; align-items:center;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                          <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                          <input type="hidden" name="event_prop_id" value="<?= intval($ep['event_prop_id']) ?>">
                          <label style="font-size:12px;color:#b7c9da;">數量</label>
                          <input type="number" name="quantity" value="<?= intval($ep['quantity']) ?>" min="1" style="width:64px; padding:6px 8px;">
                          <input type="text" name="note" value="<?= htmlspecialchars($ep['note']) ?>" placeholder="備註" style="width:120px; padding:6px 8px;">
                          <button type="submit" name="update_event_prop" class="btn-primary" style="padding: 6px 10px;">儲存</button>
                        </form>
                        <form method="post" onsubmit="return confirm('確定刪除這個活動道具嗎？');"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                          <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                          <input type="hidden" name="event_prop_id" value="<?= intval($ep['event_prop_id']) ?>">
                          <button type="submit" name="delete_event_prop" class="btn-danger" style="padding: 6px 10px;">刪除道具</button>
                        </form>
                      </span>
                      <?php endif; ?>
                    </li>
                  <?php endforeach; ?>
                <?php else: ?>
                  <li style="color: var(--text-muted); justify-content: center;">這場活動的遊戲都不需要道具</li>
                <?php endif; ?>
              </ul>
              <?php if ($isOwner && count($gamesInEvent) > 0): ?>
              <form method="post" style="display:flex; gap:8px; flex-wrap:wrap; margin-top:10px;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                <input type="hidden" name="e_id" value="<?= htmlspecialchars($eid) ?>">
                <input type="text" name="prop_name" placeholder="道具名稱" style="flex:1; min-width:160px;" required>
                <select name="bind_g_id">
                  <?php foreach ($gamesInEvent as $gm): ?>
                    <option value="<?= htmlspecialchars($gm['g_id']) ?>"><?= htmlspecialchars($gm['g_name'] . (!empty($gm['variant_name']) ? '（' . $gm['variant_name'] . '）' : '')) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" name="add_prop_event" class="btn-primary" style="padding: 8px 14px;">＋ 新增道具</button>
              </form>
              <?php endif; ?>
            </div>

            <div class="sub-section">
              <div class="sub-title">
                <span> <?= htmlspecialchars($ev['e_name']) ?> 的參與人</span>
                <span style="font-size: 12px; color: var(--text-muted);">已登記 <?= count($parts) ?> 人</span>
              </div>
              <ul class="item-list">
                <?php if (!$isOwner): ?>
                  <li style="color: var(--text-muted); justify-content: center;">報名名單只有該活動主辦看得到</li>
                <?php elseif (count($parts) > 0): ?>
                  <?php foreach ($parts as $p): ?>
                    <li>
                      <span>‍♂ <strong><?= htmlspecialchars($p['p_name']) ?></strong></span>
                    </li>
                  <?php endforeach; ?>
                <?php else: ?>
                  <li style="color: var(--text-muted); justify-content: center;">目前尚無登記參與人</li>
                <?php endif; ?>
              </ul>
              <p style="font-size: 12.5px; color: var(--text-muted);">參與人請到「參加活動」頁自己報名。</p>
            </div>

            <?php if ($isLogin && $myRole === 'participant'): ?>
            <div style="text-align: right; margin-top: 12px;">
              <a href="?page=ratings&e_id=<?= urlencode($eid) ?>" class="btn-primary">⭐ 前往活動評分</a>
            </div>
            <?php endif; ?>
          </div>
        <?php
            $gStmt->close();
            $pStmt->close();
            $propStmt->close();
        endwhile;
        ?>
      </div>
      <?php if ($evShown === 0): ?>
        <p style="color: var(--text-muted); margin-top: 16px;"><?= $myRole === "organizer" ? "你還沒有建立活動，用上方表單建立第一場吧。" : "目前沒有公開活動。" ?></p>
      <?php endif; ?>
    </main>

  