# Git 指令如何使用
## 把整個專案抓到本地
1. 第一次把整個專案抓到本地（git clone）
1. 在 GitHub 專案頁面上，點綠色的 Code 按鈕，複製 HTTPS 或 SSH 的網址。
2. 打開終端機或 Git Bash，切換到你想放專案的資料夾（例如 cd ~/Documents）。
3. 輸入指令並貼上網址：bash
git clone https://github.com/09030823ling/Database-Systems-Project
請謹慎使用程式碼。
執行後會在當前資料夾建立一個同名資料夾，裡面包含完整檔案與版本紀錄。


## 做完變更分支上傳
### 1. 確保自己在主分支，並拉取遠端最新資料
git checkout main
git pull

### 2. 建立並直接切換到你的新支線 (將 feature-branch 換成你要的支線名)
git checkout -b feature-branch

### 3. (修改完程式碼後) 將所有變更加入暫存區
git init
git add .

### 4. 提交變更並加上說明訊息，說明修改哪個部分或做了什麼
git commit -m "你的提交訊息可以更改"

### 5. 上傳支線到遠端（第一次上傳新支線需設定上游對應）
git push -u origin feature-branch


# 資料庫的表格新增
CREATE DATABASE IF NOT EXISTS party_game_system
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE party_game_system;

-- 1. 待 Gmail 驗證的註冊暫存表（驗證通過前不進入正式 users 表）
CREATE TABLE pending_registrations (
    pending_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    email VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('organizer', 'participant') NOT NULL,
    display_name VARCHAR(100) NOT NULL,
    verify_token_hash CHAR(64) NOT NULL,          -- SHA-256 雜湊後的驗證碼，避免外洩明文 token
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pending_username (username),
    UNIQUE KEY uq_pending_email (email)
);

-- 2. 正式使用者帳號表（驗證成功後才寫入）
CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('organizer', 'participant') NOT NULL,
    display_name VARCHAR(100) NOT NULL,
    email_verified_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 3. 忘記密碼／帳號重設請求表
CREATE TABLE password_resets (
    reset_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- 4. 遊戲主檔（符合 3NF：道具不塞多值文字，改由 game_props 對應）
CREATE TABLE games (
    game_id INT AUTO_INCREMENT PRIMARY KEY,
    game_code VARCHAR(20) NOT NULL UNIQUE,        -- 如 G01
    g_name VARCHAR(100) NOT NULL,
    category VARCHAR(50) NOT NULL,                -- 破冰、競賽、合作
    p_min INT NOT NULL,
    p_max INT NOT NULL,
    duration_mins INT NOT NULL,
    location_type VARCHAR(20) NOT NULL,           -- 室內、室外、室內/室外
    rules TEXT NOT NULL,
    precautions TEXT NULL,
    difficulty_label VARCHAR(30) NULL,
    age_group VARCHAR(50) NULL,
    created_by INT NULL,
    FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE SET NULL
);

-- 5. 遊戲變體表（支援原始既有變體如 V02，也支援主辦在活動中新增貼合需求的變體）
CREATE TABLE game_variants (
    variant_id INT AUTO_INCREMENT PRIMARY KEY,
    game_id INT NOT NULL,
    variant_code VARCHAR(20) NULL,                -- 如 V02
    v_name VARCHAR(120) NOT NULL,
    v_rules TEXT NULL,
    has_props TINYINT(1) NOT NULL DEFAULT 0,      -- 變體屬性標籤：有無道具 (0: 無, 1: 有)
    prop_summary VARCHAR(255) NULL,               -- 變體道具摘要
    created_by INT NULL,
    FOREIGN KEY (game_id) REFERENCES games(game_id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE SET NULL
);

-- 6. 道具主檔與遊戲道具關聯（3NF 多對多，供摺疊展開看詳細道具與活動頁使用）
CREATE TABLE props (
    prop_id INT AUTO_INCREMENT PRIMARY KEY,
    prop_name VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE game_props (
    game_id INT NOT NULL,
    prop_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    prop_note VARCHAR(150) NULL,
    PRIMARY KEY (game_id, prop_id),
    FOREIGN KEY (game_id) REFERENCES games(game_id) ON DELETE CASCADE,
    FOREIGN KEY (prop_id) REFERENCES props(prop_id) ON DELETE CASCADE
);

-- 7. 活動主檔（支援公開／私人、私人密鑰、場地與人數時間條件，方便依活動推薦遊戲）
CREATE TABLE events (
    event_id INT AUTO_INCREMENT PRIMARY KEY,
    organizer_id INT NOT NULL,
    e_name VARCHAR(150) NOT NULL,
    e_date DATE NOT NULL,
    e_p_num INT NOT NULL,
    target_duration_mins INT NOT NULL DEFAULT 15,
    location_type VARCHAR(20) NOT NULL DEFAULT '室內',
    visibility ENUM('public', 'private') NOT NULL DEFAULT 'public',
    access_key VARCHAR(64) NULL,                  -- 私人活動密鑰
    description TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (organizer_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- 8. 活動與遊戲對應表（一活動多遊戲、一遊戲多活動，可選變體與排序）
CREATE TABLE event_games (
    event_game_id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    game_id INT NOT NULL,
    variant_id INT NULL,
    play_order INT NOT NULL DEFAULT 1,
    UNIQUE KEY uq_event_game_order (event_id, play_order),
    FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    FOREIGN KEY (game_id) REFERENCES games(game_id) ON DELETE CASCADE,
    FOREIGN KEY (variant_id) REFERENCES game_variants(variant_id) ON DELETE SET NULL
);

-- 9. 活動專屬道具明細（支援活動頁顯示遊戲所需道具，並可針對該活動新增/修改/刪除道具）
CREATE TABLE event_game_props (
    event_game_prop_id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    game_id INT NOT NULL,
    prop_name VARCHAR(100) NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    note VARCHAR(150) NULL,
    FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    FOREIGN KEY (game_id) REFERENCES games(game_id) ON DELETE CASCADE
);

-- 10. 活動報名／參與人關聯表
CREATE TABLE event_participants (
    event_id INT NOT NULL,
    participant_id INT NOT NULL,
    joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (event_id, participant_id),
    FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    FOREIGN KEY (participant_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- 11. 評分表（支援活動評分「保底」與單一遊戲評分「理想」，主辦與參加人皆可填寫）
CREATE TABLE ratings (
    rating_id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    game_id INT NULL,                             -- NULL 代表「整個活動的評分」；有值代表「該活動中某遊戲的評分」
    reviewer_id INT NOT NULL,
    reviewer_role ENUM('organizer', 'participant') NOT NULL,
    score TINYINT NOT NULL CHECK (score BETWEEN 1 AND 5),
    comment TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_review_target (event_id, game_id, reviewer_id),
    FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    FOREIGN KEY (game_id) REFERENCES games(game_id) ON DELETE CASCADE,
    FOREIGN KEY (reviewer_id) REFERENCES users(user_id) ON DELETE CASCADE
);

## 修正
USE party_game_system;

-- 1. 修改 pending_registrations：允許同 email 註冊不同 role，但同 email + 同 role 不可重複
ALTER TABLE pending_registrations
  DROP INDEX uq_pending_email,
  ADD UNIQUE KEY uq_pending_email_role (email, role);

-- 2. 修改 users：移除 email 單欄 UNIQUE，改為 (email, role) 複合唯一
-- 先查詢 users 上 email 的索引名稱（通常叫 email 或 uq_users_email）：
-- SHOW INDEX FROM users;
ALTER TABLE users
  DROP INDEX email,
  ADD UNIQUE KEY uq_users_email_role (email, role);
