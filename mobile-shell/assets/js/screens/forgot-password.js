const ScreenForgotPassword = {
  identifier: '',

  mount(container) {
    this.identifier = '';
    container.innerHTML = `
      <div class="screen-view" style="display: flex; flex-direction: column; justify-content: center; min-height: 100vh; padding: 24px;">
        <div style="margin-bottom: 20px;">
          <a href="#/login" style="display: inline-flex; align-items: center; gap: 6px; color: var(--color-text-muted); font-size: 0.9rem; font-weight: 600; text-decoration: none;">
            <svg style="width: 18px; height: 18px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            Back to Sign In
          </a>
        </div>

        <div style="text-align: center; margin-bottom: 28px;">
          <h1 style="font-size: 1.9rem; font-weight: 900; color: var(--color-primary); letter-spacing: -0.75px;">Forgot Password</h1>
          <p id="forgot-subtitle" style="color: var(--color-text-muted); font-size: 0.92rem; font-weight: 500; margin-top: 6px;">
            Enter your registered email or phone number to receive a 6-digit reset code.
          </p>
        </div>

        <div id="forgot-feedback"></div>

        <form id="forgot-request-form" style="display: flex; flex-direction: column; gap: 16px;">
          <div class="form-group">
            <label class="form-label" for="forgot-identifier">Email or Phone Number</label>
            <input class="form-control" type="text" id="forgot-identifier" required placeholder="name@domain.com or 080..." autocomplete="username">
          </div>
          <button class="btn-primary" type="submit" id="forgot-request-btn">Send Reset Code</button>
        </form>

        <form id="forgot-otp-form" style="display: none; flex-direction: column; gap: 16px;">
          <div class="form-group">
            <label class="form-label" for="forgot-otp">6-Digit Verification Code</label>
            <input class="form-control" type="text" id="forgot-otp" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required placeholder="000000" autocomplete="one-time-code" style="text-align: center; font-size: 1.35rem; letter-spacing: 6px; font-weight: 700;">
          </div>
          <button class="btn-primary" type="submit" id="forgot-verify-btn">Verify Code</button>
          <button type="button" id="forgot-resend-btn" style="background: none; border: 0; color: var(--color-primary); font-size: 0.88rem; font-weight: 700; cursor: pointer; padding: 6px;">
            Resend Code
          </button>
        </form>
      </div>
    `;

    document.getElementById('forgot-request-form').addEventListener('submit', (e) => this.handleRequest(e));
    document.getElementById('forgot-otp-form').addEventListener('submit', (e) => this.handleVerify(e));
    document.getElementById('forgot-resend-btn').addEventListener('click', () => this.handleResend());
  },

  async handleRequest(e) {
    e.preventDefault();
    const feedback = document.getElementById('forgot-feedback');
    const btn = document.getElementById('forgot-request-btn');
    const identifier = document.getElementById('forgot-identifier').value.trim();

    feedback.innerHTML = '';
    btn.disabled = true;
    btn.textContent = 'Sending Code...';

    const result = await Api.post('/auth/forgot-password.php', { identifier });
    btn.disabled = false;
    btn.textContent = 'Send Reset Code';

    if (result.success) {
      this.identifier = identifier;
      feedback.innerHTML = `<div class="alert alert-success" role="status">${App.escapeHtml(result.message)}</div>`;
      document.getElementById('forgot-request-form').style.display = 'none';
      document.getElementById('forgot-otp-form').style.display = 'flex';
      document.getElementById('forgot-subtitle').textContent = 'Enter the 6-digit verification code sent to your registered email.';
      document.getElementById('forgot-otp').focus();
    } else {
      feedback.innerHTML = `<div class="alert alert-danger" role="alert">${App.escapeHtml(result.message || 'Unable to process request.')}</div>`;
    }
  },

  async handleResend() {
    const feedback = document.getElementById('forgot-feedback');
    const resendBtn = document.getElementById('forgot-resend-btn');
    if (!this.identifier) return;

    resendBtn.disabled = true;
    resendBtn.textContent = 'Resending...';
    const result = await Api.post('/auth/forgot-password.php', { identifier: this.identifier });
    resendBtn.disabled = false;
    resendBtn.textContent = 'Resend Code';

    if (result.success) {
      feedback.innerHTML = `<div class="alert alert-success" role="status">${App.escapeHtml(result.message)}</div>`;
    } else {
      feedback.innerHTML = `<div class="alert alert-danger" role="alert">${App.escapeHtml(result.message || 'Please wait before requesting another code.')}</div>`;
    }
  },

  async handleVerify(e) {
    e.preventDefault();
    const feedback = document.getElementById('forgot-feedback');
    const btn = document.getElementById('forgot-verify-btn');
    const otp = document.getElementById('forgot-otp').value.trim();

    feedback.innerHTML = '';
    btn.disabled = true;
    btn.textContent = 'Verifying Code...';

    const result = await Api.post('/auth/verify-reset-otp.php', {
      identifier: this.identifier,
      otp,
    });

    btn.disabled = false;
    btn.textContent = 'Verify Code';

    if (result.success && result.data?.reset_id && result.data?.reset_token) {
      const qs = `reset_id=${encodeURIComponent(result.data.reset_id)}&reset_token=${encodeURIComponent(result.data.reset_token)}`;
      Router.navigate(`#/reset-password?${qs}`);
    } else {
      feedback.innerHTML = `<div class="alert alert-danger" role="alert">${App.escapeHtml(result.message || 'Invalid or expired verification code.')}</div>`;
    }
  }
};
