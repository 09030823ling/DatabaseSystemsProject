<main>
<div class="catalog-intro"><h2 class="section-title">探索遊戲</h2><p>找到適合你的團康遊戲，收藏喜愛的玩法，規劃下一場活動。</p></div>
<?php
$eventsList = [];
if ($myRole === "organizer") {
    $myOidGames = myOrganizerId($conn, $myId, $myRole);
    $evStmt = $conn->prepare("SELECT e_id, e_name, e_p_num, target_duration_mins, location_type FROM event WHERE o_id = ? ORDER BY e_id ASC");
    $evStmt->bind_param("s", $myOidGames); $evStmt->execute(); $evRes = $evStmt->get_result();
} else {
    $evRes = $conn->query("SELECT e_id, e_name, e_p_num, target_duration_mins, location_type FROM event WHERE is_public = 1 ORDER BY e_id ASC");
}
while ($ev = $evRes->fetch_assoc()) {
$eventsList[$ev['e_id']] = $ev;
}
$selected_event_id = $_GET['target_event']?? '';
$prop_filter = $_GET['prop_filter']?? 'all';
$people_input = isset($_GET['people']) && $_GET['people']!== ''? intval($_GET['people']): null;
$target_event_num = null;
$target_event_name = "";
$top_n = max(1, min(10, intval($_GET['top_n'] ?? 3))); 

$myFavorites = [];
if ($isLogin) {
    $fv = $conn->prepare("SELECT g_id FROM game_favorite WHERE user_id = ?");
    $fv->bind_param("s", $myId); $fv->execute();
    $fr = $fv->get_result();
    while ($frow = $fr->fetch_assoc()) $myFavorites[$frow['g_id']] = true;
    $fv->close();
}
if ($selected_event_id!== '' && isset($eventsList[$selected_event_id])) {
$target_event_num = intval($eventsList[$selected_event_id]['e_p_num']);
$target_event_name = $eventsList[$selected_event_id]['e_name'];
}
?>
<div class="filter-panel">
<form method="get" action="index.php" class="filter-row">
<input type="hidden" name="page" value="games">
<div class="filter-item" style="min-width: 260px;">
<label> 推薦活動</label>
<select name="target_event">
<option value="">-- 不指定活動（顯示全部） --</option>
<?php foreach ($eventsList as $eid => $ev):?>
<option value="<?= htmlspecialchars($eid)?>" <?= $selected_event_id === $eid? 'selected': ''?>>
<?= htmlspecialchars($ev['e_name'])?>（預計 <?= $ev['e_p_num']?> 人）
</option>
<?php endforeach;?>
</select>
</div>
<div class="filter-item">
<label> 道具需求</label>
<select name="prop_filter">
<option value="all" <?= $prop_filter === 'all'? 'selected': ''?>>全部（有/無道具皆可）</option>
<option value="none" <?= $prop_filter === 'none'? 'selected': ''?>> 無道具（免準備直接玩）</option>
<option value="has" <?= $prop_filter === 'has'? 'selected': ''?>> 有道具（需準備道具）</option>
</select>
</div>
<div class="filter-item" style="min-width: 150px;">
<label> 遊玩人數</label>
<input type="number" name="people" min="1" max="200" value="<?= $people_input!== null? $people_input: ''?>" placeholder="輸入人數 (例: 10)">
</div>
<div class="filter-item">
<label> 推薦數量</label>
<select name="top_n">
<?php foreach ([3,5,10] as $tn): ?><option value="<?= $tn ?>" <?= $top_n === $tn ? 'selected' : '' ?>>前 <?= $tn ?> 名</option><?php endforeach; ?>
</select>
</div>
<div>
<button type="submit" class="btn-primary">套用篩選</button>
<a href="?page=games" class="btn-secondary" style="margin-left:6px;">重置</a>
</div>
</form>
</div>

<?php if ($myRole === "organizer"): ?>
<details class="filter-panel" style="border-color: rgba(192, 132, 252, 0.5);">
<summary style="cursor: pointer; font-weight: 700; color: var(--purple); font-size: 15px;">
 新增遊戲變體
</summary>
<form method="post" class="filter-row" style="margin-top: 16px;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">

<div class="filter-item" style="min-width: 210px;">
<label>原版遊戲</label>
<select name="base_g_id" required>
<?php
$allGames = $conn->query("SELECT g_id, g_name FROM game ORDER BY g_id ASC");
while ($gm = $allGames->fetch_assoc()):
?>
<option value="<?= htmlspecialchars($gm['g_id'])?>"><?= htmlspecialchars($gm['g_id']. ' - '. $gm['g_name'])?></option>
<?php endwhile;?>
</select>
</div>
<div class="filter-item" style="min-width: 220px;">
<label>變體名稱</label>
<input type="text" name="v_name" placeholder="例: 終極密碼（英語單字版）" required>
</div>
<div class="filter-item" style="flex: 1; min-width: 260px;">
<label>變體規則</label>
<input type="text" name="v_rules" placeholder="輸入與原版不同的特殊規則或懲罰方式" required>
</div>
<label style="font-size: 13px; color: #b7c9da;"><input type="checkbox" name="has_prop" value="1"> 這個變體需要道具</label>
<button type="submit" name="add_variant" class="btn-primary" style="background: var(--purple); color: #172637;">儲存變體</button>
</form>
</details>
<details class="filter-panel" style="border-color: rgba(245, 158, 11, 0.5);">
<summary style="cursor: pointer; font-weight: 700; color: var(--primary); font-size: 15px;"> 新增遊戲</summary>
<form method="post" class="filter-row" style="margin-top: 16px;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">

<div class="filter-item" style="min-width:200px;"><label>遊戲名稱</label><input type="text" name="g_name" required></div>
<div class="filter-item"><label>分類</label><input type="text" name="category" value="團康" required></div>
<div class="filter-item"><label>最少人數</label><input type="number" name="p_min" value="4" min="1" style="width:80px;"></div>
<div class="filter-item"><label>最多人數</label><input type="number" name="p_max" value="20" min="1" style="width:80px;"></div>
<div class="filter-item"><label>時間(分)</label><input type="number" name="time" value="15" min="1" style="width:80px;"></div>
<div class="filter-item"><label>場地</label><select name="location_type"><option>室內</option><option>室外</option><option>室內/室外</option><option>室外/大禮堂</option></select></div>
<div class="filter-item" style="flex:1; min-width:260px;"><label>規則</label><input type="text" name="rules" required></div>
<div class="filter-item" style="min-width:200px;"><label>注意事項</label><input type="text" name="ps"></div>
<button type="submit" name="add_game" class="btn-primary">儲存遊戲</button>
</form>
</details>
<?php endif; ?>

<?php
$variantsByGame = [];
$vRes = $conn->query("SELECT * FROM game_variant ORDER BY v_id ASC");
while ($v = $vRes->fetch_assoc()) {
$variantsByGame[$v['g_id']][] = $v;
}


$sql = "SELECT g.*, (SELECT GROUP_CONCAT(DISTINCT p.prop_name SEPARATOR '、') FROM game_prop gp, prop p WHERE gp.g_id = g.g_id AND gp.prop_id = p.prop_id) AS prop_names, (SELECT COUNT(DISTINCT gp2.prop_id) FROM game_prop gp2 WHERE gp2.g_id = g.g_id) AS prop_count";
if ($target_event_num!== null) {
$sql.= ", CASE WHEN g.p_min <= $target_event_num AND g.p_max >= $target_event_num THEN 1 ELSE 0 END AS is_match";
} else {
$sql.= ", 0 AS is_match";
}
$sql.= " FROM game g WHERE 1=1";
if ($people_input!== null) {
$sql.= " AND g.p_min <= $people_input AND g.p_max >= $people_input";
}
if ($prop_filter === 'none') {
$sql.= " AND (SELECT COUNT(DISTINCT gp3.prop_id) FROM game_prop gp3 WHERE gp3.g_id = g.g_id) = 0";
} elseif ($prop_filter === 'has') {
$sql.= " AND (SELECT COUNT(DISTINCT gp3.prop_id) FROM game_prop gp3 WHERE gp3.g_id = g.g_id) > 0";
}
$sql.= " ORDER BY is_match DESC, g.g_id ASC";
$gamesRes = $conn->query($sql);
?>

<?php if ($target_event_num!== null):?>
<p style="margin-bottom: 18px; color: var(--primary); font-weight: 600;">
💡 目前正在為「<?= htmlspecialchars($target_event_name)?>（<?= $target_event_num?> 人）」挑選遊戲，已將人數介於區間內的遊戲置頂優先推薦！
</p>
<?php endif;?>

<?php if ($selected_event_id !== '' && isset($eventsList[$selected_event_id])): ?>
<?php




$recEv = $eventsList[$selected_event_id];
$recStmt = $conn->prepare("SELECT g.*, COALESCE((SELECT ROUND(AVG(r.score),2) FROM game_rating r WHERE r.g_id = g.g_id), 3.0) AS avg_score, ((CASE WHEN ? BETWEEN g.p_min AND g.p_max THEN 50 ELSE 0 END) + (CASE WHEN ABS(g.time - ?) <= 5 THEN 25 WHEN ABS(g.time - ?) <= 15 THEN 10 ELSE 0 END) + (CASE WHEN g.location_type = ? OR g.location_type = '室內/室外' THEN 15 ELSE 0 END) + (COALESCE((SELECT AVG(r.score) FROM game_rating r WHERE r.g_id = g.g_id), 3.0) * 2)) AS match_score FROM game g ORDER BY match_score DESC, avg_score DESC, g.g_id ASC LIMIT ?");
$rp = intval($recEv['e_p_num']); $rd = intval($recEv['target_duration_mins']); $rl = $recEv['location_type'];
$recStmt->bind_param("iiisi", $rp, $rd, $rd, $rl, $top_n);
$recStmt->execute();
$recRes = $recStmt->get_result();
?>
<div class="filter-panel">
<h3 style="color:#edf4fc;"> 為「<?= htmlspecialchars($target_event_name) ?>」推薦的前 <?= $top_n ?> 名</h3>
<p style="font-size:13px;color:#b7c9da;">活動條件：<?= $rp ?> 人、目標時長 <?= $rd ?> 分鐘、場地 <?= htmlspecialchars($rl) ?></p>
<ul class="item-list">
<?php $rank = 0; while ($rg = $recRes->fetch_assoc()): $rank++; ?>
<li><span><strong>#<?= $rank ?> <?= htmlspecialchars($rg['g_name']) ?></strong>（<?= htmlspecialchars($rg['g_id']) ?>）</span>
<span style="color:var(--accent);">推薦分數 <?= $rg['match_score'] ?>｜平均評分 <?= $rg['avg_score'] ?>｜<?= $rg['p_min'] ?>~<?= $rg['p_max'] ?>人｜<?= $rg['time'] ?>分鐘｜<?= htmlspecialchars($rg['location_type']) ?></span></li>
<?php endwhile; ?>
</ul>
</div>
<?php $recStmt->close(); endif; ?>

<div class="catalog-tools"><label for="gameSearch">遊戲搜尋</label><input id="gameSearch" type="search" placeholder="輸入名稱、分類或關鍵字"><label><input id="onlyFavorites" type="checkbox"> 只看收藏</label><span id="gameCount" aria-live="polite"></span><button type="button" id="viewToggle" class="btn-secondary" aria-pressed="false">列表檢視</button></div><div class="game-grid">
<?php while ($g = $gamesRes->fetch_assoc()):?>
<?php
$isRec = ($g['is_match'] == 1);
$gid = $g['g_id'];
$myVariants = $variantsByGame[$gid]?? [];
?>
<div data-favorite="<?= isset($myFavorites[$gid]) ? 1 : 0 ?>" class="game-card <?= $isRec? 'recommended': ''?>">
<div>
<?php if ($isRec):?>
<div class="rec-badge">⭐ 符合「<?= htmlspecialchars($target_event_name)?>」人數（<?= $target_event_num?>人）・優先推薦</div>
<?php endif;?>
<div class="game-cover"><small><?= htmlspecialchars($g['category']) ?></small><h3 style="font-size: 19px; color: #edf4fc;"><?= htmlspecialchars($g['g_name'])?> <span style="font-size:12px; color:var(--text-muted);">(<?= $gid?>)</span></h3></div>
<div class="badges">
<span class="badge">難度 <?= max(1,min(5,intval($g['stars'] ?? 1))) ?> / 5</span>
<span class="badge"> <?= $g['p_min']?> ~ <?= $g['p_max']?> 人</span>
<span class="badge"> <?= $g['time']?> 分鐘</span>
<span class="badge"> <?= htmlspecialchars($g['location_type'])?></span>
<?php if ($g['prop_count'] == 0):?>
<span class="badge badge-no-prop"> 無道具</span>
<?php else:?>
<span class="badge badge-has-prop"> 有道具</span>
<?php endif;?>
</div>
<details>
<summary> 遊戲規則與道具</summary>
<p style="font-size: 13.5px; color: #b7c9da; line-height: 1.6; margin: 10px 0 8px;">
<strong>所需道具：</strong><?= $g['prop_count'] == 0? '無道具': htmlspecialchars($g['prop_names'])?>
</p>
<p style="font-size: 13.5px; color: #b7c9da; line-height: 1.6; margin-bottom: 8px;">
<strong>原版規則：</strong><?= htmlspecialchars($g['rules'])?>
</p>
<?php if (!empty($g['ps'])):?>
<p style="font-size: 12.5px; color: var(--text-muted);">⚠ 注意事項：<?= htmlspecialchars($g['ps'])?></p>
<?php endif;?>
</details>
<?php if (count($myVariants) > 0):?>
<details>
<summary> 其他玩法（<?= count($myVariants)?>）</summary>
<div class="variant-box" style="border:none; background:none; padding: 8px 0 0;">
<?php foreach ($myVariants as $v):?>
<div class="variant-item">
<strong><?= htmlspecialchars($v['v_name'])?>：</strong>
<span style="color:#b7c9da;"><?= htmlspecialchars($v['v_rules'])?></span><br>
<?php if (intval($v['has_prop']) === 1):?>
<span class="badge badge-has-prop"> 有道具</span>
<?php else:?>
<span class="badge badge-no-prop"> 無道具</span>
<?php endif;?>
<?php if (canEditOwned($v, $myId, $myRole)): ?>
<details style="margin-top:8px;"><summary> 編輯這個變體（<?= htmlspecialchars($v['v_id']) ?>）</summary>
<form method="post" style="display:flex; gap:8px; flex-wrap:wrap; margin-top:10px;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
<input type="hidden" name="v_id" value="<?= htmlspecialchars($v['v_id']) ?>">
<input type="text" name="v_name" value="<?= htmlspecialchars($v['v_name']) ?>" required>
<input type="text" name="v_rules" value="<?= htmlspecialchars($v['v_rules']) ?>" style="flex:1; min-width:220px;" required>
<select name="base_g_id"><?php $ag = $conn->query("SELECT g_id, g_name FROM game ORDER BY g_id ASC"); while ($gm2 = $ag->fetch_assoc()): ?><option value="<?= htmlspecialchars($gm2['g_id']) ?>" <?= $gm2['g_id'] === $v['g_id'] ? 'selected' : '' ?>><?= htmlspecialchars($gm2['g_id'] . ' - ' . $gm2['g_name']) ?></option><?php endwhile; ?></select>
<label style="font-size:13px;color:#b7c9da;"><input type="checkbox" name="has_prop" value="1" <?= intval($v['has_prop'])===1?'checked':'' ?>> 需要道具</label>
<button type="submit" name="edit_variant" class="btn-primary" style="padding:8px 14px;">儲存變體修改</button>
</form>
<form method="post" style="margin-top:8px;" onsubmit="return confirm('確定刪除這個變體嗎？原本選用它的活動會自動改回原版。');"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
<input type="hidden" name="v_id" value="<?= htmlspecialchars($v['v_id']) ?>">
<button type="submit" name="delete_variant" class="btn-danger">刪除變體</button>
</form>
</details>
<?php endif; ?>
</div>
<?php endforeach;?>
</div>
</details>
<?php endif;?>
</div>
<?php if ($myRole === "organizer" && count($eventsList) > 0): ?>
<?php


$curAssignV = null;
if ($selected_event_id !== '' && isMyEvent($conn, $myId, $myRole, $selected_event_id)) {
    $ca = $conn->prepare("SELECT v_id FROM event_game WHERE e_id = ? AND g_id = ? LIMIT 1");
    $ca->bind_param("ss", $selected_event_id, $gid); $ca->execute();
    $carow = $ca->get_result()->fetch_assoc(); $ca->close();
    if ($carow) { $curAssignV = $carow['v_id'] ?? ''; }
}
?>
<details class="assign-panel"><summary>＋ 加入活動</summary><form method="post" style="margin-top: 12px;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
<input type="hidden" name="assign_g_id" value="<?= htmlspecialchars($gid)?>">
<label style="display:block;font-size:12px;color:#b7c9da;margin-bottom:4px;">加入哪一場活動</label>
<select name="assign_e_id" style="width:100%;margin-bottom:8px;" required>
<?php foreach ($eventsList as $eid2 => $ev2): ?><option value="<?= htmlspecialchars($eid2) ?>" <?= $selected_event_id === $eid2 ? 'selected' : '' ?>><?= htmlspecialchars($ev2['e_name']) ?></option><?php endforeach; ?>
</select>
<label style="display:block;font-size:12px;color:#b7c9da;margin-bottom:4px;">遊戲版本</label>
<select name="assign_v_id" style="width:100%;margin-bottom:8px;">
<option value="" <?= $curAssignV === '' ? 'selected' : '' ?>>原版：<?= htmlspecialchars($g['g_name']) ?></option>
<?php foreach ($myVariants as $v): ?><option value="<?= htmlspecialchars($v['v_id']) ?>" <?= $curAssignV === $v['v_id'] ? 'selected' : '' ?>>變體：<?= htmlspecialchars($v['v_name']) ?>（<?= intval($v['has_prop']) === 1 ? '需要道具' : '不需道具' ?>）</option><?php endforeach; ?>
</select>
<?php if (count($myVariants) === 0): ?><p style="font-size:12px;color:var(--text-muted);margin:0 0 8px;">目前僅提供原版。</p><?php endif; ?>
<p style="font-size:12px;color:var(--text-muted);margin:0 0 8px;">新遊戲會排在清單最後，可於活動管理拖曳調整順序。</p>
<button type="submit" name="assign_game_to_event" class="btn-primary" style="width:100%;">加入活動</button>
</form></details>
<?php elseif ($myRole === "organizer"): ?>
<p style="margin-top: 14px; border-top: 1px solid var(--border); padding-top: 12px; font-size: 13px; color: var(--text-muted);">先到「活動與人員總覽」建立一場活動，就能在這裡挑遊戲並選原版/變體加入。</p>
<?php elseif ($selected_event_id !== ''): ?>
<p style="margin-top: 14px; border-top: 1px solid var(--border); padding-top: 12px; font-size: 13px; color: var(--text-muted);">請先用主辦帳號登入，才能把遊戲排進活動。</p>
<?php endif;?>
<?php if (canEditOwned($g, $myId, $myRole)): ?>
<details style="margin-top:12px;"><summary> 編輯這個遊戲</summary>
<form method="post" style="display:flex; gap:8px; flex-wrap:wrap; margin-top:10px;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
<input type="hidden" name="g_id" value="<?= htmlspecialchars($gid) ?>">
<input type="text" name="g_name" value="<?= htmlspecialchars($g['g_name']) ?>" required>
<input type="text" name="category" value="<?= htmlspecialchars($g['category']) ?>" required>
<label style="font-size:12px;color:#b7c9da;">人數 <input type="number" name="p_min" value="<?= intval($g['p_min']) ?>" min="1" style="width:64px;"> ~ <input type="number" name="p_max" value="<?= intval($g['p_max']) ?>" min="1" style="width:64px;"></label>
<label style="font-size:12px;color:#b7c9da;">時間 <input type="number" name="time" value="<?= intval($g['time']) ?>" min="1" style="width:64px;"> 分</label>
<select name="location_type"><?php foreach (['室內','室外','室內/室外','室外/大禮堂'] as $loc): ?><option <?= $g['location_type']===$loc?'selected':'' ?>><?= $loc ?></option><?php endforeach; ?></select>
<input type="text" name="rules" value="<?= htmlspecialchars($g['rules']) ?>" style="flex:1; min-width:220px;" required>
<input type="text" name="ps" value="<?= htmlspecialchars($g['ps'] ?? '') ?>" placeholder="注意事項">
<button type="submit" name="edit_game" class="btn-primary" style="padding:8px 14px;">儲存遊戲修改</button>
</form>
<form method="post" style="margin-top:8px;" onsubmit="return confirm('確定刪除這個遊戲嗎？它的變體、活動安排、收藏與評分都會一起刪掉。');"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
<input type="hidden" name="g_id" value="<?= htmlspecialchars($gid) ?>">
<button type="submit" name="delete_game" class="btn-danger">刪除遊戲</button>
</form>
</details>
<?php endif; ?>
<?php if ($isLogin): ?>
<form method="post" style="margin-top:10px;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
<input type="hidden" name="g_id" value="<?= htmlspecialchars($gid) ?>">
<button type="submit" name="toggle_favorite" class="btn-secondary" style="width:100%;"><?= isset($myFavorites[$gid]) ? '⭐ 已收藏（點按取消）' : '☆ 收藏這個遊戲' ?></button>
</form>
<?php endif; ?>
</div>
<?php endwhile;?>
</div>
</main>

  