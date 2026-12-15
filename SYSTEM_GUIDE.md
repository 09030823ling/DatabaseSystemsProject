# PARTY LAB 資料庫網頁系統說明

本文依目前專案程式整理 PARTY LAB 的架構、頁面功能、主要資料表及互動功能的程式位置。
## 1. 系統簡介

PARTY LAB 是以 PHP、MySQL/MariaDB、HTML、CSS 及少量原生 JavaScript 製作的團康遊戲圖鑑與活動管理網站。使用者可以依活動條件尋找遊戲；主辦者可以建立活動、安排遊戲及管理道具；參加者可以查詢活動、報名及留下活動或遊戲評分。

網站採用 PHP 模板搭配單一入口的方式運作，並非使用前端 SPA 框架。頁面大多透過一般 GET/POST 表單送出；資料由 PHP 伺服器端查詢或更新 MySQL，JavaScript 主要負責不需立即往返伺服器的介面互動。

## 2. 網頁請求與資料流程

```text
瀏覽器
  └─ index.php?page=games|events|join|ratings|stats
       ├─ includes/bootstrap.php       Session、CSRF、DB 連線、Schema 初始化
       ├─ includes/domain.php          共用領域函式及資料相容處理
       ├─ includes/email_verification.php 驗證信與重設密碼連結
       ├─ includes/actions.php          處理 POST 表單及資料異動
       ├─ includes/router.php           白名單路由及頁面模式限制
       └─ views/
            ├─ layout/top.php           共用頁首、導覽及登入狀態
            ├─ pages/{page}.php         各功能頁面及資料顯示
            ├─ partials/auth-modal.php  登入、註冊、驗證及重設密碼表單
            └─ layout/footer.php        共用頁尾及前端互動 JavaScript
```

1. 網址的 `page` 參數選擇頁面；未提供時預設進入遊戲圖鑑。路由只允許 `games`、`events`、`join`、`ratings`、`stats`。
2. `bootstrap.php` 啟動 Session、建立 CSRF token、檢查 POST 請求中的 token，然後連接資料庫。
3. POST 請求由 `actions.php` 依表單按鈕名稱處理；需要改動多筆關聯資料的操作會使用交易。
4. 頁面模板讀取資料庫結果並輸出 HTML。成功或失敗的操作訊息由共用頁首顯示。
5. 瀏覽器端 JavaScript 處理遊戲搜尋、收藏篩選、卡片／列表切換、登入視窗切換及拖曳排序；真正的資料更新仍由伺服器執行。

## 3. 使用者角色及頁面

### 主辦模式

- 建立、修改及刪除自己建立的活動。
- 建立與編輯自己建立的遊戲及遊戲變體。
- 把遊戲及指定版本加入活動，調整遊戲順序。
- 管理活動所需道具、數量、備註及參加名單。
- 公開或私人活動可切換；私人活動以系統產生的六碼英文字母密鑰供查詢。

### 參加者模式

- 瀏覽遊戲圖鑑及公開活動。
- 以私人活動密鑰或主辦者名稱查詢私人活動。
- 報名活動、取消報名及查看個人活動紀錄。
- 對活動及遊戲評分、留言。

主辦帳號可在主辦／參加者模式間切換；參加者頁面 `join`、`ratings` 需要登入且處於參加者模式。這些限制由 `includes/router.php` 與表單處理程式共同執行。

## 4. 主要網頁互動與對應程式碼

| 網頁功能／互動 | 使用者操作與系統行為 | 畫面程式碼 | 伺服器處理 |
|---|---|---|---|
| 登入與註冊 | 在對話視窗切換登入、註冊；註冊時選擇主辦或參加者身分。密碼以雜湊方式存放，註冊後須完成 Email 驗證才能登入。 | [`views/partials/auth-modal.php`](views/partials/auth-modal.php) | [`includes/actions.php` 登入及註冊處理](includes/actions.php#L22) |
| 重寄驗證信 | 登入視窗可展開重寄表單；需提供帳號與密碼。驗證連結有效時間為 30 分鐘，使用後失效。 | [`views/partials/auth-modal.php`](views/partials/auth-modal.php) | [`includes/domain.php` token 與寄信流程](includes/domain.php#L9)、[`includes/email_verification.php`](includes/email_verification.php) |
| 忘記／重設密碼 | 輸入註冊 Email 申請連結；重設頁要求新密碼至少 8 個字元並再次確認。重設連結有效 30 分鐘且只能使用一次。 | [`views/partials/auth-modal.php`](views/partials/auth-modal.php) | [`includes/actions.php` 忘記與重設密碼處理](includes/actions.php#L22)、[`includes/domain.php` 重設 token](includes/domain.php#L37)、[`includes/email_verification.php`](includes/email_verification.php) |
| 切換主辦／參加者模式 | 主辦帳號透過頁首下拉選單切換模式；此操作不會更換登入帳號。 | [`views/layout/top.php`](views/layout/top.php) | [`includes/actions.php` 模式切換](includes/actions.php#L4) |
| 遊戲圖鑑篩選 | 可選活動、人數、道具需求及推薦數量。選活動時依活動人數把符合人數範圍的遊戲優先排序，另外顯示推薦排名。 | [`views/pages/games.php` 篩選表單與推薦](views/pages/games.php#L35) | GET 篩選及推薦 SQL 位於 [`views/pages/games.php`](views/pages/games.php#L130) |
| 遊戲即時搜尋、收藏篩選、檢視模式 | 搜尋遊戲卡片文字；勾選「只看收藏」；切換卡片或列表檢視。這些是瀏覽器端篩選，不會寫入資料庫。 | [`views/pages/games.php` 工具列](views/pages/games.php#L179) | [`views/layout/footer.php` 搜尋及檢視切換](views/layout/footer.php#L6) |
| 遊戲推薦分數 | 對指定活動，依人數符合度、時長接近程度、場地及平均評分計分；沒有評分時以 3 分作為推薦計算的預設值。推薦數量限制在 1 至 10 筆，畫面選項提供前 3、5、10 名。 | [`views/pages/games.php` 推薦 SQL 與呈現](views/pages/games.php#L161) | 推薦分數在此頁 SQL 中計算，不是瀏覽器端另行計分。 |
| 新增遊戲／變體 | 主辦者可輸入遊戲分類、人數範圍、時間、場地、規則；變體可設定名稱、規則及是否需要道具。遊戲與變體編輯／刪除僅允許建立者操作。 | [`views/pages/games.php` 新增表單](views/pages/games.php#L75) | [`includes/actions.php` 遊戲及變體異動](includes/actions.php#L504)、[`includes/actions.php` 遊戲新增與編輯](includes/actions.php#L714) |
| 收藏遊戲 | 已登入者按收藏按鈕加入收藏，再次按下則取消。 | [`views/pages/games.php` 收藏按鈕](views/pages/games.php#L304) | [`includes/actions.php` 收藏切換](includes/actions.php#L691) |
| 建立／編輯活動 | 主辦者填活動名稱、日期、預計人數、目標時長、場地及公開狀態。私人活動會產生六碼英文字母密鑰；修改活動必須是該活動的主辦者。 | [`views/pages/events.php` 活動表單](views/pages/events.php#L27) | [`includes/actions.php` 建立與編輯活動](includes/actions.php#L187) |
| 將遊戲排入活動／選擇版本 | 從圖鑑選活動及原版或變體加入；新增項目排在最後。版本若需要道具，系統會同步該遊戲所需道具至活動道具清單。 | [`views/pages/games.php` 加入活動表單](views/pages/games.php#L258) | [`includes/actions.php` 加入活動遊戲](includes/actions.php#L400)、[`includes/domain.php` 道具同步](includes/domain.php#L173) |
| 拖曳活動遊戲排序 | 主辦者拖曳遊戲卡片，畫面即時更新序號；按「儲存遊戲順序」才送出。伺服器會確認是本人活動、提交清單與資料庫現有遊戲完全一致且沒有重複，再以交易寫入連續序號。 | [`views/pages/events.php` 排序表單及卡片](views/pages/events.php#L136)、[`views/layout/footer.php` Pointer Events 拖曳](views/layout/footer.php#L12) | [`includes/actions.php` 排序驗證及交易](includes/actions.php#L342) |
| 活動道具管理 | 新增道具並指定活動內遊戲，編輯數量及備註，或刪除道具。安排遊戲或變更版本時，程式會嘗試同步所需道具。 | [`views/pages/events.php` 道具清單與表單](views/pages/events.php#L201) | [`includes/actions.php` 道具增刪改](includes/actions.php#L529)、[`includes/domain.php` 道具同步](includes/domain.php#L173) |
| 查詢及報名活動 | 公開活動直接列出；私人活動可輸入密鑰，或以主辦者名稱搜尋。登入且使用參加者模式者可報名；個人紀錄分成未來活動及已結束活動，可取消未來活動報名。 | [`views/pages/join.php`](views/pages/join.php) | [`includes/actions.php` 報名及取消報名](includes/actions.php#L313)、[`includes/actions.php` 離開活動](includes/actions.php#L849) |
| 活動及遊戲評分 | 對活動或該活動安排的遊戲選擇 1–5 分並留言；重複提交會更新該使用者原有評分。畫面會顯示平均分及評分筆數，也可刪除自己的評分。 | [`views/pages/ratings.php`](views/pages/ratings.php) | [`includes/actions.php` 活動與遊戲評分](includes/actions.php#L611)、[`includes/actions.php` 評分刪除](includes/actions.php#L837) |
| 數據統計 | 顯示公開活動報名及評分、遊戲分數分析、熱門遊戲 TOP 10。私人活動不納入這些統計。 | [`views/pages/stats.php`](views/pages/stats.php#L1) | 使用 SQL 聚合、分組及公開活動條件，查詢亦位於該頁。 |
| 舊統計網址 | 舊入口直接以 HTTP 302 轉址到新統計頁。 | [`party_lab_stats.php`](party_lab_stats.php) | 轉址目標為 `index.php?page=stats`。 |

### 推薦分數如何計算

目前程式的推薦 SQL 以以下項目加總：

- 人數介於遊戲最少及最多人數之間：50 分。
- 遊戲時間與活動目標時長相差 5 分鐘以內：25 分；相差 15 分鐘以內：10 分。
- 遊戲場地符合活動場地，或遊戲標示為「室內/室外」：15 分。
- 遊戲平均評分乘以 2；尚無評分時以 3.0 作推薦計算。

依推薦分數、平均評分及遊戲編號排序。一般圖鑑的人數篩選與道具篩選則是另一組條件，不應和上述推薦分數混為一談。

## 5. 程式檔案目錄

### 根目錄

| 檔案 | 用途 |
|---|---|
| [`index.php`](index.php) | 網站唯一主要入口；載入共用模組、路由、頁首、指定頁面、登入視窗及頁尾，完成後關閉資料庫連線。 |
| [`auth_schema.php`](auth_schema.php) | 檢查會員 Email 驗證欄位並建立 Email 驗證、密碼重設 token 資料表；也校正 token 表 `user_id` 欄位排序規則。不是完整應用資料庫建表檔。 |
| [`mailer.php`](mailer.php) | 整合 SMTP 設定及 PHPMailer；負責寄送 HTML 與純文字郵件。 |
| [`party_lab_stats.php`](party_lab_stats.php) | 舊統計頁網址的轉址相容入口。 |
| [`config.local.php`](config.local.php) | 本機郵件設定；含敏感設定時不可貼入文件或提交 Git。該檔由 `.gitignore` 排除，`.htaccess` 也禁止透過網站直接存取。本文不記錄其設定值。 |
| [`.htaccess`](.htaccess) | Apache 存取限制；阻止瀏覽器直接讀取本機郵件設定檔。 |
| [`.gitignore`](.gitignore) | 排除本機設定檔，降低將憑證加入版本控制的風險。 |
| [`README.md`](README.md) | 專案既有的快速說明及開發／資料庫備註。 |

### `includes/`：伺服器共用程式

| 檔案 | 用途 |
|---|---|
| [`includes/bootstrap.php`](includes/bootstrap.php) | 設定錯誤顯示與記錄、啟動安全 Session、建立 CSRF token 並驗證 POST、建立 MySQLi 連線及 `utf8mb4` 字元集；呼叫帳號 Schema 初始化，處理登出及共用頁面狀態。 |
| [`includes/domain.php`](includes/domain.php) | 共用領域操作：寄驗證／重設密碼信、建立及雜湊 token、綁定主辦資料、產生資料編號、確認活動擁有權、同步遊戲道具、整理遊戲順序及確保私人活動密鑰唯一。 |
| [`includes/email_verification.php`](includes/email_verification.php) | 處理 Email 驗證與密碼重設網址中的 token；檢查 token 是否有效、過期或使用過，並更新會員／token 狀態。 |
| [`includes/actions.php`](includes/actions.php) | 集中處理表單 POST，包括帳號、活動、報名、遊戲、變體、道具、收藏與評分操作；多數資料異動使用 MySQLi prepared statements。 |
| [`includes/router.php`](includes/router.php) | 驗證頁面名稱白名單，並限制 `join`、`ratings` 只供已登入的參加者模式使用。 |

### `views/`：HTML/PHP 畫面模板

| 檔案 | 用途 |
|---|---|
| [`views/layout/top.php`](views/layout/top.php) | HTML 頁首、主導覽、登入者資訊、主辦模式切換、登出按鈕及共用通知訊息。 |
| [`views/layout/footer.php`](views/layout/footer.php) | 共用頁尾與頁面 JavaScript：遊戲搜尋、收藏篩選、顯示模式切換、拖曳排序及登入視窗分頁切換。 |
| [`views/partials/auth-modal.php`](views/partials/auth-modal.php) | 登入、註冊、重寄驗證信、忘記密碼及重設密碼表單。 |
| [`views/pages/games.php`](views/pages/games.php) | 遊戲圖鑑、搜尋篩選、推薦計分、規則及變體顯示、遊戲／變體維護、收藏與加入活動表單。 |
| [`views/pages/events.php`](views/pages/events.php) | 活動總覽及主辦管理：活動欄位、遊戲清單及排序、版本編輯、道具及參加名單。 |
| [`views/pages/join.php`](views/pages/join.php) | 公開／私人活動查詢、報名／取消報名及個人未來／過往活動紀錄。 |
| [`views/pages/ratings.php`](views/pages/ratings.php) | 活動及遊戲評分表單、平均分數、留言及個人評分刪除介面。 |
| [`views/pages/stats.php`](views/pages/stats.php) | 公開活動統計、報名及評分數、遊戲評分分析及熱門遊戲排行。 |

### `assets/`：樣式

| 檔案 | 用途 |
|---|---|
| [`assets/app.css`](assets/app.css) | 主網站目前載入的樣式；定義色彩、導覽、版面、表單、遊戲卡片、活動排序清單、統計頁及響應式樣式。由 `views/layout/top.php` 載入。 |
| [`assets/style.css`](assets/style.css) | 另一套樣式檔；目前共用頁首載入的是 `app.css`，此檔不屬於當前頁面主要樣式流程。 |

### `PHPMailer/`：郵件依賴程式庫

| 檔案 | 用途 |
|---|---|
| [`PHPMailer/PHPMailer.php`](PHPMailer/PHPMailer.php) | 郵件物件、郵件內容及寄送流程；由 `mailer.php` 載入。 |
| [`PHPMailer/SMTP.php`](PHPMailer/SMTP.php) | SMTP 連線、驗證及郵件傳輸實作。 |
| [`PHPMailer/Exception.php`](PHPMailer/Exception.php) | PHPMailer 專用例外類別。 |

這些是專案所附的第三方函式庫，不是 PARTY LAB 自己的業務頁面。

### SQL、圖片及其他靜態檔案

| 檔案 | 用途 |
|---|---|
| [`sql/test_events.sql`](sql/test_events.sql) | 範例活動及遊戲安排資料，可用於測試；不是完整資料庫 Schema。執行前需選擇應用資料庫，並確認 SQL 中的主辦者編號存在。 |
| [`favicon.ico`](favicon.ico) | 靜態圖示檔，不包含業務邏輯。 |
| `img/module_table_top.png`、`img/module_table_bottom.png` | 靜態圖片，不是 PHP 程式；目前應用程式主要流程未引用這些檔案。 |

## 6. 資料庫用途與關聯概念

本系統使用 MySQL 或 MariaDB，PHP 透過 `mysqli` 連線。主要業務資料表需先由既有資料庫建立；程式啟動時會做部分相容性初始化，但不會自動建立整套應用資料庫。

| 資料表 | 用途 |
|---|---|
| `member` | 登入帳號、密碼雜湊、Email、角色及 Email 驗證時間。 |
| `organizer` | 主辦者資料；活動的 `o_id` 關聯到主辦者，帳號透過 `user_id` 綁定。 |
| `event` | 活動名稱、日期、預計人數、場地、目標時長、公開狀態及私人密鑰。 |
| `game` | 遊戲名稱、分類、人數範圍、時間、場地、規則、注意事項及建立者。 |
| `game_variant` | 遊戲的替代玩法、規則、是否需要道具及建立者。 |
| `event_game` | 活動與遊戲的多對多安排，另記錄使用的版本及遊戲順序。 |
| `prop` | 共用道具名稱及識別編號。 |
| `game_prop` | 遊戲與其所需道具的多對多關聯。 |
| `event_prop` | 活動實際準備的道具、適用遊戲、數量及備註。 |
| `participant` | 會員與活動的報名關聯。 |
| `game_favorite` | 會員收藏遊戲的關聯。 |
| `event_rating` | 會員對活動的分數及文字回饋。 |
| `game_rating` | 會員對遊戲的分數及文字回饋，可關聯活動。 |
| `email_verification_tokens` | Email 驗證 token 雜湊、有效期限及使用狀態。 |
| `password_reset_tokens` | 密碼重設 token 雜湊、有效期限及使用狀態。 |

主要關聯可以概括為：

```text
member ──< participant >── event ──< event_game >── game ──< game_variant
  ├──< game_favorite >───────────────────────────────┘
  ├──< event_rating >──────── event
  └──< game_rating >───────────────────────────────── game

game ──< game_prop >── prop
event ──< event_prop >── game
organizer ──< event
```

執行 `auth_schema.php` 時會檢查／補上 `member.email_verified_at`，並建立兩種帳號 token 表。`domain.php` 另會檢查遊戲建立者欄位及活動密鑰唯一索引。執行這些初始化的資料庫使用者需要相應的 `CREATE`、`ALTER`、索引及資料讀寫權限；正式套用前應備份資料庫。

## 7. 安全與資料處理重點

- `bootstrap.php` 對 POST 表單驗證 Session CSRF token；表單模板包含相對應隱藏欄位。
- 使用 `password_hash()`／`password_verify()` 管理密碼；驗證與重設連結以隨機 token 發送，資料庫保存 token 的雜湊值，並設期限及使用狀態。
- Session cookie 設定 `httponly`、`samesite`，HTTPS 環境會設定 `secure`；登入時重新產生 Session ID。
- 資料異動大多透過 prepared statements 綁定參數。模板通常以 `htmlspecialchars()` 輸出使用者或資料庫內容。
- 活動編輯、遊戲編輯及排序會檢查登入角色、建立者或活動所有權；不能只依賴畫面是否顯示按鈕。
- `.htaccess` 阻擋直接讀取本機郵件設定，`.gitignore` 排除該設定檔。環境設定與郵件憑證不應放入本說明或版本控制。

## 8. 執行環境與目前限制

- 需要可執行 PHP 的 Apache 網站伺服器，以及 MySQL/MariaDB；PHP 需要啟用 `mysqli`。
- 資料庫連線由 `DB_HOST`、`DB_USER`、`DB_PASS`、`DB_NAME` 環境變數提供；若未設定，程式使用本機開發預設值。正式環境應明確設定安全的資料庫帳號與密碼。
- Email 功能需設定 SMTP 主機、連接埠、寄件帳號與密碼；`mailer.php` 會讀取環境變數及本機設定檔。
- `sql/test_events.sql` 僅提供測試活動資料，不含完整會員、遊戲、活動等主資料表建立語法。部署前需取得相符版本的完整資料庫 Schema／資料。
- `assets/style.css`、部分圖片是靜態或舊版資源，不等同於目前功能模組；刪除前仍應確認是否有其他部署頁面引用。
- XAMPP 原始的 `dashboard/`、`xampp/`、`applications.html`、`bitnami.css` 等安裝附帶資源不在本系統程式說明範圍內，也不應因為本文件而移除。
