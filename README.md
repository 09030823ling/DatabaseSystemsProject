# PARTY LAB

PARTY LAB 是以 PHP、MySQL/MariaDB、HTML、CSS 與少量 JavaScript 建置的團康遊戲推薦、活動策劃及回饋系統。網站入口是 `index.php`。

## 功能一覽

- 遊戲圖鑑：依人數、道具需求及活動條件篩選遊戲；依人數、時長、場地與評分排序推薦；可收藏遊戲。
- 活動管理：主辦者建立、修改及刪除活動，安排遊戲及版本、調整遊戲順序、管理道具及查看參加者。
- 拖曳排序：主辦者可拖曳遊戲清單重新排序，再按「儲存遊戲順序」。儲存時伺服器會驗證活動擁有權及整份遊戲清單，並把順序正規化為 1、2、3……；新遊戲預設排在最後，移除遊戲後會重新編號。
- 活動報名：參加者可查詢公開活動、以六碼密鑰或主辦名稱尋找私人活動、報名或取消報名。
- 評分與統計：參加者可送出活動及遊戲評分；統計頁顯示公開活動的報名、評分及熱門遊戲資料。
- 帳號：支援註冊、登入、主辦／參加者模式切換、Email 驗證，以及只輸入原註冊 Email 即可找回帳號並重設密碼。

## 目錄與檔案說明

### 網站入口與設定

| 路徑 | 用途 |
|---|---|
| `index.php` | 前端控制器（front controller）：依序載入初始化、共用函式、Email 驗證、表單動作、路由，再載入版面與指定頁面。 |
| `config.local.php` | 本機郵件設定檔，由 `mailer.php` 載入。此檔包含私密設定，已排除版本控制並由 `.htaccess` 禁止瀏覽；不要把帳密貼進文件或提交 Git。 |
| `auth_schema.php` | `ensure_auth_schema()` 會檢查／新增 `member.email_verified_at`，並建立驗證與密碼重設 token 資料表。密碼重設流程由 `includes/domain.php`、`includes/actions.php` 與驗證連結處理模組提供。 |
| `mailer.php` | 讀取 SMTP 環境變數及 `config.local.php`，載入 PHPMailer，透過 SMTP 寄送 HTML 與純文字郵件。 |
| `party_lab_stats.php` | 舊統計網址的相容入口，以 HTTP 302 轉址到 `index.php?page=stats`。 |
| `.htaccess` | Apache 存取規則；拒絕直接讀取 `config.local.php`。 |
| `.gitignore` | 將本機 `config.local.php` 排除於 Git，避免提交郵件帳密等機密。 |
| `README.md` | 本專案功能、檔案、資料庫及常用語法說明。 |

### `includes/` 共用伺服器程式

| 路徑 | 用途 |
|---|---|
| `includes/bootstrap.php` | 啟動 Session、建立 CSRF token、驗證每次 POST 的 CSRF 欄位、建立 MySQLi 連線、載入郵件與帳號 Schema 初始化；處理登出及共用頁面狀態。 |
| `includes/domain.php` | 網站共用領域函式：寄驗證信、建立 token、主辦資料綁定、檢查活動擁有權、產生資料編號、同步遊戲道具、正規化遊戲順序，以及產生唯一私人活動密鑰。也會檢查 `created_by` 欄位和密鑰唯一索引。 |
| `includes/email_verification.php` | 驗證 `?verify_email=...` 連結、檢查 token 是否存在／過期／已使用，成功後更新會員驗證時間並標記 token 已使用。 |
| `includes/actions.php` | 集中處理表單 POST：登入、註冊、重寄驗證信、模式切換、活動／遊戲／道具管理、報名、收藏及評分。資料庫寫入使用 MySQLi prepared statements。 |
| `includes/router.php` | 白名單式頁面路由；未登入或未切換到參加者模式時，限制進入報名及評分頁。 |

### `views/` 畫面模板

| 路徑 | 用途 |
|---|---|
| `views/layout/top.php` | HTML 頁首、主導覽、登入者資訊、主辦／參加者模式切換及操作訊息。 |
| `views/layout/footer.php` | 共用頁尾及前端 JavaScript：遊戲圖鑑篩選、版面切換、登入視窗切換，以及活動遊戲清單的 Pointer Events 拖曳排序與排序表單送出。 |
| `views/partials/auth-modal.php` | 登入、註冊及重寄驗證信的對話視窗表單。 |
| `views/pages/games.php` | 遊戲圖鑑、搜尋篩選、推薦計分、遊戲／變體管理、收藏與加入活動表單。 |
| `views/pages/events.php` | 活動總覽及管理：活動表單、遊戲清單與拖曳排序、道具用途、參加名單。道具編號由系統產生，不會顯示給主辦者；用途以遊戲名稱呈現。 |
| `views/pages/join.php` | 公開／私人活動查詢、報名、取消報名及個人活動紀錄。 |
| `views/pages/ratings.php` | 活動與遊戲評分表單、評分清單與平均分數。 |
| `views/pages/stats.php` | 公開活動、報名人數、評分及熱門遊戲統計。 |

### `assets/` 樣式與前端程式

| 路徑 | 用途 |
|---|---|
| `assets/app.css` | 主網站樣式：色彩變數、版面、卡片、表單、手機版排版、活動遊戲清單及拖曳狀態。由 `views/layout/top.php` 載入。 |
| `assets/style.css` | 舊版／備用樣式；目前主網站頁首沒有載入此檔，實際畫面以 `app.css` 為準。 |

### `PHPMailer/` 郵件函式庫

| 路徑 | 用途 |
|---|---|
| `PHPMailer/PHPMailer.php` | PHPMailer 郵件建構、地址、內容及 SMTP 寄信流程。 |
| `PHPMailer/SMTP.php` | SMTP 連線、驗證及傳輸實作。 |
| `PHPMailer/Exception.php` | PHPMailer 專用例外類別。 |

這三個檔案由 `mailer.php` 使用。請保留函式庫檔案；不要將其與 PARTY LAB 自己的業務程式混為一談。

### XAMPP 附帶檔案

`dashboard/`、`xampp/`、`webalizer/`、`applications.html`、`bitnami.css` 等是 XAMPP 安裝附帶的首頁、說明或管理資源，不是 PARTY LAB 的頁面程式。除非確認 Apache、phpMyAdmin 或 XAMPP 不再需要，否則不要當成無用檔案刪除。`img/` 等靜態資料夾若未被目前 PHP/CSS 引用，也不代表可在未檢查用途前直接刪除。

## 頁面載入與資料流程

1. 瀏覽器請求 `index.php?page=...`。
2. `includes/bootstrap.php` 啟動 Session、驗證 POST 的 CSRF 欄位並連接資料庫。
3. `includes/domain.php`、`includes/email_verification.php`、`includes/actions.php` 處理共用函式、驗證連結及表單操作。
4. `includes/router.php` 檢查頁面名稱與模式權限。
5. `views/layout/top.php`、`views/pages/{page}.php`、登入視窗及 `views/layout/footer.php` 組合成完整頁面。
6. 表單以 GET 傳遞篩選條件，以 POST 執行資料修改；每個 POST 表單需附上 Session 的 `csrf` 欄位。
7. JavaScript 只負責不需重新載入的互動（例如拖曳時即時重排清單）；真正寫入順序仍由 PHP 端驗證後更新 MySQL。

## 資料庫使用

### 連線與初始化

- 使用 MySQL 或 MariaDB，PHP 端透過 `mysqli` 連線並設定 `utf8mb4`。
- 環境變數：`DB_HOST`、`DB_USER`、`DB_PASS`、`DB_NAME`；未設定時預設連線 `localhost`、`root`、空密碼、`testdb`。
- 專案目前沒有完整的應用資料庫 `.sql` 匯出檔。`member`、活動、遊戲及評分等主資料表須先存在並匯入既有資料；請勿把「程式會初始化驗證表」誤認為「程式會建立整個資料庫」。
- `sql/test_events.sql` 提供 5 筆公開／私人測試活動及遊戲安排。請在 phpMyAdmin 選擇應用資料庫後匯入；預設由 `o_id='linlin'` 的既有主辦者擁有，若該資料庫沒有此主辦者，請先將 SQL 中的 `linlin` 改為有效的 `organizer.o_id`。私人活動密鑰列於 SQL 檔尾端。
- 首次載入會執行必要的相容性 Schema 檢查及小型遷移：新增 `member.email_verified_at`、建立 token 表、補上 `game.created_by`／`game_variant.created_by`，並整理私人活動密鑰及建立 `event.secret_key` 唯一索引 `uq_event_secret_key`。
- 執行初始化的 MySQL 使用者需要相應的 `SELECT`、`INSERT`、`UPDATE`、`CREATE`、`ALTER` 及索引權限。執行可能變更舊資料的部署前，先備份資料庫。

### 主要資料表

| 資料表 | 用途與主要關聯 |
|---|---|
| `member` | 會員帳號、密碼雜湊、Email、角色及 Email 驗證時間。 |
| `organizer` | 主辦資料；`event.o_id` 指向主辦者。登入帳號與舊主辦資料以 `user_id` 綁定。 |
| `event` | 活動名稱、日期、人數、公開狀態、私人密鑰、場地與目標時長。 |
| `game` | 遊戲名稱、分類、人數範圍、時間、場地、規則及建立者。 |
| `game_variant` | 遊戲的變體規則及是否需要道具；連結至原版遊戲。 |
| `event_game` | 活動與遊戲的多對多安排，記錄版本及 `play_order`。每次儲存排序都驗證活動完整遊戲清單，並重編為從 1 開始的連續順序。 |
| `prop` | 共用道具名稱與系統內部編號。 |
| `game_prop` | 遊戲與預設道具的多對多關聯。 |
| `event_prop` | 活動實際準備的道具、對應遊戲、數量及備註。 |
| `participant` | 會員的活動報名資料；關聯活動與會員。 |
| `game_favorite` | 會員收藏的遊戲。 |
| `event_rating` | 會員對活動的評分與文字回饋。 |
| `game_rating` | 會員對遊戲的評分與文字回饋，可關聯活動。 |
| `email_verification_tokens` | Email 驗證 token 雜湊、有效期限及使用時間，由 `auth_schema.php` 建立。 |
| `password_reset_tokens` | 密碼重設 token 雜湊、有效期限及使用時間，由 `auth_schema.php` 建立。 |

資料庫結構以目前 PHP SQL 查詢及既有 `testdb` 為準；不同版本的舊資料可能有欄位差異，請先備份並檢查實際結構，不要只依此表格重建資料庫。

## 使用到的主要語法

### PHP

- `require`／`require_once`：載入共用模組及函式庫；`__DIR__` 讓檔案路徑以目前 PHP 檔案所在位置計算。
- `$_GET`、`$_POST`、`$_SESSION`、`$_SERVER`：讀取網址、表單、登入狀態及 HTTP 請求資料。
- `if`、`foreach`、`while`、函式及陣列：處理權限、表單流程、查詢結果及頁面模板。
- `??`、`??=`、`?:`：提供缺省值與空值處理。
- `htmlspecialchars()`：將資料庫或使用者輸出轉義為 HTML，降低 HTML 注入風險。
- `password_hash()`／`password_verify()`：儲存及驗證密碼雜湊，不以明文比較密碼。
- `random_bytes()`、`random_int()`、`hash()`：產生安全 token、私人活動密鑰及 token 雜湊。
- `header()`、`http_response_code()`、`session_start()`：處理轉址、HTTP 狀態碼及登入 Session。

### MySQL／SQL

- `SELECT`、`INSERT`、`UPDATE`、`DELETE`：讀取及修改資料；大量使用 `mysqli->prepare()`、`bind_param()` 綁定變數。
- `JOIN`、`LEFT JOIN`、子查詢：組合活動、遊戲、會員、報名與評分資料。
- `COUNT`、`AVG`、`MIN`、`MAX`、`GROUP_CONCAT`、`GROUP BY`：計算統計、平均分數及遊戲道具。
- `ORDER BY`、`LIMIT`、`CASE`、`COALESCE`：排序、限制結果、計分推薦及處理空值。
- `CREATE TABLE`、`ALTER TABLE`、`SHOW COLUMNS`、`SHOW INDEX`：建立驗證表及檢查／更新相容欄位與索引。
- `UNIQUE KEY`：確保私人活動密鑰不重複；資料表使用 InnoDB 支援交易及關聯完整性。
- `begin_transaction()`、`commit()`、`rollback()`：在調整遊戲順序及移除遊戲時，讓多筆資料修改一起成功或一起取消。

### HTML、CSS 與 JavaScript

- HTML 使用 `<form>`、`input`、`select`、`button` 送出 GET/POST 表單；PHP 模板輸出動態頁面。
- CSS 使用自訂屬性（`--color`）、Flexbox、Grid、媒體查詢及響應式樣式。
- JavaScript 使用 `querySelector()`、`addEventListener()`、DOM 節點移動及 Pointer Events，拖曳時即時調整遊戲卡片；送出表單時將新順序轉成 `ordered_g_ids[]` 隱藏欄位。
- 瀏覽器端互動只提供操作體驗；權限、CSRF、遊戲清單完整性及順序寫入均由伺服器端再次檢查。

## 郵件設定

可設定環境變數 `SMTP_HOST`、`SMTP_PORT`、`SMTP_USER`、`SMTP_PASS`、`SMTP_FROM_NAME`，或在本機 `config.local.php` 提供相同設定。PHPMailer 預設連接 Gmail SMTP；請使用郵件服務提供的應用程式密碼，確認 Apache 可連外，並勿將憑證寫進 README、程式碼或 Git。

## 本機啟動與維護

1. 在 XAMPP 啟動 Apache 與 MySQL，將專案放在 Apache 文件根目錄。
2. 先備份並匯入既有應用資料表，確認資料庫名稱及帳號權限。
3. 設定資料庫環境變數；如需 Email 驗證，設定 SMTP 憑證。
4. 由瀏覽器開啟 `http://localhost/index.php`。
5. 開發後可用 `php -l <檔案路徑>` 檢查 PHP 語法，並用 `git diff --check` 檢查空白格式。

重要修改、刪除、Schema 遷移及清除資料前，請先建立資料庫備份。不要刪除 XAMPP 自帶的管理資源，也不要把 `config.local.php`、使用者資料或密碼憑證提交至版本控制。
