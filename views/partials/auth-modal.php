  <div class="modal-overlay <?= $showModal ? 'open' : '' ?>" id="authModal">
    <div class="modal-box">
      <button class="modal-close" onclick="closeModal()">&times;</button>
      <div class="tabs">
        <button class="tab-btn <?= $activeAuthTab === 'login' ? 'active' : '' ?>" id="tabLogin" onclick="switchTab('login')">會員登入</button>
        <button class="tab-btn <?= $activeAuthTab === 'register' ? 'active' : '' ?>" id="tabReg" onclick="switchTab('register')">註冊新帳號</button>
      </div>
      <?php if ($authMsg !== ""): ?>
        <p style="color: <?= $authMsgType === 'success' ? '#a4d681' : '#f49b98' ?>; font-size:13px; margin-bottom:12px;"><?= htmlspecialchars($authMsg) ?></p>
        <?php if ($authLink !== ""): ?><p style="font-size:13px; margin-bottom:12px; word-break:break-all;"><a href="<?= htmlspecialchars($authLink) ?>" style="color:#66c0f4;"><?= htmlspecialchars($authLinkLabel) ?></a></p><?php endif; ?>
      <?php endif; ?>
      <form method="post" id="formLogin"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
        <input type="hidden" name="auth_action" value="login">
        <div class="form-group"><label>帳號</label><input type="text" name="login_user" required></div>
        <div class="form-group"><label>密碼</label><input type="password" name="login_pass" required></div>
        <button type="submit" class="btn-primary" style="width:100%;">登入系統</button>
        <p style="font-size:13px; margin-top:12px;"><a href="#" onclick="document.getElementById('formResend').style.display='block'; return false;" style="color:#66c0f4;">信箱還沒驗證？重寄驗證信</a></p>
        <p style="font-size:13px; margin-top:8px;"><a href="#" onclick="switchTab('forgot'); return false;" style="color:#66c0f4;">忘記密碼？</a></p>
      </form>
      <form method="post" id="formForgot" style="display:none;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
        <input type="hidden" name="auth_action" value="forgot_password">
        <div class="form-group"><label>原註冊 Email</label><input type="email" name="forgot_email" required></div>
        <button type="submit" class="btn-primary" style="width:100%;">找回帳號並寄送重設連結</button>
        <p style="font-size:13px; margin-top:12px;"><a href="#" onclick="switchTab('login'); return false;" style="color:#66c0f4;">返回登入</a></p>
      </form>
      <?php if ($resetReady): ?>
      <form method="post" id="formReset"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
        <input type="hidden" name="auth_action" value="reset_password">
        <input type="hidden" name="reset_token" value="<?= htmlspecialchars($passwordResetToken) ?>">
        <p style="font-size:13px; margin-bottom:12px; color:var(--text-muted);">重設帳號：<?= htmlspecialchars($resetUserId) ?></p>
        <div class="form-group"><label>新密碼 *</label><input type="password" name="reset_pass" minlength="8" required></div>
        <div class="form-group"><label>確認新密碼 *</label><input type="password" name="reset_pass_confirm" minlength="8" required></div>
        <button type="submit" class="btn-primary" style="width:100%; background:#10b981;">確認重設密碼</button>
      </form>
      <?php endif; ?>
      <form method="post" id="formResend" style="display:none; margin-top:12px;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
        <input type="hidden" name="auth_action" value="resend">
        <div class="form-group"><label>帳號</label><input type="text" name="resend_user" required></div>
        <div class="form-group"><label>密碼</label><input type="password" name="resend_pass" required></div>
        <button type="submit" class="btn-primary" style="width:100%;">重寄驗證信</button>
      </form>
      <form method="post" id="formReg" style="display:none;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
        <input type="hidden" name="auth_action" value="register">
        <div class="form-group"><label>帳號 *</label><input type="text" name="reg_user" required></div>
        <div class="form-group"><label>密碼 *</label><input type="password" name="reg_pass" required></div>
        <div class="form-group"><label>電子郵件 *</label><input type="email" name="reg_gmail" required></div>
        <div class="form-group">
          <label>我是 *</label>
          <label style="display:inline; margin-right:16px;"><input type="radio" name="reg_role" value="organizer" style="width:auto;" <?= $defaultRole === 'organizer' ? 'checked' : '' ?>> 主辦</label>
          <label style="display:inline;"><input type="radio" name="reg_role" value="participant" style="width:auto;" <?= $defaultRole === 'participant' ? 'checked' : '' ?>> 參加</label>
        </div>
        <p style="font-size:13px; color:var(--text-muted);">註冊後會寄驗證信到你的 Email，點連結完成驗證才能登入。</p>
        <button type="submit" class="btn-primary" style="width:100%; background:#10b981;">完成註冊並寄驗證信</button>
      </form>
    </div>
  </div>

