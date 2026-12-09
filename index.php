<?php
header('Location: login.php');
exit;
require_once 'config.php';

// 查詢遊戲、是否需要道具、摺疊用詳細道具與變體
$gamesSql = "
    SELECT g.*,
           CASE WHEN EXISTS (SELECT 1 FROM game_props gp WHERE gp.game_id = g.game_id) THEN 1 ELSE 0 END AS has_props,
           (SELECT ROUND(AVG(r.score), 1) FROM ratings r WHERE r.game_id = g.game_id) AS avg_game_score
    FROM games g
    ORDER BY g.game_code ASC, g.game_id ASC
";
$gamesRes = $conn->query($gamesSql);
$games = $gamesRes ? $gamesRes->fetch_all(MYSQLI_ASSOC) : [];

$propsByGame = [];
$gpRes = $conn->query("
    SELECT gp.game_id, p.prop_name, gp.quantity, gp.prop_note
    FROM game_props gp
    JOIN props p ON gp.prop_id = p.prop_id
");
while ($row = $gpRes->fetch_assoc()) {
    $propsByGame[$row['game_id']][] = $row;
}

$variantsByGame = [];
$gvRes = $conn->query("SELECT * FROM game_variants ORDER BY variant_id ASC");
while ($row = $gvRes->fetch_assoc()) {
    $variantsByGame[$row['game_id']][] = $row;
}

// 活動與人員總覽（公開活動直接顯示；私人活動需輸入密鑰）
$unlockedKey = clean_str($_GET['access_key'] ?? $_POST['access_key'] ?? '');
$eventsRes = $conn->query("
    SELECT e.*, u.display_name AS organizer_name,
           (SELECT COUNT(*) FROM event_participants ep WHERE ep.event_id = e.event_id) AS participant_count
    FROM events e
    JOIN users u ON e.organizer_id = u.user_id
    ORDER BY e.e_date DESC, e.event_id DESC
");
$events = $eventsRes ? $eventsRes->fetch_all(MYSQLI_ASSOC) : [];
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
<meta charset="UTF-8">
<title>團康遊戲推薦暨活動管理系統</title>
<style>
  body { font-family: "Microsoft JhengHei", sans-serif; background: #f4f6f9; color: #1f2937; margin: 0; padding: 24px; }
  .container { max-width: 1080px; margin: 0 auto; }
  .hero { background: #fff; padding: 24px 28px; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,.06); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; }
  .btn { display: inline-block; padding: 10px 18px; border-radius: 8px; text-decoration: none; font-weight: bold; border: none; cursor: pointer; }
  .btn-primary { background: #2563eb; color: #fff; }
  .btn-success { background: #059669; color: #fff; }
  .btn-outline { background: #fff; color: #2563eb; border: 1px solid #2563eb; }
  .section { background: #fff; padding: 22px 26px; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,.06); margin-top: 22px; }
  .badge { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 12px; font-weight: bold; background: #e0f2fe; color: #0369a1; margin-right: 6px; }
  .badge-warn { background: #fef3c7; color: #92400e; }
  details { border: 1px solid #e5e7eb; border-radius: 8px; padding: 10px 14px; margin-top: 10px; background: #fafafa; }
  summary { cursor: pointer; font-weight: bold; }
  .event-card { border: 1px solid #e5e7eb; border-radius: 8px; padding: 14px 16px; margin-top: 12px; }
</style>
</head>
<body>
<div class="container">
  <div class="hero">
    <div>
      <h1 style="margin:0 0 6px;">團康遊戲推薦暨活動管理系統</h1>
      <p style="margin:0;color:#6b7280;">請先選擇登入或註冊（可選主辦單位或參加者身分，需完成 Gmail 信箱驗證）</p>
    </div>
    <div>
      <?php if (!empty($_SESSION['user'])): ?>
        <span style="margin-right:10px;">已登入：<strong><?= e($_SESSION['user']['display_name']) ?></strong></span>
        <a class="btn btn-primary" href="dashboard.php">進入系統工作台</a>
        <a class="btn btn-outline" href="logout.php">登出</a>
      <?php else: ?>
        <a class="btn btn-primary" href="login.php">前往登入</a>
        <a class="btn btn-success" href="register.php">前往註冊</a>
      <?php endif; ?>
    </div>
  </div>

  <!-- 遊戲圖鑑與變體（摺疊顯示詳細道具、規則與變體「有無道具」標籤） -->
  <div class="section">
    <h2>遊戲圖鑑與變體</h2>
    <?php if (empty($games)): ?>
      <p>目前尚無遊戲資料，登入主辦單位後即可新增遊戲。</p>
    <?php else: ?>
      <?php foreach ($games as $g): ?>
        <?php $gid = (int)$g['game_id']; ?>
        <div class="event-card">
          <div>
            <strong><?= e($g['g_name']) ?>（<?= e($g['game_code']) ?>）</strong>
            <span class="badge"><?= e($g['category']) ?></span>
            <span class="badge"><?= (int)$g['p_min'] ?>~<?= (int)$g['p_max'] ?>人</span>
            <span class="badge"><?= (int)$g['duration_mins'] ?>分鐘</span>
            <span class="badge"><?= e($g['location_type']) ?></span>
            <span class="badge badge-warn">道具：<?= $g['has_props'] ? '有道具' : '無道具' ?></span>
            <?php if ($g['avg_game_score'] !== null): ?>
              <span class="badge">平均評分 <?= e($g['avg_game_score']) ?> / 5</span>
            <?php endif; ?>
          </div>

          <details>
            <summary>展開查看詳細道具、遊戲規則與遊戲變體</summary>
            <p><strong>詳細道具：</strong>
              <?php if (empty($propsByGame[$gid])): ?>
                無需道具
              <?php else: ?>
                <?php
                $pItems = array_map(fn($p) => e($p['prop_name']) . ' x' . (int)$p['quantity'] . ($p['prop_note'] ? '（' . e($p['prop_note']) . '）' : ''), $propsByGame[$gid]);
                echo implode('、', $pItems);
                ?>
              <?php endif; ?>
            </p>
            <p><strong>遊戲規則：</strong><?= nl2br(e($g['rules'])) ?></p>
            <?php if (!empty($g['precautions'])): ?>
              <p><strong>注意事項：</strong><?= nl2br(e($g['precautions'])) ?></p>
            <?php endif; ?>

            <details>
              <summary>遊戲變體（共 <?= count($variantsByGame[$gid] ?? []) ?> 種）</summary>
              <?php if (empty($variantsByGame[$gid])): ?>
                <p style="margin:8px 0 0;color:#6b7280;">目前尚無衍生變體。</p>
              <?php else: ?>
                <?php foreach ($variantsByGame[$gid] as $v): ?>
                  <div style="margin-top:8px;padding-top:8px;border-top:1px dashed #d1d5db;">
                    <strong><?= $v['variant_code'] ? '【' . e($v['variant_code']) . '】' : '' ?><?= e($v['v_name']) ?></strong>
                    <span class="badge badge-warn">變體道具：<?= $v['has_props'] ? '有道具' : '無道具' ?></span>
                    <?php if (!empty($v['prop_summary'])): ?>
                      <span>（<?= e($v['prop_summary']) ?>）</span>
                    <?php endif; ?>
                    <?php if (!empty($v['v_rules'])): ?>
                      <p style="margin:4px 0 0;"><?= nl2br(e($v['v_rules'])) ?></p>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </details>
          </details>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- 活動與人員總覽（公開直接顯示；私人輸入密鑰顯示） -->
  <div class="section">
    <h2>活動與人員總覽</h2>
    <form method="get" style="margin-bottom:14px;">
      <label>私人活動密鑰解鎖：</label>
      <input type="text" name="access_key" value="<?= e($unlockedKey) ?>" placeholder="輸入私人活動密鑰" style="padding:6px 10px;border:1px solid #cbd5e1;border-radius:6px;">
      <button type="submit" class="btn btn-outline" style="padding:6px 14px;">驗證密鑰</button>
    </form>

    <?php foreach ($events as $ev): ?>
      <?php
      $eid = (int)$ev['event_id'];
      $isPrivate = ($ev['visibility'] === 'private');
      $canViewPrivate = !$isPrivate || ($unlockedKey !== '' && hash_equals((string)$ev['access_key'], $unlockedKey));
      ?>
      <div class="event-card">
        <strong><?= e($ev['e_name']) ?></strong>
        <span class="badge"><?= $isPrivate ? '私人活動' : '公開活動' ?></span>
        <span>日期：<?= e($ev['e_date']) ?>｜預計人數：<?= (int)$ev['e_p_num'] ?> 人｜主辦：<?= e($ev['organizer_name']) ?>｜目前參與人數：<?= (int)$ev['participant_count'] ?> 人</span>

        <?php if (!$canViewPrivate): ?>
          <p style="color:#b45309;margin:8px 0 0;">此為私人活動，請輸入正確的活動密鑰後查看詳細內容與參與名單。</p>
        <?php else: ?>
          <?php
          $pRes = $conn->query("
              SELECT u.display_name, u.username
              FROM event_participants ep
              JOIN users u ON ep.participant_id = u.user_id
              WHERE ep.event_id = $eid
          ");
          $pNames = [];
          while ($pr = $pRes->fetch_assoc()) {
              $pNames[] = e($pr['display_name']) . '（' . e($pr['username']) . '）';
          }
          ?>
          <p style="margin:8px 0 0;"><strong>參與人員：</strong><?= empty($pNames) ? '尚無報名人員' : implode('、', $pNames) ?></p>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>
</body>
</html>