<?php
require_once 'config.php';
$user = require_login();
$uid = (int)$user['user_id'];
$role = $user['role'];

$flash = '';
$errFlash = '';

// ---------------- 主辦單位操作 ----------------
if ($role === 'organizer' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = clean_str($_POST['act'] ?? '');

    // 新增活動
    if ($act === 'create_event') {
        $eName = clean_str($_POST['e_name'] ?? '');
        $eDate = clean_str($_POST['e_date'] ?? '');
        $ePNum = max(1, (int)($_POST['e_p_num'] ?? 20));
        $eDur  = max(5, (int)($_POST['target_duration_mins'] ?? 15));
        $eLoc  = clean_str($_POST['location_type'] ?? '室內');
        $vis   = ($_POST['visibility'] ?? 'public') === 'private' ? 'private' : 'public';
        $akey  = ($vis === 'private') ? clean_str($_POST['access_key'] ?? '') : null;

        if ($eName !== '' && $eDate !== '') {
            $stmt = $conn->prepare("
                INSERT INTO events (organizer_id, e_name, e_date, e_p_num, target_duration_mins, location_type, visibility, access_key)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('issiisss', $uid, $eName, $eDate, $ePNum, $eDur, $eLoc, $vis, $akey);
            $stmt->execute();
            $stmt->close();
            $flash = '已新增活動「' . e($eName) . '」。';
        }
    }

    // 修改活動
    if ($act === 'update_event') {
        $eid   = (int)($_POST['event_id'] ?? 0);
        $eName = clean_str($_POST['e_name'] ?? '');
        $eDate = clean_str($_POST['e_date'] ?? '');
        $ePNum = max(1, (int)($_POST['e_p_num'] ?? 20));
        $vis   = ($_POST['visibility'] ?? 'public') === 'private' ? 'private' : 'public';
        $akey  = ($vis === 'private') ? clean_str($_POST['access_key'] ?? '') : null;

        $stmt = $conn->prepare("
            UPDATE events SET e_name = ?, e_date = ?, e_p_num = ?, visibility = ?, access_key = ?
            WHERE event_id = ? AND organizer_id = ?
        ");
        $stmt->bind_param('ssissii', $eName, $eDate, $ePNum, $vis, $akey, $eid, $uid);
        $stmt->execute();
        $stmt->close();
        $flash = '已更新活動資料。';
    }

    // 刪除活動
    if ($act === 'delete_event') {
        $eid = (int)($_POST['event_id'] ?? 0);
        $stmt = $conn->prepare("DELETE FROM events WHERE event_id = ? AND organizer_id = ?");
        $stmt->bind_param('ii', $eid, $uid);
        $stmt->execute();
        $stmt->close();
        $flash = '已刪除活動。';
    }

    // 在活動中加入遊戲（可選變體與排序）
    if ($act === 'add_event_game') {
        $eid   = (int)($_POST['event_id'] ?? 0);
        $gid   = (int)($_POST['game_id'] ?? 0);
        $vid   = !empty($_POST['variant_id']) ? (int)$_POST['variant_id'] : null;
        $order = max(1, (int)($_POST['play_order'] ?? 1));

        // 確認活動屬於此主辦
        $chk = $conn->prepare("SELECT 1 FROM events WHERE event_id = ? AND organizer_id = ?");
        $chk->bind_param('ii', $eid, $uid);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0 && $gid > 0) {
            $ins = $conn->prepare("INSERT INTO event_games (event_id, game_id, variant_id, play_order) VALUES (?, ?, ?, ?)");
            $ins->bind_param('iiii', $eid, $gid, $vid, $order);
            if ($ins->execute()) {
                // 自動帶入該遊戲預設道具至 event_game_props（方便活動頁顯示與調整）
                $gp = $conn->prepare("
                    INSERT INTO event_game_props (event_id, game_id, prop_name, quantity, note)
                    SELECT ?, gp.game_id, p.prop_name, gp.quantity, gp.prop_note
                    FROM game_props gp JOIN props p ON gp.prop_id = p.prop_id
                    WHERE gp.game_id = ?
                ");
                $gp->bind_param('ii', $eid, $gid);
                $gp->execute();
                $gp->close();
                $flash = '已將遊戲加入活動，並同步帶入所需道具。';
            } else {
                $errFlash = '加入遊戲失敗（可能順序重複）。';
            }
            $ins->close();
        }
        $chk->close();
    }

    // 新增遊戲變體（貼合主辦需求）
    if ($act === 'add_variant') {
        $gid       = (int)($_POST['game_id'] ?? 0);
        $vCode     = clean_str($_POST['variant_code'] ?? '');
        $vName     = clean_str($_POST['v_name'] ?? '');
        $vRules    = clean_str($_POST['v_rules'] ?? '');
        $hasProps  = !empty($_POST['has_props']) ? 1 : 0;
        $propSum   = clean_str($_POST['prop_summary'] ?? '');

        if ($gid > 0 && $vName !== '') {
            $stmt = $conn->prepare("
                INSERT INTO game_variants (game_id, variant_code, v_name, v_rules, has_props, prop_summary, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('isssisi', $gid, $vCode, $vName, $vRules, $hasProps, $propSum, $uid);
            $stmt->execute();
            $stmt->close();
            $flash = '已新增遊戲變體「' . e($vName) . '」。';
        }
    }

    // 活動頁管理遊戲所需道具（新增 / 修改 / 刪除）
    if ($act === 'add_event_prop') {
        $eid = (int)($_POST['event_id'] ?? 0);
        $gid = (int)($_POST['game_id'] ?? 0);
        $pname = clean_str($_POST['prop_name'] ?? '');
        $qty = max(1, (int)($_POST['quantity'] ?? 1));
        if ($eid > 0 && $gid > 0 && $pname !== '') {
            $stmt = $conn->prepare("INSERT INTO event_game_props (event_id, game_id, prop_name, quantity) VALUES (?, ?, ?, ?)");
            $stmt->bind_param('iisi', $eid, $gid, $pname, $qty);
            $stmt->execute();
            $stmt->close();
            $flash = '已新增活動所需道具。';
        }
    }
    if ($act === 'update_event_prop') {
        $egpid = (int)($_POST['event_game_prop_id'] ?? 0);
        $pname = clean_str($_POST['prop_name'] ?? '');
        $qty = max(1, (int)($_POST['quantity'] ?? 1));
        $stmt = $conn->prepare("UPDATE event_game_props SET prop_name = ?, quantity = ? WHERE event_game_prop_id = ?");
        $stmt->bind_param('sii', $pname, $qty, $egpid);
        $stmt->execute();
        $stmt->close();
        $flash = '已修改活動道具。';
    }
    if ($act === 'delete_event_prop') {
        $egpid = (int)($_POST['event_game_prop_id'] ?? 0);
        $stmt = $conn->prepare("DELETE FROM event_game_props WHERE event_game_prop_id = ?");
        $stmt->bind_param('i', $egpid);
        $stmt->execute();
        $stmt->close();
        $flash = '已刪除活動道具。';
    }
}

// ---------------- 參加者操作 ----------------
if ($role === 'participant' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = clean_str($_POST['act'] ?? '');
    if ($act === 'join_event') {
        $eid = (int)($_POST['event_id'] ?? 0);
        $keyInput = clean_str($_POST['access_key'] ?? '');

        $stmt = $conn->prepare("SELECT visibility, access_key FROM events WHERE event_id = ? LIMIT 1");
        $stmt->bind_param('i', $eid);
        $stmt->execute();
        $ev = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($ev && ($ev['visibility'] === 'public' || ($ev['visibility'] === 'private' && $keyInput !== '' && hash_equals((string)$ev['access_key'], $keyInput)))) {
            $ins = $conn->prepare("INSERT IGNORE INTO event_participants (event_id, participant_id) VALUES (?, ?)");
            $ins->bind_param('ii', $eid, $uid);
            $ins->execute();
            $ins->close();
            $flash = '已成功報名參加該活動！';
        } else {
            $errFlash = '私人活動密鑰錯誤或活動不存在。';
        }
    }
}

// ---------------- 活動評分（保底）與遊戲評分（理想） ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && clean_str($_POST['act'] ?? '') === 'submit_rating') {
    $eid   = (int)($_POST['event_id'] ?? 0);
    $gid   = !empty($_POST['game_id']) ? (int)$_POST['game_id'] : null; // NULL = 活動整體評分
    $score = max(1, min(5, (int)($_POST['score'] ?? 5)));
    $comm  = clean_str($_POST['comment'] ?? '');

    if ($eid > 0) {
        if ($gid === null) {
            $stmt = $conn->prepare("
                INSERT INTO ratings (event_id, game_id, reviewer_id, reviewer_role, score, comment)
                VALUES (?, NULL, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE score = VALUES(score), comment = VALUES(comment)
            ");
            $stmt->bind_param('iisis', $eid, $uid, $role, $score, $comm);
        } else {
            $stmt = $conn->prepare("
                INSERT INTO ratings (event_id, game_id, reviewer_id, reviewer_role, score, comment)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE score = VALUES(score), comment = VALUES(comment)
            ");
            $stmt->bind_param('iiisis', $eid, $gid, $uid, $role, $score, $comm);
        }
        $stmt->execute();
        $stmt->close();
        $flash = '已儲存' . ($gid === null ? '活動整體評分' : '遊戲評分') . '！';
    }
}

// ---------------- 依已創辦活動挑選前幾名合適遊戲 ----------------
$recEventId = (int)($_GET['rec_event_id'] ?? 0);
$topLimit = max(1, min(10, (int)($_GET['top_n'] ?? 3)));
$recommendedGames = [];

if ($recEventId > 0) {
    $evStmt = $conn->prepare("SELECT * FROM events WHERE event_id = ? LIMIT 1");
    $evStmt->bind_param('i', $recEventId);
    $evStmt->execute();
    $targetEv = $evStmt->get_result()->fetch_assoc();
    $evStmt->close();

    if ($targetEv) {
        $pNum = (int)$targetEv['e_p_num'];
        $tDur = (int)$targetEv['target_duration_mins'];
        $tLoc = $targetEv['location_type'];

        $recSql = "
            SELECT g.*,
                   COALESCE((SELECT ROUND(AVG(r.score), 2) FROM ratings r WHERE r.game_id = g.game_id), 3.0) AS avg_score,
                   (
                     (CASE WHEN ? BETWEEN g.p_min AND g.p_max THEN 50 ELSE 0 END) +
                     (CASE WHEN ABS(g.duration_mins - ?) <= 5 THEN 25 WHEN ABS(g.duration_mins - ?) <= 15 THEN 10 ELSE 0 END) +
                     (CASE WHEN g.location_type = ? OR g.location_type = '室內/室外' THEN 15 ELSE 0 END) +
                     (COALESCE((SELECT AVG(r.score) FROM ratings r WHERE r.game_id = g.game_id), 3.0) * 2)
                   ) AS match_score
            FROM games g
            ORDER BY match_score DESC, avg_score DESC, g.game_id ASC
            LIMIT ?
        ";
        $rStmt = $conn->prepare($recSql);
        $rStmt->bind_param('iiisi', $pNum, $tDur, $tDur, $tLoc, $topLimit);
        $rStmt->execute();
        $recommendedGames = $rStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $rStmt->close();
    }
}

// 查詢資料供畫面渲染
$allGames = $conn->query("SELECT * FROM games ORDER BY game_code ASC")->fetch_all(MYSQLI_ASSOC);
$allVariants = $conn->query("SELECT * FROM game_variants ORDER BY variant_id ASC")->fetch_all(MYSQLI_ASSOC);
$myEvents = $conn->query("SELECT * FROM events WHERE organizer_id = $uid ORDER BY e_date DESC")->fetch_all(MYSQLI_ASSOC);
$allEventsList = $conn->query("SELECT e.*, u.display_name AS org_name FROM events e JOIN users u ON e.organizer_id = u.user_id ORDER BY e.e_date DESC")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
<meta charset="UTF-8">
<title>工作台 - 團康遊戲推薦暨活動管理系統</title>
<style>
  body { font-family: "Microsoft JhengHei", sans-serif; background: #f4f6f9; color: #1f2937; margin: 0; padding: 24px; }
  .wrap { max-width: 1120px; margin: 0 auto; }
  .card { background: #fff; padding: 20px 24px; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,.06); margin-bottom: 20px; }
  .btn { padding: 7px 14px; border-radius: 7px; border: none; cursor: pointer; font-weight: bold; text-decoration: none; display: inline-block; }
  .btn-b { background: #2563eb; color: #fff; }
  .btn-g { background: #059669; color: #fff; }
  .btn-r { background: #dc2626; color: #fff; }
  input, select { padding: 6px 9px; border: 1px solid #cbd5e1; border-radius: 6px; margin: 4px 4px 4px 0; }
  table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 14px; }
  th, td { border: 1px solid #e5e7eb; padding: 8px 10px; text-align: left; }
  th { background: #f8fafc; }
</style>
</head>
<body>
<div class="wrap">
  <div class="card" style="display:flex;justify-content:space-between;align-items:center;">
    <div>
      <h2 style="margin:0;">歡迎，<?= e($user['display_name']) ?>（身分：<?= $role === 'organizer' ? '主辦單位' : '參加者' ?>）</h2>
    </div>
    <div>
      <a class="btn btn-b" href="index.php">回首頁／圖鑑總覽</a>
      <a class="btn btn-r" href="logout.php">登出</a>
    </div>
  </div>

  <?php if ($flash !== ''): ?><div class="card" style="background:#ecfdf5;color:#065f46;">✅ <?= e($flash) ?></div><?php endif; ?>
  <?php if ($errFlash !== ''): ?><div class="card" style="background:#fef2f2;color:#991b1b;">⚠️ <?= e($errFlash) ?></div><?php endif; ?>

  <?php if ($role === 'organizer'): ?>
    <!-- 主辦 1：依已創辦活動挑選前幾名合適遊戲 -->
    <div class="card">
      <h3>1. 遊戲推薦（依已創辦活動挑選前幾名合適推薦）</h3>
      <form method="get">
        <label>選擇已創辦活動：</label>
        <select name="rec_event_id" required>
          <option value="">-- 請選擇活動 --</option>
          <?php foreach ($allEventsList as $ev): ?>
            <option value="<?= (int)$ev['event_id'] ?>" <?= $recEventId === (int)$ev['event_id'] ? 'selected' : '' ?>>
              <?= e($ev['e_name']) ?>（<?= (int)$ev['e_p_num'] ?>人 / <?= (int)$ev['target_duration_mins'] ?>分 / <?= e($ev['location_type']) ?>）
            </option>
          <?php endforeach; ?>
        </select>
        <label>挑出前幾名：</label>
        <input type="number" name="top_n" min="1" max="10" value="<?= (int)$topLimit ?>" style="width:70px;">
        <button type="submit" class="btn btn-b">產生推薦清單</button>
      </form>

      <?php if (!empty($recommendedGames)): ?>
        <table>
          <tr><th>名次</th><th>遊戲</th><th>類型</th><th>人數</th><th>時間</th><th>場地</th><th>平均評分</th><th>適配分數</th></tr>
          <?php foreach ($recommendedGames as $idx => $rg): ?>
            <tr>
              <td>第 <?= $idx + 1 ?> 名</td>
              <td><?= e($rg['g_name']) ?>（<?= e($rg['game_code']) ?>）</td>
              <td><?= e($rg['category']) ?></td>
              <td><?= (int)$rg['p_min'] ?>~<?= (int)$rg['p_max'] ?>人</td>
              <td><?= (int)$rg['duration_mins'] ?>分</td>
              <td><?= e($rg['location_type']) ?></td>
              <td><?= e($rg['avg_score']) ?></td>
              <td><?= e($rg['match_score']) ?></td>
            </tr>
          <?php endforeach; ?>
        </table>
      <?php endif; ?>
    </div>

    <!-- 主辦 2：舉辦活動紀錄整理、公開/私人、綁定遊戲與變體、活動頁顯示/管理道具 -->
    <div class="card">
      <h3>2. 舉辦活動紀錄整理與活動道具／變體設定</h3>
      <form method="post">
        <input type="hidden" name="act" value="create_event">
        <input type="text" name="e_name" placeholder="活動名稱（如：迎新宿營）" required>
        <input type="date" name="e_date" required>
        <input type="number" name="e_p_num" placeholder="活動人數" value="30" min="1" style="width:90px;">
        <input type="number" name="target_duration_mins" placeholder="目標時長(分)" value="15" min="5" style="width:100px;">
        <select name="location_type">
          <option value="室內">室內</option>
          <option value="室外">室外</option>
          <option value="室內/室外">室內/室外</option>
        </select>
        <select name="visibility">
          <option value="public">公開活動</option>
          <option value="private">私人活動</option>
        </select>
        <input type="text" name="access_key" placeholder="私人活動密鑰（私人時必填）">
        <button type="submit" class="btn btn-g">新增活動</button>
      </form>

      <hr style="margin:16px 0;">
      <h4>在活動中加入遊戲（可選變體）＆ 新增貼合需求的遊戲變體</h4>
      <form method="post" style="margin-bottom:10px;">
        <input type="hidden" name="act" value="add_event_game">
        <select name="event_id" required>
          <option value="">-- 選擇我的活動 --</option>
          <?php foreach ($myEvents as $me): ?>
            <option value="<?= (int)$me['event_id'] ?>"><?= e($me['e_name']) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="game_id" required>
          <option value="">-- 選擇遊戲 --</option>
          <?php foreach ($allGames as $ag): ?>
            <option value="<?= (int)$ag['game_id'] ?>"><?= e($ag['g_name']) ?>（<?= e($ag['game_code']) ?>）</option>
          <?php endforeach; ?>
        </select>
        <select name="variant_id">
          <option value="">-- 原版規則（或不選變體） --</option>
          <?php foreach ($allVariants as $av): ?>
            <option value="<?= (int)$av['variant_id'] ?>"><?= e($av['v_name']) ?>（<?= $av['has_props'] ? '有道具' : '無道具' ?>）</option>
          <?php endforeach; ?>
        </select>
        <input type="number" name="play_order" value="1" min="1" style="width:70px;" title="順序">
        <button type="submit" class="btn btn-b">加入活動遊戲</button>
      </form>

      <form method="post">
        <input type="hidden" name="act" value="add_variant">
        <select name="game_id" required>
          <option value="">-- 選擇要新增變體的遊戲 --</option>
          <?php foreach ($allGames as $ag): ?>
            <option value="<?= (int)$ag['game_id'] ?>"><?= e($ag['g_name']) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="text" name="variant_code" placeholder="變體編號（如 V03）" style="width:120px;">
        <input type="text" name="v_name" placeholder="變體名稱（如：系學會版大風吹）" required>
        <label><input type="checkbox" name="has_props" value="1"> 變體有道具</label>
        <input type="text" name="prop_summary" placeholder="變體道具說明">
        <input type="text" name="v_rules" placeholder="變體玩法調整">
        <button type="submit" class="btn btn-g">新增遊戲變體</button>
      </form>

      <?php foreach ($myEvents as $me): ?>
        <?php $meid = (int)$me['event_id']; ?>
        <div style="border:1px solid #e5e7eb;border-radius:8px;padding:12px 14px;margin-top:14px;">
          <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px;">
            <strong><?= e($me['e_name']) ?></strong>（<?= e($me['e_date']) ?>｜<?= (int)$me['e_p_num'] ?>人｜<?= $me['visibility'] === 'private' ? '私人 密鑰:' . e($me['access_key']) : '公開' ?>）
            <form method="post" style="display:inline;">
              <input type="hidden" name="act" value="delete_event">
              <input type="hidden" name="event_id" value="<?= $meid ?>">
              <button type="submit" class="btn btn-r" onclick="return confirm('確定刪除此活動？');">刪除活動</button>
            </form>
          </div>

          <form method="post" style="margin-top:8px;">
            <input type="hidden" name="act" value="update_event">
            <input type="hidden" name="event_id" value="<?= $meid ?>">
            <input type="text" name="e_name" value="<?= e($me['e_name']) ?>" required>
            <input type="date" name="e_date" value="<?= e($me['e_date']) ?>" required>
            <input type="number" name="e_p_num" value="<?= (int)$me['e_p_num'] ?>" min="1" style="width:80px;">
            <select name="visibility">
              <option value="public" <?= $me['visibility'] === 'public' ? 'selected' : '' ?>>公開</option>
              <option value="private" <?= $me['visibility'] === 'private' ? 'selected' : '' ?>>私人</option>
            </select>
            <input type="text" name="access_key" value="<?= e($me['access_key']) ?>" placeholder="密鑰">
            <button type="submit" class="btn btn-b">修改活動</button>
          </form>

          <!-- 活動頁顯示遊戲與所需道具（可新增/修改/刪除道具） -->
          <?php
          $egRes = $conn->query("
              SELECT eg.*, g.g_name, gv.v_name
              FROM event_games eg
              JOIN games g ON eg.game_id = g.game_id
              LEFT JOIN game_variants gv ON eg.variant_id = gv.variant_id
              WHERE eg.event_id = $meid
              ORDER BY eg.play_order ASC
          ");
          $egList = $egRes->fetch_all(MYSQLI_ASSOC);
          ?>
          <p style="margin:10px 0 4px;"><strong>已安排遊戲與所需道具：</strong></p>
          <?php if (empty($egList)): ?>
            <p style="color:#6b7280;margin:4px 0;">尚未安排遊戲。</p>
          <?php else: ?>
            <?php foreach ($egList as $eg): ?>
              <?php
              $egGid = (int)$eg['game_id'];
              $epRes = $conn->query("SELECT * FROM event_game_props WHERE event_id = $meid AND game_id = $egGid");
              $epRows = $epRes->fetch_all(MYSQLI_ASSOC);
              ?>
              <div style="background:#f8fafc;padding:8px 12px;border-radius:6px;margin-top:6px;">
                <div>#<?= (int)$eg['play_order'] ?> <strong><?= e($eg['g_name']) ?></strong><?= $eg['v_name'] ? '（變體：' . e($eg['v_name']) . '）' : '' ?></div>
                <div style="font-size:13px;margin-top:4px;">
                  所需道具：
                  <?php if (empty($epRows)): ?>
                    <span>無需道具</span>
                  <?php else: ?>
                    <?php foreach ($epRows as $ep): ?>
                      <form method="post" style="display:inline-block;margin-right:8px;">
                        <input type="hidden" name="act" value="update_event_prop">
                        <input type="hidden" name="event_game_prop_id" value="<?= (int)$ep['event_game_prop_id'] ?>">
                        <input type="text" name="prop_name" value="<?= e($ep['prop_name']) ?>" style="width:100px;">
                        <input type="number" name="quantity" value="<?= (int)$ep['quantity'] ?>" min="1" style="width:55px;">
                        <button type="submit" class="btn btn-b" style="padding:3px 8px;">改</button>
                      </form>
                      <form method="post" style="display:inline-block;margin-right:10px;">
                        <input type="hidden" name="act" value="delete_event_prop">
                        <input type="hidden" name="event_game_prop_id" value="<?= (int)$ep['event_game_prop_id'] ?>">
                        <button type="submit" class="btn btn-r" style="padding:3px 8px;">刪</button>
                      </form>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>
                <form method="post" style="margin-top:6px;">
                  <input type="hidden" name="act" value="add_event_prop">
                  <input type="hidden" name="event_id" value="<?= $meid ?>">
                  <input type="hidden" name="game_id" value="<?= $egGid ?>">
                  <input type="text" name="prop_name" placeholder="新增道具名稱" required style="width:130px;">
                  <input type="number" name="quantity" value="1" min="1" style="width:60px;">
                  <button type="submit" class="btn btn-g" style="padding:4px 10px;">新增道具</button>
                </form>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

  <?php else: ?>
    <!-- 參加者 1：可參加之活動（公開直接顯示；私人輸入密鑰報名） -->
    <div class="card">
      <h3>1. 可參加之活動</h3>
      <?php foreach ($allEventsList as $ev): ?>
        <?php $eid = (int)$ev['event_id']; $isPriv = ($ev['visibility'] === 'private'); ?>
        <div style="border:1px solid #e5e7eb;border-radius:8px;padding:12px;margin-top:10px;">
          <strong><?= e($ev['e_name']) ?></strong>（<?= $isPriv ? '私人活動' : '公開活動' ?>｜日期：<?= e($ev['e_date']) ?>｜主辦：<?= e($ev['org_name']) ?>）
          <form method="post" style="margin-top:8px;">
            <input type="hidden" name="act" value="join_event">
            <input type="hidden" name="event_id" value="<?= $eid ?>">
            <?php if ($isPriv): ?>
              <input type="text" name="access_key" placeholder="輸入私人活動密鑰" required>
            <?php endif; ?>
            <button type="submit" class="btn btn-g">點選參加報名</button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- 參加者 2：已報名／參與過的活動紀錄 -->
    <div class="card">
      <h3>2. 我的活動紀錄</h3>
      <?php
      $myJoined = $conn->query("
          SELECT e.*, u.display_name AS org_name
          FROM event_participants ep
          JOIN events e ON ep.event_id = e.event_id
          JOIN users u ON e.organizer_id = u.user_id
          WHERE ep.participant_id = $uid
          ORDER BY e.e_date DESC
      ")->fetch_all(MYSQLI_ASSOC);
      ?>
      <?php if (empty($myJoined)): ?>
        <p>目前尚無已報名的活動。</p>
      <?php else: ?>
        <ul>
          <?php foreach ($myJoined as $mj): ?>
            <li>
              <strong><?= e($mj['e_name']) ?></strong>（<?= e($mj['e_date']) ?>｜主辦：<?= e($mj['org_name']) ?>）
              — <?= ($mj['e_date'] < date('Y-m-d')) ? '<span style="color:#059669;font-weight:bold;">已結束（可填寫回饋評分）</span>' : '<span style="color:#2563eb;">未來即將參加</span>' ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <!-- 評分區：活動評分（保底）與遊戲評分（理想） -->
  <div class="card" id="rating-section">
    <h3>3. 活動評分（保底）與遊戲評分（理想）</h3>
    <form method="post">
      <input type="hidden" name="act" value="submit_rating">
      <label>選擇活動：</label>
      <select name="event_id" required>
        <?php foreach ($allEventsList as $ev): ?>
          <option value="<?= (int)$ev['event_id'] ?>"><?= e($ev['e_name']) ?>（<?= e($ev['e_date']) ?>）</option>
        <?php endforeach; ?>
      </select>

      <label>評分對象：</label>
      <select name="game_id">
        <option value="">【保底】整個活動的評分</option>
        <?php foreach ($allGames as $ag): ?>
          <option value="<?= (int)$ag['game_id'] ?>">【理想】遊戲：<?= e($ag['g_name']) ?></option>
        <?php endforeach; ?>
      </select>

      <label>分數（1~5）：</label>
      <select name="score">
        <option value="5">5 分</option>
        <option value="4">4 分</option>
        <option value="3">3 分</option>
        <option value="2">2 分</option>
        <option value="1">1 分</option>
      </select>

      <input type="text" name="comment" placeholder="回饋備註（選填）" style="width:220px;">
      <button type="submit" class="btn btn-b">送出評分</button>
    </form>
  </div>
</div>
</body>
</html>