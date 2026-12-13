  <main class="stats-page">
    <?php
    $statsEvents = $conn->query("
        SELECT e.e_id, e.e_name, e.e_date,
               COUNT(DISTINCT p.p_id) AS registrations,
               COALESCE(r.rating_count, 0) AS rating_count,
               r.avg_score
        FROM event e
        LEFT JOIN participant p ON p.e_id = e.e_id
        LEFT JOIN (
            SELECT e_id, COUNT(*) AS rating_count, AVG(score) AS avg_score
            FROM event_rating
            GROUP BY e_id
        ) r ON r.e_id = e.e_id
        WHERE e.is_public = 1
        GROUP BY e.e_id, e.e_name, e.e_date, r.rating_count, r.avg_score
        ORDER BY e.e_date DESC, e.e_id
    ")->fetch_all(MYSQLI_ASSOC);
    $statsGames = $conn->query("
        SELECT g.g_id, g.g_name,
               COUNT(r.score) AS rating_count,
               AVG(r.score) AS avg_score,
               MAX(r.score) AS max_score,
               MIN(r.score) AS min_score
        FROM game g
        LEFT JOIN (
            SELECT gr.g_id, gr.score
            FROM game_rating gr
            JOIN event e ON e.e_id = gr.e_id
            WHERE e.is_public = 1
        ) r ON r.g_id = g.g_id
        GROUP BY g.g_id, g.g_name
        ORDER BY avg_score DESC, g.g_id
    ")->fetch_all(MYSQLI_ASSOC);
    $statsPopular = $conn->query("
        SELECT g.g_id, g.g_name, COUNT(DISTINCT e.e_id) AS usage_count
        FROM game g
        JOIN event_game eg ON eg.g_id = g.g_id
        JOIN event e ON e.e_id = eg.e_id
        WHERE e.is_public = 1
        GROUP BY g.g_id, g.g_name
        ORDER BY usage_count DESC, g.g_id ASC
        LIMIT 10
    ")->fetch_all(MYSQLI_ASSOC);
    $statsEsc = static function ($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    };
    $statsScore = static function ($value): string {
        return $value === null ? '—' : number_format((float)$value, 2);
    };
    ?>
    <div class="catalog-intro">
      <h2 class="section-title">數據統計</h2>
      <p>探索公開活動的參與情況、遊戲評價與熱門排行。</p>
    </div>
    <div class="stats-kpis">
      <div><small>公開活動</small><strong><?= count($statsEvents) ?></strong></div>
      <div><small>累計報名人次</small><strong><?= array_sum(array_column($statsEvents, 'registrations')) ?></strong></div>
      <div><small>遊戲總數</small><strong><?= count($statsGames) ?></strong></div>
      <div><small>遊戲評分筆數</small><strong><?= array_sum(array_column($statsGames, 'rating_count')) ?></strong></div>
    </div>
    <section class="box-card stats-section">
      <h2>熱門遊戲 TOP 10</h2>
      <p>依被不同公開活動選用的次數排序，同次數依遊戲編號排序。</p>
      <?php if (!$statsPopular): ?><p>目前尚無遊戲安排。</p><?php endif; ?>
      <?php foreach ($statsPopular as $index => $row): ?>
        <div class="stats-rank">
          <span class="stats-rank-no">#<?= $index + 1 ?></span>
          <div>
            <strong><?= $statsEsc($row['g_name']) ?></strong>
            <div class="stats-track">
              <div style="width:<?= 100 * (int)$row['usage_count'] / max(1, (int)$statsPopular[0]['usage_count']) ?>%"></div>
            </div>
          </div>
          <span><?= (int)$row['usage_count'] ?> 場</span>
        </div>
      <?php endforeach; ?>
    </section>
    <section class="box-card stats-section">
      <h2>活動參與與評價</h2>
      <p>報名人數與活動評分分開統計，避免多表連接造成重複計數。</p>
      <div class="stats-scroll">
        <table>
          <thead><tr><th>活動名稱</th><th>日期</th><th>報名人數</th><th>評分筆數</th><th>平均評分</th></tr></thead>
          <tbody>
            <?php foreach ($statsEvents as $row): ?>
              <tr>
                <td><?= $statsEsc($row['e_name']) ?></td>
                <td><?= $statsEsc($row['e_date']) ?></td>
                <td><?= (int)$row['registrations'] ?></td>
                <td><?= (int)$row['rating_count'] ?></td>
                <td><?= $statsScore($row['avg_score']) ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$statsEvents): ?><tr><td colspan="5">尚無公開活動</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
    <section class="box-card stats-section">
      <h2>遊戲評分分析</h2>
      <p>包含尚未被評分的遊戲；「—」代表沒有評分資料。</p>
      <div class="stats-scroll">
        <table>
          <thead><tr><th>遊戲名稱</th><th>評分筆數</th><th>平均分數</th><th>最高分數</th><th>最低分數</th></tr></thead>
          <tbody>
            <?php foreach ($statsGames as $row): ?>
              <tr>
                <td><?= $statsEsc($row['g_name']) ?></td>
                <td><?= (int)$row['rating_count'] ?></td>
                <td><?= $statsScore($row['avg_score']) ?></td>
                <td><?= $statsScore($row['max_score']) ?></td>
                <td><?= $statsScore($row['min_score']) ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$statsGames): ?><tr><td colspan="5">尚無遊戲</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </main>
  