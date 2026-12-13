<!DOCTYPE html>
<html lang="zh-TW">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PARTY LAB 團康遊戲推薦與活動策劃系統</title>
<link rel="stylesheet" href="assets/app.css">
</head>
<body>
  <header>
    <a href="?page=games" class="brand">
      <span class="brand-icon"></span>
      <div>
        <span class="brand-title">PARTY LAB</span>
        <span class="brand-sub">團康遊戲與活動策劃</span>
      </div>
    </a>
    <nav class="main-menu">
      <a href="?page=games" class="<?= $page === 'games' ? 'active' : '' ?>">遊戲圖鑑</a>
      <a href="?page=events" class="<?= $page === 'events' ? 'active' : '' ?>">活動總覽</a>
      <a href="?page=stats" class="<?= $page === 'stats' ? 'active' : '' ?>">數據統計</a>
      <?php if ($isLogin && $myRole === 'participant'): ?>
      <a href="?page=join" class="<?= $page === 'join' ? 'active' : '' ?>">參加活動</a>
      <a href="?page=ratings" class="<?= $page === 'ratings' ? 'active' : '' ?>">活動評分</a>
      <?php endif; ?>
    </nav>
    <div class="auth-area">
      <?php if ($isLogin): ?>
        <span class="user-badge">👤 <?= htmlspecialchars($myId) ?><?= $myRole !== "" ? "（" . ($myRole === "organizer" ? "主辦" : "參加") . "）" : "" ?></span>
        <?php if (($_SESSION["role"] ?? "") === "organizer"): ?>
        <form method="post" class="mode-picker">
          <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
          <label for="activeRole">模式</label>
          <select id="activeRole" name="active_role">
            <option value="organizer" <?= $myRole === "organizer" ? "selected" : "" ?>>主辦模式</option>
            <option value="participant" <?= $myRole === "participant" ? "selected" : "" ?>>參加者模式</option>
          </select>
          <button type="submit" name="switch_mode" value="1">切換</button>
        </form>
        <?php endif; ?>
        <a href="?logout=1" class="btn-logout">登出</a>
      <?php else: ?>
        <button class="btn-login" onclick="openModal('login')">會員登入 / 註冊</button>
      <?php endif; ?>
    </div>
  </header>

  <?php if ($toastMsg !== ""): ?>
    <div class="toast"><?= $toastMsg ?></div>
  <?php endif; ?>

  