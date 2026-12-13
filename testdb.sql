-- PARTY LAB 團康遊戲推薦與活動策劃系統（整合版：本地版 + GitHub 版功能，郵件驗證尚未整合）
-- 資料庫：testdb，PHP + MariaDB，XAMPP 環境
-- 匯入方式：phpMyAdmin -> 選 testdb（沒有就先建立）-> 匯入 -> 選這個檔案
-- 注意：先匯入這個檔案，再把 index.php 放到 htdocs 執行。

CREATE DATABASE IF NOT EXISTS `testdb` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `testdb`;

-- 1. 會員資料表：註冊時分 主辦 / 參加 兩種角色
CREATE TABLE IF NOT EXISTS `member` (
  `user_id` VARCHAR(30) NOT NULL,
  `password` VARCHAR(255) NOT NULL, -- 整合 GitHub 版：存 password_hash 雜湊，不存明文
  `gmail` VARCHAR(100) NOT NULL,
  `role` ENUM('organizer','participant') NOT NULL DEFAULT 'participant',
  PRIMARY KEY (`user_id`)
);

INSERT IGNORE INTO `member` (`user_id`, `password`, `gmail`, `role`) VALUES
('user01', '$2y$10$kiqCzMzRqB2Rg/VvDIdDqeIMzX8ZAybTv0IjS1fC9KfgFXJw8z7Ti', 'user01@gmail.com', 'organizer'),
('user02', '$2y$10$Evab4ra4I8.XRjYQBPa1S.qDiNvOoHo9INy0jVxbIG.F1MyW3zqpS', 'user02@gmail.com', 'participant'),
('user03', '$2y$10$E56GrQDOeh/rzAoE9aoe4ecB3ATtqJl.C3mGXaa304R2Q1tavtQ2y', 'user03@gmail.com', 'participant'),
('user04', '$2y$10$DDWX22cZxlfu5Wsx0EjhFuws2idECc7vdxsaXIEGQdbjWW2lbkEdC', 'user04@gmail.com', 'participant'),
('user05', '$2y$10$dgRkRmaqgxcMIVaiZKw4R.Kee3gD94.EwGSfVhmwwoxhlb2SlSf82', 'user05@gmail.com', 'participant');

-- 2. 主辦方資料表：一個主辦帳號對應一筆 organizer，o_id 預設就是 user_id
CREATE TABLE IF NOT EXISTS `organizer` (
  `o_id` VARCHAR(20) NOT NULL,
  `o_name` VARCHAR(50) NOT NULL,
  `user_id` VARCHAR(30) NULL,
  PRIMARY KEY (`o_id`),
  FOREIGN KEY (`user_id`) REFERENCES `member` (`user_id`) ON DELETE SET NULL
);

INSERT IGNORE INTO `organizer` (`o_id`, `o_name`, `user_id`) VALUES
('O01', '組長01', 'user01');

-- 3. 活動資料表：公開 / 私人，私人活動用 secret_key（密鑰）找
CREATE TABLE IF NOT EXISTS `event` (
  `e_id` VARCHAR(20) NOT NULL,
  `e_name` VARCHAR(100) NOT NULL,
  `e_date` DATE NOT NULL,
  `e_p_num` INT NOT NULL,
  `o_id` VARCHAR(20) NOT NULL,
  `is_public` TINYINT(1) NOT NULL DEFAULT 1,
  `secret_key` VARCHAR(20) NULL,
  `target_duration_mins` INT NOT NULL DEFAULT 15, -- 整合 GitHub 版：推薦計分用目標時長
  `location_type` VARCHAR(20) NOT NULL DEFAULT '室內', -- 整合 GitHub 版：推薦計分用場地
  PRIMARY KEY (`e_id`),
  FOREIGN KEY (`o_id`) REFERENCES `organizer` (`o_id`) ON DELETE CASCADE
);

INSERT IGNORE INTO `event` (`e_id`, `e_name`, `e_date`, `e_p_num`, `o_id`, `is_public`, `secret_key`, `target_duration_mins`, `location_type`) VALUES
('E01', '大一迎新', '2026-12-12', 30, 'O01', 1, NULL, 15, '室內'),
('E02', '宿舍聖誕夜', '2026-12-25', 4, 'O01', 0, '1225', 30, '室內');

-- 4. 參與人資料表：參加人自己報名參加活動後產生，user_id 連到 member
-- p_id 仍是主鍵，報名時會用 user_id-活動編號 當 p_id，避免同一人參加兩場活動時 p_id 重複
CREATE TABLE IF NOT EXISTS `participant` (
  `p_id` VARCHAR(20) NOT NULL,
  `p_name` VARCHAR(50) NOT NULL,
  `e_id` VARCHAR(20) NOT NULL,
  `user_id` VARCHAR(30) NULL,
  PRIMARY KEY (`p_id`),
  UNIQUE KEY `uniq_event_user` (`e_id`, `user_id`),
  FOREIGN KEY (`e_id`) REFERENCES `event` (`e_id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `member` (`user_id`) ON DELETE CASCADE
);

INSERT IGNORE INTO `participant` (`p_id`, `p_name`, `e_id`, `user_id`) VALUES
('P01', '林一', 'E01', NULL),
('P02', '王一', 'E01', NULL),
('P03', '張一', 'E01', NULL),
('P04', '李一', 'E02', NULL),
('P05', '陳一', 'E02', NULL);

-- 5. 遊戲資料表 (game)
CREATE TABLE IF NOT EXISTS `game` (
  `g_id` VARCHAR(20) NOT NULL,
  `g_name` VARCHAR(100) NOT NULL,
  `category` VARCHAR(30) NOT NULL,
  `p_min` INT NOT NULL,
  `p_max` INT NOT NULL,
  `time` INT NOT NULL,
  `location_type` VARCHAR(20) NOT NULL,
  `stars` INT NOT NULL,
  `age` VARCHAR(20) NOT NULL,
  `rules` TEXT NOT NULL,
  `ps` VARCHAR(255),
  PRIMARY KEY (`g_id`)
);

INSERT IGNORE INTO `game` (`g_id`, `g_name`, `category`, `p_min`, `p_max`, `time`, `location_type`, `stars`, `age`, `rules`, `ps`) VALUES
('G01', '大風吹（職業進階版）', '破冰', 15, 50, 15, '室內/室外', 1, '全齡', '圍成一圈，鬼喊出條件，符合條件者必須起身換位子，沒搶到座位的人當下一輪鬼。', '注意奔跑安全'),
('G02', '人體賓果', '破冰', 10, 40, 20, '室內', 2, '12歲以上', '每人發一張九宮格紙，尋找符合格子特徵的夥伴簽名，先連成三條線者獲勝。', '需準備紙筆'),
('G03', '比手畫腳接力賽', '團隊競賽', 6, 20, 20, '室內', 2, '全齡', '每組輪流派人看題目卡，只能用肢體動作提示隊友猜出詞彙。', '需準備題目卡'),
('G04', '海龜湯', '邏輯推理', 4, 12, 30, '室內', 3, '15歲以上', '主持人唸出離奇故事湯面，參與者輪流提出只能回答「是/否/無關」的問題還原真相。', '完全免道具，適合小團體'),
('G05', '終極密碼', '暖場', 5, 25, 10, '室內/室外', 1, '全齡', '設定 1~100 密碼，大家輪流猜數字縮小範圍，猜中密碼者輸', '完全免道具'),
('G06', '支援前線', '大型團康', 20, 60, 25, '室外/大禮堂', 2, '全齡', '分組競賽，主持人喊出指定物品（如三支眼鏡、兩雙不同顏色襪子），最快集齊者得分。', '場地需寬敞');

-- 6. 遊戲變體資料表 (game_variant)：has_prop 標記這個變體有沒有道具
CREATE TABLE IF NOT EXISTS `game_variant` (
  `v_id` VARCHAR(20) NOT NULL,
  `v_name` VARCHAR(100) NOT NULL,
  `v_rules` TEXT NOT NULL,
  `g_id` VARCHAR(20) NOT NULL,
  `has_prop` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`v_id`),
  FOREIGN KEY (`g_id`) REFERENCES `game` (`g_id`) ON DELETE CASCADE
);

INSERT IGNORE INTO `game_variant` (`v_id`, `v_name`, `v_rules`, `g_id`, `has_prop`) VALUES
('V01', '終極密碼（肢體懲罰版）', '沿用 1~100 猜數字規則，但猜中密碼者必須抽取一張肢體動作卡（如單腳站立 10 秒、學動物叫）才能過關。', 'G05', 1),
('V02', '大風吹（英語單字版）', '鬼不能說中文條件，必須用英文喊出特徵（如 "Everyone wearing glasses!"），適合外語營或國際交流活動。', 'G01', 0),
('V03', '海龜湯（限時搶答計分版）', '每題限時 10 分鐘，參與者發問次數上限 15 題，最先完整拼湊出湯底真相者獲得 3 分。', 'G04', 0);

-- 7. 道具資料表 (prop) 與 遊戲道具關聯表 (game_prop)
-- Prop 頁已刪除，道具改在活動頁管理、顯示，資料表本身保留，因為遊戲和活動都要用到。
CREATE TABLE IF NOT EXISTS `prop` (
  `prop_id` VARCHAR(20) NOT NULL,
  `prop_name` VARCHAR(50) NOT NULL,
  PRIMARY KEY (`prop_id`)
);

CREATE TABLE IF NOT EXISTS `game_prop` (
  `g_id` VARCHAR(20) NOT NULL,
  `prop_id` VARCHAR(20) NOT NULL,
  PRIMARY KEY (`g_id`, `prop_id`),
  FOREIGN KEY (`g_id`) REFERENCES `game` (`g_id`) ON DELETE CASCADE,
  FOREIGN KEY (`prop_id`) REFERENCES `prop` (`prop_id`) ON DELETE CASCADE
);

INSERT IGNORE INTO `prop` (`prop_id`, `prop_name`) VALUES
('PR01', '椅子（比人數少一張）'),
('PR02', '紙與筆'),
('PR03', '題目字卡');

INSERT IGNORE INTO `game_prop` (`g_id`, `prop_id`) VALUES
('G01', 'PR01'),
('G02', 'PR02'),
('G03', 'PR03');

-- 8. 活動選擇遊戲紀錄表 (event_game)
CREATE TABLE IF NOT EXISTS `event_game` (
  `e_id` VARCHAR(20) NOT NULL,
  `g_id` VARCHAR(20) NOT NULL,
  `v_id` VARCHAR(20) NULL, -- 整合 GitHub 版：這場活動選用的變體（可不選）
  `play_order` INT NOT NULL DEFAULT 1, -- 整合 GitHub 版：遊玩順序
  PRIMARY KEY (`e_id`, `g_id`),
  FOREIGN KEY (`e_id`) REFERENCES `event` (`e_id`) ON DELETE CASCADE,
  FOREIGN KEY (`g_id`) REFERENCES `game` (`g_id`) ON DELETE CASCADE,
  FOREIGN KEY (`v_id`) REFERENCES `game_variant` (`v_id`) ON DELETE SET NULL
);

INSERT IGNORE INTO `event_game` (`e_id`, `g_id`, `v_id`, `play_order`) VALUES
('E01', 'G01', 'V02', 1),
('E02', 'G04', 'V03', 1);

-- 8b. 活動道具表 (event_prop)：整合 GitHub 版 event_game_props 概念
-- 排遊戲進活動時，自動把遊戲預設道具複製進來，數量/備註可在活動頁修改。
CREATE TABLE IF NOT EXISTS `event_prop` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `e_id` VARCHAR(20) NOT NULL,
  `g_id` VARCHAR(20) NOT NULL,
  `prop_name` VARCHAR(50) NOT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `note` VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_event_prop` (`e_id`, `g_id`, `prop_name`),
  FOREIGN KEY (`e_id`) REFERENCES `event` (`e_id`) ON DELETE CASCADE,
  FOREIGN KEY (`g_id`) REFERENCES `game` (`g_id`) ON DELETE CASCADE
);

-- 講義寫法：逗號合併 + WHERE，把已安排遊戲的預設道具帶入活動道具
INSERT IGNORE INTO `event_prop` (`e_id`, `g_id`, `prop_name`, `quantity`, `note`)
SELECT eg.e_id, gp.g_id, p.prop_name, 1, ''
FROM event_game eg, game_prop gp, prop p
WHERE eg.g_id = gp.g_id AND gp.prop_id = p.prop_id;

-- 8c. 收藏遊戲表 (game_favorite)：整合 GitHub 版收藏概念，登入後可收藏
CREATE TABLE IF NOT EXISTS `game_favorite` (
  `user_id` VARCHAR(30) NOT NULL,
  `g_id` VARCHAR(20) NOT NULL,
  PRIMARY KEY (`user_id`, `g_id`),
  FOREIGN KEY (`user_id`) REFERENCES `member` (`user_id`) ON DELETE CASCADE,
  FOREIGN KEY (`g_id`) REFERENCES `game` (`g_id`) ON DELETE CASCADE
);

-- 9. 活動評分表 (event_rating)：保底，一定要做
-- 一個人對一場活動只能留一次評分，再評就是更新同一筆。
CREATE TABLE IF NOT EXISTS `event_rating` (
  `r_id` INT NOT NULL AUTO_INCREMENT,
  `e_id` VARCHAR(20) NOT NULL,
  `user_id` VARCHAR(30) NOT NULL,
  `score` INT NOT NULL,
  `comment` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`r_id`),
  UNIQUE KEY `uniq_event_rating` (`e_id`, `user_id`),
  FOREIGN KEY (`e_id`) REFERENCES `event` (`e_id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `member` (`user_id`) ON DELETE CASCADE
);

-- 10. 遊戲評分表 (game_rating)：理想，有做更好
-- 一個人對一場活動裡的一個遊戲只能留一次評分，再評就是更新同一筆。
CREATE TABLE IF NOT EXISTS `game_rating` (
  `r_id` INT NOT NULL AUTO_INCREMENT,
  `g_id` VARCHAR(20) NOT NULL,
  `e_id` VARCHAR(20) NULL,
  `user_id` VARCHAR(30) NOT NULL,
  `score` INT NOT NULL,
  `comment` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`r_id`),
  UNIQUE KEY `uniq_game_rating` (`g_id`, `user_id`, `e_id`),
  FOREIGN KEY (`g_id`) REFERENCES `game` (`g_id`) ON DELETE CASCADE,
  FOREIGN KEY (`e_id`) REFERENCES `event` (`e_id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `member` (`user_id`) ON DELETE CASCADE
);

-- 範例遊戲評分（讓推薦計分的「平均評分」一開始就有資料可看）
INSERT IGNORE INTO `game_rating` (`g_id`, `e_id`, `user_id`, `score`, `comment`) VALUES
('G01', 'E01', 'user02', 5, '氣氛很好'),
('G01', 'E01', 'user03', 4, '好玩'),
('G02', 'E01', 'user02', 4, '破冰效果不錯'),
('G04', 'E02', 'user04', 5, '小團體很適合'),
('G05', 'E02', 'user05', 3, '還可以');
